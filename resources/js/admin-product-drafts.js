// IndexedDB keeps the actual File objects across reloads, including cropped WebP files.
function deviceStore(key) {
  const database = new Promise((resolve, reject) => {
    const request = indexedDB.open('planet-shoes-product-drafts', 1);
    request.onupgradeneeded = () => request.result.createObjectStore('drafts');
    request.onerror = () => reject(request.error);
    request.onsuccess = () => {
      request.result.onversionchange = () => request.result.close();
      resolve(request.result);
    };
  });
  async function transact(mode, operation) {
    const db = await database;
    return new Promise((resolve, reject) => {
      const transaction = db.transaction('drafts', mode);
      const request = operation(transaction.objectStore('drafts'));
      transaction.oncomplete = () => resolve(request.result);
      transaction.onabort = () => reject(transaction.error);
    });
  }
  return {
    load: () => transact('readonly', store => store.get(key)),
    save: draft => transact('readwrite', store => store.put(draft, key)),
    clear: () => transact('readwrite', store => store.delete(key)),
  };
}

export function draftFields(data) {
  return Object.fromEntries([...data].filter(([name, value]) =>
    typeof value === 'string' && !name.startsWith('_') && name !== 'primary_photo'
      && name !== 'remove_images[]' && !name.startsWith('photo_colors[')));
}

// Keep the browser copy for offline work, and upload only files the server lacks.
export function productDraftStore(form) {
  const key = form.dataset.draftKey;
  const url = form.dataset.draftUrl;
  const device = deviceStore(key);
  const fileKeys = new WeakMap();
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  let version = null;
  let known = new Set();
  let queue = Promise.resolve();
  let generation = 0;
  let conflict = false;

  async function request(method, body) {
    const response = await fetch(url, { method, body, headers, cache: 'no-store' });
    if (response.status === 409) conflict = true;
    if (!response.ok) throw new Error('Draft sync failed');
    return response.json();
  }

  function mapFiles(data, convert) {
    const map = entry => entry?.file ? { ...entry, file: convert(entry.file) } : entry;
    const photos = data.gallery.photos.map(photo => ({
      ...map(photo), original: map(photo.original),
    }));
    return { ...data, gallery: { ...data.gallery, photos } };
  }

  async function download(remote) {
    const downloads = new Map();
    const result = mapFiles(remote.draft, id => {
      if (!downloads.has(id)) {
        const path = remote.fileUrl.replace('0'.repeat(32), id);
        downloads.set(id, fetch(path, { headers, cache: 'no-store' }).then(async response => {
          if (!response.ok) throw new Error('Draft photo unavailable');
          const blob = await response.blob();
          const file = new File([blob], 'foto.' + blob.type.split('/')[1], { type: blob.type });
          fileKeys.set(file, id);
          return file;
        }));
      }
      return id;
    });
    const files = new Map(await Promise.all([...downloads].map(async ([id, promise]) => [id, await promise])));
    known = new Set(files.keys());
    return mapFiles(result, id => files.get(id));
  }

  async function load() {
    const local = await device.load().catch(() => null);
    let remote;
    try {
      remote = await request('GET');
      if (remote.key !== key) throw new Error('Wrong draft scope');
    } catch {
      version = local?.version ?? null;
      return local && { ...local.data, offline: true };
    }
    version = remote.version;
    if (local?.pending && local.version !== version) {
      conflict = true;
      return { ...local.data, conflict: true };
    }
    if (local?.pending) {
      await save(local.data).catch(() => {});
      return local.data;
    }
    if (!remote.draft) {
      await device.clear().catch(() => {});
      return null;
    }
    if (local?.version === version) return local.data;
    const data = await download(remote);
    await device.save({ data, version }).catch(() => {});
    return data;
  }

  function save(data) {
    const current = ++generation;
    const cached = device.save({ data, version, pending: true }).catch(() => {});
    const task = queue.then(async () => {
      if (current !== generation) return;
      if (conflict) throw new Error('Draft conflict');
      const body = new FormData();
      body.set('_token', form.elements.namedItem('_token').value);
      body.set('key', key);
      if (version) body.set('version', version);
      const files = new Set();
      const payload = mapFiles(data, file => {
        if (!fileKeys.has(file)) {
          const bytes = crypto.getRandomValues(new Uint8Array(16));
          fileKeys.set(file, Array.from(bytes, b => b.toString(16).padStart(2, '0')).join(''));
        }
        const id = fileKeys.get(file);
        files.add(id);
        if (!known.has(id)) body.set('files[' + id + ']', file);
        return id;
      });
      body.set('payload', JSON.stringify(payload));
      const remote = await request('POST', body);
      version = remote.version;
      known = files;
      if (current === generation) await device.save({ data, version }).catch(() => {});
    });
    queue = task.catch(() => {});
    return Promise.all([cached, task]);
  }

  async function clear() {
    generation++;
    await queue;
    if (conflict) throw new Error('Draft conflict');
    if (version) {
      const body = new FormData();
      body.set('_token', form.elements.namedItem('_token').value);
      body.set('key', key);
      body.set('version', version);
      await request('DELETE', body);
    }
    version = null;
    known.clear();
    await device.clear().catch(() => {});
  }
  return {
    load, save, clear,
    get conflict() { return conflict; },
    get version() { return version; },
    get pending() { return queue; },
    forget: () => device.clear(),
  };
}
