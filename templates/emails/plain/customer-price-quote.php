<?php
/**
 * Plain text Customer Price Quote email
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/customer-price-quote.php.
 *
 * @package Cart_PDF_For_WooCommerce
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}
/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound */
echo "= " . esc_html($email_heading) . " =\n\n";

/* translators: %s: Customer Name or General greeting. */
echo sprintf(esc_html__('Hello %s,', 'cart-pdf-for-woocommerce'), esc_html(!empty($customer_name) ? $customer_name : __('Customer', 'cart-pdf-for-woocommerce'))) . "\n\n";
/* translators: %1$d: Quote ID, %2$s: Blog Name */
echo sprintf(esc_html__('Thank you for your interest! Below are the details for Price Quote #%1$d requested from %2$s.', 'cart-pdf-for-woocommerce'), (int) $quote_id, esc_html($blogname)) . "\n\n";

echo "----------------------------------------\n\n";

if (!empty($cart_items) && is_array($cart_items)) {
    foreach ($cart_items as $item) {
        $i_name  = !empty($item['name']) ? $item['name'] : __('Product', 'cart-pdf-for-woocommerce');
        $i_qty   = isset($item['quantity']) ? (int) $item['quantity'] : 1;
        $i_price = isset($item['unit_price']) ? (float) $item['unit_price'] : 0.0;
        $i_tot   = isset($item['subtotal']) ? (float) $item['subtotal'] : ($i_price * $i_qty);
        $i_sku   = !empty($item['sku']) ? ' (SKU: ' . $item['sku'] . ')' : '';

        echo esc_html($i_name) . esc_html($i_sku) . ' X ' . (int) $i_qty . ' = ' . esc_html(wp_strip_all_tags(wc_price($i_tot))) . "\n";
    }
}

echo "\n----------------------------------------\n\n";

echo esc_html__('Subtotal:', 'woocommerce') . ' ' . esc_html(wp_strip_all_tags(wc_price($subtotal_amount))) . "\n"; //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch

if ($discount_amount > 0 || $discount_percent > 0) {
    /* translators: %s: Discount percentage */
    echo sprintf(esc_html__('Discount (%s%%):', 'cart-pdf-for-woocommerce'), esc_html($discount_percent)) . ' -' . esc_html(wp_strip_all_tags(wc_price($discount_amount))) . "\n";
}

if ($tax_amount > 0) {
    /* translators: %1$s: Tax label, %2$s: Tax percentage */
    echo sprintf(esc_html__('%1$s (%2$s%%):', 'cart-pdf-for-woocommerce'), esc_html($tax_label), esc_html($tax_percent)) . ' +' . esc_html(wp_strip_all_tags(wc_price($tax_amount))) . "\n";
}

if ($shipping_amount > 0) {
    echo esc_html__('Shipping:', 'woocommerce') . ' +' . esc_html(wp_strip_all_tags(wc_price($shipping_amount))) . "\n"; //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
}

echo esc_html__('Total:', 'woocommerce') . ' ' . esc_html(wp_strip_all_tags(wc_price($total_amount))) . "\n\n"; //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch

if (!empty($valid_until)) {
    /* translators: %s: Valid until date */
    echo sprintf(esc_html__('Valid until: %s', 'cart-pdf-for-woocommerce'), esc_html(date_i18n(get_option('date_format'), strtotime($valid_until)))) . "\n\n";
}

if (!empty($customer_message)) {
    echo esc_html__('Your Note / Special Request:', 'cart-pdf-for-woocommerce') . "\n" . esc_html($customer_message) . "\n\n";
}

if ($additional_content) {
    echo "\n" . esc_html($additional_content) . "\n\n";
}

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

echo esc_html(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text'))); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound */