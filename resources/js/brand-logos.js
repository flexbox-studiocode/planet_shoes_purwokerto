// Core flagship brand logo files bundled with the storefront.
export const baseBrandLogos = Object.freeze({
  'Specs': '8a6900177834dcb3.png',
  'Ortuseight': 'dc488f30b0663d2f.png',
  'Mills': 'a9c5ba42a2c5a582.png',
  'Nike': 'af8daa2917b5934f.png',
  'Adidas': '710d2ea6c4db68af.png',
  'Puma': '518416afb5191f1f.png',
});

// Logo files from documented brand and retailer sources.
export const additionalBrandLogos = {
  "Gumi": "9719af1311a4bfce.webp",
  "Ardiles": "5ee106dad4a0b04a.webp",
  "Avo": "bab0e4117491d986.webp",
  "FAT": "22c87a5b455ec2bf.webp",
  "Asics": "64078c205a99f71d.webp",
  "Fixch": "ff287d9ba6eee7f9.webp",
  "Jonas": "972a6d1bb5e1b03e.webp",
  "Hundred": "7e01958d291a87e3.webp",
  "VEGETO": "3705f514810a6657.webp",
  "Lycan": "3bbe27516c4ab1a9.webp",
  "Unerd": "22c149dacbfa6ba4.webp",
  "Tecra": "df688e4a8e8efdd9.webp",
  "Nineten": "2fe406a942f86335.webp",
  "Mizuno": "682e569e2b43b0b3.webp",
  "Li-Ning": "5a8f827df958c881.webp",
  "Karge": "2ec56a55a2dea642.webp",
  "Piero": "09f941dc324a8018.svg",
  "MOLTEN": "1a9ea0b193fe465c.png",
  "Yonex": "9c996ccfc8533712.svg",
  "KANKY": "0a6b40b3f433181b.webp",
  "Eagle": "f5fbd433c0226e51.svg",
  "Recoir": "6d5e623530d5fef3.webp",
  "SAIFEINU": "751e4feaf6a21911.webp",
  "Vpan": "ef47f738b6627905.webp",
  "Desle": "e32165d4c1c75217.webp",
  "Mikasa": "6dceadd8ca83ffe4.svg",
  "Ayres": "21c3c7e75ce77426.webp",
  "Diego": "f0c71b7a40cc7590.webp",
  "Gavrill": "14963e48004384fd.webp",
  "PGS": "0dcff0bdc6b586c9.webp",
  "Pinto": "fb7890aa053a59ea.webp",
  "Speed": "20a43218a8ec2317.webp",
  "TKB": "009d4d0dffa29610.webp",
  "Volt Alva": "f649607e165ae363.webp",
  "WHITAKER": "23b93008d287030d.webp",
};

// Natural dimensions for uncropped brand logos so images avoid unsized-image warnings.
export const brandLogoDimensions = Object.freeze({
  'Piero': [1669, 526],
  'MOLTEN': [101, 86],
  'Yonex': [121, 50],
  'KANKY': [256, 85],
  'Eagle': [410, 320],
  'Mikasa': [500, 140],
  'Recoir': [221, 100],
  'SAIFEINU': [224, 35],
  'Vpan': [220, 73],
  'Desle': [211, 100],
  'Ayres': [240, 45],
  'Diego': [176, 24],
  'Gavrill': [133, 51],
  'PGS': [176, 128],
  'Pinto': [66, 14],
  'Speed': [206, 41],
  'TKB': [136, 128],
  'Volt Alva': [45, 44],
  'WHITAKER': [181, 128],
});

// Retailer originals are wide banners; show only the left logo region.
export const croppedBrandLogos = ["Gumi","Ardiles","Avo","FAT","Asics","Fixch","Jonas","Hundred","VEGETO","Lycan","Unerd","Tecra","Nineten","Mizuno","Li-Ning","Karge"];

// Curated athletic typographic wordmarks for brands without official logo image files.
export const brandWordmarkStyles = Object.freeze({
  'ACME': { variant: 'stamp' },
  'Air Pro': { variant: 'monogram', mark: 'AP' },
  'ASIS': { variant: 'track' },
  'FOX': { variant: 'stamp' },
  'GG': { variant: 'monogram', mark: 'GG' },
  'PS': { variant: 'monogram', mark: 'PS' },
  'PS Apparel': { variant: 'monogram', mark: 'PS' },
  'Reush': { variant: 'slash' },
});

function deriveMonogram(name) {
  const words = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (words.length >= 2) return (words[0][0] + words[1][0]).toUpperCase();
  return String(name || '').replace(/[^a-z0-9]/gi, '').slice(0, 2).toUpperCase() || 'PS';
}

export function createBrandWordmark(name) {
  const spec = brandWordmarkStyles[name] || { variant: 'stamp' };
  const wrapper = document.createElement('span');
  wrapper.className = 'brand-name brand-wordmark';
  wrapper.dataset.wordmarkStyle = spec.variant;

  if (spec.variant === 'monogram') {
    const badge = document.createElement('span');
    badge.className = 'brand-wordmark-badge';
    badge.setAttribute('aria-hidden', 'true');
    badge.textContent = spec.mark || deriveMonogram(name);
    wrapper.append(badge);
  }

  const text = document.createElement('span');
  text.className = 'brand-wordmark-text';
  text.textContent = name;
  wrapper.append(text);

  return wrapper;
}
