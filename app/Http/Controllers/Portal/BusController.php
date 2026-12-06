<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusRequest;
use App\Models\Bus;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;

class BusController extends Controller
{
    /**
     * Active buses. With SoftDeletes on the model, archived buses (deleted_at set) are left out automatically.
     */
    public function index(Request $request)
    {
        $q = $request->input('q', '');

        $buses = Bus::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($search) use ($q) {
                    $search->where('bus_number', 'like', "%{$q}%")
                        ->orWhere('plate_number', 'like', "%{$q}%")
                        ->orWhere('driver_name', 'like', "%{$q}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->when($request->filled('type'), fn ($query) => $query->where('bus_type', $request->type))
            ->withCount('schedules')
            ->orderBy('bus_number')
            ->paginate(10)
            ->withQueryString();

        return view('portal.buses.displayactive', [
            'buses' => $buses,
            'q' => $q,
            'types' => Bus::TYPES,
            'statuses' => Bus::STATUSES,
            'archivedCount' => Bus::onlyTrashed()->count(),
        ]);
    }

    /**
     * Archived (soft-deleted) buses only.
     */
    public function archived(Request $request)
    {
        $q = $request->input('q', '');

        $buses = Bus::onlyTrashed()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($search) use ($q) {
                    $search->where('bus_number', 'like', "%{$q}%")
                        ->orWhere('plate_number', 'like', "%{$q}%")
                        ->orWhere('driver_name', 'like', "%{$q}%");
                });
            })
            ->withCount('schedules')
            ->orderByDesc('deleted_at')
            ->paginate(10)
            ->withQueryString();

        return view('portal.buses.displayarchived', compact('buses', 'q'));
    }

    public function create()
    {
        return view('portal.buses.create', ['types' => Bus::TYPES, 'statuses' => Bus::STATUSES]);
    }

    public function store(BusRequest $request)
    {
        $bus = Bus::create($request->validated());
        ActivityLogger::log('bus.created', "Added bus {$bus->bus_number} ({$bus->plate_number})", $bus);

        return redirect()->route('portal.buses.index')->with('success', "Bus {$bus->bus_number} was added.");
    }

    public function show(Bus $bus)
    {
        $bus->load(['schedules' => fn ($q) => $q->with('route')->withCount('heldSeats')
            ->whereDate('departure_date', '>=', today())
            ->orderBy('departure_date')->orderBy('departure_time')
            ->limit(10)]);

        return view('portal.buses.show', compact('bus'));
    }

    public function edit(Bus $bus)
    {
        return view('portal.buses.edit', ['bus' => $bus, 'types' => Bus::TYPES, 'statuses' => Bus::STATUSES]);
    }

    public function update(BusRequest $request, Bus $bus)
    {
        $bus->update($request->validated());
        ActivityLogger::log('bus.updated', "Updated bus {$bus->bus_number}", $bus);

        return redirect()->route('portal.buses.index')->with('success', "Bus {$bus->bus_number} was updated.");
    }

    /**
     * Soft delete: sets deleted_at to now. The row stays in the database and can be restored.
     */
    public function destroy($id)
    {
        $bus = Bus::findOrFail($id);

        // A bus that still has trips to run cannot be archived; past trips are fine (they keep their history).
        $upcoming = $bus->schedules()
            ->where('status', 'scheduled')
            ->whereDate('departure_date', '>=', today())
            ->count();
        if ($upcoming > 0) {
            return back()->with('error', "Bus {$bus->bus_number} still has {$upcoming} upcoming ".str('trip')->plural($upcoming).'. Reassign or cancel them before deleting the bus.');
        }

        $bus->delete();
        ActivityLogger::log('bus.deleted', "Archived bus {$bus->bus_number}", $bus);

        return redirect()->route('portal.buses.index')
            ->with('success', "Bus {$bus->bus_number} was deleted and moved to Archived buses.");
    }

    /**
     * Brings an archived bus back: sets deleted_at to NULL.
     */
    public function restore($id)
    {
        $bus = Bus::onlyTrashed()->findOrFail($id);
        $bus->restore();
        ActivityLogger::log('bus.restored', "Restored bus {$bus->bus_number}", $bus);

        return redirect()->route('portal.buses.archived')
            ->with('success', "Bus {$bus->bus_number} was restored to the active list.");
    }
}
