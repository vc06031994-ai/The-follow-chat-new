<?php
/**
 * Plugin Name: Vulture Concepts - Woo Variation Shortcode
 * Description: A shortcode-based variation form using WooCommerce native variation data and cart behaviour.
 * Version: 1.0.6
 * Author: Vulture Concepts
 * Text Domain: vc-wc-variation-shortcode
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) exit;

final class VC_WC_Variation_Shortcode {
    const VERSION = '1.0.6';

    public function __construct() {
        add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
        add_shortcode( 'vulture_wc_variation_form', array( $this, 'render_shortcode' ) );
        add_action( 'wc_ajax_vc_add_variation', array( $this, 'ajax_add_variation' ) );
        add_action( 'wc_ajax_vc_buy_now_variation', array( $this, 'ajax_buy_now_variation' ) );
    }

    public function register_assets() {
        $url = plugin_dir_url( __FILE__ );
        wp_register_style( 'vc-wc-variation-shortcode', $url . 'assets/css/vc-wc-variation-shortcode.css', array(), self::VERSION );
        wp_register_script( 'vc-wc-variation-shortcode', $url . 'assets/js/vc-wc-variation-shortcode.js', array( 'jquery', 'wc-add-to-cart-variation', 'wc-cart-fragments' ), self::VERSION, true );
        wp_localize_script( 'vc-wc-variation-shortcode', 'vcWcVariationData', array(
            'ajaxUrl' => WC_AJAX::get_endpoint( '%%endpoint%%' ),
        ) );
    }

    private function get_product( $atts ) {
        $product_id = ! empty( $atts['product_id'] ) ? absint( $atts['product_id'] ) : 0;
        if ( $product_id ) return wc_get_product( $product_id );
        global $product;
        if ( $product instanceof WC_Product ) return $product;
        $post_id = get_the_ID();
        return $post_id ? wc_get_product( $post_id ) : false;
    }

    private function get_request_data() {
        $product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
        $variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
        $quantity     = isset( $_POST['quantity'] ) ? max( 1, absint( wp_unslash( $_POST['quantity'] ) ) ) : 1;

        $attributes = array();
        foreach ( $_POST as $key => $value ) {
            if ( 0 === strpos( $key, 'attribute_' ) ) {
                $attributes[ wc_clean( wp_unslash( $key ) ) ] = wc_clean( wp_unslash( $value ) );
            }
        }

        return array( $product_id, $variation_id, $quantity, $attributes );
    }

    private function validate_request( $product_id, $variation_id, $quantity, $attributes ) {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return new WP_Error( 'vc_cart_unavailable', __( 'Cart is unavailable.', 'woocommerce' ) );
        }

        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return new WP_Error( 'vc_invalid_product', __( 'This product is no longer available.', 'woocommerce' ) );
        }

        if ( $product->is_type( 'simple' ) ) {
            if ( $variation_id ) {
                return new WP_Error( 'vc_invalid_variation', __( 'Please select valid product options.', 'woocommerce' ) );
            }
            $passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, 0, array() );
            if ( ! $passed || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
                return new WP_Error( 'vc_not_purchasable', __( 'This product cannot be purchased.', 'woocommerce' ) );
            }
            return array( $product, $product );
        }

        if ( ! $product->is_type( 'variable' ) ) {
            return new WP_Error( 'vc_unsupported_product', __( 'This product type is not supported.', 'woocommerce' ) );
        }

        $variation = wc_get_product( $variation_id );
        if ( ! $variation || ! $variation->is_type( 'variation' ) || (int) $variation->get_parent_id() !== (int) $product_id ) {
            return new WP_Error( 'vc_invalid_variation', __( 'Please select valid product options.', 'woocommerce' ) );
        }

        $variation_attributes = $variation->get_variation_attributes();
        foreach ( $variation_attributes as $attribute_key => $attribute_value ) {
            if ( '' !== $attribute_value && ( ! isset( $attributes[ $attribute_key ] ) || $attributes[ $attribute_key ] !== $attribute_value ) ) {
                return new WP_Error( 'vc_invalid_attributes', __( 'Please select valid product options.', 'woocommerce' ) );
            }
        }

        $passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $attributes );
        if ( ! $passed || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
            return new WP_Error( 'vc_not_purchasable', __( 'This variation cannot be purchased.', 'woocommerce' ) );
        }
        return array( $product, $variation );
    }

    private function add_selected_variation( $product_id, $variation_id, $quantity, $attributes ) {
        $validated = $this->validate_request( $product_id, $variation_id, $quantity, $attributes );
        if ( is_wp_error( $validated ) ) return $validated;

        $product = $validated[0];
        $cart_item_key = $product->is_type( 'simple' ) ? WC()->cart->add_to_cart( $product_id, $quantity ) : WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $attributes );
        if ( ! $cart_item_key ) {
            return new WP_Error( 'vc_add_failed', __( 'Unable to add this product to the cart.', 'woocommerce' ) );
        }

        WC()->cart->calculate_totals();
        return $cart_item_key;
    }

    public function ajax_add_variation() {
        list( $product_id, $variation_id, $quantity, $attributes ) = $this->get_request_data();
        $cart_item_key = $this->add_selected_variation( $product_id, $variation_id, $quantity, $attributes );

        if ( is_wp_error( $cart_item_key ) ) {
            wp_send_json_error( array( 'message' => $cart_item_key->get_error_message() ), 400 );
        }

        ob_start();
        woocommerce_mini_cart();
        $mini_cart = ob_get_clean();

        $fragments = apply_filters( 'woocommerce_add_to_cart_fragments', array(
            'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
        ) );

        wp_send_json_success( array(
            'fragments'    => $fragments,
            'cart_hash'    => WC()->cart->get_cart_hash(),
            'cart_url'     => wc_get_cart_url(),
            'checkout_url' => wc_get_checkout_url(),
            'cart_item_key'=> $cart_item_key,
        ) );
    }

    public function ajax_buy_now_variation() {
        list( $product_id, $variation_id, $quantity, $attributes ) = $this->get_request_data();

        // Buy Now must always send exactly one unit of the selected variation.
        $quantity = 1;

        $validated = $this->validate_request( $product_id, $variation_id, $quantity, $attributes );
        if ( is_wp_error( $validated ) ) {
            wp_send_json_error( array( 'message' => $validated->get_error_message() ), 400 );
        }

        $product = $validated[0];

        // Remove existing items belonging to this product so an existing
        // quantity (for example 3) cannot be carried into the Buy Now checkout.
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
            $cart_product_id = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
            if ( $cart_product_id === (int) $product_id ) {
                WC()->cart->remove_cart_item( $cart_item_key );
            }
        }

        $cart_item_key = $product->is_type( 'simple' ) ? WC()->cart->add_to_cart( $product_id, 1 ) : WC()->cart->add_to_cart( $product_id, 1, $variation_id, $attributes );
        if ( ! $cart_item_key ) {
            wp_send_json_error( array( 'message' => __( 'Unable to add this product to the cart.', 'woocommerce' ) ), 400 );
        }

        WC()->cart->calculate_totals();

        // Intentionally no fragments and no added_to_cart event are returned here.
        // This prevents third-party side-cart plugins from opening before checkout.
        wp_send_json_success( array(
            'checkout_url' => wc_get_checkout_url(),
            'cart_item_key'=> $cart_item_key,
        ) );
    }

    public function render_shortcode( $atts ) {
        if ( ! function_exists( 'WC' ) ) return '';

        $atts = shortcode_atts( array(
            'product_id' => 0,
            'show_price' => 'yes',
            'buy_now_text' => 'Buy Now',
            'add_to_cart_text' => 'Add to Cart',
        ), $atts, 'vulture_wc_variation_form' );

        $product = $this->get_product( $atts );
        if ( ! $product || ( ! $product->is_type( 'variable' ) && ! $product->is_type( 'simple' ) ) ) return '';

        wp_enqueue_style( 'vc-wc-variation-shortcode' );
        if ( $product->is_type( 'variable' ) ) wp_enqueue_script( 'wc-add-to-cart-variation' );
        wp_enqueue_script( 'vc-wc-variation-shortcode' );

        $is_variable = $product->is_type( 'variable' );
        $available_variations = $is_variable ? $product->get_available_variations() : array();
        $attributes = $is_variable ? $product->get_variation_attributes() : array();
        $selected_attributes = $is_variable ? $product->get_default_attributes() : array();
        $variations_json = wp_json_encode( $available_variations );
        $variations_attr = function_exists( 'wc_esc_json' ) ? wc_esc_json( $variations_json ) : _wp_specialchars( $variations_json, ENT_QUOTES, 'UTF-8', true );
        $price_html = $product->get_price_html();
        $can_purchase = $product->is_purchasable() && $product->is_in_stock();

        ob_start(); ?>
        <div class="vc-wc-variation-shortcode" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>" data-product-type="<?php echo esc_attr( $is_variable ? 'variable' : 'simple' ); ?>">
            <?php if ( 'yes' === $atts['show_price'] && $price_html ) : ?><div class="vc-wc-variation-price vc-wc-variation-price--base"><?php echo wp_kses_post( $price_html ); ?></div><?php endif; ?>
            <form class="<?php echo $is_variable ? 'variations_form ' : ''; ?>cart vc-wc-variation-form" method="post" enctype="multipart/form-data" data-product_id="<?php echo absint( $product->get_id() ); ?>" data-vc-product-type="<?php echo esc_attr( $is_variable ? 'variable' : 'simple' ); ?>"<?php if ( $is_variable ) : ?> data-product_variations="<?php echo $variations_attr; ?>"<?php endif; ?>>
                <?php if ( $is_variable && empty( $available_variations ) && false !== $available_variations ) : ?>
                    <p class="stock out-of-stock"><?php echo esc_html__( 'This product is currently out of stock and unavailable.', 'woocommerce' ); ?></p>
                <?php else : ?>
                    <?php if ( $is_variable ) : ?>
                        <div class="vc-wc-variation-selects variations" role="group" aria-label="<?php esc_attr_e( 'Product options', 'woocommerce' ); ?>">
                            <?php foreach ( $attributes as $attribute_name => $options ) : ?>
                                <div class="vc-wc-variation-select"><?php wc_dropdown_variation_attribute_options( array(
                                    'options' => $options,
                                    'attribute' => $attribute_name,
                                    'product' => $product,
                                    'selected' => isset( $selected_attributes[ sanitize_title( $attribute_name ) ] ) ? $selected_attributes[ sanitize_title( $attribute_name ) ] : ( isset( $selected_attributes[ $attribute_name ] ) ? $selected_attributes[ $attribute_name ] : '' ),
                                    'show_option_none' => __( ucfirst( wc_attribute_label( $attribute_name ) ), 'woocommerce' ),
                                ) ); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="single_variation_wrap">
                        <?php if ( $is_variable ) : ?><div class="woocommerce-variation single_variation"></div><?php endif; ?>
                        <div class="woocommerce-variation-add-to-cart variations_button vc-wc-variation-actions">
                            <input type="hidden" name="add-to-cart" value="<?php echo absint( $product->get_id() ); ?>" />
                            <input type="hidden" name="product_id" value="<?php echo absint( $product->get_id() ); ?>" />
                            <input type="hidden" name="variation_id" class="variation_id" value="0" />
                            <input type="hidden" name="quantity" value="1" />
                            <button type="button" class="button vc-wc-buy-now-button<?php echo $can_purchase && ! $is_variable ? '' : ' disabled'; ?>"<?php echo $can_purchase && ! $is_variable ? '' : ' disabled="disabled"'; ?>><?php echo esc_html( $atts['buy_now_text'] ); ?></button>
                            <button type="button" class="single_add_to_cart_button button alt<?php echo $can_purchase && ! $is_variable ? '' : ' disabled'; ?>"<?php echo $can_purchase && ! $is_variable ? '' : ' disabled="disabled"'; ?>><?php echo esc_html( $atts['add_to_cart_text'] ); ?></button>
                        </div>
                    </div>
                <?php endif; ?>
            </form>
        </div><?php
        return ob_get_clean();
    }

}
new VC_WC_Variation_Shortcode();
