(function (window, document) {
	'use strict';

	var data = window.echoUiRules;
	var form = document.getElementById('echo-ui-rules-form');

	if (!data || !form) {
		return;
	}

	var list = document.getElementById('nr-list');
	var template = document.getElementById('nr-template');
	var savebar = document.getElementById('nr-savebar');
	var saveButton = document.getElementById('nr-save');
	var nextIndex = list.children.length;
	var submitting = false;
	var saved;

	function field(card, name) {
		return card.querySelector('[data-f="' + name + '"]');
	}

	function read(card) {
		var rule = {};

		card.querySelectorAll('[data-f]').forEach(function (input) {
			rule[input.dataset.f] = input.type === 'checkbox' ? input.checked : input.value;
		});

		return rule;
	}

	function write(card, rule) {
		Object.keys(rule).forEach(function (name) {
			var input = field(card, name);

			if (!input) {
				return;
			}

			if (input.type === 'checkbox') {
				input.checked = !!rule[name];
			} else {
				input.value = rule[name];
			}
		});
	}

	function toggleField(card, name, visible) {
		card.querySelector('[data-field="' + name + '"]').hidden = !visible;
	}

	function label(card, name, text) {
		card.querySelector('[data-field="' + name + '"] .nc-lab').textContent = text;
	}

	// Show only the fields that matter for the chosen trigger and message.
	function refresh(card) {
		var rule = read(card);
		var trigger = data.triggers[rule.trigger];
		var value = field(card, 'value');
		var dialog = rule.show === 'dialog';

		toggleField(card, 'value', !!trigger.value);
		if (trigger.value) {
			label(card, 'value', trigger.value[0]);
			value.min = trigger.value[1];
			value.max = trigger.value[2];
		}

		toggleField(card, 'target', !!trigger.target);
		label(card, 'target', trigger.target);
		field(card, 'target').required = !!trigger.target;
		card.querySelector('.nr-help').textContent = trigger.help;

		toggleField(card, 'audience', rule.trigger !== 'login');
		toggleField(card, 'place', trigger.place);
		toggleField(card, 'ids', trigger.place && rule.place === 'selected');
		toggleField(card, 'type', !dialog);
		toggleField(card, 'tone', dialog);
		toggleField(card, 'cancel', dialog);
		// A toast button only exists to open a link. A dialog button can simply close it.
		field(card, 'url').required = !dialog && rule.button.trim() !== '';
		label(card, 'button', dialog ? data.i18n.acceptButton : data.i18n.toastButton);

		card.querySelector('.nr-title').textContent = rule.title.trim() || data.i18n.untitled;
		card.querySelector('.nr-summary').textContent = [field(card, 'trigger'), field(card, 'show')].map(function (select) {
			return select.options[select.selectedIndex].text;
		}).join(' → ');
		card.classList.toggle('nr-off', !rule.enabled);
	}

	function snapshot() {
		return JSON.stringify(Array.prototype.map.call(list.children, read));
	}

	function isDirty() {
		return snapshot() !== saved;
	}

	function update() {
		var dirty = isDirty();

		document.getElementById('nr-empty').hidden = list.children.length > 0;
		document.getElementById('nr-status').textContent = dirty ? data.i18n.unsaved : data.i18n.allSaved;
		savebar.classList.toggle('dirty', dirty);
		saveButton.disabled = !dirty;
		document.querySelectorAll('[data-recipe], [data-do="copy"]').forEach(function (button) {
			button.disabled = list.children.length >= data.max;
		});
	}

	function expand(card, open) {
		card.querySelector('.nr-body').hidden = !open;
		card.querySelector('.nr-toggle').setAttribute('aria-expanded', String(open));
	}

	function add(rule, after) {
		var holder = document.createElement('div');

		holder.innerHTML = template.innerHTML.replace(/__i__/g, String(nextIndex++));

		var card = holder.firstElementChild;

		write(card, Object.assign({}, data.blank, rule, { id: '' }));
		if (after) {
			after.after(card);
		} else {
			list.prepend(card);
		}
		refresh(card);
		expand(card, true);
		update();
		field(card, 'title').focus();
		card.scrollIntoView({ block: 'nearest' });
	}

	function preview(card) {
		var rule = read(card);

		['title', 'body'].forEach(function (name) {
			rule[name] = rule[name].replace(/\{\w+\}/g, function (match) {
				return Object.prototype.hasOwnProperty.call(data.examples, match) ? data.examples[match] : match;
			});
		});
		rule.title = rule.title.trim() || data.i18n.untitled;
		rule.eyebrow = data.site;
		// Looking at a preview must not take the editor to another page.
		rule.preview = true;
		document.body.classList.remove('echo-ui-own-dialog');
		window.echoUiRunRule(rule);
	}

	list.addEventListener('click', function (event) {
		var card = event.target.closest('.nr-rule');
		var button = event.target.closest('button');

		if (!card || !button) {
			return;
		}

		if (button.classList.contains('nr-toggle')) {
			expand(card, button.getAttribute('aria-expanded') !== 'true');
			return;
		}

		if (button.dataset.do === 'preview') {
			preview(card);
		} else if (button.dataset.do === 'copy') {
			add(read(card), card);
		} else if (button.dataset.do === 'delete') {
			// This question belongs to the screen, so it follows the screen's colors, not the visitors'.
			document.body.classList.add('echo-ui-own-dialog');
			window.echoUiConfirm({
				title: data.i18n.deleteTitle,
				body: data.i18n.deleteBody,
				action: data.i18n.deleteAction,
				tone: 'danger'
			}).then(function (accepted) {
				if (accepted) {
					card.remove();
					update();
				}
			});
		}
	});

	['input', 'change'].forEach(function (name) {
		list.addEventListener(name, function (event) {
			var card = event.target.closest('.nr-rule');

			// Each trigger counts something different, so start from its own default.
			if (name === 'change' && event.target.dataset.f === 'trigger' && data.triggers[event.target.value].value) {
				field(card, 'value').value = data.triggers[event.target.value].value[3];
			}

			refresh(card);
			update();
		});
	});

	// A closed card would hide the browser's "fill in this field" message.
	form.addEventListener('invalid', function (event) {
		var card = event.target.closest('.nr-rule');

		if (card) {
			expand(card, true);
		}
	}, true);

	form.addEventListener('submit', function () {
		submitting = true;
	});

	document.querySelectorAll('[data-recipe]').forEach(function (button) {
		button.addEventListener('click', function () {
			add(data.recipes[button.dataset.recipe] || {});
		});
	});

	window.addEventListener('beforeunload', function (event) {
		if (!submitting && isDirty()) {
			event.preventDefault();
			event.returnValue = '';
		}
	});

	Array.prototype.forEach.call(list.children, refresh);
	saved = snapshot();
	update();
})(window, document);
