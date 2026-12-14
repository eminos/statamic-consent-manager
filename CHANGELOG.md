# Changelog

All notable changes to Statamic Consent Manager will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.2.1] - 2026-12-14

### Fixed
- Running `npm run dev` on a site no longer sends the consent dialog's JavaScript, stylesheet and integration modules to the site's Vite server. This fixes 404s that prevented the banner, Google tag and embed buttons from working during local development.

### Upgrade Notes
- Sites using the bundled templates need no extra changes. If you [published or customized the templates](DOCUMENTATION.md#local-development-with-vite), add `hot="vendor/eminos/statamic-consent-manager/dist/frontend/vite.hot"` to each addon `vite:asset` tag in those copies. Leave the site's own Vite tags unchanged.

## [2.2.0] - 2026-12-14

### Added
- Google Tag Manager containers can push an optional data layer event after a visitor chooses, when their choice changes, and once on each later page. The default event name is `consent_manager_update`. The event includes category and service choices.
- The Google integration template supports a custom script URL through `data-tag-url`.

### Changed
- Optional scripts and gated content now wait for the browser to check the consent cookie by default. This keeps one visitor's choices out of shared HTML and requires no extra request. Required services still render immediately.
- The Control Panel now labels the integration **Google tag / Google Tag Manager** and the ID field **Tag ID**. Consent types use Google's names.
- The Google integration uses `gtm.js` and omits the deprecated `gtag('config')` call. It trims and uppercases IDs before loading.

### Fixed
- Queue consent defaults in the head and apply saved consent before starting Google. Fall back to the body when the head tag is absent. Ignore cached snippets for a different container and avoid loading the same tag twice.
- Skip redundant first-visit consent updates while still sending an explicit rejection.
- Ignore outdated choices after **Save & Require Re-consent**. Invalid cookies prompt a new choice. Control Panel saves clear Statamic's static page cache when enabled.

### Upgrade Notes
- Requirements remain PHP 8.3+ and Statamic 6. No content migration or npm build is needed. Existing mappings, service handles and valid consent cookies carry over.
- **Check the tag ID.** Enabled integrations require a `GTM-`, `G-`, `AW-`, `DC-`, `MC-` or `GT-` ID of up to 30 characters. Unsupported IDs such as `UA-12345-1` no longer load and must be replaced or disabled before saving.
- **Update assets and templates.** The normal Statamic install step publishes both bundles. If deployment skips Composer scripts, run `php artisan vendor:publish --tag=consent-manager-assets --force`. Merge any customizations in a published `google-tag.antlers.html` with the [new template](resources/views/integrations/google-tag.antlers.html) to get the loading fix. Old copies retain their previous timing.
- **Clear cached HTML** after deployment, including Antlers fragments and external caches. Purge CDN pages again after changing settings or requesting re-consent.
- **Check script timing.** Sites that never share HTML between visitors can restore earlier rendering of accepted optional content with `CONSENT_MANAGER_SERVER_SIDE_CONSENT=true`. See [caching and server-side consent](DOCUMENTATION.md#caching-and-server-side-consent) and [upgrading the Google integration](DOCUMENTATION.md#upgrading-the-google-integration).

## [2.1.0] - 2026-11-16

### Added
- Purpose-specific Google Tag service labels and translated descriptions based on the mapped consent types (#3).
- Browser regression coverage for stylesheet isolation and required-service consent behavior.

### Fixed
- Parse Antlers variables, modifiers, and partials inside `consent_manager:require`, including both placeholder syntaxes, while preserving the surrounding context (#4).
- Isolate the bundled Tailwind reset, utilities, theme variables, and custom property registrations from the host website (#5).
- Keep required services enabled through Reject All, saving preferences, stale cookies, and Google consent updates, including services assigned to both required and optional categories.
- Render required scripts consistently on the server without waiting for a consent cookie.
- Merge published translation overrides with package defaults and preserve customized legacy Google Tag descriptions.

### Upgrade Notes
- PHP and Statamic requirements remain unchanged: PHP 8.3+ and Statamic 6.
- Compiled frontend assets and their Vite manifest are included. Assets publish automatically during the Statamic install/update process; no npm build is needed on the consuming site.
- Existing dialog classes, data attributes, service handles, and consent cookie structure are preserved.
- Sites using their own Tailwind v4 build can still remove the bundled stylesheet after including the dialog classes and placeholder helper in their build. See the customization documentation.
- Required services now remain active regardless of previously denied cookie values. Optional services remain subject to consent.

## [2.0.2] - 2026-05-25

### Fixed
- Fix PHP 8.4 deprecation warning from implicit nullable controller parameter.

## [2.0.1] - 2026-02-19

### Fixed
- Fix automatic asset publishing after installation.

## [2.0.0] - 2026-02-06

### Changed
- Statamic 6 support (Vue 3)

## [1.0.0] - 2025-12-18

### Added
- Initial release
- Service-level consent management with category organization
- Control Panel interface for managing categories, services, and tracking scripts
- Built-in integrations: Google Tag (Consent Mode v2), Meta Pixel, LinkedIn Insight Tag
- Custom script support with conditional loading based on consent
- Native HTML `<dialog>` elements for accessibility
- Tailwind CSS styled dialogs (fully customizable)
- Permission-based Control Panel access
- Configurable cookie settings via config file
- Live Preview mode control
- Consent versioning with ISO 8601 timestamps
- "Save & Require Re-consent" functionality for GDPR compliance
- Required categories (automatically consented, cannot be disabled)
- Conditional content rendering with `{{ consent_manager:require }}` tag
- JavaScript API for programmatic consent management
- Multi-language support via Laravel translation files
- Debug mode tied to `APP_DEBUG`
- Zero dependencies (vanilla JavaScript)
