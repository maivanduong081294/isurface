/**
 * Critical CSS generator (Advanced > Performance > "Generate critical CSS").
 *
 * Opens the sample pages of the site (silverCritical.urls: homepage, posts,
 * pages and every kind of listing page) in hidden frames at the 4 screen
 * sizes of the theme (mobile, tablet portrait, tablet landscape, desktop),
 * keeps the rules of the theme stylesheets that style an element of the first
 * screen (or hide one there: dropdowns, drawers), plus the rules of the
 * layout classes (silverCritical.layout) used anywhere in the page, in the
 * order of the original file, and sends them to the server
 * (inc/functions/performance/critical-css.php). Runs in the admin's browser:
 * no Node, any hosting.
 *
 * A @media block is read when it can match a screen of the size range
 * (min-max) of the frame, not only the frame's own width: a phone of 360px or
 * a touch screen (pointer: coarse) gets its rules too. The kept rules stay in
 * their @media block, so they only apply where they did.
 */
(function () {
	'use strict';

	var config = window.silverCritical;
	if (!config) return;

	// Layout classes (silverCritical.layout, "name" or "prefix-*"): a rule of
	// one of them is kept when it matches an element anywhere in the page, not
	// only on the first screen. They give the boxes their size (grid, image
	// ratio, containers): without them a part of the page shown before the full
	// stylesheet loads (scroll restored on reload, #anchor, tall screen) is laid
	// out without them, then jumps (CLS).
	var layoutPattern = (function (list) {
		var parts = (list || []).filter(function (name) {
			return /^[a-z0-9_-]+\*?$/i.test(name);
		}).map(function (name) {
			return name.slice(-1) === '*' ? name.slice(0, -1).replace(/-/g, '\\-') + '[\\w-]*' : name.replace(/-/g, '\\-');
		});
		return parts.length ? new RegExp('\\.(?:' + parts.join('|') + ')(?![\\w-])') : null;
	})(config.layout);

	// Splits a selector list on the top-level commas.
	function splitSelectors(text) {
		var out = [];
		var depth = 0;
		var current = '';
		for (var i = 0; i < text.length; i++) {
			var ch = text[i];
			if (ch === '(' || ch === '[') depth++;
			if (ch === ')' || ch === ']') depth--;
			if (ch === ',' && depth === 0) {
				out.push(current.trim());
				current = '';
			} else {
				current += ch;
			}
		}
		if (current.trim()) out.push(current.trim());
		return out;
	}

	// The selector without what querySelectorAll can not match or what
	// depends on the visitor (pseudo-elements, hover, focus...).
	var matchableCache = {};
	function matchable(selector) {
		if (matchableCache.hasOwnProperty(selector)) return matchableCache[selector];
		var s = selector
			.replace(/::?(before|after|first-letter|first-line|placeholder|selection|marker|backdrop|-webkit-[a-z-]+|-moz-[a-z-]+|-ms-[a-z-]+)(\([^)]*\))?/gi, '')
			.replace(/:(hover|focus|focus-visible|focus-within|active|visited|target|checked|indeterminate|invalid|valid|disabled|enabled|read-only|placeholder-shown|autofill)\b/gi, '')
			.trim();
		return (matchableCache[selector] = s === '' || /[>+~]$/.test(s) ? '*' : s);
	}

	// Whether a media query list can match a screen of the frame's size range.
	// Width features are checked against the range, the other features
	// (pointer, hover, prefers-*, height...) count as possible; a query the
	// parser does not know is asked to the frame.
	function couldMatch(win, mediaText, viewport) {
		return mediaText.split(',').some(function (query) {
			var q = query.trim().toLowerCase().replace(/^only\s+/, '');
			if (q === '' || q === 'all' || q === 'screen') return true;
			if (/^not\b/.test(q) || /[<>=]/.test(q)) return win.matchMedia(q).matches;
			if (/^print\b|^speech\b/.test(q)) return false;
			var ok = true;
			q.replace(/\(\s*(min|max)-width\s*:\s*([\d.]+)(px|em|rem)?\s*\)/g, function (all, side, value, unit) {
				var px = parseFloat(value) * (unit === 'em' || unit === 'rem' ? 16 : 1);
				if (side === 'min' && viewport.max < px) ok = false;
				if (side === 'max' && viewport.min > px) ok = false;
				return all;
			});
			return ok;
		});
	}

	// The rules of the handled stylesheets that apply to the first screen of
	// the document of a frame, without the selectors already kept (known):
	// { handle: { id: rule } }.
	function collect(win, viewport, merged) {
		var doc = win.document;
		var fold = win.innerHeight;
		var boxCache = new win.WeakMap();
		var selectorCache = {};

		// An element of the first screen: its box starts above the fold. A
		// hidden element (no box) counts by its nearest ancestor with a box.
		function inFold(el) {
			var walked = [];
			var answer = false;
			for (var node = el; node && node.nodeType === 1; node = node.parentElement) {
				if (boxCache.has(node)) {
					answer = boxCache.get(node);
					break;
				}
				walked.push(node);
				if (node === doc.documentElement || node === doc.body) {
					answer = true;
					break;
				}
				var r = node.getBoundingClientRect();
				if (r.width || r.height) {
					answer = r.top < fold;
					break;
				}
			}
			walked.forEach(function (node) {
				boxCache.set(node, answer);
			});
			return answer;
		}

		function matchesFold(selector) {
			var s = matchable(selector);
			if (selectorCache.hasOwnProperty(s)) return selectorCache[s];
			var list;
			var found = false;
			try {
				list = doc.querySelectorAll(s);
			} catch (e) {
				list = [];
			}
			for (var i = 0; i < list.length && !found; i++) {
				found = inFold(list[i]);
			}
			return (selectorCache[s] = found);
		}

		// A selector of a layout class that matches an element of the page.
		var pageCache = {};
		function matchesLayout(selector) {
			if (!layoutPattern) return false;
			var s = matchable(selector);
			if (pageCache.hasOwnProperty(s)) return pageCache[s];
			var found = false;
			if (s !== '*' && layoutPattern.test(s)) {
				try {
					found = !!doc.querySelector(s);
				} catch (e) {
					found = false;
				}
			}
			return (pageCache[s] = found);
		}

		var result = {};
		Object.keys(config.sheets).forEach(function (handle) {
			var path = config.sheets[handle];
			var known = merged[handle];
			var sheet = null;
			for (var i = 0; i < doc.styleSheets.length; i++) {
				var href = doc.styleSheets[i].href;
				if (href && href.split('?')[0].slice(-path.length) === path) {
					sheet = doc.styleSheets[i];
					break;
				}
			}
			if (!sheet) return;

			var kept = {};
			var rules;
			try {
				rules = sheet.cssRules;
			} catch (e) {
				return; // Other origin (CDN): can not be read.
			}

			(function walk(list, path, media) {
				for (var index = 0; index < list.length; index++) {
					var rule = list[index];
					var id = path.concat(index);
					var key = id.join('.');
					if (rule instanceof win.CSSMediaRule) {
						if (couldMatch(win, rule.media.mediaText, viewport)) {
							walk(rule.cssRules, id, media.concat('@media ' + rule.media.mediaText));
						}
					} else if (rule instanceof win.CSSSupportsRule) {
						if (win.CSS.supports(rule.conditionText)) {
							walk(rule.cssRules, id, media.concat('@supports ' + rule.conditionText));
						}
					} else if (win.CSSContainerRule && rule instanceof win.CSSContainerRule) {
						// Product / post cards (@container sv-card): the size of
						// the container is not known here, the block is kept as
						// it is and applies where it did.
						walk(rule.cssRules, id, media.concat('@container ' + rule.conditionText));
					} else if (rule instanceof win.CSSStyleRule) {
						var done = known[key] ? known[key].selectors : [];
						var selectors = splitSelectors(rule.selectorText).filter(function (s) {
							return done.indexOf(s) === -1 && (matchesFold(s) || matchesLayout(s));
						});
						if (selectors.length) {
							kept[key] = { media: media, selectors: selectors, body: rule.style.cssText };
						}
					} else if (rule instanceof win.CSSFontFaceRule) {
						if (!known[key]) kept[key] = { media: media, raw: rule.cssText };
					} else if (win.CSSKeyframesRule && rule instanceof win.CSSKeyframesRule) {
						// Kept when a kept rule uses it (see keyframes()).
						if (!known[key]) kept[key] = { media: media, raw: rule.cssText, keyframes: rule.name };
					}
				}
			})(rules, [], []);

			result[handle] = kept;
		});
		return result;
	}

	// The @keyframes of a stylesheet that a kept rule uses: the others go.
	function keyframes(rules) {
		var bodies = Object.keys(rules).map(function (id) {
			return rules[id].keyframes ? '' : rules[id].body || '';
		}).join(';');
		Object.keys(rules).forEach(function (id) {
			var name = rules[id].keyframes;
			if (!name) return;
			var used = new RegExp('animation(-name)?\\s*:[^;]*(^|[\\s,:])' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '([\\s,;]|$)').test(bodies);
			if (!used) delete rules[id];
		});
		return rules;
	}

	// Opens a page in a hidden frame of this size; resolves with its window
	// once loaded and its fonts ready (sliders, sticky header measured).
	function openFrame(url, viewport) {
		return new Promise(function (resolve, reject) {
			var frame = document.createElement('iframe');
			frame.setAttribute('aria-hidden', 'true');
			frame.setAttribute('tabindex', '-1');
			frame.style.cssText = 'position:fixed;left:-20000px;top:0;border:0;width:' + viewport.width + 'px;height:' + viewport.height + 'px;';
			var timer = setTimeout(function () {
				frame.remove();
				reject(new Error('timeout'));
			}, 60000);
			frame.onload = function () {
				var win = frame.contentWindow;
				var fonts = win.document.fonts && win.document.fonts.ready ? win.document.fonts.ready : Promise.resolve();
				Promise.race([fonts, new Promise(function (r) { setTimeout(r, 1500); })]).then(function () {
					setTimeout(function () {
						clearTimeout(timer);
						resolve({ win: win, frame: frame });
					}, 400);
				});
			};
			frame.src = url + (url.indexOf('?') === -1 ? '?' : '&') + 'silver_critical=1';
			document.body.appendChild(frame);
		});
	}

	// Original order: ids are the rule positions (1.4.2 = rule 2 of rule 4 of rule 1).
	function byPosition(a, b) {
		var x = a.split('.').map(Number);
		var y = b.split('.').map(Number);
		for (var i = 0; i < Math.max(x.length, y.length); i++) {
			var xi = i < x.length ? x[i] : -1;
			var yi = i < y.length ? y[i] : -1;
			if (xi !== yi) return xi - yi;
		}
		return 0;
	}

	function serialize(rules) {
		var css = '';
		var open = [];
		Object.keys(rules).sort(byPosition).forEach(function (id) {
			var rule = rules[id];
			var same = 0;
			while (same < open.length && same < rule.media.length && open[same] === rule.media[same]) same++;
			css += new Array(open.length - same + 1).join('}');
			rule.media.slice(same).forEach(function (block) {
				css += block + '{';
			});
			open = rule.media;
			css += rule.raw ? rule.raw : rule.selectors.join(',') + '{' + rule.body + '}';
		});
		return css + new Array(open.length + 1).join('}');
	}

	// A copy of a rule (the sets and "all" never share their selector lists).
	function copyRule(rule) {
		var copy = {};
		Object.keys(rule).forEach(function (k) {
			copy[k] = rule[k];
		});
		if (rule.selectors) copy.selectors = rule.selectors.slice();
		return copy;
	}

	// Adds the rules of found (handle => id => rule) to target.
	function mergeInto(target, found) {
		Object.keys(found).forEach(function (handle) {
			if (!target[handle]) target[handle] = {};
			Object.keys(found[handle]).forEach(function (id) {
				var rule = found[handle][id];
				var current = target[handle][id];
				if (current && rule.selectors && current.selectors) {
					rule.selectors.forEach(function (s) {
						if (current.selectors.indexOf(s) === -1) current.selectors.push(s);
					});
				} else if (!current) {
					target[handle][id] = copyRule(rule);
				}
			});
		});
	}

	// button: the "Generate" button (disabled while it runs), or null; quiet:
	// no log of the pages (background run on another wp-admin page).
	function generate(button, status, quiet) {
		// Sets of critical CSS (page-12, single-post, tax-category...: see
		// silver_critical_sample_urls()), each handle => rule id => rule.
		var sets = {};
		function emptySet() {
			var set = {};
			Object.keys(config.sheets).forEach(function (handle) {
				set[handle] = {};
			});
			return set;
		}

		// Screen by screen: the pages of a screen add the rules the others
		// did not need. An item: { url, groups }.
		var jobs = [];
		config.viewports.forEach(function (viewport) {
			config.urls.forEach(function (item) {
				var groups = item.groups && item.groups.length ? item.groups : ['extra'];
				groups.forEach(function (group) {
					if (!sets[group]) sets[group] = emptySet();
				});
				jobs.push({ url: item.url, groups: groups, viewport: viewport });
			});
		});

		var next = 0;
		var done = 0;
		var failed = [];
		var started = Date.now();
		if (button) button.disabled = true;

		// Log: one line per page and screen, "…" while read, then ✓ / ✗.
		var log = quiet ? null : document.getElementById('silver-critical-log');
		if (!log && !quiet) {
			log = document.createElement('ol');
			log.id = 'silver-critical-log';
			log.style.cssText = 'margin:8px 0 0;padding:8px 12px 8px 36px;max-height:280px;overflow:auto;background:#f6f7f7;border:1px solid #dcdcde;font:12px/1.8 Consolas,Monaco,monospace;color:#3c434a;';
			status.parentNode.insertBefore(log, status.nextSibling);
		}
		if (log) log.innerHTML = '';

		function logLine(job, index) {
			if (!log) return null;
			var line = document.createElement('li');
			line.textContent = '[' + index + '/' + jobs.length + '] ' + job.url + ' (' + job.viewport.name + ' ' + job.viewport.width + 'px) …';
			log.appendChild(line);
			log.scrollTop = log.scrollHeight;
			return line;
		}

		function logResult(line, job, index, ok, detail) {
			if (!line) return;
			line.textContent = '[' + index + '/' + jobs.length + '] ' + (ok ? '✓ ' : '✗ ') + job.url
				+ ' (' + job.viewport.name + ' ' + job.viewport.width + 'px) — ' + detail;
			line.style.color = ok ? '#008a20' : '#b32d2e';
		}

		function progress() {
			status.textContent = 'Reading the pages: ' + done + ' / ' + jobs.length + '…';
		}

		// A few frames at a time: quicker, still light for the server.
		function worker() {
			if (next >= jobs.length) return Promise.resolve();
			var index = ++next;
			var job = jobs[index - 1];
			var line = logLine(job, index);
			var jobStart = Date.now();
			progress();
			return openFrame(job.url, job.viewport).then(function (opened) {
				try {
					// Rules a set already has are skipped (one set only: a
					// page of several sets reads everything).
					var found = collect(opened.win, job.viewport, job.groups.length === 1 ? sets[job.groups[0]] : emptySet());
					var rules = 0;
					Object.keys(found).forEach(function (handle) {
						rules += Object.keys(found[handle]).length;
					});
					job.groups.forEach(function (group) {
						mergeInto(sets[group], found);
					});
					logResult(line, job, index, true, rules + ' new rules, ' + Object.keys(found).length + ' CSS files → ' + job.groups.join(', ') + ' (' + (Date.now() - jobStart) + ' ms)');
				} finally {
					opened.frame.remove();
				}
			}).catch(function (error) {
				failed.push(job.viewport.width + 'px ' + job.url + ' (' + error.message + ')');
				logResult(line, job, index, false, error.message);
			}).then(function () {
				done++;
				progress();
				return worker();
			});
		}

		function post(fields) {
			var body = new URLSearchParams();
			body.append('action', 'silver_save_critical_css');
			body.append('nonce', config.nonce);
			Object.keys(fields).forEach(function (key) {
				[].concat(fields[key]).forEach(function (value) {
					body.append(key, value);
				});
			});
			return fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (response) {
				return response.json();
			}).then(function (json) {
				if (!json || !json.success) throw new Error(json && json.data && json.data.message ? json.data.message : 'Not saved.');
				return json.data;
			});
		}

		// Saved set by set into a new build (the site keeps the current one
		// until "finish").
		var build = 'b' + Date.now().toString(36);

		var workers = [];
		for (var w = 0; w < Math.max(1, config.concurrency || 2); w++) workers.push(worker());

		return Promise.all(workers).then(function () {
			// "all": every page together, for the views without a set.
			var all = emptySet();
			Object.keys(sets).forEach(function (group) {
				mergeInto(all, sets[group]);
			});
			sets.all = all;
			delete sets.extra;

			var names = Object.keys(sets);
			var saved = 0;
			return names.reduce(function (chain, group) {
				return chain.then(function () {
					var fields = { step: 'group', build: build, group: group };
					Object.keys(sets[group]).forEach(function (handle) {
						var css = serialize(keyframes(sets[group][handle]));
						if (css) fields['css[' + handle + ']'] = css;
					});
					status.textContent = 'Saving: ' + (++saved) + ' / ' + names.length + ' (' + group + ')…';
					return post(fields);
				});
			}, Promise.resolve());
		}).then(function () {
			status.textContent = 'Saving…';
			return post({
				step: 'finish',
				build: build,
				'urls[]': config.urls.map(function (item) { return item.url; }),
				'viewports[]': config.viewports.map(function (viewport) { return viewport.width; })
			});
		}).then(function (data) {
			var seconds = Math.round((Date.now() - started) / 1000);
			status.innerHTML = data.status + ' (' + seconds + ' s)'
				+ (failed.length ? '<br><span style="color:#996800">Pages not read: ' + failed.join(', ') + '</span>' : '');
			return true;
		}).catch(function (error) {
			status.textContent = 'Error: ' + error.message;
			return false;
		}).then(function (ok) {
			if (button) button.disabled = false;
			return ok;
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest ? event.target.closest('#silver-critical-generate') : null;
		if (!button) return;
		event.preventDefault();
		generate(button, document.getElementById('silver-critical-status'));
	});

	// "Regenerate automatically": the theme CSS changed since the critical CSS
	// was generated (silverCritical.auto, see silver_critical_auto_due()). On
	// the options page the button runs; on another wp-admin page a small box
	// at the bottom right shows the progress.
	function autoRun() {
		var button = document.getElementById('silver-critical-generate');
		var status = document.getElementById('silver-critical-status');
		if (button && status) {
			generate(button, status);
			return;
		}
		var box = document.createElement('div');
		box.id = 'silver-critical-auto';
		box.setAttribute('role', 'status');
		box.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:99999;max-width:360px;padding:10px 14px;background:#fff;border-left:4px solid #72aee6;box-shadow:0 2px 8px rgba(0,0,0,.15);font-size:12px;line-height:1.5;color:#1d2327;';
		var title = document.createElement('strong');
		title.textContent = 'Critical CSS (auto)';
		status = document.createElement('div');
		status.textContent = 'Starting…';
		box.appendChild(title);
		box.appendChild(status);
		document.body.appendChild(box);
		generate(null, status, true).then(function (ok) {
			box.style.borderLeftColor = ok ? '#00a32a' : '#d63638';
			if (ok) {
				status.textContent = 'Generated again.';
				setTimeout(function () {
					box.remove();
				}, 8000);
			}
		});
	}

	if (config.auto) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', autoRun);
		} else {
			autoRun();
		}
	}
})();
