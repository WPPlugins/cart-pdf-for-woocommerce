<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
class Yeeaddons_Cart_PDF_Woocommerce_Backend {
    function __construct(){
        add_action( 'init', array($this,"cart_block_download") );
        add_action( "yeepdf_enable_status", array($this,"add_settings") );
    }
    function cart_block_download() {
        register_block_type( YEEPDF_BUILDER_WOOCOMMERCE_PATH . 'woocommerce/block' );
        add_action( "woocommerce_after_cart_totals", array($this,"woocommerce_after_cart_totals"));
    }
    function add_settings($enable_order){
        $cart_page_check ="";
        if( is_array($enable_order) && in_array("cart_page",$enable_order)) {
            $cart_page_check = "checked";
        }
        ?>
        <input id="yeepdf_woocommerce_pdf_enable_cart_page" <?php echo esc_html( $cart_page_check ) ?> value="cart_page" type="checkbox" name="enable_order[]"> <label for="yeepdf_woocommerce_pdf_enable_cart_page"><?php esc_attr_e( "Show on Cart Page", "cart-pdf-for-woocommerce") ?></label><br>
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
}
new Yeeaddons_Cart_PDF_Woocommerce_Backend;