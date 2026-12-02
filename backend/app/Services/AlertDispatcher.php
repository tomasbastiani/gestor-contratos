<?php

namespace App\Services;

use App\Mail\EventAlertMail;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\EventNotification;
use App\Models\UsageEvent;
use App\Models\User;
use App\Notifications\EventAlert;
use App\Support\CompanyContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Job diario de avisos. Para cada evento pendiente de un contrato vigente:
 * - avisa cuando "vencimiento − hoy" coincide con una anticipación configurada;
 * - si el job no corrió algún día, envía una sola vez como "atrasados" los avisos
 *   no enviados cuyo vencimiento todavía no pasó;
 * - nunca duplica (tabla event_notifications);
 * - agrupa en un solo mail diario para usuarios con daily_digest.
 * También actualiza los estados ending_soon y expired.
 */
class AlertDispatcher
{
    public function __construct(private ContractLifecycle $lifecycle)
    {
    }

    /** @return array{sent:int, contracts_updated:int} */
    public function run(?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $sent = 0;
        $updated = 0;

        foreach (Company::all() as $company) {
            CompanyContext::run($company->id, function () use ($company, $today, &$sent, &$updated) {
                $updated += $this->refreshStatuses($company, $today);
                $sent += $this->dispatchCompany($company, $today);
            });
        }

        return ['sent' => $sent, 'contracts_updated' => $updated];
    }

    private function refreshStatuses(Company $company, Carbon $today): int
    {
        $n = 0;
        $contracts = Contract::where('company_id', $company->id)->whereIn('status', Contract::LIVE_STATUSES)
            ->where('relation', '!=', 'addendum')->get();
        foreach ($contracts as $c) {
            $before = $c->status;
            $c->setRelation('company', $company);
            $this->lifecycle->refreshStatus($c, null, $today);
            if ($c->status !== $before) {
                $n++;
            }
        }

        return $n;
    }

    private function dispatchCompany(Company $company, Carbon $today): int
    {
        $events = ContractEvent::query()
            ->where('status', 'pending')
            ->whereDate('due_date', '>=', $today->toDateString())
            ->whereHas('contract', fn ($q) => $q->where('company_id', $company->id)
                ->whereIn('status', Contract::LIVE_STATUSES)->where('relation', '!=', 'addendum'))
            ->with(['contract.property', 'contract.parties', 'notifications'])
            ->orderBy('due_date')
            ->get();

        $owners = User::where('company_id', $company->id)->where('role', 'owner')->where('is_active', true)->get();
        $responsibles = User::where('company_id', $company->id)->where('is_active', true)->get()->keyBy('id');
        /** @var array<int, array> $queue user_id => [items] */
        $queue = [];

        foreach ($events as $event) {
            $offsets = $company->alertOffsets($event->type);
            if (! $offsets) {
                continue;
            }
            $daysLeft = (int) $today->diffInDays(Carbon::parse($event->due_date->toDateString()), false);
            $responsible = $responsibles->get($event->contract->responsible_user_id);
            $recipients = $responsible ? collect([$responsible]) : $owners;

            foreach ($recipients as $user) {
                $already = $event->notifications->where('user_id', $user->id)->pluck('offset_days')->unique()->all();
                $exact = in_array($daysLeft, $offsets, true) && ! in_array($daysLeft, $already, true) ? [$daysLeft] : [];
                // Atrasados: anticipaciones mayores que los días que faltan y nunca enviadas.
                $late = array_values(array_filter($offsets, fn ($o) => $o > $daysLeft && ! in_array($o, $already, true)));
                if (! $exact && ! $late) {
                    continue;
                }
                $queue[$user->id][] = [
                    'user' => $user,
                    'event' => $event,
                    'days_left' => $daysLeft,
                    'offsets' => array_merge($exact, $late),
                    'late' => ! $exact,
                ];
            }
        }

        $count = 0;
        foreach ($queue as $items) {
            $user = $items[0]['user'];
            DB::transaction(function () use ($user, $items, $company, &$count) {
                foreach ($items as $it) {
                    $user->notify(new EventAlert($it['event'], $it['days_left'], $it['late']));
                    $this->record($it, 'database');
                }
                if ($user->daily_digest) {
                    Mail::to($user->email)->send(new EventAlertMail($user, $items, true));
                } else {
                    foreach ($items as $it) {
                        Mail::to($user->email)->send(new EventAlertMail($user, [$it], false));
                    }
                }
                foreach ($items as $it) {
                    $this->record($it, 'mail');
                    $count++;
                }
                UsageEvent::record($company->id, $user->id, 'ALERT_SENT', ['events' => count($items), 'digest' => (bool) $user->daily_digest]);
            });
        }

        return $count;
    }

    private function record(array $it, string $channel): void
    {
        foreach ($it['offsets'] as $offset) {
            EventNotification::firstOrCreate(
                ['contract_event_id' => $it['event']->id, 'user_id' => $it['user']->id, 'offset_days' => $offset, 'channel' => $channel],
                ['late' => $it['late'], 'sent_at' => now()]
            );
        }
    }
}
