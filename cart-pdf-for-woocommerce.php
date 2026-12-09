<?php
/*
Plugin Name: Cart PDF - Quote PDF for WooCommerce + Drag and Drop Template Builder
Description: Generate and download a WooCommerce cart PDF with full product details and pricing.
Author: add-ons.org
Version: 2.0.0
Requires Plugins: woocommerce
Author URI: https://add-ons.org/
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
define('YEEADDONS_CART_PDF_PLUGIN_URL', plugin_dir_url(__FILE__));
define('YEEADDONS_CART_PDF_PLUGIN_PATH', plugin_dir_path(__FILE__));

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'yeeaddons_cart_pdf_plugin_action_links');
function yeeaddons_cart_pdf_plugin_action_links($links)
{
    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=cart_pdf&section')) . '">' . esc_html__('Settings', 'cart-pdf-for-woocommerce') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

function yeeaddons_cart_pdf_init()
{
    include YEEADDONS_CART_PDF_PLUGIN_PATH . "backend/index.php";
}
add_action('init', "yeeaddons_woocommerce_add_cart_block");
function yeeaddons_woocommerce_add_cart_block()
{
    register_block_type(YEEADDONS_CART_PDF_PLUGIN_PATH . 'block');
}
add_action('woocommerce_loaded', 'yeeaddons_cart_pdf_init', 10, 1);
register_activation_hook(__FILE__, "yeeaddons_cart_pdf_init_activation");
function yeeaddons_cart_pdf_init_activation()
{
    global $wpdb;
    $pdf_creator = $wpdb->prefix . 'vc_pdf_invoices';
    //install template
    $check = get_option("yeepdf_woocommerce_cart_setup");
    if (!$check) {
        $string = file_get_contents(YEEADDONS_CART_PDF_PLUGIN_PATH . "backend/demo.json");
        $datas_templates = explode("\n", $string);
        $id_map_pdf = array();
        foreach ($datas_templates as $datas_template) {
            $settings_datas = explode("|||yeepdf_data|||", $datas_template);
            if (count($settings_datas) > 1) {
                $template_content = $settings_datas[1];
                $settings_data = explode(",", $settings_datas[0]);
                foreach ($settings_data as $setting) {
                    $main_settings = explode(":", $setting);
                    switch ($main_settings[0]) {
                        case "type":
                            $type = $main_settings[1];
                            break;
                        case "title":
                            $title = $main_settings[1];
                            break;
                    }
                }
                $my_template = array(
                    'post_title'    => $title,
                    'post_content'  => "",
                    'post_status'   => 'publish',
                    'post_type'     => 'yeepdf'
                );
                $id_template = wp_insert_post($my_template);
                $id_map_pdf[$type] = $id_template;
                add_post_meta($id_template, "data_email", $template_content);
                update_option("yeepdf_woocommerce_cart_setup", $id_template);
                // Auto insert block into Cart page (next to Express Checkout)
                yeeaddons_cart_pdf_auto_insert_cart_block($id_template, "Request Quote PDF");
            }
        }
        //install settings woo
        // foreach ($id_map_pdf as $type => $template_id) {
        //     if ($type == "cart_pdf") {
        //         $atts_data = array(
        //             "enable" => 0,
        //             "label" => "Request Quote PDF",
        //             "template_id" => $template_id,
        //             "name" => "price-list",
        //             "enable_order" => json_encode(array("cart_page")),
        //             "attachments" => json_encode(array()),
        //             "my_account_buttons" => "never",
        //             "my_account_order_status" => json_encode(array("on-hold", "processing_order", "completed")),
        //             "conditional_logic" => 0
        //         );
        //         $wpdb->insert(
        //             $pdf_creator,
        //             $atts_data
        //         );

        //         // Auto insert block into Cart page (next to Express Checkout)
        //         yeeaddons_cart_pdf_auto_insert_cart_block($template_id, "Request Quote PDF");
        //     }
        // }
    } else {
        $template_id = get_option("yeepdf_woocommerce_cart_setup");
        if ($template_id) {
            yeeaddons_cart_pdf_auto_insert_cart_block($template_id, "Request Quote PDF");
        }
    }
}

add_action('admin_init', 'yeeaddons_cart_pdf_check_and_insert_block');
function yeeaddons_cart_pdf_check_and_insert_block()
{
    $template_id = get_option("yeepdf_woocommerce_cart_setup");
    if ($template_id) {
        $already_checked = get_option('_yeepdf_cart_block_auto_inserted');
        if (!$already_checked) {
            yeeaddons_cart_pdf_auto_insert_cart_block($template_id, "Request Quote PDF");
            update_option('_yeepdf_cart_block_auto_inserted', 1);
        }
    }
}

/**
 * Automatically insert yee-block/yee-pdf into the WooCommerce Cart Block
 * placed next to Express Checkout (woocommerce/cart-express-payment-block).
 */
