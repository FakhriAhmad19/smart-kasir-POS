<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    public function index()
    {
        $settings = [
            'store_name' => Setting::get('store_name', 'Restoku'),
            'store_address' => Setting::get('store_address', 'Jl. Raya Utama No. 88, Indonesia'),
            'store_phone' => Setting::get('store_phone', '0812-3456-7890'),
            'store_email' => Setting::get('store_email', 'info@smartkasir.com'),
            'receipt_footer_note' => Setting::get('receipt_footer_note', "*** TERIMA KASIH ***\nBarang yang sudah dibeli tidak dapat ditukar/dikembalikan."),
            'tax_rate' => Setting::get('tax_rate', '0'),
            'service_charge_rate' => Setting::get('service_charge_rate', '0'),
            'prices_include_tax' => Setting::get('prices_include_tax', '0'),
            'has_supervisor_pin' => filled(Setting::get('supervisor_pin_hash')),
            'store_logo_url' => Setting::logoUrl(),
        ];

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'store_name' => 'required|string|max:255',
            'store_address' => 'required|string|max:500',
            'store_phone' => 'required|string|max:50',
            'store_email' => 'nullable|email|max:255',
            'receipt_footer_note' => 'nullable|string|max:500',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'service_charge_rate' => 'nullable|numeric|min:0|max:100',
            'prices_include_tax' => 'nullable|boolean',
            'supervisor_pin' => 'nullable|digits_between:4,8',
            // Raster formats only: an SVG served from our own origin could carry script.
            'store_logo' => 'nullable|image|mimes:jpeg,png,webp|max:1024',
            'remove_store_logo' => 'nullable|boolean',
        ]);

        $this->updateLogo($request);

        Setting::set('store_name', $request->store_name);
        Setting::set('store_address', $request->store_address);
        Setting::set('store_phone', $request->store_phone);
        Setting::set('store_email', $request->store_email);
        Setting::set('receipt_footer_note', $request->receipt_footer_note);
        Setting::set('tax_rate', (string) ($request->input('tax_rate') ?? '0'));
        Setting::set('service_charge_rate', (string) ($request->input('service_charge_rate') ?? '0'));
        Setting::set('prices_include_tax', $request->boolean('prices_include_tax') ? '1' : '0');
        if ($request->filled('supervisor_pin')) {
            Setting::set('supervisor_pin_hash', Hash::make($request->supervisor_pin));
        }

        return redirect()->route('settings.index')->with('success', 'Pengaturan profil toko & struk berhasil diperbarui!');
    }

    /**
     * Save a newly uploaded logo or remove the current one. The previous file is
     * deleted only after the new path is stored, so a failed upload never leaves
     * the store without its logo.
     */
    private function updateLogo(Request $request): void
    {
        $oldLogo = Setting::get('store_logo');

        if ($request->hasFile('store_logo')) {
            Setting::set('store_logo', $request->file('store_logo')->store('branding', 'public'));
        } elseif ($request->boolean('remove_store_logo') && $oldLogo) {
            Setting::set('store_logo', null);
        } else {
            return;
        }

        if ($oldLogo) {
            Storage::disk('public')->delete($oldLogo);
        }
    }
}
