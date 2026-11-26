<?php
/*
Plugin Name: Ova BRW - Tarification par nombre d'adultes
Description: Change le tarif journalier d'un produit de location (Ova BRW) selon le nombre d'adultes de la réservation.
Version: 3.1
Author: Amjad Ben Essafi
Requires Plugins: woocommerce
Text Domain: ova-brw
*/

if (!defined('ABSPATH')) {
    exit;
}

// Valeurs utilisées quand le produit n'a pas ses propres tarifs.
define('OVABRW_ADULTS_DEFAULT_PRICE', 485);
define('OVABRW_ADULTS_OVER_PRICE', 550);
define('OVABRW_ADULTS_LIMIT', 4);

function ovabrw_adults_is_rental($product) {
    return $product && $product->get_type() === 'ovabrw_car_rental';
}

function ovabrw_adults_default_price($product_id) {
    return get_post_meta($product_id, 'ovabrw_price_default', true) ?: OVABRW_ADULTS_DEFAULT_PRICE;
}

function ovabrw_adults_over_price($product_id) {
    return get_post_meta($product_id, 'ovabrw_price_over_4_adults', true) ?: OVABRW_ADULTS_OVER_PRICE;
}

/**
 * Tarif journalier selon le nombre d'adultes.
 */
function ovabrw_adults_rate($product_id, $adults) {
    return ((int) $adults > OVABRW_ADULTS_LIMIT)
        ? ovabrw_adults_over_price($product_id)
        : ovabrw_adults_default_price($product_id);
}

/*
 * Avant le calcul du panier, on remplace le prix du produit par le tarif
 * qui correspond au nombre d'adultes, et on garde l'ancien prix pour le
 * remettre ensuite.
 */
add_action('woocommerce_before_calculate_totals', 'ovabrw_update_price_by_adults', 20, 1);
function ovabrw_update_price_by_adults($cart) {
    if (is_admin() && !defined('DOING_AJAX')) return;

    foreach ($cart->get_cart() as $cart_item) {
        $product_id = $cart_item['product_id'];
        $product = wc_get_product($product_id);
        $adults = $cart_item['ovabrw_adults'] ?? 0;

        if (!ovabrw_adults_is_rental($product)) continue;

        if (!get_post_meta($product_id, '_original_price', true)) {
            update_post_meta($product_id, '_original_price', get_post_meta($product_id, '_price', true));
        }

        $new_price = ovabrw_adults_rate($product_id, $adults);

        update_post_meta($product_id, '_price', $new_price);
        update_post_meta($product_id, '_regular_price', $new_price);
    }
}

add_action('woocommerce_cart_emptied', 'ovabrw_restore_original_prices');
add_action('woocommerce_before_single_product', 'ovabrw_restore_original_prices');
add_action('woocommerce_checkout_order_processed', 'ovabrw_restore_original_prices');

function ovabrw_restore_original_prices() {
    // seulement les produits dont le prix a été remplacé
    $product_ids = get_posts(array(
        'post_type'      => 'product',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => '_original_price',
        'meta_compare'   => 'EXISTS',
    ));

    foreach ($product_ids as $product_id) {
        $original_price = get_post_meta($product_id, '_original_price', true);
        if ($original_price) {
            update_post_meta($product_id, '_price', $original_price);
            update_post_meta($product_id, '_regular_price', $original_price);
        }
    }
}

// Prix affiché sur la fiche produit et dans les listes : toujours le tarif de base.
add_filter('woocommerce_get_price_html', 'ovabrw_display_static_price', 20, 2);
function ovabrw_display_static_price($price, $product) {
    if (ovabrw_adults_is_rental($product)) {
        return wc_price(ovabrw_adults_default_price($product->get_id())) . ' / ' . esc_html__('jour', 'ova-brw');
    }
    return $price;
}

// Une seule réservation du même véhicule dans le panier : la nouvelle remplace l'ancienne.
add_filter('woocommerce_add_to_cart_validation', 'ovabrw_prevent_duplicate_product_in_cart', 10, 5);
function ovabrw_prevent_duplicate_product_in_cart($passed, $product_id, $quantity, $variation_id = '', $variations = array()) {
    if (!WC()->cart) return $passed;

    $product = wc_get_product($product_id);
    if (ovabrw_adults_is_rental($product)) {
        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            if ($cart_item['product_id'] == $product_id) {
                WC()->cart->remove_cart_item($cart_item_key);
            }
        }
    }

    return $passed;
}

add_action('woocommerce_single_product_summary', 'ovabrw_display_adult_pricing_note', 11);
function ovabrw_display_adult_pricing_note() {
    global $product;

    if (!ovabrw_adults_is_rental($product)) return;

    $over_price = wc_price(ovabrw_adults_over_price($product->get_id()));

    echo '<p style="color:#cc0000; font-size:17px; margin-top:5px;">';
    echo wp_kses_post(sprintf(
        /* translators: 1: nombre d'adultes, 2: tarif */
        __('* Si le nombre d\'adultes dépasse %1$d, le tarif est de %2$s / jour', 'ova-brw'),
        OVABRW_ADULTS_LIMIT,
        $over_price
    ));
    echo '</p>';
}

// Champs de tarif dans l'onglet "Général" du produit.
add_action('woocommerce_product_options_general_product_data', 'ovabrw_add_adult_price_fields');
function ovabrw_add_adult_price_fields() {
    global $product_object;

    if (!ovabrw_adults_is_rental($product_object)) return;

    $currency = get_woocommerce_currency_symbol();

    echo '<div class="options_group">';

    woocommerce_wp_text_input(array(
        'id'          => 'ovabrw_price_default',
        'label'       => sprintf('Prix pour 1 à %d adultes (%s)', OVABRW_ADULTS_LIMIT, $currency),
        'desc_tip'    => true,
        'description' => sprintf('Tarif appliqué si le nombre d\'adultes est de %d ou moins.', OVABRW_ADULTS_LIMIT),
        'type'        => 'number',
        'custom_attributes' => array(
            'step' => '0.01',
            'min'  => '0'
        )
    ));

    woocommerce_wp_text_input(array(
        'id'          => 'ovabrw_price_over_4_adults',
        'label'       => sprintf('Prix pour plus de %d adultes (%s)', OVABRW_ADULTS_LIMIT, $currency),
        'desc_tip'    => true,
        'description' => sprintf('Tarif appliqué si le nombre d\'adultes dépasse %d.', OVABRW_ADULTS_LIMIT),
        'type'        => 'number',
        'custom_attributes' => array(
            'step' => '0.01',
            'min'  => '0'
        )
    ));

    echo '</div>';
}

add_action('woocommerce_process_product_meta', 'ovabrw_save_adult_price_fields');
function ovabrw_save_adult_price_fields($post_id) {
    foreach (array('ovabrw_price_default', 'ovabrw_price_over_4_adults') as $field) {
        if (isset($_POST[$field])) {
            update_post_meta($post_id, $field, wc_format_decimal(wp_unslash($_POST[$field])));
        }
    }
}
