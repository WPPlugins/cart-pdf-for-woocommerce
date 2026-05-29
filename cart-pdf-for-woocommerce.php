<?php
/*
Plugin Name: Cart & Quote PDF for WooCommerce + Drag and Drop Template Builder
Description: Generate and download a WooCommerce cart PDF with full product details and pricing.
Author: add-ons.org
Version: 1.1.0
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
function yeeaddons_cart_pdf_init()
{
    include YEEADDONS_CART_PDF_PLUGIN_PATH . "backend/index.php";
}
add_action('init', "yeepdf_woocommerce_add_cart_block");
function yeepdf_woocommerce_add_cart_block()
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
            }
        }
        //install settings woo
        foreach ($id_map_pdf as $type => $template_id) {
            if ($type == "cart_pdf") {
                $atts_data = array(
                    "enable" => 0,
                    "label" => "Request Quote PDF",
                    "template_id" => $template_id,
                    "name" => "price-list",
                    "enable_order" => json_encode(array("cart_page")),
                    "attachments" => json_encode(array()),
                    "my_account_buttons" => "never",
                    "my_account_order_status" => json_encode(array("on-hold", "processing_order", "completed")),
                    "conditional_logic" => 0
                );
                $wpdb->insert(
                    $pdf_creator,
                    $atts_data
                );
            }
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
    $plugin = 'pdf-for-woocommerce/pdf-for-woocommerce.php';
    if (yeeaddons_setup_pdf_woo_cart_load_plugin_is_yeemail_installed()) {
        if (! current_user_can('activate_plugins')) {
            return;
        }
        $activation_url = wp_nonce_url('plugins.php?action=activate&amp;plugin=' . $plugin . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $plugin);
        $message = '<h3>' . esc_html__('You\'re not using PDF for WooCommerce yet!', 'cart-pdf-for-woocommerce') . '</h3>';
        $message .= '<p>' . esc_html__('Activate the PDF for WooCommerce plugin to start using all of Cart PDF plugin’s features.', 'cart-pdf-for-woocommerce') . '</p>';
        $message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', $activation_url, esc_html__('Activate Now', 'cart-pdf-for-woocommerce')) . '</p>';
    } else {
        if (! current_user_can('install_plugins')) {
            return;
        }
        $install_url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=pdf-for-woocommerce'), 'install-plugin_pdf-for-woocommerce');
        $message = '<h3>' . esc_html__('Cart PDF plugin requires installing the PDF for WooCommerce plugin', 'cart-pdf-for-woocommerce') . '</h3>';
        $message .= '<p>' . esc_html__('Install and activate the PDF for WooCommerce to access all the Pro features.', 'cart-pdf-for-woocommerce') . '</p>';
        $message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', $install_url, esc_html__('Install Now', 'cart-pdf-for-woocommerce')) . '</p>';
    }
    yeeaddons_setup_pdf_woo_cart_load_plugin_print_error($message);
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_print_error($message)
{
    if (! $message) {
        return;
    }
    // PHPCS - $message should not be escaped
    echo '<div class="error">' . $message . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_is_yeemail_installed()
{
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
            "1.0.1",
            true
        );
    }
}

/**
 * Intercept YeePDF shortcodes during the PDF preview/download request
 * to display customer information filled on the checkout page.
 */
add_filter('pre_do_shortcode_tag', 'yeeaddons_cart_pdf_override_checkout_shortcodes', 10, 4);
function yeeaddons_cart_pdf_override_checkout_shortcodes($return, $tag, $attr, $m)
{
    // Only intercept when we are in a YeePDF preview/download context
    if (!isset($_GET['pdf_preview'])) {
        return $return;
    }

    // Map of shortcode tags to checkout field keys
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
        if (isset($_GET[$field_key])) {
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
        if (isset($_GET[$field_key])) {
            return sanitize_text_field(wp_unslash($_GET[$field_key]));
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
        $html .= wp_kses_post($formatted ? $formatted : __('N/A', 'woocommerce'));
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
        $html .= wp_kses_post($formatted ? $formatted : __('N/A', 'woocommerce'));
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
        $billing_html .= wp_kses_post($billing_formatted ? $billing_formatted : __('N/A', 'woocommerce'));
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
        $shipping_html .= wp_kses_post($shipping_formatted ? $shipping_formatted : __('N/A', 'woocommerce'));
        if ($shipping_phone) {
            $shipping_html .= '<br />' . wc_make_phone_clickable($shipping_phone);
        }
        $shipping_html .= '</div>';

        $html = '<table class="addresses" cellspacing="0" cellpadding="0" style="width: 100%; vertical-align: top; margin-bottom: 40px;" border="0">';
        $html .= '<tr>';
        $html .= '<td class="address-billing" style="text-align: left; font-family: \'Helvetica Neue\', Helvetica, Roboto, Arial, sans-serif; border:0; padding:0;" valign="top" width="50%">';
        $html .= '<h2>' . esc_html__('Billing address', 'woocommerce') . '</h2>';
        $html .= $billing_html;
        $html .= '</td>';

        $shipping_first_name = $get_val('shipping_first_name');
        $shipping_country = $get_val('shipping_country');
        if ($shipping_first_name || $shipping_country) {
            $html .= '<td class="address-shipping" style="text-align: left; font-family: \'Helvetica Neue\', Helvetica, Roboto, Arial, sans-serif; border:0; padding:0;" valign="top" width="50%">';
            $html .= '<h2>' . esc_html__('Shipping address', 'woocommerce') . '</h2>';
            $html .= $shipping_html;
            $html .= '</td>';
        }
        $html .= '</tr>';
        $html .= '</table>';

        return $html;
    }

    return $return;
}
