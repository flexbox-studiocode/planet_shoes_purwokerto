import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const metadataPath = fileURLToPath(new URL('../resources/seo/metadata.json', import.meta.url));
export const seoMetadata = JSON.parse(readFileSync(metadataPath, 'utf8'));

const categoryByValue = new Map(
  seoMetadata.categoryGroups.flatMap(group => group.categories).map(cat => [cat.value, cat]),
);
const validBrands = new Set(seoMetadata.brands);

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function escapeXml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&apos;');
}

function isLocalOrPrivateHost(host) {
  const bare = host.replace(/^\[|\]$/g, '').toLowerCase();
  if (['localhost', '127.0.0.1', '::1', '0.0.0.0'].includes(bare)) return true;
  if (!bare.includes('.') || ['.localhost', '.local', '.test', '.invalid', '.vercel.app', '.netlify.app', '.onrender.com', '.pages.dev'].some(suffix => bare.endsWith(suffix))) return true;
  if (/^(\d{1,3}\.){3}\d{1,3}$/.test(bare)) {
    return true;
  }
  return false;
}

export function resolveSiteUrl(candidate = process.env.SEO_CANONICAL_URL || process.env.APP_URL || '') {
  const raw = String(candidate || '').trim();
  if (!raw) return null;
  try {
    const parsed = new URL(raw);
    if (parsed.protocol !== 'https:' || !parsed.hostname || parsed.port || parsed.username || parsed.password || parsed.pathname !== '/' || parsed.search || parsed.hash) return null;
    if (isLocalOrPrivateHost(parsed.hostname)) return null;
    return `${parsed.protocol}//${parsed.host}`;
  } catch {
    return null;
  }
}

export function isSiteIndexable(options = {}) {
  const siteUrl = resolveSiteUrl(options.canonicalUrl);
  if (!siteUrl || (options.appEnv ?? process.env.APP_ENV ?? 'local') !== 'production') return false;
  if (typeof options.indexable === 'boolean') return options.indexable;
  const envFlag = process.env.SEO_INDEXABLE;
  if (envFlag !== undefined && envFlag !== '') {
    return ['1', 'true', 'yes', 'on'].includes(envFlag.trim().toLowerCase());
  }
  return true;
}

function catalogBreadcrumbs(categoryMeta) {
  const items = [
    { name: 'Beranda', path: '/' },
    { name: 'Katalog', path: '/katalog' },
  ];
  if (categoryMeta) {
    items.push({ name: categoryMeta.label, path: '/katalog?category=' + encodeURIComponent(categoryMeta.value) });
  }
  return items;
}

function defaultBreadcrumbs(page, pageMeta) {
  const labels = {
    categories: 'Kategori',
    brands: 'Brand',
    catalog: 'Katalog',
    branches: 'Cabang',
    about: 'Tentang Kami',
    certificate: 'Sertifikat & Penghargaan',
    contact: 'Kontak',
    'ai.chat': 'Planet AI',
    sizeguide: 'Panduan Ukuran',
    'policies.privacy': 'Kebijakan Privasi',
    'policies.terms': 'Syarat dan Ketentuan',
    'policies.returns': 'Kebijakan Retur dan Refund',
    'policies.shipping': 'Kebijakan Pengiriman',
    'policies.cookies': 'Kebijakan Cookie',
    'policies.warranty': 'Kebijakan Garansi',
    events: 'Event',
    event: 'Sunday 5K Run',
  };
  if (!labels[page]) return [];
  if (page === 'event') {
    return [
      { name: 'Beranda', path: '/' },
      { name: 'Event', path: '/kegiatan' },
      { name: labels[page], path: pageMeta.path || '/kegiatan/sunday-5k-run' },
    ];
  }
  return [
    { name: 'Beranda', path: '/' },
    { name: labels[page], path: pageMeta.path || '/' },
  ];
}

