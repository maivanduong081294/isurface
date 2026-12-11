/**
 * Add / Edit term screens (every taxonomy): the fields, added by the core,
 * WooCommerce and the theme, in tabs by topic. Only the rows move (in the
 * same form): names, values and saving stay as they are. A row goes to the
 * first section whose patterns match one of its field names, a row without
 * fields stays with the row before it, the others go to "Khác".
 *
 * Settings (labels): silverTermSections (inc/admin/backend/term-sections.php).
 */
(function () {
	'use strict';

	const settings = window.silverTermSections || {};
	const labels = settings.sections || {};

	// Section => field names, in the order of the rows in the section.
	const sections = [
		{
			id: 'general',
			patterns: [
				/^(tag-)?name$/, /^slug$/, /^parent$/, /^description$/, /^silver_short_description/,
				/^display_type$/, /^product_cat_thumbnail_id$/, /^silver_term_thumbnail/,
			],
		},
		{
			id: 'archive',
			patterns: [
				/^silver_(term_archive_layout|archive_layout|archive_style)/, /^silver_category_sidebar$/, /^silver_category_archive_block$/, /^silver_category_grid_style$/,
				/^silver_card_attrs/, /^silver_breadcrumbs/,
			],
		},
		{
			id: 'content',
			patterns: [
				/^term_meta\[cat_header\]$/, /^term_meta\[cat_footer\]$/, /^silver_(term_blocks_nonce|before_content_block|after_content_block)$/,
				/^silver_faq/, /^silver_promo_/,
			],
		},
		{
			id: 'single',
			patterns: [
				/^silver_(category_layout_nonce|product_layout)/, /^silver_single_layout/, /^silver_item_(before|after)_content_block$/,
				/^silver_spec_groups/,
			],
		},
	];

	const storageKey = 'silver-term-section-' + (settings.taxonomy || '');

	/** Element with a text. */
	function text(tag, value) {
		const element = document.createElement(tag);
		element.textContent = value;
		return element;
	}

	/** Dashicon of a section (decorative). */
	function icon(name) {
		const element = document.createElement('span');
		element.className = 'silver-term-icon dashicons ' + (name || 'dashicons-admin-generic');
		element.setAttribute('aria-hidden', 'true');
		return element;
	}

	/** Section and order of a row: [ section id, pattern index ]. */
	function place(row) {
		const names = Array.from(row.querySelectorAll('[name]'), (field) => field.getAttribute('name'));
		for (const section of sections) {
			for (let index = 0; index < section.patterns.length; index++) {
				if (names.some((name) => section.patterns[index].test(name))) {
					return [section.id, index];
				}
			}
		}
		return names.length ? ['other', 0] : null;
	}

	/**
	 * Splits the rows in sections and adds the tabs.
	 *
	 * @param {HTMLElement}   form      Add or Edit form.
	 * @param {HTMLElement[]} rows      Rows of the fields.
	 * @param {Function}      makeBody  Creates the box of a section, returns [ box, container of the rows ].
	 * @param {HTMLElement}   before    The tabs and sections go before it.
	 */
	function build(form, rows, makeBody, before) {
		const groups = {};
		let previous = [sections[0].id, 0];

		rows.forEach((row, position) => {
			const found = place(row) || previous;
			previous = found;
			(groups[found[0]] = groups[found[0]] || []).push({ row, order: found[1], position });
		});

		const ids = sections.map((section) => section.id).concat('other').filter((id) => groups[id]);
		if (ids.length < 2) {
			return;
		}

		const tabs = document.createElement('div');
		tabs.className = 'silver-term-tabs';
		tabs.setAttribute('role', 'tablist');
		tabs.setAttribute('aria-label', settings.label || '');
		before.parentNode.insertBefore(tabs, before);

		const panels = {};
		ids.forEach((id) => {
			const label = labels[id] || {};
			const tab = document.createElement('button');
			tab.type = 'button';
			tab.className = 'silver-term-tab';
			tab.id = 'silver-term-tab-' + id;
			tab.dataset.section = id;
			tab.setAttribute('role', 'tab');
			tab.setAttribute('aria-controls', 'silver-term-section-' + id);
			tab.append(icon(label.icon), text('span', label.title || id));
			tabs.appendChild(tab);

			const [panel, container] = makeBody();
			panel.className += ' silver-term-section';
			panel.id = 'silver-term-section-' + id;
			panel.setAttribute('role', 'tabpanel');
			panel.setAttribute('aria-labelledby', tab.id);
			// Header of the card: icon, title and what the section is for.
			const header = document.createElement('div');
			header.className = 'silver-term-card__header';
			const heading = document.createElement('div');
			heading.append(text('h2', label.title || id));
			if (label.description) {
				heading.append(text('p', label.description));
			}
			header.append(icon(label.icon), heading);
			panel.insertBefore(header, panel.firstChild);
			groups[id]
				.sort((a, b) => a.order - b.order || a.position - b.position)
				.forEach((item) => container.appendChild(item.row));
			before.parentNode.insertBefore(panel, before);
			panels[id] = panel;
		});

		function show(id, focus) {
			if (!panels[id]) {
				id = ids[0];
			}
			tabs.querySelectorAll('.silver-term-tab').forEach((tab) => {
				const active = tab.dataset.section === id;
				tab.setAttribute('aria-selected', active ? 'true' : 'false');
				tab.tabIndex = active ? 0 : -1;
				if (active && focus) {
					tab.focus();
				}
			});
			Object.keys(panels).forEach((key) => {
				panels[key].hidden = key !== id;
			});
			try {
				window.sessionStorage.setItem(storageKey, id);
			} catch (e) {}
		}

		tabs.addEventListener('click', (event) => {
			const tab = event.target.closest('.silver-term-tab');
			if (tab) {
				show(tab.dataset.section);
			}
		});
		tabs.addEventListener('keydown', (event) => {
			const keys = { ArrowRight: 1, ArrowLeft: -1 };
			const current = ids.indexOf(document.activeElement.dataset.section);
			if (!(event.key in keys) || current < 0) {
				return;
			}
			event.preventDefault();
			show(ids[(current + keys[event.key] + ids.length) % ids.length], true);
		});

		// A field with an error (Add form: the name) is shown.
		const showInvalid = () => {
			const invalid = form.querySelector('.form-invalid');
			const panel = invalid && invalid.closest('.silver-term-section');
			if (panel) {
				show(panel.id.replace('silver-term-section-', ''));
			}
		};
		form.addEventListener('submit', () => window.setTimeout(showInvalid, 0));
		if (window.jQuery) {
			window.jQuery(document).ajaxComplete(showInvalid);
		}

		let saved = '';
		try {
			saved = window.sessionStorage.getItem(storageKey) || '';
		} catch (e) {}
		show(saved);
		form.classList.add('has-silver-term-sections');
	}

	function init() {
		// Edit screen: the rows of the table, each section in a card with its own table.
		const edit = document.getElementById('edittag');
		const table = edit && edit.querySelector('table.form-table');
		if (table) {
			build(edit, Array.from(table.querySelectorAll(':scope > tbody > tr, :scope > tr')), () => {
				const card = document.createElement('div');
				card.className = 'silver-term-card';
				const inner = document.createElement('table');
				inner.className = 'form-table silver-term-card__body';
				inner.setAttribute('role', 'presentation');
				const body = document.createElement('tbody');
				inner.appendChild(body);
				card.appendChild(inner);
				return [card, body];
			}, table);
			if (edit.classList.contains('has-silver-term-sections')) {
				table.hidden = true;
			}
			return;
		}

		// Add screen: the .form-field blocks, before the submit button.
		const add = document.getElementById('addtag');
		const submit = add && add.querySelector('p.submit');
		if (add && submit) {
			build(add, Array.from(add.children).filter((child) => child.classList.contains('form-field')), () => {
				const box = document.createElement('div');
				box.className = 'silver-term-card';
				const body = document.createElement('div');
				body.className = 'silver-term-card__body';
				box.appendChild(body);
				return [box, body];
			}, submit);
		}
	}

	// In the footer, before the description editor (TinyMCE) starts: a
	// started editor would lose its frame when its row moves.
	if (document.getElementById('edittag') || document.getElementById('addtag')) {
		init();
	} else {
		document.addEventListener('DOMContentLoaded', init);
	}
})();
