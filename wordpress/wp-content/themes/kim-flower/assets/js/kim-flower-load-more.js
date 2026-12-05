/**
 * Scroll to load more for the Kim Flower shop and blog.
 *
 * The grid is marked with data-kf-grid, and the sentinel below it with data-kf-sentinel (plus data-kf-next and
 * data-kf-max). When the sentinel nears the viewport, the next page is fetched and its grid items are appended.
 */
(function () {
	'use strict';

	var grid = document.querySelector('[data-kf-grid]');
	var sentinel = document.querySelector('[data-kf-sentinel]');

	if (!grid || !sentinel || !('IntersectionObserver' in window) || !window.fetch || !window.DOMParser) {
		return;
	}

	var loading = false;

	function nextPage() {
		return parseInt(sentinel.getAttribute('data-kf-next'), 10) || 0;
	}

	function lastPage() {
		return parseInt(sentinel.getAttribute('data-kf-max'), 10) || 0;
	}

	function finish() {
		observer.disconnect();
		sentinel.parentNode.removeChild(sentinel);
	}

	function loadMore() {
		var page = nextPage();
		if (loading || !page || page > lastPage()) {
			return;
		}
		loading = true;

		var url = new URL(window.location.href);
		url.searchParams.set('kf_page', String(page));
		url.hash = '';

		fetch(url.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('HTTP ' + response.status);
				}
				return response.text();
			})
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var nextGrid = doc.querySelector('[data-kf-grid]');
				if (nextGrid) {
					Array.prototype.forEach.call(nextGrid.children, function (item) {
						grid.appendChild(document.importNode(item, true));
					});
				}
				sentinel.setAttribute('data-kf-next', String(page + 1));
				if (page + 1 > lastPage()) {
					finish();
				}
			})
			.catch(function () {
				// Leave the sentinel in place. Scrolling down again tries the same page once more.
			})
			.then(function () {
				loading = false;
			});
	}

	var observer = new IntersectionObserver(function (entries) {
		entries.forEach(function (entry) {
			if (entry.isIntersecting) {
				loadMore();
			}
		});
	}, { rootMargin: '400px 0px' });

	observer.observe(sentinel);
})();
