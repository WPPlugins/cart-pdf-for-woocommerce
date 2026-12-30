<?php
/**
 * Custom Post Type for Quote Requests with Shopify-like Editor & Calculation.
 *
 * @package Cart_PDF_For_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Yeeaddons_Cart_PDF_Quote_CPT
{
    public function __construct()
    {
        add_action('init', array($this, 'register_post_type'));
        add_filter('manage_cart_quote_posts_columns', array($this, 'set_custom_columns'));
        add_action('manage_cart_quote_posts_custom_column', array($this, 'render_custom_column'), 10, 2);
        add_filter('manage_edit-cart_quote_sortable_columns', array($this, 'set_sortable_columns'));
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post_cart_quote', array($this, 'save_quote_meta'));
        add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
        add_action('admin_footer', array($this, 'render_admin_footer_scripts'));
        add_filter('post_row_actions', array($this, 'custom_row_actions'), 10, 2);

        // AJAX handler for "Email the quote" button
        add_action('wp_ajax_yeeaddons_email_quote_to_customer', array($this, 'handle_email_quote'));

        // AJAX handler for live WooCommerce product search
        add_action('wp_ajax_yeeaddons_quote_search_products', array($this, 'handle_ajax_search_products'));

        // AJAX handlers for Quote Notes
        add_action('wp_ajax_yeeaddons_add_quote_note', array($this, 'handle_ajax_add_quote_note'));
        add_action('wp_ajax_yeeaddons_delete_quote_note', array($this, 'handle_ajax_delete_quote_note'));

        // Admin menu count bubble
        add_action('admin_menu', array($this, 'add_quote_count_badge_to_menu'), 99);

        // Exclude internal quote notes from standard WP comments screen
        add_filter('comments_clauses', array($this, 'exclude_quote_notes_from_queries'), 10, 2);
        add_filter('comment_feed_where', array($this, 'exclude_quote_notes_from_feed'));
    }

    /**
     * Check if currently on `cart_quote` admin screen.
     */
    public function is_cart_quote_screen()
    {
        /* phpcs:disable WordPress.Security.NonceVerification.Recommended */
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && 'cart_quote' === $screen->post_type) {
            return true;
        }
        global $post, $typenow, $post_type;
        if ('cart_quote' === $post_type || 'cart_quote' === $typenow) {
            return true;
        }
        if (isset($_GET['post_type']) && 'cart_quote' === sanitize_text_field(wp_unslash($_GET['post_type']))) {
            return true;
        }
        if (isset($_GET['post']) && 'cart_quote' === get_post_type(sanitize_text_field(wp_unslash($_GET['post'])))) {
            return true;
        }
        if ($post && 'cart_quote' === $post->post_type) {
            return true;
        }
        return false;
        /* phpcs:enable WordPress.Security.NonceVerification.Recommended */
    }

    /**
     * AJAX Product search for order items editor (Supports Simple, Variable & Variations).
     */
    public function handle_ajax_search_products()
    {
        check_ajax_referer('cart_quote_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'cart-pdf-for-woocommerce')), 403);
        }

        $term = isset($_GET['term']) ? sanitize_text_field(wp_unslash($_GET['term'])) : '';
        $results = array();

        $args = array(
            'status' => 'publish',
            'limit'  => 50,
            'type'   => array('simple', 'variable', 'variation', 'grouped', 'external'),
        );

        if (!empty($term)) {
            $args['s'] = $term;
        }

        $products = wc_get_products($args);

        foreach ($products as $product) {
            if (!$product) {
                continue;
            }

            // If it's a Variable Product, fetch all its variations
            if ($product->is_type('variable')) {
                $child_ids = $product->get_children();
                if (!empty($child_ids)) {
                    foreach ($child_ids as $var_id) {
                        $variation = wc_get_product($var_id);
                        if (!$variation || !$variation->exists() || 'trash' === $variation->get_status()) {
                            continue;
                        }

                        $var_image_id  = $variation->get_image_id() ? $variation->get_image_id() : $product->get_image_id();
                        $var_image_url = $var_image_id ? wp_get_attachment_image_url($var_image_id, 'thumbnail') : '';
                        
                        $attr_summary = wc_get_formatted_variation($variation, true, false, false);
                        $var_name     = !empty($attr_summary) ? $product->get_name() . ' (' . $attr_summary . ')' : $variation->get_name();
                        $var_sku      = $variation->get_sku() ? $variation->get_sku() : $product->get_sku();
                        $var_price    = (float) $variation->get_price();

                        $results[] = array(
                            'id'              => $variation->get_id(),
                            'parent_id'       => $product->get_id(),
                            'name'            => $var_name,
                            'sku'             => $var_sku,
                            'price'           => $var_price,
                            'formatted_price' => wc_price($var_price),
                            'image_url'       => $var_image_url,
                            'is_variation'    => true,
                            'type'            => 'variation',
                        );
                    }
                }
            } elseif ($product->is_type('variation')) {
                // Direct variation match
                $parent_id   = $product->get_parent_id();
                $parent      = wc_get_product($parent_id);
                $parent_name = $parent ? $parent->get_name() : '';

                $var_image_id  = $product->get_image_id() ? $product->get_image_id() : ($parent ? $parent->get_image_id() : 0);
                $var_image_url = $var_image_id ? wp_get_attachment_image_url($var_image_id, 'thumbnail') : '';

                $attr_summary = wc_get_formatted_variation($product, true, false, false);
                $var_name     = !empty($parent_name) ? ($parent_name . ' (' . $attr_summary . ')') : $product->get_name();
                $var_sku      = $product->get_sku() ? $product->get_sku() : ($parent ? $parent->get_sku() : '');
                $var_price    = (float) $product->get_price();

                $results[] = array(
                    'id'              => $product->get_id(),
                    'parent_id'       => $parent_id,
                    'name'            => $var_name,
                    'sku'             => $var_sku,
                    'price'           => $var_price,
                    'formatted_price' => wc_price($var_price),
                    'image_url'       => $var_image_url,
                    'is_variation'    => true,
                    'type'            => 'variation',
                );
            } else {
                // Simple or other product types
                $image_id  = $product->get_image_id();
                $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : '';
                $price     = (float) $product->get_price();

                $results[] = array(
                    'id'              => $product->get_id(),
                    'parent_id'       => 0,
                    'name'            => $product->get_name(),
                    'sku'             => $product->get_sku(),
                    'price'           => $price,
                    'formatted_price' => wc_price($price),
                    'image_url'       => $image_url,
                    'is_variation'    => false,
                    'type'            => $product->get_type(),
                );
            }
        }

        // Deduplicate results by ID
        $seen_ids       = array();
        $unique_results = array();
        foreach ($results as $item) {
            if (!in_array($item['id'], $seen_ids, true)) {
                $seen_ids[]       = $item['id'];
                $unique_results[] = $item;
            }
        }

        wp_send_json_success($unique_results);
    }

    /**
     * Register CPT `cart_quote` under WooCommerce menu.
     */
    public function register_post_type()
    {
        $labels = array(
            'name'               => __('Quote Requests', 'cart-pdf-for-woocommerce'),
            'singular_name'      => __('Quote Request', 'cart-pdf-for-woocommerce'),
            'menu_name'          => __('Quote Requests', 'cart-pdf-for-woocommerce'),
            'all_items'          => __('Quote Requests', 'cart-pdf-for-woocommerce'),
            'add_new'            => __('Add New Quote', 'cart-pdf-for-woocommerce'),
            'add_new_item'       => __('Add New Quote Request', 'cart-pdf-for-woocommerce'),
            'edit_item'          => __('Quote Request', 'cart-pdf-for-woocommerce'),
            'view_item'          => __('View Quote Request', 'cart-pdf-for-woocommerce'),
            'search_items'       => __('Search Quote Requests', 'cart-pdf-for-woocommerce'),
            'not_found'          => __('No quote requests found.', 'cart-pdf-for-woocommerce'),
            'not_found_in_trash' => __('No quote requests found in Trash.', 'cart-pdf-for-woocommerce'),
        );

        $args = array(
            'labels'             => $labels,
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => true,
            'show_in_menu'       => 'woocommerce',
            'query_var'          => false,
            'rewrite'            => false,
            // Quotes hold customer details and negotiated prices: shop managers only
            // (with the default "post" capabilities every Contributor could list and open them).
            'capability_type'    => 'cart_quote',
            'capabilities'       => array(
                'edit_post'              => 'manage_woocommerce',
                'read_post'              => 'manage_woocommerce',
                'delete_post'            => 'manage_woocommerce',
                'edit_posts'             => 'manage_woocommerce',
                'edit_others_posts'      => 'manage_woocommerce',
                'publish_posts'          => 'manage_woocommerce',
                'read_private_posts'     => 'manage_woocommerce',
                'delete_posts'           => 'manage_woocommerce',
                'delete_private_posts'   => 'manage_woocommerce',
                'delete_published_posts' => 'manage_woocommerce',
                'delete_others_posts'    => 'manage_woocommerce',
                'edit_private_posts'     => 'manage_woocommerce',
                'edit_published_posts'   => 'manage_woocommerce',
                'create_posts'           => 'manage_woocommerce',
            ),
            'map_meta_cap'       => false,
            'has_archive'        => false,
            'hierarchical'       => false,
            'menu_position'      => 56,
            'supports'           => array('title'),
        );

        register_post_type('cart_quote', $args);
    }

    /**
     * Get count of unviewed / unread quote requests.
     */
    public static function get_unread_quotes_count()
    {
        global $wpdb;
        $count = $wpdb->get_var( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT COUNT(DISTINCT p.ID) 
             FROM {$wpdb->posts} p 
             LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_quote_is_read')
             WHERE p.post_type = 'cart_quote' 
               AND p.post_status = 'publish' 
               AND (pm.meta_value = '0' OR pm.meta_value IS NULL)"
        );
        return absint($count);
    }

    /**
     * Add notification count bubble to WooCommerce Quote Requests submenu for unread quotes.
     */
    public function add_quote_count_badge_to_menu()
    {
        global $submenu;

        if (!isset($submenu['woocommerce']) || !is_array($submenu['woocommerce'])) {
            return;
        }

        $unread_count = self::get_unread_quotes_count();
        if ($unread_count <= 0) {
            return;
        }
        /* translators: %d: number of unviewed quote requests */
        $count_html = ' <span class="awaiting-mod update-plugins count-' . esc_attr($unread_count) . '" style="background-color: #d63638; color: #fff; border-radius: 10px; padding: 1px 6px; font-size: 10px; font-weight: 700; vertical-align: middle;"><span class="pending-count" aria-hidden="true">' . esc_html(number_format_i18n($unread_count)) . '</span><span class="screen-reader-text">' . sprintf(esc_html__('%d new unviewed quote requests', 'cart-pdf-for-woocommerce'), $unread_count) . '</span></span>';

        foreach ($submenu['woocommerce'] as $key => $item) {
            if (isset($item[2]) && 'edit.php?post_type=cart_quote' === $item[2]) {
                $submenu['woocommerce'][$key][0] .= $count_html;
                break;
            }
        }
    }

    /**
     * Custom admin columns for the Quote Requests list.
     */
    public function set_custom_columns($columns)
    {
        $new_columns = array(
            'cb'             => '<input type="checkbox" />',
            'quote_title'    => __('Quote', 'cart-pdf-for-woocommerce'),
            'quote_status'   => __('Status', 'cart-pdf-for-woocommerce'),
            'quote_date'     => __('Date', 'cart-pdf-for-woocommerce'),
            'quote_customer' => __('Customer', 'cart-pdf-for-woocommerce'),
            'quote_items'    => __('Items', 'cart-pdf-for-woocommerce'),
            'quote_total'    => __('Total', 'cart-pdf-for-woocommerce'),
            'quote_valid'    => __('Valid until', 'cart-pdf-for-woocommerce'),
            'quote_pdf'      => __('PDF', 'cart-pdf-for-woocommerce'),
        );

        return $new_columns;
    }

    /**
     * Render column content in order list table.
     */
    public function render_custom_column($column, $post_id)
    {
        $customer_name    = get_post_meta($post_id, '_customer_name', true);
        $customer_email   = get_post_meta($post_id, '_customer_email', true);
        $customer_phone   = get_post_meta($post_id, '_customer_phone', true);
        $customer_company = get_post_meta($post_id, '_customer_company', true);
        $cart_items       = get_post_meta($post_id, '_cart_items', true);
        $total_amount     = get_post_meta($post_id, '_total_amount', true);
        $valid_until      = get_post_meta($post_id, '_valid_until', true);
        // Always the PDF of this quote (the link saved with the request was the customer's live cart).
        $pdf_url          = ('quote_pdf' === $column) ? self::get_quote_pdf_url($post_id) : '';

        $quote_status     = get_post_meta($post_id, '_quote_status', true);
        if (empty($quote_status)) {
            $quote_status = 'pending';
        }

        switch ($column) {
            case 'quote_title':
                $edit_link = get_edit_post_link($post_id);
                $is_read   = get_post_meta($post_id, '_quote_is_read', true);
                ?>
                <strong>
                    <a class="row-title" href="<?php echo esc_url($edit_link); ?>">#<?php echo esc_html($post_id); ?> <?php echo esc_html($customer_name); ?></a>
                </strong>
                <?php if ('1' !== $is_read) : ?>
                    <span style="background:#fee2e2; color:#b91c1c; font-size:10px; font-weight:700; padding:2px 6px; border-radius:3px; margin-left:4px; text-transform:uppercase;">
                        <?php esc_html_e('New', 'cart-pdf-for-woocommerce'); ?>
                    </span>
                <?php endif; ?>
                <?php
                break;

            case 'quote_status':
                switch ($quote_status) {
                    case 'sent':
                        ?>
                        <mark style="background:#e0f2fe; color:#0369a1; padding:4px 8px; border-radius:4px; font-weight:700; font-size:11px; display:inline-block;">
                            <?php esc_html_e('Sent', 'cart-pdf-for-woocommerce'); ?>
                        </mark>
                        <?php
                        break;
                    case 'accepted':
                        ?>
                        <mark style="background:#dcfce7; color:#15803d; padding:4px 8px; border-radius:4px; font-weight:700; font-size:11px; display:inline-block;">
                            <?php esc_html_e('Accepted', 'cart-pdf-for-woocommerce'); ?>
                        </mark>
                        <?php
                        break;
                    case 'declined':
                        ?>
                        <mark style="background:#fee2e2; color:#991b1b; padding:4px 8px; border-radius:4px; font-weight:700; font-size:11px; display:inline-block;">
                            <?php esc_html_e('Declined', 'cart-pdf-for-woocommerce'); ?>
                        </mark>
                        <?php
                        break;
                    case 'pending':
                    default:
                        ?>
                        <mark style="background:#fef3c7; color:#92400e; padding:4px 8px; border-radius:4px; font-weight:700; font-size:11px; display:inline-block;">
                            <?php esc_html_e('Pending', 'cart-pdf-for-woocommerce'); ?>
                        </mark>
                        <?php
                        break;
                }
                break;

            case 'quote_date':
                ?>
                <time datetime="<?php echo esc_attr(get_the_date('c', $post_id)); ?>">
                    <?php echo esc_html(get_the_date(get_option('date_format') . ' ' . get_option('time_format'), $post_id)); ?>
                </time>
                <?php
                break;

            case 'quote_customer':
                ?>
                <strong><?php echo esc_html($customer_name); ?></strong><br>
                <?php if (!empty($customer_email)) : ?>
                    <a href="<?php echo esc_url('mailto:' . $customer_email); ?>"><?php echo esc_html($customer_email); ?></a><br>
                <?php endif; ?>
                <?php if (!empty($customer_phone)) : ?>
                    <span style="color:#50575e; font-size:12px;"><?php echo esc_html($customer_phone); ?></span>
                <?php endif; ?>
                <?php if (!empty($customer_company)) : ?>
                    <br><span style="color:#50575e; font-size:12px;"><em><?php echo esc_html($customer_company); ?></em></span>
                <?php endif; ?>
                <?php
                break;

            case 'quote_items':
                if (is_array($cart_items) && !empty($cart_items)) {
                    $count = 0;
                    $item_names = array();
                    foreach ($cart_items as $item) {
                        $count += isset($item['quantity']) ? (int) $item['quantity'] : 1;
                        $item_names[] = (isset($item['name']) ? esc_html($item['name']) : '') . ' &times; ' . (isset($item['quantity']) ? (int) $item['quantity'] : 1);
                    }
                    ?>
                    <span class="wc-order-item-count">
                        <?php 
                        /* translators: %d: number of items */
                        printf(esc_html(_n('%d item', '%d items', $count, 'cart-pdf-for-woocommerce')), (int) $count); 
                        ?>
                    </span>
                    <div style="font-size:12px; color:#646970; margin-top:4px; max-width:260px;">
                        <?php echo implode(', ', array_slice($item_names, 0, 3)); //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php if (count($item_names) > 3) : ?>
                            <?php 
                            /* translators: %d: number of remaining items */
                            printf(esc_html__(' and %d more...', 'cart-pdf-for-woocommerce'), count($item_names) - 3); 
                            ?>
                        <?php endif; ?>
                    </div>
                    <?php
                } else {
                    ?>
                    <span class="na">&ndash;</span>
                    <?php
                }
                break;

            case 'quote_total':
                if (is_numeric($total_amount)) {
                    ?>
                    <strong><?php echo wp_kses_post(wc_price($total_amount)); ?></strong>
                    <?php
                } else {
                    ?>
                    <span class="na">&ndash;</span>
                    <?php
                }
                break;

            case 'quote_valid':
                if (!empty($valid_until)) {
                    $is_expired = (strtotime($valid_until) < strtotime('today'));
                    $formatted  = date_i18n(get_option('date_format'), strtotime($valid_until));
                    if ($is_expired) {
                        ?>
                        <span style="color:#d63638; font-weight:600;">
                            <?php echo esc_html($formatted); ?> (<?php esc_html_e('Expired', 'cart-pdf-for-woocommerce'); ?>)
                        </span>
                        <?php
                    } else {
                        echo esc_html($formatted);
                    }
                } else {
                    ?>
                    <span class="na">&ndash;</span>
                    <?php
                }
                break;

            case 'quote_pdf':
                if (!empty($pdf_url)) {
                    ?>
                    <a href="<?php echo esc_url($pdf_url); ?>" download class="button button-small button-secondary" target="_blank" title="<?php esc_attr_e('Download PDF Quote', 'cart-pdf-for-woocommerce'); ?>">
                        <span class="dashicons dashicons-pdf" style="font-size:16px; width:16px; height:16px; vertical-align:text-bottom;"></span> <?php esc_html_e('Download', 'cart-pdf-for-woocommerce'); ?>
                    </a>
                    <?php
                } else {
                    ?>
                    <span class="na">&ndash;</span>
                    <?php
                }
                break;
        }
    }

    /**
     * Sortable columns.
     */
    public function set_sortable_columns($columns)
    {
        $columns['quote_title'] = 'title';
        $columns['quote_date']  = 'date';
        return $columns;
    }

    /**
     * PDF template of a quote: its own, or the default of the store.
     */
    public static function get_quote_template_id($quote_id)
    {
        $template_id = absint(get_post_meta($quote_id, '_template_id', true));
        if (!$template_id || 'yeepdf' !== get_post_type($template_id)) {
            $template_id = yeeaddons_cart_pdf_get_default_template_id();
        }
        return $template_id;
    }

    /**
     * Get dynamic Quote PDF URL.
     *
     * @param int  $quote_id Quote id.
     * @param bool $with_key Add the key of the quote: the link then also works for the customer
     *                       (without it only shop managers can open the PDF).
     */
    public static function get_quote_pdf_url($quote_id, $with_key = false)
    {
        $template_id = self::get_quote_template_id($quote_id);
        if ($template_id > 0) {
            $args = array('cart_quote_id' => $quote_id);
            if ($with_key) {
                $args['quote_key'] = yeeaddons_cart_pdf_get_quote_key($quote_id);
            }
            return yeeaddons_cart_pdf_get_pdf_url($template_id, $args);
        }
        return '';
    }

    /**
     * Make the PDF of a quote as a file, inside this request (no HTTP call, so it works for emails).
     * The caller deletes the file when it is done with it.
     *
     * @param int $quote_id Quote id.
     * @return string|false Path of the file.
     */
    public static function create_quote_pdf_file($quote_id)
    {
        $quote_id    = absint($quote_id);
        $template_id = self::get_quote_template_id($quote_id);
        if (!$quote_id || !$template_id || !yeeaddons_cart_pdf_is_ready() || 'cart_quote' !== get_post_type($quote_id)) {
            return false;
        }

        $file = false;
        yeeaddons_cart_pdf_render_quote_id($quote_id);
        try {
            $file = Yeepdf_Create_PDF::pdf_creator_preview(array(
                'id_template' => $template_id,
                'type'        => 'upload',
                'name'        => 'Quote-' . $quote_id,
            ));
        } catch (\Throwable $e) {
            $file = false;
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error('Quote PDF #' . $quote_id . ': ' . $e->getMessage(), array('source' => 'cart-pdf-for-woocommerce'));
            }
        }
        yeeaddons_cart_pdf_render_quote_id(0);

        if (is_array($file) && !empty($file['path']) && file_exists($file['path']) && filesize($file['path']) > 0) {
            return $file['path'];
        }
        return false;
    }

    /**
     * Delete a file made by create_quote_pdf_file(), and its random folder when it is empty.
     */
    public static function delete_quote_pdf_file($path)
    {
        $upload_dir = wp_upload_dir();
        $path       = wp_normalize_path((string) $path);
        if ('' === $path || 0 !== strpos($path, wp_normalize_path(trailingslashit($upload_dir['basedir']))) || !preg_match('/\/Quote-\d+\.pdf$/', $path)) {
            return;
        }
        if (file_exists($path)) {
            wp_delete_file($path);
        }
        $dir = dirname($path);
        // The builder saves each file in its own random folder (15 characters): remove it when nothing is left in it.
        if (is_dir($dir) && preg_match('/^[0-9a-z_]{15}$/', basename($dir))) {
            $left = array_diff((array) scandir($dir), array('.', '..'));
            if (empty($left)) {
                rmdir($dir); //phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
            }
        }
    }

    /**
     * Custom row actions.
     */
    public function custom_row_actions($actions, $post)
    {
        if ('cart_quote' === $post->post_type) {
            unset($actions['inline hide-if-no-js']);
            $pdf_url = self::get_quote_pdf_url($post->ID);
            if (!empty($pdf_url)) {
                $actions['download_pdf'] = '<a href="' . esc_url($pdf_url) . '" download target="_blank">' . esc_html__('Download PDF', 'cart-pdf-for-woocommerce') . '</a>';
            }
        }
        return $actions;
    }

    /**
     * Register Meta Boxes for Quote view screen.
     */
    public function add_meta_boxes()
    {
        // Remove default WordPress Comments, Discussion, and Slug metaboxes
        remove_meta_box('commentsdiv', 'cart_quote', 'normal');
        remove_meta_box('commentstatusdiv', 'cart_quote', 'normal');
        remove_meta_box('commentstatusdiv', 'cart_quote', 'side');
        remove_meta_box('slugdiv', 'cart_quote', 'normal');
        remove_meta_box('authordiv', 'cart_quote', 'normal');

        add_meta_box(
            'cart_quote_items_editor_meta',
            __('Items & Pricing', 'cart-pdf-for-woocommerce'),
            array($this, 'render_items_editor_meta_box'),
            'cart_quote',
            'normal',
            'high'
        );

        add_meta_box(
            'cart_quote_side_actions_meta',
            __('Quote Details & Actions', 'cart-pdf-for-woocommerce'),
            array($this, 'render_side_actions_meta_box'),
            'cart_quote',
            'normal',
            'default'
        );

        add_meta_box(
            'cart_quote_notes_meta',
            __('Quote Notes', 'cart-pdf-for-woocommerce'),
            array($this, 'render_quote_notes_meta_box'),
            'cart_quote',
            'side',
            'default'
        );
    }

    /**
     * Exclude internal quote notes from standard WordPress Comments screens and queries.
     */
    public function exclude_quote_notes_from_queries($clauses, $wp_comment_query)
    {
        global $wpdb;

        // Do not alter if specifically querying quote_note
        $types = array();
        foreach (array('type', 'type__in') as $type_key) {
            if (!empty($wp_comment_query->query_vars[$type_key])) {
                $types = array_merge($types, (array) $wp_comment_query->query_vars[$type_key]);
            }
        }
        if (in_array('quote_note', $types, true)) {
            return $clauses;
        }

        // Every other comments query (lists, widgets, "all" types) leaves the notes out: they hold customer details
        $clauses['where'] .= ($clauses['where'] ? ' AND ' : '') . $wpdb->prepare("{$wpdb->comments}.comment_type != %s", 'quote_note');

        return $clauses;
    }

    /**
     * The comments feed of the site (/comments/feed/) is built without WP_Comment_Query:
     * keep the quote notes (customer name, email address, totals) out of it too.
     */
    public function exclude_quote_notes_from_feed($where)
    {
        return $where . ($where ? ' AND ' : '') . " comment_type != 'quote_note' ";
    }

    /**
     * Helper to get quote notes.
     */
    public static function get_quote_notes($quote_id)
    {
        return get_comments(array(
            'post_id' => absint($quote_id),
            'approve' => 'approve',
            'type'    => 'quote_note',
            'order'   => 'DESC',
        ));
    }

    /**
     * Helper to add a note to a quote.
     */
    public static function add_quote_note($quote_id, $note_content, $added_by = '')
    {
        if (empty($added_by)) {
            $user     = wp_get_current_user();
            $added_by = ($user && $user->exists()) ? $user->display_name : 'System';
        }

        $comment_id = wp_insert_comment(array(
            'comment_post_ID'      => absint($quote_id),
            'comment_author'       => sanitize_text_field($added_by),
            'comment_author_email' => '',
            'comment_author_url'   => '',
            'comment_content'      => wp_kses_post($note_content),
            'comment_type'         => 'quote_note',
            'comment_parent'       => 0,
            'user_id'              => get_current_user_id(),
            'comment_date'         => current_time('mysql'),
            'comment_approved'     => 1,
        ));

        return $comment_id;
    }

    /**
     * Render Quote Notes Meta Box (sidebar).
     */
    public function render_quote_notes_meta_box($post)
    {
        $notes = self::get_quote_notes($post->ID);
        ?>
        <div class="cart-quote-notes-wrapper">
            <ul class="order_notes quote_notes_list" id="quote_notes_list" style="margin: 0 0 15px; padding: 0; list-style: none;">
                <?php if (!empty($notes)) : ?>
                    <?php foreach ($notes as $note) : ?>
                        <?php echo $this->render_single_note_html($note); //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>
                    <?php endforeach; ?>
                <?php else : ?>
                    <li class="no-notes-item" style="color: #646970; font-size: 12px; font-style: italic; padding: 6px 0;">
                        <?php esc_html_e('There are no notes for this quote yet.', 'cart-pdf-for-woocommerce'); ?>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="add_note" style="border-top: 1px solid #e2e4e7; padding-top: 12px;">
                <label for="add_quote_note_content" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;">
                    <?php esc_html_e('Add Note', 'cart-pdf-for-woocommerce'); ?>
                </label>
                <textarea id="add_quote_note_content" rows="3" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 8px; font-size:12px;" placeholder="<?php esc_attr_e('Add a note about this quote...', 'cart-pdf-for-woocommerce'); ?>"></textarea>
                <div style="margin-top: 8px; text-align: right; display: flex; justify-content: flex-end; align-items: center; gap: 6px;">
                    <span class="spinner" id="quote_note_spinner" style="float:none; margin:0; display:none;"></span>
                    <button type="button" id="btn_add_quote_note" class="button button-primary" data-post-id="<?php echo esc_attr($post->ID); ?>" style="font-size:12px;">
                        <?php esc_html_e('Add Note', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render single note HTML.
     */
    public function render_single_note_html($note)
    {
        $author = $note->comment_author ? $note->comment_author : 'System';
        $time   = sprintf(
            /* translators: 1: Date 2: Time */
            __('%1$s at %2$s', 'cart-pdf-for-woocommerce'),
            date_i18n(get_option('date_format'), strtotime($note->comment_date)),
            date_i18n(get_option('time_format'), strtotime($note->comment_date))
        );

        ob_start();
        ?>
        <li class="note quote-note-item" data-id="<?php echo esc_attr($note->comment_ID); ?>" style="background: #f8f9fa; border: 1px solid #e2e4e7; border-radius: 4px; padding: 8px 10px; margin-bottom: 10px; position: relative;">
            <div class="note_content" style="font-size: 12px; color: #1d2327; line-height: 1.4; word-break: break-word;">
                <?php echo wp_kses_post(wpautop(wptexturize($note->comment_content))); ?>
            </div>
            <p class="meta" style="margin: 6px 0 0; font-size: 11px; color: #646970; display: flex; justify-content: space-between; align-items: center; border-top: 1px dashed #e2e4e7; padding-top: 4px;">
                <abbr class="exact-date" title="<?php echo esc_attr($note->comment_date); ?>">
                    <?php echo esc_html($time); ?> <?php 
                    /* translators: %s: author name */
                    printf(esc_html__('by %s', 'cart-pdf-for-woocommerce'), esc_html($author)); ?>
                </abbr>
                <a href="javascript:void(0)" class="delete_quote_note" data-id="<?php echo esc_attr($note->comment_ID); ?>" style="color: #a00; text-decoration: none; font-size: 11px; font-weight: 600;" title="<?php esc_attr_e('Delete note', 'cart-pdf-for-woocommerce'); ?>">
                    <?php esc_html_e('Delete', 'cart-pdf-for-woocommerce'); ?>
                </a>
            </p>
        </li>
        <?php
        return ob_get_clean();
    }

    /**
     * AJAX handler to add a note to a quote.
     */
    public function handle_ajax_add_quote_note()
    {
        check_ajax_referer('cart_quote_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'cart-pdf-for-woocommerce')), 403);
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $content = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';

        // Notes belong to quotes only, never to another post of the site.
        if (!$post_id || 'cart_quote' !== get_post_type($post_id)) {
            wp_send_json_error(array('message' => __('Invalid Quote ID.', 'cart-pdf-for-woocommerce')));
        }

        if (empty($content)) {
            wp_send_json_error(array('message' => __('Note cannot be empty.', 'cart-pdf-for-woocommerce')));
        }

        $comment_id = self::add_quote_note($post_id, $content);
        if ($comment_id) {
            $note = get_comment($comment_id);
            $html = $this->render_single_note_html($note);
            wp_send_json_success(array('html' => $html, 'comment_id' => $comment_id));
        }

        wp_send_json_error(array('message' => __('Failed to add note.', 'cart-pdf-for-woocommerce')));
    }

    /**
     * AJAX handler to delete a quote note.
     */
    public function handle_ajax_delete_quote_note()
    {
        check_ajax_referer('cart_quote_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'cart-pdf-for-woocommerce')), 403);
        }

        $note_id = isset($_POST['note_id']) ? absint($_POST['note_id']) : 0;
        $note    = $note_id ? get_comment($note_id) : null;

        // Only a note of a quote can be deleted here, never a comment of the site.
        if (!$note || 'quote_note' !== $note->comment_type || 'cart_quote' !== get_post_type($note->comment_post_ID)) {
            wp_send_json_error(array('message' => __('Invalid note ID.', 'cart-pdf-for-woocommerce')));
        }

        wp_delete_comment($note_id, true);
        wp_send_json_success();
    }

    /**
     * Render WooCommerce-style Items & Pricing Meta Box.
     */
    public function render_items_editor_meta_box($post)
    {
        wp_nonce_field('cart_quote_editor_save', 'cart_quote_editor_nonce');

        // Mark quote as viewed / read when admin opens it
        if (is_admin() && current_user_can('edit_post', $post->ID)) {
            $is_read = get_post_meta($post->ID, '_quote_is_read', true);
            if ('1' !== $is_read) {
                update_post_meta($post->ID, '_quote_is_read', '1');
            }
        }

        $cart_items       = get_post_meta($post->ID, '_cart_items', true);
        $discount_percent = (float) get_post_meta($post->ID, '_discount_percent', true);
        $tax_percent      = (float) get_post_meta($post->ID, '_tax_percent', true);
        $tax_label        = get_post_meta($post->ID, '_tax_label', true);
        $shipping_amount  = (float) get_post_meta($post->ID, '_shipping_amount', true);
        $currency_symbol  = get_woocommerce_currency_symbol();

        if (empty($tax_label)) {
            $tax_label = 'Tax';
        }

        if (!is_array($cart_items)) {
            $cart_items = array();
        }

        // Calculate initial subtotal and totals in PHP for instant display
        $subtotal_computed = 0.0;
        foreach ($cart_items as $k => $item_chk) {
            $chk_qty = isset($item_chk['quantity']) ? max(1, (int) $item_chk['quantity']) : (isset($item_chk['qty']) ? max(1, (int) $item_chk['qty']) : 1);
            $chk_price = 0.0;
            $chk_pid = isset($item_chk['product_id']) ? (int) $item_chk['product_id'] : (isset($item_chk['id']) ? (int) $item_chk['id'] : 0);

            // A price of 0 is a price (a free line), not a missing one.
            if (isset($item_chk['unit_price']) && is_numeric($item_chk['unit_price']) && (float) $item_chk['unit_price'] >= 0) {
                $chk_price = (float) $item_chk['unit_price'];
            } elseif (isset($item_chk['price']) && is_numeric($item_chk['price']) && (float) $item_chk['price'] > 0) {
                $chk_price = (float) $item_chk['price'];
            } elseif (isset($item_chk['subtotal']) && is_numeric($item_chk['subtotal']) && (float) $item_chk['subtotal'] > 0) {
                $chk_price = (float) $item_chk['subtotal'] / $chk_qty;
            } elseif ($chk_pid > 0) {
                $prod = wc_get_product($chk_pid);
                if ($prod) {
                    $chk_price = (float) $prod->get_price();
                }
            }
            $subtotal_computed += ($chk_price * $chk_qty);
        }

        $discount_amount = ($subtotal_computed * $discount_percent) / 100;
        $after_discount  = max(0, $subtotal_computed - $discount_amount);
        $tax_amount      = ($after_discount * $tax_percent) / 100;
        $order_total     = $after_discount + $tax_amount + $shipping_amount;
        ?>
        <div class="woocommerce_order_items_wrapper wc-order-items-editable">
            <table cellpadding="0" cellspacing="0" class="woocommerce_order_items widefat">
                <thead>
                    <tr>
                        <th class="thumb" style="width: 52px; padding: 10px 8px;">&nbsp;</th>
                        <th class="item sortable" style="padding: 10px 8px; text-align: left;"><?php esc_html_e('Item', 'cart-pdf-for-woocommerce'); ?></th>
                        <th class="item_cost sortable" style="padding: 10px 8px; text-align: right; width: 140px;"><?php esc_html_e('Cost', 'cart-pdf-for-woocommerce'); ?></th>
                        <th class="quantity sortable" style="padding: 10px 8px; text-align: center; width: 90px;"><?php esc_html_e('Qty', 'cart-pdf-for-woocommerce'); ?></th>
                        <th class="line_cost sortable" style="padding: 10px 8px; text-align: right; width: 130px;"><?php esc_html_e('Total', 'cart-pdf-for-woocommerce'); ?></th>
                        <th class="wc-order-edit-line-item" style="width: 40px; text-align: center;">&nbsp;</th>
                    </tr>
                </thead>
                <tbody id="order_line_items">
                    <?php if (!empty($cart_items)) : ?>
                        <?php foreach ($cart_items as $index => $item) :
                            $name       = isset($item['name']) ? $item['name'] : (isset($item['title']) ? $item['title'] : '');
                            $qty        = isset($item['quantity']) ? max(1, (int) $item['quantity']) : (isset($item['qty']) ? max(1, (int) $item['qty']) : 1);
                            $product_id = isset($item['product_id']) ? (int) $item['product_id'] : (isset($item['id']) ? (int) $item['id'] : 0);
                            $image_url  = isset($item['image_url']) ? $item['image_url'] : '';
                            $sku        = isset($item['sku']) ? $item['sku'] : '';
                            
                            // Robust price determination
                            $unit_price = 0.0;
                            if (isset($item['unit_price']) && is_numeric($item['unit_price']) && (float) $item['unit_price'] >= 0) {
                                $unit_price = (float) $item['unit_price'];
                            } elseif (isset($item['price']) && is_numeric($item['price']) && (float) $item['price'] > 0) {
                                $unit_price = (float) $item['price'];
                            } elseif (isset($item['subtotal']) && is_numeric($item['subtotal']) && (float) $item['subtotal'] > 0) {
                                $unit_price = (float) $item['subtotal'] / $qty;
                            } elseif ($product_id > 0) {
                                $prod = wc_get_product($product_id);
                                if ($prod) {
                                    $unit_price = (float) $prod->get_price();
                                    if (empty($sku)) {
                                        $sku = $prod->get_sku();
                                    }
                                    if (empty($image_url) && $prod->get_image_id()) {
                                        $image_url = wp_get_attachment_image_url($prod->get_image_id(), 'thumbnail');
                                    }
                                }
                            }

                            $line_total = $unit_price * $qty;
                            $edit_link  = $product_id ? admin_url('post.php?post=' . $product_id . '&action=edit') : '';
                            ?>
                            <tr class="item quote-line-row" data-index="<?php echo esc_attr($index); ?>">
                                <td class="thumb" style="padding: 10px 8px; vertical-align: middle;">
                                    <div class="wc-order-item-thumbnail">
                                        <?php if (!empty($image_url)) : ?>
                                            <img src="<?php echo esc_url($image_url); ?>" alt="" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px; border: 1px solid #dcdcde;" />
                                        <?php else : ?>
                                            <div class="wc-item-no-thumb"><span class="dashicons dashicons-products"></span></div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="name" style="padding: 10px 8px; vertical-align: middle;">
                                    <input type="hidden" name="cart_quote_items[<?php echo esc_attr($index); ?>][product_id]" value="<?php echo esc_attr($product_id); ?>" />
                                    <input type="hidden" name="cart_quote_items[<?php echo esc_attr($index); ?>][variation_id]" value="<?php echo esc_attr(isset($item['variation_id']) ? absint($item['variation_id']) : 0); ?>" />
                                    <input type="hidden" name="cart_quote_items[<?php echo esc_attr($index); ?>][image_url]" value="<?php echo esc_url($image_url); ?>" />
                                    <input type="hidden" name="cart_quote_items[<?php echo esc_attr($index); ?>][sku]" value="<?php echo esc_attr($sku); ?>" />
                                    <input type="text" class="quote-line-name-input" name="cart_quote_items[<?php echo esc_attr($index); ?>][name]" value="<?php echo esc_attr($name); ?>" placeholder="<?php esc_attr_e('Product name', 'cart-pdf-for-woocommerce'); ?>" style="width: 100%; font-weight: 600; padding: 4px 8px;" />
                                    <div class="wc-order-item-meta" style="font-size: 11px; color: #646970; margin-top: 4px; display: flex; gap: 10px;">
                                        <?php if (!empty($sku)) : ?>
                                            <span class="wc-sku-badge"><strong><?php esc_html_e('SKU:', 'cart-pdf-for-woocommerce'); ?></strong> <?php echo esc_html($sku); ?></span>
                                        <?php endif; ?>
                                        <?php if ($product_id) : ?>
                                            <span class="wc-pid-badge"><strong><?php esc_html_e('ID:', 'cart-pdf-for-woocommerce'); ?></strong> #<?php echo esc_html($product_id); ?></span>
                                            <a href="<?php echo esc_url($edit_link); ?>" target="_blank" style="text-decoration: none; color: #2271b1;" title="<?php esc_attr_e('View product in new tab', 'cart-pdf-for-woocommerce'); ?>">
                                                <span class="dashicons dashicons-external" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="item_cost" style="padding: 10px 8px; text-align: right; vertical-align: middle;">
                                    <div class="quote-price-input-wrap">
                                        <span class="quote-curr-symbol"><?php echo esc_html($currency_symbol); ?></span>
                                        <input type="number" min="0" step="any" class="quote-line-price-input" name="cart_quote_items[<?php echo esc_attr($index); ?>][unit_price]" value="<?php echo esc_attr($unit_price > 0 ? $unit_price : '0.00'); ?>" style="width: 85px; text-align: right; padding: 4px 6px;" />
                                    </div>
                                </td>
                                <td class="quantity" style="padding: 10px 8px; text-align: center; vertical-align: middle;">
                                    <input type="number" min="1" step="1" class="quote-line-qty-input" name="cart_quote_items[<?php echo esc_attr($index); ?>][quantity]" value="<?php echo esc_attr($qty); ?>" style="width: 60px; text-align: center; padding: 4px 6px;" />
                                </td>
                                <td class="line_cost" style="padding: 10px 8px; text-align: right; font-weight: 700; font-size: 13px; vertical-align: middle;">
                                    <span class="line-total-display"><?php echo wp_kses_post(wc_price($line_total)); ?></span>
                                </td>
                                <td class="wc-order-edit-line-item" style="padding: 10px 8px; text-align: center; vertical-align: middle;">
                                    <a class="delete-order-item delete-quote-item-btn" href="javascript:void(0)" title="<?php esc_attr_e('Delete item', 'cart-pdf-for-woocommerce'); ?>">
                                        <span class="dashicons dashicons-trash"></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr id="quote-empty-items-row">
                            <td colspan="6" class="quote-no-items-cell">
                                <div class="quote-empty-state">
                                    <span class="dashicons dashicons-cart" style="font-size: 32px; width: 32px; height: 32px; color: #a7aaad; margin-bottom: 8px;"></span>
                                    <p style="margin: 0; font-size: 13px; color: #646970;"><?php esc_html_e('No items in this quote yet. Click "Add item(s)" below to search and add products.', 'cart-pdf-for-woocommerce'); ?></p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Totals Area on Right -->
            <div class="wc-order-data-row wc-order-totals-items">
                <table class="wc-order-totals">
                    <tbody>
                        <tr>
                            <td class="label"><?php esc_html_e('Items Subtotal:', 'cart-pdf-for-woocommerce'); ?></td>
                            <td width="1%"></td>
                            <td class="total" id="wc-totals-subtotal"><?php echo wp_kses_post(wc_price($subtotal_computed)); ?></td>
                        </tr>
                        <tr id="wc-totals-discount-row" style="<?php echo ($discount_percent > 0) ? '' : 'display:none;'; ?>">
                            <td class="label">
                                <?php esc_html_e('Discount', 'cart-pdf-for-woocommerce'); ?> (<span id="wc-discount-percent-label"><?php echo esc_html(yeeaddons_cart_pdf_format_percent($discount_percent)); ?></span>%):
                                <a href="javascript:void(0)" id="quote-remove-discount" class="quote-remove-extra-btn" title="<?php esc_attr_e('Remove discount', 'cart-pdf-for-woocommerce'); ?>">&times;</a>
                            </td>
                            <td width="1%"></td>
                            <td class="total" id="wc-totals-discount">-<?php echo wp_kses_post(wc_price($discount_amount)); ?></td>
                        </tr>
                        <tr id="wc-totals-tax-row" style="<?php echo ($tax_percent > 0) ? '' : 'display:none;'; ?>">
                            <td class="label">
                                <span id="wc-tax-label-display"><?php echo esc_html($tax_label); ?></span> (<span id="wc-tax-percent-label"><?php echo esc_html(yeeaddons_cart_pdf_format_percent($tax_percent)); ?></span>%):
                                <a href="javascript:void(0)" id="quote-remove-tax" class="quote-remove-extra-btn" title="<?php esc_attr_e('Remove tax', 'cart-pdf-for-woocommerce'); ?>">&times;</a>
                            </td>
                            <td width="1%"></td>
                            <td class="total" id="wc-totals-tax">+<?php echo wp_kses_post(wc_price($tax_amount)); ?></td>
                        </tr>
                        <tr id="wc-totals-shipping-row" style="<?php echo ($shipping_amount > 0) ? '' : 'display:none;'; ?>">
                            <td class="label">
                                <?php esc_html_e('Shipping:', 'cart-pdf-for-woocommerce'); ?>
                                <a href="javascript:void(0)" id="quote-remove-shipping" class="quote-remove-extra-btn" title="<?php esc_attr_e('Remove shipping', 'cart-pdf-for-woocommerce'); ?>">&times;</a>
                            </td>
                            <td width="1%"></td>
                            <td class="total" id="wc-totals-shipping">+<?php echo wp_kses_post(wc_price($shipping_amount)); ?></td>
                        </tr>
                        <tr class="order-total-row">
                            <td class="label"><?php esc_html_e('Order Total:', 'cart-pdf-for-woocommerce'); ?></td>
                            <td width="1%"></td>
                            <td class="total" id="wc-totals-order-total"><?php echo wp_kses_post(wc_price($order_total)); ?></td>
                        </tr>
                    </tbody>
                </table>
                <div class="clear"></div>
            </div>

            <!-- Hidden Inputs for Storing Calculations -->
            <input type="hidden" id="quote_discount_percent" name="cart_quote_discount_percent" value="<?php echo esc_attr($discount_percent); ?>" />
            <input type="hidden" id="quote_tax_percent" name="cart_quote_tax_percent" value="<?php echo esc_attr($tax_percent); ?>" />
            <input type="hidden" id="quote_tax_label" name="cart_quote_tax_label" value="<?php echo esc_attr($tax_label); ?>" />
            <input type="hidden" id="quote_shipping_amount" name="cart_quote_shipping_amount" value="<?php echo esc_attr($shipping_amount); ?>" />

            <!-- Product Search Sub-drawer -->
            <div id="quote-product-search-drawer" class="quote-sub-drawer" style="display: none;">
                <div class="quote-drawer-header">
                    <h4><?php esc_html_e('Search and Add Product', 'cart-pdf-for-woocommerce'); ?></h4>
                    <button type="button" class="quote-drawer-close-icon" id="quote-search-product-close-icon">&times;</button>
                </div>
                <div class="quote-drawer-body">
                    <div class="quote-search-input-wrap">
                        <span class="dashicons dashicons-search search-icon"></span>
                        <input type="text" id="quote-search-product-input" placeholder="<?php esc_attr_e('Search product by name or SKU...', 'cart-pdf-for-woocommerce'); ?>" autocomplete="off" />
                        <div id="quote-search-product-results-box" class="quote-search-results-dropdown" style="display: none;"></div>
                    </div>
                    <div class="quote-qty-input-wrap">
                        <label for="quote-search-product-qty"><?php esc_html_e('Qty:', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="number" id="quote-search-product-qty" value="1" min="1" step="1" />
                    </div>
                    <button type="button" id="quote-search-product-add-btn" class="button button-primary" disabled><?php esc_html_e('Add to Quote', 'cart-pdf-for-woocommerce'); ?></button>
                </div>
            </div>

            <!-- Apply Coupon / Discount Drawer -->
            <div id="quote-coupon-drawer" class="quote-sub-drawer" style="display: none;">
                <div class="quote-drawer-header">
                    <h4><?php esc_html_e('Apply Discount / Coupon', 'cart-pdf-for-woocommerce'); ?></h4>
                    <button type="button" class="quote-drawer-close-icon" id="quote-coupon-close-icon">&times;</button>
                </div>
                <div class="quote-drawer-body">
                    <label for="quote-coupon-input"><?php esc_html_e('Discount Percentage (%):', 'cart-pdf-for-woocommerce'); ?></label>
                    <input type="number" id="quote-coupon-input" value="<?php echo esc_attr($discount_percent); ?>" min="0" max="100" step="any" style="width: 100px;" />
                    <button type="button" id="quote-coupon-apply-btn" class="button button-primary"><?php esc_html_e('Apply Discount', 'cart-pdf-for-woocommerce'); ?></button>
                    <button type="button" id="quote-coupon-cancel-btn" class="button"><?php esc_html_e('Cancel', 'cart-pdf-for-woocommerce'); ?></button>
                </div>
            </div>

            <!-- Add Tax Drawer -->
            <div id="quote-tax-drawer" class="quote-sub-drawer" style="display: none;">
                <div class="quote-drawer-header">
                    <h4><?php esc_html_e('Configure Tax', 'cart-pdf-for-woocommerce'); ?></h4>
                    <button type="button" class="quote-drawer-close-icon" id="quote-tax-close-icon">&times;</button>
                </div>
                <div class="quote-drawer-body">
                    <label for="quote-tax-name-input"><?php esc_html_e('Label:', 'cart-pdf-for-woocommerce'); ?></label>
                    <input type="text" id="quote-tax-name-input" value="<?php echo esc_attr($tax_label); ?>" style="width: 110px;" />
                    <label for="quote-tax-rate-input"><?php esc_html_e('Tax Rate (%):', 'cart-pdf-for-woocommerce'); ?></label>
                    <input type="number" id="quote-tax-rate-input" value="<?php echo esc_attr($tax_percent); ?>" min="0" max="100" step="any" style="width: 90px;" />
                    <button type="button" id="quote-tax-apply-btn" class="button button-primary"><?php esc_html_e('Apply Tax', 'cart-pdf-for-woocommerce'); ?></button>
                    <button type="button" id="quote-tax-cancel-btn" class="button"><?php esc_html_e('Cancel', 'cart-pdf-for-woocommerce'); ?></button>
                </div>
            </div>

            <!-- Add Shipping Drawer -->
            <div id="quote-shipping-drawer" class="quote-sub-drawer" style="display: none;">
                <div class="quote-drawer-header">
                    <h4><?php esc_html_e('Add Shipping Amount', 'cart-pdf-for-woocommerce'); ?></h4>
                    <button type="button" class="quote-drawer-close-icon" id="quote-shipping-close-icon">&times;</button>
                </div>
                <div class="quote-drawer-body">
                    <label for="quote-shipping-val-input"><?php 
                    /* translators: %s: currency symbol */
                    printf(esc_html__('Shipping Amount (%s):', 'cart-pdf-for-woocommerce'), esc_html($currency_symbol)); 
                    ?></label>
                    <input type="number" id="quote-shipping-val-input" value="<?php echo esc_attr($shipping_amount); ?>" min="0" step="any" style="width: 110px;" />
                    <button type="button" id="quote-shipping-apply-btn" class="button button-primary"><?php esc_html_e('Apply Shipping', 'cart-pdf-for-woocommerce'); ?></button>
                    <button type="button" id="quote-shipping-cancel-btn" class="button"><?php esc_html_e('Cancel', 'cart-pdf-for-woocommerce'); ?></button>
                </div>
            </div>
        </div>

        <!-- Primary Action Bar -->
        <div class="wc-order-data-row wc-order-bulk-actions wc-order-data-row-toggle">
            <div class="quote-action-bar-inner">
                <div class="add-items" style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="button add-line-item" id="quote-btn-toggle-add-items">
                        <?php esc_html_e('Add item(s)', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                    <button type="button" class="button" id="quote-drawer-add-fee">
                        <?php esc_html_e('Add fee / discount', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                    <button type="button" class="button" id="quote-drawer-add-shipping">
                        <?php esc_html_e('Add shipping', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                    <button type="button" class="button" id="quote-drawer-add-tax">
                        <?php esc_html_e('Add tax', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                    <button type="button" class="button add-coupon" id="quote-btn-toggle-coupon">
                        <?php esc_html_e('Apply coupon', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                </div>
                <div class="calculate-items">
                    <button type="button" class="button button-primary calculate-action" id="quote-btn-recalculate-action">
                        <?php esc_html_e('Recalculate', 'cart-pdf-for-woocommerce'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render Side Meta Box (Customer Info Editor, Valid Until, Email Quote action).
     */
    public function render_side_actions_meta_box($post)
    {
        $customer_name    = get_post_meta($post->ID, '_customer_name', true);
        $customer_email   = get_post_meta($post->ID, '_customer_email', true);
        $customer_phone   = get_post_meta($post->ID, '_customer_phone', true);
        $customer_company = get_post_meta($post->ID, '_customer_company', true);
        $customer_address = get_post_meta($post->ID, '_customer_address', true);
        $customer_city    = get_post_meta($post->ID, '_customer_city', true);
        $customer_message = get_post_meta($post->ID, '_customer_message', true);
        $valid_until          = get_post_meta($post->ID, '_valid_until', true);
        $selected_template_id = get_post_meta($post->ID, '_template_id', true);
        $quote_status         = get_post_meta($post->ID, '_quote_status', true);
        $pdf_url              = self::get_quote_pdf_url($post->ID);

        if (empty($quote_status)) {
            $quote_status = 'pending';
        }

        $templates = get_posts(array(
            'post_type'      => 'yeepdf',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ));

        if (empty($valid_until)) {
            $valid_until = gmdate('Y-m-d', strtotime('+30 days'));
        }
        ?>
        <div class="quote-details-main-panel" style="display: flex; flex-wrap: wrap; gap: 24px; padding: 12px 0;">
            <!-- Customer Details Column -->
            <div class="quote-details-col-customer" style="flex: 1 1 500px; min-width: 320px;">
                <h4 style="margin: 0 0 14px; font-size: 14px; font-weight: 700; color: #1d2327; border-bottom: 1px solid #e2e4e7; padding-bottom: 8px;">
                    <span class="dashicons dashicons-admin-users" style="margin-right: 6px; vertical-align: middle;"></span><?php esc_html_e('Customer Information', 'cart-pdf-for-woocommerce'); ?>
                </h4>

                <div style="display: flex; gap: 14px; margin-bottom: 12px;">
                    <div style="flex: 1;">
                        <label for="quote_cust_name" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('Customer Name *', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="text" id="quote_cust_name" name="cart_quote_customer_name" value="<?php echo esc_attr($customer_name); ?>" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px;" required />
                    </div>
                    <div style="flex: 1;">
                        <label for="quote_cust_email" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('Email Address *', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="email" id="quote_cust_email" name="cart_quote_customer_email" value="<?php echo esc_attr($customer_email); ?>" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px;" required />
                    </div>
                </div>

                <div style="display: flex; gap: 14px; margin-bottom: 12px;">
                    <div style="flex: 1;">
                        <label for="quote_cust_phone" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('Phone Number', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="tel" id="quote_cust_phone" name="cart_quote_customer_phone" value="<?php echo esc_attr($customer_phone); ?>" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px;" />
                    </div>
                    <div style="flex: 1;">
                        <label for="quote_cust_company" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('Company', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="text" id="quote_cust_company" name="cart_quote_customer_company" value="<?php echo esc_attr($customer_company); ?>" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px;" />
                    </div>
                </div>

                <div style="display: flex; gap: 14px; margin-bottom: 12px;">
                    <div style="flex: 1;">
                        <label for="quote_cust_address" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('Street Address', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="text" id="quote_cust_address" name="cart_quote_customer_address" value="<?php echo esc_attr($customer_address); ?>" placeholder="<?php esc_attr_e('123 Main St...', 'cart-pdf-for-woocommerce'); ?>" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px;" />
                    </div>
                    <div style="flex: 1;">
                        <label for="quote_cust_city" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('City, State, Zip', 'cart-pdf-for-woocommerce'); ?></label>
                        <input type="text" id="quote_cust_city" name="cart_quote_customer_city" value="<?php echo esc_attr($customer_city); ?>" placeholder="<?php esc_attr_e('City, State, Zip code...', 'cart-pdf-for-woocommerce'); ?>" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px;" />
                    </div>
                </div>

                <div style="margin-bottom: 0;">
                    <label for="quote_cust_message" style="display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#50575e;"><?php esc_html_e('Customer Note / Message', 'cart-pdf-for-woocommerce'); ?></label>
                    <textarea id="quote_cust_message" name="cart_quote_customer_message" rows="3" style="width:100%; border:1px solid #8c8f94; border-radius:4px; padding:6px 10px; font-size:12px;"><?php echo esc_textarea($customer_message); ?></textarea>
                </div>
            </div>

            <!-- Quote Settings & Actions Column -->
            <div class="quote-details-col-actions" style="flex: 1 1 320px; min-width: 280px; border-left: 1px solid #f0f0f1; padding-left: 24px;">
                <h4 style="margin: 0 0 14px; font-size: 14px; font-weight: 700; color: #1d2327; border-bottom: 1px solid #e2e4e7; padding-bottom: 8px;">
                    <span class="dashicons dashicons-calendar-alt" style="margin-right: 6px; vertical-align: middle;"></span><?php esc_html_e('Quote Validity & Actions', 'cart-pdf-for-woocommerce'); ?>
                </h4>

                <!-- Quote Status Selector -->
                <div style="margin-bottom: 16px;">
                    <label for="cart_quote_status" style="display:block; font-size:13px; font-weight:700; margin-bottom:4px; color:#1d2327;"><?php esc_html_e('Status', 'cart-pdf-for-woocommerce'); ?></label>
                    <select id="cart_quote_status" name="cart_quote_status" style="width:100%; max-width: 280px; padding:6px 8px; border:1px solid #8c8f94; border-radius:4px; font-weight:600;">
                        <option value="pending" <?php selected($quote_status, 'pending'); ?>><?php esc_html_e('Pending (New Request)', 'cart-pdf-for-woocommerce'); ?></option>
                        <option value="sent" <?php selected($quote_status, 'sent'); ?>><?php esc_html_e('Sent to Customer', 'cart-pdf-for-woocommerce'); ?></option>
                        <option value="accepted" <?php selected($quote_status, 'accepted'); ?>><?php esc_html_e('Accepted / Approved', 'cart-pdf-for-woocommerce'); ?></option>
                        <option value="declined" <?php selected($quote_status, 'declined'); ?>><?php esc_html_e('Declined / Cancelled', 'cart-pdf-for-woocommerce'); ?></option>
                    </select>
                </div>

                <!-- PDF Template Selector -->
                <div style="margin-bottom: 16px;">
                    <label for="cart_quote_template_id" style="display:block; font-size:13px; font-weight:700; margin-bottom:4px; color:#1d2327;"><?php esc_html_e('PDF Template', 'cart-pdf-for-woocommerce'); ?></label>
                    <select id="cart_quote_template_id" name="cart_quote_template_id" style="width:100%; max-width: 280px; padding:6px 8px; border:1px solid #8c8f94; border-radius:4px;">
                        <option value=""><?php esc_html_e('— Default Store Template —', 'cart-pdf-for-woocommerce'); ?></option>
                        <?php if (!empty($templates)) : ?>
                            <?php foreach ($templates as $tmpl) : ?>
                                <option value="<?php echo esc_attr($tmpl->ID); ?>" <?php selected($selected_template_id, $tmpl->ID); ?>>
                                    <?php echo esc_html($tmpl->post_title ? $tmpl->post_title : ('Template #' . $tmpl->ID)); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- Valid Until Date Picker -->
                <div style="margin-bottom: 20px;">
                    <label for="cart_quote_valid_until" style="display:block; font-size:13px; font-weight:700; margin-bottom:4px; color:#1d2327;"><?php esc_html_e('Valid until', 'cart-pdf-for-woocommerce'); ?></label>
                    <input type="date" id="cart_quote_valid_until" name="cart_quote_valid_until" value="<?php echo esc_attr($valid_until); ?>" style="width:100%; max-width: 280px; padding:6px 10px; border:1px solid #8c8f94; border-radius:4px;" />
                </div>

                <!-- Email the Quote Button -->
                <div style="margin-bottom: 14px;">
                    <button type="button" id="btn-email-the-quote" class="button button-primary button-large" style="width:100%; max-width: 280px; padding:8px 0; text-align:center; font-size:14px; font-weight:600; justify-content:center; display:flex; align-items:center; gap:6px;" data-post-id="<?php echo esc_attr($post->ID); ?>">
                        <span class="dashicons dashicons-email-alt" style="margin-top:2px;"></span>
                        <span class="btn-email-text"><?php esc_html_e('Email the quote', 'cart-pdf-for-woocommerce'); ?></span>
                        <span class="spinner" style="float:none; margin:0; display:none;"></span>
                    </button>
                    <div id="email-quote-notice" style="display:none; margin-top:10px; font-size:12px; padding:8px; border-radius:4px; max-width: 280px;"></div>
                    <p style="margin: 8px 0 0; font-size: 12px; color: #646970; line-height: 1.4; max-width: 280px;">
                        <?php esc_html_e('Sends the quote email with PDF attachment. Remember to click "Update" first if you made any edits.', 'cart-pdf-for-woocommerce'); ?>
                    </p>
                </div>

                <?php if (!empty($pdf_url)) : ?>
                    <div style="margin-top: 14px; border-top: 1px solid #f0f0f1; padding-top: 14px;">
                        <a href="<?php echo esc_url($pdf_url); ?>" download class="button button-secondary" style="width:100%; max-width: 280px; text-align:center;" target="_blank">
                            <span class="dashicons dashicons-pdf" style="vertical-align:text-bottom;"></span> <?php esc_html_e('Download PDF Quote', 'cart-pdf-for-woocommerce'); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Save quote meta and recalculate totals.
     */
    public function save_quote_meta($post_id)
    {
        static $is_saving = false;
        if ($is_saving) {
            return;
        }

        if (!isset($_POST['cart_quote_editor_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cart_quote_editor_nonce'])), 'cart_quote_editor_save')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $is_saving = true;

        // Save Customer Details
        if (isset($_POST['cart_quote_customer_name'])) {
            $c_name = sanitize_text_field(wp_unslash($_POST['cart_quote_customer_name']));
            update_post_meta($post_id, '_customer_name', $c_name);

            // Temporarily unhook to prevent infinite save_post loop
            remove_action('save_post_cart_quote', array($this, 'save_quote_meta'));
            wp_update_post(array(
                'ID'         => $post_id,
                'post_title' => '#' . $post_id . ' ' . $c_name,
            ));
            add_action('save_post_cart_quote', array($this, 'save_quote_meta'));
        }
        if (isset($_POST['cart_quote_customer_email'])) {
            update_post_meta($post_id, '_customer_email', sanitize_email(wp_unslash($_POST['cart_quote_customer_email'])));
        }
        if (isset($_POST['cart_quote_customer_phone'])) {
            update_post_meta($post_id, '_customer_phone', sanitize_text_field(wp_unslash($_POST['cart_quote_customer_phone'])));
        }
        if (isset($_POST['cart_quote_customer_company'])) {
            update_post_meta($post_id, '_customer_company', sanitize_text_field(wp_unslash($_POST['cart_quote_customer_company'])));
        }
        if (isset($_POST['cart_quote_customer_address'])) {
            update_post_meta($post_id, '_customer_address', sanitize_text_field(wp_unslash($_POST['cart_quote_customer_address'])));
        }
        if (isset($_POST['cart_quote_customer_city'])) {
            update_post_meta($post_id, '_customer_city', sanitize_text_field(wp_unslash($_POST['cart_quote_customer_city'])));
        }
        if (isset($_POST['cart_quote_customer_message'])) {
            update_post_meta($post_id, '_customer_message', sanitize_textarea_field(wp_unslash($_POST['cart_quote_customer_message'])));
        }

        // Save Validity, PDF Template & Status
        if (isset($_POST['cart_quote_valid_until'])) {
            $valid_until = sanitize_text_field(wp_unslash($_POST['cart_quote_valid_until']));
            update_post_meta($post_id, '_valid_until', preg_match('/^\d{4}-\d{2}-\d{2}$/', $valid_until) ? $valid_until : '');
        }
        if (isset($_POST['cart_quote_template_id'])) {
            $new_template_id = absint(wp_unslash($_POST['cart_quote_template_id']));
            update_post_meta($post_id, '_template_id', ($new_template_id && 'yeepdf' === get_post_type($new_template_id)) ? $new_template_id : '');
        }
        if (isset($_POST['cart_quote_status'])) {
            $old_status = get_post_meta($post_id, '_quote_status', true);
            $new_status = sanitize_key(wp_unslash($_POST['cart_quote_status']));
            if (!in_array($new_status, array('pending', 'sent', 'accepted', 'declined'), true)) {
                $new_status = 'pending';
            }
            update_post_meta($post_id, '_quote_status', $new_status);

            if ($old_status && $old_status !== $new_status) {
                /* translators: %1$s: old quote status, %2$s: new quote status */
                self::add_quote_note($post_id, sprintf(__('Quote status changed from %1$s to %2$s.', 'cart-pdf-for-woocommerce'), ucfirst($old_status), ucfirst($new_status)));
            }
        }

        // Save Pricing Adjustments
        $discount_percent = isset($_POST['cart_quote_discount_percent']) ? (float) sanitize_text_field(wp_unslash($_POST['cart_quote_discount_percent'])) : 0.0;
        $tax_percent      = isset($_POST['cart_quote_tax_percent']) ? (float) sanitize_text_field(wp_unslash($_POST['cart_quote_tax_percent'])) : 0.0;
        $tax_label        = isset($_POST['cart_quote_tax_label']) ? sanitize_text_field(wp_unslash($_POST['cart_quote_tax_label'])) : 'Tax';
        $shipping_amount  = isset($_POST['cart_quote_shipping_amount']) ? (float) sanitize_text_field(wp_unslash($_POST['cart_quote_shipping_amount'])) : 0.0;

        // Keep the figures in a sane range whatever was posted
        $discount_percent = min(100, max(0, $discount_percent));
        $tax_percent      = max(0, $tax_percent);
        $shipping_amount  = max(0, $shipping_amount);

        update_post_meta($post_id, '_discount_percent', $discount_percent);
        update_post_meta($post_id, '_tax_percent', $tax_percent);
        update_post_meta($post_id, '_tax_label', $tax_label);
        update_post_meta($post_id, '_shipping_amount', $shipping_amount);

        // Process and Save Items
        $saved_items  = array();
        $subtotal_acc = 0.0;

        if (isset($_POST['cart_quote_items']) && is_array($_POST['cart_quote_items'])) {
            foreach ($_POST['cart_quote_items'] as $item) { //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                if (!is_array($item)) {
                    continue;
                }
                $name = !empty($item['name_alias']) ? sanitize_text_field(wp_unslash($item['name_alias'])) : (isset($item['name']) ? sanitize_text_field(wp_unslash($item['name'])) : '');
                if (empty($name)) {
                    continue;
                }

                $qty        = isset($item['quantity']) ? max(1, (int) $item['quantity']) : 1;
                $unit_price = isset($item['unit_price']) ? max(0, (float) $item['unit_price']) : 0.0;
                $line_total = $unit_price * $qty;
                $subtotal_acc += $line_total;

                $saved_items[] = array(
                    'product_id'   => isset($item['product_id']) ? absint($item['product_id']) : 0,
                    'variation_id' => isset($item['variation_id']) ? absint($item['variation_id']) : 0,
                    'name'         => $name,
                    'quantity'     => $qty,
                    'unit_price'   => $unit_price,
                    'subtotal'     => $line_total,
                    'image_url'    => isset($item['image_url']) ? esc_url_raw(wp_unslash($item['image_url'])) : '',
                    'sku'          => isset($item['sku']) ? sanitize_text_field(wp_unslash($item['sku'])) : '',
                );
            }
        }

        // Calculate Final Totals
        $discount_amount = ($subtotal_acc * $discount_percent) / 100;
        $after_discount  = max(0, $subtotal_acc - $discount_amount);
        $tax_amount      = ($after_discount * $tax_percent) / 100;
        $final_total     = $after_discount + $tax_amount + $shipping_amount;

        update_post_meta($post_id, '_cart_items', $saved_items);
        update_post_meta($post_id, '_subtotal_amount', $subtotal_acc);
        update_post_meta($post_id, '_discount_amount', $discount_amount);
        update_post_meta($post_id, '_tax_amount', $tax_amount);
        update_post_meta($post_id, '_total_amount', $final_total);

        // Keep the saved link in step with the quote (the list and the editor build it when needed)
        update_post_meta($post_id, '_pdf_url', self::get_quote_pdf_url($post_id));

        // Log update note
        $user = wp_get_current_user();
        $author_name = ($user && $user->exists()) ? $user->display_name : 'Admin';
        /* translators: %1$s: author name, %2$s: quote total formatted, %3$d: item count */
        self::add_quote_note($post_id, sprintf(__('Quote updated by %1$s. Total: %2$s with %3$d item(s).', 'cart-pdf-for-woocommerce'), $author_name, wp_strip_all_tags(wc_price($final_total)), count($saved_items)), $author_name);

        $is_saving = false;
    }

    /**
     * AJAX handler for "Email the quote" button.
     */
    public function handle_email_quote()
    {
        check_ajax_referer('cart_quote_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'cart-pdf-for-woocommerce')), 403);
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        if (!$post_id || 'cart_quote' !== get_post_type($post_id)) {
            wp_send_json_error(array('message' => __('Invalid Quote ID.', 'cart-pdf-for-woocommerce')));
        }

        $customer_email = get_post_meta($post_id, '_customer_email', true);
        if (empty($customer_email) || !is_email($customer_email)) {
            wp_send_json_error(array('message' => __('Customer email is missing or invalid.', 'cart-pdf-for-woocommerce')));
        }

        $mailer = WC()->mailer();
        $emails = $mailer->get_emails();
        $sent   = false;

        if (isset($emails['Yeeaddons_Cart_PDF_WC_Email_Quote'])) {
            $sent = $emails['Yeeaddons_Cart_PDF_WC_Email_Quote']->trigger($post_id);
        } else {
            require_once YEEADDONS_CART_PDF_PLUGIN_PATH . 'backend/class-cart-pdf-wc-email-quote.php';
            $quote_email = new Yeeaddons_Cart_PDF_WC_Email_Quote();
            $sent = $quote_email->trigger($post_id);
        }

        if ($sent) {
            // A new request becomes "Sent to Customer"; a quote that was already accepted or declined keeps its status.
            $status = get_post_meta($post_id, '_quote_status', true);
            if (!in_array($status, array('sent', 'accepted', 'declined'), true)) {
                $status = 'sent';
                update_post_meta($post_id, '_quote_status', $status);
            }
            $user = wp_get_current_user();
            $author_name = ($user && $user->exists()) ? $user->display_name : 'Admin';
            /* translators: %s: customer email */
            $note_id = self::add_quote_note($post_id, sprintf(__('Quote email with PDF attachment sent to %s.', 'cart-pdf-for-woocommerce'), $customer_email), $author_name);
            $note    = $note_id ? get_comment($note_id) : null;
            // The open editor shows the new status and the new note at once: "Update" must not put the old status back.
            wp_send_json_success(array(
                /* translators: %s: customer email */
                'message'   => sprintf(__('Quote email has been sent successfully to %s!', 'cart-pdf-for-woocommerce'), $customer_email),
                'status'    => $status,
                'note_html' => $note ? $this->render_single_note_html($note) : '',
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to send email. Please check your WordPress email/SMTP settings or enable this email in WooCommerce > Settings > Emails.', 'cart-pdf-for-woocommerce')));
        }
    }

    /**
     * Enqueue Admin Assets for Quote Editor.
     */
    public function admin_assets($hook)
    {
        if ($this->is_cart_quote_screen()) {
            wp_enqueue_style('woocommerce_admin_styles');
            wp_enqueue_script('jquery');
        }
    }

    /**
     * Render Admin Footer Scripts & Styles for Quote Editor.
     */
    public function render_admin_footer_scripts()
    {
        if (!$this->is_cart_quote_screen()) {
            return;
        }
        $currency_symbol = get_woocommerce_currency_symbol();
        ?>
        <style>
                /* Order Item Table Styling */
                .woocommerce_order_items_wrapper {
                    border: 1px solid #c3c4c7;
                    border-radius: 4px 4px 0 0;
                    background: #fff;
                    overflow: visible;
                }
                .woocommerce_order_items {
                    border: none !important;
                    box-shadow: none !important;
                    margin: 0 !important;
                    width: 100%;
                }
                .woocommerce_order_items thead th {
                    background: #f8f9fa !important;
                    border-bottom: 1px solid #c3c4c7 !important;
                    font-size: 13px !important;
                    font-weight: 600 !important;
                    color: #50575e !important;
                    padding: 9px 10px !important;
                }
                .woocommerce_order_items tbody tr.item td {
                    border-bottom: 1px solid #edf2f7 !important;
                    background: #fff;
                    padding: 8px 10px !important;
                }
                .woocommerce_order_items tbody tr.item:hover td {
                    background: #fbfbfc !important;
                }
                .wc-order-item-thumbnail {
                    width: 40px;
                    height: 40px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .wc-item-no-thumb {
                    width: 40px;
                    height: 40px;
                    background: #f0f0f1;
                    border: 1px solid #dcdcde;
                    border-radius: 4px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: #8c8f94;
                }
                .quote-line-name-input {
                    font-size: 13px;
                    color: #1d2327;
                    border: 1px solid transparent !important;
                    background: transparent !important;
                    border-radius: 3px;
                    transition: border-color 0.2s, background-color 0.2s;
                }
                .quote-line-name-input:hover,
                .quote-line-name-input:focus {
                    border: 1px solid #8c8f94 !important;
                    background: #fff !important;
                }
                .wc-sku-badge, .wc-pid-badge {
                    background: #f0f0f1;
                    padding: 1px 6px;
                    border-radius: 3px;
                }
                .quote-price-input-wrap {
                    display: inline-flex;
                    align-items: center;
                    gap: 3px;
                    justify-content: flex-end;
                }
                .quote-curr-symbol {
                    font-size: 13px;
                    color: #646970;
                    font-weight: 600;
                }
                .quote-line-price-input, .quote-line-qty-input {
                    border: 1px solid #8c8f94 !important;
                    border-radius: 4px;
                    padding: 4px 6px !important;
                    font-size: 13px !important;
                }
                .quote-line-price-input:focus, .quote-line-qty-input:focus {
                    border-color: #2271b1 !important;
                    box-shadow: 0 0 0 1px #2271b1 !important;
                }
                .delete-quote-item-btn {
                    color: #a7aaad;
                    text-decoration: none;
                    transition: color 0.15s;
                    display: inline-block;
                }
                .delete-quote-item-btn:hover {
                    color: #d63638;
                }
                .quote-no-items-cell {
                    padding: 36px 16px !important;
                    text-align: center;
                    background: #fff !important;
                }
                .quote-empty-state {
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                }

                /* Totals Table */
                .wc-order-totals-items {
                    border-top: 1px solid #c3c4c7;
                    background: #fbfbfc;
                    padding: 12px 14px;
                }
                .wc-order-totals {
                    float: right;
                    border-collapse: collapse;
                    margin: 0;
                }
                .wc-order-totals td.label {
                    padding: 6px 12px;
                    text-align: right;
                    color: #50575e;
                    font-size: 13px;
                    font-weight: 500;
                }
                .wc-order-totals td.total {
                    padding: 6px 12px;
                    text-align: right;
                    font-size: 13px;
                    font-weight: 700;
                    color: #1d2327;
                    min-width: 90px;
                }
                .quote-remove-extra-btn {
                    color: #d63638;
                    font-weight: bold;
                    font-size: 14px;
                    margin-left: 4px;
                    text-decoration: none;
                }
                .quote-remove-extra-btn:hover {
                    color: #b32d2e;
                }
                .order-total-row td {
                    border-top: 2px solid #dcdcde !important;
                    padding-top: 10px !important;
                }
                .order-total-row td.label {
                    font-size: 15px !important;
                    font-weight: 700 !important;
                    color: #1d2327 !important;
                }
                .order-total-row td.total {
                    font-size: 16px !important;
                    font-weight: 800 !important;
                    color: #00703c !important;
                }

                /* Action Bars & Drawers */
                .wc-order-bulk-actions {
                    border: 1px solid #c3c4c7;
                    border-top: none;
                    background: #fff;
                    padding: 10px 14px;
                    border-radius: 0 0 4px 4px;
                }
                .quote-action-bar-inner {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 10px;
                }
                .quote-action-bar-inner .add-items {
                    display: flex;
                    gap: 8px;
                }
                .wc-order-add-item {
                    background: #f0f0f1;
                    border-top: 1px solid #c3c4c7;
                    padding: 10px 14px;
                    display: flex;
                    gap: 8px;
                    align-items: center;
                    flex-wrap: wrap;
                }

                /* Sub Drawers */
                .quote-sub-drawer {
                    background: #ffffff;
                    border: 1px solid #2271b1;
                    border-radius: 4px;
                    margin: 12px 14px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                    overflow: visible;
                }
                .quote-drawer-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding: 8px 14px;
                    background: #f0f6fc;
                    border-bottom: 1px solid #c8d7e1;
                }
                .quote-drawer-header h4 {
                    margin: 0;
                    font-size: 13px;
                    font-weight: 600;
                    color: #1d2327;
                }
                .quote-drawer-close-icon {
                    background: transparent;
                    border: none;
                    font-size: 18px;
                    color: #50575e;
                    cursor: pointer;
                    line-height: 1;
                    padding: 0;
                }
                .quote-drawer-close-icon:hover {
                    color: #d63638;
                }
                .quote-drawer-body {
                    padding: 12px 14px;
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    flex-wrap: wrap;
                }
                .quote-search-input-wrap {
                    flex-grow: 1;
                    min-width: 260px;
                    position: relative;
                }
                .quote-search-input-wrap .search-icon {
                    position: absolute;
                    left: 8px;
                    top: 50%;
                    transform: translateY(-50%);
                    color: #8c8f94;
                    font-size: 16px;
                }
                .quote-search-input-wrap input {
                    width: 100%;
                    padding: 6px 10px 6px 30px !important;
                    border: 1px solid #8c8f94 !important;
                    border-radius: 4px !important;
                }
                .quote-qty-input-wrap {
                    display: flex;
                    align-items: center;
                    gap: 6px;
                }
                .quote-qty-input-wrap input {
                    width: 60px;
                    text-align: center;
                    padding: 6px !important;
                    border: 1px solid #8c8f94 !important;
                    border-radius: 4px !important;
                }
                .quote-search-results-dropdown {
                    position: absolute;
                    top: 100%;
                    left: 0;
                    right: 0;
                    background: #fff;
                    border: 1px solid #c3c4c7;
                    border-radius: 4px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                    max-height: 220px;
                    overflow-y: auto;
                    z-index: 99999;
                    margin-top: 4px;
                }
                .quote-search-result-item {
                    padding: 8px 12px;
                    cursor: pointer;
                    border-bottom: 1px solid #f0f0f1;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    transition: background 0.15s;
                }
                .quote-search-result-item:hover,
                .quote-search-result-item.selected {
                    background: #f0f6fc;
                }
            </style>

            <script>
                jQuery(document).ready(function($) {
                    var currencySymbol = <?php echo json_encode($currency_symbol); ?>;

                    // Text of a product (name, SKU, image address) is never trusted as HTML
                    function escHtml(text) {
                        return $('<div>').text(text === null || text === undefined ? '' : String(text)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                    }

                    function formatMoney(amount) {
                        var num = parseFloat(amount) || 0;
                        return currencySymbol + num.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
                    }

                    function recalculate() {
                        var subtotal = 0;
                        var rowCount = 0;

                        $('#order_line_items .quote-line-row').each(function() {
                            rowCount++;
                            var $row = $(this);
                            var qty = parseFloat($row.find('.quote-line-qty-input').val()) || 0;
                            var price = parseFloat($row.find('.quote-line-price-input').val()) || 0;
                            var lineTotal = qty * price;
                            subtotal += lineTotal;

                            $row.find('.line-total-display').html(formatMoney(lineTotal));
                        });

                        if (rowCount > 0) {
                            $('#quote-empty-items-row').hide();
                        } else {
                            if ($('#quote-empty-items-row').length === 0) {
                                $('#order_line_items').append('<tr id="quote-empty-items-row"><td colspan="6" class="quote-no-items-cell"><div class="quote-empty-state"><span class="dashicons dashicons-cart" style="font-size: 32px; width: 32px; height: 32px; color: #a7aaad; margin-bottom: 8px;"></span><p style="margin: 0; font-size: 13px; color: #646970;">No items in this quote yet. Click "Add item(s)" below to search and add products.</p></div></td></tr>');
                            } else {
                                $('#quote-empty-items-row').show();
                            }
                        }

                        var discountPercent = parseFloat($('#quote_discount_percent').val()) || 0;
                        var taxPercent = parseFloat($('#quote_tax_percent').val()) || 0;
                        var taxLabel = $('#quote_tax_label').val() || 'Tax';
                        var shipping = parseFloat($('#quote_shipping_amount').val()) || 0;

                        var discountAmount = (subtotal * discountPercent) / 100;
                        var afterDiscount = Math.max(0, subtotal - discountAmount);
                        var taxAmount = (afterDiscount * taxPercent) / 100;
                        var total = afterDiscount + taxAmount + shipping;

                        $('#wc-totals-subtotal').html(formatMoney(subtotal));

                        if (discountPercent > 0) {
                            $('#wc-totals-discount-row').show();
                            $('#wc-discount-percent-label').text(Math.round(discountPercent * 100) / 100);
                            $('#wc-totals-discount').html('-' + formatMoney(discountAmount));
                        } else {
                            $('#wc-totals-discount-row').hide();
                        }

                        if (taxPercent > 0) {
                            $('#wc-totals-tax-row').show();
                            $('#wc-tax-label-display').text(taxLabel);
                            $('#wc-tax-percent-label').text(Math.round(taxPercent * 100) / 100);
                            $('#wc-totals-tax').html('+' + formatMoney(taxAmount));
                        } else {
                            $('#wc-totals-tax-row').hide();
                        }

                        if (shipping > 0) {
                            $('#wc-totals-shipping-row').show();
                            $('#wc-totals-shipping').html('+' + formatMoney(shipping));
                        } else {
                            $('#wc-totals-shipping-row').hide();
                        }

                        $('#wc-totals-order-total').html(formatMoney(total));
                    }

                    // Input changes
                    $(document).on('input change', '.quote-line-qty-input, .quote-line-price-input', function() {
                        recalculate();
                    });

                    // Recalculate button
                    $('#quote-btn-recalculate-action').on('click', function(e) {
                        e.preventDefault();
                        recalculate();
                        var $totals = $('.wc-order-totals');
                        $totals.css('opacity', '0.4');
                        setTimeout(function() { $totals.css('opacity', '1'); }, 200);
                    });

                    // Remove discount / tax / shipping buttons
                    $('#quote-remove-discount').on('click', function(e) {
                        e.preventDefault();
                        $('#quote_discount_percent').val(0);
                        $('#quote-coupon-input').val(0);
                        recalculate();
                    });

                    $('#quote-remove-tax').on('click', function(e) {
                        e.preventDefault();
                        $('#quote_tax_percent').val(0);
                        $('#quote-tax-rate-input').val(0);
                        recalculate();
                    });

                    $('#quote-remove-shipping').on('click', function(e) {
                        e.preventDefault();
                        $('#quote_shipping_amount').val(0);
                        $('#quote-shipping-val-input').val(0);
                        recalculate();
                    });

                    // Sub-drawers helper
                    function closeAllDrawers() {
                        $('.quote-sub-drawer').slideUp(150);
                    }

                    // Click "Add item(s)" -> directly open product search drawer and focus input
                    $(document).on('click', '#quote-btn-toggle-add-items', function(e) {
                        e.preventDefault();
                        var $d = $('#quote-product-search-drawer');
                        if ($d.is(':visible')) {
                            $d.slideUp(150);
                        } else {
                            closeAllDrawers();
                            $d.slideDown(150, function() {
                                $('#quote-search-product-input').focus();
                                loadProducts('');
                            });
                        }
                    });

                    $(document).on('click', '#quote-search-product-close-icon', function() {
                        $('#quote-product-search-drawer').slideUp(150);
                    });

                    $(document).on('click', '#quote-drawer-add-fee, #quote-btn-toggle-coupon', function(e) {
                        e.preventDefault();
                        var $d = $('#quote-coupon-drawer');
                        if ($d.is(':visible')) {
                            $d.slideUp(150);
                        } else {
                            closeAllDrawers();
                            $d.slideDown(150, function() {
                                $('#quote-coupon-input').focus();
                            });
                        }
                    });

                    $(document).on('click', '#quote-coupon-close-icon, #quote-coupon-cancel-btn', function() {
                        $('#quote-coupon-drawer').slideUp(150);
                    });

                    $(document).on('click', '#quote-coupon-apply-btn', function(e) {
                        e.preventDefault();
                        var disc = parseFloat($('#quote-coupon-input').val()) || 0;
                        $('#quote_discount_percent').val(disc);
                        $('#quote-coupon-drawer').slideUp(150);
                        recalculate();
                    });

                    $(document).on('click', '#quote-drawer-add-tax', function(e) {
                        e.preventDefault();
                        var $d = $('#quote-tax-drawer');
                        if ($d.is(':visible')) {
                            $d.slideUp(150);
                        } else {
                            closeAllDrawers();
                            $d.slideDown(150, function() {
                                $('#quote-tax-rate-input').focus();
                            });
                        }
                    });

                    $(document).on('click', '#quote-tax-close-icon, #quote-tax-cancel-btn', function() {
                        $('#quote-tax-drawer').slideUp(150);
                    });

                    $(document).on('click', '#quote-tax-apply-btn', function(e) {
                        e.preventDefault();
                        var rate = parseFloat($('#quote-tax-rate-input').val()) || 0;
                        var label = $('#quote-tax-name-input').val().trim() || 'Tax';
                        $('#quote_tax_percent').val(rate);
                        $('#quote_tax_label').val(label);
                        $('#quote-tax-drawer').slideUp(150);
                        recalculate();
                    });

                    $(document).on('click', '#quote-drawer-add-shipping', function(e) {
                        e.preventDefault();
                        var $d = $('#quote-shipping-drawer');
                        if ($d.is(':visible')) {
                            $d.slideUp(150);
                        } else {
                            closeAllDrawers();
                            $d.slideDown(150, function() {
                                $('#quote-shipping-val-input').focus();
                            });
                        }
                    });

                    $(document).on('click', '#quote-shipping-close-icon, #quote-shipping-cancel-btn', function() {
                        $('#quote-shipping-drawer').slideUp(150);
                    });

                    $(document).on('click', '#quote-shipping-apply-btn', function(e) {
                        e.preventDefault();
                        var ship = parseFloat($('#quote-shipping-val-input').val()) || 0;
                        $('#quote_shipping_amount').val(ship);
                        $('#quote-shipping-drawer').slideUp(150);
                        recalculate();
                    });

                    // Live Product Search
                    var searchTimer = null;
                    var selectedProduct = null;

                    var searchSeq = 0;

                    function loadProducts(term) {
                        // Only the answer to the newest search is shown: a slow answer to an older one must not replace it.
                        var seq = ++searchSeq;
                        $('#quote-search-product-results-box').html('<div style="padding:10px 14px; color:#646970;"><span class="spinner is-active" style="float:none; margin:0 6px 0 0;"></span>Loading products...</div>').show();

                        $.ajax({
                            url: ajaxurl,
                            type: 'GET',
                            data: {
                                action: 'yeeaddons_quote_search_products',
                                term: term,
                                nonce: <?php echo json_encode(wp_create_nonce('cart_quote_admin_nonce')); ?>
                            },
                            dataType: 'json',
                            success: function(response) {
                                if (seq !== searchSeq) {
                                    return;
                                }
                                if (response.success && response.data.length > 0) {
                                    var html = '';
                                    $.each(response.data, function(i, item) {
                                        var imgHtml = item.image_url ? '<img src="' + escHtml(item.image_url) + '" style="width:30px; height:30px; object-fit:cover; border-radius:4px; margin-right:10px; vertical-align:middle; border:1px solid #dcdcde;" />' : '<span class="dashicons dashicons-products" style="margin-right:10px; color:#8c8f94; vertical-align:middle; font-size:20px; width:20px; height:20px;"></span>';
                                        var skuHtml = item.sku ? ' <small style="color:#646970; font-size:11px;">(SKU: ' + escHtml(item.sku) + ')</small>' : '';
                                        var varBadge = item.is_variation ? '<span style="background:#e0f2fe; color:#0369a1; font-size:10px; font-weight:700; padding:2px 6px; border-radius:3px; margin-left:6px; vertical-align:middle;">' + <?php echo json_encode(__('Variation', 'cart-pdf-for-woocommerce')); ?> + '</span>' : '';
                                        html += '<div class="quote-search-result-item" data-product="' + escHtml(JSON.stringify(item)) + '" style="display:flex; justify-content:space-between; align-items:center; padding:8px 12px; cursor:pointer; border-bottom:1px solid #f0f0f1;">' +
                                                    '<div style="display:flex; align-items:center; flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' + imgHtml + '<span style="font-weight:600; color:#1d2327;">' + escHtml(item.name) + '</span>' + varBadge + skuHtml + '</div>' +
                                                    '<div style="font-weight:700; color:#00703c; margin-left:12px; white-space:nowrap;">' + item.formatted_price + '</div>' +
                                                '</div>';
                                    });
                                    $('#quote-search-product-results-box').html(html).show();
                                } else {
                                    $('#quote-search-product-results-box').html('<div style="padding:10px 14px; color:#d63638;">No products found.</div>').show();
                                }
                            },
                            error: function() {
                                if (seq !== searchSeq) {
                                    return;
                                }
                                $('#quote-search-product-results-box').html('<div style="padding:10px 14px; color:#d63638;">Search error. Please try again.</div>').show();
                            }
                        });
                    }

                    $(document).on('focus', '#quote-search-product-input', function() {
                        var term = $(this).val().trim();
                        if (!$('#quote-search-product-results-box').is(':visible') || $('#quote-search-product-results-box').children().length === 0) {
                            loadProducts(term);
                        }
                    });

                    $(document).on('input', '#quote-search-product-input', function() {
                        var term = $(this).val().trim();
                        clearTimeout(searchTimer);
                        selectedProduct = null;
                        
                        if (term.length > 0) {
                            $('#quote-search-product-add-btn').prop('disabled', false);
                        } else {
                            $('#quote-search-product-add-btn').prop('disabled', true);
                        }

                        searchTimer = setTimeout(function() {
                            loadProducts(term);
                        }, 250);
                    });

                    $(document).on('click', '.quote-search-result-item', function() {
                        var productData = $(this).data('product');
                        if (typeof productData === 'string') {
                            productData = JSON.parse(productData);
                        }
                        selectedProduct = productData;

                        $('.quote-search-result-item').removeClass('selected');
                        $(this).addClass('selected');

                        $('#quote-search-product-input').val(selectedProduct.name);
                        $('#quote-search-product-results-box').hide();
                        $('#quote-search-product-add-btn').prop('disabled', false);
                    });

                    // Add product row function
                    function addProductToQuote() {
                        var typedName = $('#quote-search-product-input').val().trim();
                        if (!typedName && !selectedProduct) {
                            return;
                        }

                        var qty = parseInt($('#quote-search-product-qty').val()) || 1;
                        var newIndex = $('#order_line_items .quote-line-row').length + Date.now();

                        var productId = selectedProduct ? (selectedProduct.id || 0) : 0;
                        var productName = selectedProduct ? selectedProduct.name : typedName;
                        var unitPrice = selectedProduct ? (parseFloat(selectedProduct.price) || 0) : 0;
                        var imageUrl = selectedProduct ? (selectedProduct.image_url || '') : '';
                        var sku = selectedProduct ? (selectedProduct.sku || '') : '';
                        var lineTotal = unitPrice * qty;

                        var thumbHtml = imageUrl ?
                            '<img src="' + escHtml(imageUrl) + '" alt="" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px; border: 1px solid #dcdcde;" />' :
                            '<div class="wc-item-no-thumb"><span class="dashicons dashicons-products"></span></div>';

                        var skuHtml = sku ? '<span class="wc-sku-badge"><strong>SKU:</strong> ' + escHtml(sku) + '</span>' : '';
                        var pidHtml = productId ? '<span class="wc-pid-badge"><strong>ID:</strong> #' + escHtml(productId) + '</span>' : '';

                        var rowHtml = `
                            <tr class="item quote-line-row" data-index="${newIndex}">
                                <td class="thumb" style="padding: 10px 8px; vertical-align: middle;">
                                    <div class="wc-order-item-thumbnail">
                                        ${thumbHtml}
                                    </div>
                                </td>
                                <td class="name" style="padding: 10px 8px; vertical-align: middle;">
                                    <input type="hidden" name="cart_quote_items[${newIndex}][product_id]" value="${escHtml(productId)}" />
                                    <input type="hidden" name="cart_quote_items[${newIndex}][image_url]" value="${escHtml(imageUrl)}" />
                                    <input type="hidden" name="cart_quote_items[${newIndex}][sku]" value="${escHtml(sku)}" />
                                    <input type="text" class="quote-line-name-input" name="cart_quote_items[${newIndex}][name]" value="${escHtml(productName)}" placeholder="Product name" style="width: 100%; font-weight: 600; padding: 4px 8px;" />
                                    <div class="wc-order-item-meta" style="font-size: 11px; color: #646970; margin-top: 4px; display: flex; gap: 10px;">
                                        ${skuHtml}
                                        ${pidHtml}
                                    </div>
                                </td>
                                <td class="item_cost" style="padding: 10px 8px; text-align: right; vertical-align: middle;">
                                    <div class="quote-price-input-wrap">
                                        <span class="quote-curr-symbol">${currencySymbol}</span>
                                        <input type="number" min="0" step="any" class="quote-line-price-input" name="cart_quote_items[${newIndex}][unit_price]" value="${unitPrice.toFixed(2)}" style="width: 85px; text-align: right; padding: 4px 6px;" />
                                    </div>
                                </td>
                                <td class="quantity" style="padding: 10px 8px; text-align: center; vertical-align: middle;">
                                    <input type="number" min="1" step="1" class="quote-line-qty-input" name="cart_quote_items[${newIndex}][quantity]" value="${qty}" style="width: 60px; text-align: center; padding: 4px 6px;" />
                                </td>
                                <td class="line_cost" style="padding: 10px 8px; text-align: right; font-weight: 700; font-size: 13px; vertical-align: middle;">
                                    <span class="line-total-display">${formatMoney(lineTotal)}</span>
                                </td>
                                <td class="wc-order-edit-line-item" style="padding: 10px 8px; text-align: center; vertical-align: middle;">
                                    <a class="delete-order-item delete-quote-item-btn" href="javascript:void(0)" title="Delete item">
                                        <span class="dashicons dashicons-trash"></span>
                                    </a>
                                </td>
                            </tr>
                        `;

                        $('#order_line_items').append(rowHtml);
                        $('#quote-empty-items-row').hide();
                        $('#quote-search-product-input').val('');
                        $('#quote-search-product-qty').val(1);
                        $('#quote-search-product-results-box').hide();
                        $('#quote-search-product-add-btn').prop('disabled', true);
                        selectedProduct = null;

                        recalculate();
                    }

                    $(document).on('click', '#quote-search-product-add-btn', function(e) {
                        e.preventDefault();
                        addProductToQuote();
                    });

                    $(document).on('keypress', '#quote-search-product-input, #quote-search-product-qty', function(e) {
                        if (e.which === 13) {
                            e.preventDefault();
                            addProductToQuote();
                        }
                    });

                    // Delete item row
                    $(document).on('click', '.delete-quote-item-btn', function(e) {
                        e.preventDefault();
                        $(this).closest('.quote-line-row').remove();
                        recalculate();
                    });

                    // Initial calculation
                    recalculate();

                    // Email the quote button
                    $(document).on('click', '#btn-email-the-quote', function(e) {
                        e.preventDefault();
                        var $btn = $(this);
                        var postId = $btn.data('post-id');
                        var $notice = $('#email-quote-notice');

                        $btn.prop('disabled', true);
                        $btn.find('.spinner').css('visibility', 'visible').show();
                        $btn.find('.btn-email-text').text('Sending email...');
                        $notice.hide().empty();

                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'yeeaddons_email_quote_to_customer',
                                post_id: postId,
                                nonce: <?php echo json_encode(wp_create_nonce('cart_quote_admin_nonce')); ?>
                            },
                            dataType: 'json',
                            success: function(response) {
                                $btn.prop('disabled', false);
                                $btn.find('.spinner').hide();
                                $btn.find('.btn-email-text').text('Email the quote');

                                if (response.success) {
                                    $notice.css({ background: '#def7ec', color: '#03543f', border: '1px solid #bcf0da' })
                                           .text(response.data.message).fadeIn();
                                    if (response.data.status) {
                                        $('#cart_quote_status').val(response.data.status);
                                    }
                                    if (response.data.note_html) {
                                        $('#quote_notes_list .no-notes-item').remove();
                                        $('#quote_notes_list').prepend(response.data.note_html);
                                    }
                                } else {
                                    $notice.css({ background: '#fde8e8', color: '#9b1c1c', border: '1px solid #fbd5d5' })
                                           .text(response.data.message || 'Error sending email.').fadeIn();
                                }
                            },
                            error: function() {
                                $btn.prop('disabled', false);
                                $btn.find('.spinner').hide();
                                $btn.find('.btn-email-text').text('Email the quote');
                                $notice.css({ background: '#fde8e8', color: '#9b1c1c', border: '1px solid #fbd5d5' })
                                       .text('Connection error. Please try again.').fadeIn();
                            }
                        });
                    });

                    // Add Quote Note
                    $(document).on('click', '#btn_add_quote_note', function(e) {
                        e.preventDefault();
                        var postId = $(this).data('post-id');
                        var noteContent = $('#add_quote_note_content').val().trim();
                        if (!noteContent) {
                            alert('Please enter a note before adding.');
                            return;
                        }

                        var $btn = $(this);
                        var $spinner = $('#quote_note_spinner');
                        $btn.prop('disabled', true);
                        $spinner.css('visibility', 'visible').show();

                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'yeeaddons_add_quote_note',
                                post_id: postId,
                                note: noteContent,
                                nonce: <?php echo json_encode(wp_create_nonce('cart_quote_admin_nonce')); ?>
                            },
                            dataType: 'json',
                            success: function(response) {
                                $btn.prop('disabled', false);
                                $spinner.hide();
                                if (response.success && response.data.html) {
                                    $('#quote_notes_list .no-notes-item').remove();
                                    $('#quote_notes_list').prepend(response.data.html);
                                    $('#add_quote_note_content').val('');
                                } else {
                                    alert(response.data && response.data.message ? response.data.message : 'Error adding note.');
                                }
                            },
                            error: function() {
                                $btn.prop('disabled', false);
                                $spinner.hide();
                                alert('Server error while adding note.');
                            }
                        });
                    });

                    // Delete Quote Note
                    $(document).on('click', '.delete_quote_note', function(e) {
                        e.preventDefault();
                        if (!confirm('Are you sure you want to delete this note?')) {
                            return;
                        }
                        var $item = $(this).closest('.quote-note-item');
                        var noteId = $(this).data('id');

                        $item.css('opacity', '0.4');

                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'yeeaddons_delete_quote_note',
                                note_id: noteId,
                                nonce: <?php echo json_encode(wp_create_nonce('cart_quote_admin_nonce')); ?>
                            },
                            dataType: 'json',
                            success: function(response) {
                                if (response.success) {
                                    $item.slideUp(150, function() {
                                        $(this).remove();
                                        if ($('#quote_notes_list .quote-note-item').length === 0) {
                                            $('#quote_notes_list').html('<li class="no-notes-item" style="color:#646970; font-size:12px; font-style:italic; padding:6px 0;">There are no notes for this quote yet.</li>');
                                        }
                                    });
                                } else {
                                    $item.css('opacity', '1');
                                    alert(response.data && response.data.message ? response.data.message : 'Error deleting note.');
                                }
                            },
                            error: function() {
                                $item.css('opacity', '1');
                                alert('Server error while deleting note.');
                            }
                        });
                    });
                });
            </script>
            <?php
    }
}

new Yeeaddons_Cart_PDF_Quote_CPT();
