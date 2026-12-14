/**
 * Google tag / Google Tag Manager: Consent Mode v2.
 *
 * google-tag.antlers.html sets the consent default. This module sends the
 * visitor's saved choice, then starts the tag and loads Google's script from
 * the template's data-tag-url, so Google's first hit already has the right
 * consent. After that it sends a consent update whenever the visitor's choice
 * changes and, for Tag Manager containers, an optional data layer event.
 */

// The consent default in google-tag.antlers.html.
const DEFAULT_STATE = {
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied',
    analytics_storage: 'denied',
    functionality_storage: 'denied',
    personalization_storage: 'denied',
    security_storage: 'granted'
};

// Key order differs between objects built in different places.
function serializeState(state, hasChoice) {
    return JSON.stringify([hasChoice, Object.keys(state).sort().map(key => [key, state[key]])]);
}

export class GoogleTagIntegration {
    constructor(consentManager) {
        this.consentManager = consentManager;
        this.config = null;
        this.lastStateSerialized = null;
        this.lastEventSerialized = null;
        this.tagStarted = false;
    }

    getName() {
        return 'google_tag';
    }

    loadConfig(integrationsPayload) {
        this.config = integrationsPayload.google_tag || null;
    }

    isEnabled() {
        return !!(
            this.config &&
            this.config.enabled &&
            this.config.measurement_id
        );
    }

    computeState() {
        if (!this.isEnabled()) {
            return null;
        }

        const baseState = { ...DEFAULT_STATE };

        const serviceMapping = this.config.service_mapping || {};

        Object.entries(serviceMapping).forEach(([serviceHandle, storages]) => {
            if (!Array.isArray(storages)) {
                return;
            }

            const granted = this.consentManager.getServiceConsent(serviceHandle);
            const value = granted ? 'granted' : 'denied';

            storages.forEach(storageKey => {
                if (storageKey) {
                    baseState[storageKey] = value;
                }
            });
        });

        return baseState;
    }

    applyConsentUpdate() {
        if (!this.isEnabled()) {
            return;
        }

        window.dataLayer = window.dataLayer || [];

        if (typeof window.gtag !== 'function') {
            window.gtag = function gtag() {
                window.dataLayer.push(arguments);
            };
        }

        const state = this.computeState();

        if (!state) {
            return;
        }

        // An explicit rejection is a choice even if the defaults already deny storage.
        const hasChoice = this.consentManager.hasConsentChoice();
        const serialized = serializeState(state, hasChoice);

        // Compare with the actual queued default, including template customizations.
        if (!hasChoice && this.lastStateSerialized === null) {
            const initial = window.dataLayer.findLast(
                entry => entry?.[0] === 'consent' && entry[1] === 'default'
            )?.[2];
            if (initial) {
                this.lastStateSerialized = serializeState(initial, false);
            }
        }

        if (serialized !== this.lastStateSerialized) {
            this.lastStateSerialized = serialized;
            window.gtag('consent', 'update', state);
        }

        this.startTag();
        this.pushConsentEvent();
    }

    /**
     * Runs once, after the saved choice has been sent. Templates published
     * before 2.2 have no data-tag-url and load Google's tag themselves.
     */
    startTag() {
        if (this.tagStarted) {
            return;
        }

        this.tagStarted = true;

        // A cached head may still reference an old container. Only trust a
        // loader paired with the current dialog payload, including custom URLs.
        const id = CSS.escape(this.config.measurement_id);
        const tagUrl = document.querySelector(`script[data-consent-manager-google-tag="${id}"][data-tag-url]`)?.dataset.tagUrl;

        if (!tagUrl) {
            return;
        }

        window.gtag('js', new Date());

        const script = document.createElement('script');
        script.async = true;
        script.src = tagUrl;
        document.head.appendChild(script);
    }

    /**
     * Lets Tag Manager triggers fire non-Google tags once the visitor has chosen,
     * on the page where they choose and on every page after that. Pushed again
     * on the same page only when the choice changes.
     */
    pushConsentEvent() {
        if (!this.config.consent_event || !this.consentManager.hasConsentChoice()) {
            return;
        }

        const services = {};
        this.consentManager.services.forEach(service => {
            if (service?.handle) {
                services[service.handle] = this.consentManager.getServiceConsent(service.handle);
            }
        });

        const categories = {};
        this.consentManager.categories.forEach(category => {
            if (!category?.handle) {
                return;
            }

            const inCategory = this.consentManager.services.filter(service => service?.categories?.includes(category.handle));
            categories[category.handle] = !!category.required
                || (inCategory.length > 0 && inCategory.every(service => services[service.handle]));
        });

        const serialized = JSON.stringify({ categories, services });

        if (serialized === this.lastEventSerialized) {
            return;
        }

        this.lastEventSerialized = serialized;
        window.dataLayer.push({
            event: this.config.consent_event,
            consent_manager: { categories, services },
        });
    }

    getState() {
        if (!this.isEnabled()) {
            return null;
        }

        return {
            measurement_id: this.config.measurement_id,
            state: this.computeState()
        };
    }
}

document.addEventListener('DOMContentLoaded', () => {
    if (window.consentManager) {
        window.consentManager.registerIntegration(new GoogleTagIntegration(window.consentManager));
    }
});
