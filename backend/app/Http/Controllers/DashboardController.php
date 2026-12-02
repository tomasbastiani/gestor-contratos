<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractEvent;
use App\Services\ConsistencyChecker;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ConsistencyChecker $checker): JsonResponse
    {
        $user = $request->user();
        $today = Carbon::today();
        $base = fn () => Contract::query()->visibleTo($user)->where('relation', '!=', 'addendum');
        $live = fn () => $base()->whereIn('status', Contract::LIVE_STATUSES);
        $events = fn () => ContractEvent::query()->where('status', 'pending')
            ->whereHas('contract', fn ($c) => $c->visibleTo($user)->where('relation', '!=', 'addendum')->whereIn('status', Contract::LIVE_STATUSES));

        $endingIn = fn (int $days) => $live()->whereBetween('end_date', [$today->toDateString(), $today->copy()->addDays($days)->toDateString()])->count();

        $cards = [
            'active' => $live()->count(),
            'ending_30' => $endingIn(30),
            'ending_60' => $endingIn(60),
            'ending_90' => $endingIn(90),
            'adjustments_this_month' => $events()->where('type', 'adjustment_due')
                ->whereBetween('due_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])->count(),
            'notices_upcoming' => $events()->where('type', 'notice_deadline')
                ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])->count(),
            'policies_expiring' => $events()->where('type', 'insurance_expiry')
                ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])->count(),
            'pending_validation' => $base()->whereIn('status', ['draft', 'extracting', 'to_validate'])->count(),
            'expired' => $base()->where('status', 'expired')->count(),
        ];

        $week = $events()->whereDate('due_date', '<=', $today->copy()->addDays(7)->toDateString())
            ->with(['contract.property', 'contract.parties', 'contract.responsible'])
            ->orderBy('due_date')->limit(100)->get()
            ->map(fn ($e) => EventController::row($e) + ['overdue' => $e->due_date->lt($today)]);

        // Total mensual de alquileres vigentes por moneda (sin float).
        $totals = [];
        foreach ($live()->whereNotNull('rent_amount')->get(['rent_amount', 'rent_currency']) as $c) {
            $cur = $c->rent_currency ?: 'ARS';
            $totals[$cur] = ($totals[$cur] ?? BigDecimal::zero())->plus(BigDecimal::of($c->rent_amount));
        }
        $totals = collect($totals)->map(fn ($v, $cur) => ['currency' => $cur, 'amount' => (string) $v->toScale(2)])->values();

        $withWarnings = [];
        $candidates = $base()->whereIn('status', ['to_validate', 'active', 'ending_soon'])
            ->with(['assertions', 'parties', 'property'])->latest('id')->limit(300)->get();
        foreach ($candidates as $c) {
            $w = $checker->check($c);
            if ($w) {
                $withWarnings[] = ['id' => $c->id, 'label' => $c->label(), 'status' => $c->status, 'warnings' => $w];
            }
        }

        return response()->json(['data' => [
            'cards' => $cards,
            'week' => $week,
            'rent_totals' => $totals,
            'with_warnings' => array_slice($withWarnings, 0, 20),
            'today' => $today->toDateString(),
        ]]);
    }
}
