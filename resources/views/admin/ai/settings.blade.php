@extends('admin.layout')
@section('title', 'Pengaturan AI')
@section('content')
<script type="application/json" id="ai-provider-meta">@json($providerMeta)</script>
<div class="admin-title-row">
  <div>
    <h1>Pengaturan Chatbot AI</h1>
    <p class="admin-description">Hubungkan model AI pilihan Anda untuk menjalankan Planet AI.</p>
  </div>
  <div class="admin-title-actions admin-ai-title-actions">
    <span class="admin-ai-status-pill is-{{ $activeSetting ? $activeSetting->statusTone() : 'muted' }}">
      {{ $activeSetting ? $activeSetting->statusLabel() : 'Belum aktif' }}
    </span>
    <a class="button" href="{{ route('ai.chat') }}" target="_blank" rel="noopener">Pratinjau /asisten-ai</a>
  </div>
</div>

@if(!empty($isSettingsTab))
  @include('admin.partials.settings-tabs')
@endif

@if(session('success'))
  <div class="admin-ai-toast is-success" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
  <div class="admin-ai-toast is-error" role="alert">
    @foreach($errors->all() as $error)
      <p>{{ $error }}</p>
    @endforeach
  </div>
@endif

<section class="admin-form admin-ai-unified" id="ai-provider-form" aria-label="Konfigurasi provider AI">
  <form method="post" action="{{ route('admin.ai.settings.simpan_aktifkan') }}"
        data-ai-settings-form
        data-models-url="{{ route('admin.ai.settings.models') }}"
        data-test-url="{{ route('admin.ai.settings.test') }}"
        data-save-url="{{ route('admin.ai.settings.simpan_aktifkan') }}">
    @csrf

    <div class="admin-grid admin-grid-small">
      <label>
        Provider AI
        <select name="provider" data-ai-provider required>
          @foreach ($dropdownProviders as $provider)
            <option value="{{ $provider }}" @selected($provider === $activeProvider)>{{ \App\Models\ChatbotSetting::providerLabel($provider) }}</option>
          @endforeach
        </select>
      </label>

      <label>
        API key
        <span class="admin-ai-key-wrap">
          <input type="password" name="api_key" autocomplete="new-password"
                 placeholder="{{ $selectedHasKey ? '•••••••• (sudah tersimpan di server)' : 'Tempel API key di sini' }}"
                 data-ai-api-key>
          <button type="button" class="admin-ai-key-toggle" data-ai-key-toggle aria-pressed="false" aria-label="Tampilkan API key">Tampilkan</button>
        </span>
        <small class="admin-ai-key-status" data-ai-key-status>{{ $selectedHasKey ? 'Kunci tersimpan di server — kosongkan untuk memakai kunci yang sama.' : 'Belum ada kunci tersimpan untuk provider ini.' }}</small>
      </label>

      <label>
        Model
        <select name="model" data-ai-model required>
          <option value="{{ $selectedModel }}">{{ $selectedModel }}</option>
        </select>
      </label>

      <label>
        Endpoint HTTPS
        <input type="url" name="endpoint" data-ai-endpoint value="{{ $selectedEndpoint }}" placeholder="{{ $selectedDefaultEndpoint }}">
      </label>
    </div>

    <div class="admin-ai-form-actions">
      <button type="button" class="button" data-ai-load-models>Muat Model</button>
      <button type="button" class="button" data-ai-test-connection>Uji Koneksi</button>
      <button type="submit" class="button primary" data-ai-save-activate>Simpan dan Aktifkan</button>
      <span class="admin-ai-validated-badge is-{{ ($selected && $selected->is_enabled && $selected->is_verified) ? 'ok' : 'unknown' }}" data-ai-validated-badge>
        {{ ($selected && $selected->is_enabled && $selected->is_verified) ? 'Tervalidasi' : 'Belum tervalidasi' }}
      </span>
      <span class="admin-ai-feedback" data-ai-feedback role="status" aria-live="polite"></span>
    </div>

    <details class="admin-ai-advanced">
      <summary>Pengaturan lanjutan</summary>
      <div class="admin-grid admin-grid-small">
        <label>
          Temperature
          <input type="number" name="temperature" step="0.1" min="0" max="2" value="{{ $advanced['temperature'] }}" placeholder="0.2">
        </label>
        <label>
          Max Tokens
          <input type="number" name="max_tokens" min="1" max="8192" value="{{ $advanced['max_tokens'] }}" placeholder="600">
        </label>
        <label>
          Timeout (detik)
          <input type="number" name="timeout_seconds" min="5" max="120" value="{{ $advanced['timeout_seconds'] }}" placeholder="30">
        </label>
        <label>
          Pesan fallback
          <textarea name="fallback_message" rows="2" placeholder="Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service.">{{ $advanced['fallback_message'] }}</textarea>
        </label>
      </div>
    </details>

    <p class="admin-ai-security-note">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
      API key dienkripsi di server dan tidak pernah dikirim kembali ke browser.
    </p>
  </form>
