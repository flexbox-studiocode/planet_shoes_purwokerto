/* Metode doit.id di Checkout Blocks: pembayaran selesai di halaman bayar
   doit.id, jadi di sini cukup label dan keterangan (tanpa field). */
(function () {
  if (!window.wc || !window.wc.wcBlocksRegistry || !window.wp) return;
  var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
  var getSetting = window.wc.wcSettings.getSetting;
  var el = window.wp.element.createElement;
  var decode = window.wp.htmlEntities.decodeEntities;
  var s = getSetting('doit_data', {});
  var judul = decode(s.title || 'doit.id');
  var label = el('span', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
    s.icon ? el('img', { src: s.icon, alt: '', style: { height: '20px' } }) : null,
    judul);
  var isi = el('div', null, decode(s.description || ''));
  registerPaymentMethod({
    name: 'doit',
    label: label,
    content: isi,
    edit: isi,
    canMakePayment: function () { return true; },
    ariaLabel: judul,
    supports: { features: s.supports || ['products'] },
  });
})();
