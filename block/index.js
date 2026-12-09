(function() {
    "use strict";

    var blocks = window.wp.blocks;
    var el = window.wp.element.createElement;
    var Fragment = window.wp.element.Fragment;
    var useState = window.wp.element.useState;
    var useEffect = window.wp.element.useEffect;
    var blockEditor = window.wp.blockEditor;
    var components = window.wp.components;
    var i18n = window.wp.i18n;
    var apiFetch = window.wp.apiFetch;

    var __ = i18n.__;
    var InspectorControls = blockEditor.InspectorControls;
    var useBlockProps = blockEditor.useBlockProps;
    var PanelBody = components.PanelBody;
    var ToggleControl = components.ToggleControl;
    var TextControl = components.TextControl;
    var SelectControl = components.SelectControl;

    var blockIcon = el("svg", {
        viewBox: "0 0 24 24",
        xmlns: "http://www.w3.org/2000/svg",
        "aria-hidden": "true",
        focusable: "false"
    }, el("path", {
        d: "M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm.5 16c0 .3-.2.5-.5.5H5c-.3 0-.5-.2-.5-.5V7h15v12zM9 10H7v2h2v-2zm0 4H7v2h2v-2zm4-4h-2v2h2v-2zm4 0h-2v2h2v-2zm-4 4h-2v2h2v-2zm4 0h-2v2h2v-2z"
    }));

    blocks.registerBlockType("yee-block/yee-pdf", {
        title: __("Cart PDF & Quote Buttons", "cart-pdf-for-woocommerce"),
        icon: blockIcon,
        category: "woocommerce",
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;

            var enableDownload = attributes.enable_download_pdf !== false;
            var downloadTitle  = attributes.yeepdf_title || __("Download quote PDF", "cart-pdf-for-woocommerce");
            var enableQuote    = attributes.enable_request_quote !== false;
            var quoteLabel     = attributes.quote_button_label || __("Request a quote", "cart-pdf-for-woocommerce");
            var templateId     = attributes.yeepdf_template_id || "";

            var templateState = useState([{ value: "", label: __("Default Template", "cart-pdf-for-woocommerce") }]);
            var templateOptions = templateState[0];
            var setTemplateOptions = templateState[1];

            useEffect(function() {
                if (apiFetch) {
                    apiFetch({ path: "/wp/v2/yeepdf" }).then(function(posts) {
                        if (posts && Array.isArray(posts)) {
                            var opts = [{ value: "", label: __("Default Template", "cart-pdf-for-woocommerce") }];
                            posts.forEach(function(p) {
                                opts.push({
                                    value: String(p.id),
                                    label: p.title && p.title.rendered ? p.title.rendered : ("Template #" + p.id)
                                });
                            });
                            setTemplateOptions(opts);
                        }
                    }).catch(function() {
                        // ignore if endpoint not available
                    });
                }
            }, []);

            var blockProps = useBlockProps({
                className: "yeepdf-block-editor-preview",
                style: {
                    display: "flex",
                    gap: "10px",
                    flexWrap: "wrap",
                    margin: "12px 0",
                    padding: "10px",
                    background: "#f8f9fa",
                    border: "1px dashed #c3c4c7",
                    borderRadius: "4px"
                }
            });

            return el(Fragment, null,
                el(InspectorControls, null,
                    // Download PDF Section
                    el(PanelBody, { title: __("Download PDF Button", "cart-pdf-for-woocommerce"), initialOpen: true },
                        el(ToggleControl, {
                            label: __("Enable Download PDF Button", "cart-pdf-for-woocommerce"),
                            checked: enableDownload,
                            onChange: function(val) {
                                setAttributes({ enable_download_pdf: val });
                            }
                        }),
                        enableDownload && el(TextControl, {
                            label: __("Download Button Label", "cart-pdf-for-woocommerce"),
                            value: downloadTitle,
                            onChange: function(val) {
                                setAttributes({ yeepdf_title: val });
                            }
                        }),
                        enableDownload && el(SelectControl, {
                            label: __("PDF Template", "cart-pdf-for-woocommerce"),
                            value: templateId,
                            options: templateOptions,
                            onChange: function(val) {
                                setAttributes({ yeepdf_template_id: val });
                            }
                        })
                    ),
                    // Request a Quote Section
                    el(PanelBody, { title: __("Request a Quote Button", "cart-pdf-for-woocommerce"), initialOpen: true },
                        el(ToggleControl, {
                            label: __("Enable Request a Quote Button", "cart-pdf-for-woocommerce"),
                            checked: enableQuote,
                            onChange: function(val) {
                                setAttributes({ enable_request_quote: val });
                            }
                        }),
                        enableQuote && el(TextControl, {
                            label: __("Quote Button Label", "cart-pdf-for-woocommerce"),
                            value: quoteLabel,
                            onChange: function(val) {
                                setAttributes({ quote_button_label: val });
                            }
                        })
                    )
                ),
                // Editor Visual Preview
                el("div", blockProps,
                    enableDownload && el("button", {
                        type: "button",
                        className: "wc-block-components-button wp-element-button yeepdf-btn-download-pdf",
                        style: { pointerEvents: "none" }
                    }, downloadTitle),
                    enableQuote && el("button", {
                        type: "button",
                        className: "wc-block-components-button wp-element-button yeepdf-btn-request-quote",
                        style: { pointerEvents: "none", background: "#f0f0f1", color: "#1d2327", border: "1px solid #8c8f94" }
                    }, quoteLabel),
                    (!enableDownload && !enableQuote) && el("span", {
                        style: { color: "#646970", fontSize: "12px", fontStyle: "italic" }
                    }, __("Both buttons are currently disabled in block settings.", "cart-pdf-for-woocommerce"))
                )
            );
        },
        save: function() {
            return null; // Dynamic render
        }
    });
})();