</section>

<aside class="admin-ai-preview" aria-label="Pratinjau widget chatbot">
  <h2>Pratinjau pop-up chatbot</h2>
  <p class="admin-description">Tampilan widget di pojok kanan bawah storefront dengan konfigurasi saat ini.</p>
  <div class="admin-ai-preview-widget">
    <div class="admin-ai-preview-head">
      <strong>{{ $widgetConfig['display_name'] }}</strong>
      <span>{{ $widgetConfig['is_active'] ? 'Online' : 'Sedang offline' }}</span>
    </div>
    <p class="admin-ai-preview-welcome">{{ $widgetConfig['welcome_message'] }}</p>
    <ul class="admin-ai-preview-prompts">
      @foreach($widgetConfig['quick_prompts'] as $prompt)
        <li>{{ $prompt }}</li>
      @endforeach
    </ul>
    <div class="admin-ai-preview-label">{{ $widgetConfig['popup_label'] }}</div>
  </div>
</aside>

<section class="admin-form" id="ai-widget-config">
  <div class="admin-panel-head">
    <h2>Pop-up Chatbot & Persona Asisten</h2>
  </div>
  <p class="admin-description">Tombol pop-up di pojok kanan bawah storefront membuka kotak chat mini secara langsung dan menyediakan tombol layar penuh ke halaman <code>/asisten-ai</code>.</p>

  <form method="post" action="{{ route('admin.ai.settings.widget') }}">
    @csrf
    <div class="admin-grid">
      <label>
        Nama asisten AI
        <input type="text" name="display_name" maxlength="100" required value="{{ old('display_name', $widgetConfig['display_name']) }}">
      </label>
      <label>
        Label tombol pop-up
        <input type="text" name="popup_label" maxlength="100" required value="{{ old('popup_label', $widgetConfig['popup_label']) }}">
      </label>
    </div>

    <label>
      Teks sapaan pop-up (opsional — tampil sebagai balon singkat di samping ikon)
      <input type="text" name="popup_greeting" maxlength="200" value="{{ old('popup_greeting', $widgetConfig['popup_greeting']) }}" placeholder="Butuh rekomendasi sepatu? Tanya Planet AI!">
    </label>

    <label>
      Pesan pembuka di halaman Chatbot AI
      <textarea name="welcome_message" maxlength="1000" required>{{ old('welcome_message', $widgetConfig['welcome_message']) }}</textarea>
    </label>

    <label>
      Instruksi tambahan admin (System Prompt)
      <textarea name="system_prompt" maxlength="2000" placeholder="Contoh: Utamakan menyarankan cek panduan ukuran sebelum checkout.">{{ old('system_prompt', $widgetConfig['system_prompt']) }}</textarea>
    </label>

    <label>
      Saran pertanyaan cepat (1 baris per pertanyaan, maks. 6)
      <textarea name="quick_prompts_text" maxlength="1200">{{ old('quick_prompts_text', implode("\n", $widgetConfig['quick_prompts'])) }}</textarea>
    </label>

    <label class="check">
      <input type="checkbox" name="popup_enabled" value="1" @checked(old('popup_enabled', $widgetConfig['popup_enabled']))>
      Tampilkan tombol pop-up chatbot di semua halaman storefront
    </label>

    <div class="admin-form-actions">
      <button type="submit" class="button primary">Simpan pop-up & persona</button>
    </div>
  </form>
</section>

