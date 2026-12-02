<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_settings_update(): void
    {
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        $this->actingAs($owner)->post('/settings', [
            'store_name' => 'TOKO SERBA ADA',
            'store_address' => 'Jl. Pemuda No. 123',
            'store_phone' => '0811-2233-4455',
            'store_email' => 'toko@example.com',
            'receipt_footer_note' => 'Terima kasih telah berbelanja!',
            'tax_rate' => 10,
            'service_charge_rate' => 5,
            'prices_include_tax' => 1,
        ])->assertRedirect('/settings');

        $this->assertEquals('TOKO SERBA ADA', Setting::get('store_name'));
        $this->assertEquals('10', Setting::get('tax_rate'));
        $this->assertEquals('1', Setting::get('prices_include_tax'));
    }

    private function storeSettings(array $extra = []): array
    {
        return [
            'store_name' => 'Restoku',
            'store_address' => 'Jl. Pemuda No. 123',
            'store_phone' => '0811-2233-4455',
        ] + $extra;
    }

    public function test_owner_uploads_logo_and_it_becomes_the_browser_tab_icon(): void
    {
        Storage::fake('public');
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        $this->actingAs($owner)->post('/settings', $this->storeSettings([
            'store_logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ]))->assertRedirect('/settings')->assertSessionHasNoErrors();

        $path = Setting::get('store_logo');
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSee('<link rel="icon" href="' . Setting::logoUrl() . '">', false)
            ->assertSee('<img src="' . Setting::logoUrl() . '"', false);

        auth()->logout();
        $this->get('/login')->assertOk()
            ->assertSee('<link rel="icon" href="' . Setting::logoUrl() . '">', false);
    }

    public function test_replacing_logo_deletes_the_old_file(): void
    {
        Storage::fake('public');
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        $this->actingAs($owner)->post('/settings', $this->storeSettings([
            'store_logo' => UploadedFile::fake()->image('lama.png', 256, 256),
        ]));
        $oldPath = Setting::get('store_logo');

        $this->actingAs($owner)->post('/settings', $this->storeSettings([
            'store_logo' => UploadedFile::fake()->image('baru.webp', 256, 256),
        ]))->assertSessionHasNoErrors();

        $newPath = Setting::get('store_logo');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_removing_logo_deletes_file_and_restores_default_icon(): void
    {
        Storage::fake('public');
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        $this->actingAs($owner)->post('/settings', $this->storeSettings([
            'store_logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ]));
        $path = Setting::get('store_logo');

        $this->actingAs($owner)->post('/settings', $this->storeSettings([
            'remove_store_logo' => 1,
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Setting::get('store_logo'));
        Storage::disk('public')->assertMissing($path);
        $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSee('<link rel="icon" href="data:image/svg+xml,', false)
            ->assertSee('bi-cup-hot-fill', false);
    }

    public function test_saving_other_settings_keeps_the_logo(): void
    {
        Storage::fake('public');
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        $this->actingAs($owner)->post('/settings', $this->storeSettings([
            'store_logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ]));
        $path = Setting::get('store_logo');

        $this->actingAs($owner)->post('/settings', $this->storeSettings(['store_name' => 'Nama Baru']))
            ->assertSessionHasNoErrors();

        $this->assertSame($path, Setting::get('store_logo'));
        Storage::disk('public')->assertExists($path);
    }

    public function test_logo_must_be_a_raster_image(): void
    {
        Storage::fake('public');
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($owner)->post('/settings', $this->storeSettings(['store_logo' => $svg]))
            ->assertSessionHasErrors('store_logo');

        $tooBig = UploadedFile::fake()->image('besar.png', 256, 256)->size(1500);
        $this->actingAs($owner)->post('/settings', $this->storeSettings(['store_logo' => $tooBig]))
            ->assertSessionHasErrors('store_logo');

        $this->assertNull(Setting::get('store_logo'));
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_admin_cannot_change_the_logo(): void
    {
        Storage::fake('public');
        $this->seed();
        $admin = $this->demoUser('admin@smartkasir.com');

        $this->actingAs($admin)->post('/settings', $this->storeSettings([
            'store_logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ]))->assertForbidden();

        $this->assertNull(Setting::get('store_logo'));
    }
}
