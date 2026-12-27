<style>
    .pf-card { max-width: 820px; background: #fff; border: 1px solid #e2eae6; border-radius: 16px; padding: 24px; }
    .pf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .pf-full { grid-column: 1 / -1; }
    .pf-field { display: flex; flex-direction: column; gap: 6px; }
    .pf-field label { font-size: 13px; font-weight: 700; color: #1e293b; }
    .pf-field input, .pf-field select, .pf-field textarea { width: 100%; padding: 10px 12px; border-radius: 10px; border: 1px solid #cbd5e1; font-size: 13.5px; color: #17221d; background: #fff; font-family: inherit; }
    .pf-field input:focus, .pf-field select:focus, .pf-field textarea:focus { outline: 2px solid rgba(8, 127, 85, 0.25); border-color: #087f55; }
    .pf-help { font-size: 12px; color: #64748b; }
    .pf-error { font-size: 12px; font-weight: 600; color: #be123c; }
    .pf-checks { display: flex; flex-wrap: wrap; gap: 18px; padding-top: 6px; }
    .pf-check { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #1e293b; cursor: pointer; }
    .pf-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 22px; padding-top: 16px; border-top: 1px solid #e2eae6; }
    .pf-btn { display: inline-flex; align-items: center; justify-content: center; padding: 10px 18px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none; border: 1px solid transparent; cursor: pointer; }
    .pf-btn--primary { background: #087f55; color: #fff; }
    .pf-btn--primary:hover { background: #066b47; }
    .pf-btn--ghost { background: #fff; color: #334155; border-color: #d7e3dd; }
    @media (max-width: 640px) { .pf-grid { grid-template-columns: 1fr; } }
</style>

@if ($errors->any())
    <div style="max-width: 820px; margin-bottom: 16px; padding: 12px 16px; border-radius: 12px; border: 1px solid #fecdd3; background: #fff1f2; color: #9f1239; font-size: 13px;">
        <strong>Periksa kembali isian form:</strong>
        <ul style="margin: 6px 0 0 18px;">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $action }}" class="pf-card">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="pf-grid">
        <div class="pf-field">
            <label for="code">Kode Promo *</label>
            <input type="text" id="code" name="code" value="{{ old('code', $promo->code) }}" placeholder="CONTOH: LIBURAN25" maxlength="50" required style="text-transform: uppercase; font-family: ui-monospace, SFMono-Regular, monospace; font-weight: 700;">
            <span class="pf-help">Huruf kapital, angka, strip (-), atau underscore (_).</span>
            @error('code') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="title">Judul Promo *</label>
            <input type="text" id="title" name="title" value="{{ old('title', $promo->title) }}" placeholder="Liburan Hemat Minibus" maxlength="150" required>
            @error('title') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field pf-full">
            <label for="description">Deskripsi (opsional)</label>
            <textarea id="description" name="description" rows="2" placeholder="Keterangan promo untuk ditampilkan di kartu Beranda penumpang">{{ old('description', $promo->description) }}</textarea>
            @error('description') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="discount_type">Jenis Diskon *</label>
            <select id="discount_type" name="discount_type" required>
                <option value="fixed" @selected(old('discount_type', $promo->discount_type) === 'fixed')>Nominal Tetap (Rp)</option>
                <option value="percent" @selected(old('discount_type', $promo->discount_type) === 'percent')>Persentase (%)</option>
            </select>
            @error('discount_type') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="discount_value">Nilai Diskon *</label>
            <input type="number" id="discount_value" name="discount_value" value="{{ old('discount_value', $promo->discount_value) }}" min="0.01" step="0.01" required>
            <span class="pf-help">Isi nominal rupiah (mis. 20000) atau persen (mis. 25).</span>
            @error('discount_value') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field" id="max-discount-field">
            <label for="max_discount">Maksimal Diskon (Rp, untuk persen)</label>
            <input type="number" id="max_discount" name="max_discount" value="{{ old('max_discount', $promo->max_discount) }}" min="0" step="1000" placeholder="Contoh: 50000">
            @error('max_discount') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="min_transaction">Minimum Transaksi (Rp) *</label>
            <input type="number" id="min_transaction" name="min_transaction" value="{{ old('min_transaction', $promo->min_transaction ?? 0) }}" min="0" step="1000" required>
            @error('min_transaction') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="applicable_route">Pembatasan Rute (opsional)</label>
            <input type="text" id="applicable_route" name="applicable_route" value="{{ old('applicable_route', $promo->applicable_route) }}" placeholder="Kosongkan untuk semua rute, mis. Bandung - Jakarta">
            <span class="pf-help">Pencocokan berlaku dua arah (pergi &amp; pulang).</span>
            @error('applicable_route') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="source">Kategori Voucher *</label>
            <select id="source" name="source" required>
                <option value="claim_promo" @selected(old('source', $promo->source) === 'claim_promo')>Promo Umum</option>
                <option value="welcome_gift" @selected(old('source', $promo->source) === 'welcome_gift')>Hadiah Pengguna Baru</option>
                <option value="compensation" @selected(old('source', $promo->source) === 'compensation')>Kompensasi CS</option>
            </select>
            @error('source') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="usage_limit">Batas Kuota Pemakaian (opsional)</label>
            <input type="number" id="usage_limit" name="usage_limit" value="{{ old('usage_limit', $promo->usage_limit) }}" min="1" placeholder="Kosongkan untuk tanpa batas">
            @error('usage_limit') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="valid_days">Masa Berlaku Setelah Diklaim (hari) *</label>
            <input type="number" id="valid_days" name="valid_days" value="{{ old('valid_days', $promo->valid_days ?? 30) }}" min="1" max="3650" required>
            @error('valid_days') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="valid_from">Mulai Berlaku (opsional)</label>
            <input type="date" id="valid_from" name="valid_from" value="{{ old('valid_from', $promo->valid_from?->format('Y-m-d')) }}">
            @error('valid_from') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field">
            <label for="valid_until">Berakhir Pada (opsional)</label>
            <input type="date" id="valid_until" name="valid_until" value="{{ old('valid_until', $promo->valid_until?->format('Y-m-d')) }}">
            @error('valid_until') <span class="pf-error">{{ $message }}</span> @enderror
        </div>

        <div class="pf-field pf-full">
            <div class="pf-checks">
                <label class="pf-check">
                    <input type="checkbox" name="show_on_home" value="1" @checked(old('show_on_home', $promo->show_on_home))>
                    Tampilkan di kartu "Kode promo" Beranda penumpang
                </label>
                <label class="pf-check">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $promo->is_active))>
                    Promo aktif dan dapat digunakan
                </label>
            </div>
        </div>
    </div>

    <div class="pf-actions">
        <a href="{{ route('dashboard.admin.promo.index') }}" class="pf-btn pf-btn--ghost">Batal</a>
        <button type="submit" class="pf-btn pf-btn--primary">{{ $submitLabel }}</button>
    </div>
</form>

@push('scripts')
<script>
    (function () {
        const typeSelect = document.getElementById('discount_type');
        const maxField = document.getElementById('max-discount-field');
        if (!typeSelect || !maxField) return;
        const sync = () => {
            maxField.style.display = typeSelect.value === 'percent' ? 'flex' : 'none';
        };
        typeSelect.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush
