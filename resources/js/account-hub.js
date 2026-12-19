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

const REGIONS = {
  'Jawa Tengah': {
    'Kab. Banyumas': {
      'Purwokerto Timur': ['Sokanegara', 'Purwokerto Lor', 'Purwokerto Wetan', 'Arcawinangun', 'Mersi'],
      'Purwokerto Utara': ['Bancarkembar', 'Grendeng', 'Karangwangkal', 'Pabuaran', 'Sumampir'],
      'Purwokerto Selatan': ['Karangpucung', 'Karangklesem', 'Purwokerto Kidul', 'Purwokerto Kulon', 'Teluk'],
      'Purwokerto Barat': ['Bantarsoka', 'Karanglewas Lor', 'Kedungwuluh', 'Kober', 'Rejasari'],
    },
    'Kab. Purbalingga': {
      'Purbalingga': ['Purbalingga Lor', 'Purbalingga Kidul', 'Purbalingga Wetan', 'Kembaran Kulon'],
      'Kalimanah': ['Kalimanah Wetan', 'Kalimanah Kulon', 'Blater', 'Grecol'],
    },
    'Kota Semarang': {
      'Semarang Tengah': ['Sekayu', 'Pandansari', 'Miroto', 'Gabahan'],
      'Banyumanik': ['Srondol Wetan', 'Banyumanik', 'Pedalangan', 'Padangsari'],
    },
  },
  'DKI Jakarta': {
    'Jakarta Selatan': {
      'Tebet': ['Tebet Barat', 'Tebet Timur', 'Kebon Baru', 'Manggarai'],
      'Kebayoran Baru': ['Senayan', 'Selong', 'Gunung', 'Kramat Pela'],
    },
    'Jakarta Pusat': {
      'Menteng': ['Menteng', 'Pegangsaan', 'Cikini', 'Gondangdia'],
      'Tanah Abang': ['Kebon Melati', 'Kebon Kacang', 'Bendungan Hilir', 'Gelora'],
    },
  },
  'Jawa Barat': {
    'Kota Bandung': {
      'Coblong': ['Dago', 'Lebak Gede', 'Sadang Serang', 'Sekeloa'],
      'Bandung Wetan': ['Citarum', 'Cihapit', 'Tamansari'],
    },
    'Kota Bekasi': {
      'Bekasi Selatan': ['Pekayon Jaya', 'Kayuringin Jaya', 'Jaka Setia', 'Marga Jaya'],
    },
  },
  'DI Yogyakarta': {
    'Kota Yogyakarta': {
      'Gondokusuman': ['Kotabaru', 'Terban', 'Demangan', 'Klitren'],
      'Danurejan': ['Suryatmajan', 'Tegalpanggung', 'Bausasran'],
    },
    'Kab. Sleman': {
      'Depok': ['Caturtunggal', 'Condongcatur', 'Maguwoharjo'],
    },
  },
  'Jawa Timur': {
    'Kota Surabaya': {
      'Gubeng': ['Gubeng', 'Airlangga', 'Kertajaya', 'Mojo'],
      'Tegalsari': ['Tegalsari', 'Keputran', 'Dr. Soetomo'],
    },
  },
  'Banten': {
    'Kota Tangerang Selatan': {
      'Serpong': ['Serpong', 'Rawa Buntu', 'Ciater', 'Cilenggang'],
      'Pondok Aren': ['Pondok Jaya', 'Jurang Mangu Barat', 'Pondok Kacang Timur'],
    },
  },
};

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

function syncSelectOptions(select, options, placeholder, selected = '') {
  if (!select) return;
  select.innerHTML = '';
  const emptyOption = document.createElement('option');
  emptyOption.value = '';
  emptyOption.textContent = placeholder;
  select.append(emptyOption);

  const list = [...options];
  if (selected && !list.includes(selected)) {
    list.unshift(selected);
  }
  for (const item of list) {
    const opt = document.createElement('option');
    opt.value = item;
    opt.textContent = item;
    select.append(opt);
  }
  select.value = selected || '';
}

function syncLanguagePreference(lang) {
  if (lang !== 'id' && lang !== 'en') return;
  try {
    localStorage.setItem('planet-shoes:language', lang);
  } catch { /* Optional preference only. */ }
  for (const select of document.querySelectorAll('[data-language-select]')) {
    if (select.value !== lang) select.value = lang;
  }
}

