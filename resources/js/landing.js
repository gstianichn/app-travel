import './feedback-taxonomy.js';
import './ticket.js';

const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const wideViewport = window.matchMedia('(min-width: 900px)');

const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

/* ---------- Navbar: solid background once the page leaves the sky ---------- */
const navbar = document.querySelector('.navbar');

/* ---------- Parallax scenes ----------
 * "exit" scenes (hero) drift as they scroll away; "enter" scenes (dusk) settle into place as they arrive.
 * Each [data-depth] layer moves by depth * half the scene height, so far layers lag behind near ones.
 */
const scenes = [...document.querySelectorAll('[data-scene]')].map((scene) => ({
    scene,
    mode: scene.dataset.scene,
    layers: [...scene.querySelectorAll('[data-depth]')].map((element) => ({
        element,
        depth: Number.parseFloat(element.dataset.depth) || 0,
        fades: element.hasAttribute('data-fade'),
    })),
    van: scene.querySelector('[data-drive]'),
}));

function updateScenes(viewportHeight) {
    for (const { scene, mode, layers, van } of scenes) {
        const rect = scene.getBoundingClientRect();

        if (rect.bottom < 0 || rect.top > viewportHeight) {
            continue;
        }

        const travel = mode === 'exit'
            ? clamp(-rect.top / rect.height, 0, 1)
            : clamp((rect.bottom - viewportHeight) / rect.height, 0, 1);

        for (const { element, depth, fades } of layers) {
            element.style.transform = `translate3d(0, ${(travel * depth * rect.height * 0.5).toFixed(1)}px, 0)`;

            if (fades) {
                element.style.opacity = String(clamp(1 - travel * 2.2, 0, 1));
            }
        }

        if (van) {
            van.style.transform = `translate3d(${(travel * rect.width * 0.55).toFixed(1)}px, 0, 0)`;
        }
    }
}

/* ---------- Routes: pin the section and slide the signs sideways ---------- */
const routes = document.querySelector('[data-routes]');
const routesViewport = routes?.querySelector('[data-routes-viewport]');
const routesTrack = routes?.querySelector('[data-routes-track]');
const routesVan = routes?.querySelector('[data-routes-van]');
let routesOverflow = 0;
let vanTravel = 0;

function canPinRoutes() {
    return Boolean(routesTrack) && wideViewport.matches && !prefersReducedMotion.matches;
}

function layoutRoutes() {
    if (!routes || !routesTrack) {
        return;
    }

    routes.classList.remove('is-pinned');
    routes.style.height = '';
    routesTrack.style.transform = '';
    routesViewport.style.removeProperty('--road-x');
    routesViewport.style.removeProperty('--hills-x');
    routesViewport.style.removeProperty('--van-x');
    routesViewport.style.removeProperty('--wheel-turn');

    if (!canPinRoutes()) {
        return;
    }

    routesOverflow = Math.max(0, routesTrack.scrollWidth - routesViewport.clientWidth);

    if (routesOverflow < 40) {
        return;
    }

    routes.classList.add('is-pinned');
    routes.style.height = `${routes.querySelector('.lp-routes-sticky').offsetHeight + routesOverflow}px`;

    // The van starts parked on the left and reaches the right edge as the last sign arrives.
    vanTravel = routesVan ? Math.max(0, routesViewport.clientWidth - routesVan.offsetWidth - routesVan.offsetLeft * 2) : 0;
}

function routesProgress() {
    const rect = routes.getBoundingClientRect();
    const scrollable = rect.height - window.innerHeight;

    return scrollable > 0 ? clamp(-rect.top / scrollable, 0, 1) : 0;
}

function updateRoutes() {
    if (!routes?.classList.contains('is-pinned')) {
        return;
    }

    const shift = routesProgress() * routesOverflow;

    routesTrack.style.transform = `translate3d(${-shift.toFixed(1)}px, 0, 0)`;
    // The road is closer than the signs and the hills are further away, so they move faster and slower.
    routesViewport.style.setProperty('--road-x', `${(-shift * 1.5).toFixed(1)}px`);
    routesViewport.style.setProperty('--hills-x', `${(-shift * 0.4).toFixed(1)}px`);
    routesViewport.style.setProperty('--van-x', `${(routesProgress() * vanTravel).toFixed(1)}px`);
    // Wheels turn with the road (one turn per ~45px of road), so the van reads as driving rather than sliding.
    routesViewport.style.setProperty('--wheel-turn', `${((shift * 1.5) / 45 * 360).toFixed(0)}deg`);
}

// Keyboard users tabbing through signs in pinned mode: scroll the page so the focused sign is on screen.
routesTrack?.addEventListener('focusin', (event) => {
    if (!routes.classList.contains('is-pinned')) {
        return;
    }

    const post = event.target.closest('.lp-sign-post');

    if (!post) {
        return;
    }

    const desiredShift = clamp(post.offsetLeft - routesViewport.clientWidth / 2 + post.offsetWidth / 2, 0, routesOverflow);
    const routesTop = routes.getBoundingClientRect().top + window.scrollY;
    const scrollable = routes.offsetHeight - window.innerHeight;

    window.scrollTo({ top: routesTop + (desiredShift / routesOverflow) * scrollable, behavior: 'instant' });
});

/* ---------- How-to-book road: van follows reading progress ---------- */
const steps = document.querySelector('[data-steps]');
const stepsVan = steps?.querySelector('[data-steps-van]');
const stepItems = steps ? [...steps.querySelectorAll('[data-step]')] : [];

