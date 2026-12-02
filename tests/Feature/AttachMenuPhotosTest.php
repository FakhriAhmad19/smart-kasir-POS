<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachMenuPhotosTest extends TestCase
{
    use RefreshDatabase;

    public function test_attaches_by_name_and_keeps_existing_photos(): void
    {
        // The real photos are not in git; use a throwaway source folder.
        $from = storage_path('framework/testing/menu-photos');
        File::ensureDirectoryExists($from);
        File::put($from . '/americano.jpg', 'fake-jpeg');
        File::put($from . '/cafe-latte.jpg', 'fake-jpeg');

        Storage::fake('public');
        $this->seed();
        $americano = Product::where('name', 'Americano')->firstOrFail();
        $latte = Product::where('name', 'Cafe Latte')->firstOrFail();
        $latte->update(['image' => 'products/own-upload.jpg']);

        $this->artisan('menu:attach-photos', ['--dry-run' => true, '--from' => $from])->assertSuccessful();
        $this->assertNull($americano->fresh()->image);

        $this->artisan('menu:attach-photos', ['--from' => $from])->assertSuccessful();

        $this->assertSame('products/americano.jpg', $americano->fresh()->image);
        Storage::disk('public')->assertExists('products/americano.jpg');
        // The store's own photo is not replaced without --force.
        $this->assertSame('products/own-upload.jpg', $latte->fresh()->image);

        File::deleteDirectory($from);
    }
}
