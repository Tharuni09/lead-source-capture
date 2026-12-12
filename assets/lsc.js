/*!
 * Lead Source Capture
 * Remembers where a visitor came from (ad click IDs, UTM tags, landing page,
 * referrer) and sends it along with every form submission.
 */
(function (root, factory) {
	var api = factory();
	if (typeof module === 'object' && module.exports) {
		module.exports = api; // Node, for tests.
	} else {
		root.LSC = api;
		api.boot(root);
	}
})(typeof window !== 'undefined' ? window : this, function () {
	'use strict';

	var PARAMS = [
		'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat_id',
		'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id'
	];
	var COOKIE = 'lsc_touch';
	var MAX_LEN = 300;

	function clip(v) {
		v = String(v == null ? '' : v);
		return v.length > MAX_LEN ? v.slice(0, MAX_LEN) : v;
	}

	function hostOf(url) {
		var m = /^[a-z][a-z0-9+.-]*:\/\/([^\/?#:]+)/i.exec(url || '');
		return m ? m[1].toLowerCase().replace(/^www\./, '') : '';
	}

	function parseQuery(search) {
		var out = {};
		(search || '').replace(/^\?/, '').split('&').forEach(function (pair) {
			if (!pair) return;
			var i = pair.indexOf('=');
			var k = i < 0 ? pair : pair.slice(0, i);
			var v = i < 0 ? '' : pair.slice(i + 1);
			try {
				k = decodeURIComponent(k.replace(/\+/g, ' ')).toLowerCase();
				v = decodeURIComponent(v.replace(/\+/g, ' '));
			} catch (e) { return; }
			if (PARAMS.indexOf(k) > -1 && v && !(k in out)) out[k] = clip(v);
		});
		return out;
	}

	/**
	 * Builds a "touch" for this page view, or returns null when the visit
	 * carries no source information (internal navigation or a direct visit).
	 */
	function touchFromPage(href, search, referrer) {
		var params = parseQuery(search);
		var refHost = hostOf(referrer);
		var external = !!refHost && refHost !== hostOf(href);
		if (!Object.keys(params).length && !external) return null;
		var t = params;
		t.landing_page = clip(String(href || '').split('#')[0]);
		t.referrer = external ? clip(referrer) : '';
		t.ts = new Date().toISOString();
		return t;
	}

	/** First touch is kept forever (until the cookie expires); last touch is replaced. */
	function merge(state, touch) {
		state = state || {};
		if (!touch) return state;
		return { f: state.f || touch, l: touch };
	}

	function readCookie(doc) {
		var m = new RegExp('(?:^|; )' + COOKIE + '=([^;]*)').exec(doc.cookie || '');
		if (!m) return null;
		try { return JSON.parse(decodeURIComponent(m[1])); } catch (e) { return null; }
	}

	function writeCookie(doc, state, days, secure) {
		var exp = new Date(Date.now() + days * 864e5).toUTCString();
		doc.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(state)) +
			'; expires=' + exp + '; path=/; SameSite=Lax' + (secure ? '; Secure' : '');
	}

	// ---- Browser-only below -------------------------------------------------

	var state = null;
	var w = null;

	function setHidden(form, name, value) {
		var el = form.querySelector('input[type="hidden"][name="' + name + '"]');
		if (!el) {
			el = form.ownerDocument.createElement('input');
			el.type = 'hidden';
			el.name = name;
			form.appendChild(el);
		}
		el.value = value;
	}

	/**
	 * Fills form-builder fields you created yourself, so values also land in the
	 * form plugin's own entries. Mark a field (or its wrapper) with the CSS class
	 * "lsc-gclid", "lsc-utm_campaign", "lsc-landing_page" … for last touch,
	 * or "lsc-first-gclid" … for first touch. Inputs named exactly "gclid",
	 * "utm_source" etc. are filled too.
	 */
	function fillMappedFields(scope) {
		if (!state) return;
		var keys = PARAMS.concat(['landing_page', 'referrer']);
		keys.forEach(function (k) {
			[['l', 'lsc-' + k], ['f', 'lsc-first-' + k]].forEach(function (pair) {
				var touch = state[pair[0]];
				var val = touch && touch[k];
				if (!val) return;
				var sel = 'input.' + pair[1] + ', .' + pair[1] + ' input, input[data-lsc="' + pair[1].slice(4) + '"]';
				if (pair[0] === 'l') sel += ', input[name="' + k + '"]';
				var nodes = scope.querySelectorAll(sel);
				for (var i = 0; i < nodes.length; i++) {
					if (!nodes[i].value) nodes[i].value = val;
				}
			});
		});
	}

	function prepareForm(form) {
		if (!state || !form || form.tagName !== 'FORM') return;
		setHidden(form, 'lsc_first', JSON.stringify(state.f || {}));
		setHidden(form, 'lsc_last', JSON.stringify(state.l || {}));
		fillMappedFields(form);
	}

	function prepareAll(doc) {
		var forms = doc.getElementsByTagName('form');
		for (var i = 0; i < forms.length; i++) prepareForm(forms[i]);
	}

	function persist() {
		var cfg = w.lscConfig || {};
		if (cfg.requireConsent && !w.__lscConsent) return;
		writeCookie(w.document, state, cfg.cookieDays || 90, w.location.protocol === 'https:');
	}

	function boot(win) {
		w = win;
		var doc = w.document;
		state = merge(readCookie(doc), touchFromPage(w.location.href, w.location.search, doc.referrer));
		if (!state.l) state = null; // Nothing known yet: stay out of the way.
		if (state) persist();

		// Runs before form plugins serialize their data, including AJAX forms.
		doc.addEventListener('submit', function (e) { prepareForm(e.target); }, true);

		var ready = function () {
			prepareAll(doc);
			if (w.MutationObserver) {
				new w.MutationObserver(function () { prepareAll(doc); })
					.observe(doc.body, { childList: true, subtree: true });
			}
		};
		if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', ready);
		else ready();
	}

	return {
		PARAMS: PARAMS,
		parseQuery: parseQuery,
		touchFromPage: touchFromPage,
		merge: merge,
		boot: boot,
		/** Current attribution: { f: firstTouch, l: lastTouch } or null. */
		get: function () { return state; },
		/** Call from your consent banner when "Require consent" is on. */
		consent: function () {
			if (!w) return;
			w.__lscConsent = true;
			if (state) persist();
		}
	};
});
