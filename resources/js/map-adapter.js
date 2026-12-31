/**
 * Commercial-ready Map Provider Adapter (Leaflet-backed).
 *
 * Isolates tile provider configuration, Leaflet instance lifecycle, resize /
 * modal visibility handling (`invalidateSize()`), and tile error fallbacks so
 * switching providers never touches marker logic, GPS, reverse geocoding,
 * address forms, or checkout.
 *
 * Safe to import in Node unit tests: Leaflet + its CSS are dynamically
 * imported only inside browser execution (`mount()`).
 */

const BLOCKED_TILE_HOSTS = new Set([
  'tile.openstreetmap.org',
  'a.tile.openstreetmap.org',
  'b.tile.openstreetmap.org',
  'c.tile.openstreetmap.org',
]);

export const DEFAULT_CLIENT_MAP_CONFIG = Object.freeze({
  provider: 'esri',
  tileUrl: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}',
  attribution: 'Tiles &copy; Esri &mdash; Source: Esri, TomTom, Garmin, FAO, NOAA, USGS',
  subdomains: [],
  minZoom: 5,
  maxZoom: 19,
  timeoutMs: 10000,
  usesProxy: false,
  reverseGeocodeUrl: '/peta/reverse-geocode',
});

export function isBlockedTileUrl(url) {
  if (typeof url !== 'string' || !url.trim()) return false;
  try {
    const parsed = new URL(url, 'https://planetshoes.id');
    return BLOCKED_TILE_HOSTS.has(parsed.hostname.toLowerCase());
  } catch {
    return false;
  }
}

export function normalizeMapConfig(raw = null) {
  const src = raw && typeof raw === 'object' ? raw : {};
  let tileUrl = typeof src.tileUrl === 'string' && src.tileUrl.trim() ? src.tileUrl.trim() : DEFAULT_CLIENT_MAP_CONFIG.tileUrl;
  let provider = typeof src.provider === 'string' && src.provider.trim() ? src.provider.trim() : DEFAULT_CLIENT_MAP_CONFIG.provider;
  let attribution = typeof src.attribution === 'string' && src.attribution.trim() ? src.attribution.trim() : DEFAULT_CLIENT_MAP_CONFIG.attribution;

  if (isBlockedTileUrl(tileUrl)) {
    tileUrl = DEFAULT_CLIENT_MAP_CONFIG.tileUrl;
    provider = DEFAULT_CLIENT_MAP_CONFIG.provider;
    attribution = DEFAULT_CLIENT_MAP_CONFIG.attribution;
  }

  const minZoom = Number.isFinite(Number(src.minZoom)) ? Math.max(1, Math.min(18, Number(src.minZoom))) : DEFAULT_CLIENT_MAP_CONFIG.minZoom;
  const maxZoom = Number.isFinite(Number(src.maxZoom)) ? Math.max(minZoom, Math.min(20, Number(src.maxZoom))) : DEFAULT_CLIENT_MAP_CONFIG.maxZoom;
  const timeoutMs = Number.isFinite(Number(src.timeoutMs)) ? Math.max(2000, Math.min(30000, Number(src.timeoutMs))) : DEFAULT_CLIENT_MAP_CONFIG.timeoutMs;
  const subdomains = Array.isArray(src.subdomains) ? src.subdomains.filter(s => typeof s === 'string' && s.length > 0) : [];
  const reverseGeocodeUrl = src.reverseGeocodeUrl === null
    ? null
    : (typeof src.reverseGeocodeUrl === 'string' && src.reverseGeocodeUrl.trim()
      ? src.reverseGeocodeUrl.trim()
      : DEFAULT_CLIENT_MAP_CONFIG.reverseGeocodeUrl);

  return {
    provider,
    tileUrl,
    attribution,
    subdomains,
    minZoom,
    maxZoom,
    timeoutMs,
    usesProxy: Boolean(src.usesProxy),
    reverseGeocodeUrl,
  };
}

export function readMapConfigFromDom(doc = typeof document !== 'undefined' ? document : null) {
  if (!doc) return normalizeMapConfig();
  const el = doc.getElementById('map-config');
  if (!el || !el.textContent) return normalizeMapConfig();
  try {
    return normalizeMapConfig(JSON.parse(el.textContent));
  } catch {
    return normalizeMapConfig();
  }
}

