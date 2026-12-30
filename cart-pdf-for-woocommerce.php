<?php
/*
Plugin Name: Cart PDF - Quote PDF for WooCommerce + Drag and Drop Template Builder
Description: Generate and download a WooCommerce cart PDF with full product details and pricing.
Author: add-ons.org
Version: 2.1.0
Requires Plugins: woocommerce, pdf-for-woocommerce
Text Domain: cart-pdf-for-woocommerce
Author URI: https://add-ons.org/
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
define('YEEADDONS_CART_PDF_VERSION', '2.1.0');
define('YEEADDONS_CART_PDF_PLUGIN_URL', plugin_dir_url(__FILE__));
define('YEEADDONS_CART_PDF_PLUGIN_PATH', plugin_dir_path(__FILE__));

/**
 * WooCommerce feature compatibility: the plugin stores nothing on orders (HPOS) and ships a block for the
 * block-based Cart and Checkout.
 */
add_action('before_woocommerce_init', 'yeeaddons_cart_pdf_declare_wc_compatibility');
function yeeaddons_cart_pdf_declare_wc_compatibility()
{
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
}

/**
 * True when the PDF engine (PDF for WooCommerce) is loaded. Without it there is nothing to download.
 */
function yeeaddons_cart_pdf_is_ready()
{
    // The PDF builder, and the cart tags of PDF for WooCommerce (the builder alone also ships with other plugins).
    return (bool) apply_filters('yeeaddons_cart_pdf_is_ready', class_exists('Yeepdf_Create_PDF') && class_exists('Yeepdf_Addons_Woocommerce_Shortcodes'));
}

/**
 * Default PDF template of the store.
 */