export function initAccountHub() {
  const root = document.querySelector('[data-account-hub]');
  if (!root || root.dataset.hubReady === 'true') return;
  root.dataset.hubReady = 'true';

  const customerId = root.dataset.customerId || 'guest';
  const customerName = root.dataset.customerName || 'Pelanggan';
  const customerPhone = root.dataset.customerPhone || '';

  const profileKey = `planet-shoes:account-profile:${customerId}`;
  const addressKey = `planet-shoes:account-addresses:${customerId}`;
  const complaintKey = `planet-shoes:account-complaints:${customerId}`;
  const prefsKey = `planet-shoes:account-prefs:${customerId}`;

  const feedbackEl = root.querySelector('[data-account-feedback]');
  const breadcrumbTrail = root.querySelector('[data-breadcrumb-trail]');
  const helpCopy = root.querySelector('[data-account-help-copy]');
  const panels = [...root.querySelectorAll('[data-account-panel]')];
  const sidebarLinks = [...root.querySelectorAll('.account-hub-nav [data-account-nav]')];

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
      localeSelect.value = savedProfile.locale || currentLang;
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

  // 3. Saved addresses CRUD with cascading Indonesian region dropdowns
  const addressListEl = root.querySelector('[data-address-list]');
  const addressForm = root.querySelector('[data-address-form]');
  if (addressListEl && addressForm) {
    const formTitle = addressForm.querySelector('[data-address-form-title]');
    const formSubtitle = addressForm.querySelector('[data-address-form-subtitle]');
    const submitBtn = addressForm.querySelector('[data-address-submit]');
    const idInput = addressForm.querySelector('input[name="address_id"]');
    const labelInput = addressForm.querySelector('#addr-label');
    const recipientInput = addressForm.querySelector('#addr-recipient');
    const phoneInput = addressForm.querySelector('#addr-phone');
    const provinceSelect = addressForm.querySelector('#addr-province');
    const citySelect = addressForm.querySelector('#addr-city');
    const districtSelect = addressForm.querySelector('#addr-district');
    const subdistrictSelect = addressForm.querySelector('#addr-subdistrict');
    const postalInput = addressForm.querySelector('#addr-postal');
    const streetInput = addressForm.querySelector('#addr-street');
    const primaryCheckbox = addressForm.querySelector('input[name="is_primary"]');

    let addresses = readStorage(addressKey, null);
    if (!Array.isArray(addresses)) {
      const seedRaw = root.dataset.seedAddress;
      if (seedRaw) {
        try {
          addresses = [JSON.parse(seedRaw)];
        } catch {
          addresses = [];
        }
      } else {
        addresses = [];
      }
    }

    function updateCities(selectedCity = '') {
      const provData = REGIONS[provinceSelect.value] || {};
      syncSelectOptions(citySelect, Object.keys(provData), 'Pilih kota / kabupaten', selectedCity);
      updateDistricts();
    }

    function updateDistricts(selectedDistrict = '') {
      const cityData = (REGIONS[provinceSelect.value] || {})[citySelect.value] || {};
      syncSelectOptions(districtSelect, Object.keys(cityData), 'Pilih kecamatan', selectedDistrict);
      updateSubdistricts();
    }

    function updateSubdistricts(selectedSubdistrict = '') {
      const subList = ((REGIONS[provinceSelect.value] || {})[citySelect.value] || {})[districtSelect.value] || [];
      syncSelectOptions(subdistrictSelect, subList, 'Pilih kelurahan', selectedSubdistrict);
    }

    syncSelectOptions(provinceSelect, Object.keys(REGIONS), 'Pilih provinsi', '');
    updateCities('');

    provinceSelect.addEventListener('change', () => updateCities(''));
    citySelect.addEventListener('change', () => updateDistricts(''));
    districtSelect.addEventListener('change', () => updateSubdistricts(''));

    function saveAddresses() {
      writeStorage(addressKey, addresses);
    }

    function resetAddressForm() {
      addressForm.reset();
      idInput.value = '';
      recipientInput.value = customerName;
      phoneInput.value = customerPhone;
      syncSelectOptions(provinceSelect, Object.keys(REGIONS), 'Pilih provinsi', '');
      updateCities('');
      primaryCheckbox.checked = addresses.length === 0;
      if (formTitle) formTitle.textContent = 'Tambah alamat baru';
      if (formSubtitle) formSubtitle.textContent = 'Simpan alamat lain untuk pengiriman berikutnya.';
      if (submitBtn) submitBtn.textContent = 'Simpan alamat';
    }

    function renderAddresses() {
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
          addr.subdistrict,
          addr.district,
          addr.city,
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
                ${addr.is_primary ? '' : `<button type="button" class="account-btn account-btn-outline account-btn-sm" data-address-delete="${escapeHtml(addr.id)}">Hapus</button>`}
              </div>
            </div>
          </article>
        `;
      }).join('');
    }

    addressListEl.addEventListener('click', event => {
      const editBtn = event.target.closest('[data-address-edit]');
      if (editBtn) {
        const found = addresses.find(item => item.id === editBtn.dataset.addressEdit);
        if (!found) return;
        idInput.value = found.id;
        labelInput.value = found.label;
        recipientInput.value = found.recipient_name;
        phoneInput.value = found.recipient_phone;
        syncSelectOptions(provinceSelect, Object.keys(REGIONS), 'Pilih provinsi', found.province);
        updateCities(found.city);
        updateDistricts(found.district);
        updateSubdistricts(found.subdistrict);
        postalInput.value = found.postal_code;
        streetInput.value = found.address;
        primaryCheckbox.checked = Boolean(found.is_primary);
        if (formTitle) formTitle.textContent = `Ubah alamat: ${found.label}`;
        if (formSubtitle) formSubtitle.textContent = 'Perbarui rincian alamat pengirimanmu di bawah ini.';
        if (submitBtn) submitBtn.textContent = 'Perbarui alamat';
        addressForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        labelInput.focus();
        return;
      }

      const primaryBtn = event.target.closest('[data-address-primary]');
      if (primaryBtn) {
        const targetId = primaryBtn.dataset.addressPrimary;
        addresses = addresses.map(item => ({ ...item, is_primary: item.id === targetId }));
        saveAddresses();
        renderAddresses();
        showFeedback('Alamat utama berhasil diperbarui.');
        return;
      }

      const deleteBtn = event.target.closest('[data-address-delete]');
      if (deleteBtn) {
        const targetId = deleteBtn.dataset.addressDelete;
        addresses = addresses.filter(item => item.id !== targetId);
        if (addresses.length && !addresses.some(item => item.is_primary)) {
          addresses[0].is_primary = true;
        }
        saveAddresses();
        renderAddresses();
        if (idInput.value === targetId) resetAddressForm();
        showFeedback('Alamat berhasil dihapus.');
      }
    });

    addressForm.querySelector('[data-address-cancel]')?.addEventListener('click', () => {
      resetAddressForm();
      clearFeedback();
    });

    addressForm.addEventListener('submit', event => {
      event.preventDefault();
      if (!addressForm.checkValidity()) {
        addressForm.reportValidity();
        return;
      }
      const existingId = idInput.value.trim();
      const makePrimary = primaryCheckbox.checked || addresses.length === 0;
      const entry = {
        id: existingId || `addr-${Date.now()}`,
        label: labelInput.value.trim(),
        recipient_name: recipientInput.value.trim(),
        recipient_phone: phoneInput.value.trim(),
        province: provinceSelect.value,
        city: citySelect.value,
        district: districtSelect.value,
        subdistrict: subdistrictSelect.value,
        postal_code: postalInput.value.trim(),
        address: streetInput.value.trim(),
        is_primary: makePrimary,
      };

      if (makePrimary) {
        addresses = addresses.map(item => ({ ...item, is_primary: false }));
      }

      if (existingId) {
        addresses = addresses.map(item => (item.id === existingId ? entry : item));
        showFeedback(`Alamat "${entry.label}" berhasil diperbarui.`);
      } else {
        addresses = [entry, ...addresses];
        showFeedback(`Alamat "${entry.label}" berhasil disimpan.`);
      }
      if (!addresses.some(item => item.is_primary) && addresses.length) {
        addresses[0].is_primary = true;
      }

      saveAddresses();
      renderAddresses();
      resetAddressForm();
    });

    renderAddresses();
    if (!addresses.length) primaryCheckbox.checked = true;
  }

  // 4. Member gift pickup code copy
  const copyPickupBtn = root.querySelector('[data-copy-pickup-code]');
  copyPickupBtn?.addEventListener('click', async () => {
    const code = root.querySelector('[data-pickup-code]')?.dataset.pickupCode || '';
    if (!code) return;
    try {
      await navigator.clipboard.writeText(code);
      showFeedback(`Kode pengambilan ${code} disalin.`);
    } catch {
      showFeedback(`Kode pengambilan: ${code}`);
    }
  });

  // 5. Complaints CRUD + attachment validation + detail modal
  const complaintListEl = root.querySelector('[data-complaint-list]');
  const complaintForm = root.querySelector('[data-complaint-form]');
  const ticketDialog = root.querySelector('[data-ticket-dialog]');
  if (complaintListEl && complaintForm) {
    const attachmentInput = complaintForm.querySelector('[data-attachment-input]');
    const attachmentTrigger = complaintForm.querySelector('[data-attachment-trigger]');
    const attachmentClear = complaintForm.querySelector('[data-attachment-clear]');
    const attachmentName = complaintForm.querySelector('[data-attachment-name]');

    const defaultTicket = {
      id: 'PS-CS-001',
      status: 'Diterima',
      topic: 'Pesanan & pengiriman',
      subject: 'Perkiraan pengiriman pesanan',
      message: 'Saya ingin menanyakan perkiraan pengiriman untuk pesanan terbaru saya.',
      order_number: complaintForm.querySelector('#complaint-order option[value]:not([value=""])')?.value || '',
      author: customerName,
      date: '26 November 2026',
      note_title: 'Pengaduan telah dicatat',
      note_body: 'Tim layanan pelanggan akan memeriksa rincian kendalamu.',
      attachment: '',
    };

    let tickets = readStorage(complaintKey, null);
    if (!Array.isArray(tickets) || !tickets.length) {
      tickets = [defaultTicket];
    }

    function renderTickets() {
      complaintListEl.innerHTML = tickets.map(ticket => `
        <article class="account-ticket-card" data-ticket-card="${escapeHtml(ticket.id)}">
          <div class="account-ticket-head">
            <p class="account-ticket-id">${escapeHtml(ticket.id)}</p>
            <span class="account-soft-badge">${escapeHtml(ticket.status)}</span>
          </div>
          <p class="account-ticket-topic">${escapeHtml(ticket.topic)}</p>
          <p class="account-ticket-message">${escapeHtml(ticket.message)}</p>
          <p class="account-ticket-meta">Dikirim oleh ${escapeHtml(ticket.author)} · ${escapeHtml(ticket.date)}${ticket.attachment ? ` · Lampiran: ${escapeHtml(ticket.attachment)}` : ''}</p>
          <div class="account-ticket-update-box">
            <strong>${escapeHtml(ticket.note_title)}</strong>
            <p>${escapeHtml(ticket.note_body)}</p>
          </div>
          <div class="account-ticket-footer">
            <p>${ticket.order_number ? `Pesanan ${escapeHtml(ticket.order_number)}` : 'Pertanyaan umum akun'}</p>
            <button type="button" class="account-btn account-btn-outline account-btn-sm" data-ticket-detail="${escapeHtml(ticket.id)}">Lihat detail tiket</button>
          </div>
        </article>
      `).join('');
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
      const nextNum = String(tickets.length + 1).padStart(3, '0');
      const newTicket = {
        id: `PS-CS-${nextNum}`,
        status: 'Diterima',
        topic: complaintForm.querySelector('#complaint-topic').value,
        subject: complaintForm.querySelector('#complaint-subject').value.trim(),
        message: complaintForm.querySelector('#complaint-message').value.trim(),
        order_number: complaintForm.querySelector('#complaint-order').value,
        author: customerName,
        date: formatIdDate(),
        note_title: 'Pengaduan telah dicatat',
        note_body: 'Tim layanan pelanggan akan memeriksa rincian kendalamu.',
        attachment: attachmentInput?.files?.[0]?.name || '',
      };

      tickets = [newTicket, ...tickets];
      writeStorage(complaintKey, tickets);
      renderTickets();
      complaintForm.reset();
      resetAttachment();
      showFeedback(`Tiket pengaduan ${newTicket.id} berhasil dicatat di perangkat ini.`);
    });

    function openTicketDialog(ticket) {
      if (!ticketDialog) return;
      ticketDialog.querySelector('[data-ticket-dialog-id]').textContent = ticket.id;
      ticketDialog.querySelector('[data-ticket-dialog-subject]').textContent = ticket.subject || ticket.topic;
      ticketDialog.querySelector('[data-ticket-dialog-status]').textContent = ticket.status;
      ticketDialog.querySelector('[data-ticket-dialog-topic]').textContent = `${ticket.topic}${ticket.order_number ? ` · Pesanan ${ticket.order_number}` : ''}`;
      ticketDialog.querySelector('[data-ticket-dialog-message]').textContent = ticket.message;
      ticketDialog.querySelector('[data-ticket-dialog-meta]').textContent = `Dikirim oleh ${ticket.author} · ${ticket.date}${ticket.attachment ? ` · Lampiran: ${ticket.attachment}` : ''}`;
      ticketDialog.querySelector('[data-ticket-dialog-note-title]').textContent = ticket.note_title;
      ticketDialog.querySelector('[data-ticket-dialog-note-body]').textContent = ticket.note_body;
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
      langSelect.value = savedPrefs.display_language || 'id';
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
      confirmPassword.setCustomValidity(mismatch ? 'Konfirmasi kata sandi baru belum cocok.' : '');
    };

    newPassword?.addEventListener('input', validateMatch);
    confirmPassword?.addEventListener('input', validateMatch);
    passwordForm.addEventListener('submit', event => {
      validateMatch();
      if (!passwordForm.checkValidity()) {
        event.preventDefault();
        passwordForm.reportValidity();
      }
    });
  }

  showSection(resolveSectionFromHash(), { updateHash: false, keepFeedback: true });
}
