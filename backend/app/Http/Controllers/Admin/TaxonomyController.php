<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TaxonomyResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Shared list / create / edit / activate logic for categories and event types.
 * The two stay in separate tables and separate endpoints; only the code is shared.
 *
 * There is intentionally no delete: these records are referenced by services and
 * packages, so they are deactivated instead of removed.
 */
abstract class TaxonomyController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    protected string $table;

    protected string $label;

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $query = $this->model::query()->withCount('services');

        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('description', 'like', $term));
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->query('status') === 'active');
        }

        return TaxonomyResource::collection(
            $query->orderBy('name')->paginate($this->perPage($request, 20))->withQueryString()
        );
    }

    /** GET one record (the admin's full-page editor). */
    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => new TaxonomyResource($this->model::withCount('services')->findOrFail($id))]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $record = new $this->model($validated);
        $record->is_active = true;
        $record->save();

        return response()->json([
            'message' => "{$this->label} created.",
            'data' => new TaxonomyResource($record->loadCount('services')),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $record = $this->model::findOrFail($id);

        $record->update($request->validate($this->rules($record->id)));

        return response()->json([
            'message' => "{$this->label} updated.",
            'data' => new TaxonomyResource($record->loadCount('services')),
        ]);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $record = $this->model::findOrFail($id);

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        $record->is_active = $validated['is_active'];
        $record->save();

        return response()->json([
            'message' => $record->is_active ? "{$this->label} activated." : "{$this->label} deactivated.",
            'data' => new TaxonomyResource($record->loadCount('services')),
        ]);
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            // The unique check includes archived rows because the database index does too.
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique($this->table, 'name')->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
