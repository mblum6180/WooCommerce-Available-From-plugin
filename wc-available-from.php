<?php
/**
 * Plugin Name: WooCommerce Available From (release date)
 * Description: Make products unpurchasable until a specific date/time; shows a message, big countdown timer, and blocks add-to-cart until then.
 * Author: Matthew Blum
 * Version: 1.2.1
 */

if (!defined('ABSPATH')) exit;

// ---------------------------------------------------------------------------
// Helper functions
// ---------------------------------------------------------------------------

function wcvf_get_available_from_ts($product_id) {
    $raw = get_post_meta($product_id, '_available_from', true);
    if (!$raw) return null;
    $ts = strtotime($raw); // expects "YYYY-MM-DD HH:MM"
    return $ts ?: null;
}

function wcvf_is_before_release($product_id) {
    $ts = wcvf_get_available_from_ts($product_id);
    if (!$ts) return false;
    return current_time('timestamp') < $ts;
}

function wcvf_human_release($product_id) {
    $ts = wcvf_get_available_from_ts($product_id);
    if (!$ts) return '';
    return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts);
}

// ---------------------------------------------------------------------------
// Admin field on simple products (General tab)
// ---------------------------------------------------------------------------

add_action('woocommerce_product_options_general_product_data', function () {
    echo '<div class="options_group">';
    woocommerce_wp_text_input([
        'id'          => '_available_from',
        'label'       => __('Available from (YYYY-MM-DD HH:MM)', 'wcvf'),
        'desc_tip'    => true,
        'description' => __('Until this date/time, the product cannot be purchased. Uses site timezone (Settings → General).', 'wcvf'),
        'placeholder' => '2025-11-08 12:00',
    ]);
    echo '</div>';
});

add_action('woocommerce_admin_process_product_object', function ($product) {
    if (isset($_POST['_available_from'])) {
        $val = sanitize_text_field(wp_unslash($_POST['_available_from']));
        update_post_meta($product->get_id(), '_available_from', $val);
    }
});

// ---------------------------------------------------------------------------
// Admin field on variations
// ---------------------------------------------------------------------------

add_action('woocommerce_variation_options_pricing', function($loop, $variation_data, $variation){
    woocommerce_wp_text_input([
        'id'            => "_available_from[{$variation->ID}]",
        'label'         => __('Available from (YYYY-MM-DD HH:MM)', 'wcvf'),
        'value'         => get_post_meta($variation->ID, '_available_from', true),
        'wrapper_class' => 'form-row form-row-full',
        'placeholder'   => '2025-11-08 12:00',
    ]);
}, 10, 3);

add_action('woocommerce_save_product_variation', function($variation_id, $i){
    if (isset($_POST['_available_from'][$variation_id])) {
        $val = sanitize_text_field(wp_unslash($_POST['_available_from'][$variation_id]));
        update_post_meta($variation_id, '_available_from', $val);
    }
}, 10, 2);

// ---------------------------------------------------------------------------
// Purchasing gates (core logic)
// ---------------------------------------------------------------------------

add_filter('woocommerce_is_purchasable', function($purchasable, $product){
    if (wcvf_is_before_release($product->get_id())) return false;
    return $purchasable;
}, 10, 2);

add_filter('woocommerce_variation_is_purchasable', function($purchasable, $product){
    if (wcvf_is_before_release($product->get_id())) return false;
    return $purchasable;
}, 10, 2);

// Block direct add-to-cart attempts (URLs, AJAX, etc.)
add_filter('woocommerce_add_to_cart_validation', function($valid, $product_id, $quantity, $variation_id = 0){
    $check_id = $variation_id ?: $product_id;
    if (wcvf_is_before_release($check_id)) {
        wc_add_notice(sprintf(__('This item will be available on %s.', 'wcvf'), wcvf_human_release($check_id)), 'error');
        return false;
    }
    return $valid;
}, 10, 4);

// ---------------------------------------------------------------------------
// Catalog / loop button replacement
// ---------------------------------------------------------------------------

add_filter('woocommerce_loop_add_to_cart_link', function($button, $product){
    if (wcvf_is_before_release($product->get_id())) {
        return '<a class="button disabled" aria-disabled="true" href="#">'
            . esc_html(sprintf(__('Available on %s', 'wcvf'), wcvf_human_release($product->get_id())))
            . '</a>';
    }
    return $button;
}, 10, 2);

// ---------------------------------------------------------------------------
// Availability text on single product page
// ---------------------------------------------------------------------------

add_filter('woocommerce_get_availability_text', function($text, $product){
    if (wcvf_is_before_release($product->get_id())) {
        return sprintf(__('Available on %s', 'wcvf'), wcvf_human_release($product->get_id()));
    }
    return $text;
}, 10, 2);

// ---------------------------------------------------------------------------
// Front-end message banner + BIG COUNTDOWN TIMER
// ---------------------------------------------------------------------------

