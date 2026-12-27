<?php

namespace App\Http\Requests;

use App\Models\Promo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && in_array($this->user()->role, ['admin_utama', 'admin'], true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'applicable_route' => trim((string) $this->input('applicable_route')) ?: null,
            'max_discount' => $this->filled('max_discount') ? $this->input('max_discount') : null,
            'usage_limit' => $this->filled('usage_limit') ? $this->input('usage_limit') : null,
            'valid_from' => $this->filled('valid_from') ? $this->input('valid_from') : null,
            'valid_until' => $this->filled('valid_until') ? $this->input('valid_until') : null,
            'show_on_home' => $this->boolean('show_on_home'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Promo|int|string|null $promo */
        $promo = $this->route('promo');
        $promoId = $promo instanceof Promo ? $promo->id : $promo;

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promos', 'code')->ignore($promoId)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'discount_value' => [
                'required',
                'numeric',
                'gt:0',
                Rule::when($this->input('discount_type') === 'percent', ['max:100']),
            ],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'min_transaction' => ['required', 'numeric', 'min:0'],
            'applicable_route' => ['nullable', 'string', 'max:150'],
            'source' => ['required', Rule::in(['claim_promo', 'welcome_gift', 'compensation'])],
            'show_on_home' => ['boolean'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', Rule::when($this->filled('valid_from'), ['after_or_equal:valid_from'])],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode promo hanya boleh berisi huruf kapital, angka, strip (-), atau underscore (_).',
            'code.unique' => 'Kode promo ini sudah digunakan.',
            'discount_value.max' => 'Diskon persentase maksimal 100%.',
            'valid_until.after_or_equal' => 'Tanggal berakhir harus sama atau setelah tanggal mulai.',
        ];
    }
}
