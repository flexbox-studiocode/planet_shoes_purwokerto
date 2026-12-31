const formatTime = new Intl.DateTimeFormat('id-ID', {
  timeZone: 'Asia/Jakarta', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
});

// A short, soft chime. Unlock audio from a user gesture for browser autoplay policies.
function chime(audio) {
  const tone = audio.createOscillator();
  const volume = audio.createGain();
  const start = audio.currentTime;
  tone.frequency.value = 880;
  volume.gain.setValueAtTime(0, start);
  volume.gain.linearRampToValueAtTime(0.12, start + 0.015);
  volume.gain.exponentialRampToValueAtTime(0.001, start + 0.38);
  tone.connect(volume).connect(audio.destination);
  tone.start(start);
  tone.stop(start + 0.4);
}

export function initNotifications() {
  const menu = document.querySelector('.admin-notifications');
  if (!menu) return;

  const key = 'admin-notifications:' + menu.dataset.user;
  const badge = menu.querySelector('.admin-notification-count');
  const list = menu.querySelector('.admin-notification-list');
  const status = menu.querySelector('[data-notice-status]');
  const readButton = menu.querySelector('[data-read]');
  const soundButton = menu.querySelector('[data-sound]');
  const toast = menu.querySelector('.admin-notification-toast');
  let items = [];
  let previous = null;
  let read = new Set();
  let sound = false;
  let audio;
  let timer;
  let loading = false;

  function loadPreferences() {
    try {
      const saved = JSON.parse(localStorage.getItem(key));
      read = new Set(saved?.read ?? []);
      sound = saved?.sound === true;
    } catch {
      // Private browsing can block storage. Keep the preferences in memory.
    }
  }

  function savePreferences() {
    try {
      localStorage.setItem(key, JSON.stringify({ read: [...read], sound }));
    } catch {
      // The menu still works for this page.
    }
  }

  function render() {
    const unread = items.filter(item => !read.has(item.id)).length;
    badge.hidden = !unread;
    badge.textContent = unread;
    menu.querySelector('summary').setAttribute('aria-label', unread ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi');
    readButton.hidden = !unread;
    soundButton.textContent = sound ? 'Bunyi aktif' : 'Bunyi mati';
    soundButton.setAttribute('aria-pressed', String(sound));
    status.textContent = items.length ? '' : 'Belum ada notifikasi.';
    list.replaceChildren(...items.map(item => {
      const link = document.createElement('a');
      link.href = item.url;
      link.classList.toggle('unread', !read.has(item.id));
      const title = document.createElement('strong');
      title.textContent = item.title;
      const detail = document.createElement('span');
      detail.textContent = item.detail;
      const time = document.createElement('small');
      time.textContent = formatTime.format(new Date(item.time)) + ' WIB';
      link.append(title, detail, time);
      link.addEventListener('click', () => {
        read.add(item.id);
        savePreferences();
      });
      return link;
    }));
  }

  async function unlockAudio() {
    if (!sound) return;
    try {
      audio ??= new AudioContext();
      await audio.resume();
    } catch {
      sound = false;
      savePreferences();
      render();
      status.textContent = 'Browser ini tidak mendukung bunyi notifikasi.';
    }
  }

  soundButton.addEventListener('click', async () => {
    sound = !sound;
    savePreferences();
    render();
    if (sound) {
      await unlockAudio();
      if (sound) chime(audio);
    }
  });
  readButton.addEventListener('click', () => {
    read = new Set(items.map(item => item.id));
    savePreferences();
    render();
    menu.querySelector('summary').focus();
  });
  menu.addEventListener('toggle', () => {
    if (menu.open) {
      toast.hidden = true;
      unlockAudio();
    }
  });
  window.addEventListener('storage', event => {
    if (event.key !== key) return;
    loadPreferences();
    render();
  });

  async function refresh() {
    if (loading || document.hidden) return;
    loading = true;
    try {
      const response = await fetch(menu.dataset.feed, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        cache: 'no-store',
      });
      if (!response.ok) throw new Error('Feed unavailable');
      const next = await response.json();
      if (previous && next.length === items.length && next.every((item, i) => item.id === items[i].id)) {
        status.textContent = items.length ? '' : 'Belum ada notifikasi.';
        return;
      }
      const incoming = previous ? next.filter(item => !previous.has(item.id) && !read.has(item.id)) : [];
      previous = new Set(next.map(item => item.id));
      items = next;
      read = new Set([...read].filter(id => previous.has(id)));
      render();
      if (!incoming.length) return;
      if (sound && audio?.state === 'running') chime(audio);
      if (!menu.open) {
        toast.textContent = incoming.length === 1 ? incoming[0].title + ' · ' + incoming[0].detail : `${incoming.length} notifikasi baru`;
        toast.hidden = false;
        clearTimeout(timer);
        timer = setTimeout(() => { toast.hidden = true; }, 5000);
      }
    } catch {
      status.textContent = 'Notifikasi belum bisa diperbarui.';
    } finally {
      loading = false;
    }
  }

  loadPreferences();
  if (sound) document.addEventListener('click', unlockAudio, { once: true, capture: true });
  refresh();
  setInterval(refresh, 20000);
  document.addEventListener('visibilitychange', refresh);
}
