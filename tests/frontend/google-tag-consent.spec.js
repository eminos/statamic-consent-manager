import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const manifest = JSON.parse(readFileSync(new URL('../../dist/frontend/manifest.json', import.meta.url)));
const assets = Object.fromEntries(['resources/js/consent-manager.js', 'resources/js/integrations/GoogleTagIntegration.js'].map(entry => [
    `/${manifest[entry].file}`,
    readFileSync(new URL(`../../dist/frontend/${manifest[entry].file}`, import.meta.url), 'utf8'),
]));

const revision = '2026-12-01T10:00:00+00:00';
const serviceMapping = {
    google_tag_necessary: ['security_storage'],
    google_tag_analytics: ['analytics_storage'],
    google_tag_marketing: ['ad_storage', 'ad_user_data', 'ad_personalization'],
};
const denied = {
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied',
    analytics_storage: 'denied',
    functionality_storage: 'denied',
    personalization_storage: 'denied',
    security_storage: 'granted',
};
const granted = { ...denied, ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted', analytics_storage: 'granted' };

const integrationModule = `/${manifest['resources/js/integrations/GoogleTagIntegration.js'].file}`;
const consentManagerModule = `/${manifest['resources/js/consent-manager.js'].file}`;

// Google's snippet as google-tag.antlers.html renders it, and as published
// copies of the template from before 2.2 render it.
const snippet = `<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', ${JSON.stringify(denied)});
</script>`;
const legacySnippet = `<script async src="https://www.googletagmanager.com/gtag/js?id=GTM-TEST"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent','default', ${JSON.stringify(denied)});
gtag('js', new Date());
gtag('config','GTM-TEST');
</script>`;

// Mirrors what {{ consent_manager:head }}, {{ consent_manager:dialog }} and
// {{ consent_manager:body }} render, in the same order. `bodyCopy` repeats the
// head block in the body, as happens when the head comes from a {{ cache }} tag.
function fixture({ consentEvent = null, bodyCopy = false, staleHead = false, customDefault = false, revisionDate = revision, legacy = false, tagUrl = 'https://www.googletagmanager.com/gtm.js?id=GTM-TEST' } = {}) {
    const payload = {
        categories: [
            { handle: 'necessary', required: true },
            { handle: 'analytics', required: false },
            { handle: 'marketing', required: false },
        ],
        services: [
            { handle: 'google_tag_necessary', categories: ['necessary'] },
            { handle: 'google_tag_analytics', categories: ['analytics'] },
            { handle: 'google_tag_marketing', categories: ['marketing'] },
            { handle: 'video', categories: ['marketing'] },
        ],
        integrations: { google_tag: { enabled: true, measurement_id: 'GTM-TEST', service_mapping: serviceMapping, consent_event: consentEvent } },
        consent_revision_date: revisionDate,
    };
    const googleTag = legacy
        ? `${legacySnippet}<script type="module" src="${integrationModule}"></script>`
        : `${snippet}<script type="module" src="${integrationModule}" data-tag-url="${tagUrl}" data-consent-manager-google-tag="GTM-TEST"></script>`;

    return `<!doctype html><html><head>
        ${staleHead ? googleTag.replaceAll('GTM-TEST', 'GTM-OLD') : customDefault
            ? googleTag.replace('"analytics_storage":"denied"', '"analytics_storage":"granted"')
            : googleTag}
    </head><body>
        <template data-consent-manager-script data-service-handle="video"><p id="video">Video</p><script>window.videoRan = true</script></template>
        <script type="application/json" data-consent-manager="payload">${JSON.stringify(payload)}</script>
        <script type="module" src="${consentManagerModule}"></script>
        <dialog data-consent-manager="banner">
            <button data-consent-manager-action="accept-all">Accept All</button>
            <button data-consent-manager-action="reject-all">Reject All</button>
        </dialog>
        <dialog data-consent-manager="preferences"></dialog>
        ${bodyCopy ? googleTag : ''}
    </body></html>`;
}

async function loadPage(page, options = {}) {
    const html = fixture(options);
    const googleRequests = [];
    // Never reach Google: answer the tag loader with an empty script.
    await page.route(/^https:\/\/(www\.googletagmanager\.com|gtm\.example\.com)\//, route => {
        googleRequests.push(route.request().url());
        return route.fulfill({ contentType: 'application/javascript', body: '' });
    });
    await page.route('https://consent.test/**', route => {
        const path = new URL(route.request().url()).pathname;
        return route.fulfill({ contentType: assets[path] ? 'application/javascript' : 'text/html', body: assets[path] || html });
    });
    await page.goto('https://consent.test/');
    await page.waitForFunction(() => window.consentManager?.integrations.length === 1);

    return googleRequests;
}

