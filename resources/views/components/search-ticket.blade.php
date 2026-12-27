{{--
    Search form shaped like a ticket. Used on the landing page, public search page, and user dashboard.
    Expects: $locations, $heading, optional $action (defaults to the public search) and $selected = ['origin', 'destination', 'departure_date'].
    $popularRoutes and $recentUserRoutes are injected via View::composer in AppServiceProvider.
--}}
@php
    $selected = array_merge([
        'origin'         => null,
        'destination'    => null,
        'departure_date' => null,
        'passengers'     => 1,
    ], $selected ?? []);

    $popularRoutes = collect($popularRoutes ?? []);
    $recentUserRoutes = collect($recentUserRoutes ?? []);

    $originLocations = $locations->where('type', '!=', 'drop_point');
    $destinationLocations = $locations;

    $selectedOriginLoc = $selected['origin']
        ? $originLocations->firstWhere('id', (int) $selected['origin'])
        : null;
    $selectedDestLoc = $selected['destination']
        ? $destinationLocations->firstWhere('id', (int) $selected['destination'])
        : null;

    $locationTypeLabel = fn ($type) => match ($type) {
        'drop_point' => 'Drop Point',
        'shuttle' => 'Shuttle',
        default => 'Pool',
    };

    $comboFields = [
        [
            'id' => 'origin',
            'name' => 'origin',
            'label' => 'Dari',
            'placeholder' => 'Pilih titik berangkat',
            'panelLabel' => 'Pilih rute atau titik keberangkatan',
            'selectedId' => $selected['origin'],
            'selectedText' => $selectedOriginLoc ? $selectedOriginLoc->name.' ('.$selectedOriginLoc->city.')' : '',
            'locations' => $originLocations,
        ],
        [
            'id' => 'destination',
            'name' => 'destination',
            'label' => 'Ke',
            'placeholder' => 'Pilih tujuan',
            'panelLabel' => 'Pilih rute atau titik tujuan',
            'selectedId' => $selected['destination'],
            'selectedText' => $selectedDestLoc ? $selectedDestLoc->name.' ('.$selectedDestLoc->city.')' : '',
            'locations' => $destinationLocations,
        ],
    ];
@endphp