function resolveCatalog(searchParams, pageMeta) {
  const allowedKeys = new Set(['category', 'brand', 'q', 'size', 'minimum', 'maximum', 'sort', 'page']);
  const rawCategory = (searchParams.get('category') || '').trim();
  const rawBrand = (searchParams.get('brand') || '').trim();
  const rawSearch = (searchParams.get('q') || '').trim();
  const rawSize = (searchParams.get('size') || '').trim();
  const rawMin = (searchParams.get('minimum') || '').trim();
  const rawMax = (searchParams.get('maximum') || '').trim();
  const rawSort = (searchParams.get('sort') || '').trim();
  const rawPage = (searchParams.get('page') || '').trim();
  const invalidPage = Boolean(rawPage && !/^[1-9][0-9]*$/.test(rawPage));
  const pageNumber = rawPage && !invalidPage ? Number(rawPage) : 1;

  let hasUnknownParam = false;
  for (const [key, value] of searchParams.entries()) {
    if (!allowedKeys.has(key) && value !== '') {
      hasUnknownParam = true;
      break;
    }
  }

  const categoryMeta = rawCategory ? categoryByValue.get(rawCategory) || null : null;
  const validBrand = rawBrand && validBrands.has(rawBrand) ? rawBrand : null;
  const invalidCategory = Boolean(rawCategory && !categoryMeta);
  const invalidBrand = Boolean(rawBrand && !validBrand);
  const hasFacetParams = Boolean(rawSearch || rawSize || rawMin || rawMax || (rawSort && rawSort !== 'featured'));

  if (hasUnknownParam || invalidCategory || invalidBrand || hasFacetParams || invalidPage) {
    let canonicalPath = '/katalog';
    if (categoryMeta && !validBrand && !rawSearch) {
      canonicalPath = '/katalog?category=' + encodeURIComponent(categoryMeta.value);
    } else if (validBrand && !categoryMeta && !rawSearch) {
      canonicalPath = validBrand === 'Adidas' ? '/brand' : '/brand?brand=' + encodeURIComponent(validBrand);
    }

    let { title, description } = pageMeta;
    if (rawSearch) {
      title = `Pencarian: ${rawSearch} — Katalog Planet Shoes Purwokerto`;
      description = `Hasil pencarian "${rawSearch}" pada katalog sepatu dan perlengkapan olahraga Planet Shoes Purwokerto.`;
    } else if (categoryMeta) {
      title = categoryMeta.title;
      description = categoryMeta.description;
    }

    return { title, description, robots: 'noindex, follow', canonicalPath, breadcrumbs: catalogBreadcrumbs(categoryMeta) };
  }

  if (validBrand && !categoryMeta) {
    return {
      title: `${validBrand} — Katalog Produk | Planet Shoes Purwokerto`,
      description: `Telusuri koleksi ${validBrand} di katalog Planet Shoes Purwokerto & Purbalingga.`,
      robots: 'noindex, follow',
      canonicalPath: validBrand === 'Adidas' ? '/brand' : '/brand?brand=' + encodeURIComponent(validBrand),
      breadcrumbs: [
        { name: 'Beranda', path: '/' },
        { name: 'Katalog', path: '/katalog' },
        { name: validBrand, path: '/katalog?brand=' + encodeURIComponent(validBrand) },
      ],
    };
  }

  if (validBrand && categoryMeta) {
    return {
      title: `${validBrand} · ${categoryMeta.label} — Planet Shoes Purwokerto`,
      description: `Koleksi ${categoryMeta.label} dari brand ${validBrand} di Planet Shoes Purwokerto & Purbalingga.`,
      robots: 'noindex, follow',
      canonicalPath: '/katalog?category=' + encodeURIComponent(categoryMeta.value),
      breadcrumbs: catalogBreadcrumbs(categoryMeta),
    };
  }

  const basePath = categoryMeta ? '/katalog?category=' + encodeURIComponent(categoryMeta.value) : '/katalog';
  const pagePath = pageNumber > 1 ? `${basePath}${categoryMeta ? '&page=' : '?page='}${pageNumber}` : basePath;
  const isDuplicatePageOne = rawPage === '1';

  if (categoryMeta) {
    return {
      title: pageNumber > 1 ? `Halaman ${pageNumber} — ${categoryMeta.title}` : categoryMeta.title,
      description: categoryMeta.description,
      robots: isDuplicatePageOne ? 'noindex, follow' : 'index, follow, max-image-preview:large',
      canonicalPath: pagePath,
      breadcrumbs: catalogBreadcrumbs(categoryMeta),
    };
  }

  return {
    title: pageNumber > 1 ? `Halaman ${pageNumber} — ${pageMeta.title}` : pageMeta.title,
    description: pageMeta.description,
    robots: isDuplicatePageOne ? 'noindex, follow' : (pageMeta.robots || 'index, follow, max-image-preview:large'),
    canonicalPath: pagePath,
    breadcrumbs: catalogBreadcrumbs(null),
  };
}

