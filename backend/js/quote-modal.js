/**
 * Frontend Quote Request Modal Handler
 */
jQuery(document).ready(function ($) {
    var $modal = $('#cart-pdf-quote-modal');
    var $form = $('#cart-pdf-quote-form');
    var $notice = $('#cart-pdf-quote-notice');
    var $submitBtn = $('#cart-pdf-quote-submit-btn');

    // Open modal when button is clicked
    $(document).on('click', '.yeepdf-trigger-quote-modal', function (e) {
        e.preventDefault();
        $notice.hide().empty();

        // Capture single product ID and quantity if clicked from single product page
        var prodId = $(this).data('product-id') || $(this).attr('data-product-id');
        if (prodId) {
            if (!$form.find('input[name="single_product_id"]').length) {
                $form.append('<input type="hidden" name="single_product_id" value="" />');
            }
            $form.find('input[name="single_product_id"]').val(prodId);

            var qty = $('form.cart input[name="quantity"]').val() || 1;
            if (!$form.find('input[name="single_product_qty"]').length) {
                $form.append('<input type="hidden" name="single_product_qty" value="" />');
            }
            $form.find('input[name="single_product_qty"]').val(qty);
        } else {
            $form.find('input[name="single_product_id"]').remove();
            $form.find('input[name="single_product_qty"]').remove();
        }

        $modal.fadeIn(200);
        $modal.attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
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

    // AJAX Form Submission
    $form.on('submit', function (e) {
        e.preventDefault();

        $submitBtn.prop('disabled', true);
        $submitBtn.find('.btn-text').text(cart_pdf_quote_params.submitting || 'Submitting...');
        $submitBtn.find('.btn-spinner').show();
        $notice.hide().empty();

        var formData = $form.serialize();

        $.ajax({
            url: cart_pdf_quote_params.ajax_url,
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function (response) {
                $submitBtn.prop('disabled', false);
                $submitBtn.find('.btn-text').text($submitBtn.data('original-text') || 'Submit Quote Request');
                $submitBtn.find('.btn-spinner').hide();

                if (response.success) {
                    $notice.removeClass('notice-error').addClass('notice-success').html(response.data.message).fadeIn();
                    $form.find('input[type="text"], input[type="email"], input[type="tel"], textarea').val('');

                    if (response.data.pdf_url) {
                        $notice.append('<p style="margin-top:10px;"><a href="' + response.data.pdf_url + '" download class="button button-primary" target="_blank">Download PDF Quote &rarr;</a></p>');
                    }
                } else {
                    $notice.removeClass('notice-success').addClass('notice-error').html(response.data.message || 'An error occurred. Please try again.').fadeIn();
                }
            },
            error: function () {
                $submitBtn.prop('disabled', false);
                $submitBtn.find('.btn-text').text($submitBtn.data('original-text') || 'Submit Quote Request');
                $submitBtn.find('.btn-spinner').hide();
                $notice.removeClass('notice-success').addClass('notice-error').html('Connection error. Please try again.').fadeIn();
            }
        });
    });

    // Save initial button text
    $submitBtn.data('original-text', $submitBtn.find('.btn-text').text());
});
