"""Gerbang pembayaran doit.id untuk ERPNext.

Alurnya mengikuti kontrak gerbang pembayaran Frappe apa adanya, sama seperti
Razorpay, Paytm, dan Stripe di aplikasi `payments`:

1. ERPNext memanggil `get_payment_url(**kwargs)`. Di sini tagihan doit.id
   dibuat lewat API, lalu URL halaman bayarnya dikembalikan.
2. Pelanggan membayar di halaman doit.id.
3. Webhook `payment.paid` masuk ke `webhook()`, atau pelanggan kembali lewat
   `doit_return()`. Keduanya bermuara ke `selesaikan()`, yang memanggil
   `on_payment_authorized` pada dokumen rujukan dan menutup Integration
   Request. Jalurnya idempoten, karena keduanya memang bisa tiba dua-duanya.

Kontrak ini sama persis dari ERPNext v14 sampai develop, jadi tidak ada
lapisan kompatibilitas di berkas ini.
"""

import hashlib
import hmac
import json
from urllib.parse import urlencode

import frappe
import requests
from frappe import _
from frappe.integrations.utils import create_request_log
from frappe.model.document import Document
from frappe.utils import call_hook_method, cint, flt, get_url

from payments.utils import create_payment_gateway

from doit_payments import __version__

# Satu host untuk sandbox maupun live: yang membedakan API key-nya.
API_URL = "https://pay.doit.id"
TIMEOUT = 25

RUTE_WEBHOOK = "/api/method/doit_payments.doit_payments.doctype.doit_settings.doit_settings.webhook"
RUTE_KEMBALI = "/api/method/doit_payments.doit_payments.doctype.doit_settings.doit_settings.doit_return"

# Pilihan di layar -> nilai yang dikirim ke API.
RAIL = {
	"Pelanggan memilih di halaman bayar": "any",
	"QRIS saja": "qris",
	"Virtual Account saja": "va",
}

# Kode va_bank PERSIS seperti dokumentasi doit.id. Ini bukan singkatan bebas:
# 'mandiri'/'bni'/'bri'/'bsi' adalah kode rail TRANSFER, dan dikirim pada
# rail=va mereka ditolak sebagai method_unknown. BCA sengaja tidak ada: VA BCA
# belum tersedia di platform, jadi pilihan itu pasti gagal saat dipakai.
VA_BANK = {
	"Mandiri": "bmri",
	"BNI": "bnia",
	"BRI": "brin",
	"BSI": "bsyi",
	"CIMB Niaga": "cimb",
	"Permata": "permata",
	"Maybank": "maybank",
	"Danamon": "danamon",
}

# Event lain (invoice.created, payment.proof_uploaded) sengaja dijawab 200 dan
# diabaikan: mengulanginya tidak membuatnya jadi relevan untuk ERPNext.
EVENT_DIPROSES = ("payment.paid", "payment.expired")


