<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProductCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Minuman',
                'slug' => 'minuman',
                'description' => 'Berbagai jenis minuman dingin dan hangat',
                'products' => [
                    [
                        'sku' => 'MNM-001',
                        'barcode' => '899100100101',
                        'name' => 'Kopi Susu Gula Aren 250ml',
                        'purchase_price' => 10000,
                        'selling_price' => 18000,
                        'stock' => 35,
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-002',
                        'barcode' => '899100100102',
                        'name' => 'Es Teh Manis Jumbo',
                        'purchase_price' => 2000,
                        'selling_price' => 6000,
                        'stock' => 50,
                        'min_stock' => 15,
                    ],
                    [
                        'sku' => 'MNM-003',
                        'barcode' => '899100100103',
                        'name' => 'Air Mineral 600ml',
                        'purchase_price' => 2500,
                        'selling_price' => 4000,
                        'stock' => 4, // Low stock demo
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-004',
                        'barcode' => '899100100104',
                        'name' => 'Americano',
                        'purchase_price' => 6000,
                        'selling_price' => 18000,
                        'stock' => 60,
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-005',
                        'barcode' => '899100100105',
                        'name' => 'Cafe Latte',
                        'purchase_price' => 9000,
                        'selling_price' => 24000,
                        'stock' => 60,
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-006',
                        'barcode' => '899100100106',
                        'name' => 'Cappuccino',
                        'purchase_price' => 9000,
                        'selling_price' => 24000,
                        'stock' => 60,
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-007',
                        'barcode' => '899100100107',
                        'name' => 'Matcha Latte',
                        'purchase_price' => 10000,
                        'selling_price' => 26000,
                        'stock' => 40,
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-008',
                        'barcode' => '899100100108',
                        'name' => 'Chocolate Signature',
                        'purchase_price' => 9000,
                        'selling_price' => 24000,
                        'stock' => 40,
                        'min_stock' => 10,
                    ],
                    [
                        'sku' => 'MNM-009',
                        'barcode' => '899100100109',
                        'name' => 'Lemon Tea',
                        'purchase_price' => 4000,
                        'selling_price' => 15000,
                        'stock' => 50,
                        'min_stock' => 10,
                    ],
                ]
            ],
            [
                'name' => 'Makanan & Snack',
                'slug' => 'makanan-snack',
                'description' => 'Makanan berat, snack, dan camilan dari dapur',
                'products' => [
                    [
                        'sku' => 'MKN-001',
                        'barcode' => '899200200201',
                        'name' => 'Nasi Goreng Spesial Kasir',
                        'purchase_price' => 14000,
                        'selling_price' => 22000,
                        'stock' => 20,
                        'min_stock' => 5,
                    ],
                    [
                        'sku' => 'MKN-002',
                        'barcode' => '899200200202',
                        'name' => 'Keripik Kentang Balado 100g',
                        'purchase_price' => 7000,
                        'selling_price' => 12500,
                        'stock' => 25,
                        'min_stock' => 8,
                    ],
                    [
                        'sku' => 'MKN-003',
                        'barcode' => '899200200203',
                        'name' => 'Roti Bakar Cokelat Keju',
                        'purchase_price' => 9000,
                        'selling_price' => 15000,
                        'stock' => 12,
                        'min_stock' => 5,
                    ],
                    [
                        'sku' => 'MKN-004',
                        'barcode' => '899200200204',
                        'name' => 'Mie Goreng Jawa',
                        'purchase_price' => 12000,
                        'selling_price' => 25000,
                        'stock' => 25,
                        'min_stock' => 5,
                    ],
                    [
                        'sku' => 'MKN-005',
                        'barcode' => '899200200205',
                        'name' => 'Ayam Geprek Sambal Bawang',
                        'purchase_price' => 15000,
                        'selling_price' => 28000,
                        'stock' => 25,
                        'min_stock' => 5,
                    ],
                    [
                        'sku' => 'MKN-006',
                        'barcode' => '899200200206',
                        'name' => 'Kentang Goreng',
                        'purchase_price' => 7000,
                        'selling_price' => 18000,
                        'stock' => 30,
                        'min_stock' => 8,
                    ],
                    [
                        'sku' => 'MKN-007',
                        'barcode' => '899200200207',
                        'name' => 'Pisang Goreng Keju Cokelat',
                        'purchase_price' => 6000,
                        'selling_price' => 17000,
                        'stock' => 30,
                        'min_stock' => 8,
                    ],
                    [
                        'sku' => 'MKN-008',
                        'barcode' => '899200200208',
                        'name' => 'Dimsum Ayam (4 pcs)',
                        'purchase_price' => 9000,
                        'selling_price' => 20000,
                        'stock' => 30,
                        'min_stock' => 8,
                    ],
                ]
            ]
        ];

        foreach ($categories as $catData) {
            $products = $catData['products'];
            unset($catData['products']);

            $category = Category::firstOrCreate(
                ['slug' => $catData['slug']],
                $catData
            );

            foreach ($products as $prodData) {
                Product::firstOrCreate(
                    ['sku' => $prodData['sku']],
                    array_merge($prodData, [
                        'app_category_id' => $category->id,
                        'is_active' => true,
                        'station' => $category->slug === 'minuman' ? 'barista' : ($category->slug === 'makanan-snack' ? 'kitchen' : 'barista'),
                    ])
                );
            }
        }
    }
}