function yeeaddons_cart_pdf_auto_insert_cart_block($template_id, $label = 'Request Quote PDF')
{
    $cart_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('cart') : get_option('woocommerce_cart_page_id');
    if (!$cart_page_id || $cart_page_id <= 0) {
        return;
    }

    $cart_post = get_post($cart_page_id);
    if (!$cart_post || empty($cart_post->post_content)) {
        return;
    }

    // Skip if block is already present on the page
    if (has_block('yee-block/yee-pdf', $cart_post->post_content)) {
        return;
    }

    // Only process if page contains WooCommerce Cart Block
    if (has_block('woocommerce/cart', $cart_post->post_content)) {
        $blocks = parse_blocks($cart_post->post_content);

        $new_pdf_block = array(
            'blockName'    => 'yee-block/yee-pdf',
            'attrs'        => array(
                'yeepdf_title'       => $label,
                'yeepdf_template_id' => (string) $template_id,
            ),
            'innerBlocks'  => array(),
            'innerHTML'    => '',
            'innerContent' => array(),
        );

        $inserted = false;
        $insert_block = function (&$block_list) use (&$insert_block, &$inserted, $new_pdf_block) {
            foreach ($block_list as &$b) {
                if ($b['blockName'] === 'woocommerce/cart-totals-block' && !empty($b['innerBlocks'])) {
                    $new_inners = array();
                    $placed = false;
                    foreach ($b['innerBlocks'] as $inner) {
                        $new_inners[] = $inner;
                        // Place right after Express Checkout block
                        if ($inner['blockName'] === 'woocommerce/cart-express-payment-block') {
                            $new_inners[] = $new_pdf_block;
                            $placed = true;
                        }
                    }
                    // Fallback: place before proceed-to-checkout if express payment block was not found
                    if (!$placed) {
                        $new_inners = array();
                        foreach ($b['innerBlocks'] as $inner) {
                            if ($inner['blockName'] === 'woocommerce/proceed-to-checkout-block') {
                                $new_inners[] = $new_pdf_block;
                                $placed = true;
                            }
                            $new_inners[] = $inner;
                        }
                    }
                    if (!$placed) {
                        $new_inners[] = $new_pdf_block;
                    }
                    $b['innerBlocks'] = $new_inners;
                    $inserted = true;
                    return;
                }

                if (!empty($b['innerBlocks'])) {
                    $insert_block($b['innerBlocks']);
                    if ($inserted) {
                        return;
                    }
                }
            }
        };

        $insert_block($blocks);

        if ($inserted) {
            wp_update_post(array(
                'ID'           => $cart_page_id,
                'post_content' => serialize_blocks($blocks),
            ));
        }
    }
}

