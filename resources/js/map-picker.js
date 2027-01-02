import {
  DEFAULT_CLIENT_MAP_CONFIG,
  classifyTileError,
  ensureLeafletMapAdapter,
  isBlockedTileUrl,
  normalizeMapConfig,
  readMapConfigFromDom,
} from './map-adapter.js';

export {
  DEFAULT_CLIENT_MAP_CONFIG,
  classifyTileError,
  isBlockedTileUrl,
  normalizeMapConfig,
  readMapConfigFromDom,
};

export const DEFAULT_MAP_CENTER = Object.freeze({
  lat: -7.416791134734331,
  lng: 109.24327861071106,
  zoom: 15,
});

export const GPS_OPTIONS = Object.freeze({
  enableHighAccuracy: true,
  timeout: 15000,
  maximumAge: 0,
});

export const GPS_PERMISSION_EXPLAINER = 'Planet Shoes meminta izin lokasi untuk membantu menentukan titik alamat pengiriman, menghitung ongkir, dan memeriksa ketersediaan Instant Planet Shoes.';

export const LOW_ACCURACY_METERS = 150;

export function isValidCoordinates(lat, lng) {
  if (
    lat === '' || lat === null || lat === undefined || typeof lat === 'boolean'
    || lng === '' || lng === null || lng === undefined || typeof lng === 'boolean'
  ) {
    return false;
  }
  const nLat = Number(lat);
  const nLng = Number(lng);
  return Number.isFinite(nLat)
    && Number.isFinite(nLng)
    && nLat >= -90
    && nLat <= 90
    && nLng >= -180
    && nLng <= 180;
}

export function classifyGeolocationError(error, { isSecureContext = true, hasApi = true } = {}) {
  if (!hasApi) {
    return {
      code: 'UNSUPPORTED',
      tone: 'error',
      message: 'Browser atau perangkat ini tidak mendukung GPS. Geser pin di peta atau isi koordinat secara manual.',
    };
  }
  if (!isSecureContext) {
    return {
      code: 'INSECURE_CONTEXT',
      tone: 'warning',
      message: 'GPS membutuhkan koneksi aman (HTTPS). Gunakan pin peta manual, isi koordinat manual, atau aktifkan HTTPS lokal.',
    };
  }
  const code = Number(error?.code || 0);
  if (code === 1) {
    return {
      code: 'PERMISSION_DENIED',
      tone: 'error',
      message: 'Izin lokasi ditolak. Aktifkan izin lokasi di pengaturan browser, atau tentukan lokasi manual di peta.',
    };
  }
  if (code === 2) {
    return {
      code: 'POSITION_UNAVAILABLE',
      tone: 'error',
      message: 'Sinyal lokasi tidak tersedia saat ini. Pastikan layanan lokasi perangkat aktif atau geser pin di peta secara manual.',
    };
  }
  if (code === 3) {
    return {
      code: 'TIMEOUT',
      tone: 'error',
      message: 'Waktu pencarian lokasi habis (15 detik). Coba lagi di area terbuka atau geser pin di peta secara manual.',
    };
  }
  return {
    code: 'UNKNOWN',
    tone: 'error',
    message: 'Gagal mendapatkan lokasi perangkat. Geser pin di peta atau isi koordinat secara manual.',
  };
}

let sharedConsentDialog = null;

