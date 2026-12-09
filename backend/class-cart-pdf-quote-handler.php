<?php
/**
 * Frontend Quote Request Modal & AJAX Handler.
 *
 * @package Cart_PDF_For_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Yeeaddons_Cart_PDF_Quote_Handler
{
    public function __construct()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_footer', array($this, 'render_quote_modal'));

        // AJAX handlers for logged-in and guest users
        add_action('wp_ajax_yeeaddons_submit_quote_request', array($this, 'handle_ajax_quote_request'));
        add_action('wp_ajax_nopriv_yeeaddons_submit_quote_request', array($this, 'handle_ajax_quote_request'));
    }

    /**
     * Enqueue styles and scripts on Cart and Checkout pages.
     */
    public function enqueue_assets()
    {
        if (is_cart() || is_checkout() || is_product()) {
            wp_enqueue_style(
                'cart-pdf-quote-css',
                YEEADDONS_CART_PDF_PLUGIN_URL . 'backend/css/quote-modal.css',
                array(),
                '1.2.0'
            );

            wp_enqueue_script(
                'cart-pdf-quote-js',
                YEEADDONS_CART_PDF_PLUGIN_URL . 'backend/js/quote-modal.js',
                array('jquery'),
                '1.2.0',
                true
            );

            wp_localize_script('cart-pdf-quote-js', 'cart_pdf_quote_params', array(
                'ajax_url'   => admin_url('admin-ajax.php'),
                'nonce'      => wp_create_nonce('cart_pdf_quote_nonce'),
                'submitting' => __('Sending your request...', 'cart-pdf-for-woocommerce'),
            ));
        }
    }

    /**
     * Render the Quote Request Modal in footer.
     */
    public function render_quote_modal()
    {
        if (!is_cart() && !is_checkout() && !is_product()) {
            return;
        }

        $enabled = get_option('cart_pdf_quote_enable', 'yes');
        if ('yes' !== $enabled) {
            return;
        }

        $modal_title   = get_option('cart_pdf_quote_modal_title', __('Request a Price Quote', 'cart-pdf-for-woocommerce'));
        $modal_desc    = get_option('cart_pdf_quote_modal_desc', __('Please fill in your contact information below. We will send you an official price quote for your cart.', 'cart-pdf-for-woocommerce'));
        $field_phone   = get_option('cart_pdf_quote_field_phone', 'optional');
        $field_company = get_option('cart_pdf_quote_field_company', 'optional');
        $field_message = get_option('cart_pdf_quote_field_message', 'optional');
        $submit_label  = get_option('cart_pdf_quote_submit_label', __('Submit Quote Request', 'cart-pdf-for-woocommerce'));

        $current_user = wp_get_current_user();
        $user_name    = $current_user->exists() ? $current_user->display_name : '';
        $user_email   = $current_user->exists() ? $current_user->user_email : '';

        // Get template ID
        $template_id = get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', ''));
        ?>
        <div id="cart-pdf-quote-modal" class="cart-pdf-modal-overlay" style="display:none;" aria-hidden="true" role="dialog">
            <div class="cart-pdf-modal-container">
                <div class="cart-pdf-modal-header">
                    <div class="cart-pdf-modal-title-wrap">
                        <span class="dashicons dashicons-media-document cart-pdf-modal-icon"></span>
                        <h3 class="cart-pdf-modal-title"><?php echo esc_html($modal_title); ?></h3>
                    </div>
                    <button type="button" class="cart-pdf-modal-close" aria-label="<?php esc_attr_e('Close', 'cart-pdf-for-woocommerce'); ?>">&times;</button>
                </div>

                <div class="cart-pdf-modal-body">
                    <?php if (!empty($modal_desc)) : ?>
                        <p class="cart-pdf-modal-description"><?php echo esc_html($modal_desc); ?></p>
                    <?php endif; ?>

                    <div id="cart-pdf-quote-notice" class="cart-pdf-notice" style="display:none;"></div>

                    <form id="cart-pdf-quote-form" method="post">
                        <input type="hidden" name="action" value="yeeaddons_submit_quote_request">
                        <input type="hidden" name="template_id" value="<?php echo esc_attr($template_id); ?>">
                        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('cart_pdf_quote_nonce')); ?>">

                        <div class="cart-pdf-form-grid">
                            <div class="cart-pdf-form-group">
                                <label for="cart_pdf_name"><?php esc_html_e('Your Name', 'cart-pdf-for-woocommerce'); ?> <span class="required">*</span></label>
                                <input type="text" id="cart_pdf_name" name="customer_name" required value="<?php echo esc_attr($user_name); ?>" placeholder="<?php esc_attr_e('John Doe', 'cart-pdf-for-woocommerce'); ?>">
                            </div>

                            <div class="cart-pdf-form-group">
                                <label for="cart_pdf_email"><?php esc_html_e('Your Email', 'cart-pdf-for-woocommerce'); ?> <span class="required">*</span></label>
                                <input type="email" id="cart_pdf_email" name="customer_email" required value="<?php echo esc_attr($user_email); ?>" placeholder="<?php esc_attr_e('john@example.com', 'cart-pdf-for-woocommerce'); ?>">
                            </div>

                            <?php if ('disabled' !== $field_phone) : ?>
                                <div class="cart-pdf-form-group">
                                    <label for="cart_pdf_phone">
                                        <?php esc_html_e('Phone Number', 'cart-pdf-for-woocommerce'); ?>
                                        <?php if ('required' === $field_phone) : ?><span class="required">*</span><?php endif; ?>
                                    </label>
                                    <input type="tel" id="cart_pdf_phone" name="customer_phone" <?php echo ('required' === $field_phone) ? 'required' : ''; ?> placeholder="<?php esc_attr_e('+1 234 567 890', 'cart-pdf-for-woocommerce'); ?>">
                                </div>
                            <?php endif; ?>

                            <?php if ('disabled' !== $field_company) : ?>
                                <div class="cart-pdf-form-group">
                                    <label for="cart_pdf_company">
                                        <?php esc_html_e('Company Name', 'cart-pdf-for-woocommerce'); ?>
                                        <?php if ('required' === $field_company) : ?><span class="required">*</span><?php endif; ?>
                                    </label>
                                    <input type="text" id="cart_pdf_company" name="customer_company" <?php echo ('required' === $field_company) ? 'required' : ''; ?> placeholder="<?php esc_attr_e('Company / Organization', 'cart-pdf-for-woocommerce'); ?>">
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ('disabled' !== $field_message) : ?>
                            <div class="cart-pdf-form-group cart-pdf-full-width">
                                <label for="cart_pdf_message">
                                    <?php esc_html_e('Note / Special Requirements', 'cart-pdf-for-woocommerce'); ?>
                                    <?php if ('required' === $field_message) : ?><span class="required">*</span><?php endif; ?>
                                </label>
                                <textarea id="cart_pdf_message" name="customer_message" rows="3" <?php echo ('required' === $field_message) ? 'required' : ''; ?> placeholder="<?php esc_attr_e('Add any questions or specifications regarding your order...', 'cart-pdf-for-woocommerce'); ?>"></textarea>
                            </div>
                        <?php endif; ?>

                        <div class="cart-pdf-form-actions">
                            <button type="submit" id="cart-pdf-quote-submit-btn" class="button alt wc-forward wp-element-button cart-pdf-btn-submit">
                                <span class="btn-text"><?php echo esc_html($submit_label); ?></span>
                                <span class="btn-spinner" style="display:none;"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX handler for processing Quote Request.
     */
    public function handle_ajax_quote_request()
    {
        check_ajax_referer('cart_pdf_quote_nonce', 'nonce');

        $customer_name    = isset($_POST['customer_name']) ? sanitize_text_field(wp_unslash($_POST['customer_name'])) : '';
        $customer_email   = isset($_POST['customer_email']) ? sanitize_email(wp_unslash($_POST['customer_email'])) : '';
        $customer_phone   = isset($_POST['customer_phone']) ? sanitize_text_field(wp_unslash($_POST['customer_phone'])) : '';
        $customer_company = isset($_POST['customer_company']) ? sanitize_text_field(wp_unslash($_POST['customer_company'])) : '';
        $customer_message = isset($_POST['customer_message']) ? sanitize_textarea_field(wp_unslash($_POST['customer_message'])) : '';
        $template_id      = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;

        if (empty($customer_name) || empty($customer_email) || !is_email($customer_email)) {
            wp_send_json_error(array(
                'message' => __('Please provide a valid name and email address.', 'cart-pdf-for-woocommerce'),
            ));
        }

        $single_product_id  = isset($_POST['single_product_id']) ? absint($_POST['single_product_id']) : 0;
        $single_product_qty = isset($_POST['single_product_qty']) ? max(1, absint($_POST['single_product_qty'])) : 1;

        if (empty($template_id)) {
            $template_id = get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', 0));
        }

        // Build PDF Quote download URL
        $pdf_url = '';
        if ($template_id > 0) {
            $query_args = array(
                'pdf_preview' => 'preview',
                'preview'     => 1,
                'id'          => $template_id,
            );
            if ($single_product_id > 0) {
                $query_args['product_id'] = $single_product_id;
            }
            $raw_url = add_query_arg($query_args, get_home_url());
            $pdf_url = wp_nonce_url($raw_url, 'yeepdf');
        }

        $cart_items_data = array();
        $subtotal_calc   = 0;

        if ($single_product_id > 0) {
            // Single product quote
            $_product = wc_get_product($single_product_id);
            if ($_product) {
                $product_name   = $_product->get_name();
                $price_raw      = (float) $_product->get_price();
                $quantity       = $single_product_qty;
                $line_total     = $price_raw * $quantity;
                $subtotal_calc += $line_total;
                $sku            = $_product->get_sku();
                $image_url      = '';

                if ($_product->get_image_id()) {
                    $image_url = wp_get_attachment_image_url($_product->get_image_id(), 'thumbnail');
                }

                $cart_items_data[] = array(
                    'product_id'   => $single_product_id,
                    'variation_id' => $_product->is_type('variation') ? $single_product_id : 0,
                    'name'         => $product_name,
                    'sku'          => $sku,
                    'unit_price'   => $price_raw,
                    'quantity'     => $quantity,
                    'subtotal'     => $line_total,
                    'image_url'    => $image_url,
                );
            }
        } elseif (function_exists('WC') && WC()->cart && !WC()->cart->is_empty()) {
            // Full cart quote
            foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
                $_product     = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                $product_name = $_product ? $_product->get_name() : __('Product', 'cart-pdf-for-woocommerce');
                $price_raw    = $_product ? (float) $_product->get_price() : 0.0;
                $quantity     = (int) $cart_item['quantity'];
                $line_total   = $price_raw * $quantity;
                $subtotal_calc += $line_total;
                $sku          = $_product ? $_product->get_sku() : '';
                $image_url    = '';

                if ($_product && $_product->get_image_id()) {
                    $image_url = wp_get_attachment_image_url($_product->get_image_id(), 'thumbnail');
                }

                $cart_items_data[] = array(
                    'product_id'   => isset($cart_item['product_id']) ? $cart_item['product_id'] : 0,
                    'variation_id' => isset($cart_item['variation_id']) ? $cart_item['variation_id'] : 0,
                    'name'         => $product_name,
                    'sku'          => $sku,
                    'unit_price'   => $price_raw,
                    'quantity'     => $quantity,
                    'subtotal'     => $line_total,
                    'image_url'    => $image_url,
                );
            }
        }

        if (empty($cart_items_data)) {
            wp_send_json_error(array(
                'message' => __('No products found for this quote request. Please add products to cart or select a product.', 'cart-pdf-for-woocommerce'),
            ));
        }

        // Save Quote Request to CPT `cart_quote` (under WooCommerce > Quote Requests)
        $quote_post_id = wp_insert_post(array(
            'post_type'   => 'cart_quote',
            'post_title'  => 'Quote Request from ' . $customer_name,
            'post_status' => 'publish',
        ));

        if ($quote_post_id && !is_wp_error($quote_post_id)) {
            wp_update_post(array(
                'ID'         => $quote_post_id,
                'post_title' => '#' . $quote_post_id . ' ' . $customer_name,
            ));

            $valid_until = gmdate('Y-m-d', strtotime('+30 days'));

            update_post_meta($quote_post_id, '_customer_name', $customer_name);
            update_post_meta($quote_post_id, '_customer_email', $customer_email);
            update_post_meta($quote_post_id, '_customer_phone', $customer_phone);
            update_post_meta($quote_post_id, '_customer_company', $customer_company);
            update_post_meta($quote_post_id, '_customer_message', $customer_message);
            update_post_meta($quote_post_id, '_quote_status', 'pending');
            update_post_meta($quote_post_id, '_quote_is_read', '0');
            update_post_meta($quote_post_id, '_template_id', $template_id);
            update_post_meta($quote_post_id, '_cart_items', $cart_items_data);
            update_post_meta($quote_post_id, '_discount_percent', 0);
            update_post_meta($quote_post_id, '_tax_percent', 0);
            update_post_meta($quote_post_id, '_tax_label', 'Tax');
            update_post_meta($quote_post_id, '_shipping_amount', 0);
            update_post_meta($quote_post_id, '_subtotal_amount', $subtotal_calc);
            update_post_meta($quote_post_id, '_total_amount', $subtotal_calc);
            update_post_meta($quote_post_id, '_valid_until', $valid_until);
            update_post_meta($quote_post_id, '_pdf_url', $pdf_url);

            // Log initial Quote creation note
            if (class_exists('Yeeaddons_Cart_PDF_Quote_CPT')) {
                Yeeaddons_Cart_PDF_Quote_CPT::add_quote_note(
                    $quote_post_id,
                   sprintf(
                        /* translators: %1$s: customer name, %2$s: customer email, %3$d: number of items, %4$s: cart total */
                        __('Quote request submitted by customer %1$s (%2$s) with %3$d item(s). Cart total: %4$s.', 'cart-pdf-for-woocommerce'),
                        $customer_name,
                        $customer_email,
                        count($cart_items_data),
                        wp_strip_all_tags(wc_price($subtotal_calc))
                    ),
                    'Customer'
                );
            }
        }

        $success_msg = get_option('cart_pdf_quote_success_message', __('Thank you! Your quote request has been sent successfully. We will contact you soon.', 'cart-pdf-for-woocommerce'));

        wp_send_json_success(array(
            'message' => $success_msg,
            'pdf_url' => $pdf_url,
        ));
    }
}

new Yeeaddons_Cart_PDF_Quote_Handler();
