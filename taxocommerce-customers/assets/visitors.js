/* Browser-owned browsing memory. No individual history is uploaded. */
(function () {
	"use strict";
	var cfg = window.tccustVisitorConfig;
	if (!cfg || !cfg.cookie || !cfg.choice) { return; }
	var key = "tccust_visitor_recent_v1", days = 90, ttl = days * 86400;
	var idle = 1800, maxSessions = 1000000, cleared = false;

	function cookie(name) {
		try {
			var entries = document.cookie.split(";");
			for (var i = 0; i < entries.length; i++) {
				var entry = entries[i].trim();
				if (entry.indexOf(name + "=") === 0) {
					try { return decodeURIComponent(entry.slice(name.length + 1)); }
					catch (error) { return ""; }
				}
			}
		} catch (error) {}
		return null;
	}
	function write(name, value, age) {
		try {
			document.cookie = name + "=" + encodeURIComponent(value) + "; Max-Age=" + age +
				"; Path=/; SameSite=Lax" + (location.protocol === "https:" ? "; Secure" : "");
			return age ? cookie(name) === value : cookie(name) === null;
		} catch (error) { return false; }
	}
	function permissions() {
		var deny = { memory: false, statistics: false }, fields;
		if (cfg.mode === "insights") {
			// Confirmed consent only: pending decisions always deny optional purposes.
			if (cookie("tci_consent_pending") !== null) { return deny; }
			fields = (cookie("tci_consent") || "").split("|");
			if (fields.length !== 5 || fields[0] !== "1" ||
				fields[1] !== String(cfg.insightsRevision) ||
				!fields.slice(2).every(function (v) { return /^[01]$/.test(v); })) { return deny; }
			return { memory: fields[4] === "1", statistics: fields[4] === "1" && fields[2] === "1" };
		}
		if (cfg.mode === "standalone") {
			fields = (cookie(cfg.choice) || "").split("|");
			if (fields.length !== 4 || fields[0] !== "1" || fields[1] !== cfg.scope ||
				!fields.slice(2).every(function (v) { return /^[01]$/.test(v); })) { return deny; }
			return { memory: fields[2] === "1", statistics: fields[2] === "1" && fields[3] === "1" };
		}
		return deny;
	}
	function now() { return Math.floor(Date.now() / 1000); }
	function summary(at) {
		var parts = (cookie(cfg.cookie) || "").split("|");
		if (parts.length !== 6 || parts[0] !== "1" || parts[1] !== cfg.scope ||
			!/^\d{1,10}$/.test(parts[2]) || !/^\d{1,10}$/.test(parts[3]) ||
			!/^\d{1,7}$/.test(parts[4]) || !/^[01]$/.test(parts[5])) { return null; }
		var first = Number(parts[2]), last = Number(parts[3]), sessions = Number(parts[4]);
		if (first <= 0 || first > last || last > at + 120 || last < at - ttl ||
			sessions < 1 || sessions > maxSessions) { return null; }
		return { first_seen: first, last_seen: last, sessions: sessions,
			returning: sessions > 1, reported: parts[5] === "1" };
	}
	function saveSummary(s) {
		return write(cfg.cookie, ["1", cfg.scope, s.first_seen, s.last_seen,
			s.sessions, s.reported ? "1" : "0"].join("|"), ttl);
	}
	function ids(rows, at, limit) {
		if (!Array.isArray(rows)) { return []; }
		var found = {};
		return rows.slice(0, limit * 2).filter(function (row) {
			if (!row || !Number.isSafeInteger(row.id) || row.id <= 0 ||
				!Number.isSafeInteger(row.at) || row.at < at - ttl || row.at > at + 120 ||
				found[row.id]) { return false; }
			found[row.id] = true;
			return true;
		}).slice(0, limit).map(function (row) { return { id: row.id, at: row.at }; });
	}
	function recent(at) {
		var value = {};
		try { value = JSON.parse(window.localStorage.getItem(key) || "{}") || {}; } catch (error) {}
		if (value.scope !== cfg.scope) { value = {}; }
		return { scope: cfg.scope, products: ids(value.products, at, 20),
			categories: ids(value.categories, at, 10) };
	}
	function add(rows, id, at, limit) {
		if (Number.isSafeInteger(id) && id > 0) {
			rows = [{ id: id, at: at }].concat(rows.filter(function (row) { return row.id !== id; }));
		}
		return rows.slice(0, limit);
	}
	function clearHistory() {
		write(cfg.cookie, "", 0);
		try { window.localStorage.removeItem(key); } catch (error) {}
	}
	function endpoint() {
		try {
			var url = new URL(cfg.endpoint, location.href);
			return url.origin === location.origin ? url.href : null;
		} catch (error) { return null; }
	}
	function touch() {
		var allowed = permissions();
		if (!allowed.memory) { clearHistory(); return; }
		if (cleared) { return; }
		var at = now(), s = summary(at);
		if (!s) {
			// The profile expired, was deleted or is for a different consent revision.
			clearHistory();
			s = { first_seen: at, last_seen: at, sessions: 1, returning: false, reported: false };
		} else if (at - s.last_seen >= idle) {
			s.sessions = Math.min(maxSessions, s.sessions + 1);
			s.returning = true;
			s.reported = false;
		}
		s.last_seen = Math.max(at, s.last_seen);
		var url = allowed.statistics && !s.reported && typeof window.fetch === "function" ? endpoint() : null;
		// Best effort, at most one attempt per remembered session. Persist the marker
		// before sending. No retry queue, no identifier or browsing list in POST.
		if (url) { s.reported = true; }
		if (!saveSummary(s)) { return; }
		var list = recent(at);
		list.products = add(list.products, Number(cfg.product), at, 20);
		list.categories = add(list.categories, Number(cfg.category), at, 10);
		try { window.localStorage.setItem(key, JSON.stringify(list)); } catch (error) {}
		if (url) {
			try {
				window.fetch(url, { method: "POST", credentials: "same-origin", keepalive: true,
					headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
					body: "action=tccust_visitor_count&nonce=" + encodeURIComponent(cfg.nonce || "")
				}).catch(function () {});
			} catch (error) {}
		}
	}
	function snapshot() {
		if (!permissions().memory || cleared) { return null; }
		var at = now(), s = summary(at);
		if (!s) { return null; }
		var list = recent(at);
		return { first_seen: s.first_seen, last_seen: s.last_seen, sessions: s.sessions,
			returning: s.returning, products: list.products.map(function (row) { return row.id; }),
			categories: list.categories.map(function (row) { return row.id; }) };
	}
	// Deliberately read-only and optional. No global unique ID or individual SQL lookup.
	window.TaxoCommerceCustomersVisitor = Object.freeze({ getSnapshot: snapshot });
	function start() {
		var controls = document.getElementById("tccust-visitor-controls");
		var memory = document.getElementById("tccust-visitor-memory");
		var statistics = document.getElementById("tccust-visitor-statistics");
		var save = document.getElementById("tccust-visitor-save");
		var clear = document.getElementById("tccust-visitor-clear");
		var status = document.getElementById("tccust-visitor-status");
		if (cfg.mode !== "standalone") { write(cfg.choice, "", 0); }
		if (controls && (cfg.mode === "standalone" || cfg.mode === "insights")) { controls.hidden = false; }
		if (memory && statistics && save && cfg.mode === "standalone") {
			var p = permissions();
			memory.checked = p.memory;
			statistics.checked = p.statistics;
			statistics.disabled = !memory.checked;
			memory.addEventListener("change", function () {
				statistics.disabled = !memory.checked;
				if (!memory.checked) { statistics.checked = false; }
			});
			save.addEventListener("click", function () {
				var value = ["1", cfg.scope, memory.checked ? "1" : "0",
					memory.checked && statistics.checked ? "1" : "0"].join("|");
				var ok = write(cfg.choice, value, ttl);
				cleared = false;
				if (ok) { touch(); } else { clearHistory(); }
				if (status) { status.textContent = ok ? (cfg.savedText || "") : (cfg.errorText || ""); }
			});
		}
		if (clear) {
			clear.addEventListener("click", function () {
				cleared = true;
				clearHistory();
				if (status) { status.textContent = cfg.clearedText || ""; }
			});
		}
		touch();
		window.addEventListener("pageshow", function (event) {
			if (event.persisted) { touch(); }
		});
		document.addEventListener("visibilitychange", function () {
			if (document.visibilityState === "visible") { touch(); }
		});
		// Optional WP Consent API signal. Re-read permissions; never trust event payload.
		document.addEventListener("wp_listen_for_consent_change", touch);
		if (cfg.mode === "insights") {
			// On supported browsers, respond to a confirmed cookie change without a reload.
			if (window.cookieStore && typeof window.cookieStore.addEventListener === "function") {
				window.cookieStore.addEventListener("change", function (event) {
					var changes = (event.changed || []).concat(event.deleted || []);
					if (changes.some(function (c) { return c.name === "tci_consent" || c.name === "tci_consent_pending"; })) { touch(); }
				});
			}
			// Older browsers: withdrawal clears local memory at the moment the banner
			// changes its cookies. Newly confirmed choices take effect on next navigation.
			document.addEventListener("click", function (event) {
				var target = event.target;
				if (target && typeof target.closest === "function" &&
					target.closest('#tci-consent-banner [data-tci-consent="accept"], #tci-consent-banner [data-tci-consent="reject"], #tci-consent-banner [data-tci-consent="save"]')) {
					window.setTimeout(touch, 0);
				}
			});
		}
	}
	if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", start); }
	else { start(); }
}());