class DoitSettings(Document):
	supported_currencies = ("IDR",)

	def validate(self):
		self.webhook_url = get_url(RUTE_WEBHOOK)
		self.periksa_api_key()
		create_payment_gateway("Doit")
		call_hook_method("payment_gateway_enabled", gateway="Doit")

	def periksa_api_key(self):
		"""Tolak nilai yang jelas bukan API key.

		Menukar API key dengan signing secret adalah kesalahan yang mudah
		terjadi (keduanya rahasia panjang di layar yang sama) dan akibatnya
		baru terasa saat pelanggan pertama gagal checkout.
		"""
		kunci = (self.api_key or "").strip()
		# Frappe menutupi nilai lama dengan bintang bila tidak diketik ulang.
		if not kunci or set(kunci) == {"*"}:
			return
		if not kunci.startswith(("pb_test_", "pb_live_")):
			frappe.throw(
				_("API key doit.id selalu diawali pb_test_ atau pb_live_. Pastikan yang disalin API key, bukan signing secret.")
			)
		if kunci.startswith("pb_test_"):
			frappe.msgprint(
				_("Mode sandbox aktif: tidak ada uang sungguhan yang berpindah. Ganti ke API key pb_live_ saat siap menerima pembayaran."),
				indicator="orange",
				alert=True,
			)

	def validate_transaction_currency(self, currency):
		if currency not in self.supported_currencies:
			frappe.throw(
				_("Pilih metode pembayaran lain. doit.id tidak melayani transaksi dalam mata uang '{0}'.").format(currency)
			)

	# === MEMBUAT TAGIHAN === #

	def get_payment_url(self, **kwargs):
		nominal = int(round(flt(kwargs.get("amount"))))
		if nominal < 1:
			frappe.throw(_("doit.id menagih rupiah bulat; nominal tagihan ini terlalu kecil."))

		integration_request = create_request_log(kwargs, service_name="Doit")
		data = self.panggil_api(
			"/v1/payments",
			self.susun_payload(kwargs, integration_request.name, nominal),
			# Idempotency-Key = nama Integration Request. Pelanggan yang
			# menekan bayar dua kali memakai tagihan yang sama, bukan
			# menerbitkan tagihan kedua untuk satu pesanan.
			idempotency_key=integration_request.name,
		)
		if not data.get("hosted_url"):
			integration_request.handle_failure({"error": "jawaban tanpa hosted_url", "jawaban": data})
			frappe.throw(_("doit.id: tagihan tidak bisa dibuka, jawaban tanpa hosted_url."))

		# request_id menyimpan id pembayaran doit.id: dipakai menanyakan status
		# saat pelanggan kembali, dan sebagai cadangan pencocokan webhook.
		integration_request.db_set("request_id", data.get("id"))
		return data["hosted_url"]

	def susun_payload(self, kwargs, nama_ir, nominal):
		pembeli = {}
		if kwargs.get("payer_name"):
			pembeli["name"] = kwargs["payer_name"]
		if kwargs.get("payer_email"):
			pembeli["email"] = kwargs["payer_email"]

		payload = {
			"amount": nominal,
			# reference memakai nama dokumen ERPNext supaya merchant mengenali
			# tagihannya di portal doit.id tanpa membuka ERPNext dulu.
			"reference": kwargs.get("reference_docname") or nama_ir,
			"return_url": get_url(RUTE_KEMBALI) + "?" + urlencode({"token": nama_ir}),
			"expires_in": max(1, cint(self.expires_minutes) or 60) * 60,
			"rail": RAIL.get(self.rail, "any"),
			"metadata": {
				# Inilah kunci pencocokan webhook; reference tidak dipakai
				# untuk itu karena isinya nama dokumen yang bisa berulang.
				"integration_request": nama_ir,
				"erpnext_doctype": kwargs.get("reference_doctype"),
				"erpnext_docname": kwargs.get("reference_docname"),
				"sumber": f"erpnext/{__version__}",
			},
		}
		if pembeli:
			payload["customer"] = pembeli
		if payload["rail"] == "va":
			payload["va_bank"] = VA_BANK.get(self.va_bank, "bmri")
		return payload

	def panggil_api(self, endpoint, payload=None, method="POST", idempotency_key=None):
		"""Panggil API doit.id, teruskan pesan galatnya apa adanya ke layar.

		"Tagihan gagal dibuat" tanpa alasan memaksa merchant menebak, padahal
		server sudah menyebutkan sebabnya: metode dimatikan, rel belum live,
		atau nominal di luar batas.
		"""
		headers = {
			"Authorization": f"Bearer {self.get_password('api_key', raise_exception=False) or ''}",
			"Accept": "application/json",
			"User-Agent": f"doit-erpnext/{__version__}",
		}
		if idempotency_key:
			headers["Idempotency-Key"] = idempotency_key
		try:
			if method == "GET":
				jawaban = requests.get(API_URL + endpoint, headers=headers, timeout=TIMEOUT)
			else:
				headers["Content-Type"] = "application/json"
				jawaban = requests.post(
					API_URL + endpoint, data=json.dumps(payload or {}), headers=headers, timeout=TIMEOUT
				)
		except requests.exceptions.RequestException:
			frappe.log_error(frappe.get_traceback(), "doit.id tidak terjangkau")
			frappe.throw(_("doit.id: server pembayaran tidak terjangkau. Coba lagi."))

		try:
			data = jawaban.json()
		except ValueError:
			data = {}
		if not jawaban.ok:
			pesan = (data.get("error") or {}).get("message") or f"HTTP {jawaban.status_code}"
			frappe.throw(_("doit.id: {0}").format(pesan))
		return data

	@frappe.whitelist()
	def periksa_koneksi(self):
		"""Tombol di layar pengaturan: buktikan API key-nya dipakai, tanpa menagih.

		/v1/methods hanya membaca, jadi aman ditekan berkali-kali, dan
		jawabannya sekaligus memperlihatkan metode apa yang akan dilihat
		pelanggan. Tanpa ini, salah ketik API key baru ketahuan saat pelanggan
		pertama gagal checkout.
		"""
		data = self.panggil_api("/v1/methods", method="GET")
		metode = data.get("data") or data.get("methods") or []
		nama = [m.get("label") or m.get("method") for m in metode if isinstance(m, dict)]
		if not nama:
			return {
				"ok": False,
				"pesan": _("API key diterima, tetapi belum ada metode pembayaran yang aktif untuk aplikasi ini. Aktifkan di portal doit.id, menu Metode Pembayaran."),
			}
		return {"ok": True, "pesan": _("Koneksi berhasil. Metode aktif:"), "metode": nama}

	# === WEBHOOK === #

	def verifikasi_tanda_tangan(self, badan, header):
		"""Cocokkan header paybridge-signature: t=<unix>,v1=<hmac sha256>.

		Yang ditandatangani adalah "<t>.<badan mentah>", jadi badannya harus
		dipakai persis seperti diterima, bukan hasil json.dumps ulang.
		"""
		rahasia = (self.get_password("webhook_secret", raise_exception=False) or "").strip()
		if not rahasia or not header:
			return False
		bagian = {}
		for potong in str(header).replace(",", "&").split("&"):
			if "=" in potong:
				kunci, _pisah, nilai = potong.partition("=")
				bagian[kunci.strip()] = nilai.strip()
		t, v1 = bagian.get("t"), bagian.get("v1")
		if not t or not v1:
			return False
		if isinstance(badan, str):
			badan = badan.encode()
		diharapkan = hmac.new(rahasia.encode(), f"{t}.".encode() + badan, hashlib.sha256).hexdigest()
		return hmac.compare_digest(diharapkan, v1)