function resolveBrands(searchParams, pageMeta) {
  const rawBrand = (searchParams.get('brand') || '').trim();
  let hasOtherParams = false;
  for (const [key, value] of searchParams.entries()) {
    if (key !== 'brand' && value !== '') {
      hasOtherParams = true;
      break;
    }
  }

  if (!rawBrand && !hasOtherParams) {
    return {
      title: pageMeta.title,
      description: pageMeta.description,
      robots: pageMeta.robots || 'index, follow, max-image-preview:large',
      canonicalPath: '/brand',
      breadcrumbs: defaultBreadcrumbs('brands', pageMeta),
    };
  }

  if (!rawBrand || !validBrands.has(rawBrand) || hasOtherParams) {
    return {
      title: pageMeta.title,
      description: pageMeta.description,
      robots: 'noindex, follow',
      canonicalPath: '/brand',
      breadcrumbs: defaultBreadcrumbs('brands', pageMeta),
    };
  }

  const canonicalPath = rawBrand === 'Adidas' ? '/brand' : '/brand?brand=' + encodeURIComponent(rawBrand);
  return {
    title: `${rawBrand} Purwokerto & Purbalingga — Koleksi Sepatu & Olahraga | Planet Shoes`,
    description: `Temukan koleksi ${rawBrand} original di Planet Shoes Purwokerto & Purbalingga. Cek harga, pilihan ukuran EU, dan ketersediaan stok.`,
    robots: 'index, follow, max-image-preview:large',
    canonicalPath,
    breadcrumbs: [
      { name: 'Beranda', path: '/' },
      { name: 'Brand', path: '/brand' },
      { name: rawBrand, path: canonicalPath },
    ],
  };
}

function buildBranchSchema(branchId, siteUrl, orgId) {
  const branch = seoMetadata.branches.find(item => item.id === branchId) || seoMetadata.branches[0];
  const prefix = `SEO_BRANCH_${branchId.toUpperCase()}_`;
  const street = process.env[prefix + 'STREET'] || '';
  const postal = process.env[prefix + 'POSTAL'] || '';
  const lat = process.env[prefix + 'LAT'] || '';
  const lng = process.env[prefix + 'LNG'] || '';
  const hours = process.env[prefix + 'HOURS'] || '';
  const mapsOverride = process.env[prefix + 'MAPS_URL'] || '';

  const address = {
    '@type': 'PostalAddress',
    addressLocality: branch.locality,
    addressRegion: branch.region,
    addressCountry: branch.country,
  };
  if (street) address.streetAddress = street;
  if (postal) address.postalCode = postal;

  const schema = {
    '@type': 'SportingGoodsStore',
    name: branch.name,
    address,
    areaServed: branch.areaServed,
    hasMap: mapsOverride || branch.mapsUrl,
    sameAs: branch.instagram ? [branch.instagram] : [],
  };

  if (siteUrl) {
    schema['@id'] = `${siteUrl}/cabang#${branchId}`;
    schema.url = `${siteUrl}/cabang#${branchId}`;
    schema.image = `${siteUrl}/assets/04d1f2180453be51.png`;
    schema.parentOrganization = { '@id': orgId };
  }
  if (branch.telephone) schema.telephone = branch.telephone;
  if (lat !== '' && lng !== '' && Number.isFinite(Number(lat)) && Number.isFinite(Number(lng))) {
    schema.geo = { '@type': 'GeoCoordinates', latitude: Number(lat), longitude: Number(lng) };
  }
  if (hours) schema.openingHours = hours;
  return schema;
}

