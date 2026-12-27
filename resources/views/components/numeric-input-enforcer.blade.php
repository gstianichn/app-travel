<script>
/**
 * Global Numeric & Indonesian Phone Input Enforcer (TravelKu)
 * 1. Memastikan kolom numerik hanya menerima angka (0-9).
 * 2. Khusus kolom nomor telepon: wajib diawali '08', minimal 11 dan maksimal 13 digit angka.
 */
(function () {
    const PHONE_REGEX = /^08[0-9]{9,11}$/;

    function isPhoneTarget(el) {
        if (!el || el.tagName !== 'INPUT') return false;
        var type = (el.type || 'text').toLowerCase();
        if (type === 'hidden' || type === 'password' || type === 'radio' || type === 'checkbox' || type === 'file' || type === 'submit' || type === 'search') {
            return false;
        }

        var nameOrId = ((el.name || '') + ' ' + (el.id || '') + ' ' + (el.className || '')).toLowerCase();
        if (/(rekening|account_number|no_rek|nik|otp|promo|code|price|amount|capacity|search|^q$)/i.test(nameOrId)) {
            return false;
        }

        if (type === 'tel') {
            return true;
        }

        return /(phone|telepon|wa_number|whatsapp|emergency_contact_phone|no_hp|contact_phone)/i.test(nameOrId);
    }

    function isNumericTarget(el) {
        if (!el || el.tagName !== 'INPUT') return false;
        var type = (el.type || 'text').toLowerCase();
        if (type === 'hidden' || type === 'password' || type === 'radio' || type === 'checkbox' || type === 'file' || type === 'submit' || type === 'search') {
            return false;
        }

        if (type === 'tel' || el.getAttribute('inputmode') === 'numeric') {
            return true;
        }

        var pattern = el.getAttribute('pattern') || '';
        if (pattern.includes('[0-9]')) {
            return true;
        }

        var nameOrId = ((el.name || '') + ' ' + (el.id || '') + ' ' + (el.className || '')).toLowerCase();
        return /(phone|rekening|account_number|telepon|wa_number|whatsapp|emergency_contact|no_rek|nik)/i.test(nameOrId);
    }

    function getOrCreatePhoneErrorEl(el) {
        var next = el.nextElementSibling;
        if (next && next.classList && next.classList.contains('tk-phone-inline-error')) {
            return next;
        }
        var p = document.createElement('p');
        p.className = 'tk-phone-inline-error';
        p.style.cssText = 'margin: 4px 0 0; font-size: 12px; font-weight: 600; color: #b91c1c; display: none;';
        el.insertAdjacentElement('afterend', p);
        return p;
    }

    function validatePhoneInput(el, showVisualError) {
        if (!isPhoneTarget(el)) return true;

        var val = (el.value || '').trim();
        var errorMsg = '';

        if (val.length > 0) {
            if ((val.length === 1 && val !== '0') || (val.length >= 2 && !val.startsWith('08'))) {
                errorMsg = 'Nomor telepon tidak valid. Wajib diawali dengan 08.';
            } else if (val.length < 11 || val.length > 13) {
                errorMsg = 'Nomor telepon harus terdiri dari 11 sampai 13 digit angka.';
            } else if (!PHONE_REGEX.test(val)) {
                errorMsg = 'Nomor telepon tidak valid. Wajib diawali 08 dan terdiri dari 11–13 digit angka.';
            }
        }

        el.setCustomValidity(errorMsg);

        if (showVisualError) {
            var errEl = getOrCreatePhoneErrorEl(el);
            if (errorMsg) {
                errEl.textContent = errorMsg;
                errEl.style.display = 'block';
                el.setAttribute('aria-invalid', 'true');
            } else {
                errEl.textContent = '';
                errEl.style.display = 'none';
                el.removeAttribute('aria-invalid');
            }
        }

        return errorMsg === '';
    }

    function initPhoneAttributes(root) {
        (root || document).querySelectorAll('input').forEach(function (el) {
            if (!isPhoneTarget(el)) return;
            el.setAttribute('maxlength', '13');
            el.setAttribute('minlength', '11');
            el.setAttribute('pattern', '08[0-9]{9,11}');
            el.setAttribute('inputmode', 'numeric');
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initPhoneAttributes(document);
        });
    } else {
        initPhoneAttributes(document);
    }

    // Blokir pengetikan huruf, simbol, dan digit ke-14 pada kolom nomor telepon
    document.addEventListener('keydown', function (e) {
        var el = e.target;
        if (!isNumericTarget(el)) return;

        if (e.key === 'Backspace' || e.key === 'Delete' || e.key === 'Tab' || e.key === 'Enter' || e.key === 'Escape' ||
            e.key === 'ArrowLeft' || e.key === 'ArrowRight' || e.key === 'ArrowUp' || e.key === 'ArrowDown' ||
            e.key === 'Home' || e.key === 'End' || e.ctrlKey || e.metaKey || e.altKey) {
            return;
        }

        if (!/^[0-9]$/.test(e.key)) {
            e.preventDefault();
            return;
        }

        if (isPhoneTarget(el)) {
            var selectionLength = (el.selectionEnd || 0) - (el.selectionStart || 0);
            if (selectionLength === 0 && (el.value || '').length >= 13) {
                e.preventDefault();
            }
        }
    }, true);

    // Sanitasi instan saat ada input/perubahan data
    document.addEventListener('input', function (e) {
        var el = e.target;
        if (!isNumericTarget(el)) return;

        var clean = el.value.replace(/[^0-9]/g, '');
        if (isPhoneTarget(el) && clean.length > 13) {
            clean = clean.slice(0, 13);
        }
        if (el.value !== clean) {
            el.value = clean;
        }

        if (isPhoneTarget(el)) {
            validatePhoneInput(el, true);
        }
    }, true);

    document.addEventListener('blur', function (e) {
        var el = e.target;
        if (isPhoneTarget(el)) {
            validatePhoneInput(el, true);
        }
    }, true);

    // Sanitasi saat data di-paste dari clipboard
    document.addEventListener('paste', function (e) {
        var el = e.target;
        if (!isNumericTarget(el)) return;

        var clipboardData = e.clipboardData || window.clipboardData;
        if (!clipboardData) return;

        var pastedData = clipboardData.getData('text');
        if (!pastedData) return;

        var cleanData = pastedData.replace(/[^0-9]/g, '');
        if (isPhoneTarget(el) || pastedData !== cleanData) {
            e.preventDefault();
            var start = el.selectionStart || 0;
            var end = el.selectionEnd || 0;
            var val = el.value || '';
            var merged = val.slice(0, start) + cleanData + val.slice(end);
            if (isPhoneTarget(el)) {
                merged = merged.slice(0, 13);
            }
            el.value = merged;
            var caret = Math.min(start + cleanData.length, el.value.length);
            el.selectionStart = el.selectionEnd = caret;
            el.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }, true);

    // Pastikan form tidak terkirim jika ada nomor telepon tidak valid
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        var firstInvalidPhone = null;
        form.querySelectorAll('input').forEach(function (el) {
            if (!isPhoneTarget(el)) return;
            if (!validatePhoneInput(el, true) && !firstInvalidPhone) {
                firstInvalidPhone = el;
            }
        });

        if (firstInvalidPhone) {
            e.preventDefault();
            firstInvalidPhone.focus();
        }
    }, true);
})();
</script>
