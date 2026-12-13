/*
 * Visual editor for the "Background Images" setting. It reads and writes the same text format as
 * the plain textarea (URL | tone | device | weight), so the textarea stays the source of truth and
 * "Edit as text" still works for bulk pasting.
 */
(function () {
	'use strict';
	var C = window.LG_BG_ADMIN;
	var textarea = document.getElementById('liquid_glass_bg_list');
	if (!C || !textarea) return;
	var t = C.i18n;

	// Keep a single form and native section links when JavaScript is unavailable.
	var tabs = Array.from(document.querySelectorAll('.lg-settings-nav a'));
	function showSection(tab) {
		tabs.forEach(function (link) {
			document.querySelector(link.hash).hidden = link !== tab;
			link.classList.toggle('nav-tab-active', link === tab);
			if (link === tab) link.setAttribute('aria-current', 'page');
			else link.removeAttribute('aria-current');
		});
	}
	tabs.forEach(function (tab) {
		tab.addEventListener('click', function (e) {
			e.preventDefault();
			history.replaceState(null, '', tab.hash);
			showSection(tab);
		});
	});
	function showLinkedSection() {
		showSection(tabs.find(link => link.hash === location.hash) || tabs[0]);
	}
	showLinkedSection();
	window.addEventListener('hashchange', showLinkedSection);
	document.querySelectorAll('select[id^="liquid_glass_sidebar_profile_"]').forEach(function (select) {
		var url = document.getElementById(select.id + '_url');
		var tab = document.getElementById(select.id + '_new_tab');
		function syncLinkFields() {
			url.closest('tr').hidden = select.value !== 'custom' && url.validity.valid;
			tab.closest('tr').hidden = select.value !== 'custom' && select.value !== 'profile';
		}
		select.addEventListener('change', syncLinkFields);
		syncLinkFields();
	});
	textarea.form.addEventListener('invalid', function (e) {
		var section = e.target.closest('section');
		var tab = section && tabs.find(link => link.hash === '#' + section.id);
		if (tab && section.hidden) tab.click();
	}, true);

	var items = [];

	function parse(text) {
		return text.split(/\r\n|\r|\n/).map(function (line) {
			var raw = line.trim();
			if (!raw) return null;
			if (raw.charAt(0) === '#') return { comment: raw };
			var parts = raw.split('|').map(function (p) { return p.trim(); });
			var item = { src: parts.shift() };
			parts.forEach(function (p) {
				var lp = p.toLowerCase();
				if (lp === 'light' || lp === 'dark') item.tone = lp;
				else if (lp === 'mobile' || lp === 'desktop') item.device = lp;
				else if (p !== '' && !isNaN(Number(p))) item.weight = p;
			});
			return item;
		}).filter(Boolean);
	}

	var textMode = false;

	function serialize() {
		// In text mode the textarea is what the owner is typing: never overwrite it.
		if (textMode) return;
		textarea.value = items.map(function (i) {
			if (i.comment) return i.comment;
			var out = [i.src];
			if (i.tone) out.push(i.tone);
			if (i.device) out.push(i.device);
			if (i.weight !== undefined && i.weight !== '') out.push(String(Number(i.weight)));
			return out.join(' | ');
		}).join('\n');
	}

	function absolute(src) {
		try {
			return new URL(src, C.homeUrl).href;
		} catch (e) {
			return src;
		}
	}
	/** Shortest form for the list: site-relative paths for images on this site. */
	function compact(url) {
		try {
			var u = new URL(url, C.homeUrl);
			var home = new URL(C.homeUrl);
			if (u.origin === home.origin) return u.pathname + u.search;
		} catch (e) { /* keep as is */ }
		return url;
	}
	function key(src) {
		try {
			return decodeURI(absolute(src));
		} catch (e) {
			return absolute(src);
		}
	}
	function fileName(src) {
		var name = src.split('?')[0].split('/').pop() || src;
		try {
			return decodeURIComponent(name);
		} catch (e) {
			return name;
		}
	}

	/**
	 * Brightness (0..1) where the glass panels and text actually sit. The image is cover-cropped to
	 * the screen it is shown on (9:16 for phone images, 16:9 otherwise) and the header, sidebar and
	 * main column count more than the edges. Returns null if the pixels cannot be read (no CORS).
	 */
	function brightness(img) {
		var w = img.naturalWidth;
		var h = img.naturalHeight;
		if (!w || !h) return null;
		var phone = h > w * 1.1;
		var cw = phone ? 36 : 64;
		var ch = phone ? 64 : 36;
		var aspect = cw / ch;
		var sw = w, sh = h, sx = 0, sy = 0;
		if (w / h > aspect) { sw = h * aspect; sx = (w - sw) / 2; } else { sh = w / aspect; sy = (h - sh) / 2; }
		try {
			var c = document.createElement('canvas');
			c.width = cw;
			c.height = ch;
			var ctx = c.getContext('2d', { willReadFrequently: true });
			ctx.drawImage(img, sx, sy, sw, sh, 0, 0, cw, ch);
			var d = ctx.getImageData(0, 0, cw, ch).data;
			var sum = 0, total = 0;
			for (var y = 0; y < ch; y++) {
				for (var x = 0; x < cw; x++) {
					var fx = (x + 0.5) / cw, fy = (y + 0.5) / ch, wt = 0.15;
					if (phone) {
						if (fy <= 0.10) wt = 2;
						else if (fx >= 0.04 && fx <= 0.96 && fy >= 0.16 && fy <= 0.92) wt = 4;
					} else if (fy >= 0.015 && fy <= 0.09 && fx >= 0.06 && fx <= 0.94) wt = 2;
					else if (fx >= 0.06 && fx <= 0.26 && fy >= 0.18 && fy <= 0.92) wt = 3;
					else if (fx >= 0.28 && fx <= 0.94 && fy >= 0.18 && fy <= 0.78) wt = 4;
					var i = (y * cw + x) * 4;
					sum += wt * (0.2126 * d[i] + 0.7152 * d[i + 1] + 0.0722 * d[i + 2]);
					total += wt;
				}
			}
			return sum / total / 255;
		} catch (e) {
			return null;
		}
	}

	/** Light/dark from brightness; values in the 0.30–0.50 band are close calls worth a look. */
	function toneFor(b) {
		if (b === null) return { tone: undefined, review: true };
		return { tone: b < 0.42 ? 'dark' : 'light', review: b >= 0.30 && b < 0.50 };
	}

	/** Portrait images go to phones; wide ones stay available everywhere (as in tw527e.zip). */
	function deviceFor(w, h) {
		return w && h && h > w * 1.1 ? 'mobile' : undefined;
	}

	// Detection uses its own image, even when a card is lazy, filtered out or has a cropped thumbnail.
	function analyse(item, reviewOnly) {
		return new Promise(function (resolve) {
			var probe = new Image();
			var timer = setTimeout(finish, 20000);
			function finish() {
				clearTimeout(timer);
				probe.onload = probe.onerror = null;
				var guess = toneFor(brightness(probe));
				item.review = guess.review;
				if (!reviewOnly) {
					item.tone = guess.tone;
					item.device = deviceFor(probe.naturalWidth, probe.naturalHeight);
				}
				resolve();
			}
			probe.crossOrigin = 'anonymous';
			probe.onload = probe.onerror = finish;
			probe.src = reviewOnly ? preview(item.src) : absolute(item.src);
		});
	}

	function local(src) {
		return absolute(src).startsWith(C.uploadsUrl) && /\.(avif|webp|jpe?g|png)$/i.test(src.split(/[?#]/)[0]);
	}

	function preview(src) {
		if (!local(src)) return absolute(src);
		var params = new URLSearchParams({ action: 'lg_bg_preview', nonce: C.nonce, src: absolute(src) });
		return C.ajaxUrl + '?' + params;
	}

	function request(action, data, progress) {
		return new Promise(function (resolve, reject) {
			var body = new FormData();
			body.append('action', 'lg_bg_' + action);
			body.append('nonce', C.nonce);
			for (var name in data) body.append(name, data[name]);
			var xhr = new XMLHttpRequest();
			xhr.open('POST', C.ajaxUrl);
			xhr.responseType = 'json';
			if (progress) {
				xhr.upload.onprogress = function (e) {
					if (e.lengthComputable) progress.value = e.loaded / e.total;
				};
				xhr.upload.onload = function () { progress.removeAttribute('value'); };
			}
			xhr.onloadend = function () {
				var json = xhr.response;
				if (json && json.success) return resolve(json.data);
				reject(new Error(xhr.status === 413 ? t.tooLarge : json?.data?.message || t.failed));
			};
			xhr.send(body);
		});
	}

	function element(tag, cls, text) {
		var el = document.createElement(tag);
		if (cls) el.className = 'lg-bgm__' + cls;
		if (text) el.textContent = text;
		return el;
	}

	function button(label, cls, onClick) {
		var b = element('button', '', label);
		b.type = 'button';
		b.className = 'button ' + cls;
		b.addEventListener('click', onClick);
		return b;
	}

	function select(label, options, value) {
		var s = element('select');
		s.setAttribute('aria-label', label);
		options.forEach(function (o) { s.add(new Option(o[1], o[0])); });
		s.value = value || '';
		return s;
	}

	function weightInput(value) {
		var input = element('input');
		input.type = 'number';
		input.min = '0';
		input.max = '1000';
		input.step = 'any';
		input.value = value;
		input.placeholder = t.weight;
		input.setAttribute('aria-label', t.weight);
		return input;
	}

	var root = element('div');
	root.className = 'lg-bgm';
	var visual = element('fieldset', 'visual');
	var bar = element('div', 'bar');
	var grid = element('ul', 'grid');
	var status = element('p', 'status');
	status.setAttribute('role', 'status');
	var log = element('ul', 'log');
	var empty = element('p', 'empty');
	var count = element('span', 'count');
	var busy = false;
	var submit = textarea.form.querySelectorAll('[type=submit]');
	textarea.form.addEventListener('submit', function (e) {
		if (busy) e.preventDefault();
	});
	function setBusy(value) {
		busy = value;
		[visual, btnText, btnUpload, btnMedia, ...submit].forEach(function (b) { b.disabled = value; });
		root.setAttribute('aria-busy', String(value));
	}

	function fileStatus(name) {
		var row = element('li');
		var progress = element('progress');
		progress.setAttribute('aria-label', name);
		progress.value = 0;
		row.append(element('span', '', name), progress);
		log.append(row);
		return {
			progress: progress,
			finish: function (message) {
				row.classList.toggle('is-error', !!message);
				progress.replaceWith(element('span', '', message || t.complete));
			}
		};
	}

	function formatBytes(bytes) {
		var mb = bytes >= 1048576;
		return new Intl.NumberFormat(undefined, {
			style: 'unit', unit: mb ? 'megabyte' : 'kilobyte', maximumFractionDigits: 2
		}).format(bytes / (mb ? 1048576 : 1024));
	}

	// Limit simultaneous image decodes and keep the source order when requests finish out of order.
	async function batch(jobs, task) {
		var done = 0, next = 0;
		function progress() {
			status.textContent = t.processing.replace('%1$d', done).replace('%2$d', jobs.length);
		}
		async function worker() {
			while (next < jobs.length) {
				var index = next++;
				await task(jobs[index], index);
				done++;
				progress();
			}
		}
		progress();
		await Promise.all([worker(), worker()]);
	}

	async function add(entries, existing) {
		var known = new Set(items.filter(i => i.src).map(i => key(i.src)));
		var jobs = entries.filter(function (entry) {
			if (entry.file || existing) return true;
			if (!entry.src || known.has(key(entry.src))) return false;
			known.add(key(entry.src));
			return true;
		});
		var saved = 0;
		var added = [];
		await batch(jobs, async function (entry, index) {
			var row = entry.row;
			if (entry.file) {
				try {
					var file = entry.file;
					if (file.size > C.maxUpload) throw new Error(t.tooLarge);
					if (!/\.(jpe?g|png|webp|avif)$/i.test(file.name)) throw new Error(t.invalid);
					entry = await request('upload', { image: file }, row.progress);
				} catch (e) {
					row.finish(e.message);
					return;
				}
			}
			var item = existing ? entry : { src: compact(entry.src), thumb: entry.thumb };
			var error = '';
			if (local(item.src) && !/-lgbg\.webp$/i.test(item.src)) {
				try {
					var result = await request('optimise', { src: absolute(item.src) });
					if (result.src) {
						if (known.has(key(result.src))) {
							if (row) row.finish();
							return;
						}
						known.add(key(result.src));
						item.src = compact(result.src);
						saved += result.saved;
					}
				} catch (e) {
					error = e.message + ' ' + t.original;
				}
			}
			if (!existing) {
				await analyse(item);
				added[index] = item;
			}
			if (row || error) (row || fileStatus(fileName(entry.src))).finish(error);
		});
		var fresh = added.filter(Boolean);
		if (fresh.length) {
			items.push(...fresh);
			resetFilters();
		}
		if (fresh.length || saved) serialize();
		render();
		var messages = [];
		if (saved) messages.push(t.saved.replace('%s', formatBytes(saved)));
		if (fresh.length) {
			var review = fresh.filter(i => i.review).length;
			messages.push(t.folderAdded.replace('%d', fresh.length), review ? t.analysedReview.replace('%d', review) : t.analysed);
		}
		status.textContent = messages.join(' ') || (existing ? t.unchanged : t.folderEmpty);
	}

	async function run(action) {
		if (textMode || busy) return;
		setBusy(true);
		status.textContent = log.textContent = '';
		try {
			await action();
		} catch (e) {
			status.textContent = e.message;
		} finally {
			setBusy(false);
		}
	}

	// ---------- Uploads, Media Library and folder sync ----------
	var picker = element('input');
	picker.type = 'file';
	picker.multiple = true;
	picker.hidden = true;
	picker.accept = '.jpg,.jpeg,.png,.webp,.avif';
	var btnUpload = button(t.upload, 'button-primary', function () { picker.click(); });
	function upload(files) {
		if (!files.length) return;
		run(async function () {
			await add(Array.from(files, file => ({ file: file, row: fileStatus(file.name) })));
			refreshFolders();
		});
	}
	picker.addEventListener('change', function () {
		upload(picker.files);
		picker.value = '';
	});
	root.addEventListener('dragover', function (e) {
		if (!e.dataTransfer.types.includes('Files')) return;
		e.preventDefault();
		e.dataTransfer.dropEffect = busy || textMode ? 'none' : 'copy';
		root.classList.toggle('is-dragging', !busy && !textMode);
	});
	root.addEventListener('dragleave', function (e) {
		if (!root.contains(e.relatedTarget)) root.classList.remove('is-dragging');
	});
	root.addEventListener('drop', function (e) {
		if (!e.dataTransfer.files.length) return;
		e.preventDefault();
		root.classList.remove('is-dragging');
		upload(e.dataTransfer.files);
	});

	var frame;
	var btnMedia = button(t.addMedia, '', function () {
		if (!frame) {
			frame = wp.media({
				title: t.mediaTitle,
				button: { text: t.mediaButton },
				library: { type: 'image' },
				multiple: 'add'
			});
			frame.on('open', function () {
				if (frame.content.mode() !== 'browse') frame.content.mode('browse');
			});
			frame.on('select', function () {
				var selection = frame.state().get('selection');
				var picked = selection.toJSON().map(a => ({ src: a.url, thumb: a.sizes?.thumbnail?.url }));
				selection.reset();
				run(() => add(picked));
			});
		}
		frame.open();
	});

	var folders = select(t.folder, [['', t.folder]]);
	var btnSync = button(t.sync, '', function () {
		run(async function () {
			var result = await scan({ folder: folders.value });
			await add(result.files.map(src => ({ src: src })));
		});
	});
	btnSync.disabled = true;
	folders.addEventListener('change', function () { btnSync.disabled = !folders.value; });
	var btnRefresh = button('', 'lg-bgm__refresh', refreshFolders);
	btnRefresh.setAttribute('aria-label', t.refresh);
	btnRefresh.title = t.refresh;
	var refreshIcon = element('span');
	refreshIcon.className = 'dashicons dashicons-update';
	btnRefresh.append(refreshIcon);
	async function scan(data) {
		var current = items.filter(i => i.src && local(i.src)).map(i => absolute(i.src));
		data.current = JSON.stringify(current);
		var result = await request('scan', data);
		var missing = new Set(result.missing);
		items.forEach(function (item) {
			if (item.src) item.missing = missing.has(absolute(item.src));
		});
		return result;
	}
	async function refreshFolders() {
		btnRefresh.disabled = true;
		try {
			var result = await scan({});
			var previous = folders.value;
			folders.length = 1;
			if (result.folders['']) folders.add(new Option(t.allFolders + ' (' + result.folders[''] + ')', '/'));
			for (var path in result.folders) {
				if (path) folders.add(new Option(path + ' (' + result.folders[path] + ')', path));
			}
			folders.value = previous;
			if (folders.selectedIndex < 0) folders.selectedIndex = 0;
			btnSync.disabled = !folders.value;
			if (!textMode && (result.missing.length || grid.querySelector('.lg-bgm__missing'))) render();
		} catch (e) {
			status.textContent = e.message;
		} finally {
			btnRefresh.disabled = false;
		}
	}

	var btnOptimise = button(t.optimise, '', function () {
		run(() => add(items.filter(i => i.src && local(i.src) && !i.missing), true));
	});
	var btnText = button(t.editText, 'lg-bgm__text-toggle', function () {
		textMode = !textMode;
		visual.disabled = textMode;
		root.classList.toggle('is-text', textMode);
		btnText.textContent = textMode ? t.editVisual : t.editText;
		status.textContent = log.textContent = '';
		if (textMode) return textarea.focus();
		var review = new Map(items.filter(i => i.review).map(i => [key(i.src), i.tone]));
		items = parse(textarea.value);
		items.forEach(function (i) {
			if (i.src && review.has(key(i.src))) i.review = review.get(key(i.src)) === i.tone;
		});
		resetFilters();
		render();
		refreshFolders();
	});
	var btnClear = button(t.clearAll, 'button-link-delete lg-bgm__clear', function () {
		if (!window.confirm(t.confirmClear)) return;
		items = items.filter(i => i.comment);
		changed();
	});

	// ---------- Search, filters and batch edits ----------
	var tones = [['', t.toneAny], ['light', t.toneLight], ['dark', t.toneDark]];
	var devices = [['', t.deviceAll], ['mobile', t.deviceMobile], ['desktop', t.deviceDesk]];
	var search = element('input');
	search.type = 'search';
	search.placeholder = t.search;
	search.setAttribute('aria-label', t.search);
	search.addEventListener('input', filterCards);
	search.addEventListener('keydown', function (e) {
		if (e.key === 'Enter') e.preventDefault();
	});
	var filters = element('div', 'filters');
	filters.append(search);
	var active = {};
	function chip(label, group, value) {
		var b = button(label, 'lg-bgm__chip', function () {
			if (active[group] === value) delete active[group];
			else active[group] = value;
			if (group === 'review' && active.review) {
				var unchecked = items.filter(i => i.src && !i.missing && i.review === undefined);
				if (unchecked.length) {
					run(async function () {
						await batch(unchecked, i => analyse(i, true));
						status.textContent = '';
						render();
					});
					return;
				}
			}
			filterCards();
		});
		b.group = group;
		b.value = value;
		filters.append(b);
	}
	tones.forEach(o => chip(o[1], 'tone', o[0]));
	devices.slice(1).forEach(o => chip(o[1], 'device', o[0]));
	chip(t.closeCall, 'review', 'yes');
	chip(t.parked, 'parked', 'yes');
	chip(t.missing, 'missing', 'yes');

	function resetFilters() {
		active = {};
		search.value = '';
	}

	var all = element('input');
	all.type = 'checkbox';
	var allLabel = element('label');
	allLabel.append(all, ' ' + t.selectAll);
	var bulk = element('div', 'bulk');
	var selected = element('span');
	var bulkTone = select(t.tone, [['', t.tone], ['any', t.toneAny], ...tones.slice(1)]);
	var bulkDevice = select(t.device, [['', t.device], ['any', t.deviceAll], ...devices.slice(1)]);
	var bulkWeight = weightInput('');
	var apply = button(t.apply, '', function () {
		if (!bulkWeight.reportValidity()) return;
		items.filter(i => i.selected).forEach(function (item) {
			if (bulkTone.value) {
				item.tone = bulkTone.value === 'any' ? undefined : bulkTone.value;
				item.review = false;
			}
			if (bulkDevice.value) item.device = bulkDevice.value === 'any' ? undefined : bulkDevice.value;
			if (bulkWeight.value !== '') item.weight = bulkWeight.value;
		});
		bulkTone.value = bulkDevice.value = bulkWeight.value = '';
		changed();
	});
	var removeMany = button(t.removeMany, 'button-link-delete', function () {
		var n = items.filter(i => i.selected).length;
		if (!window.confirm(t.confirmMany.replace('%d', n))) return;
		items = items.filter(i => !i.selected);
		changed();
	});
	bulk.append(selected, bulkTone, bulkDevice, bulkWeight, apply, removeMany);
	all.addEventListener('change', function () {
		for (var li of grid.children) {
			if (!li.hidden) li.item.selected = li.checkbox.checked = all.checked;
		}
		updateSelection();
	});
	function updateSelection() {
		var n = items.filter(i => i.selected).length;
		var total = grid.querySelectorAll('li:not([hidden])').length;
		all.checked = n > 0 && n === total;
		all.indeterminate = n > 0 && n < total;
		all.disabled = !total;
		bulk.hidden = !n;
		selected.textContent = t.selected.replace('%d', n);
		if (!n) bulkTone.value = bulkDevice.value = bulkWeight.value = '';
	}

	function repeats() {
		var worlds = new Set();
		return items.filter(function (item) {
			if (!item.src || Number(item.weight) === 0) return false;
			var match = fileName(item.src).match(/wrld_[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}/i);
			if (!match) return false;
			var id = match[0].toLowerCase();
			if (worlds.has(id)) return (item.weight ?? 1) > 0.4;
			worlds.add(id);
			return false;
		});
	}
	var btnRepeats = button('', '', function () {
		repeats().forEach(function (i) { i.weight = '0.4'; });
		changed();
	});
	btnRepeats.title = t.repeatsHint;

	function filterCards() {
		var query = search.value.toLowerCase().trim();
		var visible = 0;
		filters.querySelectorAll('button').forEach(function (b) {
			b.setAttribute('aria-pressed', String(active[b.group] === b.value));
		});
		for (var li of grid.children) {
			var i = li.item;
			li.hidden = ('tone' in active && (i.tone || '') !== active.tone) ||
				(active.device && active.device !== i.device) ||
				(active.review && !i.review) || (active.parked && Number(i.weight) !== 0) ||
				(active.missing && !i.missing) || !li.filename.includes(query);
			if (li.hidden) i.selected = li.checkbox.checked = false;
			else visible++;
		}
		var total = grid.children.length;
		count.textContent = t.count.replace('%d', visible < total ? visible + ' / ' + total : total);
		empty.textContent = total ? t.noResults : t.empty;
		empty.hidden = !!visible;
		root.classList.toggle('is-empty', !total);
		updateSelection();
	}

	function changed() {
		serialize();
		render();
	}

	// Match the boot picker's first draw, before session reuse or failed-image exclusions.
	var picks = element('details', 'picks');
	var columns = element('div', 'columns');
	var rotation = document.getElementById('liquid_glass_bg_rotate');
	var fallback = document.getElementById('liquid_glass_page_background_url');
	picks.append(element('summary', '', t.preview), element('p', '', t.previewHelp), columns);
	picks.addEventListener('toggle', renderPicks);
	rotation.addEventListener('change', renderPicks);
	fallback.addEventListener('change', renderPicks);

	function draw(tone, device) {
		if (rotation.value !== 'hourly' && rotation.value !== 'daily') return Math.random();
		var date = new Date();
		var bucket = [date.getFullYear(), date.getMonth(), date.getDate()];
		if (rotation.value === 'hourly') bucket.push(date.getHours());
		var seed = bucket.join('-') + '|' + tone + '|' + device;
		var hash = 2166136261;
		for (var i = 0; i < seed.length; i++) {
			hash = Math.imul(hash ^ seed.charCodeAt(i), 16777619);
		}
		return ((hash >>> 0) % 100000) / 100000;
	}

	function renderPicks() {
		if (!picks.open || textMode) return;
		var weight = i => Math.min(1000, Number(i.weight ?? 1));
		var list = items.filter(i => i.src && weight(i) > 0);
		if (!list.length) list.push({ src: fallback.value.trim() || C.defaultUrl });
		var percent = new Intl.NumberFormat(undefined, { style: 'percent', maximumSignificantDigits: 3 });
		columns.replaceChildren();
		for (var [tone, scheme] of tones.slice(1)) {
			for (var device of ['mobile', 'desktop']) {
				var eligible = list.filter(i => !i.device || i.device === device);
				var matched = eligible.filter(i => !i.tone || i.tone === tone);
				var pool = matched.length ? matched : eligible;
				if (!pool.length) pool = [list[0]];
				var total = pool.reduce((sum, i) => sum + weight(i), 0);
				var roll = draw(tone, device) * total;
				var winner = pool.find(i => (roll -= weight(i)) < 0) || pool[pool.length - 1];
				var column = element('div');
				var title = scheme + ' · ' + (device === 'mobile' ? t.phone : t.desktop);
				var img = element('img');
				img.src = winner.thumb || preview(winner.src);
				img.alt = '';
				var odds = element('ul', 'odds');
				odds.tabIndex = 0;
				odds.setAttribute('aria-label', title);
				for (var item of [winner, ...pool.filter(i => i !== winner)]) {
					var row = element('li');
					row.title = item.src;
					row.append(element('span', '', fileName(item.src)), element('strong', '', percent.format(weight(item) / total)));
					odds.append(row);
				}
				column.append(element('strong', '', title), img, odds);
				columns.append(column);
			}
		}
	}

	function card(item) {
		var li = element('li', 'item');
		var filename = fileName(item.src);
		var checkbox = element('input', 'check');
		checkbox.type = 'checkbox';
		checkbox.checked = !!item.selected;
		checkbox.setAttribute('aria-label', filename);
		checkbox.addEventListener('change', function () {
			item.selected = checkbox.checked;
			updateSelection();
		});
		li.item = item;
		li.filename = filename.toLowerCase();
		li.checkbox = checkbox;
		var thumb = element('div', 'thumb');
		if (item.missing) {
			li.classList.add('is-broken');
			thumb.append(element('span', 'missing', t.missing));
		} else {
			var img = element('img');
			img.alt = '';
			img.loading = 'lazy';
			img.decoding = 'async';
			img.addEventListener('error', function () { li.classList.add('is-broken'); });
			img.src = item.thumb || preview(item.src);
			thumb.append(img);
		}
		var name = element('div', 'name', filename);
		name.title = item.src;
		var tone = select(t.tone, tones, item.tone);
		var device = select(t.device, devices, item.device);
		var wlabel = element('label', 'weight', t.weight);
		var weight = weightInput(item.weight ?? '1');
		wlabel.append(weight);
		weight.addEventListener('input', function () {
			item.weight = weight.value || undefined;
			serialize();
		});
		li.addEventListener('change', function (e) {
			if (e.target === checkbox) return;
			if (e.target === tone) {
				item.tone = tone.value;
				item.review = false;
				li.classList.remove('is-review');
			}
			if (e.target === device) item.device = device.value;
			serialize();
			renderPicks();
			filterCards();
			updateRepeats();
		});
		var remove = button('×', 'lg-bgm__remove', function () {
			items.splice(items.indexOf(item), 1);
			changed();
		});
		remove.setAttribute('aria-label', t.remove + ' ' + filename);
		remove.title = t.remove;
		li.append(thumb, checkbox, remove, name, tone, device, wlabel);
		if (item.review) li.classList.add('is-review');
		return li;
	}

	function updateRepeats() {
		var n = repeats().length;
		btnRepeats.hidden = !n;
		btnRepeats.textContent = t.repeats.replace('%d', n);
	}

	function render() {
		grid.replaceChildren(...items.filter(i => i.src).map(card));
		renderPicks();
		updateRepeats();
		filterCards();
	}

	var drop = element('div', 'drop');
	drop.append(picker, btnUpload, btnMedia, element('span', '', t.drop), btnText);
	bar.append(folders, btnRefresh, btnSync, btnOptimise, btnRepeats);
	var toolbar = element('div', 'toolbar');
	toolbar.append(allLabel, count, btnClear);
	var note = element('p', 'note', t.autoNote);
	visual.append(bar, log, status, picks, filters, toolbar, bulk, empty, grid, note);
	root.append(drop, visual);
	textarea.parentNode.insertBefore(root, textarea);
	root.append(textarea);
	textarea.rows = 12;
	textarea.classList.add('code', 'lg-bgm__textarea');
	items = parse(textarea.value);
	render();
	refreshFolders();
})();
