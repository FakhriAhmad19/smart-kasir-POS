<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit()
    {
        $user = auth()->user();
        return view('profile.edit', compact('user'));
    }

    public function update(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('app_users', 'email')->ignore($user->id),
            ],
            // Changing the login email or password needs the current password,
            // so an unattended logged-in screen cannot take over the account.
            'current_password' => [
                'nullable',
                Rule::requiredIf(fn () => $request->filled('password') || strcasecmp((string) $request->email, $user->email) !== 0),
                'current_password',
            ],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], [
            'current_password.current_password' => 'Kata sandi lama yang Anda masukkan salah.',
            'current_password.required' => 'Masukkan kata sandi lama untuk mengganti email atau kata sandi.',
        ]);

        $user->name = $request->name;
        $user->email = $request->email;

        $passwordChanged = $request->filled('password');
        if ($passwordChanged) {
            $user->password = Hash::make($request->password);
        }

        $user->save();

        if ($passwordChanged) {
            // Sign out every other device that still has the old session.
            DB::table(config('session.table'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return redirect()->route('profile.edit')->with('success', 'Profil Anda berhasil diperbarui.');
    }
}
