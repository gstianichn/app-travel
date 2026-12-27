<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\BookingAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class RegisterController extends Controller
{
    public function create(Request $request)
    {
        // Same as the login page: ?redirect= brings the passenger back to the booking they were on.
        $redirect = $request->query('redirect') ?? $request->input('redirect');

        if (is_string($redirect) && ! empty($redirect)) {
            if (Str::startsWith($redirect, '/') && ! Str::startsWith($redirect, '//')) {
                $request->session()->put('url.intended', url($redirect));
            } elseif (Str::startsWith($redirect, url('/'))) {
                $request->session()->put('url.intended', $redirect);
            }
        }

        return view('auth.register');
    }

    public function store(Request $request, BookingAccess $bookingAccess)
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'email' => [
                'required',
                'email',
                'max:150',
                'unique:users,email',
            ],

            'phone' => [
                'nullable',
                'string',
                'min:11',
                'max:13',
                'regex:/^08[0-9]{9,11}$/',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ], [
            'email.unique' => 'Email sudah terdaftar.',
            'phone.regex' => 'Nomor telepon tidak valid. Wajib diawali 08 dan terdiri dari 11–13 digit angka.',
            'phone.min' => 'Nomor telepon minimal 11 digit angka.',
            'phone.max' => 'Nomor telepon maksimal 13 digit angka.',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => 'user',
        ]);

        Auth::login($user);

        $request->session()->regenerate();

        $bookingAccess->claimFor($user);

        $redirect = $request->input('redirect');
        if (is_string($redirect) && ! empty($redirect)) {
            if (Str::startsWith($redirect, '/') && ! Str::startsWith($redirect, '//')) {
                $request->session()->put('url.intended', url($redirect));
            } elseif (Str::startsWith($redirect, url('/'))) {
                $request->session()->put('url.intended', $redirect);
            }
        }

        return redirect()->intended(route('dashboard.user.index'));
    }
}