function ensureGpsConsentDialog() {
  if (sharedConsentDialog && sharedConsentDialog.isConnected) return sharedConsentDialog;
  const existing = document.getElementById('ps-gps-permission-dialog');
  if (existing) {
    sharedConsentDialog = existing;
    return existing;
  }

  const dialog = document.createElement('dialog');
  dialog.id = 'ps-gps-permission-dialog';
  dialog.className = 'ps-confirm-dialog ps-gps-permission-dialog';
  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  dialog.setAttribute('aria-labelledby', 'ps-gps-consent-title');
  dialog.setAttribute('aria-describedby', 'ps-gps-consent-desc');
  dialog.innerHTML = `
    <div class="ps-confirm-dialog-shell">
      <div class="ps-confirm-dialog-badge ps-gps-consent-badge" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
      </div>
      <h2 id="ps-gps-consent-title" class="ps-confirm-dialog-title">Izinkan akses lokasi?</h2>
      <p id="ps-gps-consent-desc" class="ps-confirm-dialog-desc">${GPS_PERMISSION_EXPLAINER}</p>
      <div class="ps-confirm-dialog-actions">
        <button type="button" class="ps-map-btn ps-map-btn-outline" data-gps-cancel>Batal</button>
        <button type="button" class="ps-map-btn ps-map-btn-primary" data-gps-allow>Lanjutkan dan Izinkan Lokasi</button>
      </div>
    </div>
  `;

  document.body.appendChild(dialog);
  sharedConsentDialog = dialog;
  return dialog;
}

/**
 * Show an explicit, accessible permission explainer BEFORE invoking
 * `navigator.geolocation.getCurrentPosition()`. Never forces browser permission.
 *
 * @returns {Promise<boolean>} true only when user clicks "Lanjutkan dan Izinkan Lokasi"
 */
export function confirmGpsPermission({ triggerEl = null } = {}) {
  if (typeof document === 'undefined') return Promise.resolve(true);

  const dialog = ensureGpsConsentDialog();
  const allowBtn = dialog.querySelector('[data-gps-allow]');
  const cancelBtn = dialog.querySelector('[data-gps-cancel]');

  return new Promise(resolve => {
    let settled = false;
    const finish = allowed => {
      if (settled) return;
      settled = true;
      dialog.removeEventListener('click', onClick);
      dialog.removeEventListener('cancel', onCancel);
      if (dialog.open) dialog.close();
      if (!allowed && triggerEl && triggerEl.isConnected && typeof triggerEl.focus === 'function') {
        triggerEl.focus({ preventScroll: true });
      }
      resolve(allowed);
    };

    const onClick = event => {
      if (event.target === dialog || event.target.closest('[data-gps-cancel]')) {
        finish(false);
        return;
      }
      if (event.target.closest('[data-gps-allow]')) {
        finish(true);
      }
    };

    const onCancel = event => {
      event.preventDefault();
      finish(false);
    };

    dialog.addEventListener('click', onClick);
    dialog.addEventListener('cancel', onCancel);

    if (typeof dialog.showModal === 'function') {
      if (!dialog.open) dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }

    (allowBtn || cancelBtn)?.focus({ preventScroll: true });
  });
}

export function requestCurrentGpsPosition({ timeout = GPS_OPTIONS.timeout } = {}) {
  return new Promise(resolve => {
    const hasApi = typeof navigator !== 'undefined' && 'geolocation' in navigator;
    const hostname = typeof window !== 'undefined' ? window.location.hostname : '';
    const isLocalhost = hostname === 'localhost' || hostname === '127.0.0.1' || hostname === '[::1]';
    const secure = typeof window === 'undefined' ? true : (window.isSecureContext || isLocalhost);

    if (!hasApi || !secure) {
      const classified = classifyGeolocationError(null, { isSecureContext: secure, hasApi });
      resolve({ ok: false, ...classified });
      return;
    }

    navigator.geolocation.getCurrentPosition(
      position => {
        const latitude = Number(position.coords.latitude.toFixed(8));
        const longitude = Number(position.coords.longitude.toFixed(8));
        const accuracyMeters = Number.isFinite(position.coords.accuracy)
          ? Math.max(1, Math.round(position.coords.accuracy))
          : null;
        const isLowAccuracy = accuracyMeters !== null && accuracyMeters > LOW_ACCURACY_METERS;
        const message = isLowAccuracy
          ? `Akurasi lokasi rendah (±${accuracyMeters} m). Coba GPS lagi atau geser pin secara manual agar sesuai titik rumahmu.`
          : accuracyMeters !== null
            ? `Lokasi GPS ditemukan (±${accuracyMeters} m). Periksa posisi pin lalu klik Konfirmasi Lokasi.`
            : 'Lokasi GPS ditemukan. Periksa posisi pin lalu klik Konfirmasi Lokasi.';

        resolve({
          ok: true,
          latitude,
          longitude,
          accuracyMeters,
          isLowAccuracy,
          tone: isLowAccuracy ? 'warning' : 'success',
          message,
        });
      },
      err => {
        const classified = classifyGeolocationError(err, { isSecureContext: secure, hasApi: true });
        resolve({ ok: false, ...classified });
      },
      {
        enableHighAccuracy: GPS_OPTIONS.enableHighAccuracy,
        timeout,
        maximumAge: GPS_OPTIONS.maximumAge,
      },
    );
  });
}

