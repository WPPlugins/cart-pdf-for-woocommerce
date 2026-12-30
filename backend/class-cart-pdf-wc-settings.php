<?php
/**
 * WooCommerce Settings Tab for Cart & Quote PDF.
 *
 * @package Cart_PDF_For_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('WC_Settings_Page', false)) :

    class Yeeaddons_Cart_PDF_WC_Settings extends WC_Settings_Page
    {
        /**
         * Constructor.
         */
        public function __construct()
        {
            $this->id    = 'cart_pdf';
            $this->label = __('Cart PDF & Quote', 'cart-pdf-for-woocommerce');

            // Custom UI field renderers
            add_action('woocommerce_admin_field_cart_pdf_status_overview', array($this, 'render_status_overview'));
            add_action('woocommerce_admin_field_cart_pdf_template_select', array($this, 'render_template_select'));
            add_action('woocommerce_admin_field_cart_pdf_conditional_logic', array($this, 'render_conditional_logic_builder'));

            // Enqueue dedicated admin styles and scripts
            add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));

            // Handle 1-click block insert action
            add_action('admin_init', array($this, 'handle_quick_actions'));

            parent::__construct();
        }

        /**
         * Get sections.
         *
         * @return array
         */
        public function get_sections()
        {
            $sections = array(
                ''               => __('General & Display', 'cart-pdf-for-woocommerce'),
                'single_product' => __('Single Product Page', 'cart-pdf-for-woocommerce'),
                'quote_form'     => __('Quote Request Form', 'cart-pdf-for-woocommerce'),
            );

            return apply_filters('woocommerce_get_sections_' . $this->id, $sections); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        }

        /**
         * Get settings for the current section.
         *
         * @param string $current_section Current section slug.
         * @return array
         */
        public function get_settings($current_section = '')
        {
            if ('quote_form' === $current_section) {
                $settings = $this->get_quote_form_settings();
            } elseif ('single_product' === $current_section) {
                $settings = $this->get_single_product_settings();
            } else {
                $settings = $this->get_general_settings();
            }

            return apply_filters('woocommerce_get_settings_' . $this->id, $settings, $current_section); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        }

        /**
         * General & Display Settings.
         *
         * @return array
         */
        /**
         * Check if Cart page uses Gutenberg Block.
         */
        private function is_using_block_cart()
        {
            $cart_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('cart') : get_option('woocommerce_cart_page_id');
            if ($cart_page_id > 0) {
                $cart_post = get_post($cart_page_id);
                if ($cart_post && !empty($cart_post->post_content)) {
                    return has_block('woocommerce/cart', $cart_post->post_content);
                }
            }
            return false;
        }

        /**
         * Check if Checkout page uses Gutenberg Block.
         */
        private function is_using_block_checkout()
        {
            $checkout_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : get_option('woocommerce_cart_page_id');
            if ($checkout_page_id > 0) {
                $checkout_post = get_post($checkout_page_id);
                if ($checkout_post && !empty($checkout_post->post_content)) {
                    return has_block('woocommerce/checkout', $checkout_post->post_content);
                }
            }
            return false;
        }

        /**
         * General & Display Settings.
         *
         * @return array
         */
        private function get_general_settings()
        {
            $is_block_cart     = $this->is_using_block_cart();
            $is_block_checkout = $this->is_using_block_checkout();
            $is_all_blocks     = $is_block_cart && $is_block_checkout;

            $settings = array(
                array(
                    'title' => __('Cart & Checkout Page Detection', 'cart-pdf-for-woocommerce'),
                    'type'  => 'title',
                    'desc'  => __('System automatically detects whether your store uses WooCommerce Gutenberg Blocks or Classic Shortcodes to ensure buttons display properly.', 'cart-pdf-for-woocommerce'),
                    'id'    => 'cart_pdf_status_section',
                ),
                array(
                    'type' => 'cart_pdf_status_overview',
                    'id'   => 'cart_pdf_status_overview_field',
                ),
                array(
                    'type' => 'sectionend',
                    'id'   => 'cart_pdf_status_section',
                ),
            );

            // Fetch user roles
            $roles = function_exists('get_editable_roles') ? get_editable_roles() : array();
            $role_options = array();
            foreach ($roles as $role_key => $role_data) {
                $role_options[$role_key] = $role_data['name'];
            }

            // Fetch product categories
            $categories = get_terms(array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
            ));
            $cat_options = array();
            if (!empty($categories) && !is_wp_error($categories)) {
                foreach ($categories as $cat) {
                    $cat_options[$cat->term_id] = $cat->name;
                }
            }

            // 1. PDF Template & Buttons Settings
            $settings[] = array(
                'title' => __('Buttons & PDF Template Configuration', 'cart-pdf-for-woocommerce'),
                'type'  => 'title',
                'desc'  => __('Configure your PDF template design and customize which buttons to enable.', 'cart-pdf-for-woocommerce'),
                'id'    => 'cart_pdf_buttons_section',
            );

            $settings[] = array(
                'title'   => __('Default PDF Template', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Choose which PDF template builder design to use for generating cart invoices/quotes.', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_template_id',
                'type'    => 'cart_pdf_template_select',
                'default' => get_option('yeepdf_woocommerce_cart_setup', ''),
            );

            $settings[] = array(
                'title'   => __('Download PDF Button', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Enable the direct "Download quote PDF" button', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_enable_download',
                'default' => 'yes',
                'type'    => 'checkbox',
            );

            $settings[] = array(
                'title'   => __('Download Button Label', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Text displayed on the download PDF button', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_button_label',
                'default' => __('Download quote PDF', 'cart-pdf-for-woocommerce'),
                'type'    => 'text',
                'css'     => 'min-width:300px;',
            );

            $settings[] = array(
                'title'   => __('Request a Quote Button', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Enable the "Request a quote" button (opens popup form)', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_quote_enable',
                'default' => 'yes',
                'type'    => 'checkbox',
            );

            $settings[] = array(
                'title'   => __('Quote Button Label', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Text displayed on the request quote button', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_quote_button_label',
                'default' => __('Request a quote', 'cart-pdf-for-woocommerce'),
                'type'    => 'text',
                'css'     => 'min-width:300px;',
            );

            $settings[] = array(
                'type' => 'sectionend',
                'id'   => 'cart_pdf_buttons_section',
            );

            // 2. Display Locations
            $settings[] = array(
                'title' => __('Display Locations (Classic / Auto-hook)', 'cart-pdf-for-woocommerce'),
                'type'  => 'title',
                'desc'  => __('Choose which pages automatically render the buttons via WooCommerce hooks.', 'cart-pdf-for-woocommerce'),
                'id'    => 'cart_pdf_locations_section',
            );

            if (!$is_block_cart) {
                $settings[] = array(
                    'title'   => __('Show on Cart Page', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Automatically display buttons below the Cart totals', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_enable_cart',
                    'default' => 'yes',
                    'type'    => 'checkbox',
                );
            }

            if (!$is_block_checkout) {
                $settings[] = array(
                    'title'   => __('Show on Checkout Page', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Automatically display buttons after the order submit button', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_enable_checkout',
                    'default' => 'no',
                    'type'    => 'checkbox',
                );
            }

            $settings[] = array(
                'title'   => __('Button CSS Class', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Custom CSS classes for button styling (optional, e.g. <code>button alt</code>)', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_button_class',
                'default' => 'button alt wp-element-button',
                'type'    => 'text',
                'css'     => 'min-width:300px;',
            );

            $settings[] = array(
                'type' => 'sectionend',
                'id'   => 'cart_pdf_locations_section',
            );

            // 3. Conditional Logic (Display Rules)
            $settings[] = array(
                'title' => __('Conditional Logic', 'cart-pdf-for-woocommerce'),
                'type'  => 'title',
                'desc'  => __('Set dynamic rules to show or hide the PDF and Quote buttons based on conditions.', 'cart-pdf-for-woocommerce'),
                'id'    => 'cart_pdf_conditions_section',
            );

            $settings[] = array(
                'type' => 'cart_pdf_conditional_logic',
                'id'   => 'cart_pdf_conditional_logic_field',
            );

            $settings[] = array(
                'title'   => __('Hide When Cart Is Empty', 'cart-pdf-for-woocommerce'),
                'desc'    => __('Do not render the buttons if customer cart has no items', 'cart-pdf-for-woocommerce'),
                'id'      => 'cart_pdf_hide_empty_cart',
                'default' => 'yes',
                'type'    => 'checkbox',
            );

            $settings[] = array(
                'type' => 'sectionend',
                'id'   => 'cart_pdf_conditions_section',
            );

            return $settings;
        }

        /**
         * Single Product Page Settings.
         *
         * @return array
         */
        private function get_single_product_settings()
        {
            $settings = array(
                array(
                    'title' => __('Single Product Page Configuration', 'cart-pdf-for-woocommerce'),
                    'type'  => 'title',
                    'desc'  => __('Configure the PDF download and Quote Request buttons on single product pages.', 'cart-pdf-for-woocommerce'),
                    'id'    => 'cart_pdf_product_section',
                ),
                array(
                    'title'   => __('Enable on Single Product Page', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Enable to display PDF download and Quote Request buttons on single product pages', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_enable_product',
                    'default' => 'no',
                    'type'    => 'checkbox',
                ),
                array(
                    'title'   => __('Product Page Position', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Choose where to display the buttons on the single product page', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_product_hook',
                    'default' => 'woocommerce_after_add_to_cart_button',
                    'type'    => 'select',
                    'options' => array(
                        'woocommerce_after_add_to_cart_button'      => __('Next to / After "Add to Cart" button', 'cart-pdf-for-woocommerce'),
                        'woocommerce_before_add_to_cart_button'     => __('Before "Add to Cart" button', 'cart-pdf-for-woocommerce'),
                        'woocommerce_after_add_to_cart_form'       => __('After Add to Cart form', 'cart-pdf-for-woocommerce'),
                        'woocommerce_single_product_summary'       => __('Inside summary (Above Add to Cart form)', 'cart-pdf-for-woocommerce'),
                        'woocommerce_product_meta_end'             => __('After Product Meta (SKU, Categories)', 'cart-pdf-for-woocommerce'),
                    ),
                ),
                array(
                    'title'   => __('Enable "Download PDF" Button', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Display "Download quote PDF" button on single product page', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_product_enable_download',
                    'default' => 'yes',
                    'type'    => 'checkbox',
                ),
                array(
                    'title'   => __('Enable "Request a Quote" Button', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Display "Request a quote" button on single product page', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_product_enable_quote',
                    'default' => 'yes',
                    'type'    => 'checkbox',
                ),
                array(
                    'title'       => __('Download Button Label', 'cart-pdf-for-woocommerce'),
                    'desc'        => __('Custom label for Download PDF button (leave blank to inherit default)', 'cart-pdf-for-woocommerce'),
                    'id'          => 'cart_pdf_product_download_label',
                    'default'     => '',
                    'placeholder' => __('Download quote PDF', 'cart-pdf-for-woocommerce'),
                    'type'        => 'text',
                    'css'         => 'min-width:300px;',
                ),
                array(
                    'title'       => __('Quote Button Label', 'cart-pdf-for-woocommerce'),
                    'desc'        => __('Custom label for Request Quote button (leave blank to inherit default)', 'cart-pdf-for-woocommerce'),
                    'id'          => 'cart_pdf_product_quote_label',
                    'default'     => '',
                    'placeholder' => __('Request a quote', 'cart-pdf-for-woocommerce'),
                    'type'        => 'text',
                    'css'         => 'min-width:300px;',
                ),
                array(
                    'title'   => __('Button CSS Class', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Custom CSS classes for product page buttons (optional, e.g. <code>button alt</code>)', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_product_button_class',
                    'default' => 'button alt wp-element-button',
                    'type'    => 'text',
                    'css'     => 'min-width:300px;',
                ),
                array(
                    'type' => 'sectionend',
                    'id'   => 'cart_pdf_product_section',
                ),
            );

            return $settings;
        }

        /**
         * Quote Request Form Settings.
         *
         * @return array
         */
        private function get_quote_form_settings()
        {
            $settings = array(
                array(
                    'title' => __('Quote Request Modal Configuration', 'cart-pdf-for-woocommerce'),
                    'type'  => 'title',
                    'desc'  => __('Customize the fields, titles, and messages displayed inside the customer quote request popup form.', 'cart-pdf-for-woocommerce'),
                    'id'    => 'cart_pdf_quote_options',
                ),
                array(
                    'title'   => __('Modal Popup Title', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Title shown in the quote request modal header', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_modal_title',
                    'default' => __('Request a Price Quote', 'cart-pdf-for-woocommerce'),
                    'type'    => 'text',
                    'css'     => 'min-width:350px;',
                ),
                array(
                    'title'   => __('Modal Description', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Subtitle or instructions displayed above the form fields', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_modal_desc',
                    'default' => __('Please fill in your contact information below. We will send you an official price quote for your cart.', 'cart-pdf-for-woocommerce'),
                    'type'    => 'textarea',
                    'css'     => 'min-width:350px; height:80px;',
                ),
                array(
                    'title'   => __('Phone Field', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Show phone number input on the form', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_field_phone',
                    'default' => 'optional',
                    'type'    => 'select',
                    'options' => array(
                        'required' => __('Required', 'cart-pdf-for-woocommerce'),
                        'optional' => __('Optional', 'cart-pdf-for-woocommerce'),
                        'disabled' => __('Disabled / Hide', 'cart-pdf-for-woocommerce'),
                    ),
                ),
                array(
                    'title'   => __('Company Name Field', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Show company name input on the form', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_field_company',
                    'default' => 'optional',
                    'type'    => 'select',
                    'options' => array(
                        'required' => __('Required', 'cart-pdf-for-woocommerce'),
                        'optional' => __('Optional', 'cart-pdf-for-woocommerce'),
                        'disabled' => __('Disabled / Hide', 'cart-pdf-for-woocommerce'),
                    ),
                ),
                array(
                    'title'   => __('Message / Note Field', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Show customer note / special requirements textarea', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_field_message',
                    'default' => 'optional',
                    'type'    => 'select',
                    'options' => array(
                        'required' => __('Required', 'cart-pdf-for-woocommerce'),
                        'optional' => __('Optional', 'cart-pdf-for-woocommerce'),
                        'disabled' => __('Disabled / Hide', 'cart-pdf-for-woocommerce'),
                    ),
                ),
                array(
                    'title'   => __('Submit Button Text', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Label on the form submit button', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_submit_label',
                    'default' => __('Submit Quote Request', 'cart-pdf-for-woocommerce'),
                    'type'    => 'text',
                    'css'     => 'min-width:300px;',
                ),
                array(
                    'title'   => __('Success Message', 'cart-pdf-for-woocommerce'),
                    'desc'    => __('Notification shown to the customer upon successful submission', 'cart-pdf-for-woocommerce'),
                    'id'      => 'cart_pdf_quote_success_message',
                    'default' => __('Thank you! Your quote request has been sent successfully. We will contact you soon.', 'cart-pdf-for-woocommerce'),
                    'type'    => 'textarea',
                    'css'     => 'min-width:350px; height:80px;',
                ),
                array(
                    'type' => 'sectionend',
                    'id'   => 'cart_pdf_quote_options',
                ),
            );

            return $settings;
        }

        /**
         * Render Status & Page Detection Overview Box.
         */
        public function render_status_overview()
        {
            $cart_page_id     = function_exists('wc_get_page_id') ? wc_get_page_id('cart') : get_option('woocommerce_cart_page_id');
            $checkout_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : get_option('woocommerce_cart_page_id');

            $cart_post     = $cart_page_id > 0 ? get_post($cart_page_id) : null;
            $checkout_post = $checkout_page_id > 0 ? get_post($checkout_page_id) : null;

            // Cart Detection
            $is_cart_block      = false;
            $cart_has_pdf_block = false;
            $cart_type_label    = __('Not Found', 'cart-pdf-for-woocommerce');
            $cart_badge_class   = 'badge-warning';

            if ($cart_post && !empty($cart_post->post_content)) {
                if (has_block('woocommerce/cart', $cart_post->post_content)) {
                    $is_cart_block      = true;
                    $cart_has_pdf_block = has_block('yee-block/yee-pdf', $cart_post->post_content);
                    $cart_type_label    = __('Gutenberg Cart Block', 'cart-pdf-for-woocommerce');
                    $cart_badge_class   = 'badge-success';
                } elseif (has_shortcode($cart_post->post_content, 'woocommerce_cart') || strpos($cart_post->post_content, '[woocommerce_cart]') !== false) {
                    $cart_type_label  = __('Classic Shortcode [woocommerce_cart]', 'cart-pdf-for-woocommerce');
                    $cart_badge_class = 'badge-info';
                } else {
                    $cart_type_label  = __('Custom / Other', 'cart-pdf-for-woocommerce');
                    $cart_badge_class = 'badge-secondary';
                }
            }

            // Checkout Detection
            $is_checkout_block = false;
            $checkout_type_label  = __('Not Found', 'cart-pdf-for-woocommerce');
            $checkout_badge_class = 'badge-warning';

            if ($checkout_post && !empty($checkout_post->post_content)) {
                if (has_block('woocommerce/checkout', $checkout_post->post_content)) {
                    $is_checkout_block    = true;
                    $checkout_type_label  = __('Gutenberg Checkout Block', 'cart-pdf-for-woocommerce');
                    $checkout_badge_class = 'badge-success';
                } elseif (has_shortcode($checkout_post->post_content, 'woocommerce_checkout') || strpos($checkout_post->post_content, '[woocommerce_checkout]') !== false) {
                    $checkout_type_label  = __('Classic Shortcode [woocommerce_checkout]', 'cart-pdf-for-woocommerce');
                    $checkout_badge_class = 'badge-info';
                } else {
                    $checkout_type_label  = __('Custom / Other', 'cart-pdf-for-woocommerce');
                    $checkout_badge_class = 'badge-secondary';
                }
            }

            $insert_block_url = wp_nonce_url(
                admin_url('admin.php?page=wc-settings&tab=cart_pdf&cart_pdf_action=auto_insert_block'),
                'cart_pdf_quick_action'
            );
            ?>
            <tr valign="top">
                <td colspan="2" style="padding: 0;">
                    <div class="cart-pdf-status-card">
                        <div class="cart-pdf-status-grid">
                            <!-- Cart Page Info -->
                            <div class="status-col">
                                <div class="status-col-header">
                                    <span class="dashicons dashicons-cart"></span>
                                    <h4><?php esc_html_e('Cart Page Status', 'cart-pdf-for-woocommerce'); ?></h4>
                                    <span class="status-badge <?php echo esc_attr($cart_badge_class); ?>">
                                        <?php echo esc_html($cart_type_label); ?>
                                    </span>
                                </div>
                                <div class="status-col-body">
                                    <?php if ($is_cart_block) : ?>
                                        <p class="status-desc">
                                            <?php if ($cart_has_pdf_block) : ?>
                                                <span class="dashicons dashicons-yes-alt text-success"></span>
                                                <strong><?php esc_html_e('Integrated:', 'cart-pdf-for-woocommerce'); ?></strong> <?php esc_html_e('The "Cart PDF & Quote Buttons" block is active inside your Cart totals.', 'cart-pdf-for-woocommerce'); ?>
                                            <?php else : ?>
                                                <span class="dashicons dashicons-warning text-warning"></span>
                                                <strong><?php esc_html_e('Block Cart detected:', 'cart-pdf-for-woocommerce'); ?></strong> <?php esc_html_e('Block is not yet added to the Cart block tree.', 'cart-pdf-for-woocommerce'); ?>
                                            <?php endif; ?>
                                        </p>
                                        <div class="status-actions">
                                            <?php if (!$cart_has_pdf_block) : ?>
                                                <a href="<?php echo esc_url($insert_block_url); ?>" class="button button-primary button-small">
                                                    <span class="dashicons dashicons-plus" style="vertical-align: middle; margin-top: -2px;"></span>
                                                    <?php esc_html_e('Auto-Insert Block to Cart Page', 'cart-pdf-for-woocommerce'); ?>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($cart_page_id > 0) : ?>
                                                <a href="<?php echo esc_url(get_edit_post_link($cart_page_id)); ?>" class="button button-secondary button-small" target="_blank">
                                                    <?php esc_html_e('Edit Cart Page', 'cart-pdf-for-woocommerce'); ?>
                                                </a>
                                                <a href="<?php echo esc_url(get_permalink($cart_page_id)); ?>" class="button button-link button-small" target="_blank">
                                                    <?php esc_html_e('View Cart', 'cart-pdf-for-woocommerce'); ?> &rarr;
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else : ?>
                                        <p class="status-desc">
                                            <span class="dashicons dashicons-yes-alt text-success"></span>
                                            <strong><?php esc_html_e('Auto-Hooked:', 'cart-pdf-for-woocommerce'); ?></strong> <?php esc_html_e('On Classic Cart, the button automatically renders below the cart totals via standard WooCommerce hooks.', 'cart-pdf-for-woocommerce'); ?>
                                        </p>
                                        <?php if ($cart_page_id > 0) : ?>
                                            <div class="status-actions">
                                                <a href="<?php echo esc_url(get_permalink($cart_page_id)); ?>" class="button button-secondary button-small" target="_blank">
                                                    <?php esc_html_e('View Cart Page', 'cart-pdf-for-woocommerce'); ?> &rarr;
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Checkout Page Info -->
                            <div class="status-col">
                                <div class="status-col-header">
                                    <span class="dashicons dashicons-money-alt"></span>
                                    <h4><?php esc_html_e('Checkout Page Status', 'cart-pdf-for-woocommerce'); ?></h4>
                                    <span class="status-badge <?php echo esc_attr($checkout_badge_class); ?>">
                                        <?php echo esc_html($checkout_type_label); ?>
                                    </span>
                                </div>
                                <div class="status-col-body">
                                    <?php if ($is_checkout_block) : ?>
                                        <p class="status-desc">
                                            <strong><?php esc_html_e('Gutenberg Block Checkout:', 'cart-pdf-for-woocommerce'); ?></strong> <?php esc_html_e('The buttons are not added to a block Checkout page automatically. Add the "Cart PDF & Quote Buttons" block to the Checkout page in the editor, or put the shortcode [cart_pdf_button] on the page.', 'cart-pdf-for-woocommerce'); ?>
                                        </p>
                                    <?php else : ?>
                                        <p class="status-desc">
                                            <span class="dashicons dashicons-yes-alt text-success"></span>
                                            <strong><?php esc_html_e('Classic Checkout:', 'cart-pdf-for-woocommerce'); ?></strong> <?php esc_html_e('When enabled, the button automatically appears after the order submit button.', 'cart-pdf-for-woocommerce'); ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($checkout_page_id > 0) : ?>
                                        <div class="status-actions">
                                            <a href="<?php echo esc_url(get_edit_post_link($checkout_page_id)); ?>" class="button button-secondary button-small" target="_blank">
                                                <?php esc_html_e('Edit Checkout Page', 'cart-pdf-for-woocommerce'); ?>
                                            </a>
                                            <a href="<?php echo esc_url(get_permalink($checkout_page_id)); ?>" class="button button-link button-small" target="_blank">
                                                <?php esc_html_e('View Checkout', 'cart-pdf-for-woocommerce'); ?> &rarr;
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </td>
            </tr>
            <?php
        }

        /**
         * Enqueue Admin Styles and Scripts for Cart PDF settings page.
         *
         * @param string $hook Current admin page hook.
         */
        public function admin_enqueue_scripts($hook)
        {
            if ('woocommerce_page_wc-settings' !== $hook) {
                return;
            }

            if (!isset($_GET['tab']) || 'cart_pdf' !== $_GET['tab']) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
                return;
            }

            wp_enqueue_style(
                'cart-pdf-admin-settings-css',
                YEEADDONS_CART_PDF_PLUGIN_URL . 'backend/css/admin-settings.css',
                array(),
                '1.2.1'
            );

            if (wp_script_is('selectWoo', 'registered')) {
                wp_enqueue_script('selectWoo');
                wp_enqueue_style('select2');
            } elseif (wp_script_is('select2', 'registered')) {
                wp_enqueue_script('select2');
                wp_enqueue_style('select2');
            }

            // Fetch roles, categories & products for conditional logic
            $roles = function_exists('get_editable_roles') ? get_editable_roles() : array();
            $r_opts = array();
            foreach ($roles as $rk => $rd) {
                $r_opts[$rk] = $rd['name'];
            }

            $categories = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
            $c_opts = array();
            if (!empty($categories) && !is_wp_error($categories)) {
                foreach ($categories as $c) {
                    $c_opts[$c->term_id] = $c->name;
                }
            }

            $products = get_posts(array(
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => 150,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ));
            $prod_opts = array();
            foreach ($products as $p) {
                $prod_opts[$p->ID] = '#' . $p->ID . ' - ' . ($p->post_title ? $p->post_title : __('(Untitled Product)', 'cart-pdf-for-woocommerce'));
            }

            $curr_symbol = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$';

            wp_enqueue_script(
                'cart-pdf-admin-conditional-logic',
                YEEADDONS_CART_PDF_PLUGIN_URL . 'backend/js/admin-conditional-logic.js',
                array('jquery'),
                '1.2.1',
                true
            );

            wp_localize_script('cart-pdf-admin-conditional-logic', 'cartPdfConditionalParams', array(
                'rolesData'      => $r_opts,
                'catsData'       => $c_opts,
                'prodsData'      => $prod_opts,
                'currencySymbol' => $curr_symbol,
                'i18n'           => array(
                    'selectRoles'       => __('Select roles...', 'cart-pdf-for-woocommerce'),
                    'selectProducts'    => __('Select products...', 'cart-pdf-for-woocommerce'),
                    'selectCategories'  => __('Select categories...', 'cart-pdf-for-woocommerce'),
                    'loggedIn'          => __('Logged In', 'cart-pdf-for-woocommerce'),
                    'guest'             => __('Guest', 'cart-pdf-for-woocommerce'),
                    'contains'          => __('contains in cart', 'cart-pdf-for-woocommerce'),
                    'notContains'       => __('does not contain in cart', 'cart-pdf-for-woocommerce'),
                    'isApplied'         => __('is applied', 'cart-pdf-for-woocommerce'),
                    'isNotApplied'      => __('is not applied', 'cart-pdf-for-woocommerce'),
                    'couponPlaceholder' => __('Any coupon, or code', 'cart-pdf-for-woocommerce'),
                    'userRole'          => __('User Role', 'cart-pdf-for-woocommerce'),
                    'loginStatus'       => __('User Login Status', 'cart-pdf-for-woocommerce'),
                    /* translators: %s: currency symbol */
                    'cartTotal'         => sprintf(__('Cart Subtotal (%s)', 'cart-pdf-for-woocommerce'), $curr_symbol),
                    'cartItemCount'     => __('Cart Items Count', 'cart-pdf-for-woocommerce'),
                    'productInCart'     => __('Product in Cart', 'cart-pdf-for-woocommerce'),
                    'productCat'        => __('Product Category', 'cart-pdf-for-woocommerce'),
                    'couponApplied'     => __('Coupon Applied', 'cart-pdf-for-woocommerce'),
                    'and'               => __('And', 'cart-pdf-for-woocommerce'),
                    'deleteRule'        => __('Delete rule', 'cart-pdf-for-woocommerce'),
                ),
            ));
        }

        /**
         * Render Custom PDF Template Selection Dropdown.
         *
         * @param array $value Field arguments.
         */
        public function render_template_select($value)
        {
            $option_value = get_option($value['id'], $value['default']);
            if (empty($option_value)) {
                $option_value = get_option('yeepdf_woocommerce_cart_setup', '');
            }

            // Query published yeepdf templates
            $templates = get_posts(array(
                'post_type'      => 'yeepdf',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ));

            $builder_url = admin_url('edit.php?post_type=yeepdf');
            $new_url     = admin_url('post-new.php?post_type=yeepdf');
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="<?php echo esc_attr($value['id']); ?>"><?php echo esc_html($value['title']); ?></label>
                </th>
                <td class="forminp">
                    <select name="<?php echo esc_attr($value['id']); ?>" id="<?php echo esc_attr($value['id']); ?>" style="min-width: 300px;">
                        <option value=""><?php esc_html_e('— Select a PDF Template —', 'cart-pdf-for-woocommerce'); ?></option>
                        <?php foreach ($templates as $tmpl) : 
                            /* translators: %d: Template ID */
                            $tmpl_title = $tmpl->post_title ? $tmpl->post_title : sprintf(__('Untitled Template #%d', 'cart-pdf-for-woocommerce'), (int) $tmpl->ID);
                        ?>
                            <option value="<?php echo esc_attr($tmpl->ID); ?>" <?php selected($option_value, $tmpl->ID); ?>>
                                <?php echo esc_html($tmpl_title); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description" style="margin-top: 6px;">
                        <?php echo esc_html($value['desc']); ?>
                        <br>
                        <a href="<?php echo esc_url($builder_url); ?>" target="_blank" style="margin-right: 12px;">
                            <span class="dashicons dashicons-edit" style="font-size: 16px; vertical-align: text-bottom;"></span>
                            <?php esc_html_e('Manage PDF Templates', 'cart-pdf-for-woocommerce'); ?>
                        </a>
                        <a href="<?php echo esc_url($new_url); ?>" target="_blank">
                            <span class="dashicons dashicons-plus-alt2" style="font-size: 16px; vertical-align: text-bottom;"></span>
                            <?php esc_html_e('Create New Template', 'cart-pdf-for-woocommerce'); ?>
                        </a>
                    </p>
                </td>
            </tr>
            <?php
        }

        /**
         * Handle 1-click quick actions (e.g., auto-insert block).
         */
        public function handle_quick_actions()
        {
            if (
                isset($_GET['page'], $_GET['tab'], $_GET['cart_pdf_action']) &&
                'wc-settings' === $_GET['page'] &&
                'cart_pdf' === $_GET['tab'] &&
                'auto_insert_block' === $_GET['cart_pdf_action']
            ) {
                check_admin_referer('cart_pdf_quick_action');

                if (!current_user_can('manage_woocommerce')) {
                    wp_die(esc_html__('You do not have permission to perform this action.', 'cart-pdf-for-woocommerce'));
                }

                $template_id = get_option('cart_pdf_template_id', get_option('yeepdf_woocommerce_cart_setup', ''));
                if (function_exists('yeeaddons_cart_pdf_auto_insert_cart_block')) {
                    // No label in the block: its buttons follow the labels of this settings page.
                    yeeaddons_cart_pdf_auto_insert_cart_block($template_id);
                }

                wp_safe_redirect(admin_url('admin.php?page=wc-settings&tab=cart_pdf&inserted=1'));
                exit;
            }
        }

        /**
         * Save settings and custom conditional logic rules.
         */
        public function save()
        {
            if (!current_user_can('manage_woocommerce')) {
                return;
            }

            check_admin_referer('woocommerce-settings');

            parent::save();

            global $current_section;

            // Only process custom conditional logic rules when saving the General & Display section
            if (empty($current_section)) {
                if (isset($_POST['cart_pdf_conditions_enabled'])) {
                    update_option('cart_pdf_conditions_enabled', sanitize_text_field(wp_unslash($_POST['cart_pdf_conditions_enabled'])));
                } else {
                    update_option('cart_pdf_conditions_enabled', 'no');
                }

                if (isset($_POST['cart_pdf_conditions_action'])) {
                    $action = sanitize_text_field(wp_unslash($_POST['cart_pdf_conditions_action']));
                    update_option('cart_pdf_conditions_action', in_array($action, array('show', 'hide'), true) ? $action : 'show');
                }

                if (isset($_POST['cart_pdf_conditions_match'])) {
                    $match = sanitize_text_field(wp_unslash($_POST['cart_pdf_conditions_match']));
                    update_option('cart_pdf_conditions_match', in_array($match, array('all', 'any'), true) ? $match : 'all');
                }

                if (isset($_POST['cart_pdf_rules']) && is_array($_POST['cart_pdf_rules'])) {
                    $raw_rules   = wp_unslash($_POST['cart_pdf_rules']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    $clean_rules = array();

                    foreach ($raw_rules as $rule) {
                        if (!empty($rule['field'])) {
                            $val = '';
                            if (isset($rule['value'])) {
                                if (is_array($rule['value'])) {
                                    $val = array_map('sanitize_text_field', $rule['value']);
                                } else {
                                    $val = sanitize_text_field($rule['value']);
                                }
                            }

                            $clean_rules[] = array(
                                'field'    => sanitize_text_field($rule['field']),
                                'operator' => isset($rule['operator']) ? sanitize_text_field($rule['operator']) : 'is',
                                'value'    => $val,
                            );
                        }
                    }
                    update_option('cart_pdf_conditional_rules', $clean_rules);
                } else {
                    update_option('cart_pdf_conditional_rules', array());
                }
            }
        }

        /**
         * Render dynamic Conditional Logic Builder field.
         */
        public function render_conditional_logic_builder($value)
        {
            $enabled = get_option('cart_pdf_conditions_enabled', 'no');
            $action  = get_option('cart_pdf_conditions_action', 'show');
            $match   = get_option('cart_pdf_conditions_match', 'all');
            $rules   = get_option('cart_pdf_conditional_rules', array());

            if (empty($rules) || !is_array($rules)) {
                $rules = array(
                    array(
                        'field'    => 'user_role',
                        'operator' => 'is',
                        'value'    => 'customer',
                    ),
                );
            }

            // Fetch roles, categories & products for schema
            $roles = function_exists('get_editable_roles') ? get_editable_roles() : array();
            $categories = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
            $products = get_posts(array(
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => 150,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ));
            $prod_opts = array();
            foreach ($products as $p) {
                $prod_opts[$p->ID] = '#' . $p->ID . ' - ' . ($p->post_title ? $p->post_title : __('(Untitled Product)', 'cart-pdf-for-woocommerce'));
            }

            $curr_symbol = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$';
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label><?php esc_html_e('Conditional Logic', 'cart-pdf-for-woocommerce'); ?></label>
                </th>
                <td class="forminp" style="padding-top: 15px;">
                    <div class="cart-pdf-cl-wrapper">
                        
                        <!-- Toggle Switch Header -->
                        <div class="cart-pdf-cl-header" style="<?php echo ('yes' === $enabled) ? 'margin-bottom: 18px;' : ''; ?>">
                            <label class="cart-pdf-switch">
                                <input type="checkbox" name="cart_pdf_conditions_enabled" id="cart_pdf_conditions_enabled" value="yes" <?php checked('yes', $enabled); ?>>
                                <span class="cart-pdf-slider"></span>
                            </label>
                            <span class="cart-pdf-switch-title"><?php esc_html_e('Enable Conditional Logic', 'cart-pdf-for-woocommerce'); ?></span>
                            <span class="woocommerce-help-tip" data-tip="<?php esc_attr_e('Show or hide the buttons dynamically based on conditional rules.', 'cart-pdf-for-woocommerce'); ?>"></span>
                        </div>

                        <!-- Conditional Logic Body -->
                        <div id="cart-pdf-cl-body" style="display: <?php echo ('yes' === $enabled) ? 'block' : 'none'; ?>; border-top: 1px solid #e2e4e7; padding-top: 16px;">
                            
                            <!-- Action Statement Row -->
                            <div class="cart-pdf-cl-action-row">
                                <select name="cart_pdf_conditions_action" id="cart_pdf_conditions_action" style="font-weight: 600; border-radius: 4px; height: 36px; padding: 0 10px; border-color: #8c8f94;">
                                    <option value="show" <?php selected('show', $action); ?>><?php esc_html_e('Show', 'cart-pdf-for-woocommerce'); ?></option>
                                    <option value="hide" <?php selected('hide', $action); ?>><?php esc_html_e('Hide', 'cart-pdf-for-woocommerce'); ?></option>
                                </select>
                                <span style="font-style: italic; color: #50575e;"><?php esc_html_e('this field if', 'cart-pdf-for-woocommerce'); ?></span>
                                <select name="cart_pdf_conditions_match" id="cart_pdf_conditions_match" style="font-weight: 600; border-radius: 4px; height: 36px; padding: 0 10px; border-color: #8c8f94;">
                                    <option value="all" <?php selected('all', $match); ?>><?php esc_html_e('All', 'cart-pdf-for-woocommerce'); ?></option>
                                    <option value="any" <?php selected('any', $match); ?>><?php esc_html_e('Any', 'cart-pdf-for-woocommerce'); ?></option>
                                </select>
                                <span style="color: #50575e;"><?php esc_html_e('of the following match:', 'cart-pdf-for-woocommerce'); ?></span>
                            </div>

                            <!-- Rules List -->
                            <div id="cart-pdf-cl-rules-container">
                                <?php foreach ($rules as $idx => $r) : 
                                    $field    = isset($r['field']) ? $r['field'] : 'user_role';
                                    $operator = isset($r['operator']) ? $r['operator'] : 'is';
                                    $val      = isset($r['value']) ? $r['value'] : '';
                                ?>
                                    <div class="cart-pdf-rule-row" data-index="<?php echo esc_attr($idx); ?>">
                                        
                                        <!-- Field Dropdown -->
                                        <select name="cart_pdf_rules[<?php echo esc_attr($idx); ?>][field]" class="cart-pdf-field-select" style="min-width: 175px; height: 36px; border-radius: 4px; border-color: #8c8f94;">
                                            <option value="user_role" <?php selected('user_role', $field); ?>><?php esc_html_e('User Role', 'cart-pdf-for-woocommerce'); ?></option>
                                            <option value="login_status" <?php selected('login_status', $field); ?>><?php esc_html_e('User Login Status', 'cart-pdf-for-woocommerce'); ?></option>
                                            <option value="cart_total" <?php selected('cart_total', $field); ?>><?php 
                                            /* translators: %s: currency symbol */
                                            printf(esc_html__('Cart Subtotal (%s)', 'cart-pdf-for-woocommerce'), esc_html($curr_symbol)); ?></option>
                                            <option value="cart_item_count" <?php selected('cart_item_count', $field); ?>><?php esc_html_e('Cart Items Count', 'cart-pdf-for-woocommerce'); ?></option>
                                            <option value="product" <?php selected('product', $field); ?>><?php esc_html_e('Product in Cart', 'cart-pdf-for-woocommerce'); ?></option>
                                            <option value="product_cat" <?php selected('product_cat', $field); ?>><?php esc_html_e('Product Category', 'cart-pdf-for-woocommerce'); ?></option>
                                            <option value="coupon" <?php selected('coupon', $field); ?>><?php esc_html_e('Coupon Applied', 'cart-pdf-for-woocommerce'); ?></option>
                                        </select>

                                        <!-- Operator Dropdown -->
                                        <select name="cart_pdf_rules[<?php echo esc_attr($idx); ?>][operator]" class="cart-pdf-operator-select" style="min-width: 110px; height: 36px; border-radius: 4px; border-color: #8c8f94;" data-selected="<?php echo esc_attr($operator); ?>">
                                            <!-- Injected via JS based on field -->
                                        </select>

                                        <!-- Value Element -->
                                        <div class="cart-pdf-value-wrap" style="display: inline-block;" data-value="<?php echo esc_attr(is_array($val) ? wp_json_encode($val) : $val); ?>" data-name="cart_pdf_rules[<?php echo esc_attr($idx); ?>][value]">
                                            <!-- Injected via JS based on field -->
                                        </div>

                                        <!-- AND Button -->
                                        <button type="button" class="button cart-pdf-btn-and">
                                            <?php esc_html_e('And', 'cart-pdf-for-woocommerce'); ?>
                                        </button>

                                        <!-- Delete Trash Icon Button -->
                                        <button type="button" class="cart-pdf-btn-remove" title="<?php esc_attr_e('Delete rule', 'cart-pdf-for-woocommerce'); ?>">
                                            <span class="dashicons dashicons-trash" style="font-size: 20px; width: 20px; height: 20px;"></span>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                        </div>
                    </div>
                </td>
            </tr>
            <?php
        }
    }

endif;
