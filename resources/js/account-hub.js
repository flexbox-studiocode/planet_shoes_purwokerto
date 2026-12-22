import { initLanguage, translate } from './language.js';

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
  const complaintKey = `planet-shoes:account-complaints:${customerId}`;
  const prefsKey = `planet-shoes:account-prefs:${customerId}`;

  const feedbackEl = root.querySelector('[data-account-feedback]');
  const breadcrumbTrail = root.querySelector('[data-breadcrumb-trail]');
  const helpCopy = root.querySelector('[data-account-help-copy]');
  const panels = [...root.querySelectorAll('[data-account-panel]')];
  const sidebarLinks = [...root.querySelectorAll('.account-hub-nav [data-account-nav]')];
  let ensureAddressesReady = () => {};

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

  // 1. Profile form (native PUT submit + local birth_date & locale persistence)
  const profileForm = root.querySelector('[data-profile-form]');
  if (profileForm) {
    const savedProfile = readStorage(profileKey, {});
    const birthInput = profileForm.querySelector('#profile-birth-date');
    const localeSelect = profileForm.querySelector('#profile-locale');
    const currentLang = (() => {
      try { return localStorage.getItem('planet-shoes:language') || 'id'; } catch { return 'id'; }
    })();

    if (birthInput && savedProfile.birth_date) {
      birthInput.value = savedProfile.birth_date;
    }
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
      if (birthInput) birthInput.value = initialSnapshot.birth_date;
      if (localeSelect) localeSelect.value = initialSnapshot.locale;
      showFeedback('Perubahan formulir profil dibatalkan.');
    });

    profileForm.addEventListener('submit', () => {
      const nextLocale = localeSelect?.value || 'id';
      writeStorage(profileKey, {
        birth_date: birthInput?.value || '',
        locale: nextLocale,
      });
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
    const primaryCheckbox = addressForm.querySelector('input[name="is_primary"]');
    const defaultRecipient = recipientInput?.value || customerName;
    const defaultPhone = phoneInput?.value || customerPhone;

    const levels = {
      province: {
        select: addressForm.querySelector('[data-region-select="province"]'),
        search: addressForm.querySelector('[data-region-search="province"]'),
        status: addressForm.querySelector('[data-region-status="province"]'),
        url: endpoints.regions?.provinces,
        param: null,
        child: 'regency',
        placeholder: 'Pilih provinsi',
      },
      regency: {
        select: addressForm.querySelector('[data-region-select="regency"]'),
        search: addressForm.querySelector('[data-region-search="regency"]'),
        status: addressForm.querySelector('[data-region-status="regency"]'),
        url: endpoints.regions?.regencies,
        param: 'province_id',
        child: 'district',
        placeholder: 'Pilih kabupaten/kota',
      },
      district: {
        select: addressForm.querySelector('[data-region-select="district"]'),
        search: addressForm.querySelector('[data-region-search="district"]'),
        status: addressForm.querySelector('[data-region-status="district"]'),
        url: endpoints.regions?.districts,
        param: 'regency_id',
        child: 'village',
        placeholder: 'Pilih kecamatan',
      },
      village: {
        select: addressForm.querySelector('[data-region-select="village"]'),
        search: addressForm.querySelector('[data-region-search="village"]'),
        status: addressForm.querySelector('[data-region-status="village"]'),
        url: endpoints.regions?.villages,
        param: 'district_id',
        child: null,
        placeholder: 'Pilih desa/kelurahan',
      },
    };
    const levelNames = ['province', 'regency', 'district', 'village'];
    const levelItems = { province: [], regency: [], district: [], village: [] };
    let addresses = [];
    let editingId = null;
    let legacyChecked = false;

    async function apiRequest(url, options = {}) {
      const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
          Accept: 'application/json',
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
      const query = (config.search?.value || '').trim().toLowerCase();
      const selected = String(selectedId || config.select.value || '');
      const items = levelItems[level];
      const filtered = query
        ? items.filter(item => item.name.toLowerCase().includes(query) || String(item.code || '').includes(query))
        : items;

      config.select.innerHTML = '';
      const emptyOption = document.createElement('option');
      emptyOption.value = '';
      emptyOption.textContent = items.length ? config.placeholder : 'Data tidak tersedia';
      config.select.append(emptyOption);

      let hasSelected = false;
      for (const item of filtered) {
        const option = document.createElement('option');
        option.value = String(item.id);
        option.textContent = item.name;
        if (item.postal_code) option.dataset.postalCode = item.postal_code;
        if (String(item.id) === selected) hasSelected = true;
        config.select.append(option);
      }
      if (selected && !hasSelected) {
        const match = items.find(item => String(item.id) === selected);
        if (match) {
          const option = document.createElement('option');
          option.value = String(match.id);
          option.textContent = match.name;
          if (match.postal_code) option.dataset.postalCode = match.postal_code;
          config.select.append(option);
        }
      }
      config.select.disabled = items.length === 0;
      config.select.value = selected && [...config.select.options].some(opt => opt.value === selected) ? selected : '';
    }

    function resetLevels(fromLevel) {
      const startIndex = levelNames.indexOf(fromLevel);
      for (let i = startIndex; i < levelNames.length; i += 1) {
        const level = levelNames[i];
        levelItems[level] = [];
        if (levels[level]?.search) levels[level].search.value = '';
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
      setSelectMessage('province', 'Memuat provinsi…');
      setStatus('province', 'Memuat provinsi…', 'loading');
      try {
        const payload = await apiRequest(config.url);
        levelItems.province = Array.isArray(payload?.data) ? payload.data : [];
        if (!levelItems.province.length) {
          setSelectMessage('province', 'Belum ada data provinsi');
          setStatus('province', 'Data provinsi kosong.', 'empty');
          return;
        }
        renderLevel('province', selectedId);
        setStatus('province', '', '');
      } catch (error) {
        setSelectMessage('province', 'Gagal memuat provinsi');
        setStatus('province', error.message, 'error');
      }
    }

    async function loadChildren(level, parentId, selectedId = '') {
      const config = levels[level];
      if (!config?.url) return;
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
        levelItems[level] = Array.isArray(payload?.data) ? payload.data : [];
        if (!levelItems[level].length) {
          setSelectMessage(level, 'Data tidak tersedia');
          setStatus(level, `Tidak ada ${config.placeholder.toLowerCase()} untuk wilayah ini.`, 'empty');
          return;
        }
        renderLevel(level, selectedId);
        setStatus(level, '', '');
      } catch (error) {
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
      // Sync search <-> select: when select changes, update search value; when search changes, update select
      config.search?.addEventListener('input', () => {
        const query = (config.search.value || '').trim().toLowerCase();
        // If search has a value, try to find matching item and select it
        if (query) {
          const match = levelItems[level].find(item =>
            item.name.toLowerCase().includes(query) || String(item.code || '').includes(query)
          );
          if (match) {
            config.select.value = String(match.id);
            renderLevel(level, String(match.id));
          }
        } else {
          // If search is empty, reset to previous select value or first item
          renderLevel(level, config.select.value);
        }
      });
      config.select.addEventListener('change', () => {
        const value = config.select.value;
        // Update search input to show the selected region name
        const selectedItem = levelItems[level].find(item => String(item.id) === value);
        if (selectedItem && config.search) {
          config.search.value = selectedItem.name;
        }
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

    function resetAddressForm() {
      setAddressFormOpen(false);
      addressForm.reset();
      editingId = null;
      idInput.value = '';
      if (recipientInput) recipientInput.value = defaultRecipient;
      if (phoneInput) phoneInput.value = defaultPhone;
      if (postalInput) postalInput.value = '';
      setPostalStatus('');
      if (levels.province.search) levels.province.search.value = '';
      renderLevel('province', '');
      resetLevels('regency');
      primaryCheckbox.checked = addresses.length === 0;
      if (formTitle) formTitle.textContent = 'Tambah alamat baru';
      if (formSubtitle) formSubtitle.textContent = 'Simpan alamat lain untuk pengiriman berikutnya.';
      if (submitBtn) submitBtn.textContent = 'Simpan alamat';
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
      setAddressFormOpen(true);
      editingId = address.id;
      idInput.value = String(address.id);
      labelInput.value = address.label || '';
      recipientInput.value = address.recipient_name || '';
      phoneInput.value = address.recipient_phone || '';
      streetInput.value = address.address || '';
      postalInput.value = address.postal_code || '';
      primaryCheckbox.checked = Boolean(address.is_primary);
      setPostalStatus('');
      if (formTitle) formTitle.textContent = `Ubah alamat: ${address.label}`;
      if (formSubtitle) formSubtitle.textContent = 'Perbarui rincian alamat pengirimanmu di bawah ini.';
      if (submitBtn) submitBtn.textContent = 'Perbarui alamat';

      if (submitBtn) submitBtn.disabled = true;
      addressForm.setAttribute('aria-busy', 'true');
      try {
        await loadProvinces(String(address.province_id || ''));
        levels.province.select.value = String(address.province_id || '');
        // Sync search inputs with saved values
        if (levels.province.search) levels.province.search.value = String(address.province || '');
        await loadChildren('regency', address.province_id, String(address.regency_id || ''));
        if (levels.regency.search) levels.regency.search.value = String(address.regency || '');
        await loadChildren('district', address.regency_id, String(address.district_id || ''));
        if (levels.district.search) levels.district.search.value = String(address.district || '');
        await loadChildren('village', address.district_id, String(address.village_id || ''));
        if (levels.village.search) levels.village.search.value = String(address.village || '');
        // Also set select values to match
        levels.province.select.value = String(address.province_id || '');
        levels.regency.select.value = String(address.regency_id || '');
        levels.district.select.value = String(address.district_id || '');
        levels.village.select.value = String(address.village_id || '');
        addressForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        labelInput.focus();
      } finally {
        addressForm.removeAttribute('aria-busy');
        if (submitBtn) submitBtn.disabled = false;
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
        if (!window.confirm(translate('Hapus alamat ini?', document.documentElement.lang))) return;
        try {
          const payload = await apiRequest(`${endpoints.destroy}`.replace('__ID__', encodeURIComponent(targetId)), { method: 'DELETE' });
          addresses = Array.isArray(payload?.data) ? payload.data : addresses;
          renderAddresses();
          if (String(editingId) === String(targetId)) resetAddressForm();
          showFeedback(payload?.message || 'Alamat berhasil dihapus.');
        } catch (error) {
          showFeedback(error.message, true);
        }
      }
    });

    addressForm.querySelector('[data-address-cancel]')?.addEventListener('click', () => {
      resetAddressForm();
      clearFeedback();
      if (document.body.classList.contains('phase-four-compact-addresses')) addressAddButton?.focus();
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
        is_primary: Boolean(primaryCheckbox.checked),
      };

      if (submitBtn) submitBtn.disabled = true;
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
      } catch (error) {
        showFeedback(error.message, true);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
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

  // Local complaint drafts and WhatsApp handoff
  const complaintListEl = root.querySelector('[data-complaint-list]');
  const complaintForm = root.querySelector('[data-complaint-form]');
  const ticketDialog = root.querySelector('[data-ticket-dialog]');
  if (complaintListEl && complaintForm) {
    const attachmentInput = complaintForm.querySelector('[data-attachment-input]');
    const attachmentTrigger = complaintForm.querySelector('[data-attachment-trigger]');
    const attachmentClear = complaintForm.querySelector('[data-attachment-clear]');
    const attachmentName = complaintForm.querySelector('[data-attachment-name]');

    const savedTickets = readStorage(complaintKey, []);
    let tickets = Array.isArray(savedTickets) ? savedTickets.filter(ticket =>
      ticket && !(ticket.id === 'PS-CS-001' &&
        ticket.message === 'Saya ingin menanyakan perkiraan pengiriman untuk pesanan terbaru saya.' &&
        ticket.date === '26 November 2026')
    ) : [];
    const draftNote = 'Pengaduan belum diterima admin melalui website. Kirim rincian melalui WhatsApp.';

    function renderTickets() {
      complaintListEl.innerHTML = tickets.length ? tickets.map(ticket => `
        <article class="account-ticket-card" data-ticket-card="${escapeHtml(ticket.id)}">
          <div class="account-ticket-head">
            <p class="account-ticket-id">Draf pengaduan</p>
            <span class="account-soft-badge">Draf lokal</span>
          </div>
          <p class="account-ticket-topic">${escapeHtml(ticket.topic)}</p>
          <p class="account-ticket-message">${escapeHtml(ticket.message)}</p>
          <p class="account-ticket-meta">Disimpan oleh ${escapeHtml(ticket.author)} · ${escapeHtml(ticket.date)}${ticket.attachment ? ` · Lampiran: ${escapeHtml(ticket.attachment)}` : ''}</p>
          <div class="account-ticket-update-box">
            <strong>Tersimpan di perangkat</strong>
            <p>${escapeHtml(draftNote)}</p>
          </div>
          <div class="account-ticket-footer">
            <p>${ticket.order_number ? `Pesanan ${escapeHtml(ticket.order_number)}` : 'Pertanyaan umum akun'}</p>
            <button type="button" class="account-btn account-btn-outline account-btn-sm" data-ticket-detail="${escapeHtml(ticket.id)}">Lihat detail draf</button>
          </div>
        </article>
      `).join('') : '<div class="account-card"><p>Belum ada draf pengaduan.</p></div>';
    }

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
      const file = attachmentInput.files?.[0];
      if (!file) {
        resetAttachment();
        return;
      }
      if (!['image/jpeg', 'image/png'].includes(file.type)) {
        resetAttachment();
        showFeedback('Lampiran harus berupa gambar JPG atau PNG.', true);
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        resetAttachment();
        showFeedback('Ukuran lampiran maksimal 5 MB per gambar.', true);
        return;
      }
      if (attachmentName) {
        attachmentName.textContent = `Dipilih: ${file.name}`;
        attachmentName.hidden = false;
      }
      if (attachmentClear) attachmentClear.hidden = false;
    });

    complaintForm.addEventListener('submit', event => {
      event.preventDefault();
      if (!complaintForm.checkValidity()) {
        complaintForm.reportValidity();
        return;
      }
      const newTicket = {
        id: `DRAF-${Date.now()}`,
        status: 'Draf lokal',
        topic: complaintForm.querySelector('#complaint-topic').value,
        subject: complaintForm.querySelector('#complaint-subject').value.trim(),
        message: complaintForm.querySelector('#complaint-message').value.trim(),
        order_number: complaintForm.querySelector('#complaint-order').value,
        author: customerName,
        date: formatIdDate(),
        note_title: 'Tersimpan di perangkat',
        note_body: draftNote,
        attachment: attachmentInput?.files?.[0]?.name || '',
      };

      tickets = [newTicket, ...tickets];
      writeStorage(complaintKey, tickets);
      renderTickets();
      complaintForm.reset();
      resetAttachment();
      showFeedback('Draf pengaduan disimpan di perangkat ini.');
    });

    function openTicketDialog(ticket) {
      if (!ticketDialog) return;
      ticketDialog.querySelector('[data-ticket-dialog-id]').textContent = 'Draf lokal';
      ticketDialog.querySelector('[data-ticket-dialog-subject]').textContent = ticket.subject || ticket.topic;
      ticketDialog.querySelector('[data-ticket-dialog-status]').textContent = 'Draf lokal';
      ticketDialog.querySelector('[data-ticket-dialog-topic]').textContent = `${ticket.topic}${ticket.order_number ? ` · Pesanan ${ticket.order_number}` : ''}`;
      ticketDialog.querySelector('[data-ticket-dialog-message]').textContent = ticket.message;
      ticketDialog.querySelector('[data-ticket-dialog-meta]').textContent = `Disimpan oleh ${ticket.author} · ${ticket.date}${ticket.attachment ? ` · Lampiran: ${ticket.attachment}` : ''}`;
      ticketDialog.querySelector('[data-ticket-dialog-note-title]').textContent = 'Tersimpan di perangkat';
      ticketDialog.querySelector('[data-ticket-dialog-note-body]').textContent = draftNote;
      const whatsapp = ticketDialog.querySelector('[data-ticket-whatsapp]');
      if (whatsapp) {
        const message = [ticket.topic, ticket.subject, ticket.order_number ? `Pesanan: ${ticket.order_number}` : '', ticket.message].filter(Boolean).join('\n');
        whatsapp.href = `https://wa.me/628981103354?text=${encodeURIComponent(message)}`;
      }
      document.documentElement.classList.add('has-modal-open');
      if (typeof ticketDialog.showModal === 'function') {
        ticketDialog.showModal();
      } else {
        ticketDialog.setAttribute('open', '');
      }
    }

    function closeTicketDialog() {
      if (!ticketDialog) return;
      if (typeof ticketDialog.close === 'function' && ticketDialog.open) {
        ticketDialog.close();
      } else {
        ticketDialog.removeAttribute('open');
      }
      if (!document.querySelector('dialog[open]')) {
        document.documentElement.classList.remove('has-modal-open');
      }
    }

    complaintListEl.addEventListener('click', event => {
      const btn = event.target.closest('[data-ticket-detail]');
      if (!btn) return;
      const ticket = tickets.find(item => item.id === btn.dataset.ticketDetail);
      if (ticket) openTicketDialog(ticket);
    });

    ticketDialog?.querySelector('[data-ticket-dialog-close]')?.addEventListener('click', closeTicketDialog);
    ticketDialog?.addEventListener('close', () => {
      if (!document.querySelector('dialog[open]')) {
        document.documentElement.classList.remove('has-modal-open');
      }
    });

    renderTickets();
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

  showSection(resolveSectionFromHash(), { updateHash: false, keepFeedback: true });
}
