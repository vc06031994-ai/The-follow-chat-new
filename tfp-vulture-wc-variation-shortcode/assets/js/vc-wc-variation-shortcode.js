(function ($) {
    'use strict';

    function getVariations($form) {
        var data = $form.data('product_variations');
        if (data && typeof data === 'string') { try { data = JSON.parse(data); } catch (e) { data = []; } }
        return $.isArray(data) ? data : [];
    }
    function getSelectedAttributes($form) {
        var attrs = {};
        $form.find('select[name^="attribute_"]').each(function () { attrs[$(this).attr('name')] = $(this).val() || ''; });
        return attrs;
    }
    function findMatchingVariation($form) {
        var variations = getVariations($form), selected = getSelectedAttributes($form), names = Object.keys(selected);
        if (!names.length || names.some(function (name) { return !selected[name]; })) return false;
        for (var i = 0; i < variations.length; i++) {
            var v = variations[i], matches = true;
            for (var j = 0; j < names.length; j++) {
                var n = names[j], expected = v.attributes && v.attributes[n] !== undefined ? v.attributes[n] : '';
                if (expected && String(expected).toLowerCase() !== String(selected[n]).toLowerCase()) { matches = false; break; }
            }
            if (matches) return v;
        }
        return false;
    }

    function initForm($form) {
        if (!$form.length || $form.data('vcVariationReady')) return;
        $form.data('vcVariationReady', true);
        var $wrapper = $form.closest('.vc-wc-variation-shortcode');
        var isSimple = String($form.data('vc-product-type') || $wrapper.data('product-type') || '') === 'simple';
        var $price = $wrapper.find('.vc-wc-variation-price').first();
        var basePriceHtml = $price.html();
        var $buyNow = $form.find('.vc-wc-buy-now-button');
        var $addButton = $form.find('.single_add_to_cart_button');
        var $variationId = $form.find('input.variation_id');

        if (!isSimple && typeof $form.wc_variation_form === 'function' && !$form.data('wc_variation_form')) $form.wc_variation_form();

        function setButtonsEnabled(enabled) { $addButton.prop('disabled', !enabled).toggleClass('disabled', !enabled); $buyNow.prop('disabled', !enabled).toggleClass('disabled', !enabled); }
        function updatePrice(v) { if ($price.length) $price.html(v && v.price_html ? v.price_html : basePriceHtml); }
        function syncVariation() {
            if (isSimple) { setButtonsEnabled(true); return { variation_id: 0, is_purchasable: true, is_in_stock: true }; }
            var v = findMatchingVariation($form);
            if (v && v.variation_id && v.is_purchasable && v.is_in_stock) { $variationId.val(v.variation_id); updatePrice(v); setButtonsEnabled(true); }
            else { $variationId.val('0'); updatePrice(null); setButtonsEnabled(false); }
            return v;
        }

        if (!isSimple) {
            $form.on('found_variation', function (event, v) { if (v && v.variation_id) { $variationId.val(v.variation_id); updatePrice(v); setButtonsEnabled(!!(v.is_purchasable && v.is_in_stock)); } });
            $form.on('hide_variation reset_data', syncVariation);
            $form.on('change', 'select[name^="attribute_"]', function () { setTimeout(syncVariation, 0); });
        }

        function ajaxRequest(endpoint, triggerSideCart) {
            var v = syncVariation();
            if (!isSimple && (!v || !v.variation_id)) return $.Deferred().reject({ message: 'Please select product options.' }).promise();
            var data = { product_id: String($form.data('product_id') || $wrapper.data('product-id')), quantity: 1, variation_id: isSimple ? 0 : v.variation_id };
            if (!isSimple) $.each(getSelectedAttributes($form), function (key, value) { data[key] = value; });
            var baseAjaxUrl = (window.vcWcVariationData && vcWcVariationData.ajaxUrl) ? vcWcVariationData.ajaxUrl : ((window.wc_add_to_cart_params && wc_add_to_cart_params.wc_ajax_url) ? wc_add_to_cart_params.wc_ajax_url : '/?wc-ajax=%%endpoint%%');
            var ajaxUrl = baseAjaxUrl.toString().replace('%%endpoint%%', endpoint);
            $wrapper.addClass('vc-wc-is-loading');
            $addButton.add($buyNow).prop('disabled', true);
            return $.ajax({ type: 'POST', url: ajaxUrl, data: data, dataType: 'json' }).done(function (response) {
                if (!response || !response.success) return;
                var payload = response.data || {};
                if (payload.fragments) $.each(payload.fragments, function (key, value) { $(key).replaceWith(value); });
                if (triggerSideCart) $(document.body).trigger('added_to_cart', [payload.fragments || {}, payload.cart_hash || '', $addButton]);
            }).always(function () { $wrapper.removeClass('vc-wc-is-loading'); syncVariation(); });
        }

        $addButton.on('click', function (e) { e.preventDefault(); e.stopPropagation(); ajaxRequest('vc_add_variation', true); return false; });
        $buyNow.on('click', function (e) { e.preventDefault(); e.stopPropagation(); ajaxRequest('vc_buy_now_variation', false).done(function (response) { var payload = response && response.data ? response.data : {}; window.location.assign(payload.checkout_url || '/checkout/'); }); return false; });
        $form.on('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); return false; });
        setTimeout(syncVariation, 50);
    }
    function initAll(context) { $(context).find('form.vc-wc-variation-form').addBack('form.vc-wc-variation-form').each(function () { initForm($(this)); }); }
    $(function () { initAll(document); });
    $(document).on('vc_wc_variation_form_ready', function (event, context) { initAll(context || document); });
})(jQuery);
