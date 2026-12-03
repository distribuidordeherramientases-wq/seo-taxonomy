'use strict';

/**
 * Read-only visual acceptance test of the deployed Dependiente page on STAGING.
 * Run via .github/workflows/dependiente-staging-visual-check.yml.
 * Neither search nor feedback requests are sent.
 */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright-core');

const url = 'https://staging.distribuidordeherramientas.es/dependiente/';
const outDir = path.resolve('dependiente-staging-visual-results');
fs.mkdirSync(outDir, { recursive: true });

function findChrome() {
    for (const command of ['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser']) {
        try {
            return execFileSync('which', [command], { encoding: 'utf8' }).trim();
        } catch (_e) { /* Try the next installed browser. */ }
    }
    throw new Error('No Chrome/Chromium executable found on GitHub runner.');
}

function assertMetrics(data, kind) {
    const errors = [];
    const need = (condition, message) => { if (!condition) errors.push(message); };
    need(data.httpCode === 200, 'La URL de STAGING no responde HTTP 200');
    need(data.host === 'staging.distribuidordeherramientas.es', 'Redirección inesperada fuera de STAGING');
    need(data.path === '/dependiente/', 'No se ha abierto la página /dependiente/');
    need(data.stagePlugin?.modernRestActive === true, 'La API del Dependiente moderno no está activa en STAGING');
    need(data.standalone, 'Falta la plantilla exclusiva del Dependiente (tcd-assistant-standalone)');
    need(data.shell && data.header && data.main && data.footer, 'Falta la cabecera, el contenido o el pie de la plantilla propia');
    need(data.assistant && data.log && data.input && data.response && data.products, 'No se conserva todo el panel de consulta/respuesta/feedback/resultados');
    need(data.themeHeaderCount === 0, 'Se está mostrando la cabecera gigante de GeneratePress');
    need(data.shellCssVersion === '0.3.54', 'CSS de Dependiente distinto de 0.3.54: ' + data.shellCssVersion);

    if (data.header) need(data.header.h < 140, 'La cabecera ocupa demasiado alto: ' + data.header.h + ' px');
    if (data.main) need(data.main.w >= data.viewport * .78, 'Contenido excesivamente estrecho: ' + data.main.w + ' px');
    if (data.input) {
        need(data.input.w >= (kind === 'desktop' ? 350 : 250), 'Campo de consulta demasiado estrecho: ' + data.input.w + ' px');
        need(data.input.y < (kind === 'desktop' ? 320 : 390), 'Consulta demasiado abajo: ' + data.input.y + ' px');
    }
    if (data.portrait) need(data.portrait.w <= 145, 'La imagen vuelve a ocupar demasiado espacio');
    if (kind === 'desktop' && data.log && data.assistant) {
        need(data.log.right <= data.assistant.x + 5, 'El registro no está en la columna izquierda');
    }
    if (data.footer && data.main) {
        need(data.footer.y >= data.main.y + data.main.h - 5, 'El pie aparece dentro o encima del área de contenido');
    }
    need(data.docWidth <= data.viewport + 4, 'Hay desplazamiento horizontal no deseado: ' + data.docWidth);
    return errors;
}

function rect(el) {
    if (!el) return null;
    const r = el.getBoundingClientRect();
    return {
        x: Math.round(r.x), y: Math.round(r.y),
        right: Math.round(r.right), w: Math.round(r.width),
        h: Math.round(r.height)
    };
}