function buildSchemas(page, siteUrl, canonicalUrl, title, description, breadcrumbItems) {
  const site = seoMetadata.site;
  const orgId = (siteUrl || '') + '/#organization';
  const websiteId = (siteUrl || '') + '/#website';
  const graph = [];

  if (page === 'home') {
    const org = {
      '@type': 'Organization',
      '@id': orgId,
      name: site.name,
      legalName: site.legalName,
      sameAs: site.sameAs,
      contactPoint: [{
        '@type': 'ContactPoint',
        contactType: 'customer service',
        telephone: site.telephone,
        availableLanguage: ['Indonesian', 'English'],
        url: site.whatsappUrl,
      }],
    };
    if (siteUrl) {
      org.url = siteUrl + '/';
      org.logo = { '@type': 'ImageObject', url: siteUrl + site.logoPath };
    }
    graph.push(org);

    const website = {
      '@type': 'WebSite',
      '@id': websiteId,
      name: site.legalName,
      inLanguage: 'id-ID',
      publisher: { '@id': orgId },
    };
    if (siteUrl) {
      website.url = siteUrl + '/';
      website.potentialAction = {
        '@type': 'SearchAction',
        target: { '@type': 'EntryPoint', urlTemplate: siteUrl + '/katalog?q={search_term_string}' },
        'query-input': 'required name=search_term_string',
      };
    }
    graph.push(website);
    graph.push(buildBranchSchema('purwokerto', siteUrl, orgId));
  }

  if (page === 'branches') {
    graph.push(buildBranchSchema('purwokerto', siteUrl, orgId));
    graph.push(buildBranchSchema('purbalingga', siteUrl, orgId));
  }

  if (page === 'about') {
    graph.push({
      '@type': 'AboutPage',
      name: title,
      description,
      inLanguage: 'id-ID',
      ...(canonicalUrl ? { url: canonicalUrl } : {}),
    });
    graph.push({
      '@type': 'FAQPage',
      mainEntity: seoMetadata.faqs.map(faq => ({
        '@type': 'Question',
        name: faq.question,
        acceptedAnswer: { '@type': 'Answer', text: faq.answer },
      })),
    });
  }

  if (page === 'categories') {
    let pos = 1;
    const itemListElement = seoMetadata.categoryGroups.flatMap(group =>
      group.categories.map(cat => ({
        '@type': 'ListItem',
        position: pos++,
        name: cat.label,
        ...(siteUrl ? { url: siteUrl + '/katalog?category=' + encodeURIComponent(cat.value) } : {}),
      })),
    );
    graph.push({
      '@type': 'CollectionPage',
      name: title,
      description,
      inLanguage: 'id-ID',
      ...(canonicalUrl ? { url: canonicalUrl } : {}),
      mainEntity: { '@type': 'ItemList', numberOfItems: itemListElement.length, itemListElement },
    });
  }

  if (page === 'brands' || page === 'catalog' || page === 'events') {
    graph.push({
      '@type': 'CollectionPage',
      name: title,
      description,
      inLanguage: 'id-ID',
      ...(canonicalUrl ? { url: canonicalUrl } : {}),
    });
  }

  if (page === 'contact') {
    graph.push({
      '@type': 'ContactPage',
      name: title,
      description,
      inLanguage: 'id-ID',
      ...(canonicalUrl ? { url: canonicalUrl } : {}),
    });
  }

  if (page === 'sizeguide' || page === 'certificate' || page === 'ai.chat' || page.startsWith('policies.')) {
    graph.push({
      '@type': 'WebPage',
      name: title,
      description,
      inLanguage: 'id-ID',
      ...(canonicalUrl ? { url: canonicalUrl } : {}),
    });
  }

  if (page === 'event') {
    graph.push({
      '@type': 'WebPage',
      name: title,
      description,
      inLanguage: 'id-ID',
      ...(canonicalUrl ? { url: canonicalUrl } : {}),
    });
  }

  if (breadcrumbItems.length >= 2 && siteUrl) {
    graph.push({
      '@type': 'BreadcrumbList',
      itemListElement: breadcrumbItems.map((item, index) => ({
        '@type': 'ListItem',
        position: index + 1,
        name: item.name,
        item: siteUrl + item.path,
      })),
    });
  }

  return graph.length ? [{ '@context': 'https://schema.org', '@graph': graph }] : [];
}

