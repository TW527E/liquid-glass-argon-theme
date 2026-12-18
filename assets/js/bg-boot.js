/*
 * Liquid Glass background boot. Inlined right after the .lg-bg markup so the image is chosen
 * before the first paint: a page that reuses the stored pick shows it at once, with no fade, so
 * navigating between pages never flashes the backdrop colour.
 *
 * window.LG_BG (printed by inc/background.php):
 *   mode     "list" | "remote"
 *   list     [{ src, tone?: "light"|"dark", device?: "mobile"|"desktop", weight?: number }]
 *   rotate   "session" | "page" | "hourly" | "daily"
 *   hash     changes whenever the admin settings change, so old picks are dropped
 *
 * Exposes window.LGBG for src/background.ts (later swaps, shuffle, theme/device changes).
 */
(function () {
	var C = window.LG_BG;
	var img = document.querySelector('.lg-bg__img');
	if (!C || !img) return;

	var mq = window.matchMedia('(max-width: 959px)');
	var KEY = 'lg-bg:' + C.hash;
	var store = null;
	try {
		store = C.rotate === 'session' ? window.sessionStorage : (C.rotate === 'page' ? null : window.localStorage);
	} catch (e) {
		store = null;
	}

	function tone() {
		var t = document.documentElement.dataset.theme;
		if (t === 'light' || t === 'dark') return t;
		return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
	}
	function device() {
		return mq.matches ? 'mobile' : 'desktop';
	}
	function fits(i) {
		return !i.device || i.device === device();
	}
	function weight(i) {
		return Math.max(i.weight == null ? 1 : Number(i.weight) || 0, 0);
	}
	function bucket() {
		var d = new Date();
		if (C.rotate === 'hourly') return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate() + '-' + d.getHours();
		if (C.rotate === 'daily') return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate();
		return 's';
	}
	/* Hourly/daily picks are seeded by the time bucket: every visitor sees the same image. */
	function rng(exclude) {
		if ((C.rotate !== 'hourly' && C.rotate !== 'daily') || exclude) return Math.random();
		var s = bucket() + '|' + tone() + '|' + device();
		var h = 2166136261;
		for (var i = 0; i < s.length; i++) {
			h ^= s.charCodeAt(i);
			h = Math.imul(h, 16777619);
		}
		return ((h >>> 0) % 100000) / 100000;
	}
	/** Images this layout may show at random: right device and a positive weight. */
	function eligible(exclude) {
		return C.list.filter(function (i) {
			return fits(i) && weight(i) > 0 && !(exclude && exclude.indexOf(i.src) !== -1);
		});
	}
	/** Whether something better than a wrong-tone image exists: a matching or neutral one. */
	function hasTone(t) {
		return eligible().some(function (i) { return !i.tone || i.tone === t; });
	}
	/**
	 * Weighted pick, preferring the current colour scheme. exclude: a URL or a list of URLs not to
	 * pick (the current one for shuffle, or images that failed to load). Returns null when nothing
	 * else fits, so shuffle keeps the current image and the caller can fall back.
	 */
	function pick(exclude) {
		if (typeof exclude === 'string') exclude = [exclude];
		var t = tone();
		var usable = eligible(exclude);
		if (!usable.length) {
			if (exclude && exclude.length) return null;
			// Nothing positive for this layout: any image for this layout, then anything at all.
			usable = C.list.filter(fits);
			if (!usable.length) usable = C.list.slice();
			return usable[0] || null;
		}
		var matched = usable.filter(function (i) { return !i.tone || i.tone === t; });
		var pool = matched.length ? matched : usable;
		var total = pool.reduce(function (sum, i) { return sum + weight(i); }, 0);
		var roll = rng(exclude && exclude.length) * total;
		for (var k = 0; k < pool.length; k++) {
			roll -= weight(pool[k]);
			if (roll < 0) return pool[k];
		}
		return pool[pool.length - 1];
	}
	/** Whether a stored or current image still suits the current tone and layout. */
	function suits(r) {
		if (!r || !r.src) return false;
		if (r.remote) {
			// Remote picks are not list-swapped; once tone is known, honour theme changes.
			if (r.tone && r.tone !== tone() && hasTone(tone())) return false;
			return true;
		}
		if (r.device && r.device !== device()) return false;
		if (r.tone && r.tone !== tone() && hasTone(tone())) return false;
		return true;
	}
	function read() {
		if (!store) return null;
		try {
			var r = JSON.parse(store.getItem(KEY) || 'null');
			if (!r || r.b !== bucket() || !suits(r)) return null;
			return r;
		} catch (e) {
			return null;
		}
	}
	function save(r) {
		if (!store || !r || r.persist === false) return;
		try {
			var copy = {};
			for (var k in r) if (Object.prototype.hasOwnProperty.call(r, k)) copy[k] = r[k];
			copy.b = bucket();
			store.setItem(KEY, JSON.stringify(copy));
		} catch (e) { /* storage full or blocked */ }
	}
	function clear() {
		try {
			if (store) store.removeItem(KEY);
		} catch (e) { /* ignore */ }
	}
	function crossOrigin(src) {
		try {
			return new URL(src, document.baseURI).origin !== location.origin;
		} catch (e) {
			return true;
		}
	}
	function setSrc(src) {
		if (crossOrigin(src)) img.crossOrigin = 'anonymous';
		else img.removeAttribute('crossorigin');
		img.src = src;
	}

	// One continuous drift across page loads (50s alternate = 100s cycle), so the image never jumps.
	img.style.animationDelay = (-(Date.now() % 100000) / 1000) + 's';

	var current = read();
	var instant = !!current;
	if (!current && C.mode !== 'remote') {
		current = pick();
		save(current);
	}
	if (current) {
		var html = document.documentElement;
		var bootAt = Date.now();
		// The wallpaper's colour, before the first paint: no flash of the browser's own base colour.
		if (/^#[0-9a-f]{6}$/i.test(current.avg || '')) html.style.backgroundColor = current.avg;
		setSrc(current.src);
		// Assume cache-hit until proven slow: no opacity transition during the first paint window.
		if (!instant) html.classList.add('lg-bg-instant');
		if (!instant && img.complete && img.naturalWidth > 0) instant = true;

		function reveal() {
			if (img.classList.contains('is-loaded')) return;
			if (!img.complete || !img.naturalWidth) return;
			if (typeof img.decode === 'function') {
				img.decode().then(mark, mark);
			} else {
				mark();
			}
		}
		function mark() {
			if (img.classList.contains('is-loaded')) return;
			if (!img.naturalWidth) return;
			img.classList.add('is-loaded');
			html.classList.remove('lg-bg-wait');
			instant = html.classList.contains('lg-bg-instant');
		}
		function allowFadeIn() {
			if (img.classList.contains('is-loaded')) return;
			html.classList.remove('lg-bg-instant');
			html.classList.add('lg-bg-intro');
		}

		if (instant) {
			img.decoding = 'sync';
			mark();
			html.classList.add('lg-bg-instant');
			if (!img.complete) html.classList.add('lg-bg-wait');
		} else {
			reveal();
			if (!img.classList.contains('is-loaded')) {
				img.addEventListener('load', reveal, { once: true });
				img.addEventListener('error', function () {
					html.classList.remove('lg-bg-instant', 'lg-bg-intro');
				}, { once: true });
				// Truly uncached loads get a short fade; cached disk hits reveal before this fires.
				window.setTimeout(function () {
					if (!img.classList.contains('is-loaded') && Date.now() - bootAt > 120) allowFadeIn();
				}, 120);
				var polls = 0;
				var poll = function () {
					reveal();
					if (img.classList.contains('is-loaded') || polls++ > 240) return;
					requestAnimationFrame(poll);
				};
				requestAnimationFrame(poll);
				if (!img.complete) html.classList.add('lg-bg-wait');
			}
		}
	}

	window.LGBG = {
		config: C,
		current: current,
		instant: instant,
		tone: tone,
		device: device,
		fits: fits,
		hasTone: hasTone,
		suits: suits,
		pick: pick,
		read: read,
		save: save,
		clear: clear,
		media: mq
	};
})();
