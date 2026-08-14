<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
class Yeeaddons_Cart_PDF_Woocommerce_Backend {
    function __construct(){
        add_action( "yeepdf_enable_status", array($this,"add_settings") );
        add_action( "woocommerce_after_cart_totals", array($this,"woocommerce_after_cart_totals"));
        add_action( "woocommerce_review_order_after_submit", array($this, "woocommerce_review_order_after_submit"));
    }
    function add_settings($enable_order){
        $cart_page_check ="";
        if( is_array($enable_order) && in_array("cart_page",$enable_order)) {
            $cart_page_check = "checked";
        }
        $checkout_page_check ="";
        if( is_array($enable_order) && in_array("checkout_page",$enable_order)) {
            $checkout_page_check = "checked";
        }
        ?>
        <input id="yeepdf_woocommerce_pdf_enable_cart_page" <?php echo esc_html( $cart_page_check ) ?> value="cart_page" type="checkbox" name="enable_order[]"> <label for="yeepdf_woocommerce_pdf_enable_cart_page"><?php esc_attr_e( "Show on Cart Page", "cart-pdf-for-woocommerce") ?></label><br>
        <input id="yeepdf_woocommerce_pdf_enable_checkout_page" <?php echo esc_html( $checkout_page_check ) ?> value="checkout_page" type="checkbox" name="enable_order[]"> <label for="yeepdf_woocommerce_pdf_enable_checkout_page"><?php esc_attr_e( "Show on Checkout Page (Classic)", "cart-pdf-for-woocommerce") ?></label><br>
        <?php
    }
    function woocommerce_after_cart_totals(){
        global $wpdb;
        $table_name = $wpdb->prefix."vc_pdf_invoices";
        $datas= $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_name} WHERE enable = %d",1), ARRAY_A);
        foreach( $datas as $data){
            if( isset($data["enable_order"])){
                $enable_order = json_decode($data["enable_order"]);
                if(is_array($enable_order) && in_array("cart_page",$enable_order)){
                    $url = add_query_arg(array("pdf_preview"=>"preview","preview"=>1,"id"=>$data["template_id"]),get_home_url());
                    ?>
                    <div class="yeepdf-button-download"><a href="<?php echo esc_url(wp_nonce_url($url,"yeepdf")) ?>" download class="checkout-button button alt wc-forward wp-element-button"><?php echo esc_html($data["label"]) ?></a></div>
                    <?php
                }
            }
        }
    }
    function woocommerce_review_order_after_submit(){
        global $wpdb;
        $table_name = $wpdb->prefix."vc_pdf_invoices";
        $datas= $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_name} WHERE enable = %d",1), ARRAY_A);
        foreach( $datas as $data){
            if( isset($data["enable_order"])){
                $enable_order = json_decode($data["enable_order"]);
                if(is_array($enable_order) && in_array("checkout_page",$enable_order)){
                    $url = add_query_arg(array("pdf_preview"=>"preview","preview"=>1,"id"=>$data["template_id"]),get_home_url());
                    ?>
                    <div class="yeepdf-button-download" style="margin-top: 15px; margin-bottom: 15px;"><a href="<?php echo esc_url(wp_nonce_url($url,"yeepdf")) ?>" download class="button alt wc-forward wp-element-button"><?php echo esc_html($data["label"]) ?></a></div>
                    <?php
                }
            }
        }
    }
}
new Yeeaddons_Cart_PDF_Woocommerce_Backend;