/* Offline browser regression. Run: node tests/visitors-browser-smoke.js */
"use strict";
var fs = require("node:fs"), path = require("node:path");
var src = fs.readFileSync(path.join(__dirname, "../assets/visitors.js"), "utf8");
var passed = 0, baseTime = 1796720000;
function check(ok, message) { if (!ok) { throw new Error(message); } passed++; }
function page(state, options) {
	state = state || { cookies: {}, storage: {}, requests: [], at: baseTime };
	options = options || {};
	var config = Object.assign({ mode: "standalone", scope: "s-1", insightsRevision: 0,
		cookie: "tccust_visit", choice: "tccust_visitor_choice",
		product: 100, category: 0, endpoint: "https://shop.test/wp-admin/admin-ajax.php", nonce: "fixture" }, options.config || {});
	var listeners = {}, nodes = {};
	function node() {
		return { hidden: true, checked: false, disabled: false, callbacks: {},
			addEventListener: function (name, fn) { this.callbacks[name] = fn; } };
	}
	["controls", "memory", "statistics", "save", "clear", "status"].forEach(function (name) { nodes["tccust-visitor-" + name] = node(); });
	var doc = { readyState: "complete", visibilityState: "visible",
		getElementById: function (id) { return nodes[id] || null; },
		addEventListener: function (name, fn) { listeners[name] = fn; } };
	Object.defineProperty(doc, "cookie", { get: function () {
		return Object.keys(state.cookies).map(function (k) { return k + "=" + state.cookies[k]; }).join("; ");
	}, set: function (v) {
		if (options.blockCookies) { return; }
		var pair = v.split(";")[0].split("=");
		if (v.indexOf("Max-Age=0;") !== -1) { delete state.cookies[pair[0]]; }
		else { state.cookies[pair[0]] = pair[1]; }
	}});
	var loc = { protocol: "https:", origin: "https://shop.test", href: "https://shop.test/product" };
	var win = { tccustVisitorConfig: config,
		localStorage: {
			getItem: function (k) { if (options.blockStorage) { throw new Error("blocked"); } return state.storage[k] || null; },
			setItem: function (k, v) { if (options.blockStorage) { throw new Error("blocked"); } state.storage[k] = v; },
			removeItem: function (k) { if (options.blockStorage) { throw new Error("blocked"); } delete state.storage[k]; }
		},
		fetch: function (url, args) { state.requests.push({ url: url, args: args }); return { catch: function () {} }; },
		addEventListener: function (name, fn) { listeners[name] = fn; },
		setTimeout: function (fn) { fn(); }
	};
	function MockURL(value) {
		this.href = value;
		this.origin = /^https:\/\/[^/]+/.exec(value)[0];
	}
	new Function("window", "document", "location", "Date", "URL", src)(win, doc, loc,
		{ now: function () { return state.at * 1000; } }, MockURL);
	return { state: state, nodes: nodes, api: win.TaxoCommerceCustomersVisitor, listeners: listeners,
		choose: function (memory, stats) {
			nodes["tccust-visitor-memory"].checked = memory;
			nodes["tccust-visitor-memory"].callbacks.change();
			nodes["tccust-visitor-statistics"].checked = stats;
			nodes["tccust-visitor-save"].callbacks.click();
		},
		clear: function () { nodes["tccust-visitor-clear"].callbacks.click(); } };
}
var p = page();
check(p.api.getSnapshot() === null && !p.state.requests.length && !p.state.cookies.tccust_visit, "no capture before opt-in");
p.choose(true, false);
check(p.api.getSnapshot().sessions === 1 && p.api.getSnapshot().products[0] === 100 && !p.state.requests.length, "local-only permission");
p.choose(true, true);
check(p.state.requests.length === 1 && p.state.requests[0].args.body === "action=tccust_visitor_count&nonce=fixture", "only action and nonce sent");
var state = p.state;
state.at += 60;
p = page(state, { config: { product: 101, category: 8 } });
check(p.api.getSnapshot().sessions === 1 && state.requests.length === 1, "same session no extra request");
check(p.api.getSnapshot().products.join(",") === "101,100" && p.api.getSnapshot().categories[0] === 8, "recent products and category");
state.at += 1800;
p = page(state);
check(p.api.getSnapshot().returning && p.api.getSnapshot().sessions === 2 && state.requests.length === 2, "return visit after inactivity");
for (var i = 0; i < 30; i++) { state.at++; p = page(state, { config: { product: 200 + i, category: 300 + i } }); }
check(p.api.getSnapshot().products.length === 20 && p.api.getSnapshot().categories.length === 10 && state.requests.length === 2, "history bounded without per-page SQL requests");
var copy = p.api.getSnapshot(); copy.products.push(999);
check(p.api.getSnapshot().products.length === 20, "read-only snapshot copies");
p.clear();
check(p.api.getSnapshot() === null && !state.cookies.tccust_visit && !Object.keys(state.storage).length, "visitor can clear history");
p = page(state);
p.choose(false, false);
check(p.api.getSnapshot() === null && !state.cookies.tccust_visit, "withdrawal clears local history");
p = page(); p.choose(true, true);
p.state.at += 90 * 86400 + 1;
p = page(p.state);
check(p.api.getSnapshot().sessions === 1 && p.api.getSnapshot().products.length === 1, "expired history starts fresh");

p = page(null, { blockCookies: true }); p.choose(true, true);
check(p.api.getSnapshot() === null && !p.state.requests.length, "blocked cookie storage fails closed");
p = page(null, { blockStorage: true }); p.choose(true, true);
check(p.api.getSnapshot().products.length === 0 && p.state.requests.length === 1, "unavailable localStorage does not block navigation");
p = page(null, { config: { endpoint: "https://other.test/ajax" } }); p.choose(true, true);
check(p.api.getSnapshot().sessions === 1 && !p.state.requests.length, "cross-origin aggregate endpoint refused");

var insight = { cookies: { tci_consent: encodeURIComponent("1|7|1|0|1") }, storage: {}, requests: [], at: baseTime };
var ic = { mode: "insights", scope: "i-1-7", insightsRevision: 7 };
p = page(insight, { config: ic });
check(p.api.getSnapshot().sessions === 1 && insight.requests.length === 1, "optional Insights confirmed preferences and statistics");
insight.cookies.tci_consent_pending = "pending";
p.listeners.wp_listen_for_consent_change();
check(p.api.getSnapshot() === null && !insight.cookies.tccust_visit && !Object.keys(insight.storage).length, "pending choice fails closed");
delete insight.cookies.tci_consent_pending;
insight.cookies.tci_consent = encodeURIComponent("1|7|0|0|1");
p = page(insight, { config: ic });
check(p.api.getSnapshot().sessions === 1 && insight.requests.length === 1, "preferences without statistics remains local");
insight.cookies.tci_consent = encodeURIComponent("1|6|1|1|1");
p = page(insight, { config: ic });
check(p.api.getSnapshot() === null && !insight.cookies.tccust_visit, "stale legal revision refused");
insight.cookies.tci_consent = encodeURIComponent("1|7|1|0|1");
p = page(insight, { config: Object.assign({}, ic, { mode: "paused" }) });
check(p.api.getSnapshot() === null && insight.requests.length === 1, "paused integration does not capture");
console.log("Customers visitor browser contract: " + passed + " assertions passed.");