def isi_payload(payload):
	"""Objek payment di dalam payload.

	Webhook membungkusnya ({type, data: {...}}), sedangkan jawaban
	GET /v1/payments/<id> memberi objeknya langsung.
	"""
	isi = (payload or {}).get("data")
	return isi if isinstance(isi, dict) else (payload or {})


def cari_integration_request(payload):
	isi = isi_payload(payload)
	nama = (isi.get("metadata") or {}).get("integration_request")
	if nama and frappe.db.exists("Integration Request", nama):
		return nama
	# Cadangan: id pembayaran disimpan di request_id saat tagihan dibuat.
	if isi.get("id"):
		return frappe.db.get_value(
			"Integration Request",
			{"request_id": isi["id"], "integration_request_service": "Doit"},
			"name",
		)
	return None


def nominal_cocok(data, isi):
	"""Nominal yang dibayar harus sama dengan yang diminta ERPNext.

	Pembandingnya `amount`, bukan `total_amount`: keduanya berbeda saat biaya
	layanan dibebankan ke pembeli, dan yang ditagihkan ERPNext adalah `amount`.
	"""
	dibayar = isi.get("amount")
	if dibayar is None:
		return True
	return int(round(float(dibayar))) == int(round(flt(data.get("amount"))))


def lunasi_payment_request_menggantung(dokumen):
	"""Jaring pengaman untuk ERPNext yang tidak punya on_payment_authorized.

	Kontrak gerbang pembayaran Frappe adalah memanggil `on_payment_authorized`
	pada dokumen rujukan, dan seluruh gerbang resmi melakukan itu. Tetapi
	doctype Payment Request hanya mendefinisikannya di ERPNext v14 dan di
	develop; cabang version-15 dan version-16 TIDAK (diperiksa 31 Okt 2026).
	Karena `run_method` diam saja untuk method yang tidak ada, pembayaran akan
	tercatat lunas di sisi doit.id sementara Payment Request-nya menggantung,
	tanpa satu pun pesan galat.

	Jadi keadaannya dibaca ulang dari basis data, bukan diduga: kalau setelah
	`on_payment_authorized` dokumennya TETAP belum Paid dan ia punya
	`set_as_paid`, method itulah yang dipanggil. Pada versi yang method-nya
	ada, syarat ini tidak pernah terpenuhi karena statusnya sudah Paid, jadi
	tidak ada risiko Payment Entry terbentuk dua kali.
	"""
	if getattr(dokumen, "doctype", None) != "Payment Request":
		return
	if not hasattr(dokumen, "set_as_paid"):
		return
	if frappe.db.get_value("Payment Request", dokumen.name, "status") == "Paid":
		return
	dokumen.set_as_paid()