export function classifyTileError({ status = 0, offline = false, timedOut = false } = {}) {
  if (offline) {
    return {
      code: 'OFFLINE',
      title: 'Koneksi internet terputus',
      message: 'Tile peta tidak dapat dimuat saat perangkat offline. Kamu tetap dapat memasukkan lintang/bujur manual atau mencoba lagi saat online.',
    };
  }
  if (timedOut) {
    return {
      code: 'TIMEOUT',
      title: 'Waktu muat tile peta habis',
      message: 'Server peta merespons terlalu lama. Coba muat ulang peta, gunakan GPS, atau isi koordinat secara manual.',
    };
  }
  if (status === 401 || status === 403) {
    return {
      code: 'AUTH_OR_FORBIDDEN',
      title: 'Tile peta ditolak oleh penyedia peta',
      message: 'Akses tile peta sementara ditolak (HTTP ' + status + '). Form alamat tetap berfungsi — kamu bisa mengisi koordinat manual atau menggunakan GPS.',
    };
  }
  if (status === 429) {
    return {
      code: 'RATE_LIMITED',
      title: 'Batas permintaan peta tercapai',
      message: 'Penyedia peta membatasi permintaan sementara (HTTP 429). Tunggu sebentar, lalu muat ulang peta atau gunakan koordinat manual.',
    };
  }
  if (status === 404) {
    return {
      code: 'NOT_FOUND',
      title: 'Tile peta tidak ditemukan pada level zoom ini',
      message: 'Coba perkecil zoom peta, muat ulang peta, atau isi koordinat lintang/bujur secara manual.',
    };
  }
  if (status >= 500) {
    return {
      code: 'SERVER_ERROR',
      title: 'Server peta sedang mengalami gangguan',
      message: 'Layanan tile peta sedang bermasalah (HTTP ' + status + '). Kamu tetap dapat menggunakan GPS atau mengisi koordinat manual.',
    };
  }
  return {
    code: 'TILE_LOAD_FAILED',
    title: 'Tile peta sedang tidak tersedia',
    message: 'Gambar peta tidak dapat dimuat saat ini. Form alamat tetap aktif — gunakan tombol GPS atau isi lintang dan bujur secara manual.',
  };
}

let leafletPromise = null;
async function loadLeaflet() {
  if (!leafletPromise) {
    leafletPromise = Promise.all([
      import('leaflet'),
      import('leaflet/dist/leaflet.css'),
    ]).then(([mod]) => mod.default || mod);
  }
  return leafletPromise;
}

const adapterRegistry = new WeakMap();

/**
 * Create or reuse a single Leaflet map adapter mounted on `container`.
 * Calling this repeatedly across modal open/close cycles never creates
 * duplicate Leaflet instances or triggers "Map container is already initialized".
 */
