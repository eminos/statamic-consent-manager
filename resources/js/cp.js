import ConsentManagerPublishForm from './components/ConsentManagerPublishForm.vue';

Statamic.booting(() => {
    Statamic.$conditions.add('consentManagerIsGtm', ({ target }) => /^\s*GTM-/i.test(target));
    Statamic.$components.register('consent-manager-publish-form', ConsentManagerPublishForm);
});