async function inspect(browser, kind, width, height) {
    const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: 1 });
    const data = { kind, viewport: width, url, errors: [] };
    try {
        const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 35000 });
        await page.waitForTimeout(1000);
        const metrics = await page.evaluate(() => {
            const select = (s) => document.querySelector(s);
            const box = (el) => {
                if (!el) return null;
                const r = el.getBoundingClientRect();
                return { x: Math.round(r.x), y: Math.round(r.y), right: Math.round(r.right), w: Math.round(r.width), h: Math.round(r.height) };
            };
            const versionLink = select('link[href*="taxocommerce-dependiente/assets/assistant-public.css"]');
            const css = versionLink ? new URL(versionLink.href).searchParams.get('ver') : '';
            return {
                title: document.title.slice(0, 100),
                host: location.hostname,
                path: location.pathname,
                standalone: document.body.classList.contains('tcd-assistant-standalone'),
                shell: Boolean(select('.tcd-public-shell')),
                themeHeaderCount: document.querySelectorAll('#masthead').length,
                header: box(select('.tcd-public-shell__header')),
                main: box(select('.tcd-public-shell__main')),
                footer: box(select('.tcd-public-shell__footer')),
                assistant: box(select('.tcd-assistant')),
                log: box(select('.tcd-assistant-querylog')),
                input: box(select('.tcd-assistant-form-fields input[type="search"]')),
                portrait: box(select('.tcd-assistant-portrait img')),
                response: Boolean(select('.tcd-assistant-response')),
                products: Boolean(select('.tcd-assistant-products')),
                feedback: Boolean(select('.tcd-assistant-feedback')),
                docWidth: Math.round(document.documentElement.scrollWidth),
                shellCssVersion: css,
                bodyClasses: [...document.body.classList].filter(x => x.startsWith('tcd-')),
                pageTextExcerpt: document.body.innerText.replace(/\\s+/g, ' ').slice(0, 170)
            };
        });
        Object.assign(data, metrics, { httpCode: response?.status() ?? 0 });
        const rest = await page.evaluate(async () => {
            try {
                const r = await fetch('/wp-json/wp/v2/pages?slug=dependiente&_fields=id,slug,template,content,status');
                // Some STAGING plugins print PHP warnings before the REST JSON.
                // Keep the response read-only and recover its public JSON array.
                const raw = await r.text();
                let pages = [];
                if (r.ok) {
                    const start = raw.indexOf('[{');
                    if (start >= 0) pages = JSON.parse(raw.slice(start));
                }
                const first = Array.isArray(pages) ? pages[0] : null;
                const rendered = first && first.content ? String(first.content.rendered || '') : '';
                return {
                    httpCode: r.status,
                    id: first?.id || null,
                    template: first?.template || '',
                    renderedExcerpt: rendered.replace(/\\s+/g, ' ').slice(0, 280),
                    hasModernShortcode: rendered.includes('taxocommerce_dependiente_moderno'),
                    hasRenderedAssistant: rendered.includes('tcd-assistant')
                };
            } catch (e) {
                return { error: e.message };
            }
        });
        data.stagePageRest = rest;
        const stagingPlugin = await page.evaluate(async () => {
            try {
                const r = await fetch('/wp-json/');
                const body = await r.text();
                const start = body.indexOf('{');
                if (start < 0) return { httpCode: r.status, error: 'WordPress REST index unavailable' };
                const payload = JSON.parse(body.slice(start));
                const namespaces = Array.isArray(payload.namespaces) ? payload.namespaces : [];
                return {
                    httpCode: r.status,
                    modernRestActive: namespaces.includes('taxocommerce-dependiente/v1'),
                    exposedNamespaceCount: namespaces.length
                };
            } catch (e) {
                return { error: e.message };
            }
        });
        data.stagePlugin = stagingPlugin;
        const screenshot = path.join(outDir, 'dependiente-staging-' + kind + '.png');
        await page.screenshot({ path: screenshot, fullPage: true, animations: 'disabled', timeout: 20000 });
        data.screenshot = path.basename(screenshot);
        data.errors = assertMetrics(data, kind);
    } catch (e) {
        data.errors.push('No se pudo inspeccionar STAGING: ' + e.message);
    } finally {
        await page.close();
    }
    return data;
}

(async () => {
    let browser;
    let results = [];
    try {
        browser = await chromium.launch({
            executablePath: findChrome(),
            headless: true,
            args: ['--no-sandbox', '--disable-dev-shm-usage']
        });
        results = [
            await inspect(browser, 'desktop', 1440, 900),
            await inspect(browser, 'mobile', 390, 844)
        ];
    } catch (e) {
        results.push({ error: e.message, errors: [e.message] });
    } finally {
        if (browser) await browser.close();
        fs.writeFileSync(path.join(outDir, 'results.json'), JSON.stringify(results, null, 2));
    }

    for (const result of results) {
        process.stdout.write(JSON.stringify(result, null, 2) + '\n');
    }
    const errorCount = results.reduce((sum, item) => sum + (item.errors || []).length, 0);
    if (errorCount) {
        console.error('STAGING NO VALIDADO: ' + errorCount + ' fallos de presentación. No publicar en PRO.');
        process.exitCode = 1;
    } else {
        console.log('STAGING VALIDADO: cabecera compacta, ancho completo, registro lateral, imagen pequeña, respuesta/feedback y footer correcto.');
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
