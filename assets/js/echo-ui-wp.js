(function (window, document) {
	'use strict';

	var settings = window.echoUiToastrSettings || {};
	var pageContext = settings.context || 'frontend';
	var i18n = settings.i18n || {};
	var TYPES = ['success', 'error', 'warning', 'info', 'loading'];
	var root = null;
	var nativeConfirm = null;
	var confirmed = new WeakSet();
	var smallScreen = window.matchMedia('(max-width: 639px)');
	var darkScheme = window.matchMedia('(prefers-color-scheme: dark)');

	function ready(callback) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', callback);
			return;
		}

		callback();
	}

	function text(key, fallback) {
		return i18n[key] || fallback;
	}

	function el(tag, attributes, children) {
		var node = document.createElement(tag);

		Object.keys(attributes || {}).forEach(function (name) {
			node.setAttribute(name, attributes[name]);
		});
		(children || []).forEach(function (child) {
			node.append(child);
		});

		return node;
	}

	function escapeHtml(value) {
		return String(value).replace(/[&<>"']/g, function (character) {
			return '&#' + character.charCodeAt(0) + ';';
		});
	}

	function httpUrl(value) {
		try {
			var url = new URL(String(value || ''), window.location.href);
			return /^https?:$/.test(url.protocol) ? url.href : '';
		} catch (error) {
			return '';
		}
	}

	/* ---------------------------------------------------------------- Toasts */

	function canShow(toast, isRemote) {
		var context = toast.context || '';
		var isPublic = context === 'frontend' || context === 'public';

		if (pageContext === 'admin') {
			return !isPublic;
		}

		return isPublic || (!isRemote && context !== 'admin');
	}

	// PHP cannot send callbacks, so `action: { label, url }` becomes an Echo action that navigates.
	function prepareAction(action) {
		if (!action || typeof action.onClick === 'function') {
			return action || null;
		}

		var url = action.url ? httpUrl(action.url) : '';

		if (!action.label || !url) {
			return null;
		}

		return {
			label: String(action.label),
			onClick: function () {
				window.location.href = url;
			}
		};
	}

	/*
	 * Toasts from markup, PHP, or a server response are data, not code. Echo UI inserts
	 * `icon` as HTML, and post authors can add data attributes to any element, so only
	 * known fields are kept and the icon is limited to a character or emoji.
	 */
	function fromData(toast) {
		var clean = {};

		['id', 'type', 'title', 'message', 'description', 'position', 'enter', 'exit', 'context'].forEach(function (key) {
			if (typeof toast[key] === 'string' || typeof toast[key] === 'number') {
				clean[key] = String(toast[key]);
			}
		});

		if (toast.duration !== undefined && toast.duration !== null && toast.duration !== '' && isFinite(toast.duration)) {
			clean.duration = Math.max(0, Number(toast.duration));
		}

		if (typeof toast.icon === 'string' && toast.icon && Array.from(toast.icon).length <= 4) {
			clean.icon = '<span class="echo-ui-icon" aria-hidden="true">' + escapeHtml(toast.icon) + '</span>';
		}

		if (typeof toast.accent === 'string' && window.CSS && window.CSS.supports('color', toast.accent)) {
			clean.accent = toast.accent;
		}

		if (toast.action && typeof toast.action === 'object') {
			clean.action = { label: toast.action.label, url: toast.action.url };
		}

		clean.silent = toast.silent === true;

		return clean;
	}

	function basePosition() {
		var mobile = settings.mobilePosition || 'top-center';
		var desktop = (settings.options && settings.options.position) || 'top-right';

		return smallScreen.matches && mobile !== 'same' ? mobile : desktop;
	}

	function applyBasePosition() {
		window.Echo.configure({ position: basePosition() });
	}

	// Takes Echo UI options as they are. Anything that is not our own code goes through fromData() first.
	function show(toast, isRemote) {
		if (!window.Echo || !toast) {
			return null;
		}

		var type = TYPES.indexOf(toast.type) === -1 ? 'info' : toast.type;
		var title = toast.title || toast.message || '';

		if (!title || !canShow(toast, isRemote)) {
			return null;
		}

		var options = Object.assign({}, toast, { action: prepareAction(toast.action) });

		// A toast's own position moves the whole stack, so only honour it where there is room, and undo it afterwards.
		if (smallScreen.matches) {
			delete options.position;
		}
		if (!options.position && root && !root.querySelector('[data-echo-toast]')) {
			applyBasePosition();
		}

		// Browsers block sound until the visitor interacts, and Echo UI would then play it on an unrelated click.
		if (navigator.userActivation && !navigator.userActivation.hasBeenActive) {
			options.silent = true;
		}

		return window.Echo[type](title, options);
	}

	function showData(toast, isRemote) {
		return toast && typeof toast === 'object' ? show(fromData(toast), isRemote) : null;
	}

	window.echoUiToast = function (type, title, options) {
		return show(Object.assign({}, options || {}, {
			type: type,
			title: title
		}));
	};

	/* ------------------------------------------------- Toast markup and input */

	// Echo UI reads its container and toast template from the page when present, which lets us translate them.
	function buildRoot() {
		var existing = document.querySelector('[data-echo-root]');

		if (existing) {
			return existing;
		}

		var closeIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>';
		var clockIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8v5l3 2M4.6 19.4A9 9 0 1 1 19.4 4.6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>';
		var toggle = el('button', { type: 'button', 'class': 'echo-history-toggle', 'data-echo-history-toggle': '', 'aria-expanded': 'false', 'aria-label': text('history', 'Alert history'), hidden: '' });
		var clear = el('button', { type: 'button', 'class': 'echo-history__clear', 'data-echo-history-clear': '' }, [text('clear', 'Clear')]);
		var heading = el('p', { 'class': 'echo-history__title' }, [text('historyTitle', 'Alerts this session')]);

		toggle.innerHTML = clockIcon;

		var node = el('div', { id: 'echo-ui-wrapper', 'class': 'echo-root', 'data-echo-root': '' }, [
			el('div', { 'class': 'echo-stack', 'data-echo-stack': '', 'aria-live': 'polite' }),
			toggle,
			el('div', { 'class': 'echo-history', 'data-echo-history-panel': '', hidden: '' }, [
				el('div', { 'class': 'echo-history__head' }, [heading, clear]),
				el('div', { 'class': 'echo-history__list', 'data-echo-history-list': '' })
			])
		]);

		document.body.append(node);

		if (!document.querySelector('[data-echo-template]')) {
			var template = el('template', { 'data-echo-template': '' });
			var close = el('button', { type: 'button', 'class': 'echo-toast__close', 'data-echo-close': '', 'aria-label': text('dismiss', 'Dismiss notification') });

			close.innerHTML = closeIcon;
			template.content.append(el('div', { 'class': 'echo-toast', 'data-echo-toast': '' }, [
				el('span', { 'class': 'echo-toast__disc', 'data-echo-disc': '' }),
				el('div', { 'class': 'echo-toast__body' }, [
					el('p', { 'class': 'echo-toast__title', 'data-echo-title': '' }),
					el('p', { 'class': 'echo-toast__description', 'data-echo-description': '', hidden: '' }),
					el('button', { type: 'button', 'class': 'echo-toast__action', 'data-echo-action': '', hidden: '' })
				]),
				close,
				el('span', { 'class': 'echo-toast__progress', 'data-echo-progress': '' })
			]));
			document.body.append(template);
		}

		return node;
	}

	function toggleDescription(toast) {
		toast.classList.toggle('echo-toast--expanded');
	}

	// Only descriptions that are actually cut off become expandable (and a keyboard stop).
	function markClampedDescriptions(node) {
		window.requestAnimationFrame(function () {
			var description = node.querySelector('.echo-toast__description');

			if (description && !description.hidden && description.scrollHeight > description.clientHeight + 2) {
				node.classList.add('echo-toast--has-description');
				node.setAttribute('tabindex', '0');
			}
		});
	}

	function bindRoot() {
		new MutationObserver(function (records) {
			records.forEach(function (record) {
				record.addedNodes.forEach(function (node) {
					if (node.nodeType === 1 && node.matches('[data-echo-toast]')) {
						markClampedDescriptions(node);
					}
				});
			});
		}).observe(root, { childList: true, subtree: true });

		// Echo UI pauses timers on mouse hover only. Keyboard users need the same (WCAG 2.2.1).
		[['focusin', 'mouseenter'], ['focusout', 'mouseleave']].forEach(function (pair) {
			root.addEventListener(pair[0], function (event) {
				var toast = event.target.closest('[data-echo-toast]');

				if (toast && !toast.contains(event.relatedTarget)) {
					toast.dispatchEvent(new Event(pair[1]));
				}
			});
		});

		// A scroll that starts on a toast cancels the pointer. Without this the toast stays paused for good.
		root.addEventListener('pointercancel', function () {
			document.dispatchEvent(new Event('pointerup'));
		});

		root.addEventListener('click', function (event) {
			var toast = event.target.closest('.echo-toast--has-description');

			if (toast && !event.target.closest('button')) {
				toggleDescription(toast);
			}
		});

		root.addEventListener('keydown', function (event) {
			if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('.echo-toast--has-description')) {
				event.preventDefault();
				toggleDescription(event.target);
			}
		});
	}

	// Session history survives page loads. Start fresh when the user or the side of the site changes,
	// so admin messages never show up on the public site or after logging out.
	function scopeHistory() {
		try {
			if (settings.historyScope && window.sessionStorage.getItem('echo-ui:scope') !== settings.historyScope) {
				window.sessionStorage.removeItem('echo:history');
				window.sessionStorage.setItem('echo-ui:scope', settings.historyScope);
			}
		} catch (error) {
			return;
		}
	}

	/* ------------------------------------------------------- Server responses */

	function normalizeList(value) {
		if (!value) {
			return [];
		}

		return Array.isArray(value) ? value : [value];
	}

	function processResponse(response, depth) {
		if (!response || typeof response !== 'object') {
			return;
		}

		normalizeList(response.toast).concat(normalizeList(response.toasts)).forEach(function (toast) {
			showData(toast, true);
		});

		if (response.data && depth < 3) {
			processResponse(response.data, depth + 1);
		}
	}

	window.echoUiProcessResponse = function (response) {
		processResponse(response, 0);
	};

	// Third-party APIs must not be able to put messages on this site.
	function isTrustedUrl(value) {
		try {
			var origin = new URL(value, window.location.href).origin;
			return origin === window.location.origin || (settings.trustedOrigins || []).indexOf(origin) !== -1;
		} catch (error) {
			return false;
		}
	}

	// The cheap text check avoids parsing every JSON response a second time.
	function processText(body) {
		if (!/"toasts?"\s*:/.test(body)) {
			return;
		}

		try {
			processResponse(JSON.parse(body), 0);
		} catch (error) {
			return;
		}
	}

	function installFetchInterceptor() {
		if (!window.fetch) {
			return;
		}

		var originalFetch = window.fetch;

		window.fetch = function () {
			return originalFetch.apply(this, arguments).then(function (response) {
				var contentType = response.headers && response.headers.get('content-type');

				if (response.url && !response.bodyUsed && isTrustedUrl(response.url) && /[/+]json/i.test(contentType || '')) {
					response.clone().text().then(processText).catch(function () {});
				}

				return response;
			});
		};
	}

	function installXhrInterceptor() {
		var originalOpen = window.XMLHttpRequest.prototype.open;
		var hooked = new WeakSet();

		window.XMLHttpRequest.prototype.open = function () {
			if (!hooked.has(this)) {
				hooked.add(this);
				this.addEventListener('load', function () {
					if (!isTrustedUrl(this.responseURL)) {
						return;
					}

					// responseText throws for any other responseType.
					if (this.responseType === 'json') {
						processResponse(this.response, 0);
					} else if (this.responseType === '' || this.responseType === 'text') {
						// admin-ajax.php often answers JSON as text/html.
						if (/^\s*[[{]/.test(this.responseText)) {
							processText(this.responseText);
						}
					}
				});
			}

			return originalOpen.apply(this, arguments);
		};
	}

	/* ------------------------------------------------------------ WooCommerce */

	// WooCommerce Cart/Checkout blocks keep their notices in the core/notices data store
	// (contexts like wc/cart, wc/checkout/payments) instead of PHP sessions.
	function installWooBlocksBridge() {
		var wpData = window.wp && window.wp.data;

		if (!settings.wooBlocks || !wpData || !wpData.select('core/notices')) {
			return;
		}

		var baseContexts = ['wc/cart', 'wc/checkout', 'wc/blocks'];
		var seen = new WeakSet();
		var busy = false;

		function contexts() {
			var list = baseContexts.slice();
			var registry = wpData.select('wc/store/store-notices');
			var registered = registry && registry.getRegisteredContainers ? registry.getRegisteredContainers() : [];

			(registered || []).forEach(function (context) {
				if (typeof context === 'string' && list.indexOf(context) === -1) {
					list.push(context);
				}
			});

			return list;
		}

		// Notices can repeat what a shopper typed. DOMParser never runs scripts or loads images; innerHTML would.
		function parse(content) {
			var body = new DOMParser().parseFromString(String(content || ''), 'text/html').body;
			var link = body.querySelector('a[href]');
			var action = null;

			if (link && link.textContent.trim() && httpUrl(link.getAttribute('href'))) {
				action = { label: link.textContent.trim(), url: httpUrl(link.getAttribute('href')) };
				link.remove();
			}

			return { title: body.textContent.replace(/\s+/g, ' ').trim(), action: action };
		}

		function sync() {
			if (busy) {
				return;
			}

			busy = true;

			try {
				var notices = wpData.select('core/notices');
				var dispatch = wpData.dispatch('core/notices');

				contexts().forEach(function (context) {
					(notices.getNotices(context) || []).forEach(function (notice) {
						var parsed = parse(notice.content);

						if (seen.has(notice) || !parsed.title) {
							return;
						}

						seen.add(notice);
						showData({ type: notice.status, title: parsed.title, action: parsed.action, context: 'frontend' }, false);
						dispatch.removeNotice(notice.id, context);
					});
				});
			} finally {
				busy = false;
			}
		}

		wpData.subscribe(sync);
		sync();
	}

	/* --------------------------------------------------------------- Dialogs */

	function dialogOpen() {
		var dialog = document.querySelector('[data-echo-dialog]');
		return !!dialog && !dialog.hidden;
	}

	function whenNoDialog(callback) {
		if (dialogOpen()) {
			window.setTimeout(whenNoDialog, 1500, callback);
			return;
		}

		callback();
	}

	function confirmDialog(options) {
		var given = typeof options === 'string' ? { body: options } : options || {};

		return nativeConfirm(Object.assign({}, settings.dialog || {}, given));
	}

	window.echoUiConfirm = function (options) {
		return nativeConfirm ? confirmDialog(options) : Promise.resolve(window.confirm(typeof options === 'string' ? options : (options && (options.body || options.title)) || ''));
	};

	// Echo UI builds the dialog on first use and has fixed English labels for the later stages.
	function watchDialog() {
		var labels = {
			processing: { eyebrow: text('working', 'Working') },
			success: { eyebrow: text('done', 'Done') },
			error: { eyebrow: text('failed', 'Could not finish'), cancel: text('close', 'Close'), accept: text('retry', 'Retry') }
		};

		function polish(dialog) {
			var stage = dialog.dataset.echoDialogStage;

			Object.keys(labels[stage] || {}).forEach(function (name) {
				dialog.querySelector('[data-echo-dialog-' + name + ']').textContent = labels[stage][name];
			});

			// Pressing Enter by reflex should not be what deletes something.
			if (stage === 'confirm' && dialog.dataset.echoDialogTone === 'danger') {
				var cancel = dialog.querySelector('[data-echo-dialog-cancel]');

				if (!cancel.hidden) {
					cancel.focus();
				}
			}
		}

		var finder = new MutationObserver(function () {
			var dialog = document.querySelector('[data-echo-dialog]');

			if (!dialog) {
				return;
			}

			finder.disconnect();
			applyTheme();
			polish(dialog);
			new MutationObserver(function () {
				polish(dialog);
			}).observe(dialog, { attributes: true, attributeFilter: ['data-echo-dialog-stage'] });
		});

		finder.observe(document.body, { childList: true });
	}

	function confirmOptionsFrom(node) {
		var raw = node.getAttribute('data-echo-confirm') || '';

		if (raw.charAt(0) !== '{') {
			return { body: raw };
		}

		var clean = {};

		try {
			var data = JSON.parse(raw);

			['title', 'eyebrow', 'body', 'action', 'cancel', 'tone'].forEach(function (key) {
				if (typeof data[key] === 'string' && data[key]) {
					clean[key] = data[key];
				}
			});
		} catch (error) {
			return { body: raw };
		}

		return clean;
	}

	// Links, buttons and forms with data-echo-confirm ask first, then do exactly what they would have done.
	function bindConfirmTriggers() {
		document.addEventListener('click', function (event) {
			var node = event.target.closest && event.target.closest('[data-echo-confirm]:not(form)');

			if (!node || confirmed.has(node)) {
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			confirmDialog(confirmOptionsFrom(node)).then(function (accepted) {
				if (!accepted || !node.isConnected) {
					return;
				}

				confirmed.add(node);
				node.click();
				confirmed.delete(node);
			});
		}, true);

		document.addEventListener('submit', function (event) {
			var form = event.target;
			var submitter = event.submitter;

			if (!form.matches || !form.matches('form[data-echo-confirm]') || confirmed.has(form)) {
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			confirmDialog(confirmOptionsFrom(form)).then(function (accepted) {
				if (!accepted || !form.isConnected) {
					return;
				}

				confirmed.add(form);
				try {
					form.requestSubmit(submitter && submitter.isConnected ? submitter : undefined);
				} finally {
					confirmed.delete(form);
				}
			});
		}, true);
	}

	/* ----------------------------------------------------------- Site dialog */

	function alreadySeen(config) {
		var day = 86400000;
		var maxAge = { once: Infinity, month: 30 * day, week: 7 * day }[config.repeat];

		try {
			if (config.repeat === 'session') {
				return window.sessionStorage.getItem(config.key) !== null;
			}

			var at = Number(window.localStorage.getItem(config.key) || 0);
			return !!maxAge && at > 0 && Date.now() - at < maxAge;
		} catch (error) {
			return false;
		}
	}

	function markSeen(config) {
		try {
			(config.repeat === 'session' ? window.sessionStorage : window.localStorage).setItem(config.key, String(Date.now()));
		} catch (error) {
			return;
		}
	}

	// Echo UI only cycles focus between its two buttons, so include the extra link by hand.
	function addDialogLink(link) {
		var dialog = document.querySelector('[data-echo-dialog]');
		var url = link && link.label ? httpUrl(link.url) : '';

		if (!dialog || !url) {
			return function () {};
		}

		var anchor = el('a', { 'class': 'echo-ui-dialog-link', href: url, target: '_blank', rel: 'noopener' }, [link.label]);

		function onKeydown(event) {
			if (event.key !== 'Tab') {
				return;
			}

			var stops = [anchor].concat(Array.prototype.slice.call(dialog.querySelectorAll('.echo-dialog__actions button'))).filter(function (node) {
				return !node.hidden;
			});
			var index = stops.indexOf(document.activeElement);

			event.preventDefault();
			event.stopImmediatePropagation();
			stops[(index + (event.shiftKey ? -1 : 1) + stops.length) % stops.length].focus();
		}

		dialog.querySelector('.echo-dialog__actions').before(anchor);
		window.addEventListener('keydown', onKeydown, true);

		return function () {
			window.removeEventListener('keydown', onKeydown, true);
			anchor.remove();
		};
	}

	function openSiteDialog(config) {
		var answer = confirmDialog({
			eyebrow: config.eyebrow,
			title: config.title,
			body: config.body,
			action: config.accept,
			cancel: config.decline,
			tone: config.tone
		});
		var removeLink = addDialogLink(config.link);

		return answer.then(function (accepted) {
			removeLink();
			return !!accepted;
		});
	}

	window.echoUiSiteDialog = openSiteDialog;

	function scheduleSiteDialog(config) {
		if (!config || alreadySeen(config)) {
			return;
		}

		window.setTimeout(whenNoDialog, Math.max(0, Number(config.delay) || 0) * 1000, function () {
			openSiteDialog(config).then(function (accepted) {
				var leaving = !accepted && config.declineUrl ? httpUrl(config.declineUrl) : '';

				document.dispatchEvent(new CustomEvent('echo-ui-site-dialog', {
					detail: { accepted: accepted, key: config.key }
				}));

				// Someone who is sent away has not agreed, so ask again if they come back.
				if (leaving) {
					window.location.href = leaving;
					return;
				}

				markSeen(config);
			});
		});
	}

	/* ----------------------------------------------------------------- Rules */

	function runRule(rule) {
		var url = rule.url && !rule.preview ? httpUrl(rule.url) : '';

		if (rule.show !== 'dialog') {
			showData({
				type: rule.type,
				title: rule.title,
				description: rule.body,
				action: rule.button && rule.url ? { label: rule.button, url: rule.url } : null,
				context: pageContext
			}, false);
			return Promise.resolve(true);
		}

		return confirmDialog({
			eyebrow: rule.eyebrow,
			title: rule.title,
			body: rule.body,
			action: rule.button || text('ok', 'OK'),
			cancel: rule.cancel,
			tone: rule.tone
		}).then(function (accepted) {
			if (accepted && url) {
				window.location.href = url;
			}

			return !!accepted;
		});
	}

	window.echoUiRunRule = runRule;

	function fireRule(rule) {
		if (rule.busy || alreadySeen(rule)) {
			return;
		}

		if (rule.show !== 'dialog') {
			markSeen(rule);
			runRule(rule);
			return;
		}

		rule.busy = true;
		whenNoDialog(function () {
			// Marked when it opens, so leaving the page without answering still counts.
			markSeen(rule);
			runRule(rule).then(function () {
				rule.busy = false;
			});
		});
	}

	function onIdle(seconds, callback) {
		var events = ['pointermove', 'pointerdown', 'keydown', 'scroll'];
		var timer;

		function restart() {
			window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				events.forEach(function (name) {
					document.removeEventListener(name, restart, true);
				});
				callback();
			}, seconds * 1000);
		}

		events.forEach(function (name) {
			document.addEventListener(name, restart, { capture: true, passive: true });
		});
		restart();
	}

	function onScrolled(percent, callback) {
		function check() {
			var page = document.documentElement;
			var room = page.scrollHeight - window.innerHeight;

			// A page too short to scroll has no "halfway down".
			if (room > 0 && (window.scrollY / room) * 100 >= percent - 0.5) {
				window.removeEventListener('scroll', check);
				callback();
			}
		}

		window.addEventListener('scroll', check, { passive: true });
		check();
	}

	function onExit(callback) {
		document.addEventListener('mouseout', function leave(event) {
			if (!event.relatedTarget && event.clientY <= 0) {
				document.removeEventListener('mouseout', leave);
				callback();
			}
		});
	}

	// Form and shop plugins announce success with their own events, most of them through jQuery.
	function onPluginEvents(nativeNames, jqueryNames, callback) {
		var last = 0;

		function once() {
			// Some plugins send both kinds for a single action.
			if (Date.now() - last > 500) {
				last = Date.now();
				callback();
			}
		}

		nativeNames.forEach(function (name) {
			document.addEventListener(name, once);
		});
		if (window.jQuery) {
			window.jQuery(document).on(jqueryNames, once);
		}
	}

	var triggers = {
		now: function (rule, fire) {
			fire();
		},
		page: function (rule, fire) {
			window.setTimeout(fire, rule.value * 1000);
		},
		scroll: function (rule, fire) {
			onScrolled(rule.value, fire);
		},
		exit: function (rule, fire) {
			onExit(fire);
		},
		idle: function (rule, fire) {
			onIdle(rule.value, fire);
		},
		click: function (rule, fire) {
			document.addEventListener('click', function (event) {
				try {
					if (event.target.closest(rule.target)) {
						fire();
					}
				} catch (error) {
					// The owner typed a selector the browser cannot read.
					return;
				}
			});
		},
		form: function (rule, fire) {
			onPluginEvents(['wpcf7mailsent'], 'wpformsAjaxSubmitSuccess gform_confirmation_loaded fluentform_submission_success submit_success', fire);
		},
		cart: function (rule, fire) {
			onPluginEvents(['wc-blocks_added_to_cart'], 'added_to_cart', fire);
		},
		event: function (rule, fire) {
			document.addEventListener(rule.target, fire);
		}
	};

	function installRules(rules) {
		(rules || []).forEach(function (rule) {
			if (triggers[rule.trigger] && !alreadySeen(rule)) {
				triggers[rule.trigger](rule, function () {
					fireRule(rule);
				});
			}
		});
	}

	/* ------------------------------------------------------------- Appearance */

	function applyTheme() {
		var theme = settings.theme || 'site';
		var value = theme === 'system' ? (darkScheme.matches ? 'dark' : 'light') : theme;

		[root, document.querySelector('[data-echo-dialog]')].forEach(function (node) {
			if (!node) {
				return;
			}

			if (value === 'site') {
				node.removeAttribute('data-echo-theme');
			} else {
				node.setAttribute('data-echo-theme', value);
			}

			node.setAttribute('data-echo-style', settings.style || 'glass');
		});
	}

	ready(function () {
		if (!window.Echo) {
			return;
		}

		scopeHistory();
		root = buildRoot();
		nativeConfirm = window.Echo.confirm;
		window.Echo.confirm = confirmDialog;

		window.Echo.configure(settings.options || {});

		// boot() would drop actions, positions and all but the first success and error, so show toasts ourselves.
		window.Echo.boot([]);
		applyBasePosition();
		smallScreen.addEventListener('change', applyBasePosition);
		darkScheme.addEventListener('change', applyTheme);
		applyTheme();
		bindRoot();
		watchDialog();

		(settings.toasts || []).forEach(function (toast) {
			showData(toast, false);
		});

		if (settings.listen !== false) {
			installFetchInterceptor();
			installXhrInterceptor();
		}

		installWooBlocksBridge();
		bindConfirmTriggers();

		// The settings page previews unsaved colors and styles.
		document.addEventListener('echo-ui-appearance', function (event) {
			settings.theme = event.detail.theme;
			settings.style = event.detail.style;
			applyTheme();
		});

		// Delegated so shortcode buttons added later (popups, AJAX content, tabs) work too.
		document.addEventListener('click', function (event) {
			var button = event.target.closest && event.target.closest('[data-echo-ui-toast]');

			if (!button) {
				return;
			}

			try {
				showData(JSON.parse(button.getAttribute('data-echo-ui-toast') || '{}'), false);
			} catch (error) {
				return;
			}
		});

		scheduleSiteDialog(settings.siteDialog);
		installRules(settings.rules);

		document.dispatchEvent(new CustomEvent('echo-ui-toasts-ready', {
			detail: {
				Echo: window.Echo
			}
		}));
	});
})(window, document);
