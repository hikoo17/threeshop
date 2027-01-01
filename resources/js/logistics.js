import * as maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import maplibreWorkerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';

maplibregl.setWorkerUrl(maplibreWorkerUrl);

const root = document.getElementById('logistics-app');

if (root) {
    const configNode = document.getElementById('logistics-config');
    const config = configNode ? JSON.parse(configNode.textContent) : {};

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    const $ = (selector, scope = root) => scope.querySelector(selector);
    const $$ = (selector, scope = root) => Array.from(scope.querySelectorAll(selector));

    const mapEl = $('#logistics-map');
    const state = {
        status: '',
        marketplace: '',
        carrier: '',
        q: '',
        selectedShipmentId: null,
        markers: null,
        alerts: [],
        unlocated: [],
    };

    const drawer = $('#logistics-drawer');
    const detailDrawer = $('#detail-drawer');

    function openDetailPanel() {
        detailDrawer?.classList.add('open');
    }

    function closeDetailPanel() {
        detailDrawer?.classList.remove('open');
    }

    function openDrawer(tab = null) {
        drawer?.classList.add('open');

        if (tab) {
            activateTab(tab);
        }
    }

    function closeDrawer() {
        drawer?.classList.remove('open');
    }

    function activateTab(target) {
        $$('[data-tab]').forEach((t) => {
            const active = t.dataset.tab === target;
            t.classList.toggle('bg-forest-600', active);
            t.classList.toggle('text-white', active);
            t.classList.toggle('text-ink-600', !active);
        });
        $$('[data-tab-panel]').forEach((p) => p.classList.toggle('hidden', p.dataset.tabPanel !== target));

        if (target === 'returns') {
            loadReturns();
        }
    }

    const fmtDate = (value) => {
        if (!value) {
            return '—';
        }

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return '—';
        }

        return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
    };

    const fmtRupiah = (value) => {
        if (value === null || value === undefined || Number.isNaN(Number(value))) {
            return '—';
        }

        return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value));
    };

    const fmtMoney = (value, currency) => {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        const num = Number(value);

        if (Number.isNaN(num)) {
            return '—';
        }

        try {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: currency || 'IDR',
                maximumFractionDigits: 0,
            }).format(num);
        } catch {
            return `${currency || 'IDR'} ${num.toLocaleString('id-ID')}`;
        }
    };

    const escapeHtml = (value) => String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');

    const readableStatusColor = (color) => ({
        '#3b82f6': '#1d4ed8',
        '#facc15': '#a16207',
        '#22c55e': '#15803d',
        '#ef4444': '#b91c1c',
        '#f97316': '#c2410c',
        '#9ca3af': '#4b5563',
    }[String(color || '').toLowerCase()] ?? '#1548c9');

    /* --------------------------------------------------------------------- */
    /* MapLibre initialization                                                */
    /* --------------------------------------------------------------------- */

    const osmStyle = {
        version: 8,
        glyphs: 'https://demotiles.maplibre.org/font/{fontstack}/{range}.pbf',
        sources: {
            osm: {
                type: 'raster',
                tiles: [config.osmTileUrl || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                tileSize: 256,
                attribution: '&copy; OpenStreetMap contributors',
            },
        },
        layers: [
            { id: 'osm-background', type: 'background', paint: { 'background-color': '#eef4fb' } },
            {
                id: 'osm-raster',
                type: 'raster',
                source: 'osm',
                paint: { 'raster-saturation': -0.12, 'raster-contrast': -0.04 },
            },
        ],
    };

    const mapStyleUrl = (name) => `https://api.maptiler.com/maps/${name}/style.json?key=${encodeURIComponent(config.maptilerKey)}`;

    const styleUrl = config.tileMode === 'maptiler' && config.maptilerKey
        ? mapStyleUrl('streets-v2')
        : null;

    const map = new maplibregl.Map({
        container: mapEl,
        style: styleUrl || osmStyle,
        center: config.center || [106.8456, -6.2088],
        zoom: config.zoom || 4,
        maxZoom: 20,
        fadeDuration: 0,
        maxTileCacheSize: 600,
        refreshExpiredTiles: false,
        attributionControl: true,
    });

    map.on('error', (event) => {
        const message = event?.error?.message || event?.message || (event?.error ? String(event.error) : 'unknown map error');
        console.error('[logistics-map]', message, event?.error ?? event);
    });

    map.on('style.load', () => {
        console.info('[logistics-map] style loaded');
    });

    map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');

    const popup = new maplibregl.Popup({ closeButton: false, offset: 24, maxWidth: '260px' });

    const marketplaceLogos = {
        shopee: '/images/shopee-logo.svg',
        tiktok: '/images/tiktok-logo.svg',
        lazada: '/images/lazada-logo.svg',
    };

    function loadImageElement(url) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => resolve(img);
            img.onerror = () => reject(new Error('image load failed: ' + url));
            img.src = url;
        });
    }

    function registerLogoIcons() {
        Object.entries(marketplaceLogos).forEach(async ([key, url]) => {
            try {
                const image = await loadImageElement(url);

                const size = 112;
                const canvas = document.createElement('canvas');
                canvas.width = size;
                canvas.height = size;
                const ctx = canvas.getContext('2d');

                ctx.clearRect(0, 0, size, size);
                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.arc(size / 2, size / 2, size / 2 - 2, 0, Math.PI * 2);
                ctx.fill();

                const naturalW = image.naturalWidth || image.width || size;
                const naturalH = image.naturalHeight || image.height || size;
                const scale = Math.min((size - 34) / naturalW, (size - 34) / naturalH);
                const w = naturalW * scale;
                const h = naturalH * scale;

                ctx.drawImage(image, (size - w) / 2, (size - h) / 2, w, h);
                const pixelData = ctx.getImageData(0, 0, size, size);

                if (!map.hasImage('logo-' + key)) {
                    map.addImage('logo-' + key, pixelData, { pixelRatio: 2 });
                }
            } catch (logoError) {
                console.warn('logistics.logo_load_failed', key, logoError);
            }
        });
    }

    const clusterPopup = new maplibregl.Popup({ closeButton: false, closeOnClick: false, offset: 0, maxWidth: '250px' });

    function setupMapLayers() {
        registerLogoIcons();

        map.addSource('shipments', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
            cluster: true,
            clusterMaxZoom: 20,
            clusterRadius: 76,
            clusterProperties: {
                c_transit: ['+', ['case', ['==', ['get', 'status'], 'in_transit'], 1, 0]],
                c_awaiting: ['+', ['case', ['==', ['get', 'status'], 'awaiting'], 1, 0]],
                c_delivered: ['+', ['case', ['==', ['get', 'status'], 'delivered'], 1, 0]],
                c_problem: ['+', ['case', ['==', ['get', 'status'], 'problem'], 1, 0]],
                c_return: ['+', ['case', ['==', ['get', 'status'], 'return'], 1, 0]],
            },
        });

        map.addSource('route', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
        map.addSource('selection', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });

        map.addLayer({
            id: 'route-points',
            type: 'circle',
            source: 'route',
            filter: ['==', ['geometry-type'], 'Point'],
            paint: {
                'circle-radius': 8,
                'circle-color': ['coalesce', ['get', 'color'], '#0ea5e9'],
                'circle-stroke-color': '#f8fafc',
                'circle-stroke-width': 1.6,
            },
        });

        map.addLayer({
            id: 'clusters',
            type: 'circle',
            source: 'shipments',
            filter: ['has', 'point_count'],
            paint: {
                'circle-color': '#1a5cf0',
                'circle-radius': ['step', ['get', 'point_count'], 22, 10, 30, 50, 40],
                'circle-stroke-color': '#ffffff',
                'circle-stroke-width': 2.5,
            },
        });

        map.addLayer({
            id: 'cluster-count',
            type: 'symbol',
            source: 'shipments',
            filter: ['has', 'point_count'],
            layout: {
                'text-field': ['get', 'point_count_abbreviated'],
                'text-size': 13,
                'text-font': ['Open Sans Semibold'],
            },
            paint: {
                'text-color': '#ffffff',
            },
        });

        map.addLayer({
            id: 'unclustered-point',
            type: 'circle',
            source: 'shipments',
            filter: ['!', ['has', 'point_count']],
            paint: {
                'circle-radius': 22,
                'circle-color': ['get', 'color'],
                'circle-stroke-color': '#f8fafc',
                'circle-stroke-width': 3,
            },
        });

        map.addLayer({
            id: 'unclustered-icon',
            type: 'symbol',
            source: 'shipments',
            filter: ['!', ['has', 'point_count']],
            layout: {
                'icon-image': ['concat', 'logo-', ['get', 'marketplace']],
                'icon-size': 0.74,
                'icon-allow-overlap': true,
                'icon-ignore-placement': true,
            },
        });

        map.addLayer({
            id: 'selection-halo',
            type: 'circle',
            source: 'selection',
            paint: {
                'circle-radius': 28,
                'circle-color': 'rgba(26, 92, 240, 0.16)',
                'circle-stroke-color': '#1a5cf0',
                'circle-stroke-width': 2,
            },
        });

    }

    function bindMapInteractions() {
        map.on('click', 'clusters', (event) => {
            const feature = event.features?.[0];
            const source = map.getSource('shipments');

            if (!feature || !source) {
                return;
            }

            const clusterId = feature.properties.cluster_id;
            const coordinates = feature.geometry.coordinates;

            clusterPopup.remove();

            source.getClusterLeaves(clusterId, 50, 0, (leavesError, leaves) => {
                if (leavesError || !Array.isArray(leaves) || leaves.length === 0) {
                    return;
                }

                const uniqueCoords = new Set(leaves.map((leaf) => leaf.geometry.coordinates.join(',')));

                if (uniqueCoords.size === 1) {
                    openClusterListPopup(leaves, coordinates);
                    return;
                }

                source.getClusterExpansionZoom(clusterId, (error, zoom) => {
                    if (error) {
                        return;
                    }

                    map.easeTo({ center: coordinates, zoom: zoom + 0.3 });
                });
            });
        });

        map.on('mouseenter', 'clusters', () => { map.getCanvas().style.cursor = 'pointer'; });
        map.on('mouseleave', 'clusters', () => {
            map.getCanvas().style.cursor = '';
            clusterPopup.remove();
        });
        map.on('mousemove', 'clusters', (event) => {
            const feature = event.features?.[0];

            if (!feature) {
                return;
            }

            clusterPopup
                .setLngLat(feature.geometry.coordinates)
                .setHTML(clusterBreakdownHtml(feature.properties))
                .addTo(map);
        });

        ['unclustered-point', 'unclustered-icon'].forEach((layerId) => {
            map.on('click', layerId, (event) => {
                const feature = event.features?.[0];

                if (!feature) {
                    return;
                }

                selectShipment(feature.properties.id, feature.geometry.coordinates);
            });

            map.on('mousemove', layerId, (event) => {
                const feature = event.features?.[0];

                if (!feature) {
                    return;
                }

                map.getCanvas().style.cursor = 'pointer';
                const props = feature.properties;

                popup
                    .setLngLat(feature.geometry.coordinates)
                    .setHTML(`
                        <div style="font-family: ui-monospace, monospace; font-size: 11px; line-height: 1.35;">
                            <div style="font-weight: 700; color:#1d2733;">${escapeHtml(props.tracking_number || props.external_order_id || 'Shipment')}</div>
                            <div style="color:${escapeHtml(readableStatusColor(props.color))}; font-weight: 600;">${escapeHtml(props.status_label || props.status)}</div>
                            <div style="color:#4a5d70;">${escapeHtml(props.carrier || 'Kurir belum diketahui')}</div>
                            <div style="color:#2c3744;">${escapeHtml(props.product_name || '')}</div>
                            <div style="color:#8195a8;">${escapeHtml(props.location_name || 'Lokasi checkpoint')}</div>
                        </div>
                    `)
                    .addTo(map);
            });

            map.on('mouseleave', layerId, () => {
                map.getCanvas().style.cursor = '';
                popup.remove();
            });
        });

    }

    map.on('load', () => {
        setupMapLayers();
        bindMapInteractions();
        loadMapData();
        loadAlerts();
    });

    const clusterStatusRows = [
        ['c_problem', '#ef4444', 'bermasalah'],
        ['c_return', '#f97316', 'retur'],
        ['c_transit', '#3b82f6', 'transit'],
        ['c_awaiting', '#facc15', 'menunggu'],
        ['c_delivered', '#22c55e', 'terkirim'],
    ];

    function clusterBreakdownHtml(props) {
        const rows = clusterStatusRows
            .map(([key, color, label]) => ({ color, label, count: Number(props[key] ?? 0) }))
            .filter((row) => row.count > 0);

        const total = rows.reduce((sum, row) => sum + row.count, 0);

        return `<div style="font-family: ui-monospace, monospace; font-size: 11px; line-height: 1.5; color:#2c3744;">
            <div style="font-weight:700; color:#1d2733;">${total} paket di area ini</div>
            ${rows.map((row) => `<div><span style="display:inline-block; width:8px; height:8px; border-radius:9999px; background:${row.color}; margin-right:6px;"></span>${row.count} ${row.label}</div>`).join('')}
            <div style="margin-top:4px; color:#8195a8;">Klik untuk pisahkan / lihat daftar paket</div>
        </div>`;
    }

    function openClusterListPopup(leaves, coordinates) {
        const shown = leaves.slice(0, 12);
        const rows = shown.map((leaf) => {
            const props = leaf.properties || {};

            return `<button type="button" data-cluster-shipment="${escapeHtml(props.id)}" style="display:flex; width:100%; align-items:center; gap:6px; padding:3px 0; background:none; border:0; text-align:left; color:#2c3744; cursor:pointer; font-family:ui-monospace, monospace; font-size:11px;">
                <span style="flex:none; width:8px; height:8px; border-radius:9999px; background:${escapeHtml(props.color || '#94a3b8')};"></span>
                <span style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHtml(props.tracking_number || props.external_order_id || 'Shipment #' + props.id)}</span>
                <span style="margin-left:auto; flex:none; color:#8195a8; font-size:10px;">${escapeHtml(props.status_label || '')}</span>
            </button>`;
        }).join('');

        const more = leaves.length > shown.length
            ? `<div style="margin-top:2px; font-size:10px; color:#8195a8;">+${leaves.length - shown.length} paket lainnya</div>`
            : '';

        popup
            .setLngLat(coordinates)
            .setHTML(`<div style="font-family: ui-monospace, monospace; font-size: 11px; color:#2c3744;">
                <div style="font-weight:700; color:#1d2733; margin-bottom:2px;">${leaves.length} paket di lokasi yang sama</div>
                ${rows}
                ${more}
            </div>`)
            .addTo(map);

        popup.getElement()?.querySelectorAll('[data-cluster-shipment]').forEach((button) => {
            button.addEventListener('click', () => {
                popup.remove();
                selectShipment(Number(button.dataset.clusterShipment), coordinates);
            });
        });
    }

    /* --------------------------------------------------------------------- */
    /* Data loading                                                           */
    /* --------------------------------------------------------------------- */

    function buildQuery() {
        const params = new URLSearchParams();

        if (state.status) params.set('status', state.status);
        if (state.marketplace) params.set('marketplace', state.marketplace);
        if (state.carrier) params.set('carrier', state.carrier);
        if (state.q) params.set('q', state.q);

        return params.toString();
    }

    async function loadMapData() {
        setSyncStatus('Memuat data…');

        try {
            const response = await fetch(`/api/logistics/map?${buildQuery()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const json = await response.json();
            const source = map.getSource('shipments');

            if (source) {
                source.setData(json.data);
            }

            updateSummary(json.summary || {});
            updateMeta(json.data?.meta, json.last_sync_at);
            state.unlocated = Array.isArray(json.unlocated) ? json.unlocated : [];
            renderUnlocated();
            setSyncStatus('Data sinkron');
        } catch (error) {
            setSyncStatus('Gagal memuat data');
            console.error('logistics.map_load_failed', error);
        }
    }

    async function loadAlerts() {
        try {
            const response = await fetch('/api/logistics/alerts', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                return;
            }

            const json = await response.json();
            state.alerts = Array.isArray(json.data) ? json.data : [];
            renderAlerts();
        } catch (error) {
            console.error('logistics.alerts_load_failed', error);
        }
    }

    function updateSummary(summary) {
        Object.entries(summary).forEach(([key, value]) => {
            const el = $(`[data-summary="${key}"]`);

            if (el) {
                el.textContent = Number(value ?? 0).toLocaleString('id-ID');
            }
        });
    }

    function updateMeta(meta, lastSyncAt) {
        const metaEl = $('#logistics-meta');

        if (!metaEl || !meta) {
            return;
        }

        const parts = [
            `${Number(meta.mapped ?? 0).toLocaleString('id-ID')} titik di map`,
            `${Number(meta.unlocated ?? 0).toLocaleString('id-ID')} paket tanpa koordinat`,
        ];

        if (meta.truncated) {
            parts.push('sebagian data dipotong (filter lebih spesifik)');
        }

        parts.push(`Sinkron terakhir: ${fmtDate(lastSyncAt)}`);
        metaEl.textContent = parts.join(' · ');

        const emptyState = $('#map-empty');

        if (emptyState) {
            emptyState.classList.toggle('hidden', Number(meta.mapped ?? 0) > 0);
        }
    }

    function setSyncStatus(text) {
        const el = $('#logistics-sync-status');

        if (el) {
            el.textContent = text;
        }
    }

    function renderUnlocated() {
        const list = $('#unlocated-list');
        const count = $('#unlocated-count');

        if (!list) {
            return;
        }

        const items = state.unlocated || [];

        if (count) {
            count.textContent = items.length > 0 ? `${items.length} paket` : '';
        }

        if (items.length === 0) {
            list.innerHTML = '<p class="text-[11px] text-ink-500">Semua paket berresi sudah punya koordinat atau belum ada data.</p>';
            return;
        }

        list.innerHTML = items.map((item) => `
            <div class="flex items-center justify-between gap-2 rounded-lg border border-ink-200 bg-white px-2.5 py-2">
                <div class="min-w-0">
                    <p class="truncate font-mono text-[11px] text-ink-900">${escapeHtml(item.tracking_number || item.external_order_id)}</p>
                    <p class="truncate text-[10px] text-ink-500">${escapeHtml(item.carrier || 'Kurir —')} · ${escapeHtml(item.status_label || item.status || '—')}</p>
                </div>
                <button type="button" data-track-shipment="${escapeHtml(item.id)}" data-label="Lacak" class="shrink-0 rounded-md border border-forest-200 bg-forest-50 px-2 py-1 text-[10px] font-semibold text-forest-700 transition hover:bg-forest-100 disabled:opacity-50">Lacak</button>
            </div>
        `).join('');
    }

    async function trackShipment(shipmentId, button) {
        if (!shipmentId || button?.dataset.busy === '1') {
            return;
        }

        const originalLabel = button?.dataset.label || button?.textContent || 'Lacak';

        if (button) {
            button.dataset.busy = '1';
            button.disabled = true;
            button.textContent = 'Melacak…';
        }

        setSyncStatus('Melacak via RajaOngkir…');

        try {
            const response = await fetch(`/api/logistics/shipments/${shipmentId}/track`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                },
            });

            const json = await response.json().catch(() => ({}));

            if (!response.ok) {
                setSyncStatus(json.message || 'Gagal melacak via RajaOngkir.');

                if (button) {
                    button.disabled = false;
                    button.dataset.busy = '0';
                    button.textContent = originalLabel;
                }

                return;
            }

            setSyncStatus(json.message || 'Pelacakan RajaOngkir selesai.');
            await loadMapData();

            if (Number(state.selectedShipmentId) === Number(shipmentId)) {
                if (json.detail) {
                    renderDetail(json.detail);
                } else {
                    await loadShipmentDetail(Number(shipmentId));
                }
            }
        } catch (error) {
            setSyncStatus('Gagal melacak via RajaOngkir.');
            console.error('logistics.track_failed', error);

            if (button) {
                button.disabled = false;
                button.dataset.busy = '0';
                button.textContent = originalLabel;
            }
        }
    }

    /* --------------------------------------------------------------------- */
    /* Detail & selection                                                     */
    /* --------------------------------------------------------------------- */

    function selectShipment(shipmentId, coordinates) {
        state.selectedShipmentId = Number(shipmentId);
        openDetailPanel();

        if (Array.isArray(coordinates)) {
            map.flyTo({ center: coordinates, zoom: Math.max(map.getZoom(), 14), essential: true });

            map.getSource('selection')?.setData({
                type: 'FeatureCollection',
                features: [{ type: 'Feature', geometry: { type: 'Point', coordinates }, properties: {} }],
            });
        }

        loadShipmentDetail(state.selectedShipmentId);
    }

    async function loadShipmentDetail(shipmentId) {
        const panel = $('#detail-panel');

        if (panel) {
            panel.innerHTML = '<p class="text-xs text-ink-500">Memuat detail pengiriman…</p>';
        }

        try {
            const response = await fetch(`/api/logistics/shipments/${shipmentId}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const json = await response.json();
            renderDetail(json.data);
        } catch (error) {
            if (panel) {
                panel.innerHTML = '<p class="text-xs text-red-600">Gagal memuat detail pengiriman.</p>';
            }

            console.error('logistics.detail_load_failed', error);
        }
    }

    function renderDetail(detail) {
        const panel = $('#detail-panel');
        const shipment = detail?.shipment;

        if (!panel || !shipment) {
            return;
        }

        const timelineHtml = (detail.timeline || []).map((item) => `
            <li class="relative border-l border-ink-200 pl-4 pb-4">
                <span class="absolute -left-[5px] top-1 h-2.5 w-2.5 rounded-full" style="background:${escapeHtml(item.color || '#60758a')}"></span>
                <p class="text-[11px] font-semibold" style="color:${escapeHtml(readableStatusColor(item.color))}">${escapeHtml(item.status_label || item.status_raw || 'Status')}</p>
                <p class="mt-0.5 text-[11px] text-ink-700">${escapeHtml(item.description || '—')}</p>
                <p class="mt-0.5 text-[10px] text-ink-500">
                    ${escapeHtml(item.location_name || 'Lokasi tidak tersedia')} · ${escapeHtml(fmtDate(item.event_time))}
                    ${item.source === 'rajaongkir' ? ' · <span class="text-forest-600">RajaOngkir</span>' : ''}
                    ${item.location_source === 'geocoded' ? ' · <span class="text-amber-600">lokasi estimasi (geocoding)</span>' : ''}
                    ${item.location_source === 'simulated' ? ' · <span class="text-ink-400">checkpoint simulasi</span>' : ''}
                </p>
            </li>
        `).join('');

        const alertsHtml = (detail.alerts || []).map((alert) => `
            <div class="mt-2 rounded-lg border border-red-200 bg-red-50 p-2.5 text-[11px]">
                <p class="font-semibold text-red-600">${escapeHtml(alert.priority_label)} · ${escapeHtml(alert.title || alert.type)}</p>
                <p class="mt-0.5 text-ink-800">${escapeHtml(alert.description || '')}</p>
                <p class="mt-0.5 text-ink-500">${escapeHtml(alert.reason || '')}</p>
            </div>
        `).join('');

        const recipient = detail.recipient || {};
        const lastLocation = shipment.last_location;

        panel.innerHTML = `
            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-[10px] uppercase tracking-[0.2em] text-ink-500">${escapeHtml(shipment.marketplace_label || shipment.marketplace || 'Marketplace')}</p>
                    <h3 class="break-all font-mono text-sm font-bold text-ink-900">${escapeHtml(shipment.tracking_number || shipment.external_order_id)}</h3>
                </div>
                <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold" style="background:${escapeHtml(shipment.color || '#60758a')}1f; color:${escapeHtml(readableStatusColor(shipment.color))}; border:1px solid ${escapeHtml(shipment.color || '#60758a')}66">
                    ${escapeHtml(shipment.status_label || shipment.status)}
                </span>
            </div>

            <dl class="mt-3 space-y-1.5 text-[11px]">
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Order ID</dt><dd class="text-right font-mono text-ink-800">${escapeHtml(shipment.external_order_id)}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Ekspedisi</dt><dd class="text-right text-ink-800">${escapeHtml(shipment.carrier || '—')}</dd></div>
                ${shipment.shipping_fee != null ? `<div class="flex justify-between gap-3"><dt class="text-ink-500">Ongkir estimasi</dt><dd class="text-right text-ink-800">${escapeHtml(fmtMoney(shipment.shipping_fee, shipment.currency))}</dd></div>` : ''}
                ${shipment.actual_shipping_fee != null ? `<div class="flex justify-between gap-3"><dt class="text-ink-500">Ongkir aktual</dt><dd class="text-right text-ink-800">${escapeHtml(fmtMoney(shipment.actual_shipping_fee, shipment.currency))}${shipment.actual_shipping_fee_confirmed === false ? ' <span class="text-[10px] text-amber-600">(belum terkonfirmasi)</span>' : ''}</dd></div>` : ''}
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Penerima</dt><dd class="text-right text-ink-800">${escapeHtml(recipient.name || '—')}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Alamat tujuan</dt><dd class="text-right text-ink-700">${escapeHtml(recipient.address || '—')}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Lokasi terakhir</dt><dd class="text-right text-ink-700">${escapeHtml(lastLocation?.name || 'Belum tersedia')}${lastLocation ? ` <span class="text-[10px] text-ink-500">(${escapeHtml(lastLocation.source)})</span>` : ''}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Update terakhir</dt><dd class="text-right text-ink-700">${escapeHtml(fmtDate(shipment.last_event_at))}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Batas kirim</dt><dd class="text-right ${shipment.late ? 'text-red-600' : 'text-ink-700'}">${shipment.ship_by_date ? escapeHtml(fmtDate(shipment.ship_by_date)) + (shipment.late ? ' (terlambat)' : '') : '—'}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Estimasi tiba</dt><dd class="text-right text-ink-500">Tidak tersedia dari marketplace</dd></div>
            </dl>

            ${alertsHtml}

            ${detail.return ? `
                <div class="mt-3 rounded-lg border border-orange-200 bg-orange-50 p-2.5 text-[11px]">
                    <p class="font-semibold text-orange-700">Retur · ${escapeHtml(detail.return.status_label)}</p>
                    <p class="mt-0.5 text-ink-700">Sudah kembali ke penjual: ${detail.return.is_returned ? 'Ya' : 'Belum'}</p>
                    <p class="mt-0.5 text-ink-500">Update: ${escapeHtml(fmtDate(detail.return.last_event_at))}</p>
                </div>
            ` : ''}

            <div class="mt-4">
                <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-ink-500">Riwayat perjalanan</p>
                ${timelineHtml
                    ? `<ol class="mt-2">${timelineHtml}</ol>`
                    : '<p class="mt-2 text-[11px] text-ink-500">Belum ada checkpoint tracking dari marketplace.</p>'}
            </div>

            <div class="mt-4 flex flex-wrap gap-2 text-[11px]">
                ${shipment.tracking_number ? `<button type="button" data-track-shipment="${escapeHtml(shipment.id)}" data-label="Lacak via RajaOngkir" class="btn btn-accent btn-sm">Lacak via RajaOngkir</button>` : ''}
                ${shipment.order_link ? `<a href="${escapeHtml(shipment.order_link)}" class="btn btn-secondary btn-sm">Detail Pesanan</a>` : ''}
                ${shipment.tracking_link ? `<a href="${escapeHtml(shipment.tracking_link)}" class="btn btn-secondary btn-sm">Halaman Tracking</a>` : ''}
            </div>
        `;

        drawRoute(detail.route || [], shipment.last_location);
    }

    function drawRoute(routePoints, lastLocation) {
        const source = map.getSource('route');

        if (!source) {
            return;
        }

        // Riwayat perjalanan ditampilkan sebagai deretan ikon checkpoint
        // (bukan garis jalur yang bisa menyiratkan rute aktual kurir).
        const features = [];

        routePoints.forEach((point) => {
            features.push({
                type: 'Feature',
                geometry: { type: 'Point', coordinates: [Number(point.lng), Number(point.lat)] },
                properties: {
                    name: point.name,
                    status: point.status,
                    color: point.color,
                },
            });
        });

        if (routePoints.length > 0 && lastLocation && lastLocation.latitude != null && lastLocation.longitude != null) {
            map.getSource('selection')?.setData({
                type: 'FeatureCollection',
                features: [{ type: 'Feature', geometry: { type: 'Point', coordinates: [lastLocation.longitude, lastLocation.latitude] }, properties: {} }],
            });
        }

        source.setData({ type: 'FeatureCollection', features });
    }

    /* --------------------------------------------------------------------- */
    /* Alerts & returns                                                       */
    /* --------------------------------------------------------------------- */

    function priorityTone(priority) {
        return {
            CRITICAL: 'border-red-200 bg-red-50 text-red-700',
            HIGH: 'border-orange-200 bg-orange-50 text-orange-700',
            MEDIUM: 'border-amber-200 bg-amber-50 text-amber-700',
            LOW: 'border-ink-200 bg-ink-50 text-ink-600',
        }[priority] ?? 'border-ink-200 bg-ink-50 text-ink-600';
    }

    function renderAlerts() {
        const container = $('#alerts-list');

        if (!container) {
            return;
        }

        const counter = $('#alerts-count');

        if (counter) {
            counter.textContent = String(state.alerts.length);
        }

        if (state.alerts.length === 0) {
            container.innerHTML = '<p class="text-[11px] text-ink-500">Tidak ada alert aktif.</p>';
            return;
        }

        container.innerHTML = state.alerts.map((alert) => `
            <button type="button" data-alert-id="${alert.id}" data-shipment-id="${alert.shipment_id ?? ''}" data-lat="${alert.latitude ?? ''}" data-lng="${alert.longitude ?? ''}" class="alert-item block w-full rounded-lg border p-2.5 text-left text-[11px] transition hover:shadow-sm ${priorityTone(alert.priority)}">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold">${escapeHtml(alert.priority_label || alert.priority)}</span>
                    <span class="text-[10px] opacity-70">${escapeHtml(fmtDate(alert.detected_at))}</span>
                </div>
                <p class="mt-1 font-semibold text-ink-900">${escapeHtml(alert.title || alert.type)}</p>
                <p class="mt-0.5 text-ink-700">${escapeHtml(alert.tracking_number || alert.order_id || '')}</p>
            </button>
        `).join('');

        $$('.alert-item', container).forEach((el) => {
            el.addEventListener('click', () => {
                const shipmentId = el.dataset.shipmentId;
                const lat = parseFloat(el.dataset.lat);
                const lng = parseFloat(el.dataset.lng);

                if (shipmentId) {
                    const coords = Number.isFinite(lat) && Number.isFinite(lng) ? [lng, lat] : null;
                    selectShipment(shipmentId, coords);
                }
            });
        });

        // expose alert ids for ack via data attributes (handled in loadAlerts+listener)
        renderAlertsActions();
    }

    function renderAlertsActions() {
        const container = $('#alerts-list');

        if (!container) {
            return;
        }

        // Currently ack is optional via button on each alert: add small ack buttons without nesting buttons.
        $$('.alert-item', container).forEach((el) => {
            if (el.querySelector('.ack-btn')) {
                return;
            }

            const ack = document.createElement('span');
            ack.className = 'ack-btn mt-1 inline-block rounded border border-ink-200 bg-white px-1.5 py-0.5 text-[10px] text-ink-600 hover:border-forest-400 hover:text-forest-700';
            ack.textContent = 'Tandai ditangani';
            ack.addEventListener('click', async (event) => {
                event.stopPropagation();

                try {
                    const res = await fetch(`/api/logistics/alerts/${el.dataset.alertId}/ack`, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrf,
                        },
                    });

                    if (res.ok) {
                        el.classList.add('opacity-50');
                        el.querySelector('.ack-btn')?.remove();
                    }
                } catch (error) {
                    console.error('logistics.ack_failed', error);
                }
            });

            el.appendChild(ack);
        });
    }

    async function loadReturns() {
        try {
            const response = await fetch('/api/logistics/returns', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                return;
            }

            const json = await response.json();
            renderReturns(Array.isArray(json.data) ? json.data : []);
        } catch (error) {
            console.error('logistics.returns_load_failed', error);
        }
    }

    function renderReturns(returns) {
        const container = $('#returns-list');

        if (!container) {
            return;
        }

        if (returns.length === 0) {
            container.innerHTML = '<p class="text-[11px] text-ink-500">Belum ada data retur.</p>';
            return;
        }

        container.innerHTML = returns.map((item) => `
            <div class="rounded-lg border border-orange-200 bg-orange-50/60 p-2.5 text-[11px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono text-orange-700">${escapeHtml(item.external_order_id)}</span>
                    <span class="text-[10px] text-ink-500">${escapeHtml(fmtDate(item.last_event_at))}</span>
                </div>
                <p class="mt-1 text-ink-800">${escapeHtml(item.status_label || item.status)}</p>
                <p class="mt-0.5 text-ink-500">${escapeHtml(item.marketplace_label || item.marketplace || '')} · ${escapeHtml(item.carrier || 'ekspedisi belum diketahui')}</p>
                <p class="mt-0.5 text-ink-500">Sudah kembali: ${item.is_returned ? 'Ya' : 'Belum'} ${item.status ? `· ${escapeHtml(item.status)}` : ''}</p>
            </div>
        `).join('');
    }

    /* --------------------------------------------------------------------- */
    /* Filters, tabs, sync, polling                                           */
    /* --------------------------------------------------------------------- */

    function bindControls() {
        $('#filter-status')?.addEventListener('change', (event) => {
            state.status = event.target.value;
            loadMapData();
        });

        $('#filter-marketplace')?.addEventListener('change', (event) => {
            state.marketplace = event.target.value;
            loadMapData();
        });

        $('#filter-carrier')?.addEventListener('change', (event) => {
            state.carrier = event.target.value;
            loadMapData();
        });

        let searchTimer = null;

        $('#filter-search')?.addEventListener('input', (event) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                state.q = event.target.value.trim();
                loadMapData();
            }, 350);
        });

        $('#filter-reset')?.addEventListener('click', () => {
            state.status = '';
            state.marketplace = '';
            state.carrier = '';
            state.q = '';

            ['#filter-status', '#filter-marketplace', '#filter-carrier', '#filter-search'].forEach((selector) => {
                const el = $(selector);

                if (el) el.value = '';
            });

            loadMapData();
        });

        $('#sync-logistics')?.addEventListener('click', async () => {
            setSyncStatus('Menjadwalkan sinkronisasi…');

            try {
                const res = await fetch('/api/logistics/sync', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                    },
                });

                if (res.ok) {
                    setSyncStatus('Sinkronisasi dijadwalkan');
                    setTimeout(() => { loadMapData(); loadAlerts(); }, 2500);
                } else {
                    setSyncStatus('Gagal menjadwalkan sinkronisasi');
                }
            } catch (error) {
                setSyncStatus('Gagal menjadwalkan sinkronisasi');
                console.error('logistics.sync_failed', error);
            }
        });

        $$('[data-tab]').forEach((tab) => {
            tab.addEventListener('click', () => activateTab(tab.dataset.tab));
        });

        $('#drawer-toggle')?.addEventListener('click', () => {
            if (drawer?.classList.contains('open')) {
                closeDrawer();
            } else {
                openDrawer();
            }
        });

        $('#drawer-close')?.addEventListener('click', closeDrawer);
        $('#detail-close')?.addEventListener('click', closeDetailPanel);

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeDrawer();
                closeDetailPanel();
            }
        });

        const legendToggle = $('#legend-toggle');
        legendToggle?.addEventListener('click', () => {
            $('#legend-body')?.classList.toggle('hidden');
        });

        root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-track-shipment]');

            if (!button) {
                return;
            }

            event.preventDefault();
            trackShipment(button.dataset.trackShipment, button);
        });
    }

    bindControls();

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            loadMapData();
            loadAlerts();
        }
    });

    setInterval(() => {
        if (document.visibilityState === 'visible') {
            loadMapData();
            loadAlerts();
        }
    }, 45000);
}
