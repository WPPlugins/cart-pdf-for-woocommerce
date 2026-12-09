<?php
if (!defined('ABSPATH')) {
    exit;
}
/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound */
// Check global visibility conditions (user roles, login status, min/max cart total, empty cart)
if (class_exists('Yeeaddons_Cart_PDF_Woocommerce_Backend') && !Yeeaddons_Cart_PDF_Woocommerce_Backend::is_button_visible()) {
    return;
}

$enable_download = isset($attributes['enable_download_pdf']) ? (bool) $attributes['enable_download_pdf'] : true;
$download_label  = !empty($attributes['yeepdf_title']) ? $attributes['yeepdf_title'] : get_option('cart_pdf_button_label', __('Download quote PDF', 'cart-pdf-for-woocommerce'));
$template_id     = !empty($attributes['yeepdf_template_id']) ? $attributes['yeepdf_template_id'] : get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', ''));

$enable_quote    = isset($attributes['enable_request_quote']) ? (bool) $attributes['enable_request_quote'] : ('yes' === get_option('cart_pdf_quote_enable', 'yes'));
$quote_label     = !empty($attributes['quote_button_label']) ? $attributes['quote_button_label'] : get_option('cart_pdf_quote_button_label', __('Request a quote', 'cart-pdf-for-woocommerce'));

if (!$enable_download && !$enable_quote) {
    return;
}

if (!empty($template_id)) {
    $url = add_query_arg(array(
        'pdf_preview' => 'preview',
        'preview'     => 1,
        'id'          => $template_id,
    ), get_home_url());
    $nonce_url = wp_nonce_url($url, 'yeepdf');
    ?>
    <div class="yeepdf-buttons-container <?php echo ($enable_download && $enable_quote) ? 'dual-buttons' : 'single-button'; ?>">
        <?php if ($enable_download) : ?>
            <a class="yeepdf-btn-download-pdf" href="<?php echo esc_url($nonce_url); ?>" download><?php echo esc_html($download_label); ?></a>
        <?php endif; ?>

        <?php if ($enable_quote) : ?>
            <a class="yeepdf-btn-request-quote yeepdf-trigger-quote-modal" href="#cart-pdf-quote-modal"><?php echo esc_html($quote_label); ?></a>
        <?php endif; ?>
    </div>
    <?php
} else {
    if (is_user_logged_in() && current_user_can('manage_options')) {
        ?>
        <div class="yeepdf-button-download">
            <span style="color: #d63638; font-size: 13px;"><?php esc_html_e('Please configure a PDF template in WooCommerce > Settings > Cart PDF & Quote.', 'cart-pdf-for-woocommerce'); ?></span>
        </div>
        <?php
    }
}
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound */