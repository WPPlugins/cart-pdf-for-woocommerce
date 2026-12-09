<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once YEEADDONS_CART_PDF_PLUGIN_PATH . 'backend/class-cart-pdf-quote-handler.php';
require_once YEEADDONS_CART_PDF_PLUGIN_PATH . 'backend/class-cart-pdf-quote-cpt.php';

class Yeeaddons_Cart_PDF_Woocommerce_Backend
{
    public function __construct()
    {
        add_filter('woocommerce_get_settings_pages', array($this, 'add_wc_settings_tab'));
        add_filter('woocommerce_email_classes', array($this, 'add_wc_quote_email'));
        add_action('yeepdf_enable_status', array($this, 'add_settings'));
        add_action('woocommerce_after_cart_totals', array($this, 'woocommerce_after_cart_totals'));
        add_action('woocommerce_review_order_after_submit', array($this, 'woocommerce_review_order_after_submit'));

        // Single product page hook
        $product_hook = get_option('cart_pdf_product_hook', 'woocommerce_after_add_to_cart_button');
        if (!empty($product_hook)) {
            add_action($product_hook, array($this, 'woocommerce_single_product_buttons'));
        }
    }

    /**
     * Register Price Quote email under WooCommerce > Settings > Emails.
     */
    public function add_wc_quote_email($emails)
    {
        require_once YEEADDONS_CART_PDF_PLUGIN_PATH . 'backend/class-cart-pdf-wc-email-quote.php';
        $emails['Yeeaddons_Cart_PDF_WC_Email_Quote'] = new Yeeaddons_Cart_PDF_WC_Email_Quote();
        return $emails;
    }

    /**
     * Add dedicated Cart PDF & Quote tab to WooCommerce Settings.
     */
    public function add_wc_settings_tab($settings)
    {
        require_once YEEADDONS_CART_PDF_PLUGIN_PATH . 'backend/class-cart-pdf-wc-settings.php';
        $settings[] = new Yeeaddons_Cart_PDF_WC_Settings();
        return $settings;
    }

    /**
     * Legacy hook into YeePDF template settings page (kept for compatibility).
     */
    public function add_settings($enable_order)
    {
        $cart_page_check     = (is_array($enable_order) && in_array('cart_page', $enable_order)) ? 'checked' : '';
        $checkout_page_check = (is_array($enable_order) && in_array('checkout_page', $enable_order)) ? 'checked' : '';
        ?>
        <input id="yeepdf_woocommerce_pdf_enable_cart_page" <?php echo esc_attr($cart_page_check); ?> value="cart_page" type="checkbox" name="enable_order[]">
        <label for="yeepdf_woocommerce_pdf_enable_cart_page"><?php esc_html_e('Show on Cart Page', 'cart-pdf-for-woocommerce'); ?></label><br>
        <input id="yeepdf_woocommerce_pdf_enable_checkout_page" <?php echo esc_attr($checkout_page_check); ?> value="checkout_page" type="checkbox" name="enable_order[]">
        <label for="yeepdf_woocommerce_pdf_enable_checkout_page"><?php esc_html_e('Show on Checkout Page (Classic)', 'cart-pdf-for-woocommerce'); ?></label><br>
        <?php
    }

