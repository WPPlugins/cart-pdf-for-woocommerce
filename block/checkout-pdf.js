jQuery(document).ready(function ($) {
    $(document).on('click', '.yeepdf-button-download a', function (e) {
        var $link = $(this);
        var originalHref = $link.attr('href');
        if (!originalHref) return;

        // Collect fields from either classic checkout form or block checkout inputs in the DOM
        var fields = {};
        
        $('input, select, textarea').each(function() {
            var $el = $(this);
            var id = $el.attr('id');
            var name = $el.attr('name');
            
            if (!id && !name) return;
            
            var key = id || name;
            
            // Normalize hyphenated block checkout keys to underscore (e.g., billing-first_name -> billing_first_name)
            var cleanKey = key.replace(/-/g, '_');
            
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

        // Serialize into query parameters
        var formData = $.param(fields);
        var newHref = originalHref;
        if (formData) {
            newHref += (originalHref.indexOf('?') !== -1 ? '&' : '?') + formData;
        }

        // Open in new tab to trigger the PDF download
        window.open(newHref, '_blank');
    });
});