function yeeaddons_cart_pdf_get_default_template_id()
{
    return absint(get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', 0)));
}

/**
 * Link of a PDF: the live cart, one product ("product_id") or one saved quote ("cart_quote_id").
 * The file gets a readable name instead of "pdf_name.pdf".
 *
 * @param int   $template_id PDF template.
 * @param array $args        Extra query arguments.
 * @return string
 */
function yeeaddons_cart_pdf_get_pdf_url($template_id, $args = array())
{
    $query = array_merge(array(
        'pdf_preview' => 'preview',
        'preview'     => 1,
        'id'          => $template_id,
    ), $args);

    if (empty($query['pdf_name'])) {
        $name = 'cart-quote';
        if (!empty($query['cart_quote_id'])) {
            $name = 'quote-' . absint($query['cart_quote_id']);
        } elseif (!empty($query['product_id'])) {
            $slug = get_post_field('post_name', absint($query['product_id']));
            $name = 'quote-' . ($slug ? $slug : absint($query['product_id']));
        }
        $query['pdf_name'] = sanitize_file_name(apply_filters('yeeaddons_cart_pdf_file_name', $name, $query));
    }

    $query['_wpnonce'] = wp_create_nonce('yeepdf');

    // A plain URL (escape it with esc_url() when it is printed). The address ends with "/" so that the web
    // server does not answer with a redirect, which would drop the details posted from the checkout page.
    return add_query_arg($query, home_url('/'));
}

/**
 * Simple limit per visitor address, kept in a transient.
 *
 * @param string $bucket What is counted ("quote", "pdf").
 * @param int    $max    Requests allowed in the window.
 * @param int    $window Seconds.
 * @return bool True when the visitor is over the limit.
 */
function yeeaddons_cart_pdf_rate_limited($bucket, $max, $window)
{
    $max = (int) apply_filters('yeeaddons_cart_pdf_rate_limit', $max, $bucket, $window);
    if ($max <= 0) {
        return false;
    }
    $ip   = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
    $key  = 'cart_pdf_rl_' . sanitize_key($bucket) . '_' . md5($ip);
    $now  = time();
    $data = get_transient($key);
    if (!is_array($data) || !isset($data['start'], $data['count']) || ($data['start'] + $window) <= $now) {
        $data = array('start' => $now, 'count' => 0);
    }
    if ($data['count'] >= $max) {
        return true;
    }
    $data['count']++;
    set_transient($key, $data, max(1, $data['start'] + $window - $now));
    return false;
}

/**
 * Quote that is being rendered inside this request (email attachment). 0 when none.
 * It replaces the "cart_quote_id" of the address when the PDF is not made through a link.
 *
 * @param int|null $set New value, or null to read.
 * @return int
 */
function yeeaddons_cart_pdf_render_quote_id($set = null)
{
    static $quote_id = 0;
    if (null !== $set) {
        $quote_id = absint($set);
    }
    return $quote_id;
}

/**
 * Secret key of one quote: it lets the customer who sent the request open the PDF of that quote only.
 */
function yeeaddons_cart_pdf_get_quote_key($quote_id, $create = true)
{
    $key = get_post_meta($quote_id, '_quote_key', true);
    if (empty($key) && $create) {
        $key = wp_generate_password(32, false);
        update_post_meta($quote_id, '_quote_key', $key);
    }
    return (string) $key;
}

/**
 * Quote id asked for in the address (0 when none, or when the id is not a quote).
 */
function yeeaddons_cart_pdf_requested_quote_id()
{
    $quote_id = 0;
    if (isset($_GET['cart_quote_id'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $quote_id = absint(wp_unslash($_GET['cart_quote_id'])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
    } elseif (isset($_GET['quote_id'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $quote_id = absint(wp_unslash($_GET['quote_id'])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }
    if ($quote_id > 0 && 'cart_quote' !== get_post_type($quote_id)) {
        $quote_id = 0;
    }
    return $quote_id;
}

/**
 * May the current visitor read this quote? Shop managers, or the holder of the quote's own key.
 * The "yeepdf" nonce is the same for every logged-out visitor, so it never opens a quote by itself.
 */
function yeeaddons_cart_pdf_can_view_quote($quote_id)
{
    $quote_id = absint($quote_id);
    if (!$quote_id || 'cart_quote' !== get_post_type($quote_id)) {
        return false;
    }
    if (current_user_can('manage_woocommerce')) {
        return true;
    }
    $key   = isset($_GET['quote_key']) ? sanitize_text_field(wp_unslash($_GET['quote_key'])) : ''; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $saved = get_post_meta($quote_id, '_quote_key', true);
    if ('' === $key || empty($saved) || 'publish' !== get_post_status($quote_id)) {
        return false;
    }
    return hash_equals((string) $saved, $key);
}

/**
 * A product a visitor may see: published (a variation: its parent too). Staff see what they can edit.
 *
 * @param int $product_id Product or variation id.
 * @return WC_Product|false
 */
function yeeaddons_cart_pdf_get_viewable_product($product_id)
{
    $product_id = absint($product_id);
    $product    = ($product_id && function_exists('wc_get_product')) ? wc_get_product($product_id) : false;
    if (!$product) {
        return false;
    }
    $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product_id;
    $visible  = 'publish' === $product->get_status() && 'publish' === get_post_status($check_id) && !post_password_required($check_id);
    if (!$visible && !current_user_can('edit_post', $check_id)) {
        return false;
    }
    return $product;
}

/**
 * Percentage with at most two decimals, for labels ("Discount (10%)").
 */
function yeeaddons_cart_pdf_format_percent($percent)
{
    return (string) (float) round((float) $percent, 2);
}

/**
 * Lines and totals of a quote for one product, with the prices the product page shows.
 *
 * @param int $product_id Product or variation id.
 * @param int $quantity   Quantity.
 * @return array|null Null when the product cannot be shown to this visitor.
 */
function yeeaddons_cart_pdf_get_product_quote_data($product_id, $quantity = 1)
{
    $product = yeeaddons_cart_pdf_get_viewable_product($product_id);
    if (!$product) {
        return null;
    }
    $quantity   = max(1, absint($quantity));
    $price_excl = (float) wc_get_price_excluding_tax($product);
    $price_incl = (float) wc_get_price_including_tax($product);
    $incl       = ('incl' === get_option('woocommerce_tax_display_shop'));
    $unit_price = $incl ? $price_incl : $price_excl;
    $subtotal   = $unit_price * $quantity;
    $tax_amount = $incl ? 0.0 : max(0, ($price_incl - $price_excl) * $quantity);

    $name = $product->get_name();
    if ($product->is_type('variation')) {
        $attributes = wc_get_formatted_variation($product, true, false, true);
        if (!empty($attributes)) {
            $name .= ' (' . wp_strip_all_tags($attributes) . ')';
        }
    }

    $image_url = '';
    if ($product->get_image_id()) {
        $image_url = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail');
    }

    return array(
        'cart_items' => array(
            array(
                'product_id'   => $product->is_type('variation') ? $product->get_parent_id() : $product->get_id(),
                'variation_id' => $product->is_type('variation') ? $product->get_id() : 0,
                'name'         => $name,
                'sku'          => $product->get_sku(),
                'unit_price'   => $unit_price,
                'quantity'     => $quantity,
                'subtotal'     => $subtotal,
                'image_url'    => $image_url ? $image_url : '',
            ),
        ),
        'subtotal_amount'  => $subtotal,
        'discount_percent' => 0,
        'discount_amount'  => 0,
        'tax_percent'      => ($subtotal > 0 && $tax_amount > 0) ? round($tax_amount / $subtotal * 100, 6) : 0,
        'tax_label'        => (function_exists('WC') && WC()->countries) ? WC()->countries->tax_or_vat() : 'Tax',
        'tax_amount'       => $tax_amount,
        'shipping_amount'  => 0,
        'total_amount'     => $subtotal + $tax_amount,
        'coupons'          => array(),
    );
}

/**
 * Lines and totals of a quote for the current cart: the same figures the cart page shows
 * (coupons, fees, taxes and shipping included), in the form the quote editor works with.
 *
 * @return array|null Null when the cart is empty.
 */
function yeeaddons_cart_pdf_get_cart_quote_data()
{
    if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) {
        return null;
    }
    $cart = WC()->cart;
    $cart->calculate_totals();
    $incl = $cart->display_prices_including_tax();

    $items    = array();
    $subtotal = 0.0;
    $discount = (float) $cart->get_discount_total() + ($incl ? (float) $cart->get_discount_tax() : 0.0);

    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        $_product = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $quantity = (int) $cart_item['quantity'];
        if (!$_product || $quantity < 1) {
            continue;
        }
        $line_total = isset($cart_item['line_subtotal']) ? (float) $cart_item['line_subtotal'] : (float) $_product->get_price() * $quantity;
        if ($incl && isset($cart_item['line_subtotal_tax'])) {
            $line_total += (float) $cart_item['line_subtotal_tax'];
        }
        $subtotal += $line_total;

        // Variation attributes and other item data (add-ons, uploads...) that are not part of the name already.
        $name = $_product->get_name();
        $meta = trim(wp_strip_all_tags(wc_get_formatted_cart_item_data($cart_item, true)));
        if ('' !== $meta) {
            $name .= ' (' . implode(', ', array_filter(array_map('trim', explode("\n", html_entity_decode($meta, ENT_QUOTES, 'UTF-8'))))) . ')';
        }

        $image_url = '';
        if ($_product->get_image_id()) {
            $image_url = wp_get_attachment_image_url($_product->get_image_id(), 'thumbnail');
        }

        $items[] = array(
            'product_id'   => isset($cart_item['product_id']) ? absint($cart_item['product_id']) : 0,
            'variation_id' => isset($cart_item['variation_id']) ? absint($cart_item['variation_id']) : 0,
            'name'         => $name,
            'sku'          => $_product->get_sku(),
            'unit_price'   => round($line_total / $quantity, 6),
            'quantity'     => $quantity,
            'subtotal'     => $line_total,
            'image_url'    => $image_url ? $image_url : '',
        );
    }

    // Fees are extra lines of the quote; a negative fee is a discount.
    foreach ($cart->get_fees() as $fee) {
        $fee_total = (float) $fee->total + ($incl ? (float) $fee->tax : 0.0);
        if ($fee_total < 0) {
            $discount += abs($fee_total);
            continue;
        }
        if ($fee_total > 0) {
            $subtotal += $fee_total;
            $items[]   = array(
                'product_id'   => 0,
                'variation_id' => 0,
                'name'         => $fee->name,
                'sku'          => '',
                'unit_price'   => $fee_total,
                'quantity'     => 1,
                'subtotal'     => $fee_total,
                'image_url'    => '',
            );
        }
    }

    if (empty($items)) {
        return null;
    }

    // Shipping is one amount in the quote, so it carries its own tax; "Tax" is the tax of the lines.
    $shipping   = (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
    $tax_amount = $incl ? 0.0 : max(0, (float) $cart->get_total_tax() - (float) $cart->get_shipping_tax());
    $after      = max(0, $subtotal - $discount);

    $tax_label  = WC()->countries ? WC()->countries->tax_or_vat() : 'Tax';
    $tax_totals = $incl ? array() : $cart->get_tax_totals();
    if (1 === count($tax_totals)) {
        $tax_total = reset($tax_totals);
        if (!empty($tax_total->label)) {
            $tax_label = $tax_total->label;
        }
    }

    return array(
        'cart_items'       => $items,
        'subtotal_amount'  => $subtotal,
        'discount_percent' => ($subtotal > 0 && $discount > 0) ? round(min(100, $discount / $subtotal * 100), 6) : 0,
        'discount_amount'  => $discount,
        'tax_percent'      => ($after > 0 && $tax_amount > 0) ? round($tax_amount / $after * 100, 6) : 0,
        'tax_label'        => $tax_label,
        'tax_amount'       => $tax_amount,
        'shipping_amount'  => $shipping,
        'total_amount'     => (float) $cart->get_total('edit'),
        'coupons'          => $cart->get_applied_coupons(),
    );
}

/**
 * Stored data of one quote.
 */
function yeeaddons_cart_pdf_get_quote_data($quote_id)
{
    $tax_label = get_post_meta($quote_id, '_tax_label', true);

    return array(
        'quote_id'         => absint($quote_id),
        'customer_name'    => get_post_meta($quote_id, '_customer_name', true),
        'customer_email'   => get_post_meta($quote_id, '_customer_email', true),
        'customer_phone'   => get_post_meta($quote_id, '_customer_phone', true),
        'customer_company' => get_post_meta($quote_id, '_customer_company', true),
        'customer_address' => get_post_meta($quote_id, '_customer_address', true),
        'customer_city'    => get_post_meta($quote_id, '_customer_city', true),
        'customer_message' => get_post_meta($quote_id, '_customer_message', true),
        'valid_until'      => get_post_meta($quote_id, '_valid_until', true),
        'cart_items'       => get_post_meta($quote_id, '_cart_items', true),
        'subtotal_amount'  => (float) get_post_meta($quote_id, '_subtotal_amount', true),
        'discount_percent' => (float) get_post_meta($quote_id, '_discount_percent', true),
        'discount_amount'  => (float) get_post_meta($quote_id, '_discount_amount', true),
        'tax_percent'      => (float) get_post_meta($quote_id, '_tax_percent', true),
        'tax_label'        => empty($tax_label) ? 'Tax' : $tax_label,
        'tax_amount'       => (float) get_post_meta($quote_id, '_tax_amount', true),
        'shipping_amount'  => (float) get_post_meta($quote_id, '_shipping_amount', true),
        'total_amount'     => (float) get_post_meta($quote_id, '_total_amount', true),
    );
}

/**
 * What the PDF of this request is about: a saved quote (quote_id > 0), one product (-1), the live cart
 * of the visitor (-2), or null when there is nothing to print (empty cart, preview in the builder).
 */
function yeeaddons_cart_pdf_get_document_data()
{
    static $cache = array();

    $quote_id = yeeaddons_cart_pdf_render_quote_id();
    if (!$quote_id) {
        $quote_id = yeeaddons_cart_pdf_requested_quote_id();
        if ($quote_id > 0 && !yeeaddons_cart_pdf_can_view_quote($quote_id)) {
            return null;
        }
    }
    if ($quote_id > 0) {
        return yeeaddons_cart_pdf_get_quote_data($quote_id);
    }

    if (isset($_GET['product_id']) && absint(wp_unslash($_GET['product_id'])) > 0) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $product_id = absint(wp_unslash($_GET['product_id'])); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $quantity   = isset($_GET['qty']) ? max(1, absint(wp_unslash($_GET['qty']))) : 1; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $key        = 'p' . $product_id . 'x' . $quantity;
        if (!array_key_exists($key, $cache)) {
            $data = yeeaddons_cart_pdf_get_product_quote_data($product_id, $quantity);
            if (is_array($data)) {
                $data = array_merge($data, array(
                    'quote_id'         => -1,
                    'customer_name'    => '',
                    'customer_email'   => '',
                    'customer_phone'   => '',
                    'customer_company' => '',
                    'customer_address' => '',
                    'customer_city'    => '',
                    'customer_message' => '',
                    'valid_until'      => gmdate('Y-m-d', strtotime('+30 days')),
                ));
            }
            $cache[$key] = $data;
        }
        return $cache[$key];
    }

    // The live cart of the visitor: the same lines and totals a quote request would save, so the PDF of the
    // cart and the PDF of the quote look the same. The customer details keep coming from the checkout fields.
    if (!is_admin() && function_exists('WC') && WC()->cart && !WC()->cart->is_empty() && apply_filters('yeeaddons_cart_pdf_cart_uses_quote_layout', true)) {
        $data = yeeaddons_cart_pdf_get_cart_quote_data();
        if (is_array($data)) {
            return array_merge($data, array(
                'quote_id'         => -2,
                'customer_name'    => '',
                'customer_email'   => '',
                'customer_phone'   => '',
                'customer_company' => '',
                'customer_address' => '',
                'customer_city'    => '',
                'customer_message' => '',
                'valid_until'      => '',
            ));
        }
    }

    return null;
}

/**
 * Tags about the customer (name, address, contact, note).
 */
function yeeaddons_cart_pdf_is_customer_tag($tag)
{
    if (0 === strpos($tag, 'yeepdf_woo_billing_') || 0 === strpos($tag, 'yeepdf_woo_shipping_')) {
        return true;
    }
    return in_array($tag, array(
        'yeepdf_woo_customer_note',
        'yeepdf_woo_order_billing',
        'yeepdf_woo_order_shipping',
        'yeepdf_woo_order_addresses',
    ), true);
}

/**
 * Tags the live cart PDF prints from the cart itself (number, date, lines and totals).
 * Every other tag of a cart PDF is left to the checkout fields or to PDF for WooCommerce.
 */
function yeeaddons_cart_pdf_is_cart_document_tag($tag)
{
    return in_array($tag, array(
        'yeepdf_woo_order_id',
        'yeepdf_woo_order_number',
        'yeepdf_woo_order_date',
        'yeepdf_woo_order_items',
        'yeepdf_woo_order_detail',
        'yeepdf_woo_cart_product',
        'yeepdf_woo_cart_items',
        'yeepdf_woo_order_total_detail',
        'yeepdf_woo_cart_totals',
        'yeepdf_woo_order_totals',
        'yeepdf_woo_cart_total_detail',
    ), true);
}

/**
 * A value typed by a visitor must not run as a shortcode when the builder parses the document again.
 */
function yeeaddons_cart_pdf_escape_shortcodes($html)
{
    if (!is_string($html) || false === strpos($html, '[')) {
        return $html;
    }
    if (method_exists('Yeepdf_Create_PDF', 'escape_shortcodes')) {
        return Yeepdf_Create_PDF::escape_shortcodes($html);
    }
    return str_replace('[', '&#91;', $html);
}

/**
 * Checks every PDF link of this plugin before the builder draws it:
 * who may read a quote, which products may be shown, how often a visitor may ask.
 * Order documents ("woo_order") are checked by PDF for WooCommerce itself.
 */
add_action('template_redirect', 'yeeaddons_cart_pdf_guard_pdf_request', 1);
function yeeaddons_cart_pdf_guard_pdf_request()
{
    /* phpcs:disable WordPress.Security.NonceVerification.Recommended */
    if (!isset($_GET['pdf_preview']) || !empty($_GET['woo_order'])) {
        return;
    }
    nocache_headers();

    $is_manager = current_user_can('manage_woocommerce');
    $quote_id   = yeeaddons_cart_pdf_requested_quote_id();
    if ($quote_id > 0 && !yeeaddons_cart_pdf_can_view_quote($quote_id)) {
        wp_die(esc_html__('You are not allowed to view this quote.', 'cart-pdf-for-woocommerce'), '', array('response' => 403));
    }

    if (!$quote_id && isset($_GET['product_id']) && absint(wp_unslash($_GET['product_id'])) > 0) {
        if (!yeeaddons_cart_pdf_get_viewable_product(absint(wp_unslash($_GET['product_id'])))) {
            wp_die(esc_html__('This product is not available.', 'cart-pdf-for-woocommerce'), '', array('response' => 404));
        }
    }

    // A quote that may be seen (shop manager, or the key of the quote) is printed here: the page of the
    // builder asks for a nonce, which stops working within a day and would break the link kept by the customer.
    if ($quote_id > 0 && apply_filters('yeeaddons_cart_pdf_serve_quote_pdf', true, $quote_id)) {
        if (!$is_manager && yeeaddons_cart_pdf_rate_limited('pdf', 30, 10 * MINUTE_IN_SECONDS)) {
            wp_die(esc_html__('Too many requests. Please try again in a few minutes.', 'cart-pdf-for-woocommerce'), '', array('response' => 429));
        }
        yeeaddons_cart_pdf_output_quote_pdf($quote_id);
        exit;
    }

    if ($is_manager) {
        return;
    }

    // The link of a cached page carries an old nonce: say so instead of showing a blank page.
    $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '';
    if (!wp_verify_nonce($nonce, 'yeepdf') && !current_user_can('edit_posts')) {
        wp_die(esc_html__('This link has expired. Please go back, reload the page and try again.', 'cart-pdf-for-woocommerce'), '', array('response' => 403));
    }

    if (yeeaddons_cart_pdf_rate_limited('pdf', 30, 10 * MINUTE_IN_SECONDS)) {
        wp_die(esc_html__('Too many requests. Please try again in a few minutes.', 'cart-pdf-for-woocommerce'), '', array('response' => 429));
    }
    /* phpcs:enable WordPress.Security.NonceVerification.Recommended */

    // The cart PDF prints shipping from the calculated packages: they only exist after the totals are calculated.
    if (!$quote_id && function_exists('WC') && WC()->cart && !WC()->cart->is_empty()) {
        WC()->cart->calculate_totals();
    }
}

/**
 * Send the PDF of a quote to the browser. The caller has checked that the visitor may see it.
 */
function yeeaddons_cart_pdf_output_quote_pdf($quote_id)
{
    /* phpcs:disable WordPress.Security.NonceVerification.Recommended */
    $quote_id    = absint($quote_id);
    $template_id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
    if (!$template_id || 'yeepdf' !== get_post_type($template_id)) {
        $template_id = absint(get_post_meta($quote_id, '_template_id', true));
    }
    if (!$template_id || 'yeepdf' !== get_post_type($template_id)) {
        $template_id = yeeaddons_cart_pdf_get_default_template_id();
    }
    if (!$template_id || !yeeaddons_cart_pdf_is_ready()) {
        wp_die(esc_html__('The PDF of this quote is not available.', 'cart-pdf-for-woocommerce'), '', array('response' => 404));
    }

    $name = isset($_GET['pdf_name']) ? sanitize_file_name(sanitize_text_field(wp_unslash($_GET['pdf_name']))) : '';
    $name = preg_replace('/\.pdf$/i', '', (string) $name);
    if ('' === $name) {
        $name = 'quote-' . $quote_id;
    }

    yeeaddons_cart_pdf_render_quote_id($quote_id);
    Yeepdf_Create_PDF::pdf_creator_preview(array(
        'id_template' => $template_id,
        'type'        => isset($_GET['download']) ? 'download' : 'preview',
        'name'        => $name,
    ));
    yeeaddons_cart_pdf_render_quote_id(0);
    /* phpcs:enable WordPress.Security.NonceVerification.Recommended */
}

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
                yeeaddons_cart_pdf_auto_insert_cart_block($id_template);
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
            yeeaddons_cart_pdf_auto_insert_cart_block($template_id);
        }
    }
}

add_action('admin_init', 'yeeaddons_cart_pdf_check_and_insert_block');
function yeeaddons_cart_pdf_check_and_insert_block()
{
    // Editing the Cart page is a job for a shop manager in wp-admin, never for a visitor's AJAX request.
    if (wp_doing_ajax() || !current_user_can('manage_woocommerce')) {
        return;
    }
    $template_id = get_option("yeepdf_woocommerce_cart_setup");
    if ($template_id) {
        $already_checked = get_option('_yeepdf_cart_block_auto_inserted');
        if (!$already_checked) {
            yeeaddons_cart_pdf_auto_insert_cart_block($template_id);
            update_option('_yeepdf_cart_block_auto_inserted', 1);
        }
    }
}

/**
 * Automatically insert yee-block/yee-pdf into the WooCommerce Cart Block
 * placed next to Express Checkout (woocommerce/cart-express-payment-block).
 */
function yeeaddons_cart_pdf_auto_insert_cart_block($template_id, $label = '')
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

        // No label by default: the buttons then follow the labels of the settings page.
        $attrs = array(
            'yeepdf_template_id' => (string) $template_id,
        );
        if ('' !== (string) $label) {
            $attrs['yeepdf_title'] = $label;
        }
        $new_pdf_block = array(
            'blockName'    => 'yee-block/yee-pdf',
            'attrs'        => $attrs,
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
    // Versions before 7.3.0 do not protect the document against shortcodes typed by a visitor.
    if (! method_exists('Yeepdf_Create_PDF', 'escape_shortcodes')) {
        add_action('admin_notices', "yeeaddons_setup_pdf_woo_cart_load_plugin_old_version");
    }
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_old_version()
{
    if (! current_user_can('update_plugins')) {
        return;
    }
    $message = '<p>' . esc_html__('Cart PDF needs PDF for WooCommerce 7.3.0 or newer. Please update PDF for WooCommerce.', 'cart-pdf-for-woocommerce') . '</p>';
    yeeaddons_setup_pdf_woo_cart_load_plugin_print_error($message);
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
 * Enqueue a jQuery script on the checkout page: the name and address typed in the checkout form
 * are sent with the PDF request (in the request body, not in the address) so the PDF can print them.
 */
add_action('wp_enqueue_scripts', 'yeeaddons_cart_pdf_enqueue_checkout_script');
function yeeaddons_cart_pdf_enqueue_checkout_script()
{
    if (!function_exists('is_checkout') || !yeeaddons_cart_pdf_is_ready()) {
        return;
    }
    if (is_checkout() && !is_order_received_page()) {
        wp_enqueue_script(
            'yeeaddons-cart-pdf-checkout',
            plugins_url('block/checkout-pdf.js', __FILE__),
            array('jquery'),
            YEEADDONS_CART_PDF_VERSION,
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
    if (!is_string($tag) || 0 !== strpos($tag, 'yeepdf_woo_')) {
        return $return;
    }

    if (!yeeaddons_cart_pdf_render_quote_id()) {
        // Only intercept when we are in a YeePDF preview/download context
        if (!isset($_GET['pdf_preview'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return $return;
        }
        // Order documents (invoice, packing slip...) belong to PDF for WooCommerce: their data is the order's.
        if (!empty($_GET['woo_order'])) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return $return;
        }
    }

    $value = yeeaddons_cart_pdf_get_shortcode_value($return, $tag);
    if ($value !== $return && is_string($value)) {
        $value = yeeaddons_cart_pdf_escape_shortcodes($value);
    }
    return $value;
}

/**
 * Value of one YeePDF tag for a saved quote, a single product or the live cart of the visitor.
 */
function yeeaddons_cart_pdf_get_shortcode_value($return, $tag)
{
    // 1. Check if rendering for a specific Quote Request or a single product
    $quote_id = 0;
    $document = yeeaddons_cart_pdf_get_document_data();

    if (is_array($document)) {
        $quote_id         = $document['quote_id'];
        $customer_name    = $document['customer_name'];
        $customer_email   = $document['customer_email'];
        $customer_phone   = $document['customer_phone'];
        $customer_company = $document['customer_company'];
        $customer_address = $document['customer_address'];
        $customer_city    = $document['customer_city'];
        $customer_message = $document['customer_message'];
        $valid_until      = $document['valid_until'];
        $cart_items       = $document['cart_items'];
        $subtotal_amount  = $document['subtotal_amount'];
        $discount_percent = $document['discount_percent'];
        $discount_amount  = $document['discount_amount'];
        $tax_percent      = $document['tax_percent'];
        $tax_label        = $document['tax_label'];
        $tax_amount       = $document['tax_amount'];
        $shipping_amount  = $document['shipping_amount'];
        $total_amount     = $document['total_amount'];
    }

    // A saved quote answers every tag from its own data. The PDF of one product answers all but the customer tags,
    // and the PDF of the live cart only its number, date, lines and totals: the customer is the visitor
    // (checkout fields or account), handled below.
    $own_data = ($quote_id > 0)
        || (-1 === $quote_id && !yeeaddons_cart_pdf_is_customer_tag($tag))
        || (-2 === $quote_id && yeeaddons_cart_pdf_is_cart_document_tag($tag));

    if ($own_data) {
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
                return esc_html($customer_name);

            case 'yeepdf_woo_billing_email':
                return esc_html($customer_email);

            case 'yeepdf_woo_billing_phone':
            case 'yeepdf_woo_shipping_phone':
                return esc_html($customer_phone);

            case 'yeepdf_woo_billing_company':
            case 'yeepdf_woo_shipping_company':
                return esc_html($customer_company);

            case 'yeepdf_woo_billing_address_1':
            case 'yeepdf_woo_shipping_address_1':
                return esc_html($customer_address);

            case 'yeepdf_woo_billing_city':
            case 'yeepdf_woo_shipping_city':
                return esc_html($customer_city);

            case 'yeepdf_woo_customer_note':
                return nl2br(esc_html($customer_message));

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
                            printf(esc_html__('Discount (%s%%)', 'cart-pdf-for-woocommerce'), esc_html(yeeaddons_cart_pdf_format_percent($discount_percent))); 
                            ?></th>
                            <td style="text-align: right; padding: 7px 12px; border: none; border-bottom: 1px solid #f1f5f9;">-<?php echo wp_kses_post(wc_price($discount_amount)); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($tax_amount > 0) : ?>
                        <tr>
                            <th style="text-align: right; padding: 7px 12px; font-weight: 600; color: #475569; border: none; border-bottom: 1px solid #f1f5f9;"><?php 
                            /* translators: %1$s: tax label, %2$s: tax percentage */
                            printf(esc_html__('%1$s (%2$s%%):', 'cart-pdf-for-woocommerce'), esc_html($tax_label), esc_html(yeeaddons_cart_pdf_format_percent($tax_percent))); 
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

        // A quote has no other customer field: never fall back to the profile of whoever opens the PDF.
        if (0 === strpos($tag, 'yeepdf_woo_billing_') || 0 === strpos($tag, 'yeepdf_woo_shipping_')) {
            return '';
        }

        return $return;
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

    // Check if there is any checkout data available in the request (sent by the checkout page) or the session
    /* phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing */
    $has_data = false;
    foreach ($shortcode_map as $sc => $field_key) {
        if (isset($_POST[$field_key]) || isset($_GET[$field_key])) {
            $has_data = true;
            break;
        }
    }

    if (!$has_data && function_exists('WC') && WC()->customer && is_a(WC()->customer, 'WC_Customer')) {
        if (WC()->customer->get_billing_first_name() || WC()->customer->get_billing_email()) {
            $has_data = true;
        }
    }

    // A visitor who has not given any detail yet: print nothing, not the sample customer of the builder.
    if (!$has_data) {
        $customer_tags = array(
            'yeepdf_woo_billing_fullname',
            'yeepdf_woo_shipping_fullname',
            'yeepdf_woo_billing_address',
            'yeepdf_woo_order_billing',
            'yeepdf_woo_shipping_address',
            'yeepdf_woo_order_shipping',
            'yeepdf_woo_order_addresses',
        );
        if (isset($shortcode_map[$tag]) || in_array($tag, $customer_tags, true)) {
            return '';
        }
        return $return;
    }

    // Helper function to retrieve the field value safely
    $get_val = function ($field_key) {
        if (isset($_POST[$field_key])) {
            return sanitize_text_field(wp_unslash($_POST[$field_key]));
        }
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
    /* phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing */

    // Override logic based on the requested shortcode tag
    if (isset($shortcode_map[$tag])) {
        return esc_html($get_val($shortcode_map[$tag]));
    }

    if ($tag === 'yeepdf_woo_billing_fullname') {
        return esc_html(trim($get_val('billing_first_name') . ' ' . $get_val('billing_last_name')));
    }

    if ($tag === 'yeepdf_woo_shipping_fullname') {
        return esc_html(trim($get_val('shipping_first_name') . ' ' . $get_val('shipping_last_name')));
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
