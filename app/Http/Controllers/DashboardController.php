<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DashboardReport;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = Format::now()->startOfDay();
        $from = $this->date($request, 'from') ?? $today->startOfMonth();
        $to = $this->date($request, 'to') ?? $today->endOfMonth()->startOfDay();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        // A rep always gets their own numbers, whatever the address says.
        $ownerId = $user->isAdmin() ? ($request->integer('owner') ?: null) : $user->id;
        $report = new DashboardReport($ownerId, $from, $to);
        $stages = $report->openByStage();

        return view('dashboard', [
            'from' => $from,
            'to' => $to,
            'ranges' => $this->ranges($today),
            'ownerId' => $ownerId,
            'owners' => $user->isAdmin() ? User::orderBy('name')->get() : collect(),
            'stages' => $stages,
            'openCount' => array_sum(array_column($stages, 'count')),
            'openValue' => array_sum(array_column($stages, 'value')),
            'closed' => $report->closed(),
            'overdue' => $report->overdue(),
            'activities' => $report->activitiesByRep(),
        ]);
    }

    /** @return array<string, array{from: string, to: string}> */
    private function ranges(CarbonImmutable $today): array
    {
        $lastMonth = $today->subMonthNoOverflow();
        $ranges = [
            'This month' => [$today->startOfMonth(), $today->endOfMonth()],
            'Last month' => [$lastMonth->startOfMonth(), $lastMonth->endOfMonth()],
            'This quarter' => [$today->startOfQuarter(), $today->endOfQuarter()],
            'This year' => [$today->startOfYear(), $today->endOfYear()],
        ];

        return array_map(fn (array $range) => ['from' => $range[0]->toDateString(), 'to' => $range[1]->toDateString()], $ranges);
    }

    private function date(Request $request, string $field): ?CarbonImmutable
    {
        $value = $request->string($field)->toString();

        return CarbonImmutable::hasFormat($value, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value, config('crm.timezone'))
            : null;
    }
}
