<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
        ];

        if (! in_array($filters['status'], ['active', 'inactive'], true)) {
            $filters['status'] = '';
        }

        $units = Unit::query()
            ->withCount(['products', 'masterProducts'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('abbreviation', 'like', $term));
            })
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('units.index', [
            'units' => $units,
            'filters' => $filters,
            'totalCount' => Unit::query()->count(),
            'activeCount' => Unit::query()->where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;

        Unit::query()->create($data);

        return redirect()
            ->route('units.index')
            ->with('success', 'Unit "'.$data['name'].'" was created.');
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $data = $this->validated($request, $unit);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : $unit->is_active;

        $unit->update($data);

        return redirect()
            ->route('units.index')
            ->with('success', 'Unit "'.$unit->name.'" was updated.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $used = $unit->products()->exists() || $unit->masterProducts()->exists();

        if ($used) {
            return redirect()
                ->route('units.index')
                ->with('error', 'Unit "'.$unit->name.'" cannot be deleted because it is still used by products.');
        }

        $name = $unit->name;
        $unit->delete();

        return redirect()
            ->route('units.index')
            ->with('success', 'Unit "'.$name.'" was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Unit $unit = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'abbreviation' => [
                'required',
                'string',
                'max:20',
                Rule::unique('units', 'abbreviation')->ignore($unit?->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Unit name is required.',
            'name.max' => 'Unit name may not be greater than 50 characters.',
            'abbreviation.required' => 'Unit abbreviation is required.',
            'abbreviation.max' => 'Unit abbreviation may not be greater than 20 characters.',
            'abbreviation.unique' => 'Unit abbreviation has already been taken.',
        ]);
    }
}