<script>
(function () {
  var form = document.querySelector('[data-ai-settings-form]');
  if (!form) return;

  var providerSelect = form.querySelector('[data-ai-provider]');
  var keyInput = form.querySelector('[data-ai-api-key]');
  var keyToggle = form.querySelector('[data-ai-key-toggle]');
  var keyStatus = form.querySelector('[data-ai-key-status]');
  var modelSelect = form.querySelector('[data-ai-model]');
  var endpointInput = form.querySelector('[data-ai-endpoint]');
  var loadBtn = form.querySelector('[data-ai-load-models]');
  var testBtn = form.querySelector('[data-ai-test-connection]');
  var saveBtn = form.querySelector('[data-ai-save-activate]');
  var feedback = form.querySelector('[data-ai-feedback]');
  var validatedBadge = form.querySelector('[data-ai-validated-badge]');

  var metaScript = document.getElementById('ai-provider-meta');
  var providerMeta = {};
  try { providerMeta = JSON.parse(metaScript ? metaScript.textContent : '{}') || {}; } catch (e) { providerMeta = {}; }

  var discoverSeq = 0;

  // Toggle API key visibility
  keyToggle.addEventListener('click', function () {
    var hidden = keyInput.type === 'password';
    keyInput.type = hidden ? 'text' : 'password';
    keyToggle.setAttribute('aria-pressed', String(hidden));
    keyToggle.textContent = hidden ? 'Sembunyikan' : 'Tampilkan';
  });

  function csrfToken() {
    var formToken = form.querySelector('input[name="_token"]');
    if (formToken && formToken.value) return formToken.value;
    var metaTag = document.querySelector('meta[name="csrf-token"]');
    return metaTag ? metaTag.content : '';
  }

  function setFeedback(text, tone) {
    feedback.textContent = text;
    feedback.className = 'admin-ai-feedback' + (tone ? ' is-' + tone : '');
  }

  function addRefreshButton() {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'button admin-ai-refresh';
    btn.textContent = 'Muat ulang halaman';
    btn.addEventListener('click', function () { window.location.reload(); });
    feedback.appendChild(document.createTextNode(' '));
    feedback.appendChild(btn);
  }

  function setValidation(state) {
    var labels = { unknown: 'Belum tervalidasi', pending: 'Memeriksa…', ok: 'Tervalidasi', error: 'Validasi gagal' };
    validatedBadge.textContent = labels[state];
    validatedBadge.className = 'admin-ai-validated-badge is-' + state;
  }

  function fieldValue(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return el ? el.value : '';
  }

  function payload() {
    return {
      provider: providerSelect.value,
      api_key: (keyInput.value || '').trim(),
      model: modelSelect.value,
      endpoint: endpointInput.value.trim() || null,
      temperature: fieldValue('temperature') || null,
      max_tokens: fieldValue('max_tokens') || null,
      timeout_seconds: fieldValue('timeout_seconds') || null,
      fallback_message: fieldValue('fallback_message') || null,
    };
  }

  function busyAll(on) {
    [loadBtn, testBtn, saveBtn].forEach(function (b) { b.disabled = on; });
    document.documentElement.classList.toggle('admin-ai-busy', on);
  }

  function post(url, payloadObj) {
    var token = csrfToken();
    if (!token) {
      return Promise.reject({ status: 0, noToken: true });
    }
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': token,
      },
      body: JSON.stringify(payloadObj),
    }).then(function (response) {
      return response.text().then(function (text) {
        var data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
        return { status: response.status, data: data, raw: text };
      });
    });
  }

  function handleFailure(result) {
    switch (result.status) {
      case 0: setFeedback('Token keamanan tidak ditemukan. Muat ulang halaman lalu coba lagi.', 'error'); addRefreshButton(); break;
      case 401: setFeedback('Sesi Anda berakhir. Silakan login ulang ke admin.', 'error'); addRefreshButton(); break;
      case 403: setFeedback('Akses ditolak. Akun Anda tidak memiliki izin untuk pengaturan AI.', 'error'); break;
      case 419: setFeedback('Sesi telah berakhir. Muat ulang halaman untuk memperbarui token keamanan.', 'error'); addRefreshButton(); setValidation('unknown'); break;
      case 422: setFeedback((result.data && result.data.message) || 'Validasi gagal. Periksa kembali isian formulir.', 'error'); break;
      case 429: setFeedback('Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.', 'error'); break;
      default: setFeedback('Terjadi kesalahan server (' + result.status + '). Coba lagi nanti.', 'error');
    }
  }

  function setModelOptions(models, selected) {
    modelSelect.innerHTML = '';
    var seen = {};
    var list = [];
    models.forEach(function (m) { if (m && !seen[m]) { seen[m] = true; list.push(m); } });
    if (list.indexOf(selected) === -1 && selected) list.unshift(selected);
    list.forEach(function (m) {
      var option = document.createElement('option');
      option.value = m; option.textContent = m;
      option.selected = (m === selected);
      modelSelect.appendChild(option);
    });
  }

  function currentMeta() {
    return providerMeta[providerSelect.value] || { fallbackModels: [], endpoint: '', defaultEndpoint: '', model: '', hasKey: false, label: providerSelect.value };
  }

  function discoverModels(reason) {
    var meta = currentMeta();
    var token = ++discoverSeq;
    setValidation('unknown');
    busyAll(true);
    var reasonMsg = reason === 'auto' ? 'Memuat daftar model ' + meta.label + '…' : 'Memuat daftar model…';
    setFeedback(reasonMsg, 'pending');
    post(form.dataset.modelsUrl, payload()).then(function (result) {
      if (result.status !== 200 || !result.data || !Array.isArray(result.data.models)) {
        // Fallback on key rejected / empty discovery
        setModelOptions(meta.fallbackModels, meta.model);
        setFeedback((result.data && result.data.message) || 'Daftar model tidak tersedia. Memakai daftar fallback.', 'error');
        return;
      }
      setModelOptions(result.data.models, modelSelect.value || meta.model);
      setFeedback((result.data.models.length) + ' model ' + meta.label + ' dimuat.', 'success');
    }).catch(function (err) {
      setModelOptions(meta.fallbackModels, meta.model);
      setFeedback('Gagal memuat daftar model. Memakai daftar fallback.', 'error');
    }).finally(function () {
      if (token === discoverSeq) busyAll(false);
    });
  }

  providerSelect.addEventListener('change', function () {
    var meta = currentMeta();
    endpointInput.value = meta.endpoint;
    endpointInput.placeholder = meta.defaultEndpoint;
    keyStatus.textContent = meta.hasKey ? 'Kunci tersimpan di server — kosongkan untuk memakai kunci yang sama.' : 'Belum ada kunci tersimpan untuk provider ini.';
    keyInput.placeholder = meta.hasKey ? '•••••••• (sudah tersimpan di server)' : 'Tempel API key di sini';
    keyInput.value = '';
    setModelOptions([meta.model].concat(meta.fallbackModels), meta.model);
    setValidation('unknown');
    if (meta.hasKey) {
      discoverModels('auto');
    } else {
      setFeedback('Silakan isi API key untuk memuat daftar model resmi.', 'pending');
    }
  });

  modelSelect.addEventListener('change', function () { setValidation('unknown'); });
  endpointInput.addEventListener('input', function () { setValidation('unknown'); });
  keyInput.addEventListener('input', function () { setValidation('unknown'); });

  loadBtn.addEventListener('click', function () {
    discoverModels('manual');
  });

  testBtn.addEventListener('click', function () {
    busyAll(true);
    testBtn.textContent = 'Menguji…';
    setFeedback('Menguji koneksi ' + currentMeta().label + '…', 'pending');
    setValidation('pending');
    post(form.dataset.testUrl, payload()).then(function (result) {
      var ok = result.status === 200 && result.data && result.data.ok;
      if (ok) {
        setValidation('ok');
        setFeedback((result.data && result.data.message) || 'Koneksi berhasil.', 'success');
      } else {
        setValidation('error');
        if (result.status === 422 && result.data && result.data.message) setFeedback(result.data.message, 'error');
        else if (result.status >= 400) handleFailure(result);
        else setFeedback('Koneksi gagal.', 'error');
      }
    }).catch(function () { setValidation('error'); setFeedback('Gagal menguji koneksi.', 'error'); })
      .finally(function () { busyAll(false); testBtn.textContent = 'Uji Koneksi'; });
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (!providerSelect.value || !modelSelect.value) {
      setFeedback('Pilih provider dan model terlebih dahulu.', 'error');
      return;
    }
    busyAll(true);
    setFeedback('Memvalidasi & menyimpan konfigurasi…', 'pending');
    post(form.dataset.saveUrl, payload()).then(function (result) {
      if (result.status === 200 && result.data && result.data.ok) {
        setValidation('ok');
        setFeedback((result.data && result.data.message) || 'Provider berhasil disimpan dan diaktifkan.', 'success');
        keyInput.value = '';
        var pill = document.querySelector('.admin-ai-status-pill');
        if (pill) { pill.className = 'admin-ai-status-pill is-green'; pill.textContent = 'Aktif · terverifikasi'; }
        var badge = document.querySelector('.admin-ai-validated-badge');
        if (badge) { badge.className = 'admin-ai-validated-badge is-ok'; badge.textContent = 'Tervalidasi'; }
      } else if (result.status >= 400) {
        setValidation('error');
        handleFailure(result);
      } else {
        setValidation('error');
        setFeedback('Gagal menyimpan pengaturan.', 'error');
      }
    }).catch(function () {
      setValidation('error');
      setFeedback('Gagal menyimpan pengaturan. Periksa koneksi internet Anda.', 'error');
    }).finally(function () {
      busyAll(false);
    });
  });

  // Initial model options: stored model + provider fallback list from metadata
  setModelOptions([currentMeta().model].concat(currentMeta().fallbackModels), currentMeta().model);
  setFeedback('Silakan pilih provider dan isi API key untuk memulai.', 'pending');
})();
</script>
@endsection