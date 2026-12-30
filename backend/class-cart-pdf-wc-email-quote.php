<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Yeeaddons_Cart_PDF_WC_Email_Quote
 *
 * Extends WooCommerce WC_Email to appear under WooCommerce > Settings > Emails.
 */
class Yeeaddons_Cart_PDF_WC_Email_Quote extends WC_Email
{
    /**
     * Quote ID.
     *
     * @var int
     */
    public $quote_id = 0;

    /**
     * PDF files made for the email that is being sent (deleted after sending).
     *
     * @var array
     */
    protected $temp_files = array();

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->id             = 'customer_price_quote';
        $this->title          = __('Price Quote', 'cart-pdf-for-woocommerce');
        $this->description    = __('Price quote emails are sent to customers when the store sends an official quotation.', 'cart-pdf-for-woocommerce');
        $this->customer_email = true;

        $this->heading = __('Your Price Quote from {site_title}', 'cart-pdf-for-woocommerce');
        $this->subject = __('[ {site_title} ] Price Quote #{quote_id} for Your Request', 'cart-pdf-for-woocommerce');

        // Template paths for WooCommerce Template Override system
        $this->template_html  = 'emails/customer-price-quote.php';
        $this->template_plain = 'emails/plain/customer-price-quote.php';
        $this->template_base  = YEEADDONS_CART_PDF_PLUGIN_PATH . 'templates/';

        // Triggers for this email
        add_action('yeeaddons_send_quote_email_notification', array($this, 'trigger'), 10, 1);