function updateSteps(viewportHeight) {
    if (!steps) {
        return;
    }

    const rect = steps.getBoundingClientRect();
    const readingLine = viewportHeight * 0.6;
    const progress = prefersReducedMotion.matches ? 1 : clamp((readingLine - rect.top) / rect.height, 0, 1);
    const vanTravel = Math.max(0, rect.height - stepsVan.getBoundingClientRect().height - 16);

    steps.style.setProperty('--steps-progress', progress.toFixed(3));
    steps.style.setProperty('--van-y', `${(8 + progress * vanTravel).toFixed(1)}px`);

    for (const item of stepItems) {
        item.classList.toggle('is-reached', prefersReducedMotion.matches || item.getBoundingClientRect().top < readingLine);
    }
}

/* ---------- Frame loop ---------- */
let frameRequested = false;

function render() {
    frameRequested = false;

    const viewportHeight = window.innerHeight;

    navbar?.classList.toggle('is-scrolled', window.scrollY > 24);

    if (!prefersReducedMotion.matches) {
        updateScenes(viewportHeight);
        updateRoutes();
    }

    updateSteps(viewportHeight);
}

function requestRender() {
    if (!frameRequested) {
        frameRequested = true;
        window.requestAnimationFrame(render);
    }
}

function resetMotion() {
    for (const { layers, van } of scenes) {
        layers.forEach(({ element }) => {
            element.style.transform = '';
            element.style.opacity = '';
        });

        if (van) {
            van.style.transform = '';
        }
    }

    layoutRoutes();
    requestRender();
}

window.addEventListener('scroll', requestRender, { passive: true });
window.addEventListener('resize', () => {
    layoutRoutes();
    requestRender();
});
prefersReducedMotion.addEventListener('change', resetMotion);
wideViewport.addEventListener('change', resetMotion);
document.fonts?.ready.then(() => {
    layoutRoutes();
    requestRender();
});

layoutRoutes();
render();

/* ---------- Bhisa Schedule Reference City Tabs ---------- */
const cityTabsContainer = document.querySelector('[data-city-tabs]');
const scheduleCardsGrid = document.querySelector('[data-schedule-cards]');
const moreWrap = document.querySelector('[data-schedule-more-wrap]');
const toggleAllRoutesBtn = document.querySelector('[data-toggle-all-routes]');

if (cityTabsContainer && scheduleCardsGrid) {
    const cityTabs = [...cityTabsContainer.querySelectorAll('[data-city-filter]')];
    const scheduleCards = [...scheduleCardsGrid.querySelectorAll('[data-origin-city]')];
    let activeCity = 'ALL';
    let showAllWhenAllSelected = false;

    const applyScheduleFilter = () => {
        const isAll = activeCity.toUpperCase() === 'ALL';

        scheduleCards.forEach((card, idx) => {
            if (isAll) {
                card.hidden = !showAllWhenAllSelected && idx >= 9;
            } else {
                card.hidden = card.dataset.originCity !== activeCity;
            }
        });

        if (moreWrap) {
            moreWrap.hidden = !isAll;
        }

        if (toggleAllRoutesBtn) {
            const totalCount = toggleAllRoutesBtn.dataset.totalCount || scheduleCards.length;
            toggleAllRoutesBtn.textContent = showAllWhenAllSelected
                ? 'Tampilkan Lebih Sedikit'
                : `Tampilkan Semua Rute (${totalCount} Rute)`;
        }
    };

    cityTabsContainer.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-city-filter]');
        if (!btn) {
            return;
        }

        activeCity = btn.dataset.cityFilter || 'ALL';

        cityTabs.forEach((tab) => {
            const isActive = tab === btn;
            tab.classList.toggle('is-active', isActive);
            tab.setAttribute('aria-selected', String(isActive));
        });

        window.TravelFeedback?.playAction(false);
        applyScheduleFilter();
    });

    toggleAllRoutesBtn?.addEventListener('click', () => {
        showAllWhenAllSelected = !showAllWhenAllSelected;
        window.TravelFeedback?.playAction(false);
        applyScheduleFilter();
    });
}


// Filter waktu berangkat di halaman hasil pencarian (urutan selalu berdasarkan jam paling awal).
(() => {
    const tools = document.querySelector('[data-trip-tools]');
    const list = document.querySelector('[data-trip-list]');
    if (!tools || !list) return;

    const trips = [...list.children];
    const buttons = [...tools.querySelectorAll('[data-period]')];
    const status = tools.querySelector('[data-trip-status]');
    const empty = document.querySelector('[data-trip-empty]');
    let period = 'semua';

    const periodOf = (time) => {
        const hour = Number(time.slice(0, 2));
        if (hour >= 4 && hour < 11) return 'pagi';
        if (hour >= 11 && hour < 15) return 'siang';
        if (hour >= 15 && hour < 18) return 'sore';
        return 'malam';
    };

    const byTime = (a, b) => a.dataset.time.localeCompare(b.dataset.time);

    const update = () => {
        let shown = 0;
        [...trips].sort(byTime).forEach((trip) => {
            trip.hidden = period !== 'semua' && periodOf(trip.dataset.time) !== period;
            if (!trip.hidden) shown += 1;
            list.append(trip);
        });
        buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.period === period)));
        empty.hidden = shown > 0;
        status.textContent = `${shown} dari ${trips.length} jadwal ditampilkan`;
    };

    // Waktu tanpa jadwal dinonaktifkan supaya tidak berujung daftar kosong.
    buttons.forEach((button) => {
        const value = button.dataset.period;
        button.disabled = value !== 'semua' && !trips.some((trip) => periodOf(trip.dataset.time) === value);
        button.addEventListener('click', () => {
            period = value;
            update();
        });
    });
    document.querySelector('[data-trip-reset]')?.addEventListener('click', () => {
        period = 'semua';
        update();
    });

    tools.hidden = false;
    update();
})();
