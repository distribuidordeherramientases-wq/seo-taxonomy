/* Optional commercial memory. No identity, history of URLs or server-side visitor records. */
(function () {
    'use strict';
    var cfg = window.TCTComplementPreferences;
    if (!cfg || !cfg.market || !cfg.endpoint) { return; }
    var key = 'tct-interests-v1-' + cfg.market;
    var active = false;
    var generation = 0;
    var recorded = false;
    function wrappers() { return Array.prototype.slice.call(document.querySelectorAll('[data-tct-preference-wrapper]')); }
    function hide(clear) {
        ++generation;
        wrappers().forEach(function (wrapper) { wrapper.hidden = true; wrapper.querySelectorAll('[data-tct-preference-list] .tct-complement-grid').forEach(function (grid) { grid.replaceChildren(); }); });
        if (clear) {
            try { ['ES','US','FR','DE','NL'].forEach(function (market) { localStorage.removeItem('tct-interests-v1-' + market); }); } catch (ignore) {}
        }
    }
    function cookie(name) {
        try {
            var entry = document.cookie.split(';').map(function (v) { return v.trim(); }).find(function (v) { return v.indexOf(name + '=') === 0; });
            return entry ? decodeURIComponent(entry.slice(name.length + 1)) : '';
        } catch (ignore) { return ''; }
    }
    // Only a quick denial check: permission is always confirmed by the server.
    function possible() {
        if (!cfg.insights) { return !!cfg.integration; }
        return !cookie('tci_consent_pending') && /^1\|[0-9]{1,10}\|[01]\|[01]\|1$/.test(cookie('tci_consent'));
    }
    function ask(ids) {
        var body = new URLSearchParams({action:'tct_complement_preferences',market:cfg.market,ids:ids.join(',')});
        return fetch(cfg.endpoint, {method:'POST', credentials:'same-origin', cache:'no-store', body:body})
            .then(function (response) { if (!response.ok) { throw new Error('http'); } return response.json(); })
            .then(function (result) { if (!result || !result.success || !result.data) { throw new Error('response'); } return result.data; });
    }
    function validId(id) { return Number.isSafeInteger(id) && id > 0 && id <= 2147483647; }
    function read() {
        var state;
        try { state = JSON.parse(localStorage.getItem(key) || 'null'); } catch (ignore) { return []; }
        if (!state || !Array.isArray(state.items) || !Number.isFinite(state.at) || Date.now() - state.at > 30 * 86400000) { return []; }
        return state.items.filter(function (row) { return row && validId(row.id) && Number.isInteger(row.score) && row.score > 0 && row.score <= 100; }).slice(0, 12);
    }
    function update(old) {
        if (recorded) { return; }
        recorded = true;
        var ids = Array.from(new Set((cfg.context || []).filter(validId))).slice(0, 8);
        if (!ids.length) { return; }
        var rows = old.map(function (row) { return {id:row.id,score:row.score}; });
        ids.forEach(function (id) {
            var row = rows.find(function (item) { return item.id === id; });
            if (row) { row.score = Math.min(100,row.score+1); } else { rows.unshift({id:id,score:1}); }
        });
        rows.sort(function (a,b) { return b.score-a.score; });
        try { localStorage.setItem(key,JSON.stringify({at:Date.now(),items:rows.slice(0,12)})); } catch (ignore) {}
    }
    function safeUrl(value, sameOrigin) {
        try { var u = new URL(value,location.origin); return /^https?:$/.test(u.protocol) && (!sameOrigin || u.origin === location.origin) ? u.href : ''; } catch (ignore) { return ''; }
    }
    function show(cards) {
        wrappers().forEach(function (wrapper) {
            var rendered = false;
            wrapper.querySelectorAll('[data-tct-preference-list]').forEach(function (section) {
                var grid = section.querySelector('.tct-complement-grid');
                if (!grid) { return; }
                grid.replaceChildren();
                cards.slice(0,Math.min(24,Math.max(1,Number(section.dataset.limit)||8))).forEach(function (item) {
                    var url = safeUrl(item.url,true);
                    if (!url || typeof item.title !== 'string' || !item.title) { return; }
                    var card = document.createElement('a'); card.className = 'tct-complement-card'; card.href = url;
                    var image = item.image ? safeUrl(item.image,false) : '';
                    if (image) { var img=document.createElement('img');img.src=image;img.alt='';img.loading='lazy';img.decoding='async';card.appendChild(img); }
                    var copy=document.createElement('span');copy.className='tct-complement-copy';
                    var title=document.createElement('strong');title.textContent=item.title;copy.appendChild(title);card.appendChild(copy);grid.appendChild(card);
                });
                section.hidden = !grid.children.length;
                rendered = rendered || !!grid.children.length;
            });
            wrapper.hidden = !rendered;
        });
    }
    async function init() {
        if (active) { return; }
        if (!possible()) { hide(true); return; }
        if (!(cfg.context || []).length && !wrappers().length) { return; }
        active = true;
        var run = ++generation;
        try {
            var gate = await ask([]);
            if (run !== generation) { return; }
            if (!gate.allowed || !possible()) { hide(true); return; }
            var old = read();
            var ids = old.slice().sort(function (a,b) { return b.score-a.score; }).slice(0,3).map(function (row) { return row.id; });
            // The first eligible visit records interests but presents nothing.
            update(old);
            if (ids.length && wrappers().length) {
                var result = await ask(ids);
                if (run !== generation) { return; }
                if (!result.allowed || !possible()) { hide(true); return; }
                show(Array.isArray(result.cards) ? result.cards : []);
            }
        } catch (ignore) { if (run === generation) { hide(false); } }
        finally { active = false; }
    }
    document.addEventListener('click',function (event) {
        if (event.target.closest && event.target.closest('[data-tci-consent]')) { hide(true); }
    },true);
    window.addEventListener('pageshow',function (event) { if (event.persisted) { hide(false); init(); } });
    document.addEventListener('visibilitychange',function () { if (!document.hidden && !possible()) { hide(true); } });
    document.addEventListener('wp_consent_type_defined',function () { if (!possible()) { hide(true); } });
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded',init,{once:true}); } else { init(); }
}());
