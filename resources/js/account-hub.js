import { initLanguage, translate } from './language.js';
import { initDatePicker } from './date-picker.js';
import { isValidCoordinates, openMapLocationPicker, requestGpsWithConsent } from './map-picker.js';

const SECTION_BREADCRUMBS = {
  profil: 'Profil saya',
  pesanan: 'Pesanan saya',
  alamat: 'Alamat tersimpan',
  member: 'Member saya',
  hadiah: 'Member saya / Detail hadiah',
  pengaduan: 'Pengaduan saya',
  pengaturan: 'Pengaturan akun',
  keluar: 'Keluar akun',
};

const VALID_SECTIONS = new Set(Object.keys(SECTION_BREADCRUMBS));

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  })[char]);
}

function readStorage(key, fallback) {
  try {
    const raw = localStorage.getItem(key);
    return raw ? JSON.parse(raw) : fallback;
  } catch {
    return fallback;
  }
}

function writeStorage(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
    return true;
  } catch {
    return false;
  }
}

function formatIdDate(date = new Date()) {
  try {
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    }).format(date);
  } catch {
    return date.toISOString().slice(0, 10);
  }
}

function syncLanguagePreference(lang) {
  if (lang !== 'id' && lang !== 'en') return;
  try {
    localStorage.setItem('planet-shoes:language', lang);
  } catch { /* Optional preference only. */ }
  for (const select of document.querySelectorAll('[data-language-select]')) {
    if (select.value !== lang) select.value = lang;
  }
  initLanguage();
  document.dispatchEvent(new CustomEvent('storefront:language-request', { detail: { language: lang } }));
}

