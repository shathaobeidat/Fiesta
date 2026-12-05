<?php

namespace App\Http\Resources\Catalog;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A curated package. Original prices are the genuine service prices,
 * so the shown saving is always real.
 */
class PackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->items->map(function ($item) {
            $originalFils = Money::toFils($item->original_price) * $item->quantity;
            $priceFils = Money::toFils($item->agreed_price) * $item->quantity;

            return [
                'quantity' => $item->quantity,
                'original_unit_price' => Money::format(Money::toFils($item->original_price)),
                'unit_price' => Money::format(Money::toFils($item->agreed_price)),
                'original_total' => Money::format($originalFils),
                'total' => Money::format($priceFils),
                'original_fils' => $originalFils,
                'price_fils' => $priceFils,
                'service' => new ServiceCardResource($item->service),
            ];
        });

        $originalFils = $items->sum('original_fils');
        $priceFils = $items->sum('price_fils');
        $savingFils = $originalFils - $priceFils;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_ar' => $this->name_ar,
            'description' => $this->description,
            'description_ar' => $this->description_ar,
            'image_url' => $this->image_url,
            'guest_count' => $this->guest_count,
            'event_type' => $this->eventType ? new EventTypeResource($this->eventType) : null,
            'original_total' => Money::format($originalFils),
            'price' => Money::format($priceFils),
            'saving' => Money::format($savingFils),
            'saving_percent' => $originalFils > 0 ? round($savingFils * 100 / $originalFils) : 0,
            'currency' => config('fiesta.currency'),
            'items' => $items->map(fn ($i) => collect($i)->except(['original_fils', 'price_fils']))->values(),
        ];
    }
}
