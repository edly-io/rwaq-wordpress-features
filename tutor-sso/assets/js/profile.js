/**
 * Partner / instructor profile behaviour (includes/profile-layout.php).
 *
 *   - "Show all" buttons: every card is already in the HTML, the ones past the
 *     first row carrying `is-hidden`; the button reveals them and goes away.
 *   - "Read more" on a clamped biography: shown only when the text is actually
 *     cut off, it toggles the clamp.
 *
 * Vanilla JS, no dependencies.
 */
(function () {
	'use strict';

	function initMore(button) {
		var section = button.closest('[data-profile-section]');

		if (!section) {
			return;
		}

		button.addEventListener('click', function () {
			var hidden = Array.prototype.slice.call(section.querySelectorAll('.rwaq-profile__cell.is-hidden'));

			hidden.forEach(function (cell) {
				cell.classList.remove('is-hidden');
			});

			// Move focus to the first revealed card, so a keyboard user is not
			// left on a button that is about to disappear.
			var target = hidden[0] && hidden[0].querySelector('a, [tabindex]');
			if (target) {
				target.focus({ preventScroll: true });
			}

			var foot = button.closest('.rwaq-profile__section-foot');
			(foot || button).hidden = true;
		});
	}

	function initReadMore(button) {
		var bio = document.getElementById(button.getAttribute('aria-controls'));

		if (!bio) {
			return;
		}

		var moreLabel = button.textContent;
		var lessLabel = button.getAttribute('data-less') || moreLabel;

		function sync() {
			if (bio.classList.contains('is-expanded')) {
				return;
			}
			// Only offer the toggle when the clamp is hiding something.
			button.hidden = bio.scrollHeight <= bio.clientHeight + 1;
		}

		button.addEventListener('click', function () {
			var expanded = bio.classList.toggle('is-expanded');
			button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
			button.textContent = expanded ? lessLabel : moreLabel;
		});

		sync();
		window.addEventListener('resize', sync);
		// Web fonts change line breaks once they arrive.
		if (document.fonts && document.fonts.ready) {
			document.fonts.ready.then(sync);
		}
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-profile-more]'), initMore);
		Array.prototype.forEach.call(document.querySelectorAll('[data-profile-read-more]'), initReadMore);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
