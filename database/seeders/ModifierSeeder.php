<?php

namespace Database\Seeders;

use App\Models\ModifierGroup;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ModifierSeeder extends Seeder
{
    /**
     * Demo cafe modifiers attached to the coffee / tea menu.
     */
    public function run(): void
    {
        $groups = [
            [
                'group' => ['name' => 'Ukuran', 'is_required' => true, 'min_select' => 1, 'max_select' => 1, 'sort_order' => 1],
                'options' => [
                    ['name' => 'Regular', 'price' => 0, 'is_default' => true],
                    ['name' => 'Large', 'price' => 5000],
                ],
            ],
            [
                'group' => ['name' => 'Penyajian', 'is_required' => true, 'min_select' => 1, 'max_select' => 1, 'sort_order' => 2],
                'options' => [
                    ['name' => 'Ice', 'price' => 0, 'is_default' => true],
                    ['name' => 'Hot', 'price' => 0],
                ],
            ],
            [
                'group' => ['name' => 'Level Gula', 'is_required' => true, 'min_select' => 1, 'max_select' => 1, 'sort_order' => 3],
                'options' => [
                    ['name' => 'Normal Sugar', 'price' => 0, 'is_default' => true],
                    ['name' => 'Less Sugar', 'price' => 0],
                    ['name' => 'No Sugar', 'price' => 0],
                ],
            ],
            [
                'group' => ['name' => 'Topping', 'is_required' => false, 'min_select' => 0, 'max_select' => 3, 'sort_order' => 4],
                'options' => [
                    ['name' => 'Extra Shot Espresso', 'price' => 5000],
                    ['name' => 'Boba', 'price' => 4000],
                    ['name' => 'Whipped Cream', 'price' => 3000],
                ],
            ],
        ];

        // Kitchen modifiers for the main dishes.
        $groups[] = [
            'group' => ['name' => 'Level Pedas', 'is_required' => true, 'min_select' => 1, 'max_select' => 1, 'sort_order' => 5],
            'options' => [
                ['name' => 'Tidak Pedas', 'price' => 0, 'is_default' => true],
                ['name' => 'Sedang', 'price' => 0],
                ['name' => 'Pedas', 'price' => 0],
                ['name' => 'Extra Pedas', 'price' => 0],
            ],
        ];
        $groups[] = [
            'group' => ['name' => 'Tambahan', 'is_required' => false, 'min_select' => 0, 'max_select' => 3, 'sort_order' => 6],
            'options' => [
                ['name' => 'Telur Ceplok', 'price' => 4000],
                ['name' => 'Keju Parut', 'price' => 3000],
                ['name' => 'Nasi Tambah', 'price' => 5000],
            ],
        ];

        $groupIds = [];
        foreach ($groups as $def) {
            $group = ModifierGroup::updateOrCreate(['name' => $def['group']['name']], $def['group']);
            foreach ($def['options'] as $i => $opt) {
                $group->options()->updateOrCreate(
                    ['name' => $opt['name']],
                    $opt + ['sort_order' => $i, 'is_default' => false, 'is_active' => true]
                );
            }
            $groupIds[$def['group']['name']] = $group->id;
        }

        $attach = fn (string $sku, array $names) => Product::where('sku', $sku)->first()?->modifierGroups()->syncWithoutDetaching(
            collect($names)->mapWithKeys(fn ($n, $i) => [$groupIds[$n] => ['sort_order' => $i]])->all()
        );

        // Coffee gets the full set; iced tea only size and sugar level.
        $attach('MNM-001', ['Ukuran', 'Penyajian', 'Level Gula', 'Topping']);
        $attach('MNM-002', ['Ukuran', 'Level Gula']);

        // Rest of the cafe menu.
        foreach (['MNM-004', 'MNM-005', 'MNM-006', 'MNM-007', 'MNM-008'] as $sku) {
            $attach($sku, ['Ukuran', 'Penyajian', 'Level Gula', 'Topping']);
        }
        $attach('MNM-009', ['Ukuran', 'Penyajian', 'Level Gula']);
        $attach('MKN-001', ['Level Pedas', 'Tambahan']);
        $attach('MKN-004', ['Level Pedas', 'Tambahan']);
        $attach('MKN-005', ['Level Pedas', 'Tambahan']);
        $attach('MKN-006', ['Tambahan']);
    }
}
