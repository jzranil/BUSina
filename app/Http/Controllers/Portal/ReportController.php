<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin reports: bookings, revenue and seat occupancy for trips departing in a date range.
 * Revenue and seats sold count only approved and boarded bookings.
 */
class ReportController extends Controller
{
    private const PAID_STATUSES = ['approved', 'boarded'];

    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);

        $reservations = $this->reservations($from, $to)->get();
        $byRoute = $this->byRoute($from, $to);

        $summary = [
            'bookings' => $reservations->count(),
            'revenue' => (float) $reservations->whereIn('status', self::PAID_STATUSES)->sum('total_fare'),
            'passengers' => (int) $reservations->whereIn('status', self::PAID_STATUSES)->sum('passenger_count'),
            'trips' => $byRoute->sum('trips'),
            'occupancy' => $byRoute->sum('capacity') > 0
                ? round($byRoute->sum('seats_sold') / $byRoute->sum('capacity') * 100, 1)
                : 0,
        ];

        $byStatus = collect(Reservation::STATUSES)->map(fn ($label, $status) => [
            'label' => $label,
            'count' => $reservations->where('status', $status)->count(),
        ]);

        return view('portal.reports.index', [
            'from' => $from,
            'to' => $to,
            'summary' => $summary,
            'byStatus' => $byStatus,
            'byRoute' => $byRoute,
        ]);
    }

    /** CSV download: ?type=reservations (every booking) or ?type=routes (per-route summary). */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $type = $request->query('type') === 'routes' ? 'routes' : 'reservations';

        $filename = "busina-{$type}-{$from->toDateString()}-to-{$to->toDateString()}.csv";
        ActivityLogger::log('report.exported', "Exported the {$type} report ({$from->toDateString()} to {$to->toDateString()})");

        return response()->streamDownload(function () use ($type, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₱ and – correctly

            if ($type === 'routes') {
                fputcsv($out, ['Route', 'From', 'To', 'Trips', 'Seat capacity', 'Seats sold', 'Occupancy %', 'Revenue (PHP)']);
                foreach ($this->byRoute($from, $to) as $row) {
                    fputcsv($out, [$row['route_name'], $row['from'], $row['to'], $row['trips'], $row['capacity'],
                        $row['seats_sold'], $row['occupancy'], number_format($row['revenue'], 2, '.', '')]);
                }
            } else {
                fputcsv($out, ['Booking code', 'Booked at', 'Status', 'Contact name', 'Contact number', 'Customer email',
                    'Route', 'Departure', 'Bus', 'Seats', 'Passengers', 'Total fare (PHP)']);
                $this->reservations($from, $to)->with(['schedule.route', 'schedule.bus', 'seats', 'user'])
                    ->orderBy('created_at')
                    ->chunk(200, function ($chunk) use ($out) {
                        foreach ($chunk as $r) {
                            fputcsv($out, [
                                $r->booking_code,
                                $r->created_at->format('Y-m-d H:i'),
                                $r->statusLabel(),
                                $r->contact_name,
                                $r->contact_number,
                                $r->user?->email ?? '',
                                $r->schedule->route->route_name,
                                $r->schedule->departsAt()->format('Y-m-d H:i'),
                                $r->schedule->bus->bus_number,
                                $r->seats->pluck('seat_number')->implode(' '),
                                $r->passenger_count,
                                number_format($r->total_fare, 2, '.', ''),
                            ]);
                        }
                    });
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon} the departure-date range; defaults to the current month */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        return [
            isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : now()->startOfMonth(),
            isset($data['to']) ? Carbon::parse($data['to'])->startOfDay() : now()->endOfMonth()->startOfDay(),
        ];
    }

    /** Reservations on trips departing between $from and $to. */
    private function reservations(Carbon $from, Carbon $to)
    {
        return Reservation::query()->whereHas('schedule', fn ($q) => $q
            ->whereDate('departure_date', '>=', $from)
            ->whereDate('departure_date', '<=', $to));
    }

    /** One row per route: trips run, seats offered, seats sold, occupancy and revenue. */
    private function byRoute(Carbon $from, Carbon $to): Collection
    {
        return Schedule::query()
            ->with(['bus', 'route', 'reservations' => fn ($q) => $q->whereIn('status', self::PAID_STATUSES)])
            ->where('status', '!=', 'canceled')
            ->whereDate('departure_date', '>=', $from)
            ->whereDate('departure_date', '<=', $to)
            ->get()
            ->groupBy('route_id')
            ->map(function (Collection $trips) {
                $route = $trips->first()->route;
                $capacity = $trips->sum(fn ($t) => $t->bus->seating_capacity);
                $sold = $trips->sum(fn ($t) => $t->reservations->sum('passenger_count'));

                return [
                    'route_name' => $route->route_name,
                    'from' => $route->departure_location,
                    'to' => $route->destination,
                    'trips' => $trips->count(),
                    'capacity' => $capacity,
                    'seats_sold' => $sold,
                    'occupancy' => $capacity > 0 ? round($sold / $capacity * 100, 1) : 0,
                    'revenue' => (float) $trips->sum(fn ($t) => $t->reservations->sum('total_fare')),
                ];
            })
            ->sortByDesc('revenue')
            ->values();
    }
}
