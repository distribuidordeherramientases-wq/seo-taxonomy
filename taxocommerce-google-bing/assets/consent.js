/* TaxoCommerce Insights: consent decisions never wait for the evidence request. */
(function () {
    "use strict";
    var config = window.tciConsentConfig;
    if (!config || !config.cookie || !config.pendingCookie || !config.revision) { return; }
    var denied = { statistics: false, marketing: false, preferences: false };
    var pendingName = config.pendingCookie, request = null, timer = null;
    var activeId = "", attempts = 0, memory = null, pageChoices = null;
    var banner, details, reopen, loadedGA4Ids = [];

    function cookie(name) {
        try {
            var prefix = name + "=", entries = document.cookie.split(";");
            for (var i = 0; i < entries.length; i++) {
                var value = entries[i].trim();
                if (value.indexOf(prefix) === 0) {
                    try { return decodeURIComponent(value.slice(prefix.length)); }
                    catch (error) { return ""; }
                }
            }
        } catch (error) {}
        return null;
    }

    function writeCookie(name, value, age) {
        try {
            document.cookie = name + "=" + encodeURIComponent(value) +
                "; Max-Age=" + age + "; Path=/; SameSite=Lax" +
                (location.protocol === "https:" ? "; Secure" : "");
            return age ? cookie(name) === value : cookie(name) === null;
        } catch (error) { return false; }
    }

    function parse(value, pending) {
        var fields = (value || "").split("|");
        if (fields.length !== (pending ? 6 : 5) || fields[0] !== "1" ||
            fields[1] !== String(config.revision) ||
            !/^[01]$/.test(fields[2]) || !/^[01]$/.test(fields[3]) ||
            !/^[01]$/.test(fields[4]) || (pending && !/^[a-f0-9]{32}$/.test(fields[5]))) {
            return null;
        }
        return { statistics: fields[2] === "1", marketing: fields[3] === "1",
            preferences: fields[4] === "1", id: pending ? fields[5] : "",
            payload: fields.slice(0, 5).join("|") };
    }

    function read() { return parse(cookie(config.cookie), false); }
    function pending() { return parse(cookie(pendingName), true); }

    function identifier() {
        try {
            var bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            return Array.prototype.map.call(bytes, function (byte) {
                return ("0" + byte.toString(16)).slice(-2);
            }).join("");
        } catch (error) { return ""; }
    }

    function deleteVendorCookies() {
        try {
            var parts = location.hostname.split("."), domains = [""];
            for (var i = 0; i < parts.length - 1; i++) { domains.push("; Domain=." + parts.slice(i).join(".")); }
            document.cookie.split(";").forEach(function (entry) {
                var key = entry.split("=")[0].trim();
                if (!/^(_ga($|_)|_gid$|_gat($|_)|_clck$|_clsk$)/.test(key)) { return; }
                domains.forEach(function (suffix) {
                    document.cookie = key + "=; Max-Age=0; Path=/; SameSite=Lax" + suffix;
                });
            });
        } catch (error) {}
    }

    function updateConsentAPI(choices) {
        if (typeof window.wp_set_consent === "function") {
            ["statistics", "marketing", "preferences"].forEach(function (category) {
                try { window.wp_set_consent(category, choices[category] ? "allow" : "deny"); }
                catch (error) {}
            });
        }
    }

    function revokeVendors() {
        // Already executed arbitrary scripts need a clean document on withdrawal.
        if (typeof window.gtag === "function") {
            loadedGA4Ids.forEach(function (id) { window["ga-disable-" + id] = true; });
            try {
                Array.prototype.forEach.call(document.querySelectorAll('script[src*="googletagmanager.com/gtag/js"]'), function (script) {
                    var match = /[?&]id=(G-[A-Z0-9]{5,32})(?:&|$)/.exec(script.src);
                    if (match) { window["ga-disable-" + match[1]] = true; }
                });
            } catch (error) {}
            try { window.gtag("consent", "update", {analytics_storage: "denied",
                ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied"}); }
            catch (error) {}
        }
        if (typeof window.clarity === "function") {
            try { window.clarity("consentv2", {analytics_Storage: "denied", ad_Storage: "denied"}); }
            catch (error) {}
        }
        deleteVendorCookies();
    }

    function loadApprovedTracking(manifest, choices) {
        if (!choices.statistics || !manifest || !document.head) { return; }
        // Only validated provider IDs, never HTML or executable code from AJAX.
        // Leave legacy/custom tags and GTM to the next normal page render.
        function ids(values, pattern) {
            return Array.isArray(values) ? values.filter(function (id, index) {
                return typeof id === "string" && pattern.test(id) && values.indexOf(id) === index;
            }).slice(0, 20) : [];
        }
        function load(url) {
            var script = document.createElement("script");
            script.async = true;
            script.src = url;
            document.head.appendChild(script);
        }
        var ga4 = ids(manifest.ga4, /^G-[A-Z0-9]{5,32}$/);
        var clarity = ids(manifest.clarity, /^[a-z0-9]{6,32}$/);
        var ads = choices.marketing ? "granted" : "denied";
        try {
            // A loaded integration (including another plugin) is not duplicated.
            if (ga4.length && typeof window.gtag !== "function" &&
                !document.querySelector('script[src*="googletagmanager.com/gtag/js"]')) {
                window.dataLayer = window.dataLayer || [];
                window.gtag = function () { window.dataLayer.push(arguments); };
                window.gtag("consent", "default", {analytics_storage: "granted",
                    ad_storage: ads, ad_user_data: ads, ad_personalization: ads});
                window.gtag("js", new Date());
                loadedGA4Ids = ga4.slice();
                ga4.forEach(function (id) {
                    window["ga-disable-" + id] = false;
                    window.gtag("config", id);
                });
                load("https://www.googletagmanager.com/gtag/js?id=" + encodeURIComponent(ga4[0]));
            }
        } catch (error) {} // Provider failure is not a consent failure.
        try {
            if (clarity.length && typeof window.clarity !== "function" &&
                !document.querySelector('script[src*="clarity.ms/tag/"]')) {
                window.clarity = function () { (window.clarity.q = window.clarity.q || []).push(arguments); };
                window.clarity("consentv2", {analytics_Storage: "granted", ad_Storage: ads});
                clarity.forEach(function (id) { load("https://www.clarity.ms/tag/" + encodeURIComponent(id)); });
            }
        } catch (error) {}
    }

    function currentDecision(id) {
        var saved = pending();
        return saved && saved.id === id ? saved : null;
    }

    function stopRequests() {
        if (timer !== null) { window.clearTimeout(timer); timer = null; }
        if (request) {
            var old = request;
            request = null;
            old.onreadystatechange = old.onerror = old.ontimeout = old.onabort = null;
            try { old.abort(); } catch (error) {}
        }
        activeId = "";
    }

    function retry(id) {
        if (!currentDecision(id) || activeId !== id || attempts >= 3) { return; }
        timer = window.setTimeout(function () { timer = null; send(id); }, attempts === 1 ? 2000 : 8000);
    }

    function send(id) {
        var choices = currentDecision(id);
        if (!choices || request || activeId !== id || attempts >= 3) { return; }
        attempts++;
        var xhr = new XMLHttpRequest(), settled = false;
        request = xhr;
        function finish(ok, status, manifest) {
            if (settled) { return; }
            settled = true;
            if (request !== xhr) { return; }
            request = null;
            if (!currentDecision(id) || activeId !== id) { return; }
            if (!ok) {
                // Next normal page supplies a fresh nonce and retry budget.
                if (status !== 400 && status !== 403 && status !== 409) { retry(id); }
                return;
            }
            if (!writeCookie(config.cookie, choices.payload, (Number(config.days) || 180) * 86400)) { return; }
            if (!currentDecision(id) || !writeCookie(pendingName, "", 0)) { return; }
            memory = null;
            activeId = "";
            pageChoices = choices;
            updateConsentAPI(choices);
            loadApprovedTracking(manifest, choices);
            // No forced reload. Non-canonical tags and ecommerce event hooks
            // keep their PHP lifecycle and start on the next normal page.
        }
        try {
            xhr.open("POST", config.endpoint, true);
            xhr.timeout = 6000;
            xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded; charset=UTF-8");
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) { return; }
                var result = null;
                if (xhr.status >= 200 && xhr.status < 300) {
                    try { result = JSON.parse(xhr.responseText); } catch (error) {}
                }
                finish(!!(result && result.success && result.data &&
                    result.data.recorded && result.data.decision_id === id), xhr.status,
                    result && result.data ? result.data.tracking : null);
            };
            xhr.onerror = xhr.ontimeout = xhr.onabort = function () { finish(false, 0); };
            xhr.send(["action=tci_consent_record", "nonce=" + encodeURIComponent(config.nonce),
                "revision=" + encodeURIComponent(config.revision), "decision_id=" + encodeURIComponent(id),
                "statistics=" + (choices.statistics ? "1" : "0"),
                "marketing=" + (choices.marketing ? "1" : "0"),
                "preferences=" + (choices.preferences ? "1" : "0")].join("&"));
        } catch (error) { finish(false, 0); }
    }

    function resume(saved) {
        if (!saved || activeId === saved.id) { return; }
        stopRequests();
        activeId = saved.id;
        attempts = 0;
        send(saved.id);
    }

    function store(choices) {
        banner.hidden = true;
        details.hidden = true;
        stopRequests();
        var id = identifier();
        var payload = ["1", String(config.revision), choices.statistics ? "1" : "0",
            choices.marketing ? "1" : "0", choices.preferences ? "1" : "0"].join("|");
        var withdrawingTracking = pageChoices &&
            ((pageChoices.statistics && !choices.statistics) ||
            (pageChoices.marketing && !choices.marketing));
        memory = choices;
        var persisted = id && writeCookie(pendingName, payload + "|" + id, 86400);
        if (!persisted) { writeCookie(pendingName, "", 0); }
        // Never restore a previous grant if the pending decision expires.
        writeCookie(config.cookie, "", 0);
        updateConsentAPI(denied);
        if (withdrawingTracking) {
            revokeVendors();
            if (persisted || !read()) {
                location.reload(); // Withdrawal only; does not wait for SQL.
                return;
            }
        }
        if (persisted) { resume(pending()); }
    }

    function init() {
        banner = document.getElementById("tci-consent-banner");
        details = document.getElementById("tci-consent-details");
        reopen = document.getElementById("tci-consent-reopen");
        if (!banner || !details || !reopen) { return; }
        var saved = pending();
        if (!saved && cookie(pendingName) !== null) {
            writeCookie(config.cookie, "", 0);
            writeCookie(pendingName, "", 0);
        }
        pageChoices = saved ? null : read();
        banner.hidden = !!(saved || pageChoices);
        if (saved) { updateConsentAPI(denied); resume(saved); }

        function populate() {
            var choices = pending() || memory || read() || denied;
            details.querySelectorAll("[data-tci-category]").forEach(function (control) {
                control.checked = !!choices[control.getAttribute("data-tci-category")];
            });
        }
        reopen.addEventListener("click", function () {
            populate();
            details.hidden = false;
            banner.hidden = false;
            banner.querySelector("button").focus();
        });
        banner.addEventListener("click", function (event) {
            if (banner.hidden) { return; } // Ignore queued double clicks after closing.
            var button = event.target.closest("[data-tci-consent]");
            if (!button || !banner.contains(button)) { return; }
            var action = button.getAttribute("data-tci-consent");
            if (action === "accept") { store({ statistics: true, marketing: true, preferences: true }); }
            else if (action === "reject") { store(denied); }
            else if (action === "configure") { populate(); details.hidden = false; }
            else if (action === "save") {
                var choices = {};
                details.querySelectorAll("[data-tci-category]").forEach(function (control) {
                    choices[control.getAttribute("data-tci-category")] = control.checked;
                });
                store(choices);
            }
        });
        window.addEventListener("online", function () {
            var saved = pending();
            if (saved && !request && timer === null) {
                if (activeId !== saved.id) { resume(saved); }
                else { send(saved.id); }
            }
        });
        function reconcile(restored) {
            var saved = pending(), current = saved ? denied : (read() || denied);
            // An in-flight preference change on this document is already handled.
            // Other tabs or a restored document must not keep withdrawn tags.
            if (saved && activeId === saved.id && !restored) { return; }
            if (pageChoices && ((pageChoices.statistics && !current.statistics) ||
                (pageChoices.marketing && !current.marketing))) {
                revokeVendors();
                location.reload();
                return;
            }
            if (restored) { banner.hidden = !!(saved || read()); }
            if (saved) { resume(saved); }
        }
        window.addEventListener("pageshow", function (event) {
            if (event.persisted) { reconcile(true); }
        });
        document.addEventListener("visibilitychange", function () {
            if (document.visibilityState === "visible") { reconcile(false); }
        });
    }

    if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", init); }
    else { init(); }
}());
