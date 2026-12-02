<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Gives the demo menu its bundled photos (resources/menu-photos, free
 * Unsplash images). The photos are not in git: scripts/build-deploy.sh copies
 * them into the deploy package. Products are matched by name; a product that already
 * has a photo keeps it unless --force is given, so the store's own uploads
 * are never replaced. Safe to run more than once.
 */
class AttachMenuPhotos extends Command
{
    protected $signature = 'menu:attach-photos
        {--dry-run : Tampilkan apa yang akan dipasang tanpa mengubah apa pun}
        {--force : Ganti juga foto produk yang sudah ada}
        {--from= : Folder sumber foto (bawaan: resources/menu-photos)}';

    protected $description = 'Pasang foto menu bawaan ke produk dengan nama yang sama';

    /** Bundled file => product name it belongs to. */
    public const PHOTOS = [
        'kopi-susu-gula-aren.jpg' => 'Kopi Susu Gula Aren 250ml',
        'es-teh-manis.jpg' => 'Es Teh Manis Jumbo',
        'air-mineral.jpg' => 'Air Mineral 600ml',
        'nasi-goreng.jpg' => 'Nasi Goreng Spesial Kasir',
        'keripik-kentang.jpg' => 'Keripik Kentang Balado 100g',
        'roti-bakar-cokelat.jpg' => 'Roti Bakar Cokelat Keju',
        'americano.jpg' => 'Americano',
        'cafe-latte.jpg' => 'Cafe Latte',
        'cappuccino.jpg' => 'Cappuccino',
        'matcha-latte.jpg' => 'Matcha Latte',
        'chocolate-signature.jpg' => 'Chocolate Signature',
        'lemon-tea.jpg' => 'Lemon Tea',
        'mie-goreng-jawa.jpg' => 'Mie Goreng Jawa',
        'ayam-geprek.jpg' => 'Ayam Geprek Sambal Bawang',
        'kentang-goreng.jpg' => 'Kentang Goreng',
        'pisang-goreng.jpg' => 'Pisang Goreng Keju Cokelat',
        'dimsum-ayam.jpg' => 'Dimsum Ayam (4 pcs)',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $disk = Storage::disk('public');
        $from = rtrim($this->option('from') ?: resource_path('menu-photos'), '/');
        $attached = $kept = $missing = 0;
        $rows = [];

        foreach (self::PHOTOS as $file => $name) {
            $source = $from . '/' . $file;
            $products = Product::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->get();

            if (! is_file($source) || $products->isEmpty()) {
                $missing++;
                $rows[] = [$name, '-', is_file($source) ? 'Produk tidak ditemukan' : 'File foto tidak ada'];
                continue;
            }

            foreach ($products as $product) {
                if ($product->image && ! $force) {
                    $kept++;
                    $rows[] = [$name, "#{$product->id}", 'Dilewati, sudah punya foto'];
                    continue;
                }

                if (! $dryRun) {
                    $path = 'products/' . $file;
                    $disk->put($path, file_get_contents($source));
                    // Remove the replaced upload unless another product still uses it.
                    if ($product->image && $product->image !== $path
                        && ! Product::where('image', $product->image)->whereKeyNot($product->id)->exists()) {
                        $disk->delete($product->image);
                    }
                    $product->update(['image' => $path]);
                }
                $attached++;
                $rows[] = [$name, "#{$product->id}", $dryRun ? 'Akan dipasang' : 'Dipasang'];
            }
        }

        $this->table(['Menu', 'Produk', 'Hasil'], $rows);
        $this->info(($dryRun ? 'Simulasi: ' : '') . "{$attached} dipasang, {$kept} dilewati, {$missing} tidak cocok.");
        if (! $dryRun && $attached && ! is_link(public_path('storage')) && ! is_dir(public_path('storage'))) {
            $this->warn('Folder public/storage belum ada: jalankan php artisan storage:link agar foto tampil.');
        }

        return self::SUCCESS;
    }
}
