import { createPreviewServer } from '../../scripts/preview.mjs';

// Reuses the existing Node preview server (same one `npm run preview` runs locally),
// which renders the Blade-based pages without needing PHP/Laravel running.
export default createPreviewServer();
