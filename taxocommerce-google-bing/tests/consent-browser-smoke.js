/* Offline browser-contract regression. Run: node tests/consent-browser-smoke.js */
"use strict";
var fs = require("node:fs"), path = require("node:path");
var src = fs.readFileSync(path.join(__dirname, "../assets/consent.js"), "utf8");
var passed = 0;
function assert(ok, message) { if (!ok) { throw new Error(message); } passed++; }
function browser(initial, blocked) {
    var jar = Object.assign({}, initial), reqs = [], timers = [], scripts = [], handlers = {};
    var reloads = 0, seq = 0, next = 0, consent = [];
    var buttonHandlers = {}, reopenHandlers = {};
    var controls = ["statistics", "marketing", "preferences"].map(function (category) {
        return {checked: false, getAttribute: function () { return category; }};
    });
    var banner = {hidden: false, addEventListener: function (k, fn) { buttonHandlers[k] = fn; },
        contains: function () { return true; }, querySelector: function () { return {focus: function () {}}; }};
    var details = {hidden: true, querySelectorAll: function () { return controls; }};
    var reopen = {addEventListener: function (k, fn) { reopenHandlers[k] = fn; }};
    var doc = {readyState: "complete", visibilityState: "visible",
        getElementById: function (id) { return {"tci-consent-banner": banner,
            "tci-consent-details": details, "tci-consent-reopen": reopen}[id]; },
        createElement: function () { return {}; },
        querySelector: function () { return null; }, querySelectorAll: function () { return scripts; },
        head: {appendChild: function (script) { scripts.push(script); }},
        addEventListener: function (k, fn) { handlers[k] = fn; }};
    Object.defineProperty(doc, "cookie", {get: function () {
        return Object.keys(jar).map(function (k) { return k + "=" + jar[k]; }).join("; ");
    }, set: function (value) {
        if (blocked) { return; }
        var pair = value.split(";")[0].split("=");
        if (value.indexOf("Max-Age=0;") !== -1) { delete jar[pair[0]]; }
        else { jar[pair[0]] = pair[1]; }
    }});
    var loc = {protocol: "https:", hostname: "shop.test", reload: function () { reloads++; }};
    var win = {tciConsentConfig: {cookie: "tci_consent", pendingCookie: "tci_consent_pending",
        revision: 1, days: 180, endpoint: "/ajax", nonce: "fixture"},
        crypto: {getRandomValues: function (a) { a.fill(++seq); }},
        wp_set_consent: function (k, v) { consent.push([k, v]); },
        setTimeout: function (fn, ms) { timers.push({fn: fn, ms: ms, id: ++next}); return next; },
        clearTimeout: function (id) { timers.forEach(function (t) { if (t.id === id) { t.fn = null; }}); },
        addEventListener: function (k, fn) { handlers[k] = fn; }};
    function Xhr() {
        var self = this; reqs.push(this);
        this.open = function () {}; this.setRequestHeader = function () {};
        this.send = function (body) { self.body = body; }; this.abort = function () { self.aborted = true; };
    }
    new Function("window", "document", "location", "XMLHttpRequest", src)(win, doc, loc, Xhr);
    function click(action) { buttonHandlers.click({target: {closest: function () {
        return {getAttribute: function () { return action; }};
    }}}); }
    function id(xhr) { return xhr.body.match(/decision_id=([^&]+)/)[1]; }
    function success(xhr, manifest, savedHandler) {
        xhr.status = 200; xhr.readyState = 4;
        xhr.responseText = JSON.stringify({success: true, data: {recorded: true,
            decision_id: id(xhr), tracking: manifest || {}}});
        var fn = savedHandler || xhr.onreadystatechange;
        if (fn) { fn(); }
    }
    function error(xhr, status, body) {
        xhr.readyState = 4; xhr.status = status; xhr.responseText = body || "";
        xhr.onreadystatechange();
    }
    return {jar: jar, reqs: reqs, timers: timers, scripts: scripts, consent: consent, win: win,
        banner: banner, click: click, id: id, success: success, error: error, controls: controls,
        open: function () { reopenHandlers.click(); }, reloads: function () { return reloads; }};
}
var manifest = {ga4: ["G-ABC123456", "G-DEF123456", "G-ABC123456", "bad"],
    clarity: ["abc123", "https://invalid"]};
