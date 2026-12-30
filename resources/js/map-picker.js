export const DEFAULT_MAP_CENTER = Object.freeze({
  lat: -7.416791134734331,
  lng: 109.24327861071106,
  zoom: 15,
});

export const LOW_ACCURACY_METERS = 150;
const TILE_SIZE = 256;
const MIN_ZOOM = 5;
const MAX_ZOOM = 19;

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
      message: 'GPS membutuhkan koneksi aman (HTTPS). Gunakan pin peta manual atau aktifkan HTTPS lokal.',
    };
  }
  const code = Number(error?.code || 0);
  if (code === 1) {
    return {
      code: 'PERMISSION_DENIED',
      tone: 'error',
      message: 'Izin lokasi ditolak. Aktifkan izin lokasi di browser atau geser pin pada peta secara manual.',
    };
  }
  if (code === 2) {
    return {
      code: 'POSITION_UNAVAILABLE',
      tone: 'error',
      message: 'Sinyal lokasi tidak tersedia saat ini. Pastikan GPS aktif atau geser pin pada peta secara manual.',
    };
  }
  if (code === 3) {
    return {
      code: 'TIMEOUT',
      tone: 'error',
      message: 'Waktu pencarian lokasi habis. Coba lagi di area terbuka atau geser pin pada peta secara manual.',
    };
  }
  return {
    code: 'UNKNOWN',
    tone: 'error',
    message: 'Gagal mendapatkan lokasi perangkat. Geser pin pada peta atau isi koordinat secara manual.',
  };
}

export function requestCurrentGpsPosition({ timeout = 12000 } = {}) {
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
          ? `Lokasi ditemukan dengan akurasi rendah (±${accuracyMeters} m). Geser pin di peta agar sesuai titik rumahmu.`
          : accuracyMeters !== null
            ? `Lokasi GPS ditemukan (±${accuracyMeters} m). Periksa posisi pin lalu konfirmasi lokasi.`
            : 'Lokasi GPS ditemukan. Periksa posisi pin lalu konfirmasi lokasi.';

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
      { enableHighAccuracy: true, timeout, maximumAge: 0 },
    );
  });
}