    /**
     * Check if PDF & Quote buttons satisfy all visibility conditions.
     */
    public static function is_button_visible()
    {
        // 1. Hide when cart is empty (applicable on Cart/Checkout pages)
        if (!is_product() && 'yes' === get_option('cart_pdf_hide_empty_cart', 'yes')) {
            if (function_exists('WC') && WC()->cart && WC()->cart->is_empty()) {
                return false;
            }
        }

        // 2. Check if Conditional Logic is enabled
        $conditions_enabled = get_option('cart_pdf_conditions_enabled', 'no');
        if ('yes' !== $conditions_enabled) {
            return apply_filters('yeeaddons_cart_pdf_is_button_visible', true);
        }

        $action = get_option('cart_pdf_conditions_action', 'show'); // 'show' or 'hide'
        $match  = get_option('cart_pdf_conditions_match', 'all');   // 'all' or 'any'
        $rules  = get_option('cart_pdf_conditional_rules', array());

        if (empty($rules) || !is_array($rules)) {
            return apply_filters('yeeaddons_cart_pdf_is_button_visible', true);
        }

        $results = array();

        foreach ($rules as $rule) {
            $field    = isset($rule['field']) ? $rule['field'] : '';
            $operator = isset($rule['operator']) ? $rule['operator'] : 'is';
            $val      = isset($rule['value']) ? $rule['value'] : '';
            $is_match = false;

            switch ($field) {
                case 'user_role':
                    if (is_user_logged_in()) {
                        $user  = wp_get_current_user();
                        $roles = (array) $user->roles;
                        $target_roles = is_array($val) ? array_map('strval', $val) : array(strval($val));
                        $has   = !empty(array_intersect($target_roles, $roles));
                        $is_match = ('is_not' === $operator) ? !$has : $has;
                    } else {
                        $is_match = ('is_not' === $operator);
                    }
                    break;

                case 'login_status':
                    $logged_in = is_user_logged_in();
                    if ('logged_in' === $val) {
                        $is_match = ('is_not' === $operator) ? !$logged_in : $logged_in;
                    } elseif ('guest' === $val) {
                        $is_match = ('is_not' === $operator) ? $logged_in : !$logged_in;
                    }
                    break;

                case 'cart_total':
                    if (function_exists('WC') && WC()->cart) {
                        $total  = (float) WC()->cart->get_subtotal();
                        $target = (float) $val;
                        if ('greater_than' === $operator) {
                            $is_match = ($total >= $target);
                        } elseif ('less_than' === $operator) {
                            $is_match = ($total <= $target);
                        } else {
                            $is_match = (abs($total - $target) < 0.001);
                        }
                    }
                    break;

                case 'cart_item_count':
                    if (function_exists('WC') && WC()->cart) {
                        $count  = (int) WC()->cart->get_cart_contents_count();
                        $target = (int) $val;
                        if ('greater_than' === $operator) {
                            $is_match = ($count >= $target);
                        } elseif ('less_than' === $operator) {
                            $is_match = ($count <= $target);
                        } else {
                            $is_match = ($count === $target);
                        }
                    }
                    break;

                case 'product':
                    $cart_has_prod = false;
                    $target_pids   = is_array($val) ? array_map('absint', $val) : (empty($val) ? array() : array(absint($val)));
                    if (!empty($target_pids)) {
                        if (is_product()) {
                            global $post;
                            $cur_pid = $post ? absint($post->ID) : 0;
                            if (in_array($cur_pid, $target_pids, true)) {
                                $cart_has_prod = true;
                            }
                        }
                        if (!$cart_has_prod && function_exists('WC') && WC()->cart) {
                            foreach (WC()->cart->get_cart() as $cart_item) {
                                $pid = isset($cart_item['product_id']) ? absint($cart_item['product_id']) : 0;
                                $vid = isset($cart_item['variation_id']) ? absint($cart_item['variation_id']) : 0;
                                if (in_array($pid, $target_pids, true) || in_array($vid, $target_pids, true)) {
                                    $cart_has_prod = true;
                                    break;
                                }
                            }
                        }
                    }
                    $is_match = ('not_contains' === $operator || 'is_not' === $operator) ? !$cart_has_prod : $cart_has_prod;
                    break;

                case 'product_cat':
                    $cart_has_cat   = false;
                    $target_cat_ids = is_array($val) ? array_map('absint', $val) : (empty($val) ? array() : array(absint($val)));
                    if (!empty($target_cat_ids)) {
                        if (is_product()) {
                            global $post;
                            $cur_pid = $post ? absint($post->ID) : 0;
                            if ($cur_pid > 0) {
                                $item_cat_ids = wc_get_product_term_ids($cur_pid, 'product_cat');
                                if (array_intersect($item_cat_ids, $target_cat_ids)) {
                                    $cart_has_cat = true;
                                }
                            }
                        }
                        if (!$cart_has_cat && function_exists('WC') && WC()->cart) {
                            foreach (WC()->cart->get_cart() as $cart_item) {
                                $pid = isset($cart_item['product_id']) ? absint($cart_item['product_id']) : 0;
                                if ($pid > 0) {
                                    $item_cat_ids = wc_get_product_term_ids($pid, 'product_cat');
                                    if (array_intersect($item_cat_ids, $target_cat_ids)) {
                                        $cart_has_cat = true;
                                        break;
                                    }
                                }
                            }
                        }
                    }
                    $is_match = ('not_contains' === $operator || 'is_not' === $operator) ? !$cart_has_cat : $cart_has_cat;
                    break;

                case 'coupon':
                    if (function_exists('WC') && WC()->cart) {
                        $coupons = WC()->cart->get_applied_coupons();
                        if (empty($val)) {
                            $has_coupon = !empty($coupons);
                            $is_match   = ('is_not_applied' === $operator) ? !$has_coupon : $has_coupon;
                        } else {
                            $has_coupon = in_array(strtolower($val), array_map('strtolower', $coupons), true);
                            $is_match   = ('is_not_applied' === $operator || 'is_not' === $operator) ? !$has_coupon : $has_coupon;
                        }
                    }
                    break;

                default:
                    $is_match = true;
                    break;
            }

            $results[] = $is_match;
        }

        // Combine using ALL or ANY
        $rule_passes = ('any' === $match) ? in_array(true, $results, true) : !in_array(false, $results, true);

        // If action is 'show': visible if passes
        // If action is 'hide': visible if NOT passes
        $is_visible = ('hide' === $action) ? !$rule_passes : $rule_passes;

        return apply_filters('yeeaddons_cart_pdf_is_button_visible', $is_visible);
    }

