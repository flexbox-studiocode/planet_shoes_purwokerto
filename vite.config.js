import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

const productCatalogPreviewEnabled = ['1', 'true', 'yes', 'on'].includes(
  String(process.env.PRODUCT_CATALOG_PREVIEW_ENABLED || process.env.VITE_PRODUCT_CATALOG_PREVIEW_ENABLED || '').trim().toLowerCase(),
);

export default defineConfig({
  plugins: [
    laravel({ input: ['resources/css/app.css', 'resources/js/app.js'], refresh: true }),
    tailwindcss(),
  ],
  define: {
    __PRODUCT_CATALOG_PREVIEW_ENABLED__: JSON.stringify(productCatalogPreviewEnabled),
  },
  build: {
    target: 'es2022',
    minify: 'esbuild',
    cssMinify: true,
    sourcemap: false,
  },
});
