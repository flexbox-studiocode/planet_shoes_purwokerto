<?php

if (! defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Pendaftaran metode doit.id untuk Checkout Blocks (checkout berbasis blok). */
final class WC_Doit_Blocks extends AbstractPaymentMethodType
{
    protected $name = 'doit';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_doit_settings', []);
    }

    public function is_active()
    {
        return ! empty($this->settings['enabled']) && $this->settings['enabled'] === 'yes';
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'doit-wc-blocks',
            DOIT_WC_URL.'assets/blocks.js',
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            DOIT_WC_VERSION,
            true
        );

        return ['doit-wc-blocks'];
    }

    public function get_payment_method_data()
    {
        return [
            'title' => isset($this->settings['title']) && $this->settings['title'] !== '' ? $this->settings['title'] : 'QRIS / Virtual Account (doit.id)',
            'description' => isset($this->settings['description']) ? $this->settings['description'] : '',
            'icon' => DOIT_WC_URL.'assets/doit.svg',
            'supports' => ['products'],
        ];
    }
}
