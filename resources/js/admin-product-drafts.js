// IndexedDB keeps the actual File objects across reloads, including cropped WebP files.
export function productDraftStore(key) {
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