    /**
     * Render button(s) on Classic Cart page.
     */
    public function woocommerce_after_cart_totals()
    {
        if ('no' === get_option('cart_pdf_enable_cart', 'yes')) {
            return;
        }

        if (!self::is_button_visible()) {
            return;
        }

        $template_id = get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', ''));
        if (empty($template_id)) {
            // Fallback to table query if option not yet set
            global $wpdb;
            $table_name = $wpdb->prefix . 'vc_pdf_invoices';
            $data = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE enable = %d ORDER BY id ASC LIMIT 1", 1), ARRAY_A); //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($data && !empty($data['template_id'])) {
                $template_id = $data['template_id'];
            }
        }

        if (empty($template_id)) {
            return;
        }

        $is_download_enabled = ('yes' === get_option('cart_pdf_enable_download', 'yes'));
        $is_quote_enabled    = ('yes' === get_option('cart_pdf_quote_enable', 'yes'));

        if (!$is_download_enabled && !$is_quote_enabled) {
            return;
        }

        $download_label = get_option('cart_pdf_button_label', __('Download quote PDF', 'cart-pdf-for-woocommerce'));
        $quote_label    = get_option('cart_pdf_quote_button_label', __('Request a quote', 'cart-pdf-for-woocommerce'));
        $custom_class   = get_option('cart_pdf_button_class', 'button alt wp-element-button');

        $url = add_query_arg(array(
            'pdf_preview' => 'preview',
            'preview'     => 1,
            'id'          => $template_id,
        ), get_home_url());
        $nonce_url = wp_nonce_url($url, 'yeepdf');

