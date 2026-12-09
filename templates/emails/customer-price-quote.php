<?php
/**
 * Customer Price Quote email
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/customer-price-quote.php.
 *
 * @package Cart_PDF_For_WooCommerce
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}
/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound */
/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action('woocommerce_email_header', $email_heading, $email); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound ?>

<p><?php 
/* translators: %s: Customer Name or General greeting. */
printf(esc_html__('Hello %s,', 'cart-pdf-for-woocommerce'), esc_html(!empty($customer_name) ? $customer_name : __('Customer', 'cart-pdf-for-woocommerce'))); ?></p>
<p><?php 
/* translators: %1$d: Quote ID, %2$s: Blog Name */
printf(esc_html__('Thank you for your interest! Below are the details for Price Quote #%1$d requested from %2$s.', 'cart-pdf-for-woocommerce'), (int)$quote_id, esc_html($blogname)); ?></p>

<!-- Quote Items Table -->
<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; border: 1px solid #e5e5e5; border-collapse: collapse; margin-bottom: 25px;" border="1">
    <thead>
        <tr style="background-color: #f8f9fa;">
            <th class="td" scope="col" style="text-align: left; padding: 10px; border: 1px solid #e5e5e5;"><?php esc_html_e('Product', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
            <th class="td" scope="col" style="text-align: right; padding: 10px; border: 1px solid #e5e5e5; width: 18%;"><?php esc_html_e('Price', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch?></th>
            <th class="td" scope="col" style="text-align: center; padding: 10px; border: 1px solid #e5e5e5; width: 12%;"><?php esc_html_e('Quantity', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch?></th>
            <th class="td" scope="col" style="text-align: right; padding: 10px; border: 1px solid #e5e5e5; width: 20%;"><?php esc_html_e('Total', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch?></th>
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
                    <td class="td" style="text-align: left; vertical-align: middle; padding: 10px; border: 1px solid #e5e5e5;">
                        <strong><?php echo esc_html($i_name); ?></strong>
                        <?php if (!empty($i_sku)) : ?>
                            <br /><small style="color: #646970;"><?php echo esc_html__('SKU:', 'woocommerce') . ' ' . esc_html($i_sku); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="td" style="text-align: right; vertical-align: middle; padding: 10px; border: 1px solid #e5e5e5;">
                        <?php echo wp_kses_post(wc_price($i_price)); ?>
                    </td>
                    <td class="td" style="text-align: center; vertical-align: middle; padding: 10px; border: 1px solid #e5e5e5;">
                        <?php echo esc_html($i_qty); ?>
                    </td>
                    <td class="td" style="text-align: right; vertical-align: middle; padding: 10px; border: 1px solid #e5e5e5; font-weight: bold;">
                        <?php echo wp_kses_post(wc_price($i_tot)); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <tfoot>
        <tr>
            <th class="td" scope="row" colspan="3" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;"><?php esc_html_e('Subtotal:', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch?></th>
            <td class="td" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;"><?php echo wp_kses_post(wc_price($subtotal_amount)); ?></td>
        </tr>
        <?php if ($discount_amount > 0 || $discount_percent > 0) : ?>
            <tr style="color: #b32d2e;">
                <th class="td" scope="row" colspan="3" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;"><?php
                /* translators: %s: Discount percentage */
                printf(esc_html__('Discount (%s%%):', 'cart-pdf-for-woocommerce'), esc_html($discount_percent)); ?></th>
                <td class="td" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;">-<?php echo wp_kses_post(wc_price($discount_amount)); ?></td>
            </tr>
        <?php endif; ?>
        <?php if ($tax_amount > 0) : ?>
            <tr>
                <th class="td" scope="row" colspan="3" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;"><?php 
                /* translators: %1$s: Tax label, %2$s: Tax percentage */
                printf(esc_html__('%1$s (%2$s%%):', 'cart-pdf-for-woocommerce'), esc_html($tax_label), esc_html($tax_percent)); 
                ?></th>
                <td class="td" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;">+<?php echo wp_kses_post(wc_price($tax_amount)); ?></td>
            </tr>
        <?php endif; ?>
        <?php if ($shipping_amount > 0) : ?>
            <tr>
                <th class="td" scope="row" colspan="3" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;"><?php esc_html_e('Shipping:', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></th>
                <td class="td" style="text-align: right; padding: 8px 10px; border: 1px solid #e5e5e5;">+<?php echo wp_kses_post(wc_price($shipping_amount)); ?></td>
            </tr>
        <?php endif; ?>
        <tr style="background-color: #f4f4f4; font-size: 15px;">
            <th class="td" scope="row" colspan="3" style="text-align: right; padding: 10px; border: 1px solid #e5e5e5; font-weight: bold;"><?php esc_html_e('Total:', 'woocommerce'); //phpcs:ignore WordPress.WP.I18n.TextDomainMismatch?></th>
            <td class="td" style="text-align: right; padding: 10px; border: 1px solid #e5e5e5; font-weight: bold; color: #00703c;"><?php echo wp_kses_post(wc_price($total_amount)); ?></td>
        </tr>
    </tfoot>
</table>

<?php if (!empty($valid_until)) : ?>
    <p style="margin-bottom: 20px; font-size: 13px; color: #646970;">
        <strong><?php esc_html_e('Valid until:', 'cart-pdf-for-woocommerce'); ?></strong> <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($valid_until))); ?>
    </p>
<?php endif; ?>

<?php if (!empty($customer_message)) : ?>
    <div style="background-color: #f8f9fa; border-left: 4px solid #c3c4c7; padding: 12px 15px; margin: 20px 0;">
        <strong style="display: block; margin-bottom: 4px; font-size: 12px; color: #50575e;"><?php esc_html_e('Your Note / Special Request:', 'cart-pdf-for-woocommerce'); ?></strong>
        <p style="margin: 0; font-size: 13px;"><?php echo nl2br(esc_html($customer_message)); ?></p>
    </div>
<?php endif; ?>

<?php
if ($additional_content) {
    echo wp_kses_post(wpautop(wptexturize($additional_content)));
}

/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action('woocommerce_email_footer', $email); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound */