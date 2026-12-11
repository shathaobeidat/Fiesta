<?php

namespace App\Http\Controllers\Admin;

use App\Http\Resources\TaxonomyResource;
use App\Models\EventType;
use App\Services\Media\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventTypeController extends TaxonomyController
{
    protected string $model = EventType::class;

    protected string $table = 'event_types';

    protected string $label = 'Event type';

    /**
     * POST /api/admin/event-types/{id}/image (multipart: image) — add or replace the photo shown
     * on the home page. Stored in event-types/{id}/; the old file is deleted when nothing else uses it.
     */
    public function storeImage(Request $request, int $id): JsonResponse
    {
        $record = EventType::findOrFail($id);
        $request->validate(['image' => ImageStore::rules()]);

        $old = $record->getRawOriginal('image_url');
        $record->forceFill(['image_url' => ImageStore::store($request->file('image'), "event-types/{$record->id}")])->save();
        ImageStore::deleteIfUnused($old);

        return response()->json(['message' => 'Image saved.', 'data' => new TaxonomyResource($record->loadCount('services'))]);
    }

    /** DELETE /api/admin/event-types/{id}/image — the home page then shows the fallback. */
    public function destroyImage(int $id): JsonResponse
    {
        $record = EventType::findOrFail($id);
        $old = $record->getRawOriginal('image_url');
        $record->forceFill(['image_url' => null])->save();
        ImageStore::deleteIfUnused($old);

        return response()->json(['message' => 'Image removed.', 'data' => new TaxonomyResource($record->loadCount('services'))]);
    }
}