var t = browser();
t.click("accept");
assert(t.banner.hidden && t.reqs.length === 1 && t.jar.tci_consent_pending && !t.jar.tci_consent, "instant close, pending only");
assert(t.scripts.length === 0 && t.reqs[0].timeout === 6000, "no provider before confirmation; finite timeout");
t.click("accept");
assert(t.reqs.length === 1, "queued duplicate click ignored");
t.success(t.reqs[0], manifest);
assert(t.jar.tci_consent && !t.jar.tci_consent_pending && t.reloads() === 0, "confirmed without reload");
assert(t.scripts.length === 2 && t.scripts[0].src.indexOf("G-ABC123456") > 0 &&
    t.scripts[1].src === "https://www.clarity.ms/tag/abc123", "canonical vendor IDs only; no duplicates");
t.open(); t.click("reject");
assert(t.reloads() === 1 && !t.jar.tci_consent && t.jar.tci_consent_pending &&
    t.win["ga-disable-G-ABC123456"] && t.win["ga-disable-G-DEF123456"], "withdrawal stops all loaded GA IDs");
var resumed = browser(t.jar);
assert(resumed.banner.hidden && resumed.reqs.length === 1, "resume on next page without banner");
resumed.success(resumed.reqs[0], manifest);
assert(resumed.reloads() === 0 && resumed.scripts.length === 0 &&
    decodeURIComponent(resumed.jar.tci_consent) === "1|1|0|0|0", "reject never loads vendors");

t = browser(); t.click("reject"); t.reqs[0].ontimeout();
assert(t.banner.hidden && t.timers[0].ms === 2000, "timeout nonblocking");
t.timers[0].fn(); t.reqs[1].ontimeout(); t.timers[1].fn(); t.reqs[2].ontimeout();
assert(t.reqs.length === 3 && t.timers.length === 2 && !t.jar.tci_consent, "bounded retry budget");
resumed = browser(t.jar);
assert(resumed.id(resumed.reqs[0]) === t.id(t.reqs[0]), "decision identifier persists between pages");

t = browser(); t.click("accept");
var stale = t.reqs[0], staleHandler = stale.onreadystatechange;
t.open(); t.click("reject"); t.success(stale, manifest, staleHandler);
assert(!t.jar.tci_consent && t.scripts.length === 0 && t.reqs.length === 2, "stale response cannot authorize");
t.success(t.reqs[1], manifest);
assert(decodeURIComponent(t.jar.tci_consent) === "1|1|0|0|0" && t.scripts.length === 0, "latest decision wins");

t = browser(); t.click("configure"); t.controls[0].checked = true; t.click("save");
t.success(t.reqs[0], manifest);
assert(t.reloads() === 0 && t.scripts.length === 2 &&
    decodeURIComponent(t.jar.tci_consent) === "1|1|1|0|0", "granular statistics choice");
assert(t.win.dataLayer[0][2].ad_storage === "denied" &&
    t.win.clarity.q[0][1].ad_Storage === "denied", "marketing remains denied");

t = browser({}, true); t.click("accept");
assert(t.banner.hidden && !t.reqs.length && !t.scripts.length, "blocked browser storage fails closed");
t = browser(); t.click("accept"); t.error(t.reqs[0], 200, "<html>warning</html>");
assert(t.banner.hidden && t.timers.length === 1 && !t.jar.tci_consent && !t.scripts.length, "invalid JSON fails closed");
t = browser(); t.click("accept"); t.error(t.reqs[0], 403);
assert(t.banner.hidden && t.timers.length === 0 && !t.jar.tci_consent, "invalid nonce no same-page retry");
t = browser({tci_consent: encodeURIComponent("1|1|1|1|1"),
    tci_consent_pending: encodeURIComponent("1|0|1|1|1|aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa")});
assert(!t.jar.tci_consent && !t.jar.tci_consent_pending && !t.banner.hidden, "stale pending cannot restore old grant");
console.log("Consent browser contract: " + passed + " assertions passed.");