function saveCookie(page, services, revisionDate = revision) {
    return page.context().addCookies([{ name: 'consent_manager', value: JSON.stringify({ services, revision_date: revisionDate }), domain: 'consent.test', path: '/' }]);
}

// gtag() pushes `arguments` objects; consent manager events are plain objects.
function dataLayer(page) {
    return page.evaluate(() => window.dataLayer.map(entry => (
        entry && typeof entry.length === 'number' && typeof entry[0] === 'string'
            ? { command: Array.from(entry).filter(arg => typeof arg === 'string').join(' '), state: entry[2] }
            : entry
    )));
}

const commands = (entries, name) => entries.filter(entry => entry.command === name);
const events = entries => entries.filter(entry => entry.event);

test('first visit: everything but required storage is denied, and nothing is updated until the visitor chooses', async ({ page }) => {
    const googleRequests = await loadPage(page);
    expect(googleRequests).toEqual(['https://www.googletagmanager.com/gtm.js?id=GTM-TEST']);

    const entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'js']);
    expect(entries[0].state).toEqual(denied);
});

test('returning visitor: the saved choice is in place before the tag starts, and is not sent twice', async ({ page }) => {
    await saveCookie(page, { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: false, video: false });
    await loadPage(page);

    const entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'consent update', 'js']);
    expect(entries[1].state).toEqual({ ...denied, analytics_storage: 'granted' });
});

test('a choice made before the last re-consent request is ignored everywhere', async ({ page }) => {
    await saveCookie(page, { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: true, video: true }, '2026-01-01T10:00:00+00:00');
    await loadPage(page);

    expect(commands(await dataLayer(page), 'consent update')).toEqual([]);
    expect(await page.evaluate(() => ({
        analytics: window.consentManager.getServiceConsent('google_tag_analytics'),
        video: window.consentManager.getServiceConsent('video'),
        necessary: window.consentManager.getServiceConsent('google_tag_necessary'),
        bannerOpen: document.querySelector('[data-consent-manager="banner"]').open,
    }))).toEqual({ analytics: false, video: false, necessary: true, bannerOpen: true });
    await expect(page.locator('template[data-service-handle="video"]')).toHaveCount(1);
    await expect(page.locator('#video')).toHaveCount(0);
});

test('accepting sends one consent update and no data layer event unless one is configured', async ({ page }) => {
    await loadPage(page);
    await page.getByRole('button', { name: 'Accept All' }).click();

    const entries = await dataLayer(page);
    expect(commands(entries, 'consent update').map(entry => entry.state)).toEqual([granted]);
    expect(events(entries)).toEqual([]);
});

test('Tag Manager event: pushed after the consent update on every choice and on later pages', async ({ page }) => {
    await loadPage(page, { consentEvent: 'cm_consent' });
    expect(events(await dataLayer(page))).toEqual([]);

    await page.getByRole('button', { name: 'Accept All' }).click();
    let entries = await dataLayer(page);
    expect(events(entries)).toEqual([{
        event: 'cm_consent',
        consent_manager: {
            categories: { necessary: true, analytics: true, marketing: true },
            services: { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: true, video: true },
        },
    }]);
    expect(entries.findIndex(entry => entry.event)).toBeGreaterThan(entries.findIndex(entry => entry.command === 'consent update'));

    await saveCookie(page, { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: true, video: false });
    await loadPage(page, { consentEvent: 'cm_consent' });
    entries = await dataLayer(page);
    expect(events(entries)).toEqual([{
        event: 'cm_consent',
        consent_manager: {
            categories: { necessary: true, analytics: true, marketing: false },
            services: { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: true, video: false },
        },
    }]);
    expect(entries.findIndex(entry => entry.event)).toBeGreaterThan(entries.findIndex(entry => entry.command === 'consent update'));
});

test('a second copy of the snippet, from a cached head, does not load or start the tag twice', async ({ page }) => {
    await saveCookie(page, { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: false, video: false });
    const googleRequests = await loadPage(page, { bodyCopy: true });

    const entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'consent default', 'consent update', 'js']);
    expect(googleRequests).toHaveLength(1);
    await expect(page.locator('script[src^="https://www.googletagmanager.com/"]')).toHaveCount(1);
});

