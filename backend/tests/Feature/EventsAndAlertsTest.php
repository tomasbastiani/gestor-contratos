<?php

namespace Tests\Feature;

use App\Mail\EventAlertMail;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\EventNotification;
use App\Models\User;
use App\Services\AlertDispatcher;
use App\Services\EventGenerator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsSampleContracts;
use Tests\TestCase;

class EventsAndAlertsTest extends TestCase
{
    use BuildsSampleContracts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Mail::fake();
        Carbon::setTestNow('2026-03-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function activeContract(User $responsible, array $attrs = []): Contract
    {
        $c = Contract::factory()->create(array_merge([
            'company_id' => $responsible->company_id,
            'status' => 'active',
            'responsible_user_id' => $responsible->id,
            'start_date' => '2024-04-10',
            'end_date' => '2026-04-09', // faltan 30 días el 10/03/2026
            'notice_days' => null,
            'adjustment_type' => 'none',
        ], $attrs));
        app(EventGenerator::class)->regenerate($c);

        return $c;
    }

    public function test_alert_sent_on_configured_offset_and_not_duplicated(): void
    {
        $user = $this->makeUser('agent');
        $user->update(['daily_digest' => false]);
        $c = $this->activeContract($user);
        // Los avisos de 90 y 60 días ya se enviaron en su momento.
        $event = $c->events()->where('type', 'end_of_contract')->first();
        foreach ([90, 60] as $o) {
            foreach (['mail', 'database'] as $ch) {
                EventNotification::create(['contract_event_id' => $event->id, 'user_id' => $user->id, 'offset_days' => $o, 'channel' => $ch, 'sent_at' => now()]);
            }
        }

        $r = app(AlertDispatcher::class)->run();
        $this->assertSame(1, $r['sent'], 'end_of_contract a 30 días (deposit_return tiene anticipación 0)');
        Mail::assertSent(EventAlertMail::class, 1);
        $this->assertSame(1, $user->notifications()->count());
        $this->assertTrue(EventNotification::where('offset_days', 30)->where('channel', 'mail')->exists());

        // Segunda corrida el mismo día: no duplica.
        app(AlertDispatcher::class)->run();
        Mail::assertSent(EventAlertMail::class, 1);
        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_offsets_are_configurable_per_company(): void
    {
        $user = $this->makeUser('agent');
        $user->company->update(['alert_settings' => ['end_of_contract' => [45], 'deposit_return' => []]]);
        $this->activeContract($user);
        $this->assertSame(1, app(AlertDispatcher::class)->run()['sent'], 'atrasado del offset 45');
        $this->assertTrue(EventNotification::where('offset_days', 45)->where('late', true)->exists());
    }

    public function test_digest_groups_everything_in_one_mail(): void
    {
        $user = $this->makeUser('agent'); // daily_digest = true por defecto
        $this->activeContract($user);
        $this->activeContract($user, ['end_date' => '2026-04-09', 'insurance_end_date' => '2026-04-09']);

        $r = app(AlertDispatcher::class)->run();
        $this->assertGreaterThanOrEqual(3, $r['sent']);
        Mail::assertSent(EventAlertMail::class, 1);
        Mail::assertSent(EventAlertMail::class, fn (EventAlertMail $m) => $m->digest && count($m->items) === $r['sent']);
    }

    public function test_late_alerts_are_sent_only_once_when_job_did_not_run(): void
    {
        $user = $this->makeUser('agent');
        $user->update(['daily_digest' => false]);
        // Vence en 25 días: las anticipaciones 90, 60 y 30 ya pasaron sin enviarse.
        $c = $this->activeContract($user, ['end_date' => '2026-04-04']);

        app(AlertDispatcher::class)->run();
        $event = $c->events()->where('type', 'end_of_contract')->first();
        $this->assertSame([30, 60, 90], EventNotification::where('contract_event_id', $event->id)->where('channel', 'mail')->orderBy('offset_days')->pluck('offset_days')->all());
        $this->assertTrue(EventNotification::where('contract_event_id', $event->id)->first()->late);
        $mails = Mail::sent(EventAlertMail::class)->count();

        Carbon::setTestNow('2026-03-11 09:00:00');
        app(AlertDispatcher::class)->run();
        $this->assertSame($mails, Mail::sent(EventAlertMail::class)->count(), 'no se repiten los atrasados');
    }

    public function test_alerts_go_to_owners_when_no_responsible(): void
    {
        $company = Company::factory()->create();
        $owner = $this->makeUser('owner', $company);
        $agent = $this->makeUser('agent', $company);
        $c = $this->activeContract($agent);
        $c->update(['responsible_user_id' => null]);

        app(AlertDispatcher::class)->run();
        $this->assertGreaterThan(0, $owner->notifications()->count());
        $this->assertSame(0, $agent->notifications()->count());
    }

    public function test_status_transitions_to_ending_soon_and_expired(): void
    {
        $user = $this->makeUser('agent');
        $soon = $this->activeContract($user); // faltan 30 días (≤ 90)
        $far = $this->activeContract($user, ['end_date' => '2027-12-31']);
        $past = $this->activeContract($user, ['end_date' => '2026-03-01']);

        $r = app(AlertDispatcher::class)->run();
        $this->assertSame('ending_soon', $soon->fresh()->status);
        $this->assertSame('active', $far->fresh()->status);
        $this->assertSame('expired', $past->fresh()->status);
        $this->assertSame(2, $r['contracts_updated']);
        $this->assertSame('expired', $past->statusHistory()->first()->to_status);
    }

    public function test_regeneration_keeps_done_events_and_follows_corrected_data(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = $this->activeContract($user, [
            'start_date' => '2025-01-01', 'end_date' => '2026-12-31',
            'adjustment_type' => 'index', 'adjustment_index' => 'ICL', 'adjustment_frequency_months' => 6,
        ]);
        $done = $c->events()->where('type', 'adjustment_due')->whereDate('due_date', '2025-07-01')->first();
        $done->update(['status' => 'done', 'notes' => 'registrado']);

        $this->putJson("/api/v1/contracts/{$c->id}", ['fields' => ['adjustment_frequency_months' => 3]])->assertOk();

        $this->assertSame('done', $done->fresh()->status, 'los hechos no se tocan');
        $future = $c->events()->where('type', 'adjustment_due')->whereDate('due_date', '>=', '2026-03-10')->orderBy('due_date')->pluck('due_date')->map->toDateString()->all();
        $this->assertSame(['2026-04-01', '2026-07-01', '2026-10-01'], $future);
    }

    public function test_addendum_changing_end_date_regenerates_events(): void
    {
        Carbon::setTestNow($this->sampleDate.' 10:00:00');
        $user = $this->actingAsUser($this->makeUser('agent'));
        $parent = $this->sampleContract($user, 'cochera-icl');
        $this->postJson("/api/v1/contracts/{$parent->id}/assertions/validate-all");
        $this->postJson("/api/v1/contracts/{$parent->id}/activate")->assertOk();
        $oldEnd = $parent->fresh()->end_date->toDateString();
        $this->assertTrue($parent->events()->where('type', 'end_of_contract')->whereDate('due_date', $oldEnd)->exists());

        $addendum = $this->sampleContract($user, 'cochera-icl', $parent->fresh(), true);
        foreach ($addendum->assertions()->whereIn('field', ['start_date', 'end_date', 'rent_amount', 'rent_currency'])->get() as $a) {
            $this->patchJson("/api/v1/assertions/{$a->id}", ['status' => 'validated']);
        }
        $this->postJson("/api/v1/contracts/{$addendum->id}/activate")->assertOk();

        $newEnd = $this->fixture('cochera-icl-adenda')['fields']['end_date'];
        $ends = ContractEvent::where('contract_id', $parent->id)->where('type', 'end_of_contract')->where('status', 'pending')->get();
        $this->assertSame([$newEnd], $ends->map(fn ($e) => $e->due_date->toDateString())->all());
    }

    public function test_activation_preview_lists_events(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = Contract::factory()->create(['company_id' => $user->company_id, 'status' => 'to_validate', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'notice_days' => 30]);
        $types = collect($this->getJson("/api/v1/contracts/{$c->id}/activate/preview")->assertOk()->json('data'))->pluck('type')->all();
        $this->assertContains('end_of_contract', $types);
        $this->assertContains('notice_deadline', $types);
        $this->assertSame(0, $c->events()->count(), 'la vista previa no guarda');
    }
}