// Inline CSS (adjust to taste)
add_action('wp_head', function(){
    if (!is_product()) return;
    echo '<style>
        .wcvf-note {
            padding: 1em 1.25em;
            border: 1px solid #ddd;
            margin: 0 0 12px;
            display: inline-block;
            text-align: center;
            background: #fafafa;
            width: 100%;
            box-sizing: border-box;
        }
        .wcvf-note strong { display:block; font-size:1.1em; margin-bottom:.3em; }
        .wcvf-timer { display:block; font-size:1.8em; font-weight:700; letter-spacing:0.05em; }
        .wcvf-subtle {opacity:.85; font-size:0.9em;}
    </style>';
});

// Simple products: banner + timer
add_action('woocommerce_single_product_summary', function () {
    global $product;
    if (!$product || $product->is_type('variable')) return;

    $pid = $product->get_id();
    if (!wcvf_is_before_release($pid)) return;

    $release_ts = wcvf_get_available_from_ts($pid);
    $now_ts     = current_time('timestamp');

    echo '<div class="wcvf-note wcvf-release-note">'
        . '<strong>' . esc_html(sprintf(__('Available on %s', 'wcvf'), wcvf_human_release($pid))) . '</strong>'
        . '<span id="wcvf-timer-simple" class="wcvf-timer" aria-live="polite"></span>'
        . '</div>';

    wp_register_script('wcvf-countdown', '', [], null, true);
    wp_enqueue_script('wcvf-countdown');
    wp_add_inline_script('wcvf-countdown', '
        (function(){
            var target   = '.intval($release_ts).';
            var serverNow= '.intval($now_ts).';
            var started  = Date.now()/1000;
            var el = document.getElementById("wcvf-timer-simple");
            if(!el) return;

            function fmt(s){return s<10?("0"+s):(""+s);}
            function tick(){
                var now = serverNow + (Date.now()/1000 - started);
                var diff = Math.max(0, Math.floor(target - now));
                var d = Math.floor(diff/86400);
                var h = Math.floor((diff%86400)/3600);
                var m = Math.floor((diff%3600)/60);
                var s = diff%60;
                el.textContent = (d>0? (d+"d "):"") + fmt(h)+":"+fmt(m)+":"+fmt(s);
                if(diff<=0){ window.location.reload(); }
            }
            tick();
            setInterval(tick, 1000);
        })();
    ');
}, 6);

// Variable products: dynamic banner + timer following selected variation
add_action('wp_enqueue_scripts', function () {
    if (!is_product()) return;

    global $post;
    if (!$post) return;
    $product = wc_get_product($post->ID);
    if (!$product || !$product->is_type('variable')) return;

    $map_dates = [];
    $map_ts    = [];
    foreach ($product->get_children() as $vid) {
        if (wcvf_is_before_release($vid)) {
            $map_dates[$vid] = wcvf_human_release($vid);
            $map_ts[$vid]    = wcvf_get_available_from_ts($vid);
        }
    }

    // Placeholder container
    add_action('woocommerce_before_add_to_cart_form', function () {
        echo '<div id="wcvf-var-note" class="wcvf-note" style="display:none;"></div>';
    }, 5);

    $server_now = current_time('timestamp');

    wp_register_script('wcvf-release-note', '', [], null, true);
    wp_enqueue_script('wcvf-release-note');
    wp_add_inline_script('wcvf-release-note', '
        (function($){
            var mapDates = ' . wp_json_encode($map_dates) . ';
            var mapTs    = ' . wp_json_encode($map_ts) . ';
            var serverNow= ' . intval($server_now) . ';
            var started  = Date.now()/1000;
            var $box = $("#wcvf-var-note");
            var timerId = null;

            function fmt(s){return s<10?("0"+s):(""+s);}
            function startCountdown(target, $el){
                if(timerId){ clearInterval(timerId); timerId=null; }
                function tick(){
                    var now = serverNow + (Date.now()/1000 - started);
                    var diff = Math.max(0, Math.floor(target - now));
                    var d = Math.floor(diff/86400);
                    var h = Math.floor((diff%86400)/3600);
                    var m = Math.floor((diff%3600)/60);
                    var s = diff%60;
                    $el.find(".wcvf-timer").text((d>0? (d+"d "):"") + fmt(h)+":"+fmt(m)+":"+fmt(s));
                    if(diff<=0){ window.location.reload(); }
                }
                tick();
                timerId = setInterval(tick, 1000);
            }

            function showNote(vid){
                if(mapDates[vid]){
                    var html = "<strong>Available on " + mapDates[vid] + "</strong><span class=\\"wcvf-timer\\" aria-live=\\"polite\\"></span>";
                    $box.html(html).show();
                    if(mapTs[vid]) startCountdown(parseInt(mapTs[vid], 10), $box);
                } else {
                    $box.hide().text("");
                    if(timerId){ clearInterval(timerId); timerId=null; }
                }
            }
            $(document).on("found_variation", "form.variations_form", function(e, variation){
                showNote(variation && variation.variation_id);
            });
            $(document).on("reset_data", "form.variations_form", function(){
                showNote(null);
            });
        })(jQuery);
    ');
});