test('Tag Manager event: saving the same choice again does not push another event or update', async ({ page }) => {
    await loadPage(page, { consentEvent: 'cm_consent' });
    await page.getByRole('button', { name: 'Accept All' }).click();
    await page.evaluate(() => window.consentManager.handleAction('accept-all'));

    const entries = await dataLayer(page);
    expect(commands(entries, 'consent update')).toHaveLength(1);
    expect(events(entries)).toHaveLength(1);
});

test('Tag Manager event: an unreadable cookie is not treated as a choice', async ({ page }) => {
    await page.context().addCookies([{ name: 'consent_manager', value: 'not-json', domain: 'consent.test', path: '/' }]);
    await loadPage(page, { consentEvent: 'cm_consent', revisionDate: null });

    expect(events(await dataLayer(page))).toEqual([]);
    await expect(page.locator('dialog[open]')).toHaveCount(1);
});

test('a published template from before 2.2 keeps loading Google\'s tag itself, and only gets consent updates', async ({ page }) => {
    await saveCookie(page, { google_tag_necessary: true, google_tag_analytics: true, google_tag_marketing: false, video: false });
    const googleRequests = await loadPage(page, { legacy: true });

    const entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'js', 'config GTM-TEST', 'consent update']);
    expect(googleRequests).toEqual(['https://www.googletagmanager.com/gtag/js?id=GTM-TEST']);
});

test('the tag loads from the URL in the template, so it can be served from the site\'s own domain', async ({ page }) => {
    const googleRequests = await loadPage(page, { tagUrl: 'https://gtm.example.com/gtm.js?id=GTM-TEST' });

    expect(googleRequests).toEqual(['https://gtm.example.com/gtm.js?id=GTM-TEST']);
});

test('Reject All sends one explicit denial, before the event, and restores it on reload', async ({ page }) => {
    await loadPage(page, { consentEvent: 'cm_consent' });
    await page.getByRole('button', { name: 'Reject All' }).click();
    await page.evaluate(() => window.consentManager.handleAction('reject-all'));
    let entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'js', 'consent update', 'cm_consent']);
    expect(entries[2].state).toEqual(denied);

    await page.reload();
    entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'consent update', 'js', 'cm_consent']);
    expect(entries[1].state).toEqual(denied);
});

test('a customized grant is corrected even before the first choice', async ({ page }) => {
    await loadPage(page, { customDefault: true, consentEvent: 'cm_consent' });
    const entries = await dataLayer(page);
    expect(entries.map(entry => entry.command ?? entry.event)).toEqual(['consent default', 'consent update', 'js']);
    expect(entries[1].state).toEqual(denied);
});

test('a saved denial overrides a customized default before Google starts', async ({ page }) => {
    await saveCookie(page, { google_tag_analytics: false });
    await loadPage(page, { customDefault: true });
    const entries = await dataLayer(page);
    expect(entries[0].state.analytics_storage).toBe('granted');
    expect(entries[1]).toEqual({ command: 'consent update', state: denied });
    expect(entries[2].command).toBe('js');
});

test('the current container wins over a cached head with a previous ID', async ({ page }) => {
    const requests = await loadPage(page, { staleHead: true, bodyCopy: true });
    expect(requests).toEqual(['https://www.googletagmanager.com/gtm.js?id=GTM-TEST']);
});

test('a stale container without a matching snippet never starts', async ({ page }) => {
    const requests = await loadPage(page, { staleHead: true });
    expect(requests).toEqual([]);
    expect(commands(await dataLayer(page), 'js')).toEqual([]);
});

for (const value of ['{}', 'false', '{"services":{}}', '{"services":[]}', '{"services":{"video":true,"other":"false"}}', '{"services":{"video":true},"revision_date":42}']) {
    test(`invalid cookie ${value} does not activate services or claim a choice`, async ({ page }) => {
        await page.context().addCookies([{ name: 'consent_manager', value, domain: 'consent.test', path: '/' }]);
        await loadPage(page, { consentEvent: 'cm_consent', revisionDate: null });
        await expect(page.locator('dialog[open]')).toHaveCount(1);
        await expect(page.locator('#video')).toHaveCount(0);
        expect(events(await dataLayer(page))).toEqual([]);
    });
}

test('the same cached markup activates only this visitor’s optional content and scripts', async ({ page }) => {
    await saveCookie(page, { video: true });
    await loadPage(page);
    await expect(page.locator('#video')).toHaveCount(1);
    expect(await page.evaluate(() => window.videoRan)).toBe(true);
    await page.context().clearCookies();
    await page.reload();
    await expect(page.locator('#video')).toHaveCount(0);
    expect(await page.evaluate(() => window.videoRan)).toBeUndefined();
});