def selesaikan(nama_ir, isi):
	"""Pindahkan keadaan Integration Request mengikuti status tagihan doit.id.

	Idempoten: webhook dan halaman kembali bisa tiba dua-duanya untuk satu
	pembayaran, dan `on_payment_authorized` tidak boleh jalan dua kali.
	"""
	integration_request = frappe.get_doc("Integration Request", nama_ir)
	if integration_request.status == "Completed":
		return "Completed"

	data = frappe._dict(json.loads(integration_request.data or "{}"))
	status = isi.get("status")

	if status == "paid":
		if not nominal_cocok(data, isi):
			integration_request.handle_failure(
				{"error": "nominal pembayaran tidak sama dengan nominal transaksi", "pembayaran": isi}
			)
			frappe.log_error(
				f"doit.id: nominal {isi.get('amount')} tidak sama dengan {data.get('amount')} pada {nama_ir}",
				"doit.id nominal tidak cocok",
			)
			return "Failed"
		if data.get("reference_doctype") and data.get("reference_docname"):
			try:
				dokumen = frappe.get_doc(data.reference_doctype, data.reference_docname)
				dokumen.run_method("on_payment_authorized", "Completed")
				lunasi_payment_request_menggantung(dokumen)
			except Exception:
				integration_request.handle_failure({"error": "on_payment_authorized gagal", "pembayaran": isi})
				frappe.log_error(frappe.get_traceback(), "doit.id on_payment_authorized gagal")
				return "Failed"
		integration_request.handle_success(isi)
		return "Completed"

	if status in ("expired", "failed"):
		integration_request.handle_failure(isi)
		return "Failed"

	# pending: tagihan sudah terbit tapi belum dibayar. Itu keadaan normal
	# untuk Virtual Account dan transfer bank, bukan kegagalan.
	return "Queued"


@frappe.whitelist(allow_guest=True)
def webhook():
	"""Pemberitahuan dari doit.id.

	Selalu dijawab cepat dan, kecuali tanda tangannya salah, selalu 200.
	Jawaban selain 200 membuat doit.id mengulang kiriman, dan mengulang tidak
	menolong untuk tagihan yang memang bukan milik ERPNext ini.
	"""
	pengaturan = frappe.get_doc("Doit Settings")
	badan = frappe.request.get_data() if frappe.request else b""
	if not pengaturan.verifikasi_tanda_tangan(badan, frappe.get_request_header("Paybridge-Signature") or ""):
		frappe.local.response["http_status_code"] = 401
		return {"ok": False, "error": "signature tidak valid"}

	try:
		event = json.loads(badan.decode() or "{}")
	except ValueError:
		frappe.local.response["http_status_code"] = 400
		return {"ok": False, "error": "bukan JSON"}

	if event.get("type") not in EVENT_DIPROSES:
		return {"ok": True, "diabaikan": event.get("type")}

	nama_ir = cari_integration_request(event)
	if not nama_ir:
		return {"ok": True, "integration_request": "tidak ditemukan"}
	return {"ok": True, "status": selesaikan(nama_ir, isi_payload(event))}


@frappe.whitelist(allow_guest=True)
def doit_return(token=None, **kwargs):
	"""Pelanggan kembali dari halaman bayar doit.id.

	Status ditanyakan sekali ke API supaya pelanggan tidak melihat pesanannya
	seolah belum dibayar hanya karena webhook belum tiba.
	"""
	status = "Queued"
	data = frappe._dict()
	integration_request = (
		frappe.db.get_value("Integration Request", token, ["name", "status", "request_id", "data"], as_dict=True)
		if token
		else None
	)
	if integration_request:
		data = frappe._dict(json.loads(integration_request.data or "{}"))
		status = integration_request.status
		if status != "Completed" and integration_request.request_id:
			try:
				pengaturan = frappe.get_doc("Doit Settings")
				isi = pengaturan.panggil_api(f"/v1/payments/{integration_request.request_id}", method="GET")
				status = selesaikan(integration_request.name, isi)
			except Exception:
				# Gagal memeriksa tidak boleh menahan pelanggan di halaman
				# kosong; webhook tetap akan menyusul.
				frappe.log_error(frappe.get_traceback(), "doit.id gagal memeriksa status saat pelanggan kembali")

	if status == "Completed":
		tujuan = f"payment-success?doctype={data.get('reference_doctype')}&docname={data.get('reference_docname')}"
		if data.get("redirect_to"):
			tujuan += "&" + urlencode({"redirect_to": data.get("redirect_to")})
		frappe.local.response["type"] = "redirect"
		frappe.local.response["location"] = tujuan
		return

	if status == "Failed":
		frappe.local.response["type"] = "redirect"
		frappe.local.response["location"] = "payment-failed"
		return

	# Masih menunggu. Untuk Virtual Account dan transfer bank ini justru
	# keadaan yang WAJAR: pelanggan sudah dapat nomor VA dan membayarnya nanti.
	# Melemparnya ke payment-failed akan menyesatkan.
	frappe.respond_as_web_page(
		_("Menunggu pembayaran"),
		_("Tagihan Anda sudah dibuat dan masih berlaku. Selesaikan pembayarannya, dan pesanan ini akan diperbarui sendiri begitu dananya masuk."),
		indicator_color="orange",
	)
