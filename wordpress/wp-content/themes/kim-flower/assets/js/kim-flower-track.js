/**
 * Sends a GA4 event when a visitor clicks something tracked: a product or post photo, or a call-to-action button.
 * What was clicked is read from the data-kf-* attributes (see inc/analytics.php).
 *
 * A product photo sends select_item and also a cta_click with cta_type view_product. A button sends one cta_click.
 * A link to a product inside a post's text sends select_item.
 */
(function () {
	'use strict';

	function copy(source) {
		var out = {};
		for (var key in source) {
			if (Object.prototype.hasOwnProperty.call(source, key)) {
				out[key] = source[key];
			}
		}
		return out;
	}

	function itemFor(data) {
		if (data.kfProductId) {
			return { item_id: data.kfProductId, item_name: data.kfProductName || '', item_list_name: data.kfList || '' };
		}
		if (data.kfPostId) {
			return { item_id: data.kfPostId, item_name: data.kfPostTitle || '', item_category: 'post', item_list_name: data.kfList || '' };
		}
		return null;
	}

	document.addEventListener('click', function (event) {
		var target = event.target;
		if (typeof window.gtag !== 'function') {
			return;
		}

		var el = target && target.closest ? target.closest('[data-kf-event]') : null;
		if (el) {
			var data = el.dataset;
			var base = { item_list_name: data.kfList || '', transport_type: 'beacon' };
			var item = itemFor(data);
			if (item) {
				base.items = [item];
			}

			// A Google Ads conversion for Mua ngay, Gọi and Đặt qua Zalo, when a conversion label is set.
			var conversion = window.kfAdsConversion;
			if (conversion && data.kfEvent === 'cta_click' && ['buy', 'call', 'zalo'].indexOf(data.kfCta) !== -1) {
				var conv = { send_to: conversion.send_to, currency: 'VND', transport_type: 'beacon' };
				var value = parseFloat(data.kfValue || '0');
				if (value > 0) {
					conv.value = value;
				}
				window.gtag('event', 'conversion', conv);
			}

			// The main event: select_item for a photo, cta_click for a button.
			var main = copy(base);
			if (data.kfEvent === 'cta_click' && data.kfCta) {
				main.cta_type = data.kfCta;
			}

			// A tel: link (Gọi) opens the phone app at once, which can stop the analytics request before it is sent.
			// The link is followed when the event has been sent, or after half a second at most.
			var href = el.getAttribute('href') || '';
			if (href.indexOf('tel:') === 0) {
				event.preventDefault();
				var followed = false;
				var follow = function () {
					if (!followed) {
						followed = true;
						window.location.href = href;
					}
				};
				main.event_callback = follow;
				main.event_timeout = 500;
				window.gtag('event', data.kfEvent, main);
				setTimeout(follow, 600);
				return;
			}

			window.gtag('event', data.kfEvent, main);

			// A photo that is also a call to action (view_product, view_post) sends a cta_click as well.
			if (data.kfEvent !== 'cta_click' && data.kfCta) {
				var cta = copy(base);
				cta.cta_type = data.kfCta;
				window.gtag('event', 'cta_click', cta);
			}
			return;
		}

		// A link to a product inside the text of a post (or a product description).
		var link = target && target.closest ? target.closest('a[href]') : null;
		if (!link || !link.closest('.kf-entry') || !/\/product\//.test(link.getAttribute('href') || '')) {
			return;
		}
		var list = document.body.classList.contains('single-post') ? 'post_content' : 'product_description';
		var slug = (link.getAttribute('href') || '').replace(/\/+$/, '').split('/').pop();
		window.gtag('event', 'select_item', {
			item_list_name: list,
			transport_type: 'beacon',
			items: [{ item_id: slug, item_name: link.textContent.trim(), item_list_name: list }]
		});
	}, true);
})();
