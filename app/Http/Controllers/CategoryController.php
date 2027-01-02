<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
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

        $categories = Category::query()
            ->withCount(['products', 'masterProducts'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('description', 'like', $term));
            })
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('categories.index', [
            'categories' => $categories,
            'filters' => $filters,
            'totalCount' => Category::query()->count(),
            'activeCount' => Category::query()->where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $data['slug'] = Category::uniqueSlug($data['name']);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;

        Category::query()->create($data);

        return redirect()
            ->route('categories.index')
            ->with('success', 'Category "'.$data['name'].'" was created.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : $category->is_active;

        if ($category->name !== $data['name']) {
            $data['slug'] = Category::uniqueSlug($data['name'], $category->id);
        }

        $category->update($data);

        return redirect()
            ->route('categories.index')
            ->with('success', 'Category "'.$category->name.'" was updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $used = $category->products()->exists() || $category->masterProducts()->exists();

        if ($used) {
            return redirect()
                ->route('categories.index')
                ->with('error', 'Category "'.$category->name.'" cannot be deleted because it is still used by products.');
        }

        $name = $category->name;
        $category->delete();

        return redirect()
            ->route('categories.index')
            ->with('success', 'Category "'.$name.'" was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Category name is required.',
            'name.max' => 'Category name may not be greater than 100 characters.',
            'name.unique' => 'Category name has already been taken.',
            'description.max' => 'Description may not be greater than 1,000 characters.',
        ]);
    }
}
