/**
 * Translation switcher for premium multi-version support.
 */
(function () {
	'use strict';

	document.addEventListener('change', function (e) {
		var select = e.target.closest('.thw-translation-select');
		if (!select) {
			return;
		}

		var lesson = select.closest('.thw-lesson');
		if (!lesson) {
			return;
		}

		var lessonId = lesson.getAttribute('data-lesson-id');
		var translation = select.value;

		if (!window.thwPremium || !lessonId) {
			return;
		}

		fetch(window.thwPremium.restUrl + 'verse?lesson_id=' + lessonId + '&translation=' + encodeURIComponent(translation), {
			headers: { 'X-WP-Nonce': window.thwPremium.nonce }
		})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (!data.text) {
					return;
				}
				var verseEl = lesson.querySelector('.thw-verse-text');
				if (verseEl) {
					verseEl.textContent = data.text;
					verseEl.setAttribute('data-verse', data.text);
				}
				var memEl = lesson.querySelector('.thw-memorization');
				if (memEl) {
					memEl.setAttribute('data-verse', data.text);
					document.dispatchEvent(new CustomEvent('thw:translation-changed', {
						detail: { widget: memEl }
					}));
				}
				var copyrightEl = lesson.querySelector('.thw-copyright');
				if (copyrightEl && data.copyright) {
					copyrightEl.outerHTML = data.copyright;
				}
			});
	});
})();
