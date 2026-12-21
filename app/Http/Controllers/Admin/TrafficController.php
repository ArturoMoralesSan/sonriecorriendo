<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Traffic\TrafficReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pestaña "Tráfico": quién visita el sitio, de dónde, cómo llega y qué ve.
 */
class TrafficController extends Controller
{
    public function index(Request $request): Response
    {
        $now = Carbon::now();

        try {
            $start = $request->filled('start_date')
                ? Carbon::createFromFormat('Y-m-d', $request->input('start_date'))->startOfDay()
                : $now->copy()->subDays(29)->startOfDay();

            $end = $request->filled('end_date')
                ? Carbon::createFromFormat('Y-m-d', $request->input('end_date'))->endOfDay()
                : $now->copy()->endOfDay();
        } catch (\Throwable) {
            $start = $now->copy()->subDays(29)->startOfDay();
            $end = $now->copy()->endOfDay();
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        $group = in_array($request->input('group'), ['day', 'week', 'month'], true)
            ? $request->input('group')
            : ($start->diffInDays($end) > 92 ? 'month' : 'day');

        $report = new TrafficReport($start, $end);

        return Inertia::render('admin/traffic/Index', [
            'summary' => $report->summary(),
            'timeline' => $report->timeline($group),
            'schedule' => $report->schedule(),
            'sourceTypes' => $report->sourceTypes(),
            'sources' => $report->grouped('source', 8),
            'countries' => $report->countries(),
            'regions' => $report->regions(),
            'devices' => $report->grouped('device', 4),
            'browsers' => $report->grouped('browser', 7),
            'systems' => $report->grouped('os', 6),
            'sections' => $report->grouped('section', 10, entriesOnly: false),
            'topPages' => $report->topPages(),
            'campaigns' => $report->campaigns(),
            'recentVisits' => $report->recentVisits(),
            'filters' => [
                'startDate' => $start->format('Y-m-d'),
                'endDate' => $end->format('Y-m-d'),
                'group' => $group,
                'label' => $start->locale('es')->translatedFormat('d \d\e F Y')
                    .' - '.$end->locale('es')->translatedFormat('d \d\e F Y'),
            ],
        ]);
    }
}
