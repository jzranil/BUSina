{{-- Archived buses: soft-deleted rows (deleted_at has a timestamp). Restore sets deleted_at back to NULL. --}}
<x-app-layout title="Archived Buses">
    <x-page-header title="Archived Buses" subtitle="Deleted buses are kept here and can be restored to the active list.">
        <a href="{{ route('portal.buses.index') }}" class="btn-primary">← Back to Active Buses</a>
    </x-page-header>

    <div class="card">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="Search archived bus no., plate or driver" class="field pl-9" aria-label="Search archived buses">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-icon name="search" class="h-4 w-4" /> Search</button>
                @if ($q !== '')
                    <a href="{{ route('portal.buses.archived') }}" class="btn-ghost">Clear</a>
                @endif
            </div>
        </form>

        @if ($buses->isEmpty())
            <x-empty-state icon="logs" :title="$q !== '' ? 'No archived buses match your search' : 'No archived buses'"
                           message="Buses you delete from the active list will appear here." />
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Bus no.</th><th>Plate</th><th>Type</th><th>Seats</th><th>Driver</th><th>Past trips</th><th>Date deleted</th><th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($buses as $bus)
                            <tr>
                                <td class="font-semibold text-slate-900">{{ $bus->bus_number }}</td>
                                <td class="font-mono">{{ $bus->plate_number }}</td>
                                <td>{{ $bus->typeLabel() }}</td>
                                <td>{{ $bus->seating_capacity }}</td>
                                <td>{{ $bus->driver_name }}</td>
                                <td>{{ $bus->schedules_count }}</td>
                                <td>
                                    <p class="text-slate-900">{{ $bus->deleted_at->format('M j, Y g:i A') }}</p>
                                    <p class="text-xs text-slate-500">{{ $bus->deleted_at->diffForHumans() }}</p>
                                </td>
                                <td>
                                    <div class="flex justify-end">
                                        <x-confirm-action :action="route('portal.buses.restore', $bus->bus_id)" method="POST" variant="success"
                                                          title="Restore bus {{ $bus->bus_number }}?" message="The bus will return to the active list and can be assigned to trips again." confirm="Restore"
                                                          button-class="btn-success btn-sm">
                                            <x-icon name="check" class="h-4 w-4" /> Restore
                                        </x-confirm-action>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($buses->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $buses->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