export async function reverseGeocode(lat, lng, { signal } = {}) {
  if (!isValidCoordinates(lat, lng)) return null;
  try {
    const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&zoom=18&addressdetails=1&accept-language=id`;
    const response = await fetch(url, {
      signal,
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) return null;
    const data = await response.json();
    const displayName = typeof data?.display_name === 'string' ? data.display_name.trim() : '';
    if (!displayName) return null;
    const addr = data.address || {};
    return {
      displayName,
      road: addr.road || addr.pedestrian || addr.residential || '',
      suburb: addr.village || addr.suburb || addr.neighbourhood || '',
      city: addr.city || addr.county || addr.town || '',
      postcode: addr.postcode || '',
    };
  } catch {
    return null;
  }
}

// Web Mercator projection helpers for slippy tiles
function latLngToWorld(lat, lng, zoom) {
  const scale = TILE_SIZE * (2 ** zoom);
  const sinLat = Math.sin((Math.max(-85.0511, Math.min(85.0511, lat)) * Math.PI) / 180);
  const x = ((lng + 180) / 360) * scale;
  const y = (0.5 - Math.log((1 + sinLat) / (1 - sinLat)) / (4 * Math.PI)) * scale;
  return { x, y };
}

function worldToLatLng(x, y, zoom) {
  const scale = TILE_SIZE * (2 ** zoom);
  const lng = (x / scale) * 360 - 180;
  const n = Math.PI - (2 * Math.PI * y) / scale;
  const lat = (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n)));
  return {
    lat: Number(Math.max(-85.0511, Math.min(85.0511, lat)).toFixed(8)),
    lng: Number((((lng + 540) % 360) - 180).toFixed(8)),
  };
}

function tileUrl(z, x, y) {
  const max = 2 ** z;
  const wrappedX = ((x % max) + max) % max;
  return `https://tile.openstreetmap.org/${z}/${wrappedX}/${y}.png`;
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
      <header class="ps-map-dialog-head">
        <div>
          <h2 id="ps-map-dialog-title">Tentukan titik lokasi alamat</h2>
          <p class="ps-map-dialog-sub">Geser peta atau ketuk area yang diinginkan agar pin berada tepat di lokasi rumahmu.</p>
        </div>
        <button type="button" class="ps-date-icon-btn" data-map-cancel aria-label="Tutup pemilih peta">
          <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
        </button>
      </header>

      <div class="ps-map-toolbar">
        <button type="button" class="account-btn account-btn-outline account-btn-sm" data-map-gps>
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
          Gunakan Lokasi Saya
        </button>
        <div class="ps-map-zoom-group" role="group" aria-label="Kontrol perbesaran peta">
          <button type="button" class="ps-map-zoom-btn" data-map-zoom-out aria-label="Perkecil peta">−</button>
          <span class="ps-map-zoom-level" data-map-zoom-label>15x</span>
          <button type="button" class="ps-map-zoom-btn" data-map-zoom-in aria-label="Perbesar peta">+</button>
        </div>
      </div>

      <p class="ps-map-status" data-map-status role="status" aria-live="polite" hidden></p>

      <div class="ps-map-stage" data-map-stage tabindex="0" aria-label="Peta interaktif lokasi alamat. Gunakan klik, seret, atau tombol panah untuk menggeser pin.">
        <div class="ps-map-tiles" data-map-tiles aria-hidden="true"></div>
        <div class="ps-map-pin" aria-hidden="true">
          <svg viewBox="0 0 32 42" width="32" height="42" fill="none">
            <path d="M16 1C7.716 1 1 7.716 1 16c0 10.5 13.4 23.6 14.3 24.5a1 1 0 0 0 1.4 0C17.6 39.6 31 26.5 31 16 31 7.716 24.284 1 16 1Z" fill="#171717" stroke="#ffea00" stroke-width="2.5"/>
            <circle cx="16" cy="15.5" r="5.5" fill="#ffea00"/>
          </svg>
        </div>
        <span class="ps-map-attribution">&copy; OpenStreetMap contributors</span>
      </div>

      <div class="ps-map-coords-row">
        <div class="account-input-group">
          <label for="ps-map-lat">Lintang (Latitude)</label>
          <input id="ps-map-lat" type="number" step="any" min="-90" max="90" data-map-lat>
        </div>
        <div class="account-input-group">
          <label for="ps-map-lng">Bujur (Longitude)</label>
          <input id="ps-map-lng" type="number" step="any" min="-180" max="180" data-map-lng>
        </div>
      </div>

      <div class="ps-map-reverse-box" data-map-reverse-box hidden>
        <div class="ps-map-reverse-copy">
          <span class="ps-map-reverse-label">Perkiraan alamat di titik pin (alat bantu)</span>
          <p data-map-reverse-text></p>
        </div>
        <button type="button" class="account-btn account-btn-outline account-btn-sm" data-map-use-suggestion hidden>Salin ke alamat lengkap</button>
      </div>

      <footer class="ps-map-footer">
        <button type="button" class="account-btn account-btn-outline" data-map-cancel>Batal</button>
        <button type="button" class="account-btn account-btn-primary" data-map-confirm>Konfirmasi Lokasi</button>
      </footer>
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
  const tilesEl = dialog.querySelector('[data-map-tiles]');
  const latInput = dialog.querySelector('[data-map-lat]');
  const lngInput = dialog.querySelector('[data-map-lng]');
  const statusEl = dialog.querySelector('[data-map-status]');
  const zoomLabel = dialog.querySelector('[data-map-zoom-label]');
  const gpsBtn = dialog.querySelector('[data-map-gps]');
  const reverseBox = dialog.querySelector('[data-map-reverse-box]');
  const reverseText = dialog.querySelector('[data-map-reverse-text]');
  const useSuggestionBtn = dialog.querySelector('[data-map-use-suggestion]');

  const hasInitial = isValidCoordinates(latitude, longitude);
  let state = {
    lat: hasInitial ? Number(latitude) : DEFAULT_MAP_CENTER.lat,
    lng: hasInitial ? Number(longitude) : DEFAULT_MAP_CENTER.lng,
    zoom: hasInitial ? 16 : DEFAULT_MAP_CENTER.zoom,
    source: hasInitial ? source : 'map_pin',
    accuracyMeters: hasInitial ? accuracyMeters : null,
    suggestion: null,
  };

  let reverseTimer = null;
  let reverseAbort = null;
  let dragging = false;
  let dragMoved = false;
  let dragStart = null;

  function setStatus(text, tone = 'info') {
    if (!statusEl) return;
    if (!text) {
      statusEl.hidden = true;
      statusEl.textContent = '';
      delete statusEl.dataset.tone;
      return;
    }
    statusEl.hidden = false;
    statusEl.dataset.tone = tone;
    statusEl.textContent = text;
  }

  function syncInputs() {
    if (latInput) latInput.value = String(Number(state.lat.toFixed(8)));
    if (lngInput) lngInput.value = String(Number(state.lng.toFixed(8)));
    if (zoomLabel) zoomLabel.textContent = `${state.zoom}x`;
  }

  function renderTiles() {
    if (!stage || !tilesEl) return;
    const width = stage.clientWidth || 520;
    const height = stage.clientHeight || 300;
    const center = latLngToWorld(state.lat, state.lng, state.zoom);
    const halfW = width / 2;
    const halfH = height / 2;
    const startTileX = Math.floor((center.x - halfW) / TILE_SIZE);
    const endTileX = Math.floor((center.x + halfW) / TILE_SIZE);
    const startTileY = Math.floor((center.y - halfH) / TILE_SIZE);
    const endTileY = Math.floor((center.y + halfH) / TILE_SIZE);
    const maxTile = 2 ** state.zoom;

    const frag = document.createDocumentFragment();
    for (let tx = startTileX; tx <= endTileX; tx += 1) {
      for (let ty = startTileY; ty <= endTileY; ty += 1) {
        if (ty < 0 || ty >= maxTile) continue;
        const img = document.createElement('img');
        img.className = 'ps-map-tile';
        img.alt = '';
        img.draggable = false;
        img.decoding = 'async';
        img.src = tileUrl(state.zoom, tx, ty);
        img.style.left = `${Math.round(tx * TILE_SIZE - (center.x - halfW))}px`;
        img.style.top = `${Math.round(ty * TILE_SIZE - (center.y - halfH))}px`;
        img.addEventListener('error', () => { img.classList.add('is-fallback'); });
        frag.appendChild(img);
      }
    }
    tilesEl.replaceChildren(frag);
  }

  function scheduleReverseGeocode() {
    if (reverseTimer) clearTimeout(reverseTimer);
    if (reverseAbort) reverseAbort.abort();
    reverseTimer = setTimeout(async () => {
      reverseAbort = new AbortController();
      const result = await reverseGeocode(state.lat, state.lng, { signal: reverseAbort.signal });
      if (!dialog.open) return;
      state.suggestion = result;
      if (result?.displayName && reverseBox && reverseText) {
        reverseBox.hidden = false;
        reverseText.textContent = result.displayName;
        if (useSuggestionBtn) {
          useSuggestionBtn.hidden = !(allowAddressSuggestion && typeof onApplyAddressSuggestion === 'function');
        }
      } else if (reverseBox) {
        reverseBox.hidden = true;
      }
    }, 650);
  }

  function updateLocation(lat, lng, nextSource = 'map_pin', nextAccuracy = null) {
    if (!isValidCoordinates(lat, lng)) return;
    state.lat = Number(Number(lat).toFixed(8));
    state.lng = Number(Number(lng).toFixed(8));
    state.source = nextSource;
    state.accuracyMeters = nextAccuracy;
    syncInputs();
    renderTiles();
    scheduleReverseGeocode();
  }

  function closeModal() {
    if (reverseTimer) clearTimeout(reverseTimer);
    if (reverseAbort) reverseAbort.abort();
    dialog.__activeMapController = null;
    if (dialog.open) dialog.close();
    if (triggerEl && triggerEl.isConnected && typeof triggerEl.focus === 'function') {
      triggerEl.focus({ preventScroll: true });
    }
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
      const next = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, state.zoom + delta));
      if (next === state.zoom) return;
      state.zoom = next;
      syncInputs();
      renderTiles();
    },
    async onGps() {
      if (gpsBtn) gpsBtn.disabled = true;
      setStatus('Meminta izin dan mencari posisi GPS…', 'info');
      const result = await requestCurrentGpsPosition();
      if (gpsBtn) gpsBtn.disabled = false;
      if (!dialog.open) return;
      if (!result.ok) {
        setStatus(result.message, result.tone || 'error');
        return;
      }
      state.zoom = 17;
      updateLocation(result.latitude, result.longitude, 'gps', result.accuracyMeters);
      setStatus(result.message, result.tone || 'success');
    },
    onManualInput() {
      const lat = Number(latInput?.value);
      const lng = Number(lngInput?.value);
      if (!isValidCoordinates(lat, lng)) return;
      updateLocation(lat, lng, 'manual', null);
      setStatus('Pin peta diperbarui dari koordinat manual.', 'info');
    },
    onUseSuggestion() {
      if (state.suggestion?.displayName && typeof onApplyAddressSuggestion === 'function') {
        onApplyAddressSuggestion(state.suggestion);
        setStatus('Saran alamat disalin ke kolom alamat lengkap. Periksa kembali kelengkapannya.', 'success');
      }
    },
    onPointerDown(event) {
      if (event.button !== undefined && event.button !== 0) return;
      dragging = true;
      dragMoved = false;
      dragStart = {
        clientX: event.clientX,
        clientY: event.clientY,
        world: latLngToWorld(state.lat, state.lng, state.zoom),
      };
      stage.setPointerCapture?.(event.pointerId);
    },
    onPointerMove(event) {
      if (!dragging || !dragStart) return;
      const dx = event.clientX - dragStart.clientX;
      const dy = event.clientY - dragStart.clientY;
      if (Math.abs(dx) > 3 || Math.abs(dy) > 3) dragMoved = true;
      const next = worldToLatLng(dragStart.world.x - dx, dragStart.world.y - dy, state.zoom);
      state.lat = next.lat;
      state.lng = next.lng;
      state.source = 'map_pin';
      state.accuracyMeters = null;
      syncInputs();
      renderTiles();
    },
    onPointerUp(event) {
      if (!dragging || !dragStart) return;
      const wasMoved = dragMoved;
      dragging = false;
      if (!wasMoved) {
        // Click/tap to move pin directly to tapped point on map
        const rect = stage.getBoundingClientRect();
        const offsetX = event.clientX - rect.left - rect.width / 2;
        const offsetY = event.clientY - rect.top - rect.height / 2;
        const next = worldToLatLng(dragStart.world.x + offsetX, dragStart.world.y + offsetY, state.zoom);
        updateLocation(next.lat, next.lng, 'map_pin', null);
        setStatus('Pin dipindahkan ke titik yang dipilih. Klik Konfirmasi Lokasi untuk menyimpan.', 'info');
      } else {
        scheduleReverseGeocode();
        setStatus('Pin digeser. Klik Konfirmasi Lokasi untuk menyimpan koordinat.', 'info');
      }
      dragStart = null;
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
      const center = latLngToWorld(state.lat, state.lng, state.zoom);
      const next = worldToLatLng(center.x + dx, center.y + dy, state.zoom);
      updateLocation(next.lat, next.lng, 'map_pin', null);
    },
    onWheel(event) {
      event.preventDefault();
      this.onZoom(event.deltaY < 0 ? 1 : -1);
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
      if (event.target.closest('[data-map-use-suggestion]')) { active.onUseSuggestion(); }
    });
    dialog.addEventListener('cancel', event => {
      event.preventDefault();
      dialog.__activeMapController?.onCancel();
    });
    latInput?.addEventListener('change', () => dialog.__activeMapController?.onManualInput());
    lngInput?.addEventListener('change', () => dialog.__activeMapController?.onManualInput());
    stage?.addEventListener('pointerdown', e => dialog.__activeMapController?.onPointerDown(e));
    stage?.addEventListener('pointermove', e => dialog.__activeMapController?.onPointerMove(e));
    stage?.addEventListener('pointerup', e => dialog.__activeMapController?.onPointerUp(e));
    stage?.addEventListener('pointercancel', e => dialog.__activeMapController?.onPointerUp(e));
    stage?.addEventListener('keydown', e => dialog.__activeMapController?.onStageKeydown(e));
    stage?.addEventListener('wheel', e => dialog.__activeMapController?.onWheel(e), { passive: false });
    window.addEventListener('resize', () => {
      if (dialog.open) dialog.__activeMapController && renderTiles();
    });
  }

  dialog.__activeMapController = controller;
  setStatus(initialStatus || '', initialTone);
  if (reverseBox) reverseBox.hidden = true;
  syncInputs();

  if (typeof dialog.showModal === 'function') {
    if (!dialog.open) dialog.showModal();
  } else {
    dialog.setAttribute('open', '');
  }

  requestAnimationFrame(() => {
    renderTiles();
    scheduleReverseGeocode();
    stage?.focus({ preventScroll: true });
  });
}