        parent::__construct();
    }

    /**
     * Trigger the email sending.
     *
     * @param int $quote_id Quote post ID.
     * @return bool
     */
    public function trigger($quote_id)
    {
        $this->setup_locale();

        $this->quote_id = absint($quote_id);
        $this->object   = get_post($this->quote_id);

        if (!$this->object || 'cart_quote' !== $this->object->post_type) {
            $this->restore_locale();
            return false;
        }

        $customer_email = get_post_meta($this->quote_id, '_customer_email', true);
        $customer_name  = get_post_meta($this->quote_id, '_customer_name', true);

        if (empty($customer_email) || !is_email($customer_email)) {
            $this->restore_locale();
            return false;
        }

        $this->recipient = $customer_email;

        $this->placeholders['{quote_id}']      = $this->quote_id;
        $this->placeholders['{customer_name}'] = !empty($customer_name) ? $customer_name : __('Valued Customer', 'cart-pdf-for-woocommerce');
        $this->placeholders['{site_title}']    = $this->get_blogname();

        if ($this->is_enabled() && $this->get_recipient()) {
            $sent = $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
            $this->delete_temp_files();
            $this->restore_locale();
            return $sent;
        }

        $this->restore_locale();
        return false;
    }

    /**
     * Get email headers.
     *
     * @return string
     */
    public function get_headers()
    {
        $headers = 'Content-Type: ' . $this->get_content_type() . "\r\n";
        return apply_filters('woocommerce_email_headers', $headers, $this->id, $this->object, $this); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.WP.Hooks.DontUsePHPHooks
    }

    /**
     * Get email attachments.
     *
     * The PDF is made inside this request: a loopback HTTP request has no login cookie, so the PDF
     * endpoint refused it and the email left without its attachment.
     *
     * @return array
     */
    public function get_attachments()
    {
        $attachments = array();

        if ('yes' === $this->get_option('attach_pdf', 'yes') && $this->quote_id) {
            require_once YEEADDONS_CART_PDF_PLUGIN_PATH . 'backend/class-cart-pdf-quote-cpt.php';
            $file_path = Yeeaddons_Cart_PDF_Quote_CPT::create_quote_pdf_file($this->quote_id);

            if ($file_path) {
                $attachments[]      = $file_path;
                $this->temp_files[] = $file_path;
            }
        }

        return apply_filters('woocommerce_email_attachments', $attachments, $this->id, $this->object, $this); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
    }

    /**
     * The attached PDF holds customer data: it does not stay in the uploads folder after the email is sent.
     * Return true on "yeeaddons_cart_pdf_keep_email_pdf" when a mail queue sends the email later.
     */
    protected function delete_temp_files()
    {
        $files            = $this->temp_files;
        $this->temp_files = array();

        if (apply_filters('yeeaddons_cart_pdf_keep_email_pdf', false, $this->quote_id, $files)) {
            return;
        }
        foreach ($files as $file_path) {
            Yeeaddons_Cart_PDF_Quote_CPT::delete_quote_pdf_file($file_path);
        }
    }

    /**
     * Build and resolve template variables (with rich Dummy Data fallback for previews).
     *
     * @return array
     */
    protected function get_template_args()
    {
        $quote_id = $this->quote_id;

        if ($quote_id > 0 && get_post($quote_id)) {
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
            // Two decimals are enough for the labels ("Discount (10%)"); the amounts are stored as they are.
            $discount_percent = (float) yeeaddons_cart_pdf_format_percent(get_post_meta($quote_id, '_discount_percent', true));
            $discount_amount  = (float) get_post_meta($quote_id, '_discount_amount', true);
            $tax_percent      = (float) yeeaddons_cart_pdf_format_percent(get_post_meta($quote_id, '_tax_percent', true));
            $tax_label        = get_post_meta($quote_id, '_tax_label', true);
            if (empty($tax_label)) {
                $tax_label = 'Tax';
            }
            $tax_amount       = (float) get_post_meta($quote_id, '_tax_amount', true);
            $shipping_amount  = (float) get_post_meta($quote_id, '_shipping_amount', true);
            $total_amount     = (float) get_post_meta($quote_id, '_total_amount', true);
        } else {
            // Dummy Data for Preview Mode
            $quote_id         = 1024;
            $customer_name    = 'Alex Johnson';
            $customer_email   = 'alex.johnson@example.com';
            $customer_phone   = '+1 (555) 234-5678';
            $customer_company = 'Acme Corporation';
            $customer_address = '123 Business Avenue, Suite 100';
            $customer_city    = 'New York, NY 10001';
            $customer_message = 'Please provide the best pricing and lead time for our bulk corporate order.';
            $valid_until      = gmdate('Y-m-d', strtotime('+30 days'));

            $cart_items = array(
                array(
                    'product_id' => 1,
                    'name'       => 'Premium Ergonomic Office Chair',
                    'sku'        => 'CHAIR-001',
                    'quantity'   => 2,
                    'unit_price' => 250.00,
                    'subtotal'   => 500.00,
                ),
                array(
                    'product_id' => 2,
                    'name'       => 'Adjustable Standing Desk (Solid Oak)',
                    'sku'        => 'DESK-002',
                    'quantity'   => 1,
                    'unit_price' => 450.00,
                    'subtotal'   => 450.00,
                ),
                array(
                    'product_id' => 3,
                    'name'       => 'Dual Monitor Heavy Duty Arm Mount',
                    'sku'        => 'MOUNT-003',
                    'quantity'   => 2,
                    'unit_price' => 75.00,
                    'subtotal'   => 150.00,
                ),
            );

            $subtotal_amount  = 1100.00;
            $discount_percent = 10.0;
            $discount_amount  = 110.00;
            $tax_percent      = 8.0;
            $tax_label        = 'Tax';
            $tax_amount       = 79.20;
            $shipping_amount  = 45.00;
            $total_amount     = 1114.20;
        }

        return array(
            'quote_id'           => $quote_id,
            'customer_name'      => $customer_name,
            'customer_email'     => $customer_email,
            'customer_phone'     => $customer_phone,
            'customer_company'   => $customer_company,
            'customer_address'   => $customer_address,
            'customer_city'      => $customer_city,
            'customer_message'   => $customer_message,
            'valid_until'        => $valid_until,
            'cart_items'         => $cart_items,
            'subtotal_amount'    => $subtotal_amount,
            'discount_percent'   => $discount_percent,
            'discount_amount'    => $discount_amount,
            'tax_percent'        => $tax_percent,
            'tax_label'          => $tax_label,
            'tax_amount'         => $tax_amount,
            'shipping_amount'    => $shipping_amount,
            'total_amount'       => $total_amount,
            'email_heading'      => $this->get_heading(),
            'additional_content' => $this->get_additional_content(),
            'blogname'           => $this->get_blogname(),
            'sent_to_admin'      => false,
            'plain_text'         => false,
            'email'              => $this,
        );
    }

    /**
     * Get content HTML.
     *
     * @return string
     */
    public function get_content_html()
    {
        $args = $this->get_template_args();
        $args['plain_text'] = false;
        return wc_get_template_html($this->template_html, $args, '', $this->template_base);
    }

    /**
     * Get content plain.
     *
     * @return string
     */
    public function get_content_plain()
    {
        $args = $this->get_template_args();
        $args['plain_text'] = true;
        return wc_get_template_html($this->template_plain, $args, '', $this->template_base);
    }

    /**
     * Initialize Settings Form Fields.
     */
    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __('Enable/Disable', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'type'    => 'checkbox',
                'label'   => __('Enable this email notification', 'cart-pdf-for-woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'default' => 'yes',
            ),
            'subject' => array(
                'title'       => __('Subject', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'type'        => 'text',
                'desc_tip'    => true,
                /* translators: %s: Placeholders */
                'description' => sprintf(__('Available placeholders: %s', 'woocommerce'), '<code>{site_title}, {quote_id}, {customer_name}</code>'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'placeholder' => $this->get_default_subject(),
                'default'     => '',
            ),
            'heading' => array(
                'title'       => __('Email heading', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'type'        => 'text',
                'desc_tip'    => true,
                /* translators: %s: Placeholders */
                'description' => sprintf(__('Available placeholders: %s', 'woocommerce'), '<code>{site_title}, {quote_id}, {customer_name}</code>'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'placeholder' => $this->get_default_heading(),
                'default'     => '',
            ),
            'attach_pdf' => array(
                'title'       => __('Attach PDF Quote', 'cart-pdf-for-woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'type'        => 'checkbox',
                'label'       => __('Attach the official PDF Quote file to this email', 'cart-pdf-for-woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'description' => __('When checked, the generated PDF quotation document will be sent as an email attachment.', 'cart-pdf-for-woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'default'     => 'yes',
            ),
            'additional_content' => array(
                'title'       => __('Additional content', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'type'        => 'textarea',
                'css'         => 'width:400px; height: 75px;',
                'placeholder' => __('N/A', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'default'     => __('If you have any questions or would like to proceed with this quote, please reply directly to this email.', 'cart-pdf-for-woocommerce'),
                'desc_tip'    => true,
                /* translators: %s: Placeholders */
                'description' => sprintf(__('Available placeholders: %s', 'woocommerce'), '<code>{site_title}, {quote_id}, {customer_name}</code>'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
            ),
            'email_type' => array(
                'title'       => __('Email type', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'type'        => 'select',
                'description' => __('Choose which format of email to send.', 'woocommerce'), //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                'default'     => 'html',
                'class'       => 'email_type wc-enhanced-select',
                'options'     => $this->get_email_type_options(),
                'desc_tip'    => true,
            ),
        );
    }
}
