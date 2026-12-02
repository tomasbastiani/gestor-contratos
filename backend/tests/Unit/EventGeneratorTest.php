<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Models\Contract;
use App\Services\EventGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function contract(array $attrs): Contract
    {
        return Contract::factory()->create(array_merge([
            'company_id' => Company::factory()->create()->id,
            'status' => 'active',
            'adjustment_type' => 'none',
            'notice_days' => null,
        ], $attrs));
    }

    private function dates(array $events, string $type): array
    {
        return array_values(array_map(fn ($e) => $e['due_date'], array_filter($events, fn ($e) => $e['type'] === $type)));
    }

    public function test_dates_for_each_type(): void
    {
        $c = $this->contract([
            'start_date' => '2026-03-01', 'end_date' => '2028-02-29', 'notice_days' => 30,
            'adjustment_type' => 'index', 'adjustment_index' => 'IPC', 'adjustment_frequency_months' => 4,
            'insurance_end_date' => '2026-12-15', 'insurance_policy_number' => 'POL-1',
        ]);
        $events = (new EventGenerator())->compute($c);

        $this->assertSame(['2028-02-29'], $this->dates($events, 'end_of_contract'));
        $this->assertSame(['2028-01-30'], $this->dates($events, 'notice_deadline'));
        $this->assertSame(['2028-02-29'], $this->dates($events, 'deposit_return'));
        $this->assertSame(['2026-12-15'], $this->dates($events, 'insurance_expiry'));
        $this->assertSame(
            ['2026-07-01', '2026-11-01', '2027-03-01', '2027-07-01', '2027-11-01'],
            $this->dates($events, 'adjustment_due'),
            'todas las fechas, hasta antes del fin'
        );
        $adj = array_values(array_filter($events, fn ($e) => $e['type'] === 'adjustment_due'))[0];
        $this->assertStringStartsWith('Ajuste IPC (cada 4 meses)', $adj['title']);
    }

    public function test_no_notice_event_without_notice_days_and_no_adjustments_without_type(): void
    {
        $events = (new EventGenerator())->compute($this->contract(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']));
        $this->assertSame([], $this->dates($events, 'notice_deadline'));
        $this->assertSame([], $this->dates($events, 'adjustment_due'));
    }

    public function test_day_31_uses_last_day_of_shorter_months(): void
    {
        $c = $this->contract([
            'start_date' => '2026-01-31', 'end_date' => '2027-01-30',
            'adjustment_type' => 'fixed_pct', 'adjustment_pct' => '5', 'adjustment_frequency_months' => 1,
        ]);
        $dates = $this->dates((new EventGenerator())->compute($c), 'adjustment_due');
        $this->assertSame('2026-02-28', $dates[0]);
        $this->assertSame('2026-03-31', $dates[1], 'vuelve al 31 (no arrastra el 28)');
        $this->assertSame('2026-04-30', $dates[2]);
        $this->assertSame('2026-12-31', end($dates));
    }

    public function test_february_29_in_leap_and_non_leap_years(): void
    {
        $c = $this->contract([
            'start_date' => '2027-08-29', 'end_date' => '2029-08-28',
            'adjustment_type' => 'index', 'adjustment_index' => 'ICL', 'adjustment_frequency_months' => 6,
        ]);
        $dates = $this->dates((new EventGenerator())->compute($c), 'adjustment_due');
        $this->assertSame(['2028-02-29', '2028-08-29', '2029-02-28'], $dates);
    }

    public function test_first_adjustment_date_is_respected(): void
    {
        $c = $this->contract([
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'first_adjustment_date' => '2026-02-15',
            'adjustment_type' => 'fixed_pct', 'adjustment_pct' => '8', 'adjustment_frequency_months' => 3,
        ]);
        $this->assertSame(['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15'], $this->dates((new EventGenerator())->compute($c), 'adjustment_due'));
    }
}
