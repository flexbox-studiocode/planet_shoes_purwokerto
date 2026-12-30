// Managed brand logos (CMS upload) bridged into the storefront.
//
// The server renders `<script id="brand-logo-data" type="application/json">`
// with a { brandName: logoUrl } map of brands that have an uploaded logo.
// Brands without a logo are absent and the caller falls back to its static
// artwork / two-letter initials.
export function readBrandLogoMap() {
  const el = document.getElementById('brand-logo-data');
  if (!el) return {};
  try {
    const parsed = JSON.parse(el.textContent || '{}');
    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch {
    return {};
  }
}

/**
 * Read active brands bridged from the database for the header brand menu.
 * Returns an empty array when absent (e.g. static preview without DB).
 */
export function readBrandMenuData() {
  const el = document.getElementById('brand-menu-data');
  if (!el) return [];
  try {
    const parsed = JSON.parse(el.textContent || '[]');
    return Array.isArray(parsed) ? parsed.filter(item => item && typeof item.name === 'string' && item.name.trim() !== '') : [];
  } catch {
    return [];
  }
}

/**
 * Build the storefront brand list: [name, logoRef] pairs.
 * A managed logo (absolute /storage URL) takes precedence over the static
 * manifest file for the same brand, so an admin upload replaces the bundled
 * artwork without a deploy.
 */
export function buildBrandList(brandNames, additionalBrandLogos, logoMap = readBrandLogoMap()) {
  const managed = logoMap && typeof logoMap === 'object' ? logoMap : {};
  const names = new Set([...brandNames]);
  const list = [];

  for (const name of names) {
    const logo = managed[name] || additionalBrandLogos[name] || null;
    list.push([name, logo]);
  }

  return list;
}

/** True when the logo reference is a CMS-managed absolute URL. */
export function isManagedLogo(logo) {
  return typeof logo === 'string' && (logo.startsWith('/storage/') || logo.startsWith('http'));
}

/** Two-letter initials fallback used when no logo exists. */
export function brandInitials(name) {
  const words = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (words.length >= 2) return (words[0][0] + words[1][0]).toUpperCase();
  return String(name || '').replace(/[^a-z0-9]/gi, '').slice(0, 2).toUpperCase() || 'PS';
}
