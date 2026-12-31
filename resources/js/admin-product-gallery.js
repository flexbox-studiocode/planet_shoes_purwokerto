import { initPhotoCropper } from './admin-photo-crop.js';

const maxSize = 2 * 1024 * 1024;

async function preparePhoto(file) {
  const url = URL.createObjectURL(file);
  try {
    const image = new Image();
    image.src = url;
    await image.decode();
    if (file.size <= maxSize) return file;
    const canvas = document.createElement('canvas');
    const scale = Math.min(1, 1800 / Math.max(image.naturalWidth, image.naturalHeight));
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    for (const quality of [0.9, 0.78, 0.65]) {
      const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', quality));
      if (blob?.type === 'image/webp' && blob.size <= maxSize) {
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', { type: blob.type });
      }
    }
    throw new Error('Ukuran foto terlalu besar');
  } finally {
    URL.revokeObjectURL(url);
  }
}

async function fingerprint(file) {
  if (!globalThis.crypto?.subtle) return [file.name, file.size, file.lastModified].join(':');
  const hash = await crypto.subtle.digest('SHA-256', await file.arrayBuffer());
  return Array.from(new Uint8Array(hash), byte => byte.toString(16).padStart(2, '0')).join('');
}

export function initProductGallery(editor, showPreview, syncChanges, attachColor) {
  const gallery = editor.querySelector('[data-gallery]');
  if (!gallery) return;
  const upload = gallery.querySelector('[data-product-images]');
  const slot = gallery.querySelector('[data-upload-slot]');
  const fields = gallery.querySelector('[data-gallery-fields]');
  const message = gallery.querySelector('[data-image-feedback]');
  const count = gallery.querySelector('[data-photo-count]');
  const save = editor.querySelector('[data-save-product]');
  const photos = [...gallery.querySelectorAll('[data-saved-photo]')].map(figure => ({
    id: figure.dataset.savedPhoto,
    hash: figure.dataset.hash,
    color: figure.dataset.color || '',
    url: figure.querySelector('img').src,
    alt: figure.querySelector('img').alt,
    figure,
  }));
  const removed = new Set();
  const savedPhotos = new Map(photos.map(photo => [photo.id, { ...photo, figure: null }]));
  let main = photos.find(photo => photo.figure.dataset.main === 'yes') || photos[0];
  let busy = false;
  const openCrop = initPhotoCropper(gallery.querySelector('.seller-crop'), async (photo, file) => {
    if (!file) {
      if (!photo.original) return;
      URL.revokeObjectURL(photo.url);
      Object.assign(photo, photo.original);
      removed.delete(photo.id);
      delete photo.original;
      render();
      message.textContent = 'Foto utuh dipulihkan.';
      return;
    }
    const prepared = await preparePhoto(file);
    const savedHash = await fingerprint(prepared);
    if (photos.some(other => other !== photo && (other.savedHash || other.hash) === savedHash)) {
      throw new Error('Foto ini sudah ada di galeri.');
    }
    const url = URL.createObjectURL(prepared);
    if (!photo.original) {
      photo.original = { id: photo.id, file: photo.file, savedHash: photo.savedHash, url: photo.url };
    } else {
      URL.revokeObjectURL(photo.url);
    }
    if (photo.id) removed.add(photo.id);
    Object.assign(photo, { id: null, file: prepared, savedHash, url });
    render();
    message.textContent = 'Foto dipotong. Simpan produk untuk menerapkan perubahan.';
  });
  const variantColors = () => [...new Set([...editor.querySelectorAll('[data-variant-color], [data-initial-variants] input[name$="[color]"]')]
    .map(el => (el.dataset.variantColor ?? el.value).trim()).filter(Boolean))];
  const addField = (name, value) => {
    const field = document.createElement('input');
    field.type = 'hidden';
    field.name = name;
    field.value = value;
    field.setAttribute('form', 'product-form');
    fields.append(field);
  };
  const render = () => {
    const transfer = new DataTransfer();
    fields.replaceChildren();
    for (const id of removed) addField('remove_images[]', id);
    photos.forEach((photo, index) => {
      const active = main === photo;
      if (photo.file) transfer.items.add(photo.file);
      const key = photo.id ? 'saved:' + photo.id : 'new:' + (transfer.files.length - 1);
      if (active) addField('primary_photo', key);
      const figure = photo.figure || document.createElement('figure');
      photo.figure = figure;
      figure.dataset.main = active ? 'yes' : 'no';
      const image = document.createElement('img');
      image.src = photo.url;
      image.alt = photo.alt || 'Foto produk ' + (index + 1);
      const caption = document.createElement('figcaption');
      const crop = document.createElement('button');
      crop.type = 'button';
      crop.className = 'seller-photo-crop';
      crop.textContent = 'Potong foto';
      crop.disabled = busy;
      crop.setAttribute('aria-label', 'Potong foto ' + (index + 1));
      crop.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        save.disabled = upload.disabled = true;
        try {
          await openCrop(photo);
        } catch {
          message.textContent = 'Foto tidak dapat dibuka. Coba unggah ulang.';
        } finally {
          busy = false;
          save.disabled = upload.disabled = false;
        }
      });
      const choose = document.createElement('button');
      choose.type = 'button';
      choose.textContent = active ? 'Foto utama' : 'Jadikan utama';
      choose.disabled = active || busy;
      choose.setAttribute('aria-label', active ? 'Foto utama' : 'Jadikan foto ' + (index + 1) + ' sebagai utama');
      choose.addEventListener('click', () => {
        main = photo;
        render();
        message.textContent = 'Foto utama dipilih. Simpan produk untuk menerapkan.';
      });
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'seller-photo-remove';
      remove.disabled = busy;
      remove.textContent = '×';
      remove.setAttribute('aria-label', 'Hapus foto ' + (index + 1));
      remove.addEventListener('click', () => {
        photos.splice(index, 1);
        figure.remove();
        if (photo.id) removed.add(photo.id);
        else URL.revokeObjectURL(photo.url);
        if (photo.original?.file) URL.revokeObjectURL(photo.original.url);
        if (main === photo) main = photos[0];
        render();
        message.textContent = photo.id ? 'Foto dihapus saat produk disimpan.' : '';
      });
      const color = document.createElement('input');
      color.name = 'photo_colors[' + key + ']';
      color.value = photo.color || '';
      color.setAttribute('form', 'product-form');
      color.setAttribute('aria-label', 'Warna foto ' + (index + 1));
      color.addEventListener('input', () => { photo.color = color.value; });
      caption.append(choose, crop, color);
      attachColor(color, variantColors);
      figure.replaceChildren(image, caption, remove);
      slot.before(figure);
    });
    upload.files = transfer.files;
    slot.hidden = photos.length >= 9;
    count.textContent = photos.length + ' / 9';
    showPreview(main?.url);
    syncChanges(true);
  };
  upload.addEventListener('change', async () => {
    const files = [...upload.files];
    busy = true;
    upload.disabled = true;
    save.disabled = true;
    message.textContent = 'Menyiapkan foto…';
    render();
    const skipped = [];
    let resized = 0;
    try {
      for (const file of files) {
        if (photos.length >= 9) {
          skipped.push('Maksimal 9 foto.');
          break;
        }
        if (!/\.(jpe?g|png|webp)$/i.test(file.name) || (file.type && !/^image\/(jpeg|png|webp)$/.test(file.type))) {
          skipped.push(file.name + ' bukan JPG, PNG, atau WebP.');
          continue;
        }
        try {
          const hash = await fingerprint(file);
          if (photos.some(photo => photo.hash === hash)) {
            skipped.push(file.name + ' sudah dipilih.');
            continue;
          }
          const prepared = await preparePhoto(file);
          const savedHash = prepared === file ? hash : await fingerprint(prepared);
          if (photos.some(photo => (photo.savedHash || photo.hash) === savedHash)) {
            skipped.push(file.name + ' sudah ada di galeri.');
            continue;
          }
          if (prepared !== file) resized++;
          const photo = { file: prepared, hash, savedHash, url: URL.createObjectURL(prepared) };
          photos.push(photo);
          main ??= photo;
        } catch {
          skipped.push(file.name + ' tidak dapat diproses.');
        }
      }
    } finally {
      busy = false;
      upload.disabled = false;
      save.disabled = false;
      render();
      message.textContent = [resized ? resized + ' foto diperkecil.' : '', ...skipped].filter(Boolean).join(' ');
    }
  });
  editor.querySelector('#product-form').addEventListener('submit', event => {
    if (busy || gallery.querySelector('dialog[open]')) event.preventDefault();
  });
  window.addEventListener('pagehide', event => {
    if (!event.persisted) photos.filter(photo => photo.file).forEach(photo => {
      URL.revokeObjectURL(photo.url);
      if (photo.original?.file) URL.revokeObjectURL(photo.original.url);
    });
  });
  render();
  return {
    snapshot() {
      const serialize = ({ id, file, hash, savedHash }) => ({ id, file, hash, savedHash });
      return {
        main: photos.indexOf(main),
        photos: photos.map(photo => ({
          ...serialize(photo),
          color: photo.color,
          original: photo.original && serialize(photo.original),
        })),
      };
    },
    restore(draft) {
      const hydrate = photo => {
        if (photo.file) return { ...photo, url: URL.createObjectURL(photo.file) };
        return { ...savedPhotos.get(photo.id), ...photo };
      };
      photos.forEach(photo => photo.figure.remove());
      photos.length = 0;
      removed.clear();
      for (const id of savedPhotos.keys()) removed.add(id);
      for (const entry of draft.photos) {
        const photo = hydrate(entry);
        if (entry.original) photo.original = hydrate(entry.original);
        if (photo.id) removed.delete(photo.id);
        photos.push(photo);
      }
      main = photos[draft.main];
      render();
    },
  };
}
