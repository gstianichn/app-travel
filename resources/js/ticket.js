/*
 * Ticket-shaped search form: custom searchable route dropdowns (recent, popular, locations),
 * swap cities, quick dates, a live summary on the stub, route shortcuts ([data-route-fill])
 * and a loading state on submit.
 */
const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const RECENT_STORAGE_KEY = 'travelku_recent_routes';
const MAX_RECENT_ROUTES = 5;

const ticket = document.querySelector('[data-ticket]');

if (ticket) {
    const searchSection = ticket.closest('.lp-search');
    const origin = ticket.querySelector('#origin');
    const destination = ticket.querySelector('#destination');
    const departureDate = ticket.querySelector('#departure_date');
    const status = ticket.querySelector('[data-ticket-status]');
    const scrollBehavior = () => (prefersReducedMotion.matches ? 'auto' : 'smooth');

    const announce = (message, isError = false) => {
        status.textContent = message;
        status.classList.toggle('is-error', isError);
    };

    const localDate = (offsetDays) => {
        const date = new Date();
        date.setDate(date.getDate() + offsetDays);

        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');

        return `${date.getFullYear()}-${month}-${day}`;
    };

    const summary = (key) => ticket.querySelector(`[data-summary="${key}"]`);

    const setSummary = (key, value) => {
        const target = summary(key);
        target.textContent = value || 'Belum dipilih';
        target.classList.toggle('is-empty', !value);
    };

    const optionMeta = (select, id) => {
        if (!id) {
            return null;
        }

        const opt = [...select.options].find((item) => item.value === String(id));
        if (!opt) {
            return null;
        }

        return {
            id: Number(opt.value),
            name: opt.dataset.name || opt.textContent.trim(),
            city: opt.dataset.city || opt.textContent.trim(),
            label: opt.textContent.trim(),
        };
    };

    // The stub mirrors the choices like a printed ticket, so the reader sees what they are about to search.
    const updateSummary = () => {
        const placeName = (select) => (select.value && select.selectedOptions[0] ? select.selectedOptions[0].textContent.trim() : '');
        const from = placeName(origin);
        const to = placeName(destination);

        setSummary('route', from && to ? `${from} ke ${to}` : from || to ? `${from || '?'} ke ${to || '?'}` : '');

        const [year, month, day] = departureDate.value.split('-').map(Number);
        setSummary('date', departureDate.value
            ? new Date(year, month - 1, day).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' })
            : '');
    };

    /* ---------- Recent Routes (localStorage + Server Bookings) ---------- */
    const readServerRecentRoutes = () => {
        try {
            const parsed = JSON.parse(ticket.dataset.recentRoutes || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    };

    const readLocalRecentRoutes = () => {
        try {
            const parsed = JSON.parse(window.localStorage.getItem(RECENT_STORAGE_KEY) || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    };

    const saveLocalRecentRoute = (originId, destinationId) => {
        const orig = optionMeta(origin, originId);
        const dest = optionMeta(destination, destinationId);

        if (!orig || !dest || orig.id === dest.id) {
            return;
        }

        const key = `${orig.id}|${dest.id}`;
        const existing = readLocalRecentRoutes().filter(
            (item) => `${item?.origin_id}|${item?.destination_id}` !== key
        );

        const next = [
            {
                origin_id: orig.id,
                origin_name: orig.name,
                origin_city: orig.city,
                destination_id: dest.id,
                destination_name: dest.name,
                destination_city: dest.city,
                source: 'local',
                selected_at: Date.now(),
            },
            ...existing,
        ].slice(0, MAX_RECENT_ROUTES);

        try {
            window.localStorage.setItem(RECENT_STORAGE_KEY, JSON.stringify(next));
        } catch {
            // Ignore storage errors (private mode / quota exceeded).
        }
    };

    const getMergedRecentRoutes = () => {
        const seen = new Set();
        const combined = [...readLocalRecentRoutes(), ...readServerRecentRoutes()];
        const result = [];

        for (const item of combined) {
            const originId = item?.origin_id;
            const destinationId = item?.destination_id;
            if (!originId || !destinationId || String(originId) === String(destinationId)) {
                continue;
            }

            const orig = optionMeta(origin, originId);
            const dest = optionMeta(destination, destinationId);
            if (!orig || !dest) {
                continue;
            }

            const key = `${orig.id}|${dest.id}`;
            if (seen.has(key)) {
                continue;
            }

            seen.add(key);
            result.push({
                origin_id: orig.id,
                origin_name: orig.name,
                origin_city: orig.city,
                destination_id: dest.id,
                destination_name: dest.name,
                destination_city: dest.city,
                source: item?.source === 'booking' ? 'booking' : 'local',
            });

            if (result.length >= MAX_RECENT_ROUTES) {
                break;
            }
        }

        return result;
    };

    /* ---------- Custom Comboboxes ---------- */
    const combos = [...ticket.querySelectorAll('[data-combo]')].map((root) => {
        const fieldName = root.dataset.combo;
        const select = root.querySelector('select');
        const trigger = root.querySelector('[data-combo-trigger]');
        const valueEl = root.querySelector('[data-combo-value]');
        const panel = root.querySelector('[data-combo-panel]');
        const searchInput = root.querySelector('[data-combo-search]');
        const recentSection = root.querySelector('[data-combo-section="recent"]');
        const recentList = root.querySelector('[data-recent-list]');
        const emptyState = root.querySelector('[data-combo-empty]');

        root.classList.add('is-enhanced');

        return {
            fieldName,
            root,
            select,
            trigger,
            valueEl,
            panel,
            searchInput,
            recentSection,
            recentList,
            emptyState,
        };
    });

    const comboByField = (fieldName) => combos.find((combo) => combo.fieldName === fieldName);

    const syncComboUI = (combo) => {
        if (!combo) {
            return;
        }

        const selected = optionMeta(combo.select, combo.select.value);
        combo.valueEl.textContent = selected ? selected.label : combo.trigger.dataset.placeholder;
        combo.trigger.classList.toggle('is-placeholder', !selected);

        combo.root.querySelectorAll('[data-select-location]').forEach((button) => {
            const isSelected = Boolean(selected) && button.dataset.selectLocation === String(selected.id);
            button.classList.toggle('is-selected', isSelected);
            button.closest('[role="option"]')?.setAttribute('aria-selected', String(isSelected));
        });
    };

    const syncAllCombos = () => {
        combos.forEach(syncComboUI);
    };

    const clearFieldError = (field) => {
        field.removeAttribute('aria-invalid');
        const combo = combos.find((item) => item.select === field);
        combo?.trigger.removeAttribute('aria-invalid');
    };

    const buildRecentOptionItem = (item) => {
        const li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.dataset.comboItem = '';
        li.dataset.searchText = [
            item.origin_city,
            item.origin_name,
            item.destination_city,
            item.destination_name,
        ].join(' ').toLowerCase();

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'lp-combo-option lp-combo-option--pair';
        button.dataset.pairOrigin = String(item.origin_id);
        button.dataset.pairDestination = String(item.destination_id);
        button.dataset.pairLabel = `${item.origin_city} ke ${item.destination_city}`;

        const main = document.createElement('span');
        main.className = 'lp-combo-option-main';

        const title = document.createElement('span');
        title.className = 'lp-combo-option-title';
        title.append(document.createTextNode(`${item.origin_city} `));
        const arrow = document.createElement('span');
        arrow.className = 'lp-combo-arrow';
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = '→';
        title.append(arrow, document.createTextNode(` ${item.destination_city}`));

        const sub = document.createElement('span');
        sub.className = 'lp-combo-option-sub';
        sub.textContent = `${item.origin_name} ke ${item.destination_name}`;

        main.append(title, sub);

        const meta = document.createElement('span');
        meta.className = 'lp-combo-option-meta';

        const badge = document.createElement('span');
        badge.className = item.source === 'booking'
            ? 'lp-combo-badge lp-combo-badge--booking'
            : 'lp-combo-badge lp-combo-badge--recent';
        badge.textContent = item.source === 'booking' ? 'Riwayat pesanan' : 'Terakhir dipilih';
        meta.append(badge);

        button.append(main, meta);
        li.append(button);

        return li;
    };

    const renderRecentLists = () => {
        const recent = getMergedRecentRoutes();

        combos.forEach((combo) => {
            combo.recentList.replaceChildren();

            if (recent.length === 0) {
                combo.recentSection.hidden = true;
                return;
            }

            const fragment = document.createDocumentFragment();
            recent.forEach((item) => fragment.append(buildRecentOptionItem(item)));
            combo.recentList.append(fragment);
            combo.recentSection.hidden = false;
        });
    };

    const filterCombo = (combo, rawQuery) => {
        const query = rawQuery.trim().toLowerCase();
        let totalVisible = 0;

        combo.panel.querySelectorAll('[data-combo-section]').forEach((section) => {
            const isRecent = section.dataset.comboSection === 'recent';
            if (isRecent && combo.recentList.children.length === 0) {
                section.hidden = true;
                return;
            }

            let sectionVisible = 0;

            section.querySelectorAll('[data-combo-group]').forEach((group) => {
                let groupVisible = 0;
                group.querySelectorAll('[data-combo-item]').forEach((item) => {
                    const matched = !query || (item.dataset.searchText || '').includes(query);
                    item.hidden = !matched;
                    if (matched) {
                        groupVisible += 1;
                    }
                });
                group.hidden = groupVisible === 0;
                sectionVisible += groupVisible;
            });

            if (section.querySelectorAll('[data-combo-group]').length === 0) {
                section.querySelectorAll('[data-combo-item]').forEach((item) => {
                    const matched = !query || (item.dataset.searchText || '').includes(query);
                    item.hidden = !matched;
                    if (matched) {
                        sectionVisible += 1;
                    }
                });
            }

            section.hidden = sectionVisible === 0;
            totalVisible += sectionVisible;
        });

        combo.emptyState.hidden = totalVisible > 0;
    };

    const visibleOptionButtons = (combo) => [...combo.panel.querySelectorAll('.lp-combo-option')]
        .filter((button) => {
            const item = button.closest('[data-combo-item]');
            const group = button.closest('[data-combo-group]');
            const section = button.closest('[data-combo-section]');
            return !item?.hidden && !group?.hidden && !section?.hidden;
        });

    let openCombo = null;

    const closeCombo = (combo, restoreFocus = false) => {
        if (!combo || combo.panel.hidden) {
            return;
        }

        combo.panel.hidden = true;
        combo.root.classList.remove('is-open');
        combo.trigger.setAttribute('aria-expanded', 'false');

        if (openCombo === combo) {
            openCombo = null;
            searchSection?.classList.remove('has-open-combo');
        }

        if (restoreFocus) {
            combo.trigger.focus();
        }
    };

    const openComboPanel = (combo) => {
        if (combo.trigger.disabled) {
            return;
        }

        if (openCombo && openCombo !== combo) {
            closeCombo(openCombo);
        }

        renderRecentLists();
        combo.searchInput.value = '';
        filterCombo(combo, '');

        combo.panel.hidden = false;
        combo.root.classList.add('is-open');
        combo.trigger.setAttribute('aria-expanded', 'true');
        searchSection?.classList.add('has-open-combo');
        openCombo = combo;

        window.requestAnimationFrame(() => {
            combo.searchInput.focus({ preventScroll: true });
        });
    };

    const selectRoutePair = (originId, destinationId, label, focusNext = true) => {
        if (!optionMeta(origin, originId) || !optionMeta(destination, destinationId)) {
            return;
        }

        origin.value = String(originId);
        destination.value = String(destinationId);
        clearFieldError(origin);
        clearFieldError(destination);

        saveLocalRecentRoute(originId, destinationId);
        renderRecentLists();
        syncAllCombos();
        updateSummary();
        window.TravelFeedback?.playAction(false);
        announce(`Rute ${label} sudah diisi. Tinggal pilih tanggal berangkat.`);

        if (openCombo) {
            closeCombo(openCombo);
        }

        if (focusNext) {
            const target = departureDate.value ? ticket.querySelector('[data-ticket-submit]') : departureDate;
            target?.focus({ preventScroll: true });
        }
    };

    const selectSingleLocation = (combo, locationId) => {
        if (!optionMeta(combo.select, locationId)) {
            return;
        }

        combo.select.value = String(locationId);
        clearFieldError(combo.select);
        syncComboUI(combo);
        updateSummary();
        window.TravelFeedback?.playAction(false);

        closeCombo(combo);

        if (combo.fieldName === 'origin' && !destination.value) {
            comboByField('destination')?.trigger.focus({ preventScroll: true });
        } else if (combo.fieldName === 'destination' && !departureDate.value) {
            departureDate.focus({ preventScroll: true });
        }
    };

    combos.forEach((combo) => {
        combo.trigger.addEventListener('click', () => {
            if (openCombo === combo) {
                closeCombo(combo);
            } else {
                openComboPanel(combo);
            }
        });

        combo.trigger.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openComboPanel(combo);
            }
        });

        combo.searchInput.addEventListener('input', () => {
            filterCombo(combo, combo.searchInput.value);
        });

        combo.panel.addEventListener('click', (event) => {
            const pairButton = event.target.closest('[data-pair-origin]');
            if (pairButton) {
                selectRoutePair(
                    pairButton.dataset.pairOrigin,
                    pairButton.dataset.pairDestination,
                    pairButton.dataset.pairLabel || 'pilihan'
                );
                return;
            }

            const locButton = event.target.closest('[data-select-location]');
            if (locButton) {
                selectSingleLocation(combo, locButton.dataset.selectLocation);
            }
        });

        combo.panel.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeCombo(combo, true);
                return;
            }

            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
                return;
            }

            const options = visibleOptionButtons(combo);
            if (options.length === 0) {
                return;
            }

            event.preventDefault();
            const currentIndex = options.indexOf(document.activeElement);
            let nextIndex = 0;

            if (event.key === 'ArrowDown') {
                nextIndex = currentIndex < options.length - 1 ? currentIndex + 1 : 0;
            } else {
                nextIndex = currentIndex > 0 ? currentIndex - 1 : options.length - 1;
            }

            options[nextIndex].focus();
        });
    });

    document.addEventListener('click', (event) => {
        if (openCombo && !openCombo.root.contains(event.target)) {
            closeCombo(openCombo);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && openCombo) {
            closeCombo(openCombo, true);
        }
    });

    ticket.addEventListener('change', () => {
        syncAllCombos();
        updateSummary();
    });
    ticket.addEventListener('input', updateSummary);

    renderRecentLists();
    syncAllCombos();
    updateSummary();

    const fieldFocusTarget = (field) => {
        const combo = combos.find((item) => item.select === field);
        return combo ? combo.trigger : field;
    };

    const bringTicketIntoView = (fieldToFocus) => {
        document.getElementById('cari').scrollIntoView({ behavior: scrollBehavior(), block: 'start' });
        fieldFocusTarget(fieldToFocus).focus({ preventScroll: true });
    };

    ticket.querySelector('[data-swap]').addEventListener('click', () => {
        [origin.value, destination.value] = [destination.value, origin.value];
        clearFieldError(origin);
        clearFieldError(destination);
        syncAllCombos();
        updateSummary();
        window.TravelFeedback?.playAction(false);
        announce(origin.value && destination.value ? 'Kota asal dan tujuan sudah ditukar.' : '');
    });

    ticket.querySelectorAll('[data-date-offset]').forEach((button) => {
        button.addEventListener('click', () => {
            departureDate.value = localDate(Number(button.dataset.dateOffset));
            departureDate.removeAttribute('aria-invalid');
            updateSummary();
            window.TravelFeedback?.playAction(false);
            announce(`Tanggal berangkat diisi ${button.textContent.trim().toLowerCase()}.`);
        });
    });

    [origin, destination, departureDate].forEach((field) => {
        field.addEventListener('change', () => {
            clearFieldError(field);
            window.TravelFeedback?.playAction(false);
        });
    });

    ticket.addEventListener('submit', (event) => {
        if (!origin.value || !destination.value || !departureDate.value) {
            event.preventDefault();
            const missingField = !origin.value ? origin : !destination.value ? destination : departureDate;
            const focusTarget = fieldFocusTarget(missingField);
            missingField.setAttribute('aria-invalid', 'true');
            focusTarget.setAttribute('aria-invalid', 'true');
            const errMsg = !origin.value || !destination.value
                ? 'Silakan pilih titik berangkat dan kota tujuan terlebih dahulu.'
                : 'Silakan pilih tanggal keberangkatan terlebih dahulu.';
            announce(errMsg, true);
            window.TravelFeedback?.playWarning();
            window.TravelFeedback?.toast(errMsg, 'error', 'Rute / Tanggal Belum Dipilih');
            focusTarget.focus();

            return;
        }

        if (origin.value && origin.value === destination.value) {
            event.preventDefault();
            const focusTarget = fieldFocusTarget(destination);
            destination.setAttribute('aria-invalid', 'true');
            focusTarget.setAttribute('aria-invalid', 'true');
            const sameCityMsg = 'Kota asal dan tujuan tidak boleh sama. Pilih kota tujuan lain.';
            announce(sameCityMsg, true);
            window.TravelFeedback?.playWarning();
            window.TravelFeedback?.toast(sameCityMsg, 'error', 'Rute Tidak Valid');
            focusTarget.focus();

            return;
        }

        saveLocalRecentRoute(origin.value, destination.value);

        // Append #hasil fragment so the browser scrolls to the results section after navigation.
        const baseAction = ticket.action.split('#')[0];
        ticket.action = `${baseAction}#hasil`;

        // Loading state: the results page can take a moment while schedules are prepared.
        const submitButton = ticket.querySelector('[data-ticket-submit]');
        submitButton.disabled = true;
        submitButton.innerHTML = '<svg style="width:18px;height:18px;margin-right:8px;animation:lp-spin 0.8s linear infinite;" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" style="opacity:0.25;"></circle><path fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" style="opacity:0.9;"></path></svg><span>Mencari jadwal...</span>';
        submitButton.setAttribute('aria-busy', 'true');
        ticket.setAttribute('aria-busy', 'true');
        window.TravelFeedback?.playSuccess();
    });

    // Coming back with the browser's back button restores the page from cache; reset the button.
    window.addEventListener('pageshow', () => {
        const submitButton = ticket.querySelector('[data-ticket-submit]');
        submitButton.disabled = false;
        submitButton.textContent = 'Lihat jadwal';
        submitButton.removeAttribute('aria-busy');
        ticket.removeAttribute('aria-busy');
        renderRecentLists();
        syncAllCombos();
    });

    ticket.addEventListener('invalid', (event) => {
        event.target.setAttribute('aria-invalid', 'true');
        window.TravelFeedback?.playWarning();
    }, true);

    document.querySelectorAll('[data-route-fill]').forEach((sign) => {
        sign.addEventListener('click', (event) => {
            const hasOrigin = optionMeta(origin, sign.dataset.origin);
            const hasDestination = optionMeta(destination, sign.dataset.destination);

            if (!hasOrigin || !hasDestination) {
                return;
            }

            event.preventDefault();
            selectRoutePair(sign.dataset.origin, sign.dataset.destination, sign.dataset.label, false);
            window.TravelFeedback?.toast(`Rute ${sign.dataset.label} dipilih. Silakan tentukan tanggal keberangkatan.`, 'success', 'Rute Dipilih');
            bringTicketIntoView(departureDate);
        });
    });

    document.querySelectorAll('[data-focus-search]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            bringTicketIntoView(origin);
        });
    });

    // Auto slide ke hasil pencarian jadwal travel
    const slideToResults = () => {
        const hasil = document.getElementById('hasil');
        if (hasil && (window.location.search.includes('origin=') || window.location.hash === '#hasil')) {
            setTimeout(() => {
                hasil.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 250);
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', slideToResults);
    } else {
        slideToResults();
    }
}

