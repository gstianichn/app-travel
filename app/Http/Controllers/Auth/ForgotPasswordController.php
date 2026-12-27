<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\ResetPasswordOtpMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ForgotPasswordController extends Controller
{
    private const OTP_EXPIRES_MINUTES = 15;

    private const RESEND_COOLDOWN_SECONDS = 60;

    /**
     * Menampilkan form lupa password.
     */
    public function create()
    {
        return view('auth.forgot-password');
    }

    /**
     * Endpoint Request OTP:
     * Validasi input email, generate 6 digit OTP acak, simpan ke database (expired 15 menit),
     * dan kirim OTP ke email user melalui SMTP.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        if (! $user) {
            $errorMessage = 'Email tersebut belum terdaftar. Pastikan Anda memasukkan alamat email yang terdaftar di TravelKu.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['email' => [$errorMessage]],
                ], 422);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $errorMessage]);
        }

        if (in_array($user->status, ['inactive', 'blocked'], true)) {
            $errorMessage = 'Akun Anda sedang dinonaktifkan atau diblokir. Hubungi Customer Service untuk bantuan.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['email' => [$errorMessage]],
                ], 422);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $errorMessage]);
        }

        // Generate 6 digit OTP acak
        $otp = sprintf('%06d', random_int(0, 999999));
        $initialToken = Str::random(60);
        $expiresAt = Carbon::now()->addMinutes(15);

        // Simpan OTP dan waktu kedaluwarsa 15 menit ke database
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => $initialToken,
                'otp' => $otp,
                'created_at' => Carbon::now(),
                'expires_at' => $expiresAt,
                'verified_at' => null,
            ]
        );

        // Pastikan SMTP aktif di luar environment unit test (tidak pakai driver 'log')
        if ((string) config('mail.default') === 'log' && ! app()->runningUnitTests()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            $errorMessage = 'Pengiriman email Gmail belum aktif (MAIL_MAILER masih "log"). Lengkapi MAIL_USERNAME dan App Password Gmail di file .env lalu jalankan php artisan config:clear.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['email' => [$errorMessage]],
                ], 500);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $errorMessage]);
        }

        // Kirim OTP via SMTP Mail secara real-time (sinkron)
        $mailSent = false;
        try {
            Mail::to($user->email)->send(new ResetPasswordOtpMail($user, $otp, 15));
            $mailSent = true;
        } catch (Throwable $exception) {
            Log::error('Gagal mengirim email OTP reset password ke pengguna', [
                'email' => $user->email,
                'mailer' => config('mail.default'),
                'message' => $exception->getMessage(),
            ]);
        }

        if (! $mailSent) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            $errorMessage = 'Gagal mengirim email OTP ke '.$user->email.'. Pastikan MAIL_USERNAME dan App Password 16 digit Gmail di file .env sudah benar.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['email' => [$errorMessage]],
                ], 500);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $errorMessage]);
        }

        $statusMessage = "Kode verifikasi (OTP) 6 digit telah dikirim ke email {$user->email}. Silakan periksa Inbox atau folder Spam Gmail Anda (berlaku 15 menit).";

        session([
            'reset_email' => $user->email,
            'otp_sent_to' => $user->email,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $statusMessage,
                'email' => $user->email,
                'mail_sent' => true,
                'redirect_url' => route('password.otp.verify', ['email' => $user->email]),
            ]);
        }

        return redirect()->route('password.otp.verify', ['email' => $user->email])
            ->with('status', $statusMessage)
            ->with('otp_sent_to', $user->email);
    }

    /**
     * Halaman Verifikasi OTP:
     * Menampilkan form input kode verifikasi 6 digit angka.
     */
    public function showVerifyOtp(Request $request)
    {
        $email = strtolower(trim($request->query('email', (string) (session('otp_sent_to') ?: session('reset_email')))));

        if (! $email) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'Silakan masukkan email Anda terlebih dahulu untuk meminta kode OTP.']);
        }

        $record = DB::table('password_reset_tokens')->where('email', $email)->first();
        if (! $record) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'Permintaan reset password belum ditemukan. Silakan masukkan email Anda.']);
        }

        return view('auth.verify-otp', [
            'email' => $email,
            'expiresAt' => $record->expires_at ? Carbon::parse($record->expires_at) : null,
            'resendAvailableAt' => $record->created_at
                ? Carbon::parse($record->created_at)->addSeconds(self::RESEND_COOLDOWN_SECONDS)
                : null,
        ]);
    }

    /**
     * Endpoint Validasi OTP:
     * Cek apakah kombinasi email dan OTP valid, serta pastikan batas waktu 15 menit belum terlewati.
     */
    public function verifyOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'string', 'digits:6'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'otp.required' => 'Kode OTP 6 digit wajib diisi.',
            'otp.digits' => 'Kode OTP harus berupa 6 digit angka.',
        ]);

        $email = strtolower(trim($validated['email']));
        $otp = trim($validated['otp']);

        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $record) {
            $errorMessage = 'Permintaan reset password tidak ditemukan. Silakan kirim ulang kode OTP.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['otp' => [$errorMessage]],
                ], 422);
            }

            return back()
                ->withInput($request->only('email', 'otp'))
                ->withErrors(['otp' => $errorMessage]);
        }

        // Tolak jika OTP sudah pernah digunakan
        if ($record->verified_at !== null || empty($record->otp)) {
            $errorMessage = 'Kode OTP ini sudah digunakan. Silakan minta kode OTP baru jika masih diperlukan.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['otp' => [$errorMessage]],
                ], 422);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['otp' => $errorMessage]);
        }

        // Cek kedaluwarsa 15 menit
        if ($record->expires_at && Carbon::parse($record->expires_at)->isPast()) {
            $errorMessage = 'Kode OTP telah kedaluwarsa (melebihi batas waktu 15 menit). Silakan minta kode OTP baru.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'expired' => true,
                    'errors' => ['otp' => [$errorMessage]],
                ], 422);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['otp' => $errorMessage]);
        }

        // Cek kecocokan OTP
        if (! hash_equals((string) $record->otp, (string) $otp)) {
            $errorMessage = 'Kode verifikasi (OTP) tidak sesuai. Pastikan 6 digit angka yang Anda masukkan benar.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'errors' => ['otp' => [$errorMessage]],
                ], 422);
            }

            return back()
                ->withInput($request->only('email', 'otp'))
                ->withErrors(['otp' => $errorMessage]);
        }

        // OTP Valid: hapus nilai OTP agar sekali pakai, buat verified reset token, dan tandai verified_at
        $verifiedToken = Str::random(64);
        DB::table('password_reset_tokens')
            ->where('email', $email)
            ->update([
                'token' => $verifiedToken,
                'otp' => null,
                'verified_at' => Carbon::now(),
            ]);

        session([
            'password_reset_verified_email' => $email,
            'password_reset_token' => $verifiedToken,
        ]);

        $resetUrl = route('password.reset', [
            'token' => $verifiedToken,
            'email' => $email,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kode OTP berhasil diverifikasi.',
                'token' => $verifiedToken,
                'redirect_url' => $resetUrl,
            ]);
        }

        return redirect()->to($resetUrl)
            ->with('status', 'Kode OTP berhasil diverifikasi. Silakan atur password baru Anda.');
    }

    /**
     * Kirim ulang kode OTP dengan pembatasan jeda (cooldown 60 detik).
     */
    public function resendOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if ($record && $record->created_at) {
            $availableAt = Carbon::parse($record->created_at)->addSeconds(self::RESEND_COOLDOWN_SECONDS);
            $remaining = (int) now()->diffInSeconds($availableAt, false);

            if ($remaining > 0) {
                $errorMessage = "Mohon tunggu {$remaining} detik sebelum mengirim ulang kode OTP.";

                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $errorMessage,
                        'retry_after' => $remaining,
                        'errors' => ['otp' => [$errorMessage]],
                    ], 429);
                }

                return back()->withErrors(['otp' => $errorMessage]);
            }
        }

        return $this->store($request);
    }
}
