# Consent Manager Documentation

Complete guide for installing, configuring, and using the Statamic Consent Manager addon.

## Table of Contents

- [Installation](#installation)
- [Configuration](#configuration)
- [Control Panel Setup](#control-panel-setup)
  - [Upgrading the Google integration](#upgrading-the-google-integration)
  - [Caching and server-side consent](#caching-and-server-side-consent)
- [Usage](#usage)
- [API Reference](#api-reference)
- [Customization](#customization)

## Installation

### Requirements

- Addon 2.x requires Statamic 6 and PHP 8.3 or later in the PHP 8 series.
- For Statamic 5, use the [1.x branch](https://github.com/eminos/statamic-consent-manager/tree/1.x).
- A valid license from the Statamic Marketplace

### Install via Composer

```bash
composer require eminos/statamic-consent-manager
```

The addon automatically publishes its assets (CSS and JavaScript) to `public/vendor/statamic-consent-manager/` during installation.

**Important:** After installing, be sure to configure and save the Consent Manager configuration in the Control Panel. This action creates the required content file; without it, the consent manager will not appear on your frontend.

### Publish Views (Optional)

Customize the consent dialog appearance:

```bash
php artisan vendor:publish --tag=consent-manager-views
```

Views will be published to `resources/views/vendor/consent-manager/dialog/`

Customize the templates for built-in integrations (Google tag / Google Tag Manager, Meta Pixel, LinkedIn):

```bash
php artisan vendor:publish --tag=consent-manager-integrations
```

Integration views will be published to `resources/views/vendor/consent-manager/integrations/`. Published templates don't receive updates to the addon. After updating, compare them with the package versions, or delete the ones you haven't changed.

### Local development with Vite

When you run `npm run dev` in your site, the site's assets come from its Vite server. Consent Manager uses its published JavaScript and CSS unless you also run the addon's own dev server.

If you published or restyled the dialog or integrations, check your copies under `resources/views/vendor/consent-manager/`. On each `vite:asset` tag with `directory="vendor/statamic-consent-manager/frontend"`, add the `hot` attribute shown below. Keep your existing `src` and styling.

```antlers
{{ vite:asset src="resources/js/consent-manager.js" directory="vendor/statamic-consent-manager/frontend" hot="vendor/eminos/statamic-consent-manager/dist/frontend/vite.hot" }}
```

Apply the same attribute to the bundled stylesheet if you use it, and to any published Google, Meta Pixel or LinkedIn module tags. Leave the site's own Vite tags unchanged. Without this attribute the browser may request addon files from the site's dev server and receive a 404.

### Publish Config (Optional)

Customize cookie settings and behavior:

```bash
php artisan vendor:publish --tag=consent-manager-config
```

Config file will be published to `config/consent-manager.php`

You can customize:
- Cookie name and duration
- Cookie domain, path, secure, and SameSite attributes
- Whether consent manager loads in Live Preview mode
- [Server-side consent for private pages](#caching-and-server-side-consent)
- Debug mode settings

### Publish Translations (Optional)

Customize dialog text and button labels:

```bash
php artisan vendor:publish --tag=consent-manager-lang
```

Translation files will be published to `lang/vendor/consent-manager/`

Edit `lang/vendor/consent-manager/en/dialog.php` to customize:
- Dialog headlines and body text
- Button labels
- And more

## Configuration

All consent manager settings are stored in `content/consent-manager.yaml`, keeping your configuration in version control alongside your other content.

### Permissions

The addon registers a `manage consent manager` permission in Statamic. By default, only Super Users can access the Consent Manager in the Control Panel.

To grant access to other users or roles:
1. Navigate to **Users > Roles** in the Statamic Control Panel
2. Edit a role (e.g., "Editor")
3. Enable the **"Manage Consent Manager"** permission
4. Save the role

Users with this permission can:
- Configure consent categories and services
- Add and manage tracking scripts
- Enable and configure integrations
- Require re-consent when policies change

### Cookie Settings

Configure cookie behavior in `config/consent-manager.php`:

```php
return [
    // Cookie name for storing consent
    'cookie_name' => env('CONSENT_MANAGER_COOKIE_NAME', 'consent_manager'),
    
    // Cookie duration in days
    'cookie_duration_days' => env('CONSENT_MANAGER_COOKIE_DURATION', 180),
    
    // Cookie path
    'cookie_path' => '/',
    
    // Cookie domain (null = current domain)
    'cookie_domain' => null,
    
    // Only send cookie over HTTPS
    'cookie_secure' => true,
    
    // SameSite attribute
    'cookie_same_site' => 'Lax',
    
    // Enable consent manager in Live Preview mode
    'enable_in_live_preview' => false,
    
    // Debug mode (uses APP_DEBUG by default)
    'debug' => env('APP_DEBUG', false),
];
```

## Control Panel Setup

### Accessing the Consent Manager

1. Navigate to **Tools > Consent Manager** in the Statamic Control Panel
2. You'll see the configuration interface with categories, services, and integrations

### Managing Categories

Categories organize your tracking services into logical groups. The addon includes these default categories:

| Category | Required | Description |
|----------|----------|-------------|
| **Necessary** | ✅ Yes | Security, session management, core functionality |
| **Functional** | ❌ No | User preferences, personalization |
| **Analytics** | ❌ No | Usage statistics, performance monitoring |
| **Marketing** | ❌ No | Advertising, remarketing, conversion tracking |

**Services in required categories** are automatically consented and cannot be disabled by users. You can add, remove, or modify categories directly in the Control Panel.

A service belongs to the required set if any of its categories is required, even when it also appears in an optional category. Reject All and Save Preferences keep these services enabled; an older cookie with a denied value cannot disable them. Their scripts and conditional content render immediately, without waiting for a consent cookie. Optional services still require consent.

### Managing Services

Services represent individual tracking scripts or third-party tools that require consent.

**To add a custom service:**

1. Open **Tools → Consent Manager → Services** and click **Add Set**.
2. Fill in the service details:
   - **Name**: Display name (e.g., "Hotjar")
   - **Description**: What this service does
   - **Categories** — Select one or more categories.
   - **Scripts** — Click **Add Script**, paste the code, and choose **Head** or **Body** for each script.
3. Save the configuration

**Example service in `content/consent-manager.yaml`**

```yaml
services:
  - type: service
    enabled: true
    handle: site-analytics
    name: Site analytics
    categories:
      - analytics
    scripts:
      - placement: body
        script:
          mode: htmlmixed
          code: '<script src="/js/site-analytics.js"></script>'
```

### Built-in Integrations

Some tracking services require more sophisticated integration. Use these pre-built integrations that handle the implementation details for you.

#### Google tag / Google Tag Manager (Consent Mode v2)

One integration covers both, because Google loads them with the same snippet. The tag ID decides what you get:

| Tag ID | What loads |
| --- | --- |
| `GTM-XXXXXXX` | A Google Tag Manager container. You manage all your tags, including non-Google tags, in Tag Manager. |
| `G-`, `AW-`, `DC-`, `MC-`, `GT-` | A Google tag. Loads Google Analytics, Google Ads, Floodlight or Merchant Center directly, as configured in that product. |

Configure in Control Panel:

- **Tag ID**: Your Tag Manager container ID or Google tag ID. Lowercase IDs and surrounding spaces are accepted.
- **Consent Mapping**: Map consent categories to Google's consent types:
  - `ad_storage`, `ad_user_data`, `ad_personalization` → Marketing category
  - `analytics_storage` → Analytics category
  - `functionality_storage`, `personalization_storage` → Functional category
  - `security_storage` → Necessary category
- **Data layer consent event** (Tag Manager containers only): see below.

Google's snippet renders from `{{ consent_manager:head }}`, as Google recommends. Sites that only use `{{ consent_manager:body }}` still get it there, but tags you add to the `<head>` yourself would then run before the consent defaults are set. The integration needs `{{ consent_manager:dialog }}` on the page, like the other integrations.

How consent is applied:

1. Google's snippet sets every consent type to `denied`, except `security_storage`.
2. At `DOMContentLoaded`, the integration applies required categories and any current saved choice before starting Google's script. It skips a redundant update on a first visit if the defaults already match.
3. When the visitor makes or changes a choice, the integration sends `gtag('consent', 'update', {...})`. Granting takes effect on the current page. Revoking a service reloads the page, so scripts that already ran are gone.

Choices saved before your last **Save & Require Re-consent** are ignored until the visitor chooses again.

The browser checks the saved choice against the revision in the page. See [Caching and server-side consent](#caching-and-server-side-consent) before using a CDN or caching Antlers fragments.

##### Upgrading the Google integration

The Control Panel still takes one tag or container ID and supports the same seven consent types. You can map several types to one category. Existing service handles and saved choices carry over. GTM containers now also have an optional [data layer consent event](#data-layer-consent-event).

- **Check the ID.** The previous integration accepted any nonempty value. The new one trims spaces, converts the ID to uppercase and accepts up to 30 characters with one of the prefixes above, followed by letters or digits. An unsupported ID such as `UA-12345-1` prevents the integration from loading. Replace it or turn off the integration before saving other changes.
- **Check timing.** The default template now queues consent defaults in the head and waits for Consent Manager to start Google. Previously the body snippet loaded Google immediately. Keep any code that depends on a running container out of the early page setup. Enabling server-side consent does not change Google's startup order.
- **Review custom parameters.** The previous snippet called `gtag('config', id)`. The new one uses `gtm.js` and omits that call. Review destinations and tag settings in Google's UI. For global page parameters use `gtag('set', …)`. If your template passed per-destination options, review each one before moving it to a global setting. See [Google's API reference](https://developers.google.com/tag-platform/gtagjs/reference#config).
- **Update published files.** Compare any published `google-tag.antlers.html` with the package template before replacing it. An old copy still loads Google itself and retains its earlier timing. Deploy the updated frontend and Control Panel assets together, then [clear cached HTML](#caching-and-server-side-consent).

To change the snippet, [publish the integration templates](#publish-views-optional) and edit `google-tag.antlers.html`. Google settings go right after the consent default, for example URL passthrough:

```javascript
gtag('consent', 'default', { ... });
gtag('set', 'url_passthrough', true);
```

To serve the tag from your own domain, for example with server-side tagging, change the `data-tag-url` attribute on the integration's script tag. Keep `data-consent-manager-google-tag="{{ config:measurement_id }}"` on the same element. The loader uses it to ignore cached snippets for a different container.

##### Data layer consent event

Google's own tags in Tag Manager follow the consent state automatically. Other tags can be held back with the tag's **Advanced Settings → Consent Settings → Require additional consent for tag to fire**, but a tag that was held back when the page loaded doesn't fire when the visitor accepts later on that page. To get a trigger that fires after each choice, turn on **Data layer consent event**. The setting appears once the tag ID starts with `GTM-`.

Switching to a direct Google tag hides the event settings and stops these events. Switching back to a GTM container restores the saved settings.

With the event enabled, the integration pushes this to the data layer once on every page where the visitor has a saved choice, and again whenever they change it:

```javascript
{
    event: 'consent_manager_update', // or the event name you configured
    consent_manager: {
        categories: { necessary: true, analytics: true, marketing: false },
        services: { google_tag_analytics: true, google_tag_marketing: false, hotjar: true },
    },
}
```

A category is `true` when it is required, or when the visitor accepted every service in it. An optional category without services is always `false`. In Tag Manager:

1. Create a **Custom Event** trigger with the event name, for example `consent_manager_update`.
2. Create a **Data Layer Variable** for the value you need, for example `consent_manager.categories.marketing`.
3. Fire the tag on the trigger, with the condition that the variable equals `true`.
4. In the tag's **Advanced Settings → Tag firing options**, choose **Once per page**, so the tag doesn't fire a second time when the visitor changes their choice.

#### Meta Pixel

Configure in Control Panel:

- **Pixel ID**: Your Facebook Pixel ID
- **Required Category**: Assign to a consent category (typically Marketing)

The integration manages `fbq('consent', 'grant'|'revoke')` based on user consent.

#### LinkedIn Insight Tag

Configure in Control Panel:

- **Partner ID**: Your LinkedIn Partner ID
- **Required Category**: Assign to a consent category (typically Marketing)

### Consent Versioning

The addon tracks consent revisions using ISO 8601 timestamps. When you make significant changes to your privacy policy or tracking setup:

1. Click **"Save & Require Re-consent"** in the Control Panel
2. The `consent_revision_date` is updated automatically (e.g., `2024-11-11T15:30:00+00:00`)
3. Clear any external caches as described below. Visitors see the dialog again when they receive the updated page.
4. Until they choose again, their old choice is ignored: optional scripts, consent-gated content and Google consent stay denied
5. Users must provide fresh consent with the updated terms

**When to use "Save & Require Re-consent":**
- Adding new tracking categories or services
- Changing data retention policies
- Updating your privacy policy significantly
- Adding new third-party data processors
- Changing the purpose of data collection

### Caching and server-side consent

**Neither mode makes an AJAX request to check consent.** The page includes the current revision, and the visitor's choice lives in a cookie. Scripts that load after the check can make their own network requests. Required services render immediately in both modes.

| For a returning visitor with a valid choice | Browser check (default) | Server-side check enabled |
| --- | --- | --- |
| Optional scripts and embeds | Wait inside HTML `<template>` elements until Consent Manager checks the cookie. | PHP includes accepted items directly in the HTML, so the browser can start loading them earlier. |
| Shared HTML caches | Visitors can receive the same HTML and activate different services. | A cache could serve one visitor's accepted items to someone else. Use only on uncached sites. |
| JavaScript disabled | Optional items remain blocked. | Previously accepted HTML, such as an iframe, can still render. Scripts cannot run. |

Both modes need JavaScript for the banner and for changing a choice. The setting affects custom scripts, integrations that wait for consent, and `{{ consent_manager:require }}` content. The built-in Google integration always loads through JavaScript with Consent Mode, even when optional storage is denied.

**After changing settings or upgrading the addon**

- Saving in the Control Panel clears Statamic's static page cache when enabled. The settings apply site-wide. If you deploy YAML or update the addon directly, clear Statamic's static pages as part of deployment.
- Keep `{{ consent_manager:dialog }}` outside Antlers `{{ cache }}` blocks. Clear any cached fragments containing addon tags when settings or assets change.
- Purge cached HTML at your CDN or reverse proxy after a settings change, especially after **Save & Require Re-consent**. Until the new page reaches the browser, the old revision can still match an old cookie. If you cannot purge reliably, bypass shared HTML caching for those pages.

**Private pages only**

If your site never shares HTML between visitors, you can restore immediate server rendering of previously accepted scripts and content by setting `CONSENT_MANAGER_SERVER_SIDE_CONSENT=true` (`server_side_consent` in the addon config). The addon still defers optional content when Statamic static caching is enabled or it is rendering an Antlers cache block. Leave this option off for CDNs and other shared caches.

## Usage

### Basic Implementation

Add the consent dialog Antlers tags to your layout (typically in `layout.antlers.html`):

```antlers
<!DOCTYPE html>
<html>
<head>
    <title>{{ title }}</title>
    <link rel="stylesheet" href="{{ mix src='css/site.css' }}">
    
    {{# Load consent manager scripts in head #}}
    {{ consent_manager:head }}
</head>
<body>
    {{ template_content }}
    
    {{# Render consent dialog and body scripts #}}
    {{ consent_manager:dialog }}
    {{ consent_manager:body }}
</body>
</html>
```

### What Gets Rendered

Use all three tags together in your layout for full functionality:

- `{{ consent_manager:head }}`:
  - Renders integration and custom service scripts intended for the `<head>`, respecting consent strategies.
  - Loads the Google tag / Google Tag Manager integration. Place it as high in the `<head>` as you can.
- `{{ consent_manager:dialog }}`:
  - Renders the JSON payload (configuration for the JavaScript) and the consent dialog UI markup.
  - Includes the main Consent Manager JavaScript via the dialog view.
- `{{ consent_manager:body }}`:
  - Renders integration and custom service scripts intended for placement before `</body>`, wrapped so that execution depends on consent.

### Triggering the Dialogs

Users can reopen the consent dialogs to change their preferences:

```antlers
{{# Show the banner #}}
<button onclick="window.consentManager.showBanner()">
    Show Consent Banner
</button>

{{# Show the preferences dialog #}}
<button onclick="window.consentManager.showPreferences()">
    Manage Cookie Preferences
</button>
```

### Conditional Content (Embeds)

Use the `{{ consent_manager:require }}` tag to conditionally render content that requires consent, like YouTube embeds or Google Maps.

**First, add the service in the Control Panel:**
1. Navigate to **Tools > Consent Manager > Services**
2. Add a new service (e.g., "YouTube") and assign it to a category (e.g., Marketing)
3. Leave the scripts field empty - you're only creating the service for consent tracking
4. Save the configuration

**Then use the tag in your templates:**

```antlers
{{ consent_manager:require service="youtube" }}
    <iframe src="https://www.youtube.com/embed/VIDEO_ID" 
            width="560" 
            height="315" 
            frameborder="0" 
            allowfullscreen>
    </iframe>
    
    {{ placeholder }}
        <div class="consent-placeholder">
            <p>This content requires consent to the YouTube service.</p>
            <button data-give-consent="youtube">
                Allow YouTube
            </button>
        </div>
    {{ /placeholder }}
{{ /consent_manager:require }}
```

**How it works:**
- If the user has already consented to the service, the browser activates the content when Consent Manager initializes
- If not, the placeholder is shown instead
- When the user clicks a button with `data-give-consent="youtube"`, consent is granted and the content loads without a page refresh
- The placeholder wrapper uses `display: contents` so it won't affect your layout

## API Reference

### JavaScript API

Access the consent manager globally:

```javascript
// Check if user has consented to a specific service
const hasYouTube = window.consentManager.getServiceConsent('youtube'); // true or false
// Google tag services are named google_tag_<category handle>
const hasGoogleAnalytics = window.consentManager.getServiceConsent('google_tag_analytics'); // true or false

// Grant consent to a specific service programmatically
window.consentManager.grantConsentToService('youtube');

// Get all consent data
const allConsent = window.consentManager.getAllConsent();
console.log(allConsent.services); // { youtube: true, google_tag_analytics: false, ... }
console.log(allConsent.revision_date); // ISO 8601 timestamp or null

// Show dialogs programmatically
window.consentManager.showBanner();      // Show the consent banner
window.consentManager.showPreferences(); // Show the preferences dialog

// Listen for consent changes
document.addEventListener('consent-manager:preferences-updated', (event) => {
    console.log('Consent updated:', event.detail.consentData);
    console.log('Integration states:', event.detail.integrations);
});
```

### Antlers Tags

#### `{{ consent_manager:head }}`

Renders tracking scripts that should be placed in the `<head>` section.

```antlers
<head>
    {{ consent_manager:head }}
</head>
```

#### `{{ consent_manager:dialog }}`

Renders the consent dialog UI and configuration payload.

```antlers
<body>
    {{ consent_manager:dialog }}
</body>
```

#### `{{ consent_manager:body }}`

Renders tracking scripts that should be placed before `</body>`.

```antlers
<body>
    {{ consent_manager:body }}
</body>
```

#### `{{ consent_manager:require }}`

Conditionally renders content based on consent to a specific service.

**Parameters:**
- `service` (required): The service identifier (slug)

**Example:**

```antlers
{{ consent_manager:require service="youtube" }}
    <iframe src="https://www.youtube.com/embed/VIDEO_ID"></iframe>
    
    {{ placeholder }}
        <div class="consent-placeholder">
            <p>Please consent to YouTube to view this content.</p>
            <button data-give-consent="youtube">Allow YouTube</button>
        </div>
    {{ /placeholder }}
{{ /consent_manager:require }}
```

**Note:** You can also use `{{ slot:placeholder }}` syntax if you prefer the explicit slot naming.

## Customization

### Custom Dialog Styling

Publish the views to customize the consent dialog appearance:

```bash
php artisan vendor:publish --tag=consent-manager-views
```

Then edit `resources/views/vendor/consent-manager/dialog/consent-dialog.antlers.html`.

The bundled stylesheet contains Tailwind utilities, a reset and theme defaults scoped to `dialog[data-consent-manager]`. Its CSS variables are namespaced, so you can leave it included alongside your site's Tailwind or another CSS framework. The dialog's class names and JavaScript data attributes are unchanged; existing published templates can use the updated assets.

#### Using Your Site's Tailwind Build

If your site uses Tailwind CSS v4, you can remove the addon's stylesheet `<link>` from the published template and generate the dialog styles with your own build. Removing the stylesheet avoids loading a second Tailwind bundle, but your build must include every class used in the dialog, including its state variants. The dialog then uses your site's theme and reset.

For a stylesheet at `resources/css/site.css`, explicitly register the published template and retain the placeholder helper:

```css
@import "tailwindcss";
@source "../views/vendor/consent-manager/dialog";

[data-consent-placeholder] {
    display: contents;
}
```

Keep the JavaScript `<script>` in the template and rebuild your site's assets. Sites using Tailwind v3 should keep the bundled stylesheet or adapt the dialog's v4 utilities and variants to their build.

If you override the bundled dialog with another styling framework, retain the `dialog` elements and their `data-consent-manager` attributes, or replace the bundled styles as well.

### Customizing Text and Labels

All dialog text, button labels, and descriptions are stored in translation files. Publish the language files to customize them:

```bash
php artisan vendor:publish --tag=consent-manager-lang
```

Then edit `lang/vendor/consent-manager/en/dialog.php` to customize:

- Dialog headline and body text
- Button labels (Accept All, Save Preferences, etc.)
- Category and integration descriptions
- Any other user-facing text

This allows you to translate the consent dialog into multiple languages or adjust the messaging to match your brand voice.

Google Tag service labels and descriptions reflect the consent types mapped to each category. For example, `functionality_storage` produces **Google Tag (Functionality)**, while advertising consent types produce **Google Tag (Advertising)**. A category containing multiple purposes lists each purpose once. The service handles and saved consent preferences remain unchanged.

Customize these strings under `integrations.google_tag.service_name`, `integrations.google_tag.purposes`, and `integrations.google_tag.storage_descriptions` in the published language file. Missing keys fall back to the package defaults, so existing published files continue to work. If you customized the old generic `integrations.google_tag.description`, that wording remains in use for a mapping until you customize one of its purpose-specific descriptions or remove the generic override. An unchanged copy of the old package description uses the new purpose-specific defaults. The defaults describe Google's [consent types](https://developers.google.com/tag-platform/security/concepts/consent-mode#consent_types); review them against the services configured on your site.

### Debug Mode

Enable debug logging by setting `APP_DEBUG=true` in your `.env` file:

```env
APP_DEBUG=true
```

**Console output:**
```
[Consent Manager] Debug mode enabled
[Consent Manager] Current revision date: 2024-11-11T15:30:00+00:00
[Consent Manager] Registered integration: google_tag
[Consent Manager] Registered integration: meta_pixel
[Consent Manager] Applying updates to 2 integration(s)
[Consent Manager] Saved consent with revision date: 2024-11-11T15:30:00+00:00
[Consent Manager] Re-consent required - revision date changed
```

## Support

For support, questions, or feature requests, please visit the GitHub repository.

## License

This is a commercial addon that requires a license for production use.

[Purchase a license on the Statamic Marketplace →](https://statamic.com/addons/kiwikiwi/consent-manager)
