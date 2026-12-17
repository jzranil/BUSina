{{-- Admin reports for trips departing in the chosen date range. Print with the browser to save as PDF. --}}
<x-app-layout title="Reports">
    @php $query = ['from' => $from->toDateString(), 'to' => $to->toDateString()]; @endphp

    <x-page-header title="Reports"
                   :subtitle="'Trips departing '.$from->format('M j, Y').' – '.$to->format('M j, Y').'. Revenue counts approved and boarded bookings.'">
        <div class="flex flex-wrap gap-2 print:hidden">
            <a href="{{ route('portal.reports.export', $query + ['type' => 'reservations']) }}" class="btn-secondary">
                <x-icon name="download" class="h-4 w-4" /> Reservations CSV
            </a>
            <a href="{{ route('portal.reports.export', $query + ['type' => 'routes']) }}" class="btn-secondary">
                <x-icon name="download" class="h-4 w-4" /> Routes CSV
            </a>
            <button type="button" onclick="window.print()" class="btn-primary">
                <x-icon name="printer" class="h-4 w-4" /> Print / Save PDF
            </button>
        </div>
    </x-page-header>

    {{-- Date range --}}
    <form method="GET" class="card mb-6 flex flex-col gap-3 p-4 sm:flex-row sm:items-end print:hidden" novalidate>
        <div>
            <label for="r_from" class="form-label">From</label>
            <input id="r_from" type="date" name="from" value="{{ $from->toDateString() }}" class="field @error('from') field-error @enderror">
            @error('from') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="r_to" class="form-label">To</label>
            <input id="r_to" type="date" name="to" value="{{ $to->toDateString() }}" class="field @error('to') field-error @enderror">
            @error('to') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary">Show report</button>
            <a href="{{ route('portal.reports.index') }}" class="btn-ghost">This month</a>
            <a href="{{ route('portal.reports.index', ['from' => now()->subDays(29)->toDateString(), 'to' => today()->toDateString()]) }}" class="btn-ghost">Last 30 days</a>
        </div>
    </form>

    {{-- Summary --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat-card label="Revenue" :value="'₱'.number_format($summary['revenue'], 2)" icon="cash" tone="emerald" />
        <x-stat-card label="Bookings" :value="$summary['bookings']" icon="ticket" tone="brand" />
        <x-stat-card label="Seats sold" :value="$summary['passengers']" icon="users" tone="sky" />
        <x-stat-card label="Trips" :value="$summary['trips']" icon="calendar" tone="violet" />
        <x-stat-card label="Occupancy" :value="$summary['occupancy'].'%'" hint="Seats sold ÷ seats offered" icon="chart" tone="amber" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- By route --}}
        <div class="card overflow-hidden xl:col-span-2">
            <h2 class="border-b border-slate-100 px-5 py-4 font-semibold text-slate-900">By route</h2>
            @if ($byRoute->isEmpty())
                <x-empty-state icon="map" title="No trips in this period" message="Choose another date range." />
            @else
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th>Route</th><th class="text-right">Trips</th><th class="text-right">Seats sold</th><th>Occupancy</th><th class="text-right">Revenue</th></tr></thead>
                        <tbody>
                            @foreach ($byRoute as $row)
                                <tr>
                                    <td>
                                        <p class="font-medium text-slate-900">{{ $row['route_name'] }}</p>
                                        <p class="text-xs text-slate-500">{{ $row['from'] }} → {{ $row['to'] }}</p>
                                    </td>
                                    <td class="text-right">{{ $row['trips'] }}</td>
                                    <td class="text-right">{{ $row['seats_sold'] }} / {{ $row['capacity'] }}</td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <div class="h-2 w-24 overflow-hidden rounded-full bg-slate-100 print:border print:border-slate-300">
                                                <div class="h-full rounded-full bg-brand-500" style="width: {{ min(100, $row['occupancy']) }}%"></div>
                                            </div>
                                            <span class="text-xs text-slate-600">{{ $row['occupancy'] }}%</span>
                                        </div>
                                    </td>
                                    <td class="text-right font-semibold">₱{{ number_format($row['revenue'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900">
                                <td class="px-4 py-3">Total</td>
                                <td class="px-4 py-3 text-right">{{ $byRoute->sum('trips') }}</td>
                                <td class="px-4 py-3 text-right">{{ $byRoute->sum('seats_sold') }} / {{ $byRoute->sum('capacity') }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ $summary['occupancy'] }}%</td>
                                <td class="px-4 py-3 text-right">₱{{ number_format($byRoute->sum('revenue'), 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>

        {{-- By status --}}
        <div class="card p-5">
            <h2 class="font-semibold text-slate-900">Bookings by status</h2>
            <ul class="mt-4 space-y-3">
                @foreach ($byStatus as $status => $row)
                    <li class="flex items-center justify-between gap-4 text-sm">
                        <x-badge :status="$status">{{ $row['label'] }}</x-badge>
                        <span class="font-semibold text-slate-900">{{ $row['count'] }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-6 border-t border-slate-100 pt-4 text-xs text-slate-500">
                Generated {{ now()->format('M j, Y g:i A') }} by {{ auth()->user()->name }}
            </p>
        </div>
    </div>
</x-app-layout>
