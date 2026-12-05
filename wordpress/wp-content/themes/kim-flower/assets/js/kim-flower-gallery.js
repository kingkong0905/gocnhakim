/**
 * Product photo slider. Swiping or scrolling works without this script; the buttons and the counter need it.
 */
(function () {
	'use strict';

	function setup(gallery) {
		var track = gallery.querySelector('[data-kf-gallery-track]');
		var prev = gallery.querySelector('[data-kf-gallery-prev]');
		var next = gallery.querySelector('[data-kf-gallery-next]');
		var current = gallery.querySelector('[data-kf-gallery-current]');
		var total = track ? track.children.length : 0;

		if (!track || !prev || !next || !current || total < 2) {
			return;
		}

		function width() {
			return track.clientWidth || 1;
		}

		function index() {
			return Math.round(track.scrollLeft / width());
		}

		function go(to) {
			var i = Math.max(0, Math.min(total - 1, to));
			track.scrollTo({ left: i * width(), behavior: 'smooth' });
		}

		function update() {
			var i = index();
			current.textContent = String(i + 1);
			prev.disabled = i <= 0;
			next.disabled = i >= total - 1;
		}

		prev.addEventListener('click', function () {
			go(index() - 1);
		});
		next.addEventListener('click', function () {
			go(index() + 1);
		});
		track.addEventListener('scroll', update, { passive: true });
		window.addEventListener('resize', update);
		update();
	}

	document.querySelectorAll('[data-kf-gallery]').forEach(setup);
})();