add_action('plugins_loaded', "yeeaddons_setup_pdf_woo_cart_load_plugin");
function yeeaddons_setup_pdf_woo_cart_load_plugin()
{
    include_once YEEADDONS_CART_PDF_PLUGIN_PATH . "yeekit/document.php";
    if (! did_action('yeepdf_woocommerce/loaded')) {
        add_action('admin_notices', "yeeaddons_setup_pdf_woo_cart_load_plugin_fail_load");
        return;
    }
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_fail_load()
{
    $screen = get_current_screen();
    if (isset($screen->parent_file) && 'plugins.php' === $screen->parent_file && 'update' === $screen->id) {
        return;
    }
    $plugin       = 'pdf-for-woocommerce/pdf-for-woocommerce.php';
    $download_url = 'https://wordpress.org/plugins/pdf-for-woocommerce/';

    if (yeeaddons_setup_pdf_woo_cart_load_plugin_is_yeemail_installed()) {
        $message = '<h3>' . esc_html__('You\'re not using PDF for WooCommerce yet!', 'cart-pdf-for-woocommerce') . '</h3>';
        $message .= '<p>' . esc_html__('Activate the PDF for WooCommerce plugin to start using all of Cart PDF plugin’s features.', 'cart-pdf-for-woocommerce') . '</p>';
        if (current_user_can('activate_plugins')) {
            $activation_url = wp_nonce_url('plugins.php?action=activate&amp;plugin=' . $plugin . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $plugin);
            /* translators: 1: Plugin activation URL, 2: Button text */
            $message .= '<p>' . sprintf('<a href="%1$s" class="button button-primary">%2$s</a>', esc_url($activation_url), esc_html__('Activate Now', 'cart-pdf-for-woocommerce')) . '</p>';
        }
    } else {
        $message = '<h3>' . esc_html__('Cart PDF plugin requires the PDF for WooCommerce plugin', 'cart-pdf-for-woocommerce') . '</h3>';
        $message .= '<p>' . esc_html__('Install and activate the PDF for WooCommerce plugin to access all features. If your server does not allow automatic installation, you can download it directly from WordPress.org and upload it manually.', 'cart-pdf-for-woocommerce') . '</p>';

        $buttons = array();
        if (current_user_can('install_plugins')) {
            $install_url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=pdf-for-woocommerce'), 'install-plugin_pdf-for-woocommerce');
            /* translators: 1: Plugin install URL, 2: Button text */
            $buttons[] = sprintf('<a href="%1$s" class="button button-primary">%2$s</a>', esc_url($install_url), esc_html__('Install Now', 'cart-pdf-for-woocommerce'));
        }
        /* translators: 1: Download URL, 2: Button text */
        $buttons[] = sprintf('<a href="%1$s" target="_blank" rel="noopener noreferrer" class="button button-secondary">%2$s</a>', esc_url($download_url), esc_html__('Download from WordPress.org', 'cart-pdf-for-woocommerce'));

        $message .= '<p>' . implode(' ', $buttons) . '</p>';
    }
    yeeaddons_setup_pdf_woo_cart_load_plugin_print_error($message);
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_print_error($message)
{
    if (!$message) {
        return;
    }
    // PHPCS - $message should not be escaped
    echo '<div class="notice notice-error is-dismissible">' . $message . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_is_yeemail_installed()
{
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $file_path = 'pdf-for-woocommerce/pdf-for-woocommerce.php';
    $installed_plugins = get_plugins();
    return isset($installed_plugins[$file_path]);
}

/**
 * Enqueue a jQuery script on the checkout page to serialize live checkout form fields
 * and append them to the PDF download URL query parameters.
 */
add_action('wp_enqueue_scripts', 'yeeaddons_cart_pdf_enqueue_checkout_script');
function yeeaddons_cart_pdf_enqueue_checkout_script()
{
    if (is_checkout() && !is_order_received_page()) {
        wp_enqueue_script(
            'yeeaddons-cart-pdf-checkout',
            plugins_url('block/checkout-pdf.js', __FILE__),
            array('jquery'),
            "1.0.2",
            true
        );
    }
}

/**
 * Intercept YeePDF shortcodes during the PDF preview/download request
 * to display customer information filled on the checkout page, from a Quote Request, or single product.
 */
add_filter('pre_do_shortcode_tag', 'yeeaddons_cart_pdf_override_checkout_shortcodes', 10, 4);
function yeeaddons_cart_pdf_override_checkout_shortcodes($return, $tag, $attr, $m)
{
    // Only intercept when we are in a YeePDF preview/download context
    if (!isset($_GET['pdf_preview'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $return;
    }

    // 1. Check if rendering for a specific Quote Request
    $quote_id = 0;
    if (isset($_GET['cart_quote_id'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $quote_id = absint(wp_unslash($_GET['cart_quote_id'])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
    } elseif (isset($_GET['quote_id'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $quote_id = absint(wp_unslash($_GET['quote_id'])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    if ($quote_id > 0 && 'cart_quote' === get_post_type($quote_id)) {
        $customer_name    = get_post_meta($quote_id, '_customer_name', true);
        $customer_email   = get_post_meta($quote_id, '_customer_email', true);
        $customer_phone   = get_post_meta($quote_id, '_customer_phone', true);
        $customer_company = get_post_meta($quote_id, '_customer_company', true);
        $customer_address = get_post_meta($quote_id, '_customer_address', true);
        $customer_city    = get_post_meta($quote_id, '_customer_city', true);
        $customer_message = get_post_meta($quote_id, '_customer_message', true);
        $valid_until      = get_post_meta($quote_id, '_valid_until', true);

        $cart_items       = get_post_meta($quote_id, '_cart_items', true);
        $subtotal_amount  = (float) get_post_meta($quote_id, '_subtotal_amount', true);
        $discount_percent = (float) get_post_meta($quote_id, '_discount_percent', true);
        $discount_amount  = (float) get_post_meta($quote_id, '_discount_amount', true);
        $tax_percent      = (float) get_post_meta($quote_id, '_tax_percent', true);
        $tax_label        = get_post_meta($quote_id, '_tax_label', true);
        if (empty($tax_label)) {
            $tax_label = 'Tax';
        }
        $tax_amount       = (float) get_post_meta($quote_id, '_tax_amount', true);
        $shipping_amount  = (float) get_post_meta($quote_id, '_shipping_amount', true);
        $total_amount     = (float) get_post_meta($quote_id, '_total_amount', true);
    } elseif (isset($_GET['product_id']) && absint(wp_unslash($_GET['product_id'])) > 0) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $single_pid = absint(wp_unslash($_GET['product_id'])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $_prod      = wc_get_product($single_pid);
        if ($_prod) {
            $customer_name    = '';
            $customer_email   = '';
            $customer_phone   = '';
            $customer_company = '';
            $customer_address = '';
            $customer_city    = '';
            $customer_message = '';
            $valid_until      = gmdate('Y-m-d', strtotime('+30 days'));

            $cart_items = array(
                array(
                    'product_id'   => $single_pid,
                    'variation_id' => $_prod->is_type('variation') ? $single_pid : 0,
                    'name'         => $_prod->get_name(),
                    'sku'          => $_prod->get_sku(),
                    'unit_price'   => (float) $_prod->get_price(),
                    'quantity'     => 1,
                    'subtotal'     => (float) $_prod->get_price(),
                ),
            );
            $subtotal_amount  = (float) $_prod->get_price();
            $discount_percent = 0;
            $discount_amount  = 0;
            $tax_percent      = 0;
            $tax_label        = 'Tax';
            $tax_amount       = 0;
            $shipping_amount  = 0;
            $total_amount     = (float) $_prod->get_price();
            $quote_id         = -1;
        }
    }

    if ($quote_id > 0 || -1 === $quote_id) {
        switch ($tag) {
            case 'yeepdf_woo_order_id':
            case 'yeepdf_woo_order_number':
                return ($quote_id > 0) ? '#' . $quote_id : __('Quote', 'cart-pdf-for-woocommerce');

            case 'yeepdf_woo_order_date':
                return ($quote_id > 0) ? get_the_date(get_option('date_format'), $quote_id) : date_i18n(get_option('date_format'));

            case 'yeepdf_woo_billing_fullname':
            case 'yeepdf_woo_billing_firstname':
            case 'yeepdf_woo_shipping_fullname':
            case 'yeepdf_woo_shipping_firstname':
                return $customer_name;

            case 'yeepdf_woo_billing_email':
                return $customer_email;

            case 'yeepdf_woo_billing_phone':
            case 'yeepdf_woo_shipping_phone':
                return $customer_phone;

            case 'yeepdf_woo_billing_company':
            case 'yeepdf_woo_shipping_company':
                return $customer_company;

            case 'yeepdf_woo_billing_address_1':
            case 'yeepdf_woo_shipping_address_1':
                return $customer_address;

            case 'yeepdf_woo_billing_city':
            case 'yeepdf_woo_shipping_city':
                return $customer_city;

            case 'yeepdf_woo_customer_note':
                return $customer_message;

            case 'yeepdf_woo_billing_address':
            case 'yeepdf_woo_order_billing':
            case 'yeepdf_woo_shipping_address':
            case 'yeepdf_woo_order_shipping':
            case 'yeepdf_woo_order_addresses':
                $html = '<div class="address" style="line-height: 1.5;">';
                if ($customer_name) {
                    $html .= '<strong>' . esc_html($customer_name) . '</strong><br />';
                }
                if ($customer_company) {
                    $html .= esc_html($customer_company) . '<br />';
                }
                if ($customer_address) {
                    $html .= esc_html($customer_address) . '<br />';
                }
                if ($customer_city) {
                    $html .= esc_html($customer_city) . '<br />';
                }
                if ($customer_phone) {
                    $html .= esc_html($customer_phone) . '<br />';
                }
                if ($customer_email) {
                    $html .= esc_html($customer_email);
                }
                $html .= '</div>';
                return $html;

            case 'yeepdf_woo_order_subtotal':
            case 'yeepdf_woo_cart_subtotal':
                return wp_kses_post(wc_price($subtotal_amount));

            case 'yeepdf_woo_order_total':
            case 'yeepdf_woo_order_total_number':
            case 'yeepdf_woo_cart_total':
                return wp_kses_post(wc_price($total_amount));

            case 'yeepdf_woo_order_discount_total':
            case 'yeepdf_woo_cart_coupon':
                return wp_kses_post(wc_price($discount_amount));

            case 'yeepdf_woo_order_total_tax':
            case 'yeepdf_woo_cart_tax':
                return wp_kses_post(wc_price($tax_amount));

            case 'yeepdf_woo_cart_totals_shipping':
            case 'yeepdf_woo_cart_fee':
                return wp_kses_post(wc_price($shipping_amount));

            case 'yeepdf_woo_order_items':
            case 'yeepdf_woo_order_detail':
            case 'yeepdf_woo_cart_product':
            case 'yeepdf_woo_cart_items':
                ob_start();
                ?>
                <style>
                    .quote-pdf-products-table {
                        width: 100% !important;
                        border-collapse: collapse !important;
                        border: none !important;
                        margin: 15px 0 25px !important;
                        font-family: inherit;
                    }
                    .quote-pdf-products-table th,
                    .quote-pdf-products-table td {
                        border-left: none !important;
                        border-right: none !important;
                        border-top: none !important;
                        border-bottom: 1px solid #e2e8f0 !important;
                        padding: 10px 14px !important;
                        vertical-align: middle !important;
                    }
                    .quote-pdf-products-table thead th {
                        background-color: #f8fafc !important;
                        color: #475569 !important;
                        font-size: 12px !important;
                        font-weight: 700 !important;
                        text-transform: uppercase !important;
                        letter-spacing: 0.5px !important;
                        border-bottom: 2px solid #cbd5e1 !important;
                    }
                    .quote-pdf-products-table td.p-name {
                        text-align: left !important;
                    }
                    .quote-pdf-products-table td.p-price,
                    .quote-pdf-products-table th.p-price {
                        text-align: right !important;
                        width: 110px !important;
                        white-space: nowrap !important;
                    }
                    .quote-pdf-products-table td.p-qty,
                    .quote-pdf-products-table th.p-qty {
                        text-align: center !important;
                        width: 90px !important;
                        white-space: nowrap !important;
                    }
                    .quote-pdf-products-table td.p-total,
                    .quote-pdf-products-table th.p-total {
                        text-align: right !important;
                        width: 120px !important;
                        font-weight: 700 !important;
                        white-space: nowrap !important;
                    }
                </style>
                <table class="quote-pdf-products-table" cellspacing="0" cellpadding="0" style="width: 100%; border-collapse: collapse; border: none; margin: 15px 0 25px;">
                    <thead>
                        <tr style="background-color: #f8fafc;">
                            <th class="p-name" style="text-align: left; padding: 10px 14px; border: none; border-bottom: 2px solid #cbd5e1; color: #475569; font-size: 12px; font-weight: bold; text-transform: uppercase;"><?php esc_html_e('Product', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
                            <th class="p-price" style="text-align: right; padding: 10px 14px; border: none; border-bottom: 2px solid #cbd5e1; width: 110px; color: #475569; font-size: 12px; font-weight: bold; text-transform: uppercase; white-space: nowrap;"><?php esc_html_e('Price', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
                            <th class="p-qty" style="text-align: center; padding: 10px 14px; border: none; border-bottom: 2px solid #cbd5e1; width: 90px; color: #475569; font-size: 12px; font-weight: bold; text-transform: uppercase; white-space: nowrap;"><?php esc_html_e('Quantity', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
                            <th class="p-total" style="text-align: right; padding: 10px 14px; border: none; border-bottom: 2px solid #cbd5e1; width: 120px; color: #475569; font-size: 12px; font-weight: bold; text-transform: uppercase; white-space: nowrap;"><?php esc_html_e('Subtotal', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($cart_items) && is_array($cart_items)) : ?>
                            <?php foreach ($cart_items as $item) :
                                $i_name  = !empty($item['name']) ? $item['name'] : __('Product', 'cart-pdf-for-woocommerce');
                                $i_qty   = isset($item['quantity']) ? (int)$item['quantity'] : 1;
                                $i_price = isset($item['unit_price']) ? (float)$item['unit_price'] : 0.0;
                                $i_tot   = isset($item['subtotal']) ? (float)$item['subtotal'] : ($i_price * $i_qty);
                                $i_sku   = !empty($item['sku']) ? $item['sku'] : '';
                            ?>
                                <tr>
                                    <td class="p-name" style="text-align: left; vertical-align: middle; padding: 10px 14px; border: none; border-bottom: 1px solid #e2e8f0;">
                                        <strong style="color: #1e293b; font-size: 13px;"><?php echo esc_html($i_name); ?></strong>
                                        <?php if (!empty($i_sku)) : ?>
                                            <br /><span style="color: #64748b; font-size: 11px;"><?php echo esc_html__('SKU:', 'woocommerce') . ' ' . esc_html($i_sku); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-price" style="text-align: right; vertical-align: middle; padding: 10px 14px; border: none; border-bottom: 1px solid #e2e8f0; color: #334155; white-space: nowrap;">
                                        <?php echo wp_kses_post(wc_price($i_price)); ?>
                                    </td>
                                    <td class="p-qty" style="text-align: center; vertical-align: middle; padding: 10px 14px; border: none; border-bottom: 1px solid #e2e8f0; color: #334155; white-space: nowrap;">
                                        <?php echo esc_html($i_qty); ?>
                                    </td>
                                    <td class="p-total" style="text-align: right; vertical-align: middle; padding: 10px 14px; border: none; border-bottom: 1px solid #e2e8f0; font-weight: 700; color: #0f172a; white-space: nowrap;">
                                        <?php echo wp_kses_post(wc_price($i_tot)); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php
                return ob_get_clean();

            case 'yeepdf_woo_order_total_detail':
            case 'yeepdf_woo_cart_totals':
            case 'yeepdf_woo_order_totals':
            case 'yeepdf_woo_cart_total_detail':
                ob_start();
                ?>
                <style>
                    .quote-pdf-totals-table {
                        width: 100% !important;
                        border-collapse: collapse !important;
                        border: none !important;
                        margin: 10px 0 !important;
                        font-family: inherit;
                    }
                    .quote-pdf-totals-table th,
                    .quote-pdf-totals-table td {
                        border: none !important;
                        border-bottom: 1px solid #f1f5f9 !important;
                        padding: 7px 12px !important;
                    }
                </style>
                <table class="quote-pdf-totals-table" cellspacing="0" cellpadding="0" style="width: 100%; border-collapse: collapse; border: none; margin: 10px 0;">
                    <tr>
                        <th style="text-align: right; padding: 7px 12px; font-weight: 600; color: #475569; border: none; border-bottom: 1px solid #f1f5f9;"><?php esc_html_e('Subtotal', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
                        <td style="text-align: right; padding: 7px 12px; color: #1e293b; border: none; border-bottom: 1px solid #f1f5f9; width: 120px;"><?php echo wp_kses_post(wc_price($subtotal_amount)); ?></td>
                    </tr>
                    <?php if ($discount_amount > 0 || $discount_percent > 0) : ?>
                        <tr style="color: #dc2626;">
                            <th style="text-align: right; padding: 7px 12px; font-weight: 600; border: none; border-bottom: 1px solid #f1f5f9;"><?php 
                            /* translators: %s: discount percentage */
                            printf(esc_html__('Discount (%s%%)', 'cart-pdf-for-woocommerce'), esc_html($discount_percent)); 
                            ?></th>
                            <td style="text-align: right; padding: 7px 12px; border: none; border-bottom: 1px solid #f1f5f9;">-<?php echo wp_kses_post(wc_price($discount_amount)); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($tax_amount > 0) : ?>
                        <tr>
                            <th style="text-align: right; padding: 7px 12px; font-weight: 600; color: #475569; border: none; border-bottom: 1px solid #f1f5f9;"><?php 
                            /* translators: %1$s: tax label, %2$s: tax percentage */
                            printf(esc_html__('%1$s (%2$s%%):', 'cart-pdf-for-woocommerce'), esc_html($tax_label), esc_html($tax_percent)); 
                            ?></th>
                            <td style="text-align: right; padding: 7px 12px; color: #1e293b; border: none; border-bottom: 1px solid #f1f5f9;">+<?php echo wp_kses_post(wc_price($tax_amount)); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($shipping_amount > 0) : ?>
                        <tr>
                            <th style="text-align: right; padding: 7px 12px; font-weight: 600; color: #475569; border: none; border-bottom: 1px solid #f1f5f9;"><?php esc_html_e('Shipping', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch  ?></th>
                            <td style="text-align: right; padding: 7px 12px; color: #1e293b; border: none; border-bottom: 1px solid #f1f5f9;">+<?php echo wp_kses_post(wc_price($shipping_amount)); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr style="border-top: 2px solid #0f172a;">
                        <th style="text-align: right; padding: 9px 12px; font-size: 15px; font-weight: 700; color: #0f172a; border: none; border-top: 2px solid #0f172a;"><?php esc_html_e('Total', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch  ?></th>
                        <td style="text-align: right; padding: 9px 12px; font-size: 15px; font-weight: 700; color: #059669; border: none; border-top: 2px solid #0f172a;"><?php echo wp_kses_post(wc_price($total_amount)); ?></td>
                    </tr>
                    <?php if (!empty($valid_until)) : ?>
                        <tr>
                            <td colspan="2" style="text-align: right; padding: 8px 12px 0; font-size: 11px; color: #64748b; border: none;">
                                <?php 
                                /* translators: %s: Date */
                                printf(esc_html__('Valid until: %s', 'cart-pdf-for-woocommerce'), esc_html(date_i18n(get_option('date_format'), strtotime($valid_until)))); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
                <?php
                return ob_get_clean();
        }
    }

    // 2. Map of shortcode tags to checkout field keys (regular checkout PDF)
    $shortcode_map = array(
        'yeepdf_woo_billing_firstname' => 'billing_first_name',
        'yeepdf_woo_billing_lastname'  => 'billing_last_name',
        'yeepdf_woo_billing_company'   => 'billing_company',
        'yeepdf_woo_billing_address_1' => 'billing_address_1',
        'yeepdf_woo_billing_address_2' => 'billing_address_2',
        'yeepdf_woo_billing_city'      => 'billing_city',
        'yeepdf_woo_billing_state'     => 'billing_state',
        'yeepdf_woo_billing_postcode'  => 'billing_postcode',
        'yeepdf_woo_billing_country'   => 'billing_country',
        'yeepdf_woo_billing_phone'     => 'billing_phone',
        'yeepdf_woo_billing_email'     => 'billing_email',

        'yeepdf_woo_shipping_firstname' => 'shipping_first_name',
        'yeepdf_woo_shipping_lastname'  => 'shipping_last_name',
        'yeepdf_woo_shipping_company'   => 'shipping_company',
        'yeepdf_woo_shipping_address_1' => 'shipping_address_1',
        'yeepdf_woo_shipping_address_2' => 'shipping_address_2',
        'yeepdf_woo_shipping_city'      => 'shipping_city',
        'yeepdf_woo_shipping_state'     => 'shipping_state',
        'yeepdf_woo_shipping_postcode'  => 'shipping_postcode',
        'yeepdf_woo_shipping_country'   => 'shipping_country',
        'yeepdf_woo_shipping_phone'     => 'shipping_phone',

        'yeepdf_woo_customer_note'      => 'order_comments',
    );

    // Check if there is any checkout data available in the URL or the session
    $has_data = false;
    foreach ($shortcode_map as $sc => $field_key) {
        if (isset($_GET[$field_key])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $has_data = true;
            break;
        }
    }

    if (!$has_data && function_exists('WC') && WC()->customer && is_a(WC()->customer, 'WC_Customer')) {
        if (WC()->customer->get_billing_first_name() || WC()->customer->get_billing_email()) {
            $has_data = true;
        }
    }

    // If there is no custom checkout data, let YeePDF display its default placeholders
    if (!$has_data) {
        return $return;
    }

    // Helper function to retrieve the field value safely
    $get_val = function ($field_key) {
        if (isset($_GET[$field_key])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended
            return sanitize_text_field(wp_unslash($_GET[$field_key])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('WC') && WC()->customer && is_a(WC()->customer, 'WC_Customer')) {
            $getter = 'get_' . $field_key;
            if (method_exists(WC()->customer, $getter)) {
                return WC()->customer->$getter();
            }
        }
        return '';
    };

    // Override logic based on the requested shortcode tag
    if (isset($shortcode_map[$tag])) {
        return $get_val($shortcode_map[$tag]);
    }

    if ($tag === 'yeepdf_woo_billing_fullname') {
        return trim($get_val('billing_first_name') . ' ' . $get_val('billing_last_name'));
    }

    if ($tag === 'yeepdf_woo_shipping_fullname') {
        return trim($get_val('shipping_first_name') . ' ' . $get_val('shipping_last_name'));
    }

    if ($tag === 'yeepdf_woo_billing_address' || $tag === 'yeepdf_woo_order_billing') {
        $address_fields = array(
            'first_name' => $get_val('billing_first_name'),
            'last_name'  => $get_val('billing_last_name'),
            'company'    => $get_val('billing_company'),
            'address_1'  => $get_val('billing_address_1'),
            'address_2'  => $get_val('billing_address_2'),
            'city'       => $get_val('billing_city'),
            'state'      => $get_val('billing_state'),
            'postcode'   => $get_val('billing_postcode'),
            'country'    => $get_val('billing_country'),
        );
        $formatted = function_exists('WC') ? WC()->countries->get_formatted_address($address_fields) : '';
        $phone = $get_val('billing_phone');
        $email = $get_val('billing_email');

        $html = '<div class="address">';
        $html .= wp_kses_post($formatted ? $formatted : __('N/A', 'woocommerce')); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
        if ($phone) {
            $html .= '<br />' . wc_make_phone_clickable($phone);
        }
        if ($email) {
            $html .= '<br />' . esc_html($email);
        }
        $html .= '</div>';
        return $html;
    }

    if ($tag === 'yeepdf_woo_shipping_address' || $tag === 'yeepdf_woo_order_shipping') {
        $address_fields = array(
            'first_name' => $get_val('shipping_first_name'),
            'last_name'  => $get_val('shipping_last_name'),
            'company'    => $get_val('shipping_company'),
            'address_1'  => $get_val('shipping_address_1'),
            'address_2'  => $get_val('shipping_address_2'),
            'city'       => $get_val('shipping_city'),
            'state'      => $get_val('shipping_state'),
            'postcode'   => $get_val('shipping_postcode'),
            'country'    => $get_val('shipping_country'),
        );
        $formatted = function_exists('WC') ? WC()->countries->get_formatted_address($address_fields) : '';
        $phone = $get_val('shipping_phone');

        $html = '<div class="address">';
        $html .= wp_kses_post($formatted ? $formatted : __('N/A', 'woocommerce')); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
        if ($phone) {
            $html .= '<br />' . wc_make_phone_clickable($phone);
        }
        $html .= '</div>';
        return $html;
    }

    if ($tag === 'yeepdf_woo_order_addresses') {
        $billing_fields = array(
            'first_name' => $get_val('billing_first_name'),
            'last_name'  => $get_val('billing_last_name'),
            'company'    => $get_val('billing_company'),
            'address_1'  => $get_val('billing_address_1'),
            'address_2'  => $get_val('billing_address_2'),
            'city'       => $get_val('billing_city'),
            'state'      => $get_val('billing_state'),
            'postcode'   => $get_val('billing_postcode'),
            'country'    => $get_val('billing_country'),
        );
        $billing_formatted = function_exists('WC') ? WC()->countries->get_formatted_address($billing_fields) : '';
        $billing_phone = $get_val('billing_phone');
        $billing_email = $get_val('billing_email');

        $billing_html = '<div class="address">';
        $billing_html .= wp_kses_post($billing_formatted ? $billing_formatted : __('N/A', 'woocommerce')); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch 
        if ($billing_phone) {
            $billing_html .= '<br />' . wc_make_phone_clickable($billing_phone);
        }
        if ($billing_email) {
            $billing_html .= '<br />' . esc_html($billing_email);
        }
        $billing_html .= '</div>';

        $shipping_fields = array(
            'first_name' => $get_val('shipping_first_name'),
            'last_name'  => $get_val('shipping_last_name'),
            'company'    => $get_val('shipping_company'),
            'address_1'  => $get_val('shipping_address_1'),
            'address_2'  => $get_val('shipping_address_2'),
            'city'       => $get_val('shipping_city'),
            'state'      => $get_val('shipping_state'),
            'postcode'   => $get_val('shipping_postcode'),
            'country'    => $get_val('shipping_country'),
        );
        $shipping_formatted = function_exists('WC') ? WC()->countries->get_formatted_address($shipping_fields) : '';
        $shipping_phone = $get_val('shipping_phone');

        $shipping_html = '<div class="address">';
        $shipping_html .= wp_kses_post($shipping_formatted ? $shipping_formatted : __('N/A', 'woocommerce')); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch 
        if ($shipping_phone) {
            $shipping_html .= '<br />' . wc_make_phone_clickable($shipping_phone);
        }
        $shipping_html .= '</div>';

        $html = '<table class="addresses" cellspacing="0" cellpadding="0" style="width: 100%; vertical-align: top; margin-bottom: 40px;" border="0">';
        $html .= '<tr>';
        $html .= '<td class="address-billing" style="text-align: left; font-family: \'Helvetica Neue\', Helvetica, Roboto, Arial, sans-serif; border:0; padding:0;" valign="top" width="50%">';
        $html .= '<h2>' . esc_html__('Billing address', 'woocommerce') . '</h2>'; //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch 
        $html .= $billing_html;
        $html .= '</td>';

        $shipping_first_name = $get_val('shipping_first_name');
        $shipping_country = $get_val('shipping_country');
        if ($shipping_first_name || $shipping_country) {
            $html .= '<td class="address-shipping" style="text-align: left; font-family: \'Helvetica Neue\', Helvetica, Roboto, Arial, sans-serif; border:0; padding:0;" valign="top" width="50%">';
            $html .= '<h2>' . esc_html__('Shipping address', 'woocommerce') . '</h2>'; //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch 
            $html .= $shipping_html;
            $html .= '</td>';
        }
        $html .= '</tr>';
        $html .= '</table>';

        return $html;
    }

    return $return;
}