<section class="lp-search" id="cari" aria-labelledby="cari-title">
    <div class="container">
        <form
            class="lp-ticket"
            action="{{ $action ?? route('search') }}"
            method="GET"
            data-ticket
            data-recent-routes="{{ json_encode($recentUserRoutes->values()->all()) }}"
            novalidate
        >
            <div class="lp-ticket-bg" aria-hidden="true"></div>
            <input type="hidden" name="passengers" value="{{ $selected['passengers'] ?? 1 }}">
            <div class="lp-ticket-main">
                <h2 id="cari-title">{{ $heading }}</h2>

                @if ($locations->isEmpty())
                    <p class="lp-ticket-empty">
                        Titik keberangkatan belum diisi oleh admin, jadi pencarian belum bisa dipakai. Coba buka lagi nanti.
                    </p>
                @endif

                <div class="lp-ticket-cities">
                    @foreach ($comboFields as $field)
                        <div class="lp-field">
                            <label for="{{ $field['id'] }}">{{ $field['label'] }}</label>
                            <div class="lp-combo" data-combo="{{ $field['id'] }}">
                                <select
                                    class="lp-native-select"
                                    name="{{ $field['name'] }}"
                                    id="{{ $field['id'] }}"
                                    required
                                >
                                    <option value="">{{ $field['placeholder'] }}</option>
                                    @foreach ($field['locations']->groupBy(fn ($loc) => strtoupper($loc->city ?: 'LAINNYA')) as $city => $cityLocations)
                                        <optgroup label="{{ $city }}">
                                            @foreach ($cityLocations as $location)
                                                <option
                                                    value="{{ $location->id }}"
                                                    data-name="{{ $location->name }}"
                                                    data-city="{{ $location->city ?: $location->name }}"
                                                    @selected((string) $field['selectedId'] === (string) $location->id)
                                                >{{ $location->name }} ({{ $location->city }})</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>

                                <button
                                    type="button"
                                    class="lp-combo-trigger{{ $field['selectedText'] === '' ? ' is-placeholder' : '' }}"
                                    data-combo-trigger
                                    data-placeholder="{{ $field['placeholder'] }}"
                                    role="combobox"
                                    aria-expanded="false"
                                    aria-haspopup="listbox"
                                    aria-controls="combo-panel-{{ $field['id'] }}"
                                    @disabled($locations->isEmpty())
                                >
                                    <span class="lp-combo-value" data-combo-value>{{ $field['selectedText'] !== '' ? $field['selectedText'] : $field['placeholder'] }}</span>
                                    <svg class="lp-combo-chevron" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
                                        <path fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                                    </svg>
                                </button>

                                <div
                                    class="lp-combo-panel"
                                    id="combo-panel-{{ $field['id'] }}"
                                    data-combo-panel
                                    role="dialog"
                                    aria-label="{{ $field['panelLabel'] }}"
                                    hidden
                                >
                                    <div class="lp-combo-search-wrap">
                                        <svg class="lp-combo-search-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                            <path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" />
                                        </svg>
                                        <input
                                            type="search"
                                            class="lp-combo-search"
                                            data-combo-search
                                            placeholder="Cari kota, pool, atau rute..."
                                            autocomplete="off"
                                            aria-label="Cari kota, pool, atau rute"
                                        >
                                    </div>

                                    <div class="lp-combo-panel-body">
                                        {{-- Bagian 1: Rute terakhir yang dipilih (gabungan localStorage + riwayat booking akun) --}}
                                        <div class="lp-combo-section" data-combo-section="recent" hidden>
                                            <p class="lp-combo-section-title">Rute terakhir dipilih</p>
                                            <ul class="lp-combo-list" data-recent-list role="listbox" aria-label="Rute terakhir dipilih"></ul>
                                        </div>

                                        {{-- Bagian 2: Rute populer (Route::popularPerCityPair) --}}
                                        @if ($popularRoutes->isNotEmpty())
                                            <div class="lp-combo-section" data-combo-section="popular">
                                                <p class="lp-combo-section-title">Rute populer</p>
                                                <ul class="lp-combo-list" role="listbox" aria-label="Rute populer">
                                                    @foreach ($popularRoutes as $routeItem)
                                                        @php
                                                            $searchText = strtolower(implode(' ', [
                                                                $routeItem['origin_city'],
                                                                $routeItem['origin_name'],
                                                                $routeItem['destination_city'],
                                                                $routeItem['destination_name'],
                                                            ]));
                                                        @endphp
                                                        <li role="option" data-combo-item data-search-text="{{ $searchText }}">
                                                            <button
                                                                type="button"
                                                                class="lp-combo-option lp-combo-option--pair"
                                                                data-pair-origin="{{ $routeItem['origin_id'] }}"
                                                                data-pair-destination="{{ $routeItem['destination_id'] }}"
                                                                data-pair-label="{{ $routeItem['origin_city'] }} ke {{ $routeItem['destination_city'] }}"
                                                            >
                                                                <span class="lp-combo-option-main">
                                                                    <span class="lp-combo-option-title">
                                                                        {{ $routeItem['origin_city'] }}
                                                                        <span class="lp-combo-arrow" aria-hidden="true">&rarr;</span>
                                                                        {{ $routeItem['destination_city'] }}
                                                                    </span>
                                                                    <span class="lp-combo-option-sub">
                                                                        {{ $routeItem['origin_name'] }} ke {{ $routeItem['destination_name'] }}
                                                                        @if (! empty($routeItem['duration']))
                                                                            &middot; {{ $routeItem['duration'] }}
                                                                        @endif
                                                                    </span>
                                                                </span>
                                                                <span class="lp-combo-option-meta">
                                                                    @if (! empty($routeItem['is_favorite']))
                                                                        <span class="lp-combo-badge lp-combo-badge--fav">Favorit &middot; {{ number_format((int) $routeItem['passengers_count'], 0, ',', '.') }} penumpang</span>
                                                                    @endif
                                                                    @if (! empty($routeItem['formatted_price']))
                                                                        <span class="lp-combo-price">mulai {{ $routeItem['formatted_price'] }}</span>
                                                                    @endif
                                                                </span>
                                                            </button>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif

                                        {{-- Bagian 3: List lokasi lainnya dikelompokkan per kota --}}
                                        <div class="lp-combo-section" data-combo-section="locations">
                                            <p class="lp-combo-section-title">List lokasi lainnya</p>
                                            @foreach ($field['locations']->groupBy(fn ($loc) => strtoupper($loc->city ?: 'LAINNYA')) as $city => $cityLocations)
                                                <div class="lp-combo-group" data-combo-group>
                                                    <p class="lp-combo-group-label">{{ $city }}</p>
                                                    <ul class="lp-combo-list" role="listbox" aria-label="{{ $city }}">
                                                        @foreach ($cityLocations as $location)
                                                            @php
                                                                $locSearch = strtolower(implode(' ', array_filter([
                                                                    $location->name,
                                                                    $location->city,
                                                                    $location->code,
                                                                ])));
                                                                $isSelected = (string) $field['selectedId'] === (string) $location->id;
                                                            @endphp
                                                            <li role="option" aria-selected="{{ $isSelected ? 'true' : 'false' }}" data-combo-item data-search-text="{{ $locSearch }}">
                                                                <button
                                                                    type="button"
                                                                    class="lp-combo-option{{ $isSelected ? ' is-selected' : '' }}"
                                                                    data-select-location="{{ $location->id }}"
                                                                >
                                                                    <span class="lp-combo-option-main">
                                                                        <span class="lp-combo-option-title">{{ $location->name }}</span>
                                                                        <span class="lp-combo-option-sub">{{ $location->city ?: 'Lainnya' }}</span>
                                                                    </span>
                                                                    <span class="lp-combo-option-meta">
                                                                        <span class="lp-combo-badge">{{ $locationTypeLabel($location->type) }}</span>
                                                                    </span>
                                                                </button>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endforeach
                                        </div>

                                        <p class="lp-combo-empty" data-combo-empty hidden>Tidak ada rute atau lokasi yang cocok.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($loop->first)
                            <button type="button" class="lp-swap" data-swap aria-label="Tukar titik berangkat dan tujuan">
                                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M7 4 3 8l4 4M3 8h13M17 20l4-4-4-4m4 4H8" /></svg>
                            </button>
                        @endif
                    @endforeach
                </div>

                <div class="lp-ticket-when">
                    <div class="lp-field">
                        <label for="departure_date">Tanggal berangkat</label>
                        <input type="date" name="departure_date" id="departure_date" min="{{ now()->toDateString() }}" value="{{ $selected['departure_date'] }}" required>
                        <div class="lp-quick-dates">
                            <button type="button" data-date-offset="0">Hari ini</button>
                            <button type="button" data-date-offset="1">Besok</button>
                        </div>
                    </div>
                </div>

                <p class="lp-ticket-status" role="status" aria-live="polite" data-ticket-status></p>
            </div>

            <div class="lp-ticket-stub">
                <dl class="lp-stub-summary" data-ticket-summary>
                    <div>
                        <dt>Rute</dt>
                        <dd class="is-empty" data-summary="route">Belum dipilih</dd>
                    </div>
                    <div>
                        <dt>Tanggal</dt>
                        <dd class="is-empty" data-summary="date">Belum dipilih</dd>
                    </div>
                </dl>
                <button type="submit" class="lp-btn lp-btn--primary" data-ticket-submit @disabled($locations->isEmpty())>Lihat jadwal</button>
            </div>
        </form>
    </div>
</section>
