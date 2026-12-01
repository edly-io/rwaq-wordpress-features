/**
 * Coupon QR card (includes/orders/coupon-qr.php).
 *
 * Each row of Marketing → Coupons has a QR button carrying the card's data
 * (code, discount, expiry, QR link) as JSON. Clicking it opens a preview of the
 * card; "Download PNG" saves it.
 *
 * The card is the LMS enrollment-code card's markup and CSS. The QR is drawn
 * as an SVG by qrcodegen — the encoder inside the LMS's qrcode.react — with
 * qrcode.react's defaults (low error correction, raised when it fits, no
 * margin), so both systems draw the same QR for the same link. The PNG is made
 * by html-to-image from a copy of the card laid out at full width out of sight,
 * with the bundled Cairo embedded so the image never falls back to a system
 * font.
 *
 * Needs the globals `qrcodegen`, `htmlToImage` and `tutorSsoCouponQr`.
 */
(function () {
	'use strict';

	var config = window.tutorSsoCouponQr || {};
	var i18n = config.i18n || {};
	var identity = config.identity || {};
	var FONT_FAMILY = 'Tutor SSO Cairo';
	var SVG_NS = 'http://www.w3.org/2000/svg';

	// Contact icons, as on the LMS card.
	var ICONS = {
		web: '<svg viewBox="64 64 896 896" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M854.4 800.9c.2-.3.5-.6.7-.9C920.6 722.1 960 621.7 960 512s-39.4-210.1-104.8-288c-.2-.3-.5-.5-.7-.8-1.1-1.3-2.1-2.5-3.2-3.7-.4-.5-.8-.9-1.2-1.4l-4.1-4.7-.1-.1c-1.5-1.7-3.1-3.4-4.6-5.1l-.1-.1c-3.2-3.4-6.4-6.8-9.7-10.1l-.1-.1-4.8-4.8-.3-.3c-1.5-1.5-3-2.9-4.5-4.3-.5-.5-1-1-1.6-1.5-1-1-2-1.9-3-2.8-.3-.3-.7-.6-1-1C736.4 109.2 629.5 64 512 64s-224.4 45.2-304.3 119.2c-.3.3-.7.6-1 1-1 .9-2 1.9-3 2.9-.5.5-1 1-1.6 1.5-1.5 1.4-3 2.9-4.5 4.3l-.3.3-4.8 4.8-.1.1c-3.3 3.3-6.5 6.7-9.7 10.1l-.1.1c-1.6 1.7-3.1 3.4-4.6 5.1l-.1.1c-1.4 1.5-2.8 3.1-4.1 4.7-.4.5-.8.9-1.2 1.4-1.1 1.2-2.1 2.5-3.2 3.7-.2.3-.5.5-.7.8C103.4 301.9 64 402.3 64 512s39.4 210.1 104.8 288c.2.3.5.6.7.9l3.1 3.7c.4.5.8.9 1.2 1.4l4.1 4.7c0 .1.1.1.1.2 1.5 1.7 3 3.4 4.6 5l.1.1c3.2 3.4 6.4 6.8 9.6 10.1l.1.1c1.6 1.6 3.1 3.2 4.7 4.7l.3.3c3.3 3.3 6.7 6.5 10.1 9.6 80.1 74 187 119.2 304.5 119.2s224.4-45.2 304.3-119.2a300 300 0 0010-9.6l.3-.3c1.6-1.6 3.2-3.1 4.7-4.7l.1-.1c3.3-3.3 6.5-6.7 9.6-10.1l.1-.1c1.5-1.7 3.1-3.3 4.6-5 0-.1.1-.1.1-.2 1.4-1.5 2.8-3.1 4.1-4.7.4-.5.8-.9 1.2-1.4a99 99 0 003.3-3.7zm4.1-142.6c-13.8 32.6-32 62.8-54.2 90.2a444.07 444.07 0 00-81.5-55.9c11.6-46.9 18.8-98.4 20.7-152.6H887c-3 40.9-12.6 80.6-28.5 118.3zM887 484H743.5c-1.9-54.2-9.1-105.7-20.7-152.6 29.3-15.6 56.6-34.4 81.5-55.9A373.86 373.86 0 01887 484zM658.3 165.5c39.7 16.8 75.8 40 107.6 69.2a394.72 394.72 0 01-59.4 41.8c-15.7-45-35.8-84.1-59.2-115.4 3.7 1.4 7.4 2.9 11 4.4zm-90.6 700.6c-9.2 7.2-18.4 12.7-27.7 16.4V697a389.1 389.1 0 01115.7 26.2c-8.3 24.6-17.9 47.3-29 67.8-17.4 32.4-37.8 58.3-59 75.1zm59-633.1c11 20.6 20.7 43.3 29 67.8A389.1 389.1 0 01540 327V141.6c9.2 3.7 18.5 9.1 27.7 16.4 21.2 16.7 41.6 42.6 59 75zM540 640.9V540h147.5c-1.6 44.2-7.1 87.1-16.3 127.8l-.3 1.2A445.02 445.02 0 00540 640.9zm0-156.9V383.1c45.8-2.8 89.8-12.5 130.9-28.1l.3 1.2c9.2 40.7 14.7 83.5 16.3 127.8H540zm-56 56v100.9c-45.8 2.8-89.8 12.5-130.9 28.1l-.3-1.2c-9.2-40.7-14.7-83.5-16.3-127.8H484zm-147.5-56c1.6-44.2 7.1-87.1 16.3-127.8l.3-1.2c41.1 15.6 85 25.3 130.9 28.1V484H336.5zM484 697v185.4c-9.2-3.7-18.5-9.1-27.7-16.4-21.2-16.7-41.7-42.7-59.1-75.1-11-20.6-20.7-43.3-29-67.8 37.2-14.6 75.9-23.3 115.8-26.1zm0-370a389.1 389.1 0 01-115.7-26.2c8.3-24.6 17.9-47.3 29-67.8 17.4-32.4 37.8-58.4 59.1-75.1 9.2-7.2 18.4-12.7 27.7-16.4V327zM365.7 165.5c3.7-1.5 7.3-3 11-4.4-23.4 31.3-43.5 70.4-59.2 115.4-21-12-40.9-26-59.4-41.8 31.8-29.2 67.9-52.4 107.6-69.2zM165.5 365.7c13.8-32.6 32-62.8 54.2-90.2 24.9 21.5 52.2 40.3 81.5 55.9-11.6 46.9-18.8 98.4-20.7 152.6H137c3-40.9 12.6-80.6 28.5-118.3zM137 540h143.5c1.9 54.2 9.1 105.7 20.7 152.6a444.07 444.07 0 00-81.5 55.9A373.86 373.86 0 01137 540zm228.7 318.5c-39.7-16.8-75.8-40-107.6-69.2 18.5-15.8 38.4-29.7 59.4-41.8 15.7 45 35.8 84.1 59.2 115.4-3.7-1.4-7.4-2.9-11-4.4zm292.6 0c-3.7 1.5-7.3 3-11 4.4 23.4-31.3 43.5-70.4 59.2-115.4 21 12 40.9 26 59.4 41.8a373.81 373.81 0 01-107.6 69.2z"></path></svg>',
		x: '<svg viewBox="64 64 896 896" width="1em" height="1em" fill="currentColor" aria-hidden="true" fill-rule="evenodd"><path d="M921 912L601.11 445.75l.55.43L890.08 112H793.7L558.74 384 372.15 112H119.37l298.65 435.31-.04-.04L103 912h96.39L460.6 609.38 668.2 912zM333.96 184.73l448.83 654.54H706.4L257.2 184.73z"></path></svg>',
		facebook: '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M14 8V6.5c0-.7.3-1 1-1h2V2h-3c-3 0-4.5 1.8-4.5 4.4V8H7v3.5h2.5V22H14V11.5h2.7L17 8h-3z"></path></svg>',
		instagram: '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"></rect><circle cx="12" cy="12" r="4"></circle><circle cx="17.5" cy="6.5" r="1" fill="currentColor"></circle></svg>',
		youtube: '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M21.6 7.2a2.5 2.5 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4A2.5 2.5 0 0 0 2.4 7.2C2 8.8 2 12 2 12s0 3.2.4 4.8a2.5 2.5 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8c.4-1.6.4-4.8.4-4.8s0-3.2-.4-4.8zM10 15V9l5.2 3L10 15z"></path></svg>'
	};

	/* ---------- Fonts ---------- */

	function fontFace(font, src) {
		return '@font-face{font-family:"' + FONT_FAMILY + '";font-style:normal;font-display:block;font-weight:' +
			font.weight + ';src:url("' + src + '") format("woff2");unicode-range:' + font.range + ';}';
	}

	// Declare the bundled Cairo for the preview.
	function declareFonts() {
		if (document.getElementById('tutor-sso-cqr-fonts')) {
			return;
		}

		var style = document.createElement('style');
		style.id = 'tutor-sso-cqr-fonts';
		style.textContent = (config.fonts || []).map(function (font) {
			return fontFace(font, font.url);
		}).join('\n');
		document.head.appendChild(style);
	}

	function toDataUrl(url) {
		return fetch(url, { credentials: 'same-origin' }).then(function (response) {
			if (!response.ok) {
				throw new Error('HTTP ' + response.status);
			}

			return response.blob();
		}).then(function (blob) {
			return new Promise(function (resolve, reject) {
				var reader = new FileReader();
				reader.onload = function () { resolve(reader.result); };
				reader.onerror = reject;
				reader.readAsDataURL(blob);
			});
		});
	}

	// The same @font-face rules with the files inlined, for the PNG.
	var embeddedFonts = null;

	function fontEmbedCss() {
		if (!embeddedFonts) {
			embeddedFonts = Promise.all((config.fonts || []).map(function (font) {
				return toDataUrl(font.url).then(function (data) {
					return fontFace(font, data);
				});
			})).then(function (rules) {
				return rules.join('\n');
			});

			// Let a failed attempt be retried.
			embeddedFonts.catch(function () { embeddedFonts = null; });
		}

		return embeddedFonts;
	}

	function fontsReady() {
		if (!document.fonts || !document.fonts.load) {
			return Promise.resolve();
		}

		return Promise.all([400, 600, 700, 800].map(function (weight) {
			return document.fonts.load(weight + ' 16px "' + FONT_FAMILY + '"', 'رواق Rwaq');
		})).catch(function () {});
	}

	/* ---------- QR ---------- */

	// The QR as an SVG, drawn as qrcode.react draws it: one path of horizontal
	// runs per row over a white square, viewBox in modules.
	function qrSvg(text) {
		var qr = window.qrcodegen.QrCode.encodeText(text, window.qrcodegen.QrCode.Ecc.LOW);
		var size = qr.size;
		var path = '';

		for (var y = 0; y < size; y++) {
			var start = null;

			for (var x = 0; x <= size; x++) {
				var dark = x < size && qr.getModule(x, y);

				if (dark && null === start) {
					start = x;
				} else if (!dark && null !== start) {
					path += 'M' + start + ' ' + y + 'h' + (x - start) + 'v1H' + start + 'z';
					start = null;
				}
			}
		}

		var svg = document.createElementNS(SVG_NS, 'svg');
		svg.setAttribute('viewBox', '0 0 ' + size + ' ' + size);
		svg.setAttribute('width', '512');
		svg.setAttribute('height', '512');
		svg.setAttribute('role', 'img');
		svg.setAttribute('aria-label', 'QR code');
		svg.setAttribute('data-qr', 'true');

		var bg = document.createElementNS(SVG_NS, 'path');
		bg.setAttribute('fill', '#ffffff');
		bg.setAttribute('d', 'M0,0 h' + size + 'v' + size + 'H0z');
		bg.setAttribute('shape-rendering', 'crispEdges');

		var fg = document.createElementNS(SVG_NS, 'path');
		fg.setAttribute('fill', '#000000');
		fg.setAttribute('d', path);
		fg.setAttribute('shape-rendering', 'crispEdges');

		svg.appendChild(bg);
		svg.appendChild(fg);

		return svg;
	}

	/* ---------- Card ---------- */

	function el(tag, className, text) {
		var node = document.createElement(tag);

		if (className) {
			node.className = className;
		}

		if (undefined !== text) {
			node.textContent = text;
		}

		return node;
	}

	function rtl(text) {
		var span = el('span', '', text);
		span.setAttribute('dir', 'rtl');
		span.setAttribute('lang', 'ar');

		return span;
	}

	function logoTile() {
		var tile = el('div', 'coupon-card__logo-tile');

		if (identity.logo) {
			var img = el('img', 'coupon-card__logo');
			img.alt = '';
			img.src = identity.logo;
			img.addEventListener('error', function () {
				tile.replaceChildren(el('span', 'coupon-card__logo-text', identity.siteName || ''));
			});
			tile.appendChild(img);
		} else {
			tile.appendChild(el('span', 'coupon-card__logo-text', identity.siteName || ''));
		}

		return tile;
	}

	function buildCard(data) {
		var wrap = el('div', 'coupon-wrap');
		var card = el('div', 'coupon-card');
		card.setAttribute('dir', 'ltr');

		// Main panel.
		var main = el('div', 'coupon-card__main');

		var header = el('div', 'coupon-card__header');
		var badge = el('span', 'coupon-card__badge', 'DISCOUNT COUPON · ');
		badge.appendChild(rtl('قسيمة خصم'));
		header.appendChild(logoTile());
		header.appendChild(badge);
		main.appendChild(header);

		var codeBlock = el('div', 'coupon-card__code-block');
		var codeLabel = el('span', 'coupon-card__code-label');
		codeLabel.appendChild(rtl('الرمز'));
		codeLabel.appendChild(document.createTextNode(' · CODE'));
		codeBlock.appendChild(codeLabel);
		codeBlock.appendChild(el('span', 'coupon-card__code', data.code || ''));
		main.appendChild(codeBlock);

		if (data.discount || data.expires) {
			var terms = el('div', 'coupon-card__quiz');

			if (data.discount) {
				var title = el('span', 'coupon-card__quiz-title', data.discount);
				title.setAttribute('dir', 'rtl');
				title.setAttribute('lang', 'ar');
				terms.appendChild(title);
			}

			if (data.expires) {
				var expiry = el('span', 'coupon-card__expiry', 'صالح حتى: ');
				var date = el('bdi', '', data.expires);
				expiry.setAttribute('dir', 'rtl');
				expiry.setAttribute('lang', 'ar');
				expiry.appendChild(date);
				terms.appendChild(expiry);
			}

			main.appendChild(terms);
		}

		var about = el('div', 'coupon-card__identity');
		about.setAttribute('dir', 'rtl');
		about.setAttribute('lang', 'ar');

		if (identity.slogan) {
			about.appendChild(el('span', 'coupon-card__slogan', identity.slogan));
		}

		if (identity.about) {
			about.appendChild(el('span', 'coupon-card__about', identity.about));
		}

		if (identity.contacts && identity.contacts.length) {
			var contacts = el('div', 'coupon-card__contacts');
			contacts.setAttribute('dir', 'ltr');

			identity.contacts.forEach(function (contact) {
				var item = el('span', 'coupon-card__contact');
				item.innerHTML = ICONS[contact.icon] || ''; // Static markup from ICONS only.
				item.appendChild(document.createTextNode(' ' + contact.text));
				contacts.appendChild(item);
			});

			about.appendChild(contacts);
		}

		main.appendChild(about);

		// QR stub.
		var stub = el('div', 'coupon-card__stub');
		var qr = el('div', 'coupon-card__qr');
		qr.appendChild(qrSvg(data.url));
		stub.appendChild(qr);

		var hint = el('span', 'coupon-card__scan-hint');
		hint.appendChild(rtl('امسح الرمز للبدء'));
		hint.appendChild(document.createElement('br'));
		hint.appendChild(document.createTextNode('Scan to start'));
		stub.appendChild(hint);

		card.appendChild(main);
		card.appendChild(el('div', 'coupon-card__divider'));
		card.appendChild(stub);
		wrap.appendChild(card);

		return wrap;
	}

	/* ---------- Long codes ---------- */

	// WooCommerce puts no limit on a code's length. Below this size a code is
	// wrapped onto more lines instead of shrunk further.
	var CODE_MIN_SIZE = 22;

	// Fit the code to its dashed box. A code that fits keeps the design's size;
	// a wider one is scaled down, size and letter spacing together, by measuring
	// the text; one that would need less than CODE_MIN_SIZE wraps at that size,
	// at spaces first.
	function fitCode(card) {
		var code = card.querySelector('.coupon-card__code');

		if (!code || !code.isConnected) {
			return;
		}

		// Back to the stylesheet's size for the current card width.
		code.style.fontSize = '';
		code.style.letterSpacing = '';
		code.style.textIndent = '';
		code.style.whiteSpace = '';
		code.style.overflowWrap = '';

		var style = getComputedStyle(code);
		var size = parseFloat(style.fontSize);
		var spacing = parseFloat(style.letterSpacing) || 0;
		var ratio = size ? spacing / size : 0;

		function apply(next) {
			var gap = Math.round(next * ratio * 10) / 10;
			code.style.fontSize = next + 'px';
			code.style.letterSpacing = gap + 'px';
			// The design offsets the trailing letter space so the code stays centred.
			code.style.textIndent = gap + 'px';
		}

		function fits() {
			return code.scrollWidth <= code.clientWidth + 1;
		}

		if (!code.clientWidth || fits()) {
			return;
		}

		// Text width follows the font size, so one proportional step gets close;
		// the loop takes off what rounding leaves.
		var next = Math.floor(size * code.clientWidth / code.scrollWidth);

		while (next >= CODE_MIN_SIZE) {
			apply(next);

			if (fits()) {
				return;
			}

			next--;
		}

		apply(CODE_MIN_SIZE);
		code.style.textIndent = '0';
		code.style.whiteSpace = 'normal';
		code.style.overflowWrap = 'anywhere';
	}

	/* ---------- PNG ---------- */

	function nextFrame() {
		return new Promise(function (resolve) {
			window.requestAnimationFrame(function () {
				window.requestAnimationFrame(resolve);
			});
		});
	}

	// Inline the logo so the image always carries it. If it cannot be read
	// (e.g. served from another domain without CORS), show the site name.
	function inlineLogo(card) {
		var img = card.querySelector('.coupon-card__logo');

		if (!img) {
			return Promise.resolve();
		}

		return toDataUrl(img.src).then(function (data) {
			img.src = data;

			return img.decode ? img.decode().catch(function () {}) : null;
		}).catch(function () {
			img.parentNode.replaceChildren(el('span', 'coupon-card__logo-text', identity.siteName || ''));
		});
	}

	// File name for a download. Capped so a very long code still gives a
	// usable name.
	function fileName(data, extension) {
		var name = String(data.code || 'card').replace(/[^A-Za-z0-9_-]+/g, '-').slice(0, 60).replace(/-+$/, '');

		return 'coupon-' + (name || 'card') + '.' + extension;
	}

	function save(href, name) {
		var link = document.createElement('a');
		link.href = href;
		link.download = name;
		document.body.appendChild(link);
		link.click();
		link.remove();
	}

	// Lay a copy of the card out at full width, out of sight, with Cairo
	// loaded, the logo inlined and the code fitted, then hand it to `work`.
	// The copy is removed afterwards.
	function withExportCard(data, work) {
		var host = el('div', 'tutor-sso-cqr-export');
		host.setAttribute('aria-hidden', 'true');
		host.appendChild(buildCard(data));
		document.body.appendChild(host);

		var card = host.firstChild;

		return Promise.all([fontsReady(), fontEmbedCss(), inlineLogo(card)])
			.then(function (results) {
				// Fitted here, at the export copy's full width, so the file is
				// the same whatever size the preview was.
				fitCode(card);

				return nextFrame().then(function () {
					return work(card, results[1]);
				});
			})
			.finally(function () {
				host.remove();
			});
	}

	function downloadPng(data) {
		return withExportCard(data, function (card, fontCss) {
			return window.htmlToImage.toPng(card, {
				pixelRatio: 2,
				fontEmbedCSS: fontCss,
				cacheBust: false
			});
		}).then(function (png) {
			save(png, fileName(data, 'png'));
		});
	}

	// The card's own CSS: everything after the marker in coupon-qr.css.
	var cardCss = null;

	function cardStyles() {
		if (!cardCss) {
			cardCss = fetch(config.cssUrl, { credentials: 'same-origin' }).then(function (response) {
				if (!response.ok) {
					throw new Error('HTTP ' + response.status);
				}

				return response.text();
			}).then(function (css) {
				var at = css.indexOf('/* ---- The card');

				if (at < 0) {
					throw new Error('Card styles not found');
				}

				return css.slice(at);
			});

			cardCss.catch(function () { cardCss = null; });
		}

		return cardCss;
	}

	function escapeHtml(text) {
		return String(text).replace(/[&<>"]/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
		});
	}

	// A standalone HTML file of the card, as the LMS offers: fonts, logo and
	// QR all inside it, no script.
	function downloadHtml(data) {
		return cardStyles().then(function (css) {
			return withExportCard(data, function (card, fontCss) {
				var code = card.querySelector('.coupon-card__code');

				// A shrunk code keeps its fitted size, but may wrap in the file
				// so it cannot overflow a narrower window.
				if (code && code.style.fontSize) {
					code.style.whiteSpace = 'normal';
					code.style.overflowWrap = 'anywhere';
				}

				return '<!doctype html>\n<html lang="ar"><head><meta charset="utf-8">' +
					'<meta name="viewport" content="width=device-width, initial-scale=1">' +
					'<title>' + escapeHtml('Coupon ' + data.code) + '</title>\n<style>\n' +
					fontCss + '\n' + css + '\n' +
					'body{margin:0;padding:24px;background:#eef1f7;display:flex;justify-content:center}\n' +
					'</style></head><body>' + card.outerHTML + '</body></html>\n';
			});
		}).then(function (html) {
			var url = URL.createObjectURL(new Blob([html], { type: 'text/html;charset=utf-8' }));
			save(url, fileName(data, 'html'));
			window.setTimeout(function () { URL.revokeObjectURL(url); }, 10000);
		});
	}

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}

		// Older browsers and plain-http admin screens.
		return new Promise(function (resolve, reject) {
			var area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', '');
			area.style.position = 'fixed';
			area.style.left = '-10000px';
			document.body.appendChild(area);
			area.select();

			var ok = false;

			try {
				ok = document.execCommand('copy');
			} catch (e) {}

			area.remove();
			ok ? resolve() : reject(new Error('copy failed'));
		});
	}

	/* ---------- Dialog ---------- */

	var dialog = null;
	var returnFocus = null;

	// Refit the preview's code when the window resizes (the card's layout
	// changes with its width).
	function onResize() {
		if (dialog) {
			fitCode(dialog);
		}
	}

	function close() {
		if (!dialog) {
			return;
		}

		dialog.remove();
		dialog = null;
		document.removeEventListener('keydown', onKey);
		window.removeEventListener('resize', onResize);

		if (returnFocus) {
			returnFocus.focus();
			returnFocus = null;
		}
	}

	function onKey(event) {
		if ('Escape' === event.key) {
			close();
			return;
		}

		// Keep Tab inside the dialog.
		if ('Tab' === event.key && dialog) {
			var focusable = dialog.querySelectorAll('button:not([disabled])');
			var first = focusable[0];
			var last = focusable[focusable.length - 1];

			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		}
	}

	function open(data, opener) {
		close();
		declareFonts();
		returnFocus = opener;

		var overlay = el('div', 'tutor-sso-cqr-overlay');
		var box = el('div', 'tutor-sso-cqr-dialog');
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-labelledby', 'tutor-sso-cqr-title');

		var head = el('div', 'tutor-sso-cqr-dialog__head');
		var title = el('h2', 'tutor-sso-cqr-dialog__title', (i18n.title || 'Coupon card') + ' — ' + data.code);
		title.id = 'tutor-sso-cqr-title';
		// The title is kept to one line; the full code is in its tooltip.
		title.title = data.code;
		var closeButton = el('button', 'tutor-sso-cqr-dialog__close', '×');
		closeButton.type = 'button';
		closeButton.setAttribute('aria-label', i18n.close || 'Close');
		closeButton.addEventListener('click', close);
		head.appendChild(title);
		head.appendChild(closeButton);

		var body = el('div', 'tutor-sso-cqr-dialog__body');
		body.appendChild(buildCard(data));

		// Where the QR goes, as the LMS shows it under its card.
		var opens = el('p', 'tutor-sso-cqr-dialog__opens', (i18n.opens || 'The QR code opens:') + ' ');
		var target = el('a', '', data.url);
		target.href = data.url;
		target.target = '_blank';
		target.rel = 'noopener noreferrer';
		opens.appendChild(target);
		body.appendChild(opens);

		var foot = el('div', 'tutor-sso-cqr-dialog__foot');
		var error = el('p', 'tutor-sso-cqr-dialog__error');
		error.setAttribute('role', 'alert');

		// A footer button that runs `task`, showing "Preparing…" meanwhile.
		function fileButton(label, task) {
			var button = el('button', 'button', label);
			button.type = 'button';
			button.addEventListener('click', function () {
				button.disabled = true;
				button.textContent = i18n.saving || 'Preparing…';
				error.textContent = '';

				task(data).catch(function () {
					error.textContent = i18n.error || 'The file could not be created.';
				}).finally(function () {
					button.disabled = false;
					button.textContent = label;
				});
			});

			return button;
		}

		var dismiss = el('button', 'button-link tutor-sso-cqr-dialog__dismiss', i18n.close || 'Close');
		dismiss.type = 'button';
		dismiss.addEventListener('click', close);

		var copyLabel = i18n.copy || 'Copy Code';
		var copy = el('button', 'button button-primary', copyLabel);
		copy.type = 'button';
		copy.addEventListener('click', function () {
			error.textContent = '';

			copyText(data.code).then(function () {
				copy.textContent = i18n.copied || 'Copied';
				window.setTimeout(function () { copy.textContent = copyLabel; }, 2000);
			}).catch(function () {
				error.textContent = i18n.copyError || 'The code could not be copied.';
			});
		});

		foot.appendChild(error);
		foot.appendChild(dismiss);
		foot.appendChild(fileButton(i18n.downloadHtml || 'Download HTML', downloadHtml));
		foot.appendChild(fileButton(i18n.downloadPng || 'Download Image', downloadPng));
		foot.appendChild(copy);

		box.appendChild(head);
		box.appendChild(body);
		box.appendChild(foot);
		overlay.appendChild(box);

		overlay.addEventListener('click', function (event) {
			if (event.target === overlay) {
				close();
			}
		});

		document.body.appendChild(overlay);
		dialog = overlay;
		document.addEventListener('keydown', onKey);
		window.addEventListener('resize', onResize);
		closeButton.focus();

		// Fit now, and again once Cairo has loaded and changed the text's width.
		fitCode(overlay);
		fontsReady().then(function () {
			if (dialog === overlay) {
				fitCode(overlay);
			}
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest && event.target.closest('.tutor-sso-coupon-qr-open');

		if (!button) {
			return;
		}

		event.preventDefault();

		var data;

		try {
			data = JSON.parse(button.getAttribute('data-coupon') || '{}');
		} catch (e) {
			return;
		}

		if (data && data.code && data.url) {
			open(data, button);
		}
	});
})();
