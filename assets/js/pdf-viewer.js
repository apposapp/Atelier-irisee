/**
 * The digital pattern viewer (AIMP_Digital): My account → My digital patterns, and the shop's preview.
 *
 * Buttons with data-aimp-pdf (the file's address) and data-watermark (the customer's name and order) open the PDF in
 * a window on the page; data-print prints it straight away. The file is fetched with a header a normal link cannot
 * send, drawn page by page on canvases by PDF.js (assets/pdfjs, loaded only when needed), and every page, also when
 * printed, carries the watermark. There is no file to save: no download button, no text layer, no right-click menu,
 * and Ctrl/Cmd+S and +P use the viewer's own print. Screenshots cannot be blocked on any website.
 */
(function () {
	'use strict';

	var cfg = window.aimpPdfViewer;
	if (!cfg) {
		return;
	}
	var t = cfg.i18n;
	var lib = null;
	var docs = {};
	var current = null;

	function fmt(text) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(text).replace(/%(\d+\$)?[sd]/g, function (match, position) {
			var value = position ? args[parseInt(position, 10) - 1] : args[i++];
			return value == null ? '' : String(value);
		});
	}

	function pdfjs() {
		if (!lib) {
			lib = import(cfg.lib).then(function (module) {
				module.GlobalWorkerOptions.workerSrc = cfg.worker;
				return module;
			});
			lib.catch(function () {
				lib = null;
			});
		}
		return lib;
	}

	// The PDF of a button: fetched once per page visit, never from a cache.
	function load(url) {
		if (!docs[url]) {
			docs[url] = Promise.all([
				pdfjs(),
				fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-AIMP-Viewer': '1' } }).then(function (response) {
					if (!response.ok) {
						throw new Error('aimp-pdf ' + response.status);
					}
					return response.arrayBuffer();
				})
			]).then(function (parts) {
				return parts[0].getDocument({
					data: new Uint8Array(parts[1]),
					standardFontDataUrl: cfg.fonts,
					isEvalSupported: false,
					enableXfa: false
				}).promise;
			});
			docs[url].catch(function () {
				delete docs[url];
			});
		}
		return docs[url];
	}

	// The watermark: the text diagonally across the page, a few times, and once along the bottom.
	function watermark(ctx, width, height, text) {
		ctx.save();
		var size = Math.max(12, Math.round(Math.min(width, height) / 26));
		ctx.font = '600 ' + size + 'px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif';
		ctx.fillStyle = 'rgba(120, 90, 40, 0.16)';
		ctx.textAlign = 'center';
		ctx.textBaseline = 'middle';
		ctx.translate(width / 2, height / 2);
		ctx.rotate(-Math.atan2(height, width));
		var diagonal = Math.sqrt(width * width + height * height);
		var step = size * 7;
		for (var y = -diagonal / 2; y <= diagonal / 2; y += step) {
			ctx.fillText(text, 0, y);
		}
		ctx.restore();
		ctx.save();
		var small = Math.max(9, Math.round(size / 2.4));
		ctx.font = '600 ' + small + 'px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif';
		ctx.fillStyle = 'rgba(80, 60, 30, 0.55)';
		ctx.textAlign = 'center';
		ctx.textBaseline = 'bottom';
		ctx.fillText(text, width / 2, height - small * 0.6);
		ctx.restore();
	}

	// One page on a canvas at a scale, with the watermark.
	function draw(doc, number, scale, text) {
		return doc.getPage(number).then(function (page) {
			var viewport = page.getViewport({ scale: scale });
			var canvas = document.createElement('canvas');
			canvas.width = Math.floor(viewport.width);
			canvas.height = Math.floor(viewport.height);
			var ctx = canvas.getContext('2d');
			return page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () {
				watermark(ctx, canvas.width, canvas.height, text);
				// The page's real size in inches (72 points each), for printing at 100%.
				var base = page.getViewport({ scale: 1 });
				canvas.setAttribute('data-inches', (base.width / 72).toFixed(3) + ',' + (base.height / 72).toFixed(3));
				return canvas;
			});
		});
	}

	function close() {
		if (!current) {
			return;
		}
		var opener = current.opener;
		if (current.observer) {
			current.observer.disconnect();
		}
		current.box.remove();
		document.documentElement.classList.remove('aimp-pdfv-open');
		current = null;
		if (opener && opener.focus) {
			opener.focus();
		}
	}

	function openViewer(button, printNow) {
		close();
		var url = button.getAttribute('data-aimp-pdf');
		var text = button.getAttribute('data-watermark') || '';
		// The document's name ("Dog bandana pattern · Instructions"); the 100% tip only for a pattern (true size).
		var title = button.getAttribute('data-title') || '';
		var trueSize = button.getAttribute('data-scale') === '1';
		var paper = button.getAttribute('data-paper') || '';
		var box = document.createElement('div');
		box.className = 'aimp-pdfv';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-label', title || t.loading);
		box.innerHTML =
			'<div class="aimp-pdfv-bar"><span class="aimp-pdfv-head"><span class="aimp-pdfv-title"></span><span class="aimp-pdfv-status" role="status" aria-live="polite"></span></span>' +
			'<button type="button" class="aimp-pdfv-print" disabled></button><button type="button" class="aimp-pdfv-close"></button></div>' +
			'<p class="aimp-pdfv-tip"></p><div class="aimp-pdfv-pages"></div>';
		var status = box.querySelector('.aimp-pdfv-status');
		var printButton = box.querySelector('.aimp-pdfv-print');
		var closeButton = box.querySelector('.aimp-pdfv-close');
		var pagesBox = box.querySelector('.aimp-pdfv-pages');
		box.querySelector('.aimp-pdfv-title').textContent = title;
		box.querySelector('.aimp-pdfv-title').hidden = !title;
		box.querySelector('.aimp-pdfv-tip').textContent = paper === 'A2' && t.tipA2 ? t.tipA2 : t.tip;
		box.querySelector('.aimp-pdfv-tip').hidden = !trueSize;
		status.textContent = t.loading;
		printButton.textContent = t.print;
		closeButton.textContent = '×';
		closeButton.setAttribute('aria-label', t.close);
		document.body.appendChild(box);
		document.documentElement.classList.add('aimp-pdfv-open');
		current = { box: box, opener: button, url: url, text: text, doc: null, observer: null };
		var mine = current;
		closeButton.addEventListener('click', close);
		closeButton.focus();
		box.addEventListener('contextmenu', function (e) {
			e.preventDefault();
		});
		box.addEventListener('dragstart', function (e) {
			e.preventDefault();
		});

		load(url)
			.then(function (doc) {
				if (current !== mine) {
					return;
				}
				mine.doc = doc;
				status.textContent = fmt(t.page, 1, doc.numPages);
				printButton.disabled = false;
				printButton.addEventListener('click', function () {
					print(mine);
				});
				// Each page gets its place now (right size), and is drawn when it comes into view.
				var width = Math.min(pagesBox.clientWidth || 800, 1000);
				var ratio = Math.min(window.devicePixelRatio || 1, 1.5);
				var holders = [];
				var drawn = {};
				var chain = Promise.resolve();
				function show(number, holder) {
					if (drawn[number]) {
						return;
					}
					drawn[number] = true;
					chain = chain.then(function () {
						if (current !== mine) {
							return null;
						}
						return doc.getPage(number).then(function (page) {
							var base = page.getViewport({ scale: 1 });
							return draw(doc, number, (width / base.width) * ratio, text).then(function (canvas) {
								canvas.style.width = '100%';
								canvas.style.height = 'auto';
								canvas.className = 'aimp-pdfv-canvas';
								holder.innerHTML = '';
								holder.appendChild(canvas);
							});
						});
					});
				}
				for (var n = 1; n <= doc.numPages; n++) {
					var holder = document.createElement('div');
					holder.className = 'aimp-pdfv-page';
					holder.setAttribute('data-page', String(n));
					holder.style.aspectRatio = '0.707';
					pagesBox.appendChild(holder);
					holders.push(holder);
				}
				// The real shape of every page, so the scroll bar is right from the start.
				holders.forEach(function (holder, index) {
					doc.getPage(index + 1).then(function (page) {
						var base = page.getViewport({ scale: 1 });
						holder.style.aspectRatio = base.width + ' / ' + base.height;
					});
				});
				if ('IntersectionObserver' in window) {
					mine.observer = new IntersectionObserver(function (entries) {
						entries.forEach(function (entry) {
							var number = parseInt(entry.target.getAttribute('data-page'), 10);
							if (entry.isIntersecting) {
								show(number, entry.target);
								status.textContent = fmt(t.page, number, doc.numPages);
							}
						});
					}, { root: pagesBox, rootMargin: '600px 0px' });
					holders.forEach(function (holder) {
						mine.observer.observe(holder);
					});
				} else {
					holders.forEach(function (holder, index) {
						show(index + 1, holder);
					});
				}
				if (printNow) {
					print(mine);
				}
			})
			.catch(function () {
				if (current === mine) {
					status.textContent = t.error;
				}
			});
	}

	// Printing: every page drawn again at print quality with the watermark, as pictures at the page's real size.
	function print(viewer) {
		var doc = viewer.doc;
		if (!doc || viewer.printing) {
			return;
		}
		viewer.printing = true;
		var status = viewer.box.querySelector('.aimp-pdfv-status');
		var before = status.textContent;
		status.textContent = t.preparing;
		var old = document.querySelector('.aimp-pdfv-sheet');
		if (old) {
			old.remove();
		}
		var oldSize = document.querySelector('style.aimp-pdfv-page-size');
		if (oldSize) {
			oldSize.remove();
		}
		var sheet = document.createElement('div');
		sheet.className = 'aimp-pdfv-sheet';
		sheet.setAttribute('aria-hidden', 'true');
		var urls = [];
		var size = null;
		var chain = Promise.resolve();
		for (var n = 1; n <= doc.numPages; n++) {
			(function (number) {
				chain = chain.then(function () {
					return doc.getPage(number).then(function (page) {
						var base = page.getViewport({ scale: 1 });
						// About 150 dpi, at most ~16 million pixels a page (the limit of a canvas in Safari).
						var scale = Math.min(150 / 72, Math.sqrt(16000000 / (base.width * base.height)));
						return draw(doc, number, scale, viewer.text).then(function (canvas) {
							return new Promise(function (resolve) {
								canvas.toBlob(function (blob) {
									var inches = canvas.getAttribute('data-inches').split(',');
									size = size || inches;
									var img = document.createElement('img');
									var url = URL.createObjectURL(blob);
									urls.push(url);
									img.src = url;
									img.alt = '';
									img.style.width = inches[0] + 'in';
									img.style.height = inches[1] + 'in';
									sheet.appendChild(img);
									canvas.width = 0;
									canvas.height = 0;
									status.textContent = t.preparing + ' ' + number + '/' + doc.numPages;
									resolve();
								}, 'image/png');
							});
						});
					});
				});
			})(n);
		}
		chain
			.then(function () {
				document.body.appendChild(sheet);
				// The print window's paper: the PDF's own page size (A4, A2, …), so it is preselected where the
				// browser supports it.
				if (size) {
					var pageStyle = document.createElement('style');
					pageStyle.className = 'aimp-pdfv-page-size';
					pageStyle.textContent = '@media print{@page{size:' + size[0] + 'in ' + size[1] + 'in;margin:0}}';
					document.head.appendChild(pageStyle);
				}
				var images = Array.prototype.slice.call(sheet.querySelectorAll('img'));
				return Promise.all(images.map(function (img) {
					return img.decode ? img.decode().catch(function () {}) : Promise.resolve();
				}));
			})
			.then(function () {
				status.textContent = before;
				viewer.printing = false;
				var cleaned = false;
				function clean() {
					if (cleaned) {
						return;
					}
					cleaned = true;
					sheet.remove();
					var pageSize = document.querySelector('style.aimp-pdfv-page-size');
					if (pageSize) {
						pageSize.remove();
					}
					urls.forEach(function (url) {
						URL.revokeObjectURL(url);
					});
					window.removeEventListener('afterprint', clean);
				}
				window.addEventListener('afterprint', clean);
				window.print();
			})
			.catch(function () {
				viewer.printing = false;
				status.textContent = t.error;
			});
	}

	document.addEventListener('click', function (e) {
		var button = e.target.closest ? e.target.closest('[data-aimp-pdf]') : null;
		if (!button) {
			return;
		}
		e.preventDefault();
		openViewer(button, button.hasAttribute('data-print'));
	});

	document.addEventListener('keydown', function (e) {
		if (!current) {
			return;
		}
		if (e.key === 'Escape') {
			close();
			return;
		}
		var key = (e.key || '').toLowerCase();
		if ((e.ctrlKey || e.metaKey) && (key === 'p' || key === 's')) {
			e.preventDefault();
			if (key === 'p') {
				print(current);
			}
		}
		// Keep the keyboard inside the window.
		if (e.key === 'Tab') {
			var focusable = Array.prototype.slice.call(current.box.querySelectorAll('button:not([disabled])'));
			if (focusable.length) {
				var first = focusable[0];
				var last = focusable[focusable.length - 1];
				if (e.shiftKey && document.activeElement === first) {
					e.preventDefault();
					last.focus();
				} else if (!e.shiftKey && document.activeElement === last) {
					e.preventDefault();
					first.focus();
				}
			}
		}
	});
})();