export async function ensureLeafletMapAdapter(container, {
  config = readMapConfigFromDom(),
  lat,
  lng,
  zoom = 15,
  centerPin = false,
  onLocationChange,
  onDragStateChange,
  onZoomChange,
  onTileStatusChange,
} = {}) {
  const L = await loadLeaflet();
  const resolvedConfig = normalizeMapConfig(config);

  let adapter = adapterRegistry.get(container);

  if (adapter && adapter.container === container && adapter.map) {
    adapter.callbacks = { onLocationChange, onDragStateChange, onZoomChange, onTileStatusChange };
    adapter.setView(lat, lng, zoom);
    return adapter;
  }

  // Clear any residual Leaflet stamp if container was externally reset.
  if (container._leaflet_id) {
    delete container._leaflet_id;
  }

  const callbacks = { onLocationChange, onDragStateChange, onZoomChange, onTileStatusChange };

  const map = L.map(container, {
    center: [lat, lng],
    zoom: Math.max(resolvedConfig.minZoom, Math.min(resolvedConfig.maxZoom, zoom)),
    minZoom: resolvedConfig.minZoom,
    maxZoom: resolvedConfig.maxZoom,
    zoomControl: false, // Floating HUD provides custom Planet Shoes +/- zoom buttons
    attributionControl: true,
    preferCanvas: false,
  });

  const pinIcon = L.divIcon({
    className: 'ps-leaflet-pin-icon',
    iconSize: [32, 42],
    iconAnchor: [16, 40],
    html: `<svg viewBox="0 0 32 42" width="32" height="42" fill="none" aria-hidden="true">
      <path d="M16 1C7.716 1 1 7.716 1 16c0 10.5 13.4 23.6 14.3 24.5a1 1 0 0 0 1.4 0C17.6 39.6 31 26.5 31 16 31 7.716 24.284 1 16 1Z" fill="#171717" stroke="#ffea00" stroke-width="2.5"/>
      <circle cx="16" cy="15.5" r="5.5" fill="#ffea00"/>
    </svg>`,
  });

  const marker = centerPin
    ? null
    : L.marker([lat, lng], {
      draggable: true,
      icon: pinIcon,
      keyboard: true,
      title: 'Geser pin ke lokasi alamat',
    }).addTo(map);

  let suppressMoveEnd = false;
  let pendingMoveReason = 'drag';

  let tileLayer = null;
  let loadedCount = 0;
  let errorCount = 0;
  let loadTimer = null;
  let probeInFlight = false;
  let hasReportedError = false;

  function clearLoadTimer() {
    if (loadTimer) {
      clearTimeout(loadTimer);
      loadTimer = null;
    }
  }

  async function probeTileStatus(tileSrc) {
    if (probeInFlight || !tileSrc) return 0;
    // Only probe same-origin proxy URLs cleanly; cross-origin opaque fetches won't expose status.
    try {
      const url = new URL(tileSrc, window.location.origin);
      if (url.origin !== window.location.origin) return 0;
      probeInFlight = true;
      const resp = await fetch(url.toString(), { method: 'GET', credentials: 'same-origin' });
      return resp.status;
    } catch {
      return 0;
    } finally {
      probeInFlight = false;
    }
  }

  function mountTileLayer() {
    if (tileLayer) {
      map.removeLayer(tileLayer);
      tileLayer = null;
    }
    loadedCount = 0;
    errorCount = 0;
    hasReportedError = false;
    clearLoadTimer();

    const layerOptions = {
      attribution: resolvedConfig.attribution,
      minZoom: resolvedConfig.minZoom,
      maxZoom: resolvedConfig.maxZoom,
      crossOrigin: true,
      updateWhenIdle: false,
      keepBuffer: 2,
    };
    if (resolvedConfig.subdomains.length > 0) {
      layerOptions.subdomains = resolvedConfig.subdomains;
    }

    tileLayer = L.tileLayer(resolvedConfig.tileUrl, layerOptions);

    tileLayer.on('loading', () => {
      clearLoadTimer();
      loadTimer = setTimeout(() => {
        if (loadedCount === 0 && !hasReportedError) {
          hasReportedError = true;
          const offline = typeof navigator !== 'undefined' && navigator.onLine === false;
          adapter.callbacks.onTileStatusChange?.({
            ok: false,
            ...classifyTileError({ offline, timedOut: !offline }),
          });
        }
      }, resolvedConfig.timeoutMs);
    });

    tileLayer.on('tileload', () => {
      loadedCount += 1;
      clearLoadTimer();
      if (hasReportedError) {
        hasReportedError = false;
      }
      adapter.callbacks.onTileStatusChange?.({ ok: true, loadedCount });
    });

    tileLayer.on('tileerror', async (event) => {
      errorCount += 1;
      // Only raise full fallback notice when no tiles have loaded or repeated errors occur.
      if (loadedCount > 0 && errorCount < 4) return;
      clearLoadTimer();
      const offline = typeof navigator !== 'undefined' && navigator.onLine === false;
      const status = offline ? 0 : await probeTileStatus(event?.tile?.src || '');
      hasReportedError = true;
      adapter.callbacks.onTileStatusChange?.({
        ok: false,
        ...classifyTileError({ status, offline }),
      });
    });

    tileLayer.addTo(map);
  }

  if (marker) {
    marker.on('dragend', () => {
      const pos = marker.getLatLng();
      adapter.callbacks.onLocationChange?.({
        lat: Number(pos.lat.toFixed(8)),
        lng: Number(pos.lng.toFixed(8)),
        reason: 'drag',
      });
    });
  } else {
    map.on('movestart', () => {
      if (!suppressMoveEnd) {
        adapter.callbacks.onDragStateChange?.(true);
      }
    });
    map.on('moveend', () => {
      adapter.callbacks.onDragStateChange?.(false);
      if (suppressMoveEnd) {
        suppressMoveEnd = false;
        pendingMoveReason = 'drag';
        return;
      }
      const center = map.getCenter();
      const reason = pendingMoveReason;
      pendingMoveReason = 'drag';
      adapter.callbacks.onLocationChange?.({
        lat: Number(center.lat.toFixed(8)),
        lng: Number(center.lng.toFixed(8)),
        reason,
      });
    });
  }

  map.on('click', (event) => {
    const { lat: nextLat, lng: nextLng } = event.latlng;
    if (marker) {
      marker.setLatLng([nextLat, nextLng]);
      map.panTo([nextLat, nextLng], { animate: true });
      adapter.callbacks.onLocationChange?.({
        lat: Number(nextLat.toFixed(8)),
        lng: Number(nextLng.toFixed(8)),
        reason: 'click',
      });
    } else {
      pendingMoveReason = 'click';
      map.panTo([nextLat, nextLng], { animate: true });
    }
  });

  map.on('zoomend', () => {
    adapter.callbacks.onZoomChange?.(map.getZoom());
  });

  const handleOnline = () => {
    if (hasReportedError) mountTileLayer();
  };
  const handleOffline = () => {
    hasReportedError = true;
    adapter.callbacks.onTileStatusChange?.({
      ok: false,
      ...classifyTileError({ offline: true }),
    });
  };
  window.addEventListener('online', handleOnline);
  window.addEventListener('offline', handleOffline);

  let resizeObserver = null;
  if (typeof ResizeObserver === 'function') {
    resizeObserver = new ResizeObserver(() => {
      if (container.offsetWidth > 0 && container.offsetHeight > 0) {
        map.invalidateSize({ animate: false });
      }
    });
    resizeObserver.observe(container);
  }

  adapter = {
    container,
    config: resolvedConfig,
    callbacks,
    map,
    marker,
    setView(nextLat, nextLng, nextZoom) {
      const targetZoom = Number.isFinite(Number(nextZoom))
        ? Math.max(resolvedConfig.minZoom, Math.min(resolvedConfig.maxZoom, Number(nextZoom)))
        : map.getZoom();
      if (marker) {
        marker.setLatLng([nextLat, nextLng]);
      } else {
        suppressMoveEnd = true;
      }
      map.setView([nextLat, nextLng], targetZoom, { animate: false });
      adapter.callbacks.onZoomChange?.(map.getZoom());
    },
    setZoom(nextZoom) {
      const bounded = Math.max(resolvedConfig.minZoom, Math.min(resolvedConfig.maxZoom, Number(nextZoom)));
      if (!marker) suppressMoveEnd = true;
      map.setZoom(bounded);
      return bounded;
    },
    getZoom() {
      return map.getZoom();
    },
    panByPixels(dx, dy) {
      if (marker) {
        map.panBy([dx, dy], { animate: false });
        const center = map.getCenter();
        marker.setLatLng(center);
        adapter.callbacks.onLocationChange?.({
          lat: Number(center.lat.toFixed(8)),
          lng: Number(center.lng.toFixed(8)),
          reason: 'keyboard',
        });
      } else {
        pendingMoveReason = 'keyboard';
        map.panBy([dx, dy], { animate: false });
      }
    },
    invalidateSize() {
      if (container.offsetWidth > 0 && container.offsetHeight > 0) {
        map.invalidateSize({ animate: false });
      }
    },
    reloadTiles() {
      mountTileLayer();
      if (container.offsetWidth > 0 && container.offsetHeight > 0) {
        map.invalidateSize({ animate: false });
      }
    },
    getTileStats() {
      return { loadedCount, errorCount, hasReportedError, provider: resolvedConfig.provider };
    },
    destroy() {
      clearLoadTimer();
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
      resizeObserver?.disconnect();
      map.remove();
      adapterRegistry.delete(container);
    },
  };

  adapterRegistry.set(container, adapter);
  mountTileLayer();

  return adapter;
}
