@props([
    'pollUrl',
    'readUrl',
    'emptyText' => 'Belum ada notifikasi baru.',
    'title' => 'Notifikasi',
    'storageKey' => 'travelku_seen_notif_ids',
])

@php
    $notifUser = auth()->user();
    $initialUnreadCount = $notifUser ? $notifUser->unreadNotifications()->count() : 0;
    $initialNotifications = $notifUser
        ? $notifUser->notifications()->latest()->take(10)->get()->map(fn ($n) => [
            'id' => $n->id,
            'title' => (string) ($n->data['title'] ?? 'Notifikasi Baru'),
            'message' => (string) ($n->data['message'] ?? ''),
            'url' => (string) ($n->data['deep_link_url'] ?? '#'),
            'action_label' => (string) ($n->data['action_label'] ?? 'Lihat'),
            'read' => $n->read_at !== null,
            'time_ago' => $n->created_at?->diffForHumans() ?? 'Baru saja',
        ])->values()
        : collect();
    $uid = 'rnb_'.substr(md5($pollUrl), 0, 8);
@endphp

<div class="rnb-wrap" id="{{ $uid }}_wrap" style="position: relative; display: inline-flex; align-items: center;">
    <button type="button"
            id="{{ $uid }}_btn"
            aria-label="{{ $title }}"
            aria-expanded="false"
            title="{{ $title }}"
            style="position: relative; width: 40px; height: 40px; border-radius: 10px; border: 1px solid #d7e3dd; background: #ffffff; color: #17221d; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: background 0.15s ease, border-color 0.15s ease;">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
        </svg>
        <span id="{{ $uid }}_badge"
              style="position: absolute; top: -5px; right: -5px; min-width: 19px; height: 19px; padding: 0 5px; border-radius: 999px; background: #dc2626; color: #ffffff; font-size: 11px; font-weight: 800; line-height: 19px; text-align: center; box-shadow: 0 2px 6px rgba(220,38,38,0.35); {{ $initialUnreadCount > 0 ? '' : 'display: none;' }}">
            {{ $initialUnreadCount > 99 ? '99+' : $initialUnreadCount }}
        </span>
    </button>

    <div id="{{ $uid }}_panel"
         role="region"
         aria-label="Daftar {{ $title }}"
         style="display: none; position: absolute; top: calc(100% + 10px); right: 0; width: 350px; max-width: calc(100vw - 24px); background: #ffffff; border: 1px solid #d7e3dd; border-radius: 14px; box-shadow: 0 18px 45px rgba(12, 57, 47, 0.16); z-index: 1200; overflow: hidden;">
        <div style="padding: 13px 16px; background: #f8faf9; border-bottom: 1px solid #e2eae6; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
            <strong style="font-size: 13.5px; color: #0c392f;">{{ $title }}</strong>
            <button type="button"
                    id="{{ $uid }}_read_all"
                    style="border: none; background: transparent; color: #087f55; font-size: 11.5px; font-weight: 700; cursor: pointer; padding: 2px 4px;">
                Tandai semua dibaca
            </button>
        </div>

        <div id="{{ $uid }}_list" style="max-height: 360px; overflow-y: auto;">
            @if ($initialNotifications->isEmpty())
                <p style="padding: 22px 16px; text-align: center; font-size: 12.5px; color: #68766f; margin: 0;">{{ $emptyText }}</p>
            @else
                @foreach ($initialNotifications as $item)
                    <a href="{{ $item['url'] }}"
                       data-notif-id="{{ $item['id'] }}"
                       class="{{ $uid }}_item"
                       style="display: block; padding: 12px 16px; border-bottom: 1px solid #eef2ef; text-decoration: none; background: {{ $item['read'] ? '#ffffff' : '#f0f8f5' }}; transition: background 0.15s ease;">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                            <span style="font-size: 12.5px; font-weight: 800; color: #0c392f; line-height: 1.35;">{{ $item['title'] }}</span>
                            @if (! $item['read'])
                                <span style="width: 8px; height: 8px; border-radius: 999px; background: #087f55; flex-shrink: 0; margin-top: 4px;"></span>
                            @endif
                        </div>
                        @if ($item['message'] !== '')
                            <p style="margin: 4px 0 0; font-size: 12px; color: #475569; line-height: 1.45;">{{ $item['message'] }}</p>
                        @endif
                        <div style="margin-top: 6px; display: flex; align-items: center; justify-content: space-between; font-size: 11px; color: #68766f;">
                            <span>{{ $item['time_ago'] }}</span>
                            <span style="font-weight: 700; color: #087f55;">{{ $item['action_label'] }} &rarr;</span>
                        </div>
                    </a>
                @endforeach
            @endif
        </div>
    </div>
</div>

{{-- Floating live notification toast container --}}
<div id="{{ $uid }}_toast_stack"
     aria-live="polite"
     style="position: fixed; top: 82px; right: 20px; z-index: 1500; display: flex; flex-direction: column; gap: 10px; max-width: 370px; width: calc(100vw - 32px); pointer-events: none;">
</div>

