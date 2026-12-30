/**
 * Frontend Quote Request Modal Handler
 */
jQuery(document).ready(function ($) {
    var $modal = $('#cart-pdf-quote-modal');
    var $form = $('#cart-pdf-quote-form');
    var $notice = $('#cart-pdf-quote-notice');
    var $submitBtn = $('#cart-pdf-quote-submit-btn');
    var params = window.cart_pdf_quote_params || {};

    // Selected variation and quantity of the product page form (0 when the product has no variations or none is chosen)
    function getProductChoice() {
        var $cart = $('form.cart').first();
        return {
            variationId: parseInt($cart.find('input[name="variation_id"]').val(), 10) || 0,
            qty: parseInt($cart.find('input[name="quantity"]').val(), 10) || 1
        };
    }

    function setHidden(name, value) {
        var $input = $form.find('input[name="' + name + '"]');
        if (!$input.length) {
            $input = $('<input type="hidden" />').attr('name', name).appendTo($form);
        }
        $input.val(value);
    }

    // Open modal when button is clicked
    $(document).on('click', '.yeepdf-trigger-quote-modal', function (e) {
        e.preventDefault();

        // No modal on this page (quote requests are switched off): do nothing rather than lock the page.
        if (!$modal.length) {
            return;
        }

        $notice.hide().empty();
        $form.show();

        // Capture single product ID, selected variation and quantity if clicked from single product page
        var prodId = $(this).data('product-id') || $(this).attr('data-product-id');
        if (prodId) {
            var choice = getProductChoice();
            setHidden('single_product_id', prodId);
            setHidden('single_product_qty', choice.qty);
            setHidden('variation_id', choice.variationId);
        } else {
            $form.find('input[name="single_product_id"], input[name="single_product_qty"], input[name="variation_id"]').remove();
        }

        $modal.fadeIn(200);
        $modal.attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
    });

    // Product page: the PDF is about the selected variation and the quantity typed in the form
    $(document).on('click', '.yeepdf-product-buttons .yeepdf-btn-download-pdf', function () {
        var prodId = parseInt($(this).attr('data-product-id'), 10) || 0;
        var href = $(this).attr('href');
        if (!prodId || !href || typeof URL === 'undefined') {
            return;
        }
        try {
            var choice = getProductChoice();
            var url = new URL(href, window.location.href);
            url.searchParams.set('product_id', choice.variationId || prodId);
            url.searchParams.set('qty', choice.qty);
            $(this).attr('href', url.toString());
        } catch (err) {
            // keep the original link
        }
    });

    // Close modal
    function closeModal() {
        $modal.fadeOut(200);
        $modal.attr('aria-hidden', 'true');
        $('body').css('overflow', '');
    }

    $(document).on('click', '.cart-pdf-modal-close', function (e) {
        e.preventDefault();
        closeModal();
    });

    $(document).on('click', '#cart-pdf-quote-modal', function (e) {
        if ($(e.target).is('#cart-pdf-quote-modal')) {
            closeModal();
        }
    });

    $(document).keyup(function (e) {
        if (e.key === 'Escape' && $modal.is(':visible')) {
            closeModal();
        }
    });

    function resetSubmit() {
        $submitBtn.prop('disabled', false);
        $submitBtn.find('.btn-text').text($submitBtn.data('original-text') || 'Submit Quote Request');
        $submitBtn.find('.btn-spinner').hide();
    }

    // AJAX Form Submission
    $form.on('submit', function (e) {
        e.preventDefault();

        $submitBtn.prop('disabled', true);
        $submitBtn.find('.btn-text').text(params.submitting || 'Submitting...');
        $submitBtn.find('.btn-spinner').show();
        $notice.hide().empty();

        var formData = $form.serialize();

        $.ajax({
            url: params.ajax_url,
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function (response) {
                resetSubmit();

                if (response && response.success) {
                    // The success message is the store's own text (WooCommerce > Settings > Cart PDF & Quote)
                    $notice.removeClass('notice-error').addClass('notice-success').html(response.data.message).fadeIn();
                    // The request is in: the form makes room for the answer (it comes back when the popup is opened again),
                    // and the contact details stay, so a second request does not start from an empty form.
                    $form.find('textarea').val('');
                    $form.hide();

                    if (response.data.pdf_url) {
                        var $link = $('<a download class="button button-primary" target="_blank"></a>')
                            .attr('href', response.data.pdf_url)
                            .text((params.download || 'Download PDF Quote') + ' \u2192');
                        $notice.append($('<p style="margin-top:10px;"></p>').append($link));
                    }
                } else {
                    var message = response && response.data && response.data.message ? response.data.message : (params.error || 'An error occurred. Please try again.');
                    $notice.removeClass('notice-success').addClass('notice-error').text(message).fadeIn();
                }
            },
            error: function (xhr) {
                resetSubmit();
                // Refused requests (expired page, too many requests...) come with their own message
                var data = xhr && xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data : null;
                var message = data && data.message ? data.message : (params.error || 'Connection error. Please try again.');
                $notice.removeClass('notice-success').addClass('notice-error').text(message).fadeIn();
            }
        });
    });

    // Save initial button text
    $submitBtn.data('original-text', $submitBtn.find('.btn-text').text());
});
