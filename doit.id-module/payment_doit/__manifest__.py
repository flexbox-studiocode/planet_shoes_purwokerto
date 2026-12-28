{
    'name': "Payment Provider: doit.id",
    'version': '1.0.0',
    'category': 'Accounting/Payment Providers',
    'sequence': 350,
    'summary': "QRIS, Virtual Account, dan transfer bank Indonesia lewat doit.id",
    # String tidak kosong supaya Odoo tidak memuat README sebagai deskripsi.
    'description': " ",
    'author': "doit.id",
    'website': "https://doit.id",
    'license': 'LGPL-3',
    'depends': ['payment'],
    'data': [
        'views/payment_doit_templates.xml',
        'views/payment_provider_views.xml',
        # Bergantung pada templates.xml: record provider merujuk redirect_form.
        'data/payment_provider_data.xml',
    ],
    'post_init_hook': 'post_init_hook',
    'uninstall_hook': 'uninstall_hook',
    'images': ['static/description/icon.png'],
    'installable': True,
    'application': False,
}