<script>
(function () {
    const uid = @js($uid);
    const pollUrl = @js($pollUrl);
    const readUrl = @js($readUrl);
    const emptyText = @js($emptyText);
    const storageKey = @js($storageKey);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @js(csrf_token());

    const wrap = document.getElementById(uid + '_wrap');
    const btn = document.getElementById(uid + '_btn');
    const panel = document.getElementById(uid + '_panel');
    const badge = document.getElementById(uid + '_badge');
    const listEl = document.getElementById(uid + '_list');
    const readAllBtn = document.getElementById(uid + '_read_all');
    const toastStack = document.getElementById(uid + '_toast_stack');

    if (!wrap || !btn || !panel || !badge || !listEl || !toastStack) return;

    function getSeenIds() {
        try {
            const raw = sessionStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : [];
        } catch (e) {
            return [];
        }
    }

    function markSeenId(id) {
        try {
            const seen = getSeenIds();
            if (!seen.includes(id)) {
                seen.push(id);
                sessionStorage.setItem(storageKey, JSON.stringify(seen.slice(-50)));
            }
        } catch (e) {}
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function updateBadge(count) {
        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.style.display = 'inline-block';
        } else {
            badge.style.display = 'none';
        }
    }

    function markReadRequest(id) {
        return fetch(readUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: JSON.stringify(id ? { id: id } : {}),
        }).then((r) => r.ok ? r.json() : null).catch(() => null);
    }

    function showToast(item) {
        if (!item || !item.id) return;
        markSeenId(item.id);

        const toast = document.createElement('div');
        toast.style.cssText = 'pointer-events: auto; background: #ffffff; border: 1.5px solid #087f55; border-left: 5px solid #087f55; border-radius: 12px; padding: 13px 15px; box-shadow: 0 14px 35px rgba(12, 57, 47, 0.22); color: #17221d; font-size: 12.5px;';
        toast.innerHTML =
            '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;">' +
                '<strong style="color:#0c392f;font-size:13px;line-height:1.35;">' + escapeHtml(item.title) + '</strong>' +
                '<button type="button" aria-label="Tutup" style="border:none;background:transparent;color:#68766f;font-size:16px;line-height:1;cursor:pointer;font-weight:800;">&times;</button>' +
            '</div>' +
            (item.message ? '<p style="margin:5px 0 0;color:#475569;line-height:1.45;">' + escapeHtml(item.message) + '</p>' : '') +
            '<div style="margin-top:8px;display:flex;align-items:center;justify-content:space-between;gap:8px;">' +
                '<span style="font-size:11px;color:#68766f;">' + escapeHtml(item.time_ago || 'Baru saja') + '</span>' +
                '<a href="' + escapeHtml(item.url || '#') + '" style="font-size:12px;font-weight:800;color:#087f55;text-decoration:none;">' + escapeHtml(item.action_label || 'Lihat') + ' &rarr;</a>' +
            '</div>';

        const closeBtn = toast.querySelector('button');
        const linkEl = toast.querySelector('a');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => toast.remove());
        }
        if (linkEl) {
            linkEl.addEventListener('click', () => {
                markReadRequest(item.id);
            });
        }

        toastStack.appendChild(toast);
        setTimeout(() => {
            if (toast.parentNode) toast.remove();
        }, 9000);
    }

    function renderList(items) {
        if (!Array.isArray(items) || items.length === 0) {
            listEl.innerHTML = '<p style="padding:22px 16px;text-align:center;font-size:12.5px;color:#68766f;margin:0;">' + escapeHtml(emptyText) + '</p>';
            return;
        }

        listEl.innerHTML = items.map((item) => {
            return '<a href="' + escapeHtml(item.url) + '" data-notif-id="' + escapeHtml(item.id) + '" class="' + uid + '_item" style="display:block;padding:12px 16px;border-bottom:1px solid #eef2ef;text-decoration:none;background:' + (item.read ? '#ffffff' : '#f0f8f5') + ';">' +
                '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">' +
                    '<span style="font-size:12.5px;font-weight:800;color:#0c392f;line-height:1.35;">' + escapeHtml(item.title) + '</span>' +
                    (!item.read ? '<span style="width:8px;height:8px;border-radius:999px;background:#087f55;flex-shrink:0;margin-top:4px;"></span>' : '') +
                '</div>' +
                (item.message ? '<p style="margin:4px 0 0;font-size:12px;color:#475569;line-height:1.45;">' + escapeHtml(item.message) + '</p>' : '') +
                '<div style="margin-top:6px;display:flex;align-items:center;justify-content:space-between;font-size:11px;color:#68766f;">' +
                    '<span>' + escapeHtml(item.time_ago) + '</span>' +
                    '<span style="font-weight:700;color:#087f55;">' + escapeHtml(item.action_label) + ' &rarr;</span>' +
                '</div>' +
            '</a>';
        }).join('');
    }

    function pollNow() {
        fetch(pollUrl, { headers: { 'Accept': 'application/json' } })
            .then((r) => r.ok ? r.json() : null)
            .then((data) => {
                if (!data) return;
                updateBadge(Number(data.unread_count || 0));
                renderList(data.notifications || []);

                const seen = getSeenIds();
                const unreadNew = (data.notifications || []).filter((item) => !item.read && !seen.includes(item.id));
                unreadNew.slice(0, 2).forEach((item) => showToast(item));
            })
            .catch(() => {});
    }

    btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const isOpen = panel.style.display === 'block';
        panel.style.display = isOpen ? 'none' : 'block';
        btn.setAttribute('aria-expanded', String(!isOpen));
    });

    document.addEventListener('click', (e) => {
        if (!wrap.contains(e.target)) {
            panel.style.display = 'none';
            btn.setAttribute('aria-expanded', 'false');
        }
    });

    listEl.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-notif-id]');
        if (!link) return;
        const id = link.getAttribute('data-notif-id');
        if (id) {
            markReadRequest(id);
        }
    });

    if (readAllBtn) {
        readAllBtn.addEventListener('click', () => {
            markReadRequest(null).then(() => pollNow());
        });
    }

    // Pop up unseen unread notifications on initial load, then poll every 12 seconds
    const initialItems = @js($initialNotifications);
    const seenInitial = getSeenIds();
    initialItems.filter((item) => !item.read && !seenInitial.includes(item.id)).slice(0, 2).forEach((item) => showToast(item));
    setInterval(pollNow, 12000);
})();
</script>
