app_name = "doit_payments"
app_title = "doit.id Payments"
app_publisher = "doit.id"
app_description = "Gerbang pembayaran doit.id untuk ERPNext: QRIS, Virtual Account, transfer bank"
app_email = "halo@doit.id"
app_license = "MIT"

# Doctype "Payment Gateway" dan seluruh kerangka gerbang pembayaran tinggal di
# aplikasi `payments`, bukan di erpnext, sejak v14. Tanpa ini pemasangan baru
# gagal di tengah jalan dengan galat yang tidak menyebut sebabnya.
required_apps = ["frappe/payments"]
