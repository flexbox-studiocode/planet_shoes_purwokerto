import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { normalizeProduct } from '../../resources/js/catalog.js';
import { photoColor } from '../../resources/js/components/product/ProductImageGallery.js';

test('legacy photos match a distinct color and leave group shots unassigned', () => {
  const colors = [{name: 'Biru', hex: '#1769c2'}, {name: 'Merah', hex: '#d22129'}];
  const blue = [8, 8, 204, 255];
  const red = [211, 20, 35, 255];
  const grass = [34, 110, 27, 255];
  assert.equal(photoColor([...blue, ...blue, ...grass], colors), 'Biru');
  assert.equal(photoColor([...red, ...red, ...grass], colors), 'Merah');
  assert.equal(photoColor([...blue, ...red], colors), '');
});

const root = fileURLToPath(new URL('../../', import.meta.url));

test('normalizeProduct preserves ordered storefrontImages array and falls back to single image', () => {
  const multi = normalizeProduct({
    id: 1,
    slug: 'multi-foto',
    name: 'Sepatu Multi Foto',
    price: 550000,
    storefront_image: { src: '/a.webp', thumbnail: '/a-t.webp', original: '/a.png', srcset: '' },
    storefront_images: [
      { id: 10, src: '/a.webp', thumbnail: '/a-t.webp', original: '/a.png', srcset: '', alt: 'Samping Kiri', is_primary: true },
      { id: 11, src: '/b.webp', thumbnail: '/b-t.webp', original: '/b.png', srcset: '', alt: 'Depan 3/4', is_primary: false },
    ],
  });

  assert.equal(multi.storefrontImages.length, 2);
  assert.equal(multi.storefrontImages[0].alt, 'Samping Kiri');
  assert.equal(multi.storefrontImages[0].isPrimary, true);
  assert.equal(multi.storefrontImages[1].src, '/b.webp');
  assert.equal(multi.storefrontImages[1].isPrimary, false);

  const single = normalizeProduct({
    id: 2,
    slug: 'satu-foto',
    name: 'Sepatu Satu Foto',
    price: 450000,
    storefront_image: { src: '/only.webp', thumbnail: '/only-t.webp', original: '/only.png', srcset: '' },
  });

  assert.equal(single.storefrontImages.length, 1);
  assert.equal(single.storefrontImages[0].src, '/only.webp');
  assert.equal(single.storefrontImages[0].alt, 'Sepatu Satu Foto');

  const empty = normalizeProduct({ id: 3, slug: 'tanpa-foto', name: 'Tanpa Foto', price: 300000 });
  assert.deepEqual(empty.storefrontImages, []);
});

test('multi-photo gallery component and CSS follow responsive and reduced-motion contracts', async () => {
  const [galleryJs, homeCss, sectionSixCss, pagesCss] = await Promise.all([
    readFile(path.join(root, 'resources/js/components/product/ProductImageGallery.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-six.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
  ]);

  assert.match(galleryJs, /detail-gallery-track/);
  assert.match(galleryJs, /data-gallery-prev|dataset\.galleryPrev/);
  assert.match(galleryJs, /data-gallery-next|dataset\.galleryNext/);
  assert.match(galleryJs, /data-gallery-index|dataset\.galleryIndex/);
  assert.match(galleryJs, /ArrowRight/);
  assert.match(galleryJs, /ArrowLeft/);
  assert.match(galleryJs, /pointerdown/);
  assert.match(homeCss, /\.detail-media-col\{min-width:0\}/);
  assert.match(homeCss, /\.detail-thumbnails\{[^}]*overflow-x:auto/);
  assert.match(homeCss, /\.detail-gallery-track\.is-dragging\{transition:none\}/);
  assert.match(homeCss, /@media\(prefers-reduced-motion:no-preference\)/);
  assert.doesNotMatch(homeCss, /transition\s*:\s*all\b/i);
  assert.doesNotMatch(sectionSixCss, /transition\s*:\s*all\b/i);
  assert.match(sectionSixCss, /\.detail-gallery-dots\s*\{\s*display:\s*flex;/);
  assert.match(pagesCss, /\.detail-gallery-slide img/);
});