export function resolvePageSeo(page, searchParams = new URLSearchParams(), options = {}) {
  const pageMeta = seoMetadata.pages[page] || seoMetadata.pages.home;
  let { title, description } = pageMeta;
  let robots = pageMeta.robots || 'index, follow, max-image-preview:large';
  let canonicalPath = pageMeta.path || '/';
  const ogType = pageMeta.ogType || 'website';
  let breadcrumbItems = defaultBreadcrumbs(page, pageMeta);

  if (page === 'catalog') {
    ({ title, description, robots, canonicalPath, breadcrumbs: breadcrumbItems } = resolveCatalog(searchParams, pageMeta));
  } else if (page === 'brands') {
    ({ title, description, robots, canonicalPath, breadcrumbs: breadcrumbItems } = resolveBrands(searchParams, pageMeta));
  }

  const indexableSite = isSiteIndexable(options);
  if (!indexableSite) robots = 'noindex, nofollow';

  const siteUrl = indexableSite ? resolveSiteUrl(options.canonicalUrl) : null;
  const canonicalUrl = siteUrl ? siteUrl + canonicalPath : null;
  const ogImageUrl = (siteUrl || '') + seoMetadata.site.ogImagePath;
  const indexable = !robots.includes('noindex');
  const schemas = indexable ? buildSchemas(page, siteUrl, canonicalUrl, title, description, breadcrumbItems) : [];

  const gsc = options.googleVerification ?? process.env.SEO_GSC_VERIFICATION ?? '';
  const bing = options.bingVerification ?? process.env.SEO_BING_VERIFICATION ?? '';
  const ga4 = (options.ga4Id ?? process.env.SEO_GA4_MEASUREMENT_ID ?? '').trim();

  const lines = [
    `<title>${escapeHtml(title)}</title>`,
    `<meta name="description" content="${escapeHtml(description)}">`,
    `<meta name="robots" content="${escapeHtml(robots)}">`,
  ];
  if (gsc) lines.push(`<meta name="google-site-verification" content="${escapeHtml(gsc)}">`);
  if (bing) lines.push(`<meta name="msvalidate.01" content="${escapeHtml(bing)}">`);
  if (canonicalUrl) lines.push(`<link rel="canonical" href="${escapeHtml(canonicalUrl)}">`);

  lines.push(
    `<meta property="og:type" content="${escapeHtml(ogType)}">`,
    `<meta property="og:locale" content="${escapeHtml(seoMetadata.site.locale)}">`,
    `<meta property="og:site_name" content="${escapeHtml(seoMetadata.site.name)}">`,
    `<meta property="og:title" content="${escapeHtml(title)}">`,
    `<meta property="og:description" content="${escapeHtml(description)}">`,
  );
  if (canonicalUrl) lines.push(`<meta property="og:url" content="${escapeHtml(canonicalUrl)}">`);
  lines.push(
    `<meta property="og:image" content="${escapeHtml(ogImageUrl)}">`,
    `<meta property="og:image:width" content="${seoMetadata.site.ogImageWidth}">`,
    `<meta property="og:image:height" content="${seoMetadata.site.ogImageHeight}">`,
    `<meta property="og:image:alt" content="${escapeHtml(seoMetadata.site.ogImageAlt)}">`,
    '<meta name="twitter:card" content="summary_large_image">',
    `<meta name="twitter:title" content="${escapeHtml(title)}">`,
    `<meta name="twitter:description" content="${escapeHtml(description)}">`,
    `<meta name="twitter:image" content="${escapeHtml(ogImageUrl)}">`,
  );

  if (page === 'home') {
    lines.push(
      '<link rel="preload" as="image" href="/assets/6f5515a5e2a7de21.webp" imagesrcset="/assets/6f5515a5e2a7de21-1280.webp 1280w, /assets/6f5515a5e2a7de21.webp 1920w" imagesizes="100vw" media="(min-width: 651px)" fetchpriority="high">',
      '<link rel="preload" as="image" href="/assets/3a00c57e38c5087c.webp" media="(max-width: 650px)" fetchpriority="high">',
    );
  }

  if (ga4 && /^G-[A-Z0-9]+$/.test(ga4) && indexableSite && indexable) {
    lines.push(`<meta name="planet-shoes-ga4" content="${escapeHtml(ga4)}">`);
  }

  for (const schema of schemas) {
    const json = JSON.stringify(schema).replaceAll('<', '\\u003C').replaceAll('>', '\\u003E').replaceAll('&', '\\u0026');
    lines.push(`<script type="application/ld+json">${json}</script>`);
  }

  return {
    page,
    title,
    description,
    robots,
    indexable,
    canonicalPath,
    canonicalUrl,
    ogType,
    schemas,
    headHtml: lines.join('\n'),
  };
}

