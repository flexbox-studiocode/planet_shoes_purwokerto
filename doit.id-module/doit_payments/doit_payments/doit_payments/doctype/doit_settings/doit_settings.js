// Tombol Periksa koneksi: membuktikan API key-nya dipakai tanpa menerbitkan
// tagihan, dan sekaligus memperlihatkan metode apa yang akan dilihat
// pelanggan. Tanpa ini, salah ketik API key baru ketahuan saat pelanggan
// pertama gagal checkout.
frappe.ui.form.on("Doit Settings", {
	refresh(frm) {
		if (frm.doc.webhook_url) {
			frm.dashboard.set_headline(
				__("Salin Webhook URL di bawah ke portal doit.id, menu Developer, pada aplikasi yang API key-nya dipakai di sini.")
			);
		}
		if (!frm.doc.api_key) return;
		frm.add_custom_button(__("Periksa koneksi"), () => {
			frappe.dom.freeze(__("Menghubungi doit.id..."));
			frm.call("periksa_koneksi")
				.then((r) => {
					const hasil = (r && r.message) || {};
					if (!hasil.ok) {
						frappe.msgprint({ title: __("doit.id"), message: hasil.pesan, indicator: "orange" });
						return;
					}
					const daftar = (hasil.metode || []).map((m) => `<li>${frappe.utils.escape_html(m)}</li>`).join("");
					frappe.msgprint({
						title: __("doit.id"),
						message: `${frappe.utils.escape_html(hasil.pesan)}<ul>${daftar}</ul>`,
						indicator: "green",
					});
				})
				.always(() => frappe.dom.unfreeze());
		});
	},
});
