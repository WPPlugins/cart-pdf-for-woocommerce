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
     * The modal is printed in the footer of a page that shows a "Request a quote" button outside the
     * cart, checkout and product pages (shortcode).
     *
     * @var bool
     */
    private static $modal_required = false;

    /**
     * Is the quote request offered somewhere on the site?
     */
    public static function is_quote_enabled($product_id = 0)
    {
        $enabled = ('yes' === get_option('cart_pdf_quote_enable', 'yes'));
        if ($product_id) {
            // Product page buttons (their own switches), or the shortcode with the general switch.
            return 'yes' === get_option('cart_pdf_product_enable_quote', $enabled ? 'yes' : 'no')
                && ($enabled || 'yes' === get_option('cart_pdf_enable_product', 'no'));
        }
        return $enabled;
    }

    /**
     * Register the assets (enqueued only where the buttons are).
     */
    public static function register_assets()
    {
        if (wp_script_is('cart-pdf-quote-js', 'registered')) {
            return;
        }

        wp_register_style(
            'cart-pdf-quote-css',
            YEEADDONS_CART_PDF_PLUGIN_URL . 'backend/css/quote-modal.css',
            array('dashicons'),
            YEEADDONS_CART_PDF_VERSION
        );

        wp_register_script(
            'cart-pdf-quote-js',
            YEEADDONS_CART_PDF_PLUGIN_URL . 'backend/js/quote-modal.js',
            array('jquery'),
            YEEADDONS_CART_PDF_VERSION,
            true
        );

        wp_localize_script('cart-pdf-quote-js', 'cart_pdf_quote_params', array(
            'ajax_url'   => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('cart_pdf_quote_nonce'),
            'submitting' => __('Sending your request...', 'cart-pdf-for-woocommerce'),
            'error'      => __('Connection error. Please try again.', 'cart-pdf-for-woocommerce'),
            'download'   => __('Download PDF Quote', 'cart-pdf-for-woocommerce'),
        ));
    }

    /**
     * Load the assets on the current page.
     */
    public static function require_assets()
    {
        self::register_assets();
        wp_enqueue_style('cart-pdf-quote-css');
        wp_enqueue_script('cart-pdf-quote-js');
    }

    /**
     * Ask for the modal in the footer of the current page.
     */
    public static function require_modal()
    {
        self::$modal_required = true;
    }

    /**
     * Enqueue styles and scripts on Cart, Checkout and Product pages.
     */
    public function enqueue_assets()
    {
        self::register_assets();

        if (!yeeaddons_cart_pdf_is_ready()) {
            return;
        }

        // Product pages only when the buttons are switched on for them.
        if (is_cart() || is_checkout() || (is_product() && 'yes' === get_option('cart_pdf_enable_product', 'no'))) {
            self::require_assets();
        }
    }

    /**
     * Render the Quote Request Modal in footer.
     */
    public function render_quote_modal()
    {
        // Printed where a "Request a quote" button was printed (cart, checkout, product page, shortcode),
        // and on the block Cart / Checkout, whose buttons are drawn after this page was built.
        $on_block_page = (is_cart() || is_checkout()) && self::is_quote_enabled();
        if (!self::$modal_required && !$on_block_page) {
            return;
        }

        if (!yeeaddons_cart_pdf_is_ready()) {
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
        $template_id = yeeaddons_cart_pdf_get_default_template_id();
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
                        <?php // Honeypot: people never see or fill this field, bots do. ?>
                        <div style="position:absolute; left:-9999px; top:auto; width:1px; height:1px; overflow:hidden;" aria-hidden="true">
                            <label for="cart_pdf_website"><?php esc_html_e('Leave this field empty', 'cart-pdf-for-woocommerce'); ?></label>
                            <input type="text" id="cart_pdf_website" name="cart_pdf_website" value="" tabindex="-1" autocomplete="off">
                        </div>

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
        // A page from a cache can carry an old nonce: answer with a message instead of a bare "-1".
        if (!check_ajax_referer('cart_pdf_quote_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Your session has expired. Please reload the page and try again.', 'cart-pdf-for-woocommerce'),
            ), 403);
        }

        $is_manager = current_user_can('manage_woocommerce');

        // Bots fill the hidden field.
        if (!empty($_POST['cart_pdf_website'])) {
            wp_send_json_error(array(
                'message' => __('Your request could not be sent. Please try again.', 'cart-pdf-for-woocommerce'),
            ), 400);
        }

        $single_product_id  = isset($_POST['single_product_id']) ? absint($_POST['single_product_id']) : 0;
        $single_product_qty = isset($_POST['single_product_qty']) ? max(1, absint($_POST['single_product_qty'])) : 1;
        $variation_id       = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;

        // The request is only accepted where the store offers it (settings and display rules).
        if (!yeeaddons_cart_pdf_is_ready() || !self::is_quote_enabled($single_product_id) || !Yeeaddons_Cart_PDF_Woocommerce_Backend::is_button_visible($single_product_id)) {
            wp_send_json_error(array(
                'message' => __('Quote requests are not available right now.', 'cart-pdf-for-woocommerce'),
            ), 403);
        }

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

        // Fields of the form: a hidden field is not stored, a required one must be filled (the browser check can be skipped).
        $optional_fields = array(
            'phone'   => array($customer_phone, __('Phone Number', 'cart-pdf-for-woocommerce'), 40),
            'company' => array($customer_company, __('Company Name', 'cart-pdf-for-woocommerce'), 150),
            'message' => array($customer_message, __('Note / Special Requirements', 'cart-pdf-for-woocommerce'), 2000),
        );
        foreach ($optional_fields as $field_key => $field) {
            $mode = get_option('cart_pdf_quote_field_' . $field_key, 'optional');
            if ('disabled' === $mode) {
                $optional_fields[$field_key][0] = '';
            } elseif ('required' === $mode && '' === trim($field[0])) {
                wp_send_json_error(array(
                    /* translators: %s: field label */
                    'message' => sprintf(__('%s is a required field.', 'cart-pdf-for-woocommerce'), $field[1]),
                ));
            } elseif (function_exists('mb_substr')) {
                $optional_fields[$field_key][0] = mb_substr($field[0], 0, $field[2]);
            }
        }
        $customer_phone   = $optional_fields['phone'][0];
        $customer_company = $optional_fields['company'][0];
        $customer_message = $optional_fields['message'][0];
        if (function_exists('mb_substr')) {
            $customer_name = mb_substr($customer_name, 0, 150);
        }

        // The template is the store's choice: a posted id is only kept when it is a published PDF template.
        if (!$template_id || 'yeepdf' !== get_post_type($template_id) || 'publish' !== get_post_status($template_id)) {
            $template_id = yeeaddons_cart_pdf_get_default_template_id();
        }

        // Lines and totals: the selected product (and variation), or the cart as the customer sees it.
        if ($single_product_id > 0) {
            $quote_product_id = $single_product_id;
            if ($variation_id > 0) {
                $variation = wc_get_product($variation_id);
                if ($variation && $variation->is_type('variation') && (int) $variation->get_parent_id() === $single_product_id) {
                    $quote_product_id = $variation_id;
                }
            }
            $quote_data = yeeaddons_cart_pdf_get_product_quote_data($quote_product_id, $single_product_qty);
        } else {
            $quote_data = yeeaddons_cart_pdf_get_cart_quote_data();
        }

        if (empty($quote_data) || empty($quote_data['cart_items'])) {
            wp_send_json_error(array(
                'message' => __('No products found for this quote request. Please add products to cart or select a product.', 'cart-pdf-for-woocommerce'),
            ));
        }

        // Public form: a few requests per visitor address, then a pause.
        if (!$is_manager && yeeaddons_cart_pdf_rate_limited('quote', 5, 10 * MINUTE_IN_SECONDS)) {
            wp_send_json_error(array(
                'message' => __('Too many requests. Please try again in a few minutes.', 'cart-pdf-for-woocommerce'),
            ), 429);
        }

        $cart_items_data = $quote_data['cart_items'];
        $pdf_url         = '';

        // Save Quote Request to CPT `cart_quote` (under WooCommerce > Quote Requests)
        $quote_post_id = wp_insert_post(array(
            'post_type'   => 'cart_quote',
            'post_title'  => 'Quote Request from ' . $customer_name,
            'post_status' => 'publish',
        ));

        if (!$quote_post_id || is_wp_error($quote_post_id)) {
            wp_send_json_error(array(
                'message' => __('Your request could not be saved. Please try again.', 'cart-pdf-for-woocommerce'),
            ), 500);
        }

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
        update_post_meta($quote_post_id, '_discount_percent', $quote_data['discount_percent']);
        update_post_meta($quote_post_id, '_discount_amount', $quote_data['discount_amount']);
        update_post_meta($quote_post_id, '_tax_percent', $quote_data['tax_percent']);
        update_post_meta($quote_post_id, '_tax_label', $quote_data['tax_label']);
        update_post_meta($quote_post_id, '_tax_amount', $quote_data['tax_amount']);
        update_post_meta($quote_post_id, '_shipping_amount', $quote_data['shipping_amount']);
        update_post_meta($quote_post_id, '_subtotal_amount', $quote_data['subtotal_amount']);
        update_post_meta($quote_post_id, '_total_amount', $quote_data['total_amount']);
        update_post_meta($quote_post_id, '_valid_until', $valid_until);
        update_post_meta($quote_post_id, '_currency', get_woocommerce_currency());
        if (!empty($quote_data['coupons'])) {
            update_post_meta($quote_post_id, '_coupons', array_map('sanitize_text_field', $quote_data['coupons']));
        }
        if (get_current_user_id()) {
            update_post_meta($quote_post_id, '_customer_user', get_current_user_id());
        }

        // The customer gets a link to the PDF of this quote only (its own key), not to a shared address.
        if ($template_id > 0 && class_exists('Yeeaddons_Cart_PDF_Quote_CPT')) {
            $pdf_url = Yeeaddons_Cart_PDF_Quote_CPT::get_quote_pdf_url($quote_post_id, true);
        }
        update_post_meta($quote_post_id, '_pdf_url', $pdf_url);

        // Log initial Quote creation note
        if (class_exists('Yeeaddons_Cart_PDF_Quote_CPT')) {
            $note = sprintf(
                /* translators: %1$s: customer name, %2$s: customer email, %3$d: number of items, %4$s: cart total */
                __('Quote request submitted by customer %1$s (%2$s) with %3$d item(s). Cart total: %4$s.', 'cart-pdf-for-woocommerce'),
                $customer_name,
                $customer_email,
                count($cart_items_data),
                wp_strip_all_tags(wc_price($quote_data['total_amount']))
            );
            if (!empty($quote_data['coupons'])) {
                /* translators: %s: coupon codes */
                $note .= ' ' . sprintf(__('Coupon(s): %s.', 'cart-pdf-for-woocommerce'), implode(', ', $quote_data['coupons']));
            }
            Yeeaddons_Cart_PDF_Quote_CPT::add_quote_note($quote_post_id, esc_html($note), 'Customer');
        }

        /**
         * A quote request was saved (for notifications, CRM...).
         *
         * @param int   $quote_post_id Quote id.
         * @param array $quote_data    Lines and totals.
         */
        do_action('yeeaddons_cart_pdf_quote_request_created', $quote_post_id, $quote_data);

        $success_msg = get_option('cart_pdf_quote_success_message', __('Thank you! Your quote request has been sent successfully. We will contact you soon.', 'cart-pdf-for-woocommerce'));

        wp_send_json_success(array(
            'message' => wp_kses_post($success_msg),
            'pdf_url' => $pdf_url,
        ));
    }
}

new Yeeaddons_Cart_PDF_Quote_Handler();
