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
        if (!empty($product_hook) && is_string($product_hook)) {
            add_action($product_hook, array($this, 'woocommerce_single_product_buttons'));
        }

        // [cart_pdf_button] prints the buttons anywhere (page builders, widgets, custom templates)
        add_shortcode('cart_pdf_button', array($this, 'shortcode_buttons'));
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
     *
     * @param int $product_id Product the buttons belong to, when they are not checked on its own page
     *                        (shortcode with product_id, quote request sent by AJAX). 0 = current page.
     */
    public static function is_button_visible($product_id = 0)
    {
        // Nothing to offer while the PDF engine (PDF for WooCommerce) is not active.
        if (!yeeaddons_cart_pdf_is_ready()) {
            return false;
        }

        $product_id = absint($product_id);
        if (!$product_id && is_product()) {
            $product_id = absint(get_queried_object_id());
        }

        // 1. Hide when cart is empty (applicable on Cart/Checkout pages)
        if (!$product_id && 'yes' === get_option('cart_pdf_hide_empty_cart', 'yes')) {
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
                        if ($product_id) {
                            $cur_pid = $product_id;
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
                        if ($product_id) {
                            $cur_pid = $product_id;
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
                        if (empty($val) || !is_string($val)) {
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
     * Print the button container. One place for the cart, checkout, product page and shortcode.
     *
     * @param array $args template_id, download, quote, download_label, quote_label, class, product_id.
     */
    public static function render_buttons($args)
    {
        $args = wp_parse_args($args, array(
            'template_id'    => yeeaddons_cart_pdf_get_default_template_id(),
            'download'       => true,
            'quote'          => true,
            'download_label' => '',
            'quote_label'    => '',
            'class'          => '',
            'product_id'     => 0,
        ));

        if (empty($args['template_id']) || (!$args['download'] && !$args['quote'])) {
            return;
        }

        $product_id = absint($args['product_id']);
        $url_args   = $product_id ? array('product_id' => $product_id) : array();
        $nonce_url  = yeeaddons_cart_pdf_get_pdf_url($args['template_id'], $url_args);

        if ($args['quote'] && class_exists('Yeeaddons_Cart_PDF_Quote_Handler')) {
            Yeeaddons_Cart_PDF_Quote_Handler::require_modal();
        }
        ?>
        <div class="yeepdf-buttons-container <?php echo $product_id ? 'yeepdf-product-buttons ' : ''; ?><?php echo ($args['download'] && $args['quote']) ? 'dual-buttons' : 'single-button'; ?>"<?php echo $product_id ? ' style="margin-top: 15px; margin-bottom: 15px;"' : ''; ?>>
            <?php if ($args['download']) : ?>
                <a href="<?php echo esc_url($nonce_url); ?>" download class="yeepdf-btn-download-pdf <?php echo esc_attr($args['class']); ?>"<?php echo $product_id ? ' data-product-id="' . esc_attr($product_id) . '"' : ''; ?>><?php echo esc_html($args['download_label']); ?></a>
            <?php endif; ?>
            <?php if ($args['quote']) : ?>
                <a href="#cart-pdf-quote-modal" class="yeepdf-btn-request-quote yeepdf-trigger-quote-modal <?php echo esc_attr($args['class']); ?>"<?php echo $product_id ? ' data-product-id="' . esc_attr($product_id) . '"' : ''; ?>><?php echo esc_html($args['quote_label']); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Labels, switches and CSS class of the cart / checkout buttons, from the settings page.
     */
    public static function get_cart_button_args()
    {
        return array(
            'template_id'    => yeeaddons_cart_pdf_get_default_template_id(),
            'download'       => ('yes' === get_option('cart_pdf_enable_download', 'yes')),
            'quote'          => ('yes' === get_option('cart_pdf_quote_enable', 'yes')),
            'download_label' => get_option('cart_pdf_button_label', __('Download quote PDF', 'cart-pdf-for-woocommerce')),
            'quote_label'    => get_option('cart_pdf_quote_button_label', __('Request a quote', 'cart-pdf-for-woocommerce')),
            'class'          => get_option('cart_pdf_button_class', 'button alt wp-element-button'),
        );
    }

    /**
     * Labels, switches and CSS class of the product page buttons, from the settings page.
     */
    public static function get_product_button_args($product_id)
    {
        $prod_download_label = get_option('cart_pdf_product_download_label', '');
        $prod_quote_label    = get_option('cart_pdf_product_quote_label', '');

        return array(
            'template_id'    => yeeaddons_cart_pdf_get_default_template_id(),
            'download'       => ('yes' === get_option('cart_pdf_product_enable_download', get_option('cart_pdf_enable_download', 'yes'))),
            'quote'          => ('yes' === get_option('cart_pdf_product_enable_quote', get_option('cart_pdf_quote_enable', 'yes'))),
            'download_label' => !empty($prod_download_label) ? $prod_download_label : get_option('cart_pdf_button_label', __('Download quote PDF', 'cart-pdf-for-woocommerce')),
            'quote_label'    => !empty($prod_quote_label) ? $prod_quote_label : get_option('cart_pdf_quote_button_label', __('Request a quote', 'cart-pdf-for-woocommerce')),
            'class'          => get_option('cart_pdf_product_button_class', get_option('cart_pdf_button_class', 'button alt wp-element-button')),
            'product_id'     => absint($product_id),
        );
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

        $args = self::get_cart_button_args();
        if (empty($args['template_id'])) {
            // Fallback to table query if option not yet set
            global $wpdb;
            $table_name = $wpdb->prefix . 'vc_pdf_invoices';
            $data = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE enable = %d ORDER BY id ASC LIMIT 1", 1), ARRAY_A); //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($data && !empty($data['template_id'])) {
                $args['template_id'] = $data['template_id'];
            }
        }

        self::render_buttons($args);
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

        self::render_buttons(self::get_cart_button_args());
    }

    /**
     * Render button(s) on Single Product page.
     */
    public function woocommerce_single_product_buttons()
    {
        if (!is_product() || 'yes' !== get_option('cart_pdf_enable_product', 'no')) {
            return;
        }

        global $product;
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        if (!self::is_button_visible($product->get_id())) {
            return;
        }

        self::render_buttons(self::get_product_button_args($product->get_id()));
    }

    /**
     * Shortcode [cart_pdf_button]: the same buttons, wherever the shortcode is placed.
     *
     * On a product page (or with product_id="123") the buttons are about that product, elsewhere about the cart.
     * Attributes: download="no" / quote="no" hide one button, download_label / quote_label / class change the look,
     * template_id picks another PDF template. The switches of the settings page still apply.
     */
    public function shortcode_buttons($atts)
    {
        $atts = shortcode_atts(array(
            'product_id'     => '',
            'template_id'    => '',
            'download'       => 'yes',
            'quote'          => 'yes',
            'download_label' => '',
            'quote_label'    => '',
            'class'          => '',
        ), $atts, 'cart_pdf_button');

        if (!function_exists('WC')) {
            return '';
        }

        $product_id = absint($atts['product_id']);
        if (!$product_id && is_product()) {
            $product_id = absint(get_queried_object_id());
        }
        if ($product_id && !yeeaddons_cart_pdf_get_viewable_product($product_id)) {
            return '';
        }

        if (!self::is_button_visible($product_id)) {
            return '';
        }

        $args = $product_id ? self::get_product_button_args($product_id) : self::get_cart_button_args();
        if ($product_id && class_exists('Yeeaddons_Cart_PDF_Quote_Handler')) {
            $args['quote'] = $args['quote'] && Yeeaddons_Cart_PDF_Quote_Handler::is_quote_enabled($product_id);
        }

        $off = array('no', '0', 'false', 'off');
        if (in_array(strtolower((string) $atts['download']), $off, true)) {
            $args['download'] = false;
        }
        if (in_array(strtolower((string) $atts['quote']), $off, true)) {
            $args['quote'] = false;
        }
        if ('' !== $atts['download_label']) {
            $args['download_label'] = $atts['download_label'];
        }
        if ('' !== $atts['quote_label']) {
            $args['quote_label'] = $atts['quote_label'];
        }
        if ('' !== $atts['class']) {
            $args['class'] = $atts['class'];
        }
        if (absint($atts['template_id']) && 'yeepdf' === get_post_type(absint($atts['template_id']))) {
            $args['template_id'] = absint($atts['template_id']);
        }

        if (class_exists('Yeeaddons_Cart_PDF_Quote_Handler')) {
            Yeeaddons_Cart_PDF_Quote_Handler::require_assets();
        }

        ob_start();
        self::render_buttons($args);
        return ob_get_clean();
    }
}

new Yeeaddons_Cart_PDF_Woocommerce_Backend();