export function initAccountHub() {
  const root = document.querySelector('[data-account-hub]');
  if (!root || root.dataset.hubReady === 'true') return;
  root.dataset.hubReady = 'true';

  const customerId = root.dataset.customerId || 'guest';
  const customerName = root.dataset.customerName || 'Pelanggan';
  const customerPhone = root.dataset.customerPhone || '';

  const profileKey = `planet-shoes:account-profile:${customerId}`;
  const prefsKey = `planet-shoes:account-prefs:${customerId}`;

  const feedbackEl = root.querySelector('[data-account-feedback]');
  const breadcrumbTrail = root.querySelector('[data-breadcrumb-trail]');
  const helpCopy = root.querySelector('[data-account-help-copy]');
  const panels = [...root.querySelectorAll('[data-account-panel]')];
  const sidebarLinks = [...root.querySelectorAll('.account-hub-nav [data-account-nav]')];
  let ensureAddressesReady = () => {};
  let ensureMemberFormReady = () => {};

  function showFeedback(message, isError = false) {
    if (!feedbackEl) return;
    feedbackEl.textContent = message;
    feedbackEl.classList.toggle('is-error', isError);
    feedbackEl.hidden = false;
    feedbackEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function clearFeedback() {
    if (!feedbackEl) return;
    feedbackEl.hidden = true;
    feedbackEl.textContent = '';
    feedbackEl.classList.remove('is-error');
  }

  function resolveSectionFromHash() {
    const hash = location.hash.replace(/^#/, '').trim();
    if (VALID_SECTIONS.has(hash)) return hash;
    const fallback = root.dataset.initialSection || 'profil';
    return VALID_SECTIONS.has(fallback) ? fallback : 'profil';
  }

  function showSection(sectionKey, { updateHash = true, focusTargetId = null, keepFeedback = false } = {}) {
    const key = VALID_SECTIONS.has(sectionKey) ? sectionKey : 'profil';
    if (!keepFeedback) clearFeedback();

    for (const panel of panels) {
      panel.hidden = panel.dataset.accountPanel !== key;
    }

    const activeNavKey = key === 'hadiah' ? 'member' : key;
    for (const link of sidebarLinks) {
      if (link.dataset.accountNav === activeNavKey) {
        link.setAttribute('aria-current', 'page');
      } else {
        link.removeAttribute('aria-current');
      }
    }

    if (breadcrumbTrail) {
      breadcrumbTrail.textContent = SECTION_BREADCRUMBS[key] || 'Profil saya';
    }

    if (helpCopy) {
      helpCopy.textContent = activeNavKey === 'member'
        ? 'Hubungi admin untuk pertanyaan seputar benefit member.'
        : 'Hubungi admin untuk bantuan seputar akun dan data pribadimu.';
    }

    if (updateHash && location.hash !== `#${key}`) {
      history.pushState({ section: key }, '', `#${key}`);
    }
    if (key === 'alamat') ensureAddressesReady();
    if (key === 'member') ensureMemberFormReady();
    document.dispatchEvent(new Event('storefront:account-section-changed'));

    if (focusTargetId) {
      const target = document.getElementById(focusTargetId);
      if (target) {
        target.focus();
      }
    }
  }

  root.addEventListener('click', event => {
    const trigger = event.target.closest('[data-account-nav]');
    if (!trigger) return;
    const section = trigger.dataset.accountNav;
    if (!VALID_SECTIONS.has(section)) return;
    event.preventDefault();

    const complaintOrder = trigger.dataset.complaintOrder;
    const focusTargetId = trigger.dataset.focusTarget || null;
    showSection(section, { updateHash: true, focusTargetId });

    if (complaintOrder && section === 'pengaduan') {
      const orderSelect = root.querySelector('#complaint-order');
      if (orderSelect) orderSelect.value = complaintOrder;
      const subjectInput = root.querySelector('#complaint-subject');
      if (subjectInput) requestAnimationFrame(() => subjectInput.focus());
    }
  });

  window.addEventListener('hashchange', () => {
    showSection(resolveSectionFromHash(), { updateHash: false });
  });
  window.addEventListener('popstate', () => {
    showSection(resolveSectionFromHash(), { updateHash: false });
  });

  // 1. Profile form (native PUT submit; birth_date persisted in DB, locale in localStorage)
  const profileForm = root.querySelector('[data-profile-form]');
  if (profileForm) {
    const birthInput = profileForm.querySelector('#profile-birth-date');
    const birthPickerEl = profileForm.querySelector('[data-date-picker]');
    const birthPicker = birthPickerEl ? initDatePicker(birthPickerEl) : null;
    const localeSelect = profileForm.querySelector('#profile-locale');
    const currentLang = (() => {
      try { return localStorage.getItem('planet-shoes:language') || 'id'; } catch { return 'id'; }
    })();

    if (localeSelect) {
      localeSelect.value = currentLang;
    }

    const initialSnapshot = {
      name: profileForm.querySelector('#profile-name')?.value ?? '',
      email: profileForm.querySelector('#profile-email')?.value ?? '',
      phone: profileForm.querySelector('#profile-phone')?.value ?? '',
      birth_date: birthInput?.value ?? '',
      locale: localeSelect?.value ?? 'id',
    };

    profileForm.querySelector('[data-profile-reset]')?.addEventListener('click', () => {
      if (profileForm.querySelector('#profile-name')) profileForm.querySelector('#profile-name').value = initialSnapshot.name;
      if (profileForm.querySelector('#profile-email')) profileForm.querySelector('#profile-email').value = initialSnapshot.email;
      if (profileForm.querySelector('#profile-phone')) profileForm.querySelector('#profile-phone').value = initialSnapshot.phone;
      const currentPassword = profileForm.querySelector('input[name="current_password"]');
      if (currentPassword) currentPassword.value = '';
      if (birthPicker) {
        birthPicker.setValue(initialSnapshot.birth_date);
      } else if (birthInput) {
        birthInput.value = initialSnapshot.birth_date;
      }
      if (localeSelect) localeSelect.value = initialSnapshot.locale;
      showFeedback('Perubahan formulir profil dibatalkan.');
    });

    profileForm.addEventListener('submit', () => {
      const nextLocale = localeSelect?.value || 'id';
      writeStorage(profileKey, { locale: nextLocale });
      syncLanguagePreference(nextLocale);
    });
  }

  // 2. Orders filtering & live search
  const orderSearch = root.querySelector('[data-order-search]');
  const orderPills = [...root.querySelectorAll('[data-order-filter]')];
  const orderCards = [...root.querySelectorAll('[data-order-card]')];
  const ordersEmpty = root.querySelector('[data-orders-empty]');
  const ordersSummary = root.querySelector('[data-orders-summary]');
  let activeOrderFilter = 'all';

  function applyOrderFilters() {
    if (!orderCards.length && !ordersEmpty) return;
    const query = (orderSearch?.value || '').trim().toLowerCase();
    let visibleCount = 0;

    for (const card of orderCards) {
      const matchesStatus = activeOrderFilter === 'all' || card.dataset.orderStatus === activeOrderFilter;
      const matchesQuery = !query || (card.dataset.orderSearchText || '').includes(query);
      const visible = matchesStatus && matchesQuery;
      card.hidden = !visible;
      if (visible) visibleCount += 1;
    }

    if (ordersEmpty) {
      ordersEmpty.hidden = visibleCount > 0;
      if (visibleCount === 0 && orderCards.length > 0) {
        const heading = ordersEmpty.querySelector('h2');
        const body = ordersEmpty.querySelector('p');
        if (heading) heading.textContent = 'Pesanan tidak ditemukan';
        if (body) body.textContent = 'Coba gunakan kata kunci lain atau pilih tab status yang berbeda.';
      }
    }

    if (ordersSummary) {
      ordersSummary.textContent = `Menampilkan ${visibleCount} pesanan`;
    }
  }

  for (const pill of orderPills) {
    pill.addEventListener('click', () => {
      activeOrderFilter = pill.dataset.orderFilter || 'all';
      for (const candidate of orderPills) {
        const selected = candidate === pill;
        candidate.classList.toggle('is-active', selected);
        candidate.setAttribute('aria-selected', String(selected));
      }
      applyOrderFilters();
    });
  }
  orderSearch?.addEventListener('input', applyOrderFilters);

  // 3. Saved addresses (database-backed CRUD + cascading region dropdowns)
  const addressListEl = root.querySelector('[data-address-list]');
  const addressForm = root.querySelector('[data-address-form]');
  if (addressListEl && addressForm) {
    const addressAddButton = root.querySelector('[data-address-add]');
    function setAddressFormOpen(open) {
      addressForm.classList.toggle('phase-four-address-form-open', open);
      addressAddButton?.setAttribute('aria-expanded', String(open));
    }
    addressAddButton?.addEventListener('click', () => {
      setAddressFormOpen(true);
      addressForm.querySelector('#addr-label')?.focus();
    });
    let endpoints = {};
    try {
      endpoints = JSON.parse(addressForm.dataset.endpoints || '{}');
    } catch {
      endpoints = {};
    }
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const formTitle = addressForm.querySelector('[data-address-form-title]');
    const formSubtitle = addressForm.querySelector('[data-address-form-subtitle]');
    const submitBtn = addressForm.querySelector('[data-address-submit]');
    const idInput = addressForm.querySelector('input[name="address_id"]');
    const labelInput = addressForm.querySelector('#addr-label');
    const recipientInput = addressForm.querySelector('#addr-recipient');
    const phoneInput = addressForm.querySelector('#addr-phone');
    const postalInput = addressForm.querySelector('#addr-postal');
    const postalStatus = addressForm.querySelector('[data-postal-status]');
    const streetInput = addressForm.querySelector('#addr-street');
    const notesInput = addressForm.querySelector('#addr-notes');
    const returnUrl = addressForm.dataset.returnUrl || '';
    const latitudeInput = addressForm.querySelector('#addr-latitude');
    const longitudeInput = addressForm.querySelector('#addr-longitude');
    const locationSourceInput = addressForm.querySelector('#addr-location-source');
    const locationAccuracyInput = addressForm.querySelector('#addr-location-accuracy');
    const locationConfirmedInput = addressForm.querySelector('#addr-location-confirmed');
    const locationBadge = addressForm.querySelector('#addr-location-badge');
    const gpsButton = addressForm.querySelector('#addr-gps-btn');
    const mapButton = addressForm.querySelector('#addr-map-btn');
    const gpsStatus = addressForm.querySelector('#addr-gps-status');
    const primaryCheckbox = addressForm.querySelector('input[name="is_primary"]');
    const defaultRecipient = recipientInput?.value || customerName;
    const defaultPhone = phoneInput?.value || customerPhone;

    const levels = {
      province: {
        select: addressForm.querySelector('[data-region-select="province"]'),
        status: addressForm.querySelector('[data-region-status="province"]'),
        url: endpoints.regions?.provinces,
        param: null,
        child: 'regency',
        placeholder: 'Pilih provinsi',
      },
      regency: {
        select: addressForm.querySelector('[data-region-select="regency"]'),
        status: addressForm.querySelector('[data-region-status="regency"]'),
        url: endpoints.regions?.regencies,
        param: 'province_id',
        child: 'district',
        placeholder: 'Pilih kabupaten/kota',
      },
      district: {
        select: addressForm.querySelector('[data-region-select="district"]'),
        status: addressForm.querySelector('[data-region-status="district"]'),
        url: endpoints.regions?.districts,
        param: 'regency_id',
        child: 'village',
        placeholder: 'Pilih kecamatan',
      },
      village: {
        select: addressForm.querySelector('[data-region-select="village"]'),
        status: addressForm.querySelector('[data-region-status="village"]'),
        url: endpoints.regions?.villages,
        param: 'district_id',
        child: null,
        placeholder: 'Pilih desa/kelurahan',
      },
    };
    const levelNames = ['province', 'regency', 'district', 'village'];
    const levelItems = { province: [], regency: [], district: [], village: [] };
    const levelRequests = { province: 0, regency: 0, district: 0, village: 0 };
    let addresses = [];
    let editingId = null;
    let editRequest = 0;
    let legacyChecked = false;

    async function apiRequest(url, options = {}) {
      const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken,
          ...(options.body ? { 'Content-Type': 'application/json' } : {}),
          ...(options.headers || {}),
        },
      });
      const contentType = response.headers.get('content-type') || '';
      const data = contentType.includes('application/json') ? await response.json() : null;
      if (!response.ok) {
        if (response.status === 422 && data?.errors) {
          const messages = Object.values(data.errors).flat();
          const error = new Error(messages[0] || data.message || 'Data belum valid.');
          error.errors = data.errors;
          throw error;
        }
        if (response.status === 401 || response.status === 419) {
          throw new Error('Sesi kamu berakhir. Muat ulang halaman lalu coba lagi.');
        }
        throw new Error(data?.message || 'Terjadi kesalahan saat menghubungi server.');
      }
      return data;
    }

    function setStatus(level, text, state = '') {
      const statusEl = levels[level]?.status;
      if (!statusEl) return;
      statusEl.textContent = text || '';
      statusEl.dataset.state = state;
    }

    function setSelectMessage(level, message) {
      const select = levels[level]?.select;
      if (!select) return;
      select.innerHTML = '';
      const option = document.createElement('option');
      option.value = '';
      option.textContent = message;
      select.append(option);
      select.disabled = true;
    }

    function renderLevel(level, selectedId = '') {
      const config = levels[level];
      if (!config?.select) return;
      const selected = String(selectedId || '');
      const items = levelItems[level];

      config.select.innerHTML = '';
      const emptyOption = document.createElement('option');
      emptyOption.value = '';
      emptyOption.textContent = items.length ? config.placeholder : 'Data tidak tersedia';
      config.select.append(emptyOption);

      for (const item of items) {
        const option = document.createElement('option');
        option.value = String(item.id);
        option.textContent = item.name;
        if (item.postal_code) option.dataset.postalCode = item.postal_code;
        config.select.append(option);
      }
      config.select.disabled = items.length === 0;
      config.select.value = selected && [...config.select.options].some(opt => opt.value === selected) ? selected : '';
    }

    function resetLevels(fromLevel) {
      const startIndex = levelNames.indexOf(fromLevel);
      if (startIndex < 0) return;
      for (let i = startIndex; i < levelNames.length; i += 1) {
        const level = levelNames[i];
        // Invalidate any in-flight request for this level so a stale response
        // from a previous parent selection can never repopulate the options.
        levelRequests[level] += 1;
        levelItems[level] = [];
        const message = i === startIndex
          ? levels[level].placeholder
          : 'Pilih induk wilayah terlebih dahulu';
        setSelectMessage(level, message);
        setStatus(level, '');
      }
    }

    async function loadProvinces(selectedId = '') {
      const config = levels.province;
      if (!config.url) return;
      const sequence = ++levelRequests.province;
      setSelectMessage('province', 'Memuat provinsi…');
      setStatus('province', 'Memuat provinsi…', 'loading');
      try {
        const payload = await apiRequest(config.url);
        if (sequence !== levelRequests.province) return;
        levelItems.province = Array.isArray(payload?.data) ? payload.data : [];
        if (!levelItems.province.length) {
          setSelectMessage('province', 'Belum ada data provinsi');
          setStatus('province', 'Data provinsi kosong.', 'empty');
          return;
        }
        renderLevel('province', selectedId);
        setStatus('province', '', '');
      } catch (error) {
        if (sequence !== levelRequests.province) return;
        setSelectMessage('province', 'Gagal memuat provinsi');
        setStatus('province', error.message, 'error');
      }
    }

    async function loadChildren(level, parentId, selectedId = '') {
      const config = levels[level];
      if (!config?.url) return;
      const sequence = ++levelRequests[level];
      levelItems[level] = [];
      if (!parentId) {
        setSelectMessage(level, config.placeholder);
        setStatus(level, '');
        if (config.child) resetLevels(config.child);
        return;
      }
      setSelectMessage(level, `Memuat ${config.placeholder.toLowerCase()}…`);
      setStatus(level, `Memuat ${config.placeholder.toLowerCase()}…`, 'loading');
      if (config.child) resetLevels(config.child);
      try {
        const url = `${config.url}?${config.param}=${encodeURIComponent(parentId)}`;
        const payload = await apiRequest(url);
        if (sequence !== levelRequests[level]) return;
        levelItems[level] = Array.isArray(payload?.data) ? payload.data : [];
        if (!levelItems[level].length) {
          setSelectMessage(level, 'Data tidak tersedia');
          setStatus(level, `Tidak ada ${config.placeholder.toLowerCase()} untuk wilayah ini.`, 'empty');
          return;
        }
        renderLevel(level, selectedId);
        setStatus(level, '', '');
      } catch (error) {
        if (sequence !== levelRequests[level]) return;
        setSelectMessage(level, `Gagal memuat ${config.placeholder.toLowerCase()}`);
        setStatus(level, error.message, 'error');
      }
    }

    function setPostalStatus(text, state = '') {
      if (!postalStatus) return;
      postalStatus.textContent = text || '';
      postalStatus.dataset.state = state;
    }

    function syncPostalFromVillage() {
      const selected = levels.village.select?.selectedOptions?.[0];
      const suggestion = selected?.dataset.postalCode || '';
      if (suggestion) {
        postalInput.value = suggestion;
        setPostalStatus('Kode pos disarankan dari data wilayah; masih bisa diubah.', 'hint');
      } else if (!postalInput.value) {
        setPostalStatus('');
      }
    }

    for (const level of levelNames) {
      const config = levels[level];
      if (!config?.select) continue;
      config.select.addEventListener('change', () => {
        const value = config.select.value;
        if (level === 'province') {
          loadChildren('regency', value);
        } else if (level === 'regency') {
          loadChildren('district', value);
        } else if (level === 'district') {
          loadChildren('village', value);
        } else if (level === 'village') {
          syncPostalFromVillage();
        }
      });
    }

    postalInput?.addEventListener('input', () => {
      const digits = postalInput.value.replace(/\D+/g, '').slice(0, 5);
      if (postalInput.value !== digits) postalInput.value = digits;
      if (!digits) setPostalStatus('');
      else if (digits.length !== 5) setPostalStatus('Kode pos harus 5 digit angka.', 'error');
      else setPostalStatus('', '');
    });

    function setAddressLocationStatus(text, tone = 'info') {
      if (!gpsStatus) return;
      if (!text) {
        gpsStatus.hidden = true;
        gpsStatus.textContent = '';
        delete gpsStatus.dataset.tone;
        return;
      }
      gpsStatus.hidden = false;
      gpsStatus.dataset.tone = tone;
      gpsStatus.textContent = text;
    }

    function syncLocationBadge() {
      const hasCoords = latitudeInput?.value !== '' && longitudeInput?.value !== ''
        && isValidCoordinates(latitudeInput?.value, longitudeInput?.value);
      if (locationBadge) {
        locationBadge.hidden = !hasCoords;
        const src = locationSourceInput?.value;
        locationBadge.textContent = src === 'gps'
          ? 'Lokasi GPS terkonfirmasi'
          : src === 'map_pin'
            ? 'Pin peta terkonfirmasi'
            : 'Koordinat terisi';
      }
    }

    function applyConfirmedLocation({ latitude, longitude, source = 'map_pin', accuracyMeters = null }) {
      if (latitudeInput) latitudeInput.value = String(Number(Number(latitude).toFixed(8)));
      if (longitudeInput) longitudeInput.value = String(Number(Number(longitude).toFixed(8)));
      if (locationSourceInput) locationSourceInput.value = source || 'map_pin';
      if (locationAccuracyInput) locationAccuracyInput.value = accuracyMeters != null ? String(Math.round(accuracyMeters)) : '';
      if (locationConfirmedInput) locationConfirmedInput.value = '1';
      syncLocationBadge();
      const accText = accuracyMeters != null ? ` (±${Math.round(accuracyMeters)} m)` : '';
      setAddressLocationStatus(`Lokasi terkonfirmasi: ${latitudeInput.value}, ${longitudeInput.value}${accText}.`, 'success');
    }

    const applyAddressSuggestion = suggestion => {
      if (!suggestion?.displayName || !streetInput) return;
      if (!streetInput.value.trim()) {
        streetInput.value = suggestion.displayName.slice(0, 500);
      } else {
        streetInput.value = suggestion.displayName.slice(0, 500);
      }
      if (suggestion.postcode && /^\d{5}$/.test(suggestion.postcode) && postalInput && !postalInput.value) {
        postalInput.value = suggestion.postcode;
      }
    };

    // GPS button: explicitly consented by customer interaction, never automatic.
    // Coordinates are NOT written to the form until the customer clicks "Konfirmasi Lokasi".
    gpsButton?.addEventListener('click', async () => {
      if (gpsButton) gpsButton.disabled = true;
      const result = await requestGpsWithConsent({
        triggerEl: gpsButton,
        onBeforeLocate: () => setAddressLocationStatus('Meminta izin browser dan mencari posisi GPS…', 'info'),
      });
      if (gpsButton) gpsButton.disabled = false;

      if (!result.ok) {
        setAddressLocationStatus(result.message, result.tone || 'error');
        return;
      }

      setAddressLocationStatus(result.message, result.tone || 'info');

      openMapLocationPicker({
        latitude: result.latitude,
        longitude: result.longitude,
        source: 'gps',
        accuracyMeters: result.accuracyMeters,
        initialStatus: result.message,
        initialTone: result.tone || 'success',
        allowAddressSuggestion: true,
        triggerEl: gpsButton,
        onConfirm: applyConfirmedLocation,
        onApplyAddressSuggestion: applyAddressSuggestion,
      });
    });

    mapButton?.addEventListener('click', () => {
      const hasCoords = latitudeInput?.value !== '' && longitudeInput?.value !== ''
        && isValidCoordinates(latitudeInput?.value, longitudeInput?.value);
      openMapLocationPicker({
        latitude: hasCoords ? Number(latitudeInput.value) : null,
        longitude: hasCoords ? Number(longitudeInput.value) : null,
        source: locationSourceInput?.value || 'map_pin',
        accuracyMeters: locationAccuracyInput?.value ? Number(locationAccuracyInput.value) : null,
        allowAddressSuggestion: true,
        triggerEl: mapButton,
        onConfirm: applyConfirmedLocation,
        onApplyAddressSuggestion: applyAddressSuggestion,
      });
    });

    [latitudeInput, longitudeInput].forEach(input => {
      input?.addEventListener('input', () => {
        if (locationSourceInput) locationSourceInput.value = 'manual';
        if (locationAccuracyInput) locationAccuracyInput.value = '';
        if (locationConfirmedInput) locationConfirmedInput.value = '1';
        syncLocationBadge();
      });
    });

    function resetAddressForm() {
      setAddressFormOpen(false);
      addressForm.reset();
      editingId = null;
      idInput.value = '';
      if (recipientInput) recipientInput.value = defaultRecipient;
      if (phoneInput) phoneInput.value = defaultPhone;
      if (postalInput) postalInput.value = '';
      if (notesInput) notesInput.value = '';
      if (latitudeInput) latitudeInput.value = '';
      if (longitudeInput) longitudeInput.value = '';
      if (locationSourceInput) locationSourceInput.value = '';
      if (locationAccuracyInput) locationAccuracyInput.value = '';
      if (locationConfirmedInput) locationConfirmedInput.value = '0';
      setAddressLocationStatus('');
      syncLocationBadge();
      setPostalStatus('');
      renderLevel('province', '');
      resetLevels('regency');
      primaryCheckbox.checked = addresses.length === 0;
      if (formTitle) formTitle.textContent = 'Tambah alamat baru';
      if (formSubtitle) formSubtitle.textContent = 'Simpan alamat lain untuk pengiriman berikutnya.';
      if (submitBtn) submitBtn.textContent = 'Simpan Alamat';
    }

    function renderAddresses() {
      addressListEl.dataset.addressListState = 'ready';
      if (!addresses.length) {
        addressListEl.innerHTML = `
          <div class="account-card account-empty-card">
            <h2>Belum ada alamat tersimpan</h2>
            <p>Tambahkan alamat pengirimanmu melalui formulir di bawah agar proses checkout lebih cepat.</p>
          </div>
        `;
        return;
      }

      addressListEl.innerHTML = addresses.map(addr => {
        const locationLine = [
          addr.address,
          addr.village,
          addr.district,
          addr.regency,
          addr.province,
          addr.postal_code,
        ].filter(Boolean).join(', ');
        return `
          <article class="account-address-card" data-address-card="${escapeHtml(addr.id)}">
            <div class="account-address-head">
              <h2>${escapeHtml(addr.label)}</h2>
              ${addr.is_primary
                ? '<span class="account-soft-badge">Utama</span>'
                : `<button type="button" class="account-btn account-btn-outline account-btn-sm" data-address-primary="${escapeHtml(addr.id)}">Jadikan utama</button>`}
            </div>
            <p class="account-address-recipient">${escapeHtml(addr.recipient_name)} · ${escapeHtml(addr.recipient_phone)}</p>
            <p class="account-address-line">${escapeHtml(locationLine)}</p>
            ${addr.notes ? `<p class="account-address-notes muted">Catatan: ${escapeHtml(addr.notes)}</p>` : ''}
            ${addr.latitude != null && addr.longitude != null
              ? `<p class="account-address-coords">Pin lokasi tersimpan (${Number(addr.latitude).toFixed(5)}, ${Number(addr.longitude).toFixed(5)})</p>`
              : ''}
            <div class="account-address-footer">
              <p>${addr.is_primary ? 'Digunakan sebagai alamat pengiriman utama.' : 'Alamat pengiriman tambahan.'}</p>
              <div class="account-action-buttons">
                <button type="button" class="account-btn account-btn-outline account-btn-sm" data-address-edit="${escapeHtml(addr.id)}">Ubah alamat</button>
                <button type="button" class="account-btn account-btn-outline account-btn-sm" data-address-delete="${escapeHtml(addr.id)}">Hapus</button>
              </div>
            </div>
          </article>
        `;
      }).join('');
    }

    async function loadAddresses() {
      addressListEl.dataset.addressListState = 'loading';
      try {
        const payload = await apiRequest(endpoints.index);
        addresses = Array.isArray(payload?.data) ? payload.data : [];
        renderAddresses();
      } catch (error) {
        addressListEl.dataset.addressListState = 'error';
        addressListEl.innerHTML = `
          <div class="account-card account-empty-card" role="alert">
            <h2>Gagal memuat alamat</h2>
            <p>${escapeHtml(error.message)}</p>
            <button type="button" class="account-btn account-btn-outline account-btn-sm" data-address-reload>Coba lagi</button>
          </div>
        `;
      }
    }

    async function editAddress(address) {
      const sequence = ++editRequest;
      setAddressFormOpen(true);
      editingId = address.id;
      idInput.value = String(address.id);
      labelInput.value = address.label || '';
      recipientInput.value = address.recipient_name || '';
      phoneInput.value = address.recipient_phone || '';
      streetInput.value = address.address || '';
      if (notesInput) notesInput.value = address.notes || '';
      postalInput.value = address.postal_code || '';
      if (latitudeInput) latitudeInput.value = address.latitude != null ? String(address.latitude) : '';
      if (longitudeInput) longitudeInput.value = address.longitude != null ? String(address.longitude) : '';
      if (locationSourceInput) locationSourceInput.value = address.location_source || '';
      if (locationAccuracyInput) locationAccuracyInput.value = address.location_accuracy_meters != null ? String(address.location_accuracy_meters) : '';
      if (locationConfirmedInput) locationConfirmedInput.value = address.location_confirmed_at ? '1' : '0';
      primaryCheckbox.checked = Boolean(address.is_primary);
      setPostalStatus('');
      setAddressLocationStatus('');
      syncLocationBadge();
      if (formTitle) formTitle.textContent = `Ubah alamat: ${address.label}`;
      if (formSubtitle) formSubtitle.textContent = 'Perbarui rincian alamat pengirimanmu di bawah ini.';
      if (submitBtn) submitBtn.textContent = 'Perbarui alamat';

      if (submitBtn) submitBtn.disabled = true;
      addressForm.setAttribute('aria-busy', 'true');
      try {
        await loadProvinces(String(address.province_id || ''));
        if (sequence !== editRequest) return;
        await loadChildren('regency', address.province_id, String(address.regency_id || ''));
        if (sequence !== editRequest) return;
        await loadChildren('district', address.regency_id, String(address.district_id || ''));
        if (sequence !== editRequest) return;
        await loadChildren('village', address.district_id, String(address.village_id || ''));
        if (sequence !== editRequest) return;
        addressForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        labelInput.focus();
      } finally {
        if (sequence === editRequest) {
          addressForm.removeAttribute('aria-busy');
          if (submitBtn) submitBtn.disabled = false;
        }
      }
    }

    addressListEl.addEventListener('click', async event => {
      if (event.target.closest('[data-address-reload]')) {
        await loadAddresses();
        return;
      }
      const editBtn = event.target.closest('[data-address-edit]');
      if (editBtn) {
        const found = addresses.find(item => String(item.id) === String(editBtn.dataset.addressEdit));
        if (found) await editAddress(found);
        return;
      }
      const primaryBtn = event.target.closest('[data-address-primary]');
      if (primaryBtn) {
        try {
          const payload = await apiRequest(`${endpoints.primary}`.replace('__ID__', encodeURIComponent(primaryBtn.dataset.addressPrimary)), { method: 'POST' });
          addresses = Array.isArray(payload?.data) ? payload.data : addresses;
          renderAddresses();
          showFeedback(payload?.message || 'Alamat utama berhasil diperbarui.');
        } catch (error) {
          showFeedback(error.message, true);
        }
        return;
      }
      const deleteBtn = event.target.closest('[data-address-delete]');
      if (deleteBtn) {
        const targetId = deleteBtn.dataset.addressDelete;
        const found = addresses.find(item => String(item.id) === String(targetId));
        openAddressDeleteDialog(found || { id: targetId, label: 'Alamat tersimpan' }, deleteBtn);
      }
    });

    // Custom accessible delete confirmation modal (replaces native window.confirm)
    const deleteDialog = root.querySelector('[data-address-delete-dialog]');
    const deleteLabelEl = deleteDialog?.querySelector('[data-address-delete-label]');
    const deleteSummaryEl = deleteDialog?.querySelector('[data-address-delete-summary]');
    const deleteErrorEl = deleteDialog?.querySelector('[data-address-delete-error]');
    const deleteCancelBtn = deleteDialog?.querySelector('[data-address-delete-cancel]');
    const deleteConfirmBtn = deleteDialog?.querySelector('[data-address-delete-confirm]');
    let pendingDeleteAddress = null;
    let deleteTriggerEl = null;
    let deleteInFlight = false;

    function setDeleteModalBusy(busy) {
      deleteInFlight = busy;
      if (deleteCancelBtn) deleteCancelBtn.disabled = busy;
      if (deleteConfirmBtn) {
        deleteConfirmBtn.disabled = busy;
        deleteConfirmBtn.setAttribute('aria-busy', busy ? 'true' : 'false');
        deleteConfirmBtn.textContent = busy ? 'Menghapus…' : 'Ya, Hapus';
      }
    }

    function closeAddressDeleteDialog({ deleted = false } = {}) {
      if (deleteInFlight) return;
      if (deleteDialog?.open) deleteDialog.close();
      const restoreTarget = (!deleted && deleteTriggerEl && deleteTriggerEl.isConnected)
        ? deleteTriggerEl
        : (addressListEl.querySelector('[data-address-delete]') || addressAddButton || root.querySelector('#heading-alamat'));
      pendingDeleteAddress = null;
      deleteTriggerEl = null;
      if (deleteErrorEl) {
        deleteErrorEl.hidden = true;
        deleteErrorEl.textContent = '';
      }
      if (restoreTarget && typeof restoreTarget.focus === 'function') {
        restoreTarget.focus({ preventScroll: true });
      }
    }

    function openAddressDeleteDialog(address, triggerEl) {
      if (!deleteDialog) return;
      pendingDeleteAddress = address;
      deleteTriggerEl = triggerEl || document.activeElement;
      if (deleteLabelEl) deleteLabelEl.textContent = address.label || 'Alamat tersimpan';
      if (deleteSummaryEl) {
        deleteSummaryEl.textContent = [address.recipient_name, address.address].filter(Boolean).join(' · ');
      }
      if (deleteErrorEl) {
        deleteErrorEl.hidden = true;
        deleteErrorEl.textContent = '';
      }
      setDeleteModalBusy(false);
      if (typeof deleteDialog.showModal === 'function') {
        if (!deleteDialog.open) deleteDialog.showModal();
      } else {
        deleteDialog.setAttribute('open', '');
      }
      deleteCancelBtn?.focus({ preventScroll: true });
    }

    deleteCancelBtn?.addEventListener('click', () => closeAddressDeleteDialog({ deleted: false }));

    deleteDialog?.addEventListener('cancel', event => {
      event.preventDefault();
      if (!deleteInFlight) closeAddressDeleteDialog({ deleted: false });
    });

    deleteDialog?.addEventListener('click', event => {
      if (event.target === deleteDialog && !deleteInFlight) {
        closeAddressDeleteDialog({ deleted: false });
      }
    });

    deleteDialog?.addEventListener('keydown', event => {
      if (event.key !== 'Tab') return;
      const focusable = [...deleteDialog.querySelectorAll('button:not(:disabled), [href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])')];
      if (!focusable.length) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    deleteConfirmBtn?.addEventListener('click', async () => {
      if (deleteInFlight || !pendingDeleteAddress) return;
      const targetId = pendingDeleteAddress.id;
      if (deleteErrorEl) {
        deleteErrorEl.hidden = true;
        deleteErrorEl.textContent = '';
      }
      setDeleteModalBusy(true);
      try {
        const payload = await apiRequest(`${endpoints.destroy}`.replace('__ID__', encodeURIComponent(targetId)), { method: 'DELETE' });
        addresses = Array.isArray(payload?.data) ? payload.data : addresses.filter(item => String(item.id) !== String(targetId));
        renderAddresses();
        if (String(editingId) === String(targetId)) resetAddressForm();
        setDeleteModalBusy(false);
        closeAddressDeleteDialog({ deleted: true });
        showFeedback(payload?.message || 'Alamat berhasil dihapus.');
      } catch (error) {
        setDeleteModalBusy(false);
        const msg = error?.message || 'Gagal menghapus alamat. Silakan coba lagi.';
        if (deleteErrorEl) {
          deleteErrorEl.textContent = msg;
          deleteErrorEl.hidden = false;
        }
        deleteCancelBtn?.focus({ preventScroll: true });
      }
    });

    addressForm.querySelector('[data-address-cancel]')?.addEventListener('click', () => {
      resetAddressForm();
      clearFeedback();
      addressAddButton?.focus();
    });

    addressForm.addEventListener('submit', async event => {
      event.preventDefault();
      if (!addressForm.checkValidity()) {
        addressForm.reportValidity();
        return;
      }
      if (!/^\d{5}$/.test(postalInput.value.trim())) {
        setPostalStatus('Kode pos harus 5 digit angka.', 'error');
        postalInput.focus();
        showFeedback('Kode pos harus 5 digit angka.', true);
        return;
      }
      if (!levels.province.select.value || !levels.regency.select.value || !levels.district.select.value || !levels.village.select.value) {
        showFeedback('Lengkapi provinsi, kabupaten/kota, kecamatan, dan desa/kelurahan.', true);
        return;
      }

      const rawLat = latitudeInput?.value.trim() ?? '';
      const rawLng = longitudeInput?.value.trim() ?? '';
      if ((rawLat !== '' && rawLng === '') || (rawLat === '' && rawLng !== '')) {
        showFeedback('Lintang dan bujur harus diisi keduanya, atau kosongkan keduanya.', true);
        return;
      }
      if (rawLat !== '' && !isValidCoordinates(rawLat, rawLng)) {
        showFeedback('Koordinat lokasi tidak valid. Lintang -90..90 dan bujur -180..180.', true);
        return;
      }

      const payload = {
        label: labelInput.value.trim(),
        recipient_name: recipientInput.value.trim(),
        recipient_phone: phoneInput.value.trim(),
        province_id: Number(levels.province.select.value),
        regency_id: Number(levels.regency.select.value),
        district_id: Number(levels.district.select.value),
        village_id: Number(levels.village.select.value),
        postal_code: postalInput.value.trim(),
        address: streetInput.value.trim(),
        notes: notesInput?.value.trim() || null,
        ...(rawLat !== '' ? {
          latitude: Number(rawLat),
          longitude: Number(rawLng),
          location_source: locationSourceInput?.value || 'manual',
          ...(locationAccuracyInput?.value !== '' && Number.isFinite(Number(locationAccuracyInput?.value))
            ? { location_accuracy_meters: Math.round(Number(locationAccuracyInput.value)) }
            : {}),
          location_confirmed: locationConfirmedInput?.value === '1',
        } : {
          latitude: null,
          longitude: null,
        }),
        is_primary: Boolean(primaryCheckbox.checked),
      };

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.dataset.prevLabel = submitBtn.textContent || 'Simpan Alamat';
        submitBtn.textContent = 'Menyimpan…';
      }
      try {
        const isEdit = Boolean(editingId);
        const url = isEdit
          ? endpoints.update.replace('__ID__', encodeURIComponent(editingId))
          : endpoints.store;
        const result = await apiRequest(url, {
          method: isEdit ? 'PUT' : 'POST',
          body: JSON.stringify(payload),
        });
        addresses = Array.isArray(result?.data) ? result.data : addresses;
        renderAddresses();
        showFeedback(result?.message || (isEdit ? 'Alamat berhasil diperbarui.' : 'Alamat berhasil disimpan.'));
        resetAddressForm();
        if (!isEdit && returnUrl && /^\/checkout(?:[?#]|$)/.test(returnUrl.replace(location.origin, ''))) {
          window.location.assign(returnUrl);
        }
      } catch (error) {
        showFeedback(error.message, true);
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          if (submitBtn.dataset.prevLabel) submitBtn.textContent = submitBtn.dataset.prevLabel;
        }
      }
    });

    function normalizeRegionName(value) {
      return String(value || '')
        .toLowerCase()
        .replace(/^kab\.?\s+/g, 'kabupaten ')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
    }

    async function resolveLegacyRegions(legacy, provinces) {
      const province = provinces.find(item => normalizeRegionName(item.name) === normalizeRegionName(legacy.province));
      if (!province) return null;
      const regencyPayload = await apiRequest(`${levels.regency.url}?province_id=${encodeURIComponent(province.id)}`);
      const regency = (regencyPayload?.data || []).find(item => normalizeRegionName(item.name) === normalizeRegionName(legacy.city));
      if (!regency) return null;
      const districtPayload = await apiRequest(`${levels.district.url}?regency_id=${encodeURIComponent(regency.id)}`);
      const district = (districtPayload?.data || []).find(item => normalizeRegionName(item.name) === normalizeRegionName(legacy.district));
      if (!district) return null;
      const villagePayload = await apiRequest(`${levels.village.url}?district_id=${encodeURIComponent(district.id)}`);
      const village = (villagePayload?.data || []).find(item => normalizeRegionName(item.name) === normalizeRegionName(legacy.subdistrict));
      if (!village) return null;
      return { province, regency, district, village };
    }

    async function migrateLegacyAddresses() {
      if (legacyChecked) return;
      legacyChecked = true;
      const key = `planet-shoes:account-addresses:${customerId}`;
      const legacyList = readStorage(key, null);
      if (!Array.isArray(legacyList) || !legacyList.length) return;
      const provinces = levelItems.province || [];
      if (!provinces.length) return;

      let migrated = 0;
      const remaining = [];
      for (const legacy of legacyList) {
        if (!legacy || typeof legacy !== 'object') {
          remaining.push(legacy);
          continue;
        }
        const duplicate = addresses.some(item => (
          item.label === legacy.label
          && item.recipient_name === legacy.recipient_name
          && item.address === legacy.address
          && String(item.postal_code || '') === String(legacy.postal_code || '')
        ));
        if (duplicate) continue;

        const postal = String(legacy.postal_code || '').trim();
        if (!/^\d{5}$/.test(postal)) {
          remaining.push(legacy);
          continue;
        }
        try {
          const resolved = await resolveLegacyRegions(legacy, provinces);
          if (!resolved) {
            remaining.push(legacy);
            continue;
          }
          const payload = {
            label: legacy.label || 'Alamat',
            recipient_name: legacy.recipient_name || customerName,
            recipient_phone: legacy.recipient_phone || customerPhone,
            province_id: Number(resolved.province.id),
            regency_id: Number(resolved.regency.id),
            district_id: Number(resolved.district.id),
            village_id: Number(resolved.village.id),
            postal_code: postal,
            address: legacy.address || '',
            is_primary: Boolean(legacy.is_primary) && !addresses.some(item => item.is_primary),
          };
          if (!payload.address.trim()) {
            remaining.push(legacy);
            continue;
          }
          const result = await apiRequest(endpoints.store, {
            method: 'POST',
            body: JSON.stringify(payload),
          });
          addresses = Array.isArray(result?.data) ? result.data : addresses;
          migrated += 1;
        } catch {
          remaining.push(legacy);
        }
      }

      if (remaining.length) {
        writeStorage(key, remaining);
      } else {
        try { localStorage.removeItem(key); } catch { /* Optional legacy storage. */ }
      }
      if (migrated > 0) {
        renderAddresses();
        showFeedback(`${migrated} alamat lama berhasil dipindahkan ke akunmu.`);
      }
    }

    let addressesInitStarted = false;
    ensureAddressesReady = () => {
      if (addressesInitStarted) return;
      addressesInitStarted = true;
      (async () => {
        await loadProvinces('');
        resetLevels('regency');
        await loadAddresses();
        await migrateLegacyAddresses();
        if (!addresses.length) primaryCheckbox.checked = true;
      })();
    };
  }

  // Server-backed complaint tickets (no localStorage drafts).
  const complaintForm = root.querySelector('[data-complaint-form]');
  if (complaintForm) {
    const attachmentInput = complaintForm.querySelector('[data-attachment-input]');
    const attachmentTrigger = complaintForm.querySelector('[data-attachment-trigger]');
    const attachmentClear = complaintForm.querySelector('[data-attachment-clear]');
    const attachmentName = complaintForm.querySelector('[data-attachment-name]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function resetAttachment() {
      if (attachmentInput) attachmentInput.value = '';
      if (attachmentName) {
        attachmentName.textContent = '';
        attachmentName.hidden = true;
      }
      if (attachmentClear) attachmentClear.hidden = true;
    }

    attachmentTrigger?.addEventListener('click', () => attachmentInput?.click());
    attachmentClear?.addEventListener('click', resetAttachment);
    attachmentInput?.addEventListener('change', () => {
      const file = attachmentInput?.files?.[0];
      if (!file) {
        resetAttachment();
        return;
      }
      if (!['image/jpeg', 'image/png', 'image/webp', 'application/pdf'].includes(file.type)) {
        resetAttachment();
        showFeedback('Lampiran harus berupa JPG, PNG, WEBP, atau PDF.', true);
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        resetAttachment();
        showFeedback('Ukuran lampiran maksimal 5 MB.', true);
        return;
      }
      if (attachmentName) {
        attachmentName.textContent = `Dipilih: ${file.name}`;
        attachmentName.hidden = false;
      }
      if (attachmentClear) attachmentClear.hidden = false;
    });

    complaintForm.addEventListener('submit', async event => {
      event.preventDefault();
      if (!complaintForm.checkValidity()) {
        complaintForm.reportValidity();
        return;
      }

      const formData = new FormData(complaintForm);
      try {
        const response = await fetch(complaintForm.dataset.storeUrl || '/akun/pengaduan', {
          method: 'POST',
          body: formData,
          credentials: 'include',
          headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
          const err = await response.json().catch(() => ({}));
          const firstError = err.errors ? Object.values(err.errors).flat()[0] : err.message;
          throw new Error(firstError || 'Gagal mengirim pengaduan.');
        }

        const data = await response.json();
        showFeedback(data.message || 'Pengaduan berhasil dikirim.');
        complaintForm.reset();
        resetAttachment();
      } catch (e) {
        showFeedback(e.message || 'Gagal mengirim pengaduan.', true);
      }
    });
  }

  // Server-rendered ticket dialogs: open by ticket id, close, file label.
  const ticketOpenButtons = [...root.querySelectorAll('[data-ticket-open]')];
  for (const btn of ticketOpenButtons) {
    btn.addEventListener('click', () => {
      const dialog = root.querySelector(`[data-ticket-detail-dialog="${btn.dataset.ticketOpen}"]`);
      if (!dialog) return;
      document.documentElement.classList.add('has-modal-open');
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
    });
  }
  for (const dialog of root.querySelectorAll('[data-ticket-detail-dialog]')) {
    dialog.addEventListener('close', () => {
      if (!document.querySelector('dialog[open]')) {
        document.documentElement.classList.remove('has-modal-open');
      }
    });
  }
  root.addEventListener('click', event => {
    const closeBtn = event.target.closest('[data-ticket-dialog-close]');
    if (!closeBtn) return;
    const dialog = closeBtn.closest('dialog');
    if (!dialog) return;
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  });
  for (const input of root.querySelectorAll('[data-ticket-reply-form] input[type=file]')) {
    input.addEventListener('change', () => {
      const nameEl = root.querySelector(`#${input.id.replace(/^ticket-reply-file-/, 'ticket-reply-file-name-')}`);
      if (nameEl) {
        nameEl.textContent = input.files.length ? `Dipilih: ${[...input.files].map(f => f.name).join(', ')}` : '';
      }
    });
  }

  // 6. Settings preferences switches & language sync
  const prefsForm = root.querySelector('[data-preferences-form]');
  if (prefsForm) {
    const savedPrefs = readStorage(prefsKey, {
      notify_orders: true,
      notify_member: true,
      notify_promo: false,
      display_language: (() => {
        try { return localStorage.getItem('planet-shoes:language') || 'id'; } catch { return 'id'; }
      })(),
    });
    const langSelect = prefsForm.querySelector('#settings-language');
    const switches = [...prefsForm.querySelectorAll('[data-pref-switch]')];

    function setSwitchState(button, enabled) {
      button.setAttribute('aria-checked', String(enabled));
      const label = prefsForm.querySelector(`[data-switch-label="${button.dataset.prefSwitch}"]`);
      if (label) label.textContent = enabled ? 'Aktif' : 'Nonaktif';
    }

    if (langSelect) {
      try { langSelect.value = localStorage.getItem('planet-shoes:language') || 'id'; } catch { langSelect.value = savedPrefs.display_language || 'id'; }
    }

    for (const button of switches) {
      const key = button.dataset.prefSwitch;
      setSwitchState(button, Boolean(savedPrefs[key]));
      button.addEventListener('click', () => {
        const next = button.getAttribute('aria-checked') !== 'true';
        setSwitchState(button, next);
      });
    }

    prefsForm.addEventListener('submit', event => {
      event.preventDefault();
      const nextPrefs = {
        display_language: langSelect?.value || 'id',
      };
      for (const button of switches) {
        nextPrefs[button.dataset.prefSwitch] = button.getAttribute('aria-checked') === 'true';
      }
      writeStorage(prefsKey, nextPrefs);
      syncLanguagePreference(nextPrefs.display_language);
      showFeedback('Preferensi akun berhasil disimpan.');
    });
  }

  // 7. Password form toggles & confirmation validation
  const passwordForm = root.querySelector('[data-password-form]');
  if (passwordForm) {
    const newPassword = passwordForm.querySelector('#account-new-password');
    const confirmPassword = passwordForm.querySelector('#account-new-password-confirm');

    for (const button of passwordForm.querySelectorAll('[data-pw-toggle]')) {
      const field = document.getElementById(button.dataset.pwToggle);
      if (!field) continue;
      button.addEventListener('click', () => {
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.textContent = show ? 'Sembunyikan' : 'Lihat';
      });
    }

    const validateMatch = () => {
      if (!confirmPassword || !newPassword) return;
      const mismatch = confirmPassword.value && confirmPassword.value !== newPassword.value;
      confirmPassword.setCustomValidity(mismatch ? translate('Konfirmasi kata sandi baru belum cocok.', document.documentElement.lang) : '');
    };

    newPassword?.addEventListener('input', validateMatch);
    confirmPassword?.addEventListener('input', validateMatch);
    document.addEventListener('storefront:language-changed', validateMatch);
    passwordForm.addEventListener('submit', event => {
      validateMatch();
      if (!passwordForm.checkValidity()) {
        event.preventDefault();
        passwordForm.reportValidity();
      }
    });
  }

  document.addEventListener('storefront:language-changed', event => {
    for (const select of root.querySelectorAll('[data-language-select]')) {
      select.value = event.detail.language;
    }
  });

  // 8. Membership registration 3-step QRIS wizard (cascading regions + saved address autofill + QRIS QoL + draft + proof upload)
  const memberForm = root.querySelector('[data-member-form]');
  if (memberForm) {
    let memberReady = false;
    const memberBirthPickerEl = memberForm.querySelector('[data-date-picker]');
    const memberBirthPicker = memberBirthPickerEl ? initDatePicker(memberBirthPickerEl) : null;
    const wizardRoot = memberForm.closest('[data-member-wizard]');
    const regionEndpoints = (() => {
      try { return JSON.parse(memberForm.dataset.regionEndpoints || '{}'); }
      catch { return {}; }
    })();

    const draftKey = wizardRoot
      ? `ps-member-wizard-draft:${wizardRoot.dataset.customerKey || 'guest'}:${wizardRoot.dataset.formPrefix || 'member'}`
      : 'ps-member-wizard-draft:default';

    // Clear stale draft whenever a submission succeeded.
    if (root.querySelector('.account-hub-alert[role="status"]:not([data-account-feedback])')) {
      try { sessionStorage.removeItem(draftKey); } catch {}
    }

    const normalizeName = value => String(value || '').trim().toLowerCase();
    const formatSize = bytes => {
      if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
      return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    };

    const wizardPanels = wizardRoot ? [...wizardRoot.querySelectorAll('[data-wizard-panel]')] : [];
    const wizardTabs = wizardRoot ? [...wizardRoot.querySelectorAll('[data-wizard-tab]')] : [];
    const step1ErrorBox = wizardRoot?.querySelector('[data-wizard-step-error="1"]');
    const draftStatusEl = wizardRoot?.querySelector('[data-wizard-draft-status] span:last-child');
    let currentStep = Math.min(3, Math.max(1, Number(wizardRoot?.dataset.initialStep || 1)));
    let regionApi = null;

    const getFieldVal = name => {
      if (name === 'gender') {
        return memberForm.querySelector('input[name="gender"]:checked')?.value || '';
      }
      return String(memberForm.querySelector(`[name="${name}"]`)?.value || '').trim();
    };

    const formatBirthDate = raw => {
      if (!raw || !/^\d{4}-\d{2}-\d{2}$/.test(raw)) return raw || '—';
      const [y, m, d] = raw.split('-');
      const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
      const monthName = months[Number(m) - 1];
      return monthName ? `${Number(d)} ${monthName} ${y}` : raw;
    };

    const syncReviewAndSublabels = () => {
      if (!wizardRoot) return;
      const name = getFieldVal('full_name');
      const gender = getFieldVal('gender');
      const birthDate = getFieldVal('birth_date');
      const phone = getFieldVal('applicant_phone');
      const email = getFieldVal('applicant_email');
      const province = getFieldVal('province');
      const regency = getFieldVal('regency');
      const district = getFieldVal('district');
      const postal = getFieldVal('postal_code');
      const address = getFieldVal('address');

      const sub1 = wizardRoot.querySelector('[data-wizard-sub="1"]');
      if (sub1) {
        const parts = [name, regency || province].filter(Boolean);
        sub1.textContent = parts.length ? parts.join(' · ') : 'Data diri & domisili';
      }

      const genderLabel = gender === 'male' ? 'Laki-laki' : (gender === 'female' ? 'Perempuan' : '—');
      const fullAddress = [address, district, regency, province, postal].filter(Boolean).join(', ') || '—';

      const map = {
        full_name: name || '—',
        gender: genderLabel,
        birth_date: formatBirthDate(birthDate),
        applicant_phone: phone || '—',
        applicant_email: email || '—',
        full_address: fullAddress,
      };
      for (const [key, val] of Object.entries(map)) {
        const el = wizardRoot.querySelector(`[data-review-field="${key}"]`);
        if (el) el.textContent = val;
      }
    };

    const saveDraft = () => {
      if (!wizardRoot) return;
      const payload = {
        step: currentStep,
        full_name: getFieldVal('full_name'),
        gender: getFieldVal('gender'),
        birth_date: getFieldVal('birth_date'),
        applicant_phone: getFieldVal('applicant_phone'),
        applicant_email: getFieldVal('applicant_email'),
        province: getFieldVal('province'),
        regency: getFieldVal('regency'),
        district: getFieldVal('district'),
        postal_code: getFieldVal('postal_code'),
        address: getFieldVal('address'),
        terms: Boolean(memberForm.querySelector('input[name="terms"]')?.checked),
      };
      try {
        sessionStorage.setItem(draftKey, JSON.stringify(payload));
        if (draftStatusEl) draftStatusEl.textContent = 'Draf tersimpan otomatis di browser ini';
      } catch {}
    };

    const restoreDraft = () => {
      if (!wizardRoot || memberForm.dataset.hasOldInput === '1') return null;
      let raw = null;
      try { raw = sessionStorage.getItem(draftKey); } catch { return null; }
      if (!raw) return null;
      let draft;
      try { draft = JSON.parse(raw); } catch { return null; }
      if (!draft || typeof draft !== 'object') return null;

      const setInput = (name, val) => {
        if (!val) return;
        const el = memberForm.querySelector(`[name="${name}"]`);
        if (el && el.type !== 'radio' && el.type !== 'checkbox') el.value = val;
      };
      setInput('full_name', draft.full_name);
      if (draft.birth_date) {
        if (memberBirthPicker) memberBirthPicker.setValue(draft.birth_date);
        else setInput('birth_date', draft.birth_date);
      }
      setInput('applicant_phone', draft.applicant_phone);
      setInput('applicant_email', draft.applicant_email);
      setInput('postal_code', draft.postal_code);
      setInput('address', draft.address);

      if (draft.gender === 'male' || draft.gender === 'female') {
        const radio = memberForm.querySelector(`input[name="gender"][value="${draft.gender}"]`);
        if (radio) radio.checked = true;
      }
      if (draft.terms) {
        const terms = memberForm.querySelector('input[name="terms"]');
        if (terms) terms.checked = true;
      }
      for (const level of ['province', 'regency', 'district']) {
        const sel = memberForm.querySelector(`[data-member-region="${level}"]`);
        if (sel && draft[level] && !sel.dataset.old) {
          sel.dataset.old = draft[level];
        }
      }
      return draft;
    };

    const setStep1Error = message => {
      if (!step1ErrorBox) return;
      step1ErrorBox.textContent = message || '';
      step1ErrorBox.hidden = !message;
    };

    const validateStep1 = () => {
      const panel1 = wizardRoot?.querySelector('[data-wizard-panel="1"]');
      if (!panel1) return true;

      const requiredOrder = [
        { name: 'full_name', label: 'Nama lengkap' },
        { name: 'gender', label: 'Gender' },
        { name: 'birth_date', label: 'Tanggal lahir' },
        { name: 'applicant_phone', label: 'Nomor HP' },
        { name: 'applicant_email', label: 'Email' },
        { name: 'province', label: 'Provinsi' },
        { name: 'regency', label: 'Kabupaten / Kota' },
        { name: 'district', label: 'Kecamatan' },
        { name: 'address', label: 'Alamat lengkap' },
      ];

      for (const item of requiredOrder) {
        if (item.name === 'gender') {
          const checked = panel1.querySelector('input[name="gender"]:checked');
          if (!checked) {
            setStep1Error('Pilih Gender terlebih dahulu sebelum melanjutkan ke pembayaran QRIS.');
            panel1.querySelector('input[name="gender"]')?.focus();
            return false;
          }
          continue;
        }
        const field = panel1.querySelector(`[name="${item.name}"]`);
        if (!field) continue;
        const focusTarget = field.type === 'hidden'
          ? (field.closest('[data-date-picker]')?.querySelector('[data-date-picker-display]') || field)
          : field;
        const val = String(field.value || '').trim();
        if (!val) {
          setStep1Error(`Kolom ${item.label} wajib diisi sebelum melanjutkan ke pembayaran QRIS.`);
          if (!focusTarget.disabled) focusTarget.focus();
          return false;
        }
        if (field.type !== 'hidden' && typeof field.checkValidity === 'function' && !field.disabled && !field.checkValidity()) {
          setStep1Error(`Periksa kembali format kolom ${item.label}.`);
          focusTarget.focus();
          field.reportValidity?.();
          return false;
        }
      }

      const postal = panel1.querySelector('[name="postal_code"]');
      if (postal && postal.value.trim() && !/^[0-9]{5}$/.test(postal.value.trim())) {
        setStep1Error('Kode pos harus terdiri dari 5 angka (atau kosongkan karena opsional).');
        postal.focus();
        return false;
      }

      setStep1Error('');
      return true;
    };

    const goToStep = (nextStep, { scroll = true, save = true } = {}) => {
      if (!wizardRoot || !wizardPanels.length) return;
      const target = Math.min(3, Math.max(1, Number(nextStep) || 1));
      currentStep = target;

      wizardPanels.forEach(panel => {
        panel.hidden = Number(panel.dataset.wizardPanel) !== target;
      });

      wizardTabs.forEach(tab => {
        const stepNum = Number(tab.dataset.wizardTab);
        const isCurrent = stepNum === target;
        const isDone = stepNum < target;
        tab.classList.toggle('is-current', isCurrent);
        tab.classList.toggle('is-done', isDone);
        tab.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
        const circle = tab.querySelector(`[data-wizard-circle="${stepNum}"]`);
        if (circle) circle.textContent = isDone ? '✓' : String(stepNum);
      });

      syncReviewAndSublabels();
      if (save) saveDraft();
      if (scroll) {
        wizardRoot.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    };

    const initWizardNav = restoredDraft => {
      if (!wizardRoot) return;

      wizardRoot.querySelectorAll('[data-wizard-next]').forEach(btn => {
        btn.addEventListener('click', () => {
          const target = Number(btn.dataset.wizardNext);
          if (currentStep === 1 && !validateStep1()) return;
          goToStep(target);
        });
      });

      wizardRoot.querySelectorAll('[data-wizard-prev], [data-wizard-goto]').forEach(btn => {
        btn.addEventListener('click', () => {
          const target = Number(btn.dataset.wizardPrev || btn.dataset.wizardGoto);
          goToStep(target);
        });
      });

      wizardTabs.forEach(tab => {
        tab.addEventListener('click', () => {
          const target = Number(tab.dataset.wizardTab);
          if (target > 1 && currentStep === 1 && !validateStep1()) return;
          goToStep(target);
        });
      });

      memberForm.addEventListener('input', () => {
        setStep1Error('');
        syncReviewAndSublabels();
        saveDraft();
      });
      memberForm.addEventListener('change', () => {
        setStep1Error('');
        syncReviewAndSublabels();
        saveDraft();
      });

      memberForm.addEventListener('submit', e => {
        if (!validateStep1()) {
          e.preventDefault();
          goToStep(1);
          return;
        }
        const proofInput = memberForm.querySelector('[data-proof-input]');
        if (proofInput && (!proofInput.files || !proofInput.files.length)) {
          e.preventDefault();
          goToStep(3);
          const errEl = memberForm.querySelector('[data-proof-error]');
          if (errEl) {
            errEl.textContent = 'Unggah bukti pembayaran QRIS Rp 15.000 terlebih dahulu.';
            errEl.hidden = false;
          }
          return;
        }
        const submitBtn = memberForm.querySelector('[data-wizard-submit]');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Mengirim permohonan…';
        }
      });

      // Restore previous step if user was on step 2/3 before switching apps to pay QRIS
      if (restoredDraft && Number(restoredDraft.step) > 1 && memberForm.dataset.hasOldInput !== '1') {
        goToStep(Number(restoredDraft.step), { scroll: false, save: false });
      } else {
        goToStep(currentStep, { scroll: false, save: false });
      }
    };

    const initQrisControls = () => {
      if (!wizardRoot) return;

      // Copy nominal / NMID with instant feedback
      wizardRoot.querySelectorAll('[data-copy-value]').forEach(btn => {
        let timer = null;
        btn.addEventListener('click', async () => {
          const val = btn.dataset.copyValue || '';
          const defaultLabel = btn.dataset.copyDefault || 'Salin';
          const labelEl = btn.querySelector('[data-copy-label]') || btn;
          let copied = false;
          try {
            await navigator.clipboard.writeText(val);
            copied = true;
          } catch {
            try {
              const ta = document.createElement('textarea');
              ta.value = val;
              ta.style.position = 'fixed';
              ta.style.opacity = '0';
              document.body.append(ta);
              ta.select();
              copied = document.execCommand('copy');
              ta.remove();
            } catch {}
          }
          if (copied) {
            labelEl.textContent = '✓ Tersalin!';
            btn.classList.add('is-copied');
            clearTimeout(timer);
            timer = setTimeout(() => {
              labelEl.textContent = defaultLabel;
              btn.classList.remove('is-copied');
            }, 2000);
          }
        });
      });

      // Guide tabs: Same device vs Other device
      const guideRoot = wizardRoot.querySelector('[data-qris-guide]');
      if (guideRoot) {
        const tabs = [...guideRoot.querySelectorAll('[data-qris-guide-tab]')];
        const panels = [...guideRoot.querySelectorAll('[data-qris-guide-panel]')];
        tabs.forEach(tab => {
          tab.addEventListener('click', () => {
            const key = tab.dataset.qrisGuideTab;
            tabs.forEach(t => {
              const active = t === tab;
              t.classList.toggle('is-active', active);
              t.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panels.forEach(p => {
              p.hidden = p.dataset.qrisGuidePanel !== key;
            });
          });
        });
      }

      // Accessible QRIS Zoom Modal
      const modal = wizardRoot.querySelector('[data-qris-modal]');
      if (modal) {
        const openModal = () => {
          if (typeof modal.showModal === 'function') {
            if (!modal.open) modal.showModal();
          } else {
            modal.setAttribute('open', '');
          }
        };
        const closeModal = () => {
          if (typeof modal.close === 'function' && modal.open) {
            modal.close();
          } else {
            modal.removeAttribute('open');
          }
        };
        wizardRoot.querySelectorAll('[data-qris-zoom-open]').forEach(btn => btn.addEventListener('click', openModal));
        modal.querySelectorAll('[data-qris-zoom-close]').forEach(btn => btn.addEventListener('click', closeModal));
        modal.addEventListener('click', e => {
          if (e.target === modal) closeModal();
        });
      }
    };

    const initRegions = async () => {
      const levels = {
        province: {
          el: memberForm.querySelector('[data-member-region="province"]'),
          status: memberForm.querySelector('[data-member-region-status="province"]'),
          placeholder: 'Pilih provinsi',
        },
        regency: {
          el: memberForm.querySelector('[data-member-region="regency"]'),
          status: memberForm.querySelector('[data-member-region-status="regency"]'),
          placeholder: 'Pilih kabupaten / kota',
        },
        district: {
          el: memberForm.querySelector('[data-member-region="district"]'),
          status: memberForm.querySelector('[data-member-region-status="district"]'),
          placeholder: 'Pilih kecamatan',
        },
      };
      if (!levels.province.el || !regionEndpoints.provinces) return null;

      let cachedProvinces = [];

      const setStatus = (level, msg, isErr = false) => {
        const s = levels[level]?.status;
        if (!s) return;
        s.textContent = msg;
        s.classList.toggle('is-error', isErr);
      };

      const replaceWithTextInput = level => {
        const el = levels[level]?.el;
        if (!el || el.tagName === 'INPUT') return el;
        const input = document.createElement('input');
        input.type = 'text';
        input.id = el.id;
        input.name = el.name;
        input.required = true;
        input.maxLength = 100;
        input.value = el.dataset.old || '';
        input.placeholder = levels[level].placeholder;
        input.dataset.memberRegion = level;
        el.replaceWith(input);
        levels[level].el = input;
        return input;
      };

      const populateSelect = (level, items, selectedName = '') => {
        const el = levels[level]?.el;
        if (!el || el.tagName !== 'SELECT') return null;
        el.innerHTML = '';
        const blank = document.createElement('option');
        blank.value = '';
        blank.textContent = levels[level].placeholder;
        el.append(blank);
        let matchedId = null;
        const target = normalizeName(selectedName);
        for (const item of items) {
          const opt = document.createElement('option');
          opt.value = item.name;
          opt.textContent = item.name;
          opt.dataset.regionId = String(item.id);
          if (target && normalizeName(item.name) === target) {
            opt.selected = true;
            matchedId = item.id;
          }
          el.append(opt);
        }
        el.disabled = false;
        return matchedId;
      };

      const resetChild = (level, placeholder) => {
        const el = levels[level]?.el;
        if (!el || el.tagName !== 'SELECT') return;
        el.innerHTML = '';
        const blank = document.createElement('option');
        blank.value = '';
        blank.textContent = placeholder;
        el.append(blank);
        el.disabled = true;
        setStatus(level, '');
      };

      const fetchList = async (url, params = {}) => {
        const qs = new URLSearchParams(params).toString();
        const full = qs ? url + (url.includes('?') ? '&' : '?') + qs : url;
        const res = await fetch(full, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        return Array.isArray(json?.data) ? json.data : [];
      };

      const loadDistricts = async (regencyId, oldDistrict = '') => {
        if (!regencyId) {
          resetChild('district', 'Pilih kabupaten terlebih dahulu');
          return;
        }
        setStatus('district', 'Memuat kecamatan…');
        try {
          const list = await fetchList(regionEndpoints.districts, { regency_id: regencyId });
          populateSelect('district', list, oldDistrict);
          setStatus('district', '');
          syncReviewAndSublabels();
        } catch {
          replaceWithTextInput('district');
          setStatus('district', 'Daftar kecamatan tidak dapat dimuat. Silakan ketik manual.', true);
        }
      };

      const loadRegencies = async (provinceId, oldRegency = '', oldDistrict = '') => {
        resetChild('district', 'Pilih kabupaten terlebih dahulu');
        if (!provinceId) {
          resetChild('regency', 'Pilih provinsi terlebih dahulu');
          return;
        }
        setStatus('regency', 'Memuat kabupaten…');
        try {
          const list = await fetchList(regionEndpoints.regencies, { province_id: provinceId });
          const matchedId = populateSelect('regency', list, oldRegency);
          setStatus('regency', '');
          syncReviewAndSublabels();
          if (matchedId) await loadDistricts(matchedId, oldDistrict);
        } catch {
          replaceWithTextInput('regency');
          replaceWithTextInput('district');
          setStatus('regency', 'Daftar kabupaten tidak dapat dimuat. Silakan ketik manual.', true);
        }
      };

      const applyRegionNames = async (provinceName, regencyName, districtName) => {
        if (levels.province.el?.tagName === 'SELECT' && cachedProvinces.length) {
          const matchedProv = populateSelect('province', cachedProvinces, provinceName || '');
          if (matchedProv) {
            await loadRegencies(matchedProv, regencyName || '', districtName || '');
          }
        } else {
          if (levels.province.el) levels.province.el.value = provinceName || '';
          if (levels.regency.el) levels.regency.el.value = regencyName || '';
          if (levels.district.el) levels.district.el.value = districtName || '';
        }
        syncReviewAndSublabels();
        saveDraft();
      };

      try {
        setStatus('province', 'Memuat provinsi…');
        cachedProvinces = await fetchList(regionEndpoints.provinces);
        if (!cachedProvinces.length) throw new Error('empty');
        const oldProv = levels.province.el.dataset.old || '';
        const oldReg = levels.regency.el?.dataset.old || '';
        const oldDist = levels.district.el?.dataset.old || '';
        const matchedProv = populateSelect('province', cachedProvinces, oldProv);
        setStatus('province', '');
        if (matchedProv) await loadRegencies(matchedProv, oldReg, oldDist);

        levels.province.el.addEventListener('change', event => {
          const opt = event.target.selectedOptions?.[0];
          loadRegencies(opt?.dataset.regionId || '');
        });
        levels.regency.el?.addEventListener('change', event => {
          const opt = event.target.selectedOptions?.[0];
          loadDistricts(opt?.dataset.regionId || '');
        });
      } catch {
        replaceWithTextInput('province');
        replaceWithTextInput('regency');
        replaceWithTextInput('district');
        setStatus('province', 'Daftar wilayah tidak dapat dimuat. Silakan ketik manual.', true);
      }

      return { applyRegionNames };
    };

    const initSavedAddressAutofill = async regionsPromise => {
      const btn = memberForm.querySelector('[data-member-autofill-address]');
      const labelEl = memberForm.querySelector('[data-member-autofill-label]');
      const statusEl = memberForm.querySelector('[data-member-autofill-status]');
      if (!btn || !regionEndpoints.addresses) return;

      try {
        const res = await fetch(regionEndpoints.addresses, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) return;
        const json = await res.json();
        const addresses = Array.isArray(json?.data) ? json.data : [];
        if (!addresses.length) return;

        const primary = addresses.find(a => a.is_primary) || addresses[0];
        const tag = [primary.label, primary.regency].filter(Boolean).join(' · ');
        if (labelEl) {
          labelEl.textContent = tag ? `Isi dari alamat tersimpan (${tag})` : 'Isi dari alamat tersimpan';
        }
        btn.hidden = false;

        btn.addEventListener('click', async () => {
          btn.disabled = true;
          if (statusEl) {
            statusEl.textContent = 'Mengisi alamat tersimpan…';
            statusEl.hidden = false;
            statusEl.classList.remove('is-error');
          }
          const postalInput = memberForm.querySelector('[name="postal_code"]');
          const addressInput = memberForm.querySelector('[name="address"]');
          if (postalInput && primary.postal_code) postalInput.value = String(primary.postal_code).slice(0, 5);
          if (addressInput && primary.address) addressInput.value = primary.address;

          const api = await regionsPromise;
          if (api?.applyRegionNames) {
            await api.applyRegionNames(primary.province, primary.regency, primary.district);
          }
          setStep1Error('');
          if (statusEl) {
            statusEl.textContent = `Alamat "${primary.label || 'Utama'}" berhasil diisikan.`;
          }
          btn.disabled = false;
        });
      } catch {
        // Silently keep autofill hidden if saved addresses cannot be fetched.
      }
    };

    const initProofUpload = () => {
      const dropzone = memberForm.querySelector('[data-proof-dropzone]');
      const input = memberForm.querySelector('[data-proof-input]');
      const placeholder = memberForm.querySelector('[data-proof-placeholder]');
      const preview = memberForm.querySelector('[data-proof-preview]');
      const previewImg = memberForm.querySelector('[data-proof-preview-img]');
      const filenameEl = memberForm.querySelector('[data-proof-filename]');
      const filesizeEl = memberForm.querySelector('[data-proof-filesize]');
      const clearBtn = memberForm.querySelector('[data-proof-clear]');
      const errEl = memberForm.querySelector('[data-proof-error]');
      const sub3 = wizardRoot?.querySelector('[data-wizard-sub="3"]');
      if (!dropzone || !input) return;

      const MAX_BYTES = 10 * 1024 * 1024;
      let objectUrl = null;

      const setErr = msg => {
        if (!errEl) return;
        errEl.textContent = msg;
        errEl.hidden = !msg;
      };

      const clearPreview = () => {
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        input.value = '';
        if (preview) preview.hidden = true;
        if (placeholder) placeholder.hidden = false;
        if (previewImg) previewImg.removeAttribute('src');
        if (sub3) sub3.textContent = 'Bukti bayar & konfirmasi';
        setErr('');
      };

      const applyFile = file => {
        if (!file) { clearPreview(); return; }
        if (!/^image\/(jpeg|png|webp|gif)$/i.test(file.type)) {
          clearPreview();
          setErr('Format file harus berupa gambar (JPG, PNG, WebP, atau GIF).');
          return;
        }
        if (file.size > MAX_BYTES) {
          clearPreview();
          setErr('Ukuran file melebihi batas maksimal 10 MB.');
          return;
        }
        setErr('');
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(file);
        if (previewImg) previewImg.src = objectUrl;
        if (filenameEl) filenameEl.textContent = file.name || 'bukti-pembayaran.png';
        if (filesizeEl) filesizeEl.textContent = formatSize(file.size);
        if (placeholder) placeholder.hidden = true;
        if (preview) preview.hidden = false;
        if (sub3) sub3.textContent = '✓ Bukti siap dikirim';
      };

      input.addEventListener('change', () => applyFile(input.files?.[0] || null));
      clearBtn?.addEventListener('click', clearPreview);

      for (const evt of ['dragenter', 'dragover']) {
        dropzone.addEventListener(evt, e => {
          e.preventDefault();
          dropzone.classList.add('is-dragover');
        });
      }
      for (const evt of ['dragleave', 'drop']) {
        dropzone.addEventListener(evt, e => {
          e.preventDefault();
          dropzone.classList.remove('is-dragover');
        });
      }
      dropzone.addEventListener('drop', e => {
        const file = e.dataTransfer?.files?.[0];
        if (!file) return;
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        applyFile(file);
      });

      // Desktop QoL: allow pasting a payment screenshot (Ctrl+V) while on Step 3
      window.addEventListener('paste', e => {
        if (currentStep !== 3) return;
        const panel3 = wizardRoot?.querySelector('[data-wizard-panel="3"]');
        if (panel3?.hidden) return;
        const items = [...(e.clipboardData?.items || [])];
        const imageItem = items.find(item => item.kind === 'file' && /^image\/(jpeg|png|webp|gif)$/i.test(item.type));
        if (!imageItem) return;
        const blob = imageItem.getAsFile();
        if (!blob) return;
        const ext = blob.type.split('/')[1]?.replace('jpeg', 'jpg') || 'png';
        const file = new File([blob], `bukti-qris-paste.${ext}`, { type: blob.type });
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        applyFile(file);
      });
    };

    ensureMemberFormReady = () => {
      if (memberReady) return;
      memberReady = true;
      const restored = restoreDraft();
      const regionsPromise = initRegions();
      initWizardNav(restored);
      initQrisControls();
      initSavedAddressAutofill(regionsPromise);
      initProofUpload();
    };
  }

  showSection(resolveSectionFromHash(), { updateHash: false, keepFeedback: true });
}
