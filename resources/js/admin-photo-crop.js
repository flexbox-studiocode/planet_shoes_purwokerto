// Keep the crop inside the original image, even after changing its aspect ratio.
export function cropBounds(width, height, ratio, zoom, x, y) {
  const w = Math.min(width, height * ratio) / zoom;
  const h = w / ratio;
  return { left: (width - w) * x, top: (height - h) * y, width: w, height: h };
}

export function initPhotoCropper(dialog, apply) {
  const image = dialog.querySelector('img');
  const frame = dialog.querySelector('[data-crop-frame]');
  const zoom = dialog.querySelector('[data-crop-zoom]');
  const save = dialog.querySelector('[data-crop-save]');
  const message = dialog.querySelector('[role="alert"]');
  const ratios = [...dialog.querySelectorAll('[data-crop-ratio]')];
  let current, bounds, drag, ratio, x, y;

  function draw() {
    const { naturalWidth: width, naturalHeight: height } = image;
    bounds = cropBounds(width, height, ratio, Number(zoom.value), x, y);
    frame.style.aspectRatio = String(ratio);
    frame.style.width = `min(100%, ${ratio * 320}px, ${ratio * 40}dvh)`;
    image.style.width = `${100 * width / bounds.width}%`;
    image.style.height = `${100 * height / bounds.height}%`;
    image.style.left = `-${100 * bounds.left / bounds.width}%`;
    image.style.top = `-${100 * bounds.top / bounds.height}%`;
  }

  function selectRatio(button) {
    ratio = Number(button.dataset.cropRatio) || image.naturalWidth / image.naturalHeight;
    ratios.forEach(el => el.setAttribute('aria-pressed', String(el === button)));
    draw();
  }

  function reset() {
    x = y = 0.5;
    zoom.value = '1';
    selectRatio(ratios[0]);
  }

  function move(dx, dy) {
    const clamp = value => Math.max(0, Math.min(1, value));
    const rangeX = image.naturalWidth - bounds.width;
    const rangeY = image.naturalHeight - bounds.height;
    if (rangeX > 0) x = clamp(x - dx * bounds.width / (frame.clientWidth * rangeX));
    if (rangeY > 0) y = clamp(y - dy * bounds.height / (frame.clientHeight * rangeY));
    draw();
  }

  frame.addEventListener('pointerdown', event => {
    frame.setPointerCapture(event.pointerId);
    drag = event;
  });
  frame.addEventListener('pointermove', event => {
    if (drag?.pointerId !== event.pointerId) return;
    move(event.clientX - drag.clientX, event.clientY - drag.clientY);
    drag = event;
  });
  frame.addEventListener('lostpointercapture', () => { drag = null; });
  frame.addEventListener('keydown', event => {
    const steps = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] };
    if (!steps[event.key]) return;
    event.preventDefault();
    move(...steps[event.key]);
  });
  ratios.forEach(button => button.addEventListener('click', () => selectRatio(button)));
  zoom.addEventListener('input', draw);
  dialog.querySelector('[data-crop-reset]').addEventListener('click', reset);
  dialog.querySelector('[data-crop-cancel]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('cancel', event => {
    if (save.disabled) event.preventDefault();
  });
  dialog.addEventListener('close', () => {
    image.removeAttribute('src');
    current = null;
  });
  save.addEventListener('click', async () => {
    save.disabled = true;
    message.textContent = '';
    try {
      const canvas = document.createElement('canvas');
      const scale = Math.min(1, 1800 / Math.max(bounds.width, bounds.height));
      canvas.width = Math.max(1, Math.round(bounds.width * scale));
      canvas.height = Math.max(1, Math.round(bounds.height * scale));
      canvas.getContext('2d').drawImage(image, bounds.left, bounds.top, bounds.width, bounds.height,
        0, 0, canvas.width, canvas.height);
      const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.92));
      if (blob?.type !== 'image/webp') throw new Error('Foto gagal dipotong.');
      await apply(current, new File([blob], 'foto-produk.webp', { type: blob.type }));
      dialog.close();
    } catch (error) {
      message.textContent = error.name === 'SecurityError'
        ? 'Foto ini perlu diunggah ulang sebelum dipotong.'
        : error.message || 'Foto gagal dipotong. Coba unggah ulang.';
    } finally {
      save.disabled = false;
    }
  });
  return async photo => {
    current = photo;
    message.textContent = '';
    image.src = photo.url;
    await image.decode();
    if (!current) return;
    reset();
    dialog.showModal();
  };
}