        ?>
        <div class="yeepdf-buttons-container <?php echo ($is_download_enabled && $is_quote_enabled) ? 'dual-buttons' : 'single-button'; ?>">
            <?php if ($is_download_enabled) : ?>
                <a href="<?php echo esc_url($nonce_url); ?>" download class="yeepdf-btn-download-pdf <?php echo esc_attr($custom_class); ?>"><?php echo esc_html($download_label); ?></a>
            <?php endif; ?>
            <?php if ($is_quote_enabled) : ?>
                <a href="#cart-pdf-quote-modal" class="yeepdf-btn-request-quote yeepdf-trigger-quote-modal <?php echo esc_attr($custom_class); ?>"><?php echo esc_html($quote_label); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render button(s) on Classic Checkout page.
     */
    public function woocommerce_review_order_after_submit()
    {
        if ('yes' !== get_option('cart_pdf_enable_checkout', 'no')) {
            return;
        }

        if (!self::is_button_visible()) {
            return;
        }

        $template_id = get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', ''));
        if (empty($template_id)) {
            return;
        }

        $is_download_enabled = ('yes' === get_option('cart_pdf_enable_download', 'yes'));
        $is_quote_enabled    = ('yes' === get_option('cart_pdf_quote_enable', 'yes'));

        if (!$is_download_enabled && !$is_quote_enabled) {
            return;
        }

        $download_label = get_option('cart_pdf_button_label', __('Download quote PDF', 'cart-pdf-for-woocommerce'));
        $quote_label    = get_option('cart_pdf_quote_button_label', __('Request a quote', 'cart-pdf-for-woocommerce'));
        $custom_class   = get_option('cart_pdf_button_class', 'button alt wp-element-button');

        $url = add_query_arg(array(
            'pdf_preview' => 'preview',
            'preview'     => 1,
            'id'          => $template_id,
        ), get_home_url());
        $nonce_url = wp_nonce_url($url, 'yeepdf');

        ?>
        <div class="yeepdf-buttons-container <?php echo ($is_download_enabled && $is_quote_enabled) ? 'dual-buttons' : 'single-button'; ?>">
            <?php if ($is_download_enabled) : ?>
                <a href="<?php echo esc_url($nonce_url); ?>" download class="yeepdf-btn-download-pdf <?php echo esc_attr($custom_class); ?>"><?php echo esc_html($download_label); ?></a>
            <?php endif; ?>
            <?php if ($is_quote_enabled) : ?>
                <a href="#cart-pdf-quote-modal" class="yeepdf-btn-request-quote yeepdf-trigger-quote-modal <?php echo esc_attr($custom_class); ?>"><?php echo esc_html($quote_label); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render button(s) on Single Product page.
     */
    public function woocommerce_single_product_buttons()
    {
        if (!is_product() || 'yes' !== get_option('cart_pdf_enable_product', 'no')) {
            return;
        }

        if (!self::is_button_visible()) {
            return;
        }

        global $product;
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        $template_id = get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', ''));
        if (empty($template_id)) {
            return;
        }

        $is_download_enabled = ('yes' === get_option('cart_pdf_product_enable_download', get_option('cart_pdf_enable_download', 'yes')));
        $is_quote_enabled    = ('yes' === get_option('cart_pdf_product_enable_quote', get_option('cart_pdf_quote_enable', 'yes')));

        if (!$is_download_enabled && !$is_quote_enabled) {
            return;
        }

        $prod_download_label = get_option('cart_pdf_product_download_label', '');
        $download_label      = !empty($prod_download_label) ? $prod_download_label : get_option('cart_pdf_button_label', __('Download quote PDF', 'cart-pdf-for-woocommerce'));

        $prod_quote_label    = get_option('cart_pdf_product_quote_label', '');
        $quote_label         = !empty($prod_quote_label) ? $prod_quote_label : get_option('cart_pdf_quote_button_label', __('Request a quote', 'cart-pdf-for-woocommerce'));

        $custom_class        = get_option('cart_pdf_product_button_class', get_option('cart_pdf_button_class', 'button alt wp-element-button'));

        $url = add_query_arg(array(
            'pdf_preview' => 'preview',
            'preview'     => 1,
            'id'          => $template_id,
            'product_id'  => $product->get_id(),
        ), get_home_url());
        $nonce_url = wp_nonce_url($url, 'yeepdf');

        ?>
        <div class="yeepdf-buttons-container yeepdf-product-buttons <?php echo ($is_download_enabled && $is_quote_enabled) ? 'dual-buttons' : 'single-button'; ?>" style="margin-top: 15px; margin-bottom: 15px;">
            <?php if ($is_download_enabled) : ?>
                <a href="<?php echo esc_url($nonce_url); ?>" download class="yeepdf-btn-download-pdf <?php echo esc_attr($custom_class); ?>"><?php echo esc_html($download_label); ?></a>
            <?php endif; ?>
            <?php if ($is_quote_enabled) : ?>
                <a href="#cart-pdf-quote-modal" class="yeepdf-btn-request-quote yeepdf-trigger-quote-modal <?php echo esc_attr($custom_class); ?>" data-product-id="<?php echo esc_attr($product->get_id()); ?>"><?php echo esc_html($quote_label); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }
}

new Yeeaddons_Cart_PDF_Woocommerce_Backend();