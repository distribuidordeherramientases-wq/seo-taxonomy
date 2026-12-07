/** Focused browser contract tests for the editor; AJAX is a local read-only fixture. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const { chromium } = require(process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES
    ? path.join(process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES, 'playwright') : 'playwright');
const source = fs.readFileSync(path.join(__dirname, '../assets/header-editor.js'), 'utf8');
const layout = label => ({ palette: 'white', columns: [100], second_row: false, second_columns: [100], separator_enabled: false, separator_color: '#ffffff', blocks: [{ id: 'text-1', type: 'text', text: label, url: '', row: 0, column: 0, enabled: true }] });
const configuration = {
    version: 'test', auditNonce: 'local-test-nonce',
    configs: { ES: { desktop: layout('Saved ES'), mobile: layout('Saved ES mobile') }, FR: { desktop: layout('Saved FR'), mobile: layout('Saved FR mobile') } },
    publications: { ES: { revision: 'revision-es', active: true, hasPrevious: true, policiesEnabled: true }, FR: { revision: 'revision-fr', active: false, hasPrevious: false, policiesEnabled: true } },
    i18n: { auditPending: 'Pending', auditReady: 'Ready', auditError: 'Error', auditCopied: 'Copied', auditSelectToCopy: 'Select to copy', auditDownloaded: 'Downloaded', auditUnavailable: 'Unavailable', publishConfirm: 'Publish %s desktop and mobile?', previewDesktop: 'Desktop preview', previewMobile: 'Mobile preview', publicationActive: 'Active', publicationNone: 'None', publicationSuspended: 'Suspended', restoreConfirm: 'Restore?', disableConfirm: 'Disable?', unsavedActionConfirm: 'Discard unsaved changes?' }
};
const esc = value => String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
const requests = [];
let base;
const server = http.createServer((req, res) => {
    if (req.url === '/header-editor.js') { res.setHeader('Content-Type', 'text/javascript; charset=utf-8'); res.end(source); return; }
    if (req.url === '/audit' && req.method === 'POST') {
        let body = '';
        req.on('data', chunk => body += chunk);
        req.on('end', () => {
            const data = new URLSearchParams(body);
            const conf = JSON.parse(data.get('header_json'));
            const text = conf.desktop.blocks[0].text;
            requests.push({ data, conf });
            setTimeout(() => {
                res.setHeader('Content-Type', 'application/json');
                if (text === 'FAIL') { res.statusCode = 500; res.end('{}'); return; }
                const html = '<header>' + esc(text) + '</header>';
                res.end(JSON.stringify({ success: true, data: {
                    json: JSON.stringify({ schema_version: 1, market: data.get('market'), scope: 'draft', normalized: true, configuration: conf }, null, 2),
                    html, preview: '<!doctype html><html><body>' + html + '</body></html>'
                } }));
            }, text === 'slow first' ? 1000 : 20);
        });
        return;
    }
    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    res.end(`<!doctype html><html><head><meta charset="utf-8"></head><body>
<form id="tct-header-form"><input id="tct-header-json" name="header_json" type="hidden"><input id="tct-header-revision" type="hidden">
<select id="tct-header-market"><option value="ES">España</option><option value="FR">Francia</option></select>
<button type="button" data-device="desktop">Desktop</button><button type="button" data-device="mobile">Mobile</button>
<select id="tct-header-columns"><option>1</option><option>2</option><option>3</option><option>4</option></select>
<input id="tct-header-second-row" type="checkbox"><div id="tct-header-second-settings"><select id="tct-header-second-columns"><option>1</option></select><div id="tct-header-second-widths"></div></div>
<input id="tct-header-separator" type="checkbox"><input id="tct-header-separator-color" type="color"><select id="tct-header-palette"><option value="white">White</option></select>
<div id="tct-header-library"></div><div id="tct-header-widths"></div><div id="tct-header-blocks"></div><div id="tct-header-inspector"></div>
<div id="tct-header-preview"><iframe id="tct-header-live-preview" sandbox=""></iframe></div>
<button type="submit" name="header_operation" value="save">Save</button><button type="submit" name="header_operation" value="publish">Publish</button>
</form><p id="tct-header-publication-status"></p>
<form id="tct-header-publication-actions"><input id="tct-header-published-market"><input id="tct-header-published-revision"><button id="tct-header-restore" name="header_operation" value="restore">Restore</button><button id="tct-header-disable" name="header_operation" value="disable">Disable</button></form>
<div id="tct-header-audit"><p id="tct-header-audit-status"></p><textarea id="tct-header-audit-json" readonly></textarea><textarea id="tct-header-audit-html" readonly></textarea>
<button type="button" data-tct-audit-copy="json">Copy JSON</button><button type="button" data-tct-audit-copy="html">Copy HTML</button>
<button type="button" data-tct-audit-download="json">Download JSON</button><button type="button" data-tct-audit-download="html">Download HTML</button><button type="button" id="tct-header-audit-refresh">Retry</button><p id="tct-header-audit-copy-status"></p></div>
<script>window.TCTHeaderEditor = ${JSON.stringify({ ...configuration, auditUrl: base + '/audit' })};</script><script src="/header-editor.js"></script>
</body></html>`);
});
async function main() {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    base = `http://127.0.0.1:${server.address().port}`;
    const launchOptions = { headless: true };
    if (process.env.TEST_CHROMIUM_PATH) { launchOptions.executablePath = process.env.TEST_CHROMIUM_PATH; }
    if (process.env.TEST_CHROMIUM_ARGS) { launchOptions.args = JSON.parse(process.env.TEST_CHROMIUM_ARGS); }
    const browser = await chromium.launch(launchOptions);
    try {
        const page = await browser.newPage({ acceptDownloads: true });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(base);
        const ready = () => page.waitForFunction(() => document.getElementById('tct-header-audit').dataset.state === 'ready');
        await ready();
        assert.equal(await page.locator('#tct-header-audit-html').inputValue(), '<header>Saved ES</header>');
        assert.equal(await page.locator('#tct-header-live-preview').getAttribute('sandbox'), '');
        assert.equal(await page.locator('#tct-header-revision').inputValue(), 'revision-es');
        assert.equal(requests[0].data.get('nonce'), 'local-test-nonce');
        assert.equal(requests[0].data.get('action'), 'tct_header_audit');
        await page.locator('#tct-header-blocks button', { hasText: 'Texto libre' }).click();
        await page.locator('#tct-header-inspector textarea').fill('Draft <script>window.pwned=1</script>');
        assert.equal(await page.locator('#tct-header-audit-html').inputValue(), '');
        assert.equal(await page.locator('[data-tct-audit-download="html"]').isDisabled(), true);
        assert.equal(await page.locator('#tct-header-live-preview').isHidden(), true);
        const pending = JSON.parse(await page.locator('#tct-header-audit-json').inputValue());
        assert.equal(pending.configuration.desktop.blocks[0].text, 'Draft <script>window.pwned=1</script>');
        await ready();
        assert.match(await page.locator('#tct-header-audit-html').inputValue(), /&lt;script&gt;/);
        assert.equal(await page.evaluate(() => window.pwned), undefined);
        const firstRequest = page.waitForRequest(req => req.url().endsWith('/audit'));
        await page.locator('#tct-header-inspector textarea').fill('slow first');
        await firstRequest;
        await page.locator('#tct-header-inspector textarea').fill('latest second');
        await ready();
        await page.waitForTimeout(600);
        assert.equal(await page.locator('#tct-header-audit-html').inputValue(), '<header>latest second</header>');
        const beforeDevice = requests.length;
        await page.locator('[data-device="mobile"]').click();
        assert.equal(await page.locator('#tct-header-live-preview').evaluate(el => el.style.width), '390px');
        assert.equal(requests.length, beforeDevice);
        await page.locator('#tct-header-blocks button', { hasText: 'Texto libre' }).click();
        await page.locator('#tct-header-inspector textarea').fill('Changed mobile');
        await ready();
        await page.evaluate(() => {
            window.submissions = [];
            document.getElementById('tct-header-form').addEventListener('submit', event => {
                if (!event.defaultPrevented) { window.submissions.push({ operation: event.submitter.value, config: JSON.parse(document.getElementById('tct-header-json').value) }); }
                event.preventDefault();
            });
        });
        await page.locator('[name="header_operation"][value="save"]').click();
        let submissions = await page.evaluate(() => window.submissions);
        assert.equal(submissions.length, 1);
        assert.equal(submissions[0].config.desktop.blocks[0].text, 'latest second');
        assert.equal(submissions[0].config.mobile.blocks[0].text, 'Changed mobile');
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator('[name="header_operation"][value="publish"]').click();
        assert.equal(await page.evaluate(() => window.submissions.length), 1);
        let publishPrompt = '';
        page.once('dialog', dialog => { publishPrompt = dialog.message(); dialog.accept(); });
        await page.locator('[name="header_operation"][value="publish"]').click();
        assert.match(publishPrompt, /España/);
        assert.equal(await page.evaluate(() => window.submissions[1].operation), 'publish');
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#tct-header-market').selectOption('FR');
        await ready();
        assert.equal(await page.locator('#tct-header-published-market').inputValue(), 'FR');
        assert.equal(await page.locator('#tct-header-published-revision').inputValue(), 'revision-fr');
        assert.equal(await page.locator('#tct-header-restore').isHidden(), true);
        await page.locator('#tct-header-market').selectOption('ES');
        await ready();
        assert.equal(JSON.parse(await page.locator('#tct-header-audit-json').inputValue()).configuration.desktop.blocks[0].text, 'Saved ES');
        await page.locator('[data-device="desktop"]').click();
        await page.locator('#tct-header-blocks button', { hasText: 'Texto libre' }).click();
        await page.locator('#tct-header-inspector textarea').fill('FAIL');
        await page.waitForFunction(() => document.getElementById('tct-header-audit').dataset.state === 'error');
        assert.equal(await page.locator('#tct-header-audit-html').inputValue(), '');
        assert.equal(await page.locator('#tct-header-live-preview').isHidden(), true);
        await page.locator('#tct-header-inspector textarea').fill('Downloadable');
        await ready();
        const downloadPromise = page.waitForEvent('download');
        await page.locator('[data-tct-audit-download="json"]').click();
        const download = await downloadPromise;
        const downloaded = JSON.parse(fs.readFileSync(await download.path(), 'utf8'));
        assert.equal(download.suggestedFilename(), 'taxocommerce-header-es-draft.json');
        assert.equal(downloaded.configuration.desktop.blocks[0].text, 'Downloadable');
        assert.deepEqual(errors, []);
        if (process.env.TEST_SCREENSHOT_PATH) {
            await page.screenshot({ path: process.env.TEST_SCREENSHOT_PATH, fullPage: true });
        }
        console.log('Header editor browser contracts: PASS (audit freshness, race, sandbox, market/device isolation, publication confirmation, errors and export)');
    } finally { await browser.close(); }
}
main().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => server.close());
