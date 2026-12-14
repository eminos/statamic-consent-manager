<p align="center">
    <img src="docs/banner.png" alt="Statamic Consent Manager Banner" width="100%" style="border-radius:12px;">
</p>

# Statamic Consent Manager

A powerful, GDPR-compliant consent management solution ("cookie banner") for Statamic CMS that gives you complete control over tracking scripts and user privacy.

[Features](#features) • [Installation](#installation) • [Quick Start](#quick-start) • [Documentation](#documentation) • [Support](#support)

## Why Statamic Consent Manager?

Most cookie banner solutions are either too simple (just a "we use cookies" message) or too complex (expensive third-party SaaS platforms). **Statamic Consent Manager** is the perfect middle ground:

- **Native to Statamic**: Managed entirely within your Statamic Control Panel.
- **Privacy First**: Optional custom scripts wait for consent. Google loads with Consent Mode and optional storage denied by default.
- **Developer Friendly**: Built with Antlers and Tailwind, making it easy to style and extend.
- **Compliance Made Easy**: Built-in support for Google Consent Mode v2 and other major platforms.

[![Statamic 5.0+](https://img.shields.io/badge/Statamic-5.0+-FF269E?style=flat&logo=statamic)](https://statamic.com) [![Statamic 6.0+](https://img.shields.io/badge/Statamic-6.0+-FF269E?style=flat&logo=statamic)](https://statamic.com) [![Commercial License](https://img.shields.io/badge/License-Commercial-orange)](LICENSE.md)

<p align="center">
    <a href="docs/screenshot-1.png"><img src="docs/screenshot-1.png" width="32%" alt="Screenshot 1"></a>
    <a href="docs/screenshot-2.png"><img src="docs/screenshot-2.png" width="32%" alt="Screenshot 2"></a>
    <a href="docs/screenshot-3.png"><img src="docs/screenshot-3.png" width="32%" alt="Screenshot 3"></a>
    <br>
    <a href="docs/screenshot-4.png"><img src="docs/screenshot-4.png" width="32%" alt="Screenshot 4"></a>
    <a href="docs/screenshot-5.png"><img src="docs/screenshot-5.png" width="32%" alt="Screenshot 5"></a>
    <a href="docs/screenshot-6.png"><img src="docs/screenshot-6.png" width="32%" alt="Screenshot 6"></a>
</p>

## Statamic support

| Statamic version | Addon version | Addon branch |
| --- | --- | --- |
| Statamic 5 | `1.x` | `1.x` |
| Statamic 6 | `2.x` | `main` |

## Features

### Powerful & Flexible
- **Service-level Consent** - Users consent to individual services, organized into logical categories (Analytics, Marketing, etc.)
- **Built-in Integrations** - Google tag and Google Tag Manager with Consent Mode v2, Meta Pixel, and LinkedIn Insight Tag ready out of the box
- **Custom Script Support** - Add any third-party script with conditional loading based on consent
- **Control Panel Management** - Manage categories, services, and tracking scripts without touching code
- **Conditional Content** - Show placeholders for YouTube embeds, Google Maps, and other content requiring consent
- **Smart Cookie Management** - Automatically stores and respects user preferences for 180 days (configurable)
- **Permission-based Access** - Control Panel access restricted by Statamic permissions

### Fully Customizable
- **Publishable Views** - Complete control over dialog markup and styling using Antlers templates
- **Native Dialog Elements** - Built on semantic HTML `<dialog>` elements for accessibility
- **Tailwind CSS Out of the Box** - Pre-styled dialogs you can fully customize or replace
- **Multi-language Support** - Translate all text via Laravel's translation files
- **Flexible Script Placement** - Load scripts in `<head>` or before `</body>`
- **Configurable Settings** - Customize cookie name, duration, and behavior via config file

### Developer Experience
- **Simple JavaScript API** - Easy-to-use methods for checking consent and triggering dialogs
- **Debug Mode** - Built-in console logging tied to Laravel's `APP_DEBUG`
- **Live Preview Control** - Optionally disable in Statamic's Live Preview mode
- **Zero Dependencies** - Lightweight vanilla JavaScript, no frameworks required

### Compliance Ready
- **Consent controls** - Apply visitor choices to custom scripts, embedded content and built-in integrations
- **Consent Versioning** - Require re-consent when you make significant changes to your privacy policy
- **Required Categories** - Mark essential functionality as required (e.g., security, functionality)
- **Granular Control** - Per-service consent for maximum transparency
- **Revocation Support** - Users can withdraw consent at any time with automatic page reload

## Installation

This is a commercial addon. [Purchase a license on the Statamic Marketplace →](https://statamic.com/addons/kiwikiwi/consent-manager)

```bash
composer require eminos/statamic-consent-manager
```

That's it! The addon automatically publishes its assets during installation.

## Quick Start

1. **Add tags to your layout:**

```antlers
<head>
    {{ consent_manager:head }}
</head>
<body>
    {{ consent_manager:dialog }}
    {{ consent_manager:body }}
</body>
```

2. **Configure in Control Panel:**
   - Navigate to **Tools > Consent Manager**
   - Add your tracking services and scripts
   - Enable built-in integrations (Google tag / Google Tag Manager, Meta Pixel, etc.)

3. **Save and test.** Open your site in a private window, make a choice, then reload to check that the site remembers it.

### Returning visitors and caching

By default, the browser checks a saved choice against the revision in the page before activating optional scripts and embeds. This check needs **no AJAX request**. Required services render immediately.

If your site never shares cached HTML between visitors, you can enable earlier rendering with `CONSENT_MANAGER_SERVER_SIDE_CONSENT=true`. Leave it off for shared caches. After **Save & Require Re-consent**, purge cached HTML at your CDN or reverse proxy so visitors get the new revision. See [caching and server-side consent](DOCUMENTATION.md#caching-and-server-side-consent) for the trade-offs.

## Documentation

Complete documentation is available in [DOCUMENTATION.md](DOCUMENTATION.md):

- [Installation & Setup](DOCUMENTATION.md#installation)
- [Configuration Options](DOCUMENTATION.md#configuration)
- [Control Panel Guide](DOCUMENTATION.md#control-panel-setup)
- [Upgrading the Google integration](DOCUMENTATION.md#upgrading-the-google-integration)
- [Usage Examples](DOCUMENTATION.md#usage)
- [API Reference](DOCUMENTATION.md#api-reference)
- [Customization Guide](DOCUMENTATION.md#customization)

## Built-in Integrations

### Google tag / Google Tag Manager (Consent Mode v2)
Loads a Google tag (`G-`, `AW-`, …) or a Google Tag Manager container (`GTM-`) with Consent Mode v2. The addon applies saved consent before starting the tag. GTM containers can also receive a [data layer consent event](DOCUMENTATION.md#data-layer-consent-event) to trigger other tags when visitors choose.

### Meta Pixel
Manage Facebook Pixel consent with automatic grant/revoke handling.

### LinkedIn Insight Tag
Track conversions and audience building with proper consent management.

## Support

For support, questions, or feature requests, please open an issue on this GitHub repository.

## License

This is a commercial addon that requires a license for production use.

[Purchase a license on the Statamic Marketplace →](https://statamic.com/addons/kiwikiwi/consent-manager)

See [LICENSE.md](LICENSE.md) for full license terms.

Copyright © 2026 Emin Jasarevic

---

Made by [kiwikiwi](https://kiwikiwi.se) for the Statamic community
