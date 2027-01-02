(function (window, document) {
	'use strict';

	var data = window.echoUiAdmin;
	var root = document.querySelector('.echo-ui-nc');

	if (!data || !root) {
		return;
	}

	var i18n = data.i18n;
	var TYPES = data.types;
	var LISTS = ['history_types', 'sound_types'];
	var form = root.querySelector('form');
	var optionName = 'echo_ui_toasts_options';
	var saved = normalize(data.saved);
	var s = clone(saved);
	var ptype = 'success';
	var ctx = 'frontend';
	var vis = [];
	var queue = [];
	var audio;
	var submitting = false;

	function $(q) {
		return root.querySelector(q);
	}

	function $$(q) {
		return Array.prototype.slice.call(root.querySelectorAll(q));
	}

	function clone(value) {
		return JSON.parse(JSON.stringify(value));
	}

	// Keep history types in canonical order so dirty checks are order-independent.
	function normalize(state) {
		var next = clone(state);
		LISTS.forEach(function (key) {
			next[key] = TYPES.filter(function (type) {
				return (next[key] || []).indexOf(type) !== -1;
			});
		});
		return next;
	}

	// Minimal sprintf for translated strings: supports %s, %d and %1$d style placeholders.
	function fmt(str) {
		var args = arguments;
		var index = 0;

		return String(str).replace(/%(\d+\$)?[sd]/g, function (match, position) {
			index++;
			return args[position ? parseInt(position, 10) : index];
		});
	}

	function el(tag, className, text) {
		var node = document.createElement(tag);

		if (className) {
			node.className = className;
		}

		if (text !== undefined) {
			node.textContent = text;
		}

		return node;
	}

	function pill(label, value) {
		var node = el('span', 'nc-pill');

		if (label) {
			node.appendChild(document.createTextNode(label + ' '));
		}

		node.appendChild(el('b', '', value));
		return node;
	}

	function render() {
		$$('[data-k]').forEach(function (input) {
			var value = s[input.dataset.k];

			if (input.type === 'checkbox') {
				input.checked = !!value;
			} else if (input.type === 'radio') {
				input.checked = input.value === value;
			} else if (input !== document.activeElement || input.type === 'range' || input.type === 'color') {
				input.value = value;
			}
		});

		$$('#nc-pos button').forEach(function (button) {
			button.setAttribute('aria-pressed', String(button.dataset.p === s.position));
		});
		$$('[data-list]').forEach(function (button) {
			button.setAttribute('aria-pressed', String(s[button.dataset.list].indexOf(button.dataset.type) !== -1));
		});
		$$('[data-pt]').forEach(function (button) {
			button.setAttribute('aria-pressed', String(button.dataset.pt === ptype));
		});
		$$('[data-cx]').forEach(function (button) {
			button.setAttribute('aria-pressed', String(button.dataset.cx === ctx));
		});

		TYPES.forEach(function (type) {
			var hint = $('[data-h="duration_' + type + '"]');
			var ms = +s['duration_' + type];

			if (!hint) {
				return;
			}

			hint.textContent = ms === 0 ? i18n.staysOpen : fmt(i18n.seconds, (ms / 1000).toFixed(ms % 1000 ? 1 : 0));
			hint.classList.toggle('on', ms === 0);
		});

		$('#nc-volv').textContent = '· ' + (+s.sound_volume).toFixed(2);
		setOff('#nc-volwrap', !s.sound_enabled);
		setOff('#nc-hwrap', !s.history_enabled);
		setOff('#nc-sitewrap', !s.site_dialog);
		$('#nc-idswrap').hidden = s.site_dialog_place !== 'selected';
		$('#nc-tc').dataset.echoPosition = s.position;
		renderAppearance();

		var sum = $('#nc-sum');
		sum.textContent = '';
		sum.appendChild(pill(i18n.admin, s.enable_admin ? i18n.on : i18n.off));
		sum.appendChild(pill(i18n.frontend, s.enable_frontend ? i18n.on : i18n.off));
		sum.appendChild(pill('', i18n.positions[s.position] || s.position));
		sum.appendChild(pill(i18n.stack, String(s.max)));

		$('#nc-code').textContent = JSON.stringify({
			toast: { type: ptype, title: MSG()[ptype][0], context: ctx }
		}, null, 2);

		// Chips are not form controls, so mirror them into hidden inputs for options.php.
		$$('[data-list-inputs]').forEach(function (holder) {
			var key = holder.dataset.listInputs;

			holder.textContent = '';
			s[key].forEach(function (type) {
				var input = document.createElement('input');
				input.type = 'hidden';
				input.name = optionName + '[' + key + '][]';
				input.value = type;
				holder.appendChild(input);
			});
		});

		document.body.classList.remove('echo-ui-theme-auto', 'echo-ui-theme-dark', 'echo-ui-theme-light');
		document.body.classList.add('echo-ui-theme-' + s.settings_theme);

		var dirty = isDirty();
		$('#nc-savebar').classList.toggle('dirty', dirty);
		$('#nc-save').disabled = !dirty;
		$('#nc-stxt').textContent = dirty ? i18n.unsaved : i18n.allSaved;
		renderQueue();
	}

	// Dimmed fields must also be out of reach for the keyboard. Inert fields are still submitted.
	function setOff(selector, off) {
		$(selector).classList.toggle('off', off);
		$(selector).inert = off;
	}

	// Set on the page root so the stage, real toasts, and dialog previews all follow the unsaved settings.
	function renderAppearance() {
		var style = document.documentElement.style;
		var theme = s.toast_theme;
		var stage = $('#nc-tc');

		TYPES.forEach(function (type) {
			style.setProperty('--echo-' + type, s['color_' + type]);
		});
		style.setProperty('--echo-width', s.toast_width + 'px');
		style.setProperty('--echo-radius', s.toast_radius + 'px');
		style.setProperty('--echo-top', s.offset_top + 'px');
		style.setProperty('--echo-bottom', s.offset_bottom + 'px');
		stage.style.setProperty('--echo-enter-ms', speed().enter + 'ms');
		stage.style.setProperty('--echo-exit-ms', speed().exit + 'ms');
		stage.classList.toggle('nc-noprogress', !s.show_progress);
		stage.dataset.echoStyle = s.toast_style;

		if (theme === 'system') {
			theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
		}
		if (theme === 'site') {
			delete stage.dataset.echoTheme;
		} else {
			stage.dataset.echoTheme = theme;
		}
		document.dispatchEvent(new CustomEvent('echo-ui-appearance', { detail: { theme: s.toast_theme, style: s.toast_style } }));
	}

	function isDirty() {
		return JSON.stringify(s) !== JSON.stringify(saved);
	}

	function renderQueue() {
		$('#nc-qinfo').textContent = queue.length ? fmt(i18n.queued, vis.length, queue.length) : fmt(i18n.visible, vis.length);
	}

	function initEnhancedSelects() {
		var jq = window.jQuery;

		if (!jq || (!jq.fn.select2 && !jq.fn.selectWoo)) {
			return;
		}

		$$('.echo-ui-admin__select').forEach(function (select) {
			var $select = jq(select);
			var plugin = jq.fn.select2 ? 'select2' : 'selectWoo';

			if ($select.data('select2') || $select.data('selectWoo')) {
				return;
			}

			$select[plugin]({
				width: '100%',
				minimumResultsForSearch: 8,
				dropdownCssClass: 'echo-ui-nc-select-dropdown'
			});

			$select.on('change', function () {
				s[select.dataset.k] = select.value;
				render();
			});
		});
	}

	var savedOverride = null;

	function MSG() {
		if (!savedOverride) {
			return i18n.messages;
		}

		var messages = clone(i18n.messages);
		messages.success = savedOverride;
		return messages;
	}

	// Preview toasts.
	function speed() {
		return data.speeds[s.motion_speed] || data.speeds.normal;
	}

	function clearStage() {
		vis.forEach(function (item) {
			clearTimeout(item.timer);
		});
		$('#nc-stacker').textContent = '';
		vis = [];
		queue = [];
	}

	function updateDeck() {
		vis.forEach(function (item, index) {
			item.node.style.setProperty('--echo-deck', String(vis.length - 1 - index));
		});
	}

	// Clones the same template the site uses, so the preview cannot drift from the real toast.
	function buildToast(type, message, duration) {
		var toast = document.querySelector('[data-echo-template]').content.firstElementChild.cloneNode(true);
		var progress = toast.querySelector('[data-echo-progress]');

		toast.removeAttribute('data-echo-toast');
		toast.dataset.echoEnter = s.enter;
		toast.dataset.echoExit = s.exit;
		toast.style.setProperty('--echo-accent', 'var(--echo-' + type + ')');
		toast.querySelector('[data-echo-title]').textContent = message[0];
		toast.querySelector('[data-echo-description]').textContent = message[1];
		toast.querySelector('[data-echo-description]').hidden = false;
		toast.querySelector('[data-echo-disc]').innerHTML = data.icons[type];
		progress.hidden = !duration;
		progress.style.animationDuration = duration + 'ms';

		return toast;
	}

	function show(type) {
		if (!document.querySelector('[data-echo-template]')) {
			return;
		}

		if (vis.length >= s.max) {
			queue.push(type);
			renderQueue();
			return;
		}

		var duration = +s['duration_' + type];
		var toast = buildToast(type, MSG()[type], duration);
		var item = { node: toast, timer: null };

		vis.push(item);
		$('#nc-stacker').prepend(toast);
		updateDeck();
		// Force a layout so the enter transition has a starting point.
		toast.getBoundingClientRect();
		toast.classList.add('is-in');

		function kill() {
			clearTimeout(item.timer);

			if (vis.indexOf(item) === -1) {
				return;
			}

			vis = vis.filter(function (other) {
				return other !== item;
			});
			updateDeck();
			toast.classList.remove('is-in');
			toast.classList.add('is-out');
			setTimeout(function () {
				toast.remove();

				if (queue.length) {
					show(queue.shift());
				}

				renderQueue();
			}, speed().exit);
			renderQueue();
		}

		toast.querySelector('[data-echo-close]').addEventListener('click', kill);

		if (duration > 0) {
			item.timer = setTimeout(kill, duration);
		}

		if (s.sound_enabled && +s.sound_volume > 0 && s.sound_types.indexOf(type) !== -1) {
			beep(type);
		}

		renderQueue();
	}

	function beep(type) {
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();

			var osc = audio.createOscillator();
			var gain = audio.createGain();

			osc.frequency.value = type === 'error' ? 220 : type === 'warning' ? 330 : 660;
			osc.type = 'sine';
			gain.gain.setValueAtTime(+s.sound_volume || 0.0001, audio.currentTime);
			gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + 0.18);
			osc.connect(gain);
			gain.connect(audio.destination);
			osc.start();
			osc.stop(audio.currentTime + 0.2);
		} catch (error) {
			return;
		}
	}

	function clampInput(input) {
		if (input.type !== 'number' || !input.dataset.k) {
			return;
		}

		var min = input.min === '' ? -Infinity : +input.min;
		var max = input.max === '' ? Infinity : +input.max;
		var value = input.value === '' ? min : +input.value;

		s[input.dataset.k] = Math.min(max, Math.max(min, isNaN(value) ? min : value));
		input.value = s[input.dataset.k];
	}

	// Events.
	root.addEventListener('input', function (event) {
		var input = event.target;
		var key = input.dataset && input.dataset.k;

		if (!key) {
			return;
		}

		if (input.type === 'checkbox') {
			s[key] = input.checked;
		} else if (input.type === 'radio') {
			if (input.checked) {
				s[key] = input.value;
			}
		} else if (input.type === 'number' || input.type === 'range') {
			s[key] = input.value === '' ? 0 : +input.value;
		} else {
			s[key] = input.value;
		}

		render();
	});

	root.addEventListener('change', function (event) {
		clampInput(event.target);
		render();
	});

	root.addEventListener('click', function (event) {
		var button = event.target.closest('button');

		if (!button || !root.contains(button) || button.type === 'submit') {
			return;
		}

		if (button.dataset.p) {
			s.position = button.dataset.p;
			render();
			clearStage();
			show(ptype);
			return;
		}

		if (button.dataset.list) {
			var list = button.dataset.list;
			var types = s[list].slice();
			var index = types.indexOf(button.dataset.type);

			if (index === -1) {
				types.push(button.dataset.type);
			} else {
				types.splice(index, 1);
			}

			s[list] = types;
			s = normalize(s);
			render();
		}

		if (button.dataset.pt) {
			ptype = button.dataset.pt;
			render();
			show(ptype);
		}

		if (button.dataset.cx) {
			ctx = button.dataset.cx;
			render();
		}

		if (button.dataset.step) {
			var key = button.dataset.for;
			var input = $('input[data-k="' + key + '"]');
			var min = input ? +input.min : 1;
			var max = input ? +input.max : 100;

			s[key] = Math.min(max, Math.max(min, +s[key] + +button.dataset.step));
			render();
		}
	});

	$('#nc-play').addEventListener('click', function () {
		show(ptype);
	});

	$('#nc-stack').addEventListener('click', function () {
		for (var i = 0; i < +s.max + 2; i++) {
			setTimeout(show.bind(null, TYPES[i % TYPES.length]), i * 140);
		}
	});

	$('#nc-tsnd').addEventListener('click', function () {
		beep('info');
	});

	$('#nc-copy').addEventListener('click', function () {
		var button = this;
		var done = function (label) {
			button.textContent = label;
			setTimeout(function () {
				button.textContent = i18n.copy;
			}, 1400);
		};

		// The Clipboard API is missing on plain http sites.
		if (!navigator.clipboard) {
			window.getSelection().selectAllChildren($('#nc-code'));
			done(document.execCommand('copy') ? i18n.copied : i18n.copyFailed);
			window.getSelection().removeAllRanges();
			return;
		}

		navigator.clipboard.writeText($('#nc-code').textContent).then(function () {
			done(i18n.copied);
		}, function () {
			done(i18n.copyFailed);
		});
	});

	$('#nc-dplay').addEventListener('click', function () {
		var options = { body: i18n.dialogBody };

		[['dialog_title', 'title'], ['dialog_action', 'action'], ['dialog_cancel', 'cancel']].forEach(function (pair) {
			options[pair[1]] = s[pair[0]] || $('[data-k="' + pair[0] + '"]').placeholder;
		});
		window.echoUiConfirm(options);
	});

	$('#nc-splay').addEventListener('click', function () {
		window.echoUiSiteDialog({
			eyebrow: i18n.siteName,
			title: s.site_dialog_title || i18n.untitled,
			body: s.site_dialog_body,
			accept: s.site_dialog_accept || i18n.accept,
			decline: s.site_dialog_decline,
			tone: s.site_dialog_tone,
			link: { label: s.site_dialog_link_label, url: s.site_dialog_link_url }
		});
	});

	$('#nc-reset').addEventListener('click', function () {
		s = normalize(data.defaults);
		render();
	});

	form.addEventListener('submit', function (event) {
		if ($('#nc-save').disabled) {
			event.preventDefault();
			return;
		}

		$$('input[type="number"][data-k]').forEach(clampInput);
		submitting = true;
		render();
	});

	// Browsers show their own generic "Leave site?" prompt; custom text is ignored.
	window.addEventListener('beforeunload', function (event) {
		if (submitting || !isDirty()) {
			return;
		}

		event.preventDefault();
		event.returnValue = '';
	});

	initEnhancedSelects();
	render();
	document.addEventListener('echo-ui-toasts-ready', render);
	// Keeps the preview right when the computer switches between light and dark.
	window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', renderAppearance);

	setTimeout(function () {
		if (data.justSaved) {
			savedOverride = i18n.savedToast;
			show('success');
			savedOverride = null;
			return;
		}

		show('info');
	}, 400);
})(window, document);
