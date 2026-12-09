/**
 * Admin Conditional Logic Builder Script for WooCommerce Settings
 */
jQuery(document).ready(function ($) {
    var params = window.cartPdfConditionalParams || {};
    var rolesData = params.rolesData || {};
    var catsData = params.catsData || {};
    var prodsData = params.prodsData || {};
    var currSymbol = params.currencySymbol || '$';
    var i18n = params.i18n || {};

    // Toggle body on switch click
    $('#cart_pdf_conditions_enabled').on('change', function () {
        if ($(this).is(':checked')) {
            $('#cart-pdf-cl-body').slideDown(200);
            $('.cart-pdf-cl-header').css('margin-bottom', '18px');
        } else {
            $('#cart-pdf-cl-body').slideUp(200);
            $('.cart-pdf-cl-header').css('margin-bottom', '0');
        }
    });

    // Populate operators and value element for a row
    function updateRowControls($row) {
        var field = $row.find('.cart-pdf-field-select').val();
        var $op = $row.find('.cart-pdf-operator-select');
        var $valWrap = $row.find('.cart-pdf-value-wrap');
        var savedOp = $op.data('selected') || $op.val();
        var rawVal = $valWrap.data('value');
        var savedVal = rawVal;

        if (typeof savedVal === 'string' && savedVal.indexOf('[') === 0) {
            try {
                savedVal = JSON.parse(savedVal);
            } catch (e) { }
        }
        if (typeof savedVal === 'undefined' || savedVal === null) {
            savedVal = $valWrap.find('input, select').val() || '';
        }

        var inputName = $valWrap.data('name');

        // Destroy existing select2 instance if any
        $valWrap.find('select.select2-hidden-accessible').each(function () {
            if ($.fn.select2) {
                $(this).select2('destroy');
            }
        });

        $op.empty();
        $valWrap.empty();

        if (field === 'user_role') {
            $op.append('<option value="is">is</option><option value="is_not">is not</option>');
            var $sel = $('<select multiple="multiple" name="' + inputName + '[]" class="cart-pdf-select2" style="min-width: 200px; max-width: 320px;"></select>');
            $.each(rolesData, function (k, v) {
                $sel.append($('<option></option>').attr('value', k).text(v));
            });
            if (savedVal) {
                var arrVal = Array.isArray(savedVal) ? savedVal : [savedVal];
                $sel.val(arrVal);
            }
            $valWrap.append($sel);
            if ($.fn.select2) {
                $sel.select2({ placeholder: i18n.selectRoles || 'Select roles...', width: 'resolve' });
            }
        } else if (field === 'login_status') {
            $op.append('<option value="is">is</option><option value="is_not">is not</option>');
            var $sel = $('<select name="' + inputName + '" style="min-width: 150px; height: 36px; border-radius: 4px; border-color: #8c8f94;"></select>');
            $sel.append('<option value="logged_in">' + (i18n.loggedIn || 'Logged In') + '</option>');
            $sel.append('<option value="guest">' + (i18n.guest || 'Guest') + '</option>');
            if (savedVal) {
                $sel.val(savedVal);
            }
            $valWrap.append($sel);
        } else if (field === 'cart_total' || field === 'cart_item_count') {
            $op.append('<option value="greater_than">&gt;= (at least)</option><option value="less_than">&lt;= (at most)</option><option value="equal">= (equals)</option>');
            var $inp = $('<input type="number" step="any" min="0" name="' + inputName + '" placeholder="0" style="width: 110px; height: 36px; border-radius: 4px; border-color: #8c8f94;" />');
            if (savedVal) {
                $inp.val(savedVal);
            }
            $valWrap.append($inp);
        } else if (field === 'product') {
            $op.append('<option value="contains">' + (i18n.contains || 'contains in cart') + '</option><option value="not_contains">' + (i18n.notContains || 'does not contain in cart') + '</option>');
            var $sel = $('<select multiple="multiple" name="' + inputName + '[]" class="cart-pdf-select2" style="min-width: 240px; max-width: 360px;"></select>');
            $.each(prodsData, function (k, v) {
                $sel.append($('<option></option>').attr('value', k).text(v));
            });
            if (savedVal) {
                var arrVal = Array.isArray(savedVal) ? savedVal : [savedVal];
                $sel.val(arrVal);
            }
            $valWrap.append($sel);
            if ($.fn.select2) {
                $sel.select2({ placeholder: i18n.selectProducts || 'Select products...', width: 'resolve' });
            }
        } else if (field === 'product_cat') {
            $op.append('<option value="contains">' + (i18n.contains || 'contains in cart') + '</option><option value="not_contains">' + (i18n.notContains || 'does not contain in cart') + '</option>');
            var $sel = $('<select multiple="multiple" name="' + inputName + '[]" class="cart-pdf-select2" style="min-width: 220px; max-width: 340px;"></select>');
            $.each(catsData, function (k, v) {
                $sel.append($('<option></option>').attr('value', k).text(v));
            });
            if (savedVal) {
                var arrVal = Array.isArray(savedVal) ? savedVal : [savedVal];
                $sel.val(arrVal);
            }
            $valWrap.append($sel);
            if ($.fn.select2) {
                $sel.select2({ placeholder: i18n.selectCategories || 'Select categories...', width: 'resolve' });
            }
        } else if (field === 'coupon') {
            $op.append('<option value="is_applied">' + (i18n.isApplied || 'is applied') + '</option><option value="is_not_applied">' + (i18n.isNotApplied || 'is not applied') + '</option>');
            var $inp = $('<input type="text" name="' + inputName + '" placeholder="' + (i18n.couponPlaceholder || 'Any coupon, or code') + '" style="min-width: 160px; height: 36px; border-radius: 4px; border-color: #8c8f94;" />');
            if (savedVal) {
                $inp.val(savedVal);
            }
            $valWrap.append($inp);
        }

        if (savedOp) {
            $op.val(savedOp);
        }
    }

    // Initialize all existing rows
    $('.cart-pdf-rule-row').each(function () {
        updateRowControls($(this));
    });

    // Field change
    $(document).on('change', '.cart-pdf-field-select', function () {
        var $row = $(this).closest('.cart-pdf-rule-row');
        $row.find('.cart-pdf-operator-select').data('selected', '');
        $row.find('.cart-pdf-value-wrap').data('value', '');
        updateRowControls($row);
    });

    // Add AND Rule
    $(document).on('click', '.cart-pdf-btn-and', function (e) {
        e.preventDefault();
        var nextIdx = new Date().getTime();
        var $newRow = $('<div class="cart-pdf-rule-row" data-index="' + nextIdx + '">' +
            '<select name="cart_pdf_rules[' + nextIdx + '][field]" class="cart-pdf-field-select" style="min-width: 175px; height: 36px; border-radius: 4px; border-color: #8c8f94;">' +
                '<option value="user_role">' + (i18n.userRole || 'User Role') + '</option>' +
                '<option value="login_status">' + (i18n.loginStatus || 'User Login Status') + '</option>' +
                '<option value="cart_total">' + (i18n.cartTotal || ('Cart Subtotal (' + currSymbol + ')')) + '</option>' +
                '<option value="cart_item_count">' + (i18n.cartItemCount || 'Cart Items Count') + '</option>' +
                '<option value="product">' + (i18n.productInCart || 'Product in Cart') + '</option>' +
                '<option value="product_cat">' + (i18n.productCat || 'Product Category') + '</option>' +
                '<option value="coupon">' + (i18n.couponApplied || 'Coupon Applied') + '</option>' +
            '</select>' +
            '<select name="cart_pdf_rules[' + nextIdx + '][operator]" class="cart-pdf-operator-select" style="min-width: 110px; height: 36px; border-radius: 4px; border-color: #8c8f94;"></select>' +
            '<div class="cart-pdf-value-wrap" style="display: inline-block;" data-name="cart_pdf_rules[' + nextIdx + '][value]"></div>' +
            '<button type="button" class="button cart-pdf-btn-and">' + (i18n.and || 'And') + '</button>' +
            '<button type="button" class="cart-pdf-btn-remove" title="' + (i18n.deleteRule || 'Delete rule') + '"><span class="dashicons dashicons-trash" style="font-size: 20px; width: 20px; height: 20px;"></span></button>' +
        '</div>');

        $('#cart-pdf-cl-rules-container').append($newRow);
        updateRowControls($newRow);
    });

    // Remove Rule
    $(document).on('click', '.cart-pdf-btn-remove', function (e) {
        e.preventDefault();
        if ($('.cart-pdf-rule-row').length > 1) {
            $(this).closest('.cart-pdf-rule-row').remove();
        } else {
            // If only 1 row left, reset it
            var $row = $(this).closest('.cart-pdf-rule-row');
            $row.find('.cart-pdf-field-select').val('user_role');
            $row.find('.cart-pdf-operator-select').data('selected', '');
            $row.find('.cart-pdf-value-wrap').data('value', '');
            updateRowControls($row);
        }
    });
});