/**
 * Explicit user-consented GPS flow:
 * 1. Displays the Planet Shoes permission explainer modal first.
 * 2. Only calls `navigator.geolocation.getCurrentPosition()` if user consents.
 */
export async function requestGpsWithConsent({ triggerEl = null, timeout = GPS_OPTIONS.timeout, onBeforeLocate = null } = {}) {
  const allowed = await confirmGpsPermission({ triggerEl });
  if (!allowed) {
    return {
      ok: false,
      cancelled: true,
      code: 'USER_CANCELLED',
      tone: 'info',
      message: 'Permintaan izin lokasi dibatalkan. Kamu dapat menentukan titik lokasi secara manual di peta.',
    };
  }
  onBeforeLocate?.();
  return requestCurrentGpsPosition({ timeout });
}

export async function reverseGeocode(lat, lng, { signal, endpoint = null } = {}) {
  if (!isValidCoordinates(lat, lng)) return null;
  const config = readMapConfigFromDom();
  const targetEndpoint = endpoint ?? config.reverseGeocodeUrl;
  if (!targetEndpoint) return null;

  try {
    const separator = targetEndpoint.includes('?') ? '&' : '?';
    const url = `${targetEndpoint}${separator}lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`;
    const response = await fetch(url, {
      signal,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!response.ok) return null;
    const payload = await response.json();
    const data = payload?.data;
    if (!data || typeof data.displayName !== 'string' || !data.displayName.trim()) {
      return null;
    }
    return {
      displayName: data.displayName.trim(),
      road: data.road || '',
      suburb: data.suburb || '',
      city: data.city || '',
      postcode: data.postcode || '',
    };
  } catch {
    return null;
  }
}

let sharedDialog = null;

function ensureMapDialog() {
  if (sharedDialog && sharedDialog.isConnected) return sharedDialog;
  const existing = document.getElementById('ps-map-picker-dialog');
  if (existing) {
    sharedDialog = existing;
    return existing;
  }

  const dialog = document.createElement('dialog');
  dialog.id = 'ps-map-picker-dialog';
  dialog.className = 'ps-map-dialog';
  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  dialog.setAttribute('aria-labelledby', 'ps-map-dialog-title');
  dialog.innerHTML = `
    <div class="ps-map-dialog-shell">
      <h2 id="ps-map-dialog-title" class="sr-only">Tentukan titik lokasi alamat</h2>

      <div class="ps-map-stage" data-map-stage tabindex="0" aria-label="Peta interaktif lokasi alamat. Geser peta, ketuk titik tujuan, atau gunakan tombol panah untuk memindahkan pin.">
        <div class="ps-map-canvas" data-map-canvas></div>

        <div class="ps-map-top-bar">
          <p class="ps-map-status" data-map-status role="status" aria-live="polite">
            <span class="ps-map-status-dot" aria-hidden="true"></span>
            <span data-map-status-text>Geser peta untuk atur pin</span>
          </p>
          <button type="button" class="ps-map-close-btn" data-map-cancel aria-label="Tutup pemilih peta">
            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
          </button>
        </div>

        <div class="ps-map-center-pin" aria-hidden="true">
          <span class="ps-map-pin-shadow"></span>
          <span class="ps-map-pin-dot"></span>
          <svg class="ps-map-pin-body" viewBox="0 0 36 46" width="32" height="41">
            <path d="M18 1.5C9.4 1.5 2.5 8.4 2.5 17c0 11 13.7 25.4 14.5 26.2a1.4 1.4 0 0 0 2 0C19.8 42.4 33.5 28 33.5 17 33.5 8.4 26.6 1.5 18 1.5Z" fill="#111111" stroke="#ffffff" stroke-width="2.2"/>
            <circle cx="18" cy="16.5" r="5.5" fill="#ffea00"/>
          </svg>
        </div>

        <div class="ps-map-hud">
          <div class="ps-map-zoom-group" role="group" aria-label="Kontrol perbesaran peta">
            <button type="button" class="ps-map-zoom-btn" data-map-zoom-in aria-label="Perbesar peta">+</button>
            <button type="button" class="ps-map-zoom-btn" data-map-zoom-out aria-label="Perkecil peta">−</button>
          </div>
          <button type="button" class="ps-map-gps-btn" data-map-gps aria-label="Gunakan Lokasi Saya" title="Gunakan Lokasi Saya">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
          </button>
        </div>

        <div class="ps-map-tile-fallback" data-map-tile-fallback role="status" aria-live="polite" hidden>
          <strong data-map-tile-fallback-title>Tile peta sedang tidak tersedia</strong>
          <p data-map-tile-fallback-message>Kamu tetap dapat menggunakan GPS atau mengisi koordinat lintang dan bujur secara manual di bawah.</p>
          <button type="button" class="ps-map-btn ps-map-btn-outline ps-map-btn-sm" data-map-retry-tiles>Muat Ulang Peta</button>
        </div>

        <div class="ps-map-float-card">
          <div class="ps-map-accuracy-box" data-map-accuracy-warning role="alert" hidden>
            <p data-map-accuracy-text></p>
            <div class="ps-map-accuracy-actions">
              <button type="button" class="ps-map-btn ps-map-btn-outline ps-map-btn-sm" data-map-retry-gps>Coba GPS Lagi</button>
              <button type="button" class="ps-map-btn ps-map-btn-outline ps-map-btn-sm" data-map-manual-focus>Tentukan Manual di Peta</button>
            </div>
          </div>

          <div class="ps-map-card-head">
            <div class="ps-map-card-copy">
              <p class="ps-map-addr-title" data-map-address-title>Tentukan titik lokasi alamat</p>
              <p class="ps-map-addr-meta">
                <span data-map-address-region>Geser peta atau ketuk area rumahmu</span>
                <span class="ps-map-coord-sep" aria-hidden="true">·</span>
                <span class="ps-map-coord-readout" data-map-coord-readout></span>
              </p>
            </div>
            <button type="button" class="ps-map-coord-toggle" data-map-toggle-coords aria-expanded="false">Koordinat</button>
          </div>

          <div class="ps-map-reverse-box" data-map-reverse-box hidden>
            <p class="ps-map-reverse-text" data-map-reverse-text></p>
            <button type="button" class="ps-map-btn ps-map-btn-outline ps-map-btn-sm" data-map-use-suggestion hidden>Salin ke alamat lengkap</button>
          </div>

          <div class="ps-map-coords-row" data-map-coords-drawer hidden>
            <div class="ps-map-field">
              <label for="ps-map-lat">Lintang (Latitude)</label>
              <input id="ps-map-lat" type="number" step="any" min="-90" max="90" data-map-lat>
            </div>
            <div class="ps-map-field">
              <label for="ps-map-lng">Bujur (Longitude)</label>
              <input id="ps-map-lng" type="number" step="any" min="-180" max="180" data-map-lng>
            </div>
          </div>

          <footer class="ps-map-footer">
            <button type="button" class="ps-map-btn ps-map-btn-outline" data-map-cancel>Batal</button>
            <button type="button" class="ps-map-btn ps-map-btn-primary" data-map-confirm>Konfirmasi Lokasi</button>
          </footer>
        </div>
      </div>
    </div>
  `;

  document.body.appendChild(dialog);
  sharedDialog = dialog;
  return dialog;
}

export function openMapLocationPicker({
  latitude = null,
  longitude = null,
  source = 'map_pin',
  accuracyMeters = null,
  initialStatus = null,
  initialTone = 'info',
  allowAddressSuggestion = false,
  onConfirm,
  onApplyAddressSuggestion,
  triggerEl = null,
} = {}) {
  const dialog = ensureMapDialog();
  const stage = dialog.querySelector('[data-map-stage]');
  const canvas = dialog.querySelector('[data-map-canvas]');
  const latInput = dialog.querySelector('[data-map-lat]');
  const lngInput = dialog.querySelector('[data-map-lng]');
  const statusEl = dialog.querySelector('[data-map-status]');
  const statusText = dialog.querySelector('[data-map-status-text]');
  const gpsBtn = dialog.querySelector('[data-map-gps]');
  const addrTitle = dialog.querySelector('[data-map-address-title]');
  const addrRegion = dialog.querySelector('[data-map-address-region]');
  const coordReadout = dialog.querySelector('[data-map-coord-readout]');
  const coordsDrawer = dialog.querySelector('[data-map-coords-drawer]');
  const coordsToggle = dialog.querySelector('[data-map-toggle-coords]');
  const reverseBox = dialog.querySelector('[data-map-reverse-box]');
  const reverseText = dialog.querySelector('[data-map-reverse-text]');
  const useSuggestionBtn = dialog.querySelector('[data-map-use-suggestion]');
  const tileFallback = dialog.querySelector('[data-map-tile-fallback]');
  const tileFallbackTitle = dialog.querySelector('[data-map-tile-fallback-title]');
  const tileFallbackMessage = dialog.querySelector('[data-map-tile-fallback-message]');
  const accuracyBox = dialog.querySelector('[data-map-accuracy-warning]');
  const accuracyText = dialog.querySelector('[data-map-accuracy-text]');

  const mapConfig = readMapConfigFromDom();
  const hasInitial = isValidCoordinates(latitude, longitude);
  let state = {
    lat: hasInitial ? Number(latitude) : DEFAULT_MAP_CENTER.lat,
    lng: hasInitial ? Number(longitude) : DEFAULT_MAP_CENTER.lng,
    zoom: hasInitial ? 16 : DEFAULT_MAP_CENTER.zoom,
    source: hasInitial ? source : 'map_pin',
    accuracyMeters: hasInitial ? accuracyMeters : null,
    suggestion: null,
  };

  let adapter = null;
  let reverseTimer = null;
  let reverseAbort = null;
  let settleTimer = null;

  function setCoordsOpen(open) {
    if (!coordsDrawer) return;
    coordsDrawer.hidden = !open;
    if (coordsToggle) coordsToggle.setAttribute('aria-expanded', String(Boolean(open)));
  }

  function defaultPillLabel() {
    if (state.source === 'gps' && state.accuracyMeters !== null) {
      return `Lokasi GPS · ±${state.accuracyMeters} m`;
    }
    if (state.source === 'manual') return 'Koordinat manual';
    return 'Geser peta untuk atur pin';
  }

  function setStatus(text, tone = 'info') {
    if (!statusEl) return;
    let label = text && String(text).trim() ? String(text).trim() : defaultPillLabel();
    if (tone === 'success' && state.source === 'gps') {
      label = state.accuracyMeters !== null ? `Lokasi GPS · ±${state.accuracyMeters} m` : 'Lokasi GPS aktif';
    }
    statusEl.hidden = false;
    statusEl.dataset.tone = tone;
    if (statusText) {
      statusText.textContent = label;
    } else {
      statusEl.textContent = label;
    }
  }

  function syncAccuracyWarning() {
    if (!accuracyBox || !accuracyText) return;
    const low = state.source === 'gps' && state.accuracyMeters !== null && state.accuracyMeters > LOW_ACCURACY_METERS;
    accuracyBox.hidden = !low;
    if (low) {
      accuracyText.textContent = `Akurasi GPS saat ini rendah (±${state.accuracyMeters} meter). Pastikan titik pin benar sebelum menyimpan.`;
    }
  }

  function setTileFallback(tileState) {
    if (!tileFallback) return;
    if (!tileState || tileState.ok) {
      tileFallback.hidden = true;
      stage?.classList.remove('has-tile-error');
      return;
    }
    tileFallback.hidden = false;
    stage?.classList.add('has-tile-error');
    setCoordsOpen(true);
    if (tileFallbackTitle) tileFallbackTitle.textContent = tileState.title || 'Tile peta sedang tidak tersedia';
    if (tileFallbackMessage) tileFallbackMessage.textContent = tileState.message || 'Gunakan GPS atau isi lintang dan bujur secara manual.';
  }

  function syncInputs() {
    if (latInput) latInput.value = String(Number(state.lat.toFixed(8)));
    if (lngInput) lngInput.value = String(Number(state.lng.toFixed(8)));
    if (coordReadout) coordReadout.textContent = `${state.lat.toFixed(6)}, ${state.lng.toFixed(6)}`;
    syncAccuracyWarning();
  }

  function scheduleReverseGeocode() {
    if (reverseTimer) clearTimeout(reverseTimer);
    if (reverseAbort) reverseAbort.abort();
    reverseTimer = setTimeout(async () => {
      reverseAbort = new AbortController();
      const result = await reverseGeocode(state.lat, state.lng, {
        signal: reverseAbort.signal,
        endpoint: mapConfig.reverseGeocodeUrl,
      });
      if (!dialog.open) return;
      state.suggestion = result;
      if (result?.displayName) {
        const headline = [result.road, result.suburb].filter(Boolean).join(', ') || result.displayName;
        const secondary = [result.city, result.postcode].filter(Boolean).join(' ') || 'Periksa ketepatan titik pin pada peta';
        if (addrTitle) addrTitle.textContent = headline;
        if (addrRegion) addrRegion.textContent = secondary;
        const canApply = allowAddressSuggestion && typeof onApplyAddressSuggestion === 'function';
        if (reverseBox && reverseText) {
          reverseBox.hidden = !canApply;
          reverseText.textContent = result.displayName;
          if (useSuggestionBtn) useSuggestionBtn.hidden = !canApply;
        }
      } else {
        if (addrTitle) addrTitle.textContent = 'Titik lokasi dipilih';
        if (addrRegion) addrRegion.textContent = 'Geser peta atau ketuk area rumahmu';
        if (reverseBox) reverseBox.hidden = true;
      }
    }, 500);
  }

  function updateLocation(lat, lng, nextSource = 'map_pin', nextAccuracy = null, { syncMap = true, nextZoom = null } = {}) {
    if (!isValidCoordinates(lat, lng)) return;
    state.lat = Number(Number(lat).toFixed(8));
    state.lng = Number(Number(lng).toFixed(8));
    if (nextZoom !== null) state.zoom = nextZoom;
    state.source = nextSource;
    state.accuracyMeters = nextAccuracy;
    syncInputs();
    if (syncMap && adapter) {
      adapter.setView(state.lat, state.lng, state.zoom);
    }
    scheduleReverseGeocode();
  }

  async function mountVisibleMap() {
    if (!canvas || !dialog.open) return;
    try {
      adapter = await ensureLeafletMapAdapter(canvas, {
        config: mapConfig,
        lat: state.lat,
        lng: state.lng,
        zoom: state.zoom,
        centerPin: true,
        onDragStateChange(isDragging) {
          stage?.classList.toggle('is-dragging', Boolean(isDragging));
        },
        onLocationChange({ lat, lng, reason }) {
          updateLocation(lat, lng, 'map_pin', null, { syncMap: false });
          const note = reason === 'click'
            ? 'Pin dipindahkan ke titik terpilih'
            : 'Pin diatur manual';
          setStatus(note, 'info');
        },
        onZoomChange(nextZoom) {
          state.zoom = nextZoom;
        },
        onTileStatusChange(tileState) {
          setTileFallback(tileState);
        },
      });

      // Ensure Leaflet computes exact viewport dimensions ONLY after the dialog
      // is visibly laid out and any open transition has finished.
      requestAnimationFrame(() => {
        if (dialog.open) adapter?.invalidateSize();
      });
      if (settleTimer) clearTimeout(settleTimer);
      settleTimer = setTimeout(() => {
        if (dialog.open) adapter?.invalidateSize();
      }, 220);
    } catch {
      setTileFallback({
        ok: false,
        ...classifyTileError({}),
      });
    }
  }

  function closeModal() {
    if (reverseTimer) clearTimeout(reverseTimer);
    if (reverseAbort) reverseAbort.abort();
    if (settleTimer) clearTimeout(settleTimer);
    dialog.__activeMapController = null;
    if (dialog.open) dialog.close();
    if (triggerEl && triggerEl.isConnected && typeof triggerEl.focus === 'function') {
      triggerEl.focus({ preventScroll: true });
    }
  }

  async function runGpsFlow({ skipConsent = false } = {}) {
    if (gpsBtn) gpsBtn.disabled = true;
    const result = skipConsent
      ? await (setStatus('Mencari posisi GPS dengan akurasi tinggi…', 'info'), requestCurrentGpsPosition())
      : await requestGpsWithConsent({
        triggerEl: gpsBtn,
        onBeforeLocate: () => setStatus('Meminta izin browser dan mencari posisi GPS…', 'info'),
      });
    if (gpsBtn) gpsBtn.disabled = false;
    if (!dialog.open) return;
    if (!result.ok) {
      setStatus(result.message, result.tone || 'error');
      return;
    }
    updateLocation(result.latitude, result.longitude, 'gps', result.accuracyMeters, { syncMap: true, nextZoom: 17 });
    setStatus(result.message, result.tone || 'success');
  }

  const controller = {
    onCancel() {
      closeModal();
    },
    onConfirm() {
      const lat = Number(latInput?.value);
      const lng = Number(lngInput?.value);
      if (!isValidCoordinates(lat, lng)) {
        setStatus('Koordinat tidak valid. Lintang harus -90..90 dan bujur -180..180.', 'error');
        return;
      }
      const confirmed = {
        latitude: Number(lat.toFixed(8)),
        longitude: Number(lng.toFixed(8)),
        source: state.source,
        accuracyMeters: state.accuracyMeters,
        suggestion: state.suggestion,
      };
      closeModal();
      onConfirm?.(confirmed);
    },
    onZoom(delta) {
      const minZoom = mapConfig.minZoom;
      const maxZoom = mapConfig.maxZoom;
      const next = Math.max(minZoom, Math.min(maxZoom, state.zoom + delta));
      if (next === state.zoom) return;
      state.zoom = next;
      syncInputs();
      adapter?.setZoom(next);
    },
    async onGps() {
      await runGpsFlow({ skipConsent: false });
    },
    async onRetryGps() {
      await runGpsFlow({ skipConsent: true });
    },
    onManualFocus() {
      state.source = 'map_pin';
      state.accuracyMeters = null;
      syncAccuracyWarning();
      setCoordsOpen(true);
      setStatus('Mode manual · geser peta atau isi koordinat', 'info');
      stage?.focus({ preventScroll: true });
    },
    onToggleCoords() {
      if (!coordsDrawer) return;
      const next = coordsDrawer.hidden;
      setCoordsOpen(next);
      if (next) latInput?.focus({ preventScroll: true });
    },
    onRetryTiles() {
      setTileFallback({ ok: true });
      adapter?.reloadTiles();
    },
    onManualInput() {
      const lat = Number(latInput?.value);
      const lng = Number(lngInput?.value);
      if (!isValidCoordinates(lat, lng)) return;
      updateLocation(lat, lng, 'manual', null, { syncMap: true });
      setStatus('Pin peta diperbarui dari koordinat manual.', 'info');
    },
    onUseSuggestion() {
      if (state.suggestion?.displayName && typeof onApplyAddressSuggestion === 'function') {
        onApplyAddressSuggestion(state.suggestion);
        setStatus('Saran alamat disalin ke kolom alamat lengkap. Periksa kembali kelengkapannya.', 'success');
      }
    },
    onStageKeydown(event) {
      const stepPx = event.shiftKey ? 80 : 25;
      let dx = 0;
      let dy = 0;
      if (event.key === 'ArrowLeft') dx = -stepPx;
      else if (event.key === 'ArrowRight') dx = stepPx;
      else if (event.key === 'ArrowUp') dy = -stepPx;
      else if (event.key === 'ArrowDown') dy = stepPx;
      else if (event.key === '+' || event.key === '=') { event.preventDefault(); this.onZoom(1); return; }
      else if (event.key === '-') { event.preventDefault(); this.onZoom(-1); return; }
      else return;
      event.preventDefault();
      adapter?.panByPixels(dx, dy);
    },
    onResize() {
      if (dialog.open) adapter?.invalidateSize();
    },
  };

  if (!dialog.dataset.psMapBound) {
    dialog.dataset.psMapBound = 'true';
    dialog.addEventListener('click', event => {
      const active = dialog.__activeMapController;
      if (!active) return;
      if (event.target === dialog) { active.onCancel(); return; }
      if (event.target.closest('[data-map-cancel]')) { active.onCancel(); return; }
      if (event.target.closest('[data-map-confirm]')) { active.onConfirm(); return; }
      if (event.target.closest('[data-map-zoom-in]')) { active.onZoom(1); return; }
      if (event.target.closest('[data-map-zoom-out]')) { active.onZoom(-1); return; }
      if (event.target.closest('[data-map-gps]')) { active.onGps(); return; }
      if (event.target.closest('[data-map-retry-gps]')) { active.onRetryGps(); return; }
      if (event.target.closest('[data-map-manual-focus]')) { active.onManualFocus(); return; }
      if (event.target.closest('[data-map-retry-tiles]')) { active.onRetryTiles(); return; }
      if (event.target.closest('[data-map-toggle-coords]')) { active.onToggleCoords(); return; }
      if (event.target.closest('[data-map-use-suggestion]')) { active.onUseSuggestion(); }
    });
    dialog.addEventListener('cancel', event => {
      event.preventDefault();
      dialog.__activeMapController?.onCancel();
    });
    latInput?.addEventListener('change', () => dialog.__activeMapController?.onManualInput());
    lngInput?.addEventListener('change', () => dialog.__activeMapController?.onManualInput());
    stage?.addEventListener('keydown', e => dialog.__activeMapController?.onStageKeydown(e));
    window.addEventListener('resize', () => {
      if (dialog.open) dialog.__activeMapController?.onResize();
    });
  }

  dialog.__activeMapController = controller;
  setStatus(initialStatus || '', initialTone);
  setTileFallback({ ok: true });
  setCoordsOpen(false);
  if (addrTitle) addrTitle.textContent = hasInitial ? 'Titik lokasi dipilih' : 'Tentukan titik lokasi alamat';
  if (addrRegion) addrRegion.textContent = 'Geser peta atau ketuk area rumahmu';
  if (reverseBox) reverseBox.hidden = true;
  syncInputs();

  if (typeof dialog.showModal === 'function') {
    if (!dialog.open) dialog.showModal();
  } else {
    dialog.setAttribute('open', '');
  }

  requestAnimationFrame(() => {
    mountVisibleMap();
    scheduleReverseGeocode();
    stage?.focus({ preventScroll: true });
  });
}
