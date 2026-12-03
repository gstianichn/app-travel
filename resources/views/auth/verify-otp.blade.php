@extends('layouts.auth')

@section('title', 'Verifikasi Kode OTP')

@section('content')
    <h1 class="au-title">Verifikasi Kode OTP</h1>
    <p class="au-lead">
        Masukkan 6 digit kode verifikasi yang telah dikirim ke <strong>{{ $email }}</strong>.
        @if (!empty($expiresAt))
            Kode ini berlaku selama <strong id="otp-countdown" data-expires-at="{{ $expiresAt->toIso8601String() }}">15:00</strong>.
        @else
            Kode ini berlaku selama <strong>15 menit</strong>.
        @endif
    </p>

    @if (session('status'))
        <div class="au-alert au-alert--ok" role="status">
            <p style="margin: 0; font-weight: 700;">{{ session('status') }}</p>
        </div>
    @endif

    @if ($errors->any())
        <div class="au-alert au-alert--error" role="alert">
            <p style="margin: 0; font-weight: 700;">{{ $errors->first() }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('password.otp.check') }}" class="au-form" data-auth-form>
        @csrf
        <input type="hidden" name="email" value="{{ $email }}">

        <div class="au-field">
            <label for="otp-digit-0">Kode Verifikasi (6 Digit Angka)</label>
            <input type="hidden" id="otp" name="otp" value="{{ old('otp') }}" maxlength="6">

            @php
                $oldOtp = preg_replace('/[^0-9]/', '', (string) old('otp', ''));
            @endphp
            <div class="otp-boxes" id="otp-boxes" role="group" aria-label="Kode Verifikasi 6 Digit">
                @for ($i = 0; $i < 6; $i++)
                    <input
                        type="tel"
                        id="otp-digit-{{ $i }}"
                        class="otp-box"
                        value="{{ $oldOtp[$i] ?? '' }}"
                        maxlength="1"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                        aria-label="Digit {{ $i + 1 }} dari 6"
                        data-otp-index="{{ $i }}"
                        {{ $i === 0 ? 'autofocus' : '' }}
                        @error('otp') aria-invalid="true" aria-describedby="otp-error" @enderror
                    >
                @endfor
            </div>

            @error('otp')
                <p class="au-field-error" id="otp-error">{{ $message }}</p>
            @enderror
            <p style="font-size: 0.82rem; color: #4B6358; margin: 6px 0 0 0;">
                Hanya angka 0-9. Anda juga bisa langsung menempel (paste) 6 digit kode dari email.
            </p>
        </div>

        <style>
            .otp-boxes {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-top: 6px;
            }
            .otp-box {
                width: 44px;
                height: 46px;
                text-align: center;
                font-size: 1.2rem;
                font-weight: 800;
                font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                color: #0C392F;
                background: #FFFFFF;
                border: 1.5px solid #C8D6CE;
                border-radius: 10px;
                outline: none;
                transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
                padding: 0;
            }
            .otp-box:focus {
                border-color: #0C7950;
                box-shadow: 0 0 0 3px rgba(12, 121, 80, 0.16);
                background: #F6FBF8;
            }
            .otp-box.is-filled {
                border-color: #0C7950;
            }
            @media (max-width: 420px) {
                .otp-boxes { gap: 6px; }
                .otp-box { width: 40px; height: 42px; font-size: 1.1rem; border-radius: 8px; }
            }
        </style>

        <button type="submit" class="au-btn" data-label="Verifikasi Kode OTP" data-busy-label="Memverifikasi OTP...">
            <span class="au-btn-spinner" aria-hidden="true"></span>
            <span data-label>Verifikasi Kode OTP</span>
        </button>
    </form>

    <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #E0E7E3; display: grid; gap: 12px; text-align: center;">
        <p style="margin: 0; font-size: 0.9rem; color: #4B6358;">
            Tidak menerima email atau kode kedaluwarsa?
        </p>

        <form method="POST" action="{{ route('password.otp.resend') }}" data-auth-form>
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">
            <button
                type="submit"
                id="resend-otp-btn"
                class="au-link"
                style="background: none; border: none; cursor: pointer; font-weight: 800; font-size: 0.92rem;"
                data-label="Kirim Ulang Kode OTP"
                data-busy-label="Mengirim ulang..."
                @if (!empty($resendAvailableAt)) data-resend-at="{{ $resendAvailableAt->toIso8601String() }}" @endif
            >
                Kirim Ulang Kode OTP
            </button>
        </form>

        <p style="margin: 4px 0 0 0; font-size: 0.88rem;">
            Salah alamat email? <a href="{{ route('password.request') }}" class="au-link">Ganti email</a>
        </p>
    </div>

    <script>
        (function () {
            // 6-digit OTP boxes logic (auto-advance, backspace, arrow keys, paste)
            var hiddenOtp = document.getElementById('otp');
            var boxes = Array.prototype.slice.call(document.querySelectorAll('.otp-box'));

            function syncOtpValue() {
                if (!hiddenOtp) return;
                var code = boxes.map(function (b) { return b.value || ''; }).join('');
                hiddenOtp.value = code;
                boxes.forEach(function (b) {
                    b.classList.toggle('is-filled', b.value !== '');
                });
            }

            boxes.forEach(function (box, idx) {
                box.addEventListener('input', function () {
                    var digits = (box.value || '').replace(/[^0-9]/g, '');
                    if (digits.length > 1) {
                        for (var i = 0; i < digits.length && (idx + i) < boxes.length; i++) {
                            boxes[idx + i].value = digits[i];
                        }
                        var nextIdx = Math.min(boxes.length - 1, idx + digits.length);
                        boxes[nextIdx].focus();
                    } else {
                        box.value = digits;
                        if (digits && idx < boxes.length - 1) {
                            boxes[idx + 1].focus();
                        }
                    }
                    syncOtpValue();
                });

                box.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' && !box.value && idx > 0) {
                        boxes[idx - 1].value = '';
                        boxes[idx - 1].focus();
                        syncOtpValue();
                    } else if (e.key === 'ArrowLeft' && idx > 0) {
                        e.preventDefault();
                        boxes[idx - 1].focus();
                    } else if (e.key === 'ArrowRight' && idx < boxes.length - 1) {
                        e.preventDefault();
                        boxes[idx + 1].focus();
                    }
                });

                box.addEventListener('paste', function (e) {
                    e.preventDefault();
                    var pasted = (e.clipboardData || window.clipboardData).getData('text') || '';
                    var digits = pasted.replace(/[^0-9]/g, '').slice(0, boxes.length);
                    if (!digits) return;
                    for (var i = 0; i < boxes.length; i++) {
                        boxes[i].value = digits[i] || '';
                    }
                    var focusIdx = Math.min(boxes.length - 1, digits.length - 1);
                    if (focusIdx >= 0) boxes[focusIdx].focus();
                    syncOtpValue();
                });

                box.addEventListener('focus', function () {
                    box.select();
                });
            });

            syncOtpValue();

            var countdownEl = document.getElementById('otp-countdown');
            if (countdownEl) {
                var expiresAt = Date.parse(countdownEl.getAttribute('data-expires-at'));
                if (!isNaN(expiresAt)) {
                    function tickExpiry() {
                        var remaining = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
                        if (remaining <= 0) {
                            countdownEl.textContent = 'Kedaluwarsa';
                            countdownEl.style.color = '#A3341F';
                            return;
                        }
                        var mins = String(Math.floor(remaining / 60)).padStart(2, '0');
                        var secs = String(remaining % 60).padStart(2, '0');
                        countdownEl.textContent = mins + ':' + secs;
                    }
                    tickExpiry();
                    setInterval(tickExpiry, 1000);
                }
            }

            var resendBtn = document.getElementById('resend-otp-btn');
            if (resendBtn && resendBtn.getAttribute('data-resend-at')) {
                var resendAt = Date.parse(resendBtn.getAttribute('data-resend-at'));
                if (!isNaN(resendAt)) {
                    function tickResend() {
                        var wait = Math.max(0, Math.ceil((resendAt - Date.now()) / 1000));
                        if (wait > 0) {
                            resendBtn.disabled = true;
                            resendBtn.style.opacity = '0.55';
                            resendBtn.style.cursor = 'not-allowed';
                            resendBtn.textContent = 'Kirim Ulang Kode OTP (' + wait + 'd)';
                        } else {
                            resendBtn.disabled = false;
                            resendBtn.style.opacity = '1';
                            resendBtn.style.cursor = 'pointer';
                            resendBtn.textContent = 'Kirim Ulang Kode OTP';
                        }
                    }
                    tickResend();
                    setInterval(tickResend, 1000);
                }
            }
        })();
    </script>
@endsection

