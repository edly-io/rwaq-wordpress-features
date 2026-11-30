/**
 * Homepage sliders (includes/home/home-page.php).
 *
 * Each [data-home-slider] holds a horizontal scroller ([data-home-track]) and
 * a pair of arrows. The arrows stay hidden while every card fits; otherwise
 * they scroll one card at a time and disable at either end.
 *
 * The page reads right to left, so "next" moves toward the left. Browsers
 * report scrollLeft as 0 at the start of an RTL scroller and negative beyond
 * it; positions are read as a distance from the start to cover both.
 *
 * Vanilla JS, no dependencies.
 */
(function () {
	'use strict';

	function initSlider(slider) {
		var track = slider.querySelector('[data-home-track]');
		var arrows = slider.querySelector('[data-home-arrows]');

		if (!track || !arrows) {
			return;
		}

		var prev = arrows.querySelector('[data-home-prev]');
		var next = arrows.querySelector('[data-home-next]');
		var rtl = getComputedStyle(track).direction === 'rtl';

		// Distance scrolled from the start edge, always >= 0.
		function offset() {
			return Math.abs(track.scrollLeft);
		}

		function step() {
			var card = track.firstElementChild;
			var gap = parseFloat(getComputedStyle(track).columnGap) || 0;

			return card ? card.getBoundingClientRect().width + gap : track.clientWidth;
		}

		function sync() {
			var max = track.scrollWidth - track.clientWidth;

			arrows.hidden = max <= 1;
			prev.disabled = offset() <= 1;
			next.disabled = offset() >= max - 1;
		}

		function move(direction) {
			// direction: 1 = next (further from the start), -1 = previous.
			track.scrollBy({ left: direction * step() * (rtl ? -1 : 1), behavior: 'smooth' });
			// The scroll listener keeps the arrows in step; this catches the end
			// of the smooth scroll should no scroll event follow it.
			window.setTimeout(sync, 450);
		}

		prev.addEventListener('click', function () {
			move(-1);
		});

		next.addEventListener('click', function () {
			move(1);
		});

		track.addEventListener('scroll', sync, { passive: true });
		window.addEventListener('resize', sync);
		window.addEventListener('load', sync);
		sync();
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-home-slider]'), initSlider);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