export function buildRobotsTxt(options = {}) {
  if (!isSiteIndexable(options)) {
    return 'User-agent: *\nDisallow: /\n';
  }
  const siteUrl = resolveSiteUrl(options.canonicalUrl);
  return [
    'User-agent: *',
    'Allow: /',
    'Disallow: /admin',
    'Allow: /admin/login',
    'Disallow: /api/',
    'Disallow: /up',
    '',
    `Sitemap: ${siteUrl}/sitemap.xml`,
    '',
  ].join('\n');
}

export function buildSitemapXml(options = {}) {
  const siteUrl = resolveSiteUrl(options.canonicalUrl);
  const indexable = isSiteIndexable(options);
  if (!indexable || !siteUrl) {
    return {
      indexable: false,
      xml: '<?xml version="1.0" encoding="UTF-8"?>\n'
        + '<!-- Set APP_ENV=production and SEO_CANONICAL_URL to a public HTTPS domain to populate URLs -->\n'
        + '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>\n',
    };
  }

  const urls = [];
  for (const page of Object.values(seoMetadata.pages)) {
    if (!page.sitemap) continue;
    urls.push({ loc: siteUrl + page.path, changefreq: page.changefreq || 'weekly', priority: page.priority || '0.7' });
  }
  for (const group of seoMetadata.categoryGroups) {
    for (const cat of group.categories) {
      urls.push({ loc: `${siteUrl}/katalog?category=${encodeURIComponent(cat.value)}`, changefreq: 'weekly', priority: '0.8' });
    }
  }
  for (const brand of seoMetadata.brands) {
    if (brand === 'Adidas') continue;
    urls.push({ loc: `${siteUrl}/brand?brand=${encodeURIComponent(brand)}`, changefreq: 'weekly', priority: '0.7' });
  }

  const entries = urls.map(item =>
    `  <url>\n    <loc>${escapeXml(item.loc)}</loc>\n    <changefreq>${item.changefreq}</changefreq>\n    <priority>${item.priority}</priority>\n  </url>`,
  );

  return {
    indexable: true,
    xml: `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${entries.join('\n')}\n</urlset>\n`,
  };
}
