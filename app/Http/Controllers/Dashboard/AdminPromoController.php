<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePromoRequest;
use App\Http\Requests\UpdatePromoRequest;
use App\Models\Promo;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminPromoController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $now = Carbon::now();

        $promos = Promo::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('applicable_route', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($query) => $query->available())
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($status === 'expired', fn ($query) => $query->whereNotNull('valid_until')->where('valid_until', '<', $now))
            ->when($status === 'quota_full', fn ($query) => $query->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit'))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'total' => Promo::count(),
            'active' => Promo::available()->count(),
            'home' => Promo::visibleOnHome()->count(),
            'used' => (int) Promo::sum('used_count'),
        ];

        return view('dashboard.admin.promo.index', compact('promos', 'summary', 'search', 'status'));
    }

    public function create(): View
    {
        return view('dashboard.admin.promo.create', [
            'promo' => new Promo([
                'discount_type' => 'fixed',
                'min_transaction' => 100000,
                'source' => 'claim_promo',
                'valid_days' => 30,
                'show_on_home' => true,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(StorePromoRequest $request): RedirectResponse
    {
        $data = $request->validated();
        if ($data['discount_type'] === 'fixed') {
            $data['max_discount'] = null;
        }
        if (! empty($data['valid_until'])) {
            $data['valid_until'] = Carbon::parse($data['valid_until'])->endOfDay();
        }

        $promo = Promo::create($data);

        return redirect()
            ->route('dashboard.admin.promo.index')
            ->with('success', "Promo {$promo->code} berhasil ditambahkan.");
    }

    public function edit(Promo $promo): View
    {
        return view('dashboard.admin.promo.edit', compact('promo'));
    }

    public function update(UpdatePromoRequest $request, Promo $promo): RedirectResponse
    {
        $data = $request->validated();
        if ($data['discount_type'] === 'fixed') {
            $data['max_discount'] = null;
        }
        if (! empty($data['valid_until'])) {
            $data['valid_until'] = Carbon::parse($data['valid_until'])->endOfDay();
        }

        $promo->update($data);

        return redirect()
            ->route('dashboard.admin.promo.index')
            ->with('success', "Promo {$promo->code} berhasil diperbarui.");
    }

    public function toggleStatus(Promo $promo): RedirectResponse
    {
        $promo->update(['is_active' => ! $promo->is_active]);
        $label = $promo->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Promo {$promo->code} berhasil {$label}.");
    }

    public function destroy(Promo $promo): RedirectResponse
    {
        $code = $promo->code;
        $promo->delete();

        return redirect()
            ->route('dashboard.admin.promo.index')
            ->with('success', "Promo {$code} berhasil dihapus.");
    }
}
