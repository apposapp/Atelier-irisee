/**
 * The matching dog bandana offer (AIMP_Klaus): a slim line next to a fabric or a kit. "Add" opens the dog sizes (and
 * paper or PDF when the pattern is also sold as a PDF); the price is the pattern plus the fabric that size needs.
 *
 * Two kinds of places ([data-aimp-klaus]):
 * - data-mode="attach" (customizer summary, kit spotlight): the choice is sent along with the kit
 *   (window.aimpKlaus.choice(el)), and window.aimpKlaus.done(el) after the kit was added;
 * - data-mode="add" (cart, fabric page): "Add to my order" adds it straight away (?wc-ajax=aimp_klaus_add).
 */
(function () {
	'use strict';

	var cfg = window.aimpKlausConfig;
	if (!cfg) {
		window.aimpKlaus = {
			scan: function () {},
			choice: function () {
				return null;
			},
			done: function () {}
		};
		return;
	}
	var t = cfg.i18n;
	var offers = {};

	function esc(text) {
		return String(text == null ? '' : text).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function fmt(text) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(text).replace(/%(\d+\$)?[sd]/g, function (match, position) {
			var value = position ? args[parseInt(position, 10) - 1] : args[i++];
			return value == null ? '' : String(value);
		});
	}

	function money(amount) {
		var c = cfg.currency;
		var fixed = (Math.round(amount * 100) / 100).toFixed(c.decimals);
		var parts = fixed.split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, c.thousand);
		var number = parts.join(c.decimals > 0 ? c.decimal : '');
		switch (c.position) {
			case 'right':
				return number + c.symbol;
			case 'right_space':
				return number + ' ' + c.symbol;
			case 'left_space':
				return c.symbol + ' ' + number;
			default:
				return c.symbol + number;
		}
	}

	function post(action, data) {
		var body = new URLSearchParams();
		Object.keys(data || {}).forEach(function (key) {
			body.append(key, data[key]);
		});
		body.append('aimp_lang', cfg.lang);
		var status = 0;
		return fetch(cfg.endpoint.replace('%%endpoint%%', 'aimp_' + action), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (response) {
				status = response.status;
				return response.json().catch(function () {
					return null;
				});
			})
			.then(function (json) {
				if (!json || !json.success) {
					var error = new Error('aimp');
					error.status = status;
					error.errors = (json && json.data && json.data.errors && json.data.errors.length) ? json.data.errors : [t.error];
					throw error;
				}
				return json.data;
			});
	}

	// The add request; a page from the cache can carry an old security code: get a fresh one and try once more.
	function secure(action, data) {
		data.nonce = cfg.nonce;
		return post(action, data).catch(function (err) {
			if (err.status !== 403) {
				throw err;
			}
			return post('nonces', {}).then(function (fresh) {
				cfg.nonce = fresh.configurator;
				data.nonce = cfg.nonce;
				return post(action, data);
			});
		});
	}

	function offer(fabric, pattern) {
		var key = fabric + ':' + (pattern || 0);
		if (!offers[key]) {
			offers[key] = post('klaus_offer', { fabric: fabric, pattern: pattern || 0 }).catch(function () {
				return null;
			});
		}
		return offers[key];
	}

	// "No thanks": not again for this fabric during the visit.
	function dismissed(fabric) {
		try {
			return window.sessionStorage.getItem('aimpKlausNo' + fabric) === '1';
		} catch (e) {
			return false;
		}
	}

	function dismiss(fabric) {
		try {
			window.sessionStorage.setItem('aimpKlausNo' + fabric, '1');
		} catch (e) {
			// Private mode: only hidden for now.
		}
	}

	function sizeById(data, id) {
		for (var i = 0; i < data.sizes.length; i++) {
			if (data.sizes[i].id === id) {
				return data.sizes[i];
			}
		}
		return data.sizes[0];
	}

	function price(el, size, format) {
		var st = el.aimpKlaus;
		var discount = parseInt(el.getAttribute('data-discount'), 10) || 0;
		var pattern = format === 'digital' && st.data.digital ? st.data.digital : size.pattern;
		return (pattern + size.fabric) * (100 - discount) / 100;
	}

	function lowest(el) {
		var st = el.aimpKlaus;
		var best = null;
		st.data.sizes.forEach(function (size) {
			var amount = price(el, size, 'paper');
			if (st.data.digital) {
				amount = Math.min(amount, price(el, size, 'digital'));
			}
			best = best === null ? amount : Math.min(best, amount);
		});
		return best || 0;
	}

	function refreshCart() {
		if (window.jQuery) {
			window.jQuery(document.body).trigger('wc_fragment_refresh');
		}
		document.body.dispatchEvent(new CustomEvent('wc-blocks_added_to_cart', { bubbles: true, detail: { preserveCartData: false } }));
	}

	function render(el) {
		var st = el.aimpKlaus;
		var data = st.data;
		var fabric = el.getAttribute('data-fabric');
		var attach = el.getAttribute('data-mode') === 'attach';
		if (!data || st.gone || dismissed(fabric)) {
			el.hidden = true;
			el.innerHTML = '';
			return;
		}
		el.hidden = false;
		var picture = cfg.photo || data.pattern.image;
		var face = picture ? '<img class="aimp-klaus-face" src="' + esc(picture) + '" alt="" width="36" height="36" loading="lazy">' : '<span class="aimp-klaus-face aimp-klaus-face--paw" aria-hidden="true">🐾</span>';

		if (st.chosen) {
			el.innerHTML =
				'<div class="aimp-klaus-line is-chosen">' + face +
				'<span class="aimp-klaus-question">' + esc(fmt(t.willAdd, st.chosen.label)) + '</span>' +
				'<span class="aimp-klaus-price">' + esc(fmt(t.plus, money(price(el, sizeById(data, st.chosen.variation), st.chosen.format)))) + '</span>' +
				'<button type="button" class="aimp-klaus-link" data-undo>' + esc(t.undo) + '</button></div>';
			el.querySelector('[data-undo]').addEventListener('click', function () {
				st.chosen = null;
				st.open = true;
				render(el);
			});
			return;
		}

		var html =
			'<div class="aimp-klaus-line">' + face +
			'<span class="aimp-klaus-question">' + esc(t.question) + '</span>' +
			'<span class="aimp-klaus-price">' + esc(fmt(t.plus, money(lowest(el)))) + '</span>' +
			(st.open ? '' : '<button type="button" class="aimp-klaus-link" data-open aria-expanded="false">' + esc(t.add) + '</button>') +
			'</div>';
		if (st.open) {
			var size = sizeById(data, st.size);
			var cm = size.cm > 0 ? fmt(t.cm, size.cm) : '';
			html += '<div class="aimp-klaus-panel">' +
				'<p class="aimp-klaus-contents">' + esc(cm ? fmt(t.contents, data.pattern.name, cm) : data.pattern.name) + '</p>' +
				'<div class="aimp-klaus-sizes" role="group" aria-label="' + esc(t.dogSize) + '"><span class="aimp-klaus-label">' + esc(t.dogSize) + '</span>';
			data.sizes.forEach(function (option) {
				html += '<button type="button" class="aimp-klaus-size" data-size="' + option.id + '" aria-pressed="' + (option.id === size.id ? 'true' : 'false') + '">' + esc(option.label) + '</button>';
			});
			html += '</div>';
			if (data.digital) {
				html += '<div class="aimp-klaus-formats" role="radiogroup">' +
					'<label><input type="radio" name="aimp-klaus-format-' + st.uid + '" value="paper"' + (st.format !== 'digital' ? ' checked' : '') + '> ' + esc(t.paper) + '</label>' +
					'<label><input type="radio" name="aimp-klaus-format-' + st.uid + '" value="digital"' + (st.format === 'digital' ? ' checked' : '') + '> ' + esc(t.pdf) + '</label>' +
					'<small>' + esc(t.pdfNote) + '</small></div>';
			}
			html += '<div class="aimp-klaus-actions">' +
				'<button type="button" class="aimp-button aimp-klaus-go" data-go>' + esc((attach ? t.addKit : t.addOrder) + ' · ' + money(price(el, size, st.format))) + '</button>' +
				'<button type="button" class="aimp-klaus-link" data-no>' + esc(t.noThanks) + '</button></div>' +
				'<div class="aimp-klaus-message" role="status" aria-live="polite"></div></div>';
		}
		el.innerHTML = html;

		var open = el.querySelector('[data-open]');
		if (open) {
			open.addEventListener('click', function () {
				st.open = true;
				render(el);
				var first = el.querySelector('.aimp-klaus-size[aria-pressed="true"]');
				if (first) {
					first.focus();
				}
			});
		}
		el.querySelectorAll('.aimp-klaus-size').forEach(function (button) {
			button.addEventListener('click', function () {
				st.size = parseInt(button.getAttribute('data-size'), 10);
				render(el);
				var again = el.querySelector('.aimp-klaus-size[data-size="' + st.size + '"]');
				if (again) {
					again.focus();
				}
			});
		});
		el.querySelectorAll('.aimp-klaus-formats input').forEach(function (input) {
			input.addEventListener('change', function () {
				st.format = input.value === 'digital' ? 'digital' : 'paper';
				render(el);
			});
		});
		var no = el.querySelector('[data-no]');
		if (no) {
			no.addEventListener('click', function () {
				dismiss(fabric);
				st.chosen = null;
				render(el);
			});
		}
		var go = el.querySelector('[data-go]');
		if (go) {
			go.addEventListener('click', function () {
				var chosen = sizeById(data, st.size);
				var format = data.digital && st.format === 'digital' ? 'digital' : 'paper';
				if (attach) {
					st.chosen = { variation: chosen.id, format: format, label: chosen.label };
					st.open = false;
					render(el);
					return;
				}
				var message = el.querySelector('.aimp-klaus-message');
				go.disabled = true;
				go.textContent = t.adding;
				secure('klaus_add', {
					fabric: fabric,
					variation: chosen.id,
					format: format,
					group: el.getAttribute('data-group') || ''
				})
					.then(function (result) {
						refreshCart();
						// The cart page shows the new lines after a reload.
						if (el.closest('.aimp-cart-items')) {
							window.location.reload();
							return;
						}
						el.innerHTML = '<div class="aimp-klaus-line is-chosen">' + face + '<span class="aimp-klaus-question">' + esc(result.message || t.added) + '</span>' +
							(result.cart_url ? '<a class="aimp-klaus-link" href="' + esc(result.cart_url) + '">' + esc(t.viewCart || '') + '</a>' : '') + '</div>';
						var link = el.querySelector('a.aimp-klaus-link');
						if (link && !link.textContent) {
							link.remove();
						}
					})
					.catch(function (err) {
						go.disabled = false;
						go.textContent = (attach ? t.addKit : t.addOrder) + ' · ' + money(price(el, chosen, format));
						message.innerHTML = '<p class="aimp-klaus-error">' + esc((err.errors || [t.error]).join(' ')) + '</p>';
					});
			});
		}
	}

	var uid = 0;

	function mount(el) {
		if (!el || el.aimpKlaus) {
			return;
		}
		var fabric = parseInt(el.getAttribute('data-fabric'), 10) || 0;
		if (!fabric) {
			return;
		}
		el.aimpKlaus = { data: null, open: false, size: 0, format: 'paper', chosen: null, gone: false, uid: ++uid };
		offer(fabric, el.getAttribute('data-pattern')).then(function (data) {
			if (!data || !data.sizes || !data.sizes.length) {
				el.hidden = true;
				return;
			}
			el.aimpKlaus.data = data;
			el.aimpKlaus.size = data.sizes[0].id;
			render(el);
		});
	}

	function scan(root) {
		(root || document).querySelectorAll('[data-aimp-klaus]').forEach(mount);
	}

	window.aimpKlaus = {
		scan: scan,
		// The bandana chosen in an "attach" place, or null.
		choice: function (el) {
			var st = el && el.aimpKlaus;
			return st && st.chosen && !st.gone ? { variation: st.chosen.variation, format: st.chosen.format } : null;
		},
		// The kit was added (with the bandana when one was chosen): the line goes away.
		done: function (el) {
			var st = el && el.aimpKlaus;
			if (st && st.chosen) {
				st.gone = true;
				render(el);
			}
		}
	};

	function boot() {
		scan(document);
		// Places drawn later (the shop's product panel).
		if (window.MutationObserver) {
			var waiting = false;
			new MutationObserver(function () {
				if (waiting) {
					return;
				}
				waiting = true;
				window.requestAnimationFrame(function () {
					waiting = false;
					scan(document);
				});
			}).observe(document.body, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
