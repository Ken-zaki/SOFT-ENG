<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncGoogleSheets;
use App\Models\Category;
use App\Models\SyncEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Category::query()->orderBy('name')->get(['id', 'name']));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $this->validatedData($request);
        $category = DB::transaction(function () use ($request, $data): Category {
            $category = Category::create($data + ['created_by' => $request->user()->id]);
            $this->queueSync($category);

            return $category;
        });

        return response()->json($category, 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $this->validatedData($request, $category);
        DB::transaction(function () use ($category, $data): void {
            $category->update($data);
            $this->queueSync($category);
        });

        return response()->json($category);
    }

    public function destroy(Category $category): JsonResponse
    {
        abort_unless(request()->user()->role === 'admin', 403);
        if ($category->assets()->exists()) {
            return response()->json([
                'message' => 'This category has '.$category->assets()->count().' items. Move or remove them first.',
            ], 422);
        }

        DB::transaction(function () use ($category): void {
            $category->delete();
            $this->queueSync($category);
        });

        return response()->json(['message' => 'Category deleted.']);
    }

    private function queueSync(Category $category): void
    {
        $event = SyncEvent::create([
            'entity_type' => Category::class,
            'entity_id' => $category->id,
            'payload' => $category->toArray(),
        ]);
        SyncGoogleSheets::dispatch($event->id)->afterCommit();
    }

    private function validatedData(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);
        $data['name'] = trim($data['name']);

        $duplicate = Category::query()
            ->whereRaw('LOWER(name) = LOWER(?)', [$data['name']])
            ->when($category, fn ($query) => $query->where('id', '<>', $category->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'The name has already been taken.']);
        }

        return $data;
    }
}
