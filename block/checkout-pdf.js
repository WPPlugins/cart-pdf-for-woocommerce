/**
 * Checkout page: the PDF prints the name and address the customer has typed in the checkout form.
 * The fields travel in the body of a POST request (never in the address, which ends up in logs and history).
 */
jQuery(document).ready(function ($) {
    $(document).on('click', '.yeepdf-btn-download-pdf', function (e) {
        var $link = $(this);
        var href = $link.attr('href');
        if (!href) return;

        // Collect fields from either classic checkout form or block checkout inputs in the DOM
        var fields = {};

        $('form.checkout, .wc-block-checkout, .wp-block-woocommerce-checkout').find('input, select, textarea').each(function () {
            var $el = $(this);
            var key = $el.attr('id') || $el.attr('name');

            if (!key || $el.is(':password') || $el.is(':file')) return;

            // Normalize hyphenated block checkout keys to underscore (e.g., billing-first_name -> billing_first_name)
            var cleanKey = key.replace(/-/g, '_');
            // The block checkout names its email field "email"
            if (cleanKey === 'email') {
                cleanKey = 'billing_email';
            }

            if (cleanKey.indexOf('billing_') === 0 || cleanKey.indexOf('shipping_') === 0 || cleanKey === 'order_comments') {
                if ($el.is(':checkbox') || $el.is(':radio')) {
                    if ($el.is(':checked')) {
                        fields[cleanKey] = $el.val();
                    }
                } else {
                    fields[cleanKey] = $el.val();
                }
            }
        });

        // If no checkout fields are present in the DOM, let the link follow standard behavior
        if ($.isEmptyObject(fields)) {
            return;
        }

        e.preventDefault();

        // Post the fields to the PDF address in a new tab
        var $post = $('<form method="post" target="_blank" style="display:none;"></form>').attr('action', href);
        $.each(fields, function (name, value) {
            $('<input type="hidden" />').attr('name', name).val(value == null ? '' : value).appendTo($post);
        });
        $post.appendTo('body');
        $post.trigger('submit');
        $post.remove();
    });
});
