<?php
if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Pendaftaran metode doit.id untuk Checkout Blocks (checkout berbasis blok). */
final class WC_Doit_Blocks extends AbstractPaymentMethodType
{
    protected $name = 'doit';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_doit_settings', array());
    }

    public function is_active()
    {
        return !empty($this->settings['enabled']) && 'yes' === $this->settings['enabled'];
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'doit-wc-blocks',
            DOIT_WC_URL . 'assets/blocks.js',
            array('wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'),
            DOIT_WC_VERSION,
            true
        );
        return array('doit-wc-blocks');
    }

    public function get_payment_method_data()
    {
        return array(
            'title'       => isset($this->settings['title']) && '' !== $this->settings['title'] ? $this->settings['title'] : 'QRIS / Virtual Account (doit.id)',
            'description' => isset($this->settings['description']) ? $this->settings['description'] : '',
            'icon'        => DOIT_WC_URL . 'assets/doit.svg',
            'supports'    => array('products'),
        );
    }
}
