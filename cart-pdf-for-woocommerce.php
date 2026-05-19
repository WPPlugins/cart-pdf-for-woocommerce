<?php
/*
Plugin Name: Cart & Quote PDF for WooCommerce + Drag and Drop Template Builder
Description: Generate and download a WooCommerce cart PDF with full product details and pricing.
Author: add-ons.org
Version: 1.0.2
Requires Plugins: woocommerce
Author URI: https://add-ons.org/
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}
define( 'YEEADDONS_CART_PDF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'YEEADDONS_CART_PDF_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
function yeeaddons_cart_pdf_init(){
    include YEEADDONS_CART_PDF_PLUGIN_PATH."backend/index.php";
}
add_action( 'init', "yeepdf_woocommerce_add_cart_block" );
function yeepdf_woocommerce_add_cart_block(){
    register_block_type( YEEADDONS_CART_PDF_PLUGIN_PATH . 'block' );
}
add_action( 'woocommerce_loaded', 'yeeaddons_cart_pdf_init', 10, 1 );
register_activation_hook( __FILE__, "yeeaddons_cart_pdf_init_activation" );
function yeeaddons_cart_pdf_init_activation(){
    global $wpdb;
    $pdf_creator = $wpdb->prefix.'vc_pdf_invoices';
    //install template
    $check = get_option( "yeepdf_woocommerce_cart_setup" );
    if( !$check ){   
        $string = file_get_contents(YEEADDONS_CART_PDF_PLUGIN_PATH."backend/demo.json");
        $datas_templates = explode("\n", $string);
        $id_map_pdf = array();
        foreach( $datas_templates as $datas_template ){
            $settings_datas = explode("|||yeepdf_data|||",$datas_template);
            if(count($settings_datas) > 1){
                $template_content = $settings_datas[1];
                $settings_data = explode(",",$settings_datas[0]);
                foreach ($settings_data as $setting){
                    $main_settings = explode(":",$setting);
                    switch($main_settings[0]){
                        case "type":
                            $type = $main_settings[1];
                        break;
                        case "title":
                            $title = $main_settings[1];
                        break;
                    }
                }
                $my_template = array(
                    'post_title'    => $title,
                    'post_content'  => "",
                    'post_status'   => 'publish',
                    'post_type'     => 'yeepdf'
                );
                $id_template = wp_insert_post( $my_template );
                $id_map_pdf[$type] = $id_template;
                add_post_meta($id_template,"data_email",$template_content);
                update_option( "yeepdf_woocommerce_cart_setup",$id_template );
            }
        }
        //install settings woo
        foreach($id_map_pdf as $type => $template_id){
            if($type == "cart_pdf"){
                $atts_data = array(
                    "enable" => 0,
                    "label" => "Request Quote PDF",
                    "template_id" => $template_id,
                    "name" => "price-list",
                    "enable_order" => json_encode(array("cart_page")),
                    "attachments" => json_encode(array()),
                    "my_account_buttons"=>"never",
                    "my_account_order_status"=>json_encode(array("on-hold","processing_order","completed")),
                    "conditional_logic" => 0
                );
                $wpdb->insert(
                    $pdf_creator,
                    $atts_data
                );
            }
        }
    }
}
add_action( 'plugins_loaded', "yeeaddons_setup_pdf_woo_cart_load_plugin" );
function yeeaddons_setup_pdf_woo_cart_load_plugin(){
    include_once YEEADDONS_CART_PDF_PLUGIN_PATH."yeekit/document.php";
    if ( ! did_action( 'yeepdf_woocommerce/loaded' ) ) {
        add_action( 'admin_notices', "yeeaddons_setup_pdf_woo_cart_load_plugin_fail_load" );
        return;
    } 
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_fail_load() {
    $screen = get_current_screen();
    if ( isset( $screen->parent_file ) && 'plugins.php' === $screen->parent_file && 'update' === $screen->id ) {
        return;
    }
    $plugin = 'pdf-for-woocommerce/pdf-for-woocommerce.php';
    if ( yeeaddons_setup_pdf_woo_cart_load_plugin_is_yeemail_installed() ) {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        $activation_url = wp_nonce_url( 'plugins.php?action=activate&amp;plugin=' . $plugin . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $plugin );
        $message = '<h3>' . esc_html__( 'You\'re not using PDF for WooCommerce yet!', 'cart-pdf-for-woocommerce' ) . '</h3>';
        $message .= '<p>' . esc_html__( 'Activate the PDF for WooCommerce plugin to start using all of PDF Product Vouchers plugin’s features.', 'cart-pdf-for-woocommerce' ) . '</p>';
        $message .= '<p>' . sprintf( '<a href="%s" class="button-primary">%s</a>', $activation_url, esc_html__( 'Activate Now', 'cart-pdf-for-woocommerce' ) ) . '</p>';
    } else {
        if ( ! current_user_can( 'install_plugins' ) ) {
            return;
        }
        $install_url = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=pdf-for-woocommerce' ), 'install-plugin_yeemail' );
        $message = '<h3>' . esc_html__( 'PDF Product Vouchers plugin requires installing the YeeMail plugin', 'cart-pdf-for-woocommerce' ) . '</h3>';
        $message .= '<p>' . esc_html__( 'Install and activate the PDF for WooCommerce to access all the Pro features.', 'cart-pdf-for-woocommerce' ) . '</p>';
        $message .= '<p>' . sprintf( '<a href="%s" class="button-primary">%s</a>', $install_url, esc_html__( 'Install Now', 'cart-pdf-for-woocommerce' ) ) . '</p>';
    }
    yeeaddons_setup_pdf_woo_cart_load_plugin_print_error( $message );
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_print_error( $message ) {
    if ( ! $message ) {
        return;
    }
    // PHPCS - $message should not be escaped
    echo '<div class="error">' . $message . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
function yeeaddons_setup_pdf_woo_cart_load_plugin_is_yeemail_installed() {
    $file_path = 'pdf-for-woocommerce/pdf-for-woocommerce.php';
    $installed_plugins = get_plugins();
    return isset( $installed_plugins[ $file_path ] );
}