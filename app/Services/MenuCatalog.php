<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * The sellable menu shared by the cashier POS, the waiter order screen and
 * the guest QR self-order page.
 */
class MenuCatalog
{
    /** Active, sellable products with their category and modifier groups. */
    public function products(): Collection
    {
        return Product::with(['category', 'modifierGroups.activeOptions'])
            ->where('is_active', true)
            ->where('is_raw_material', false)
            ->orderBy('name')
            ->get();
    }

    /**
     * Modifier definitions per product for the selection modal, keyed by
     * product id. Only products that actually have groups are included.
     */
    public function modifiers(Collection $products): Collection
    {
        return $products
            ->filter(fn ($p) => $p->modifierGroups->isNotEmpty())
            ->mapWithKeys(fn ($p) => [$p->id => $p->modifierGroups
                ->filter(fn ($g) => $g->activeOptions->isNotEmpty())
                ->map(fn ($g) => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'min' => $g->requiredMin(),
                    'max' => $g->max_select,
                    'label' => $g->selectionLabel(),
                    'options' => $g->activeOptions->map(fn ($o) => [
                        'id' => $o->id,
                        'name' => $o->name,
                        'price' => (float) $o->price,
                        'is_default' => $o->is_default,
                    ])->values(),
                ])->values()]);
    }

    /** Validation rules for the cart lines every order endpoint receives. */
    public static function itemRules(): array
    {
        return [
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:app_products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.modifier_option_ids' => 'nullable|array|max:50',
            'items.*.modifier_option_ids.*' => 'integer',
            'items.*.notes' => 'nullable|string|max:255',
        ];
    }
}
