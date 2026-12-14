<?php

use Statamic\Facades\Parse;

const CURRENT_REVISION = '2026-12-01T10:00:00+00:00';

beforeEach(function () {
    unset($_COOKIE[config('consent-manager.cookie_name')]);
    $this->createTestConfig([
        'consent_revision_date' => CURRENT_REVISION,
        'categories' => [
            ['name' => 'Necessary', 'required' => true],
            ['name' => 'Analytics', 'required' => false],
        ],
        'services' => [
            ['name' => 'Required', 'handle' => 'required', 'categories' => ['necessary'], 'scripts' => [['placement' => 'head', 'script' => '<script>requiredFeature()</script>']]],
            ['name' => 'Optional', 'handle' => 'optional', 'categories' => ['analytics'], 'scripts' => [['placement' => 'head', 'script' => '<script>optionalFeature()</script>']]],
        ],
        'integrations' => [],
    ]);
});

afterEach(function () {
    unset($_COOKIE[config('consent-manager.cookie_name')]);
    $this->cleanupTestConfig();
});

function grantOptionalConsent(?string $revision): void
{
    $_COOKIE[config('consent-manager.cookie_name')] = json_encode(array_filter([
        'services' => ['required' => true, 'optional' => true],
        'revision_date' => $revision,
    ]));
}

it('defers optional scripts when consent was given before the last re-consent request', function (?string $revision) {
    config(['consent-manager.server_side_consent' => true]);
    grantOptionalConsent($revision);

    expect((string) Parse::template('{{ consent_manager:head }}'))
        ->toContain('<script>requiredFeature()</script>')
        ->toContain('data-service-handle="optional"');
})->with([
    'older revision' => '2026-01-01T10:00:00+00:00',
    'no revision' => null,
]);

it('loads optional scripts when consent matches the current revision', function () {
    config(['consent-manager.server_side_consent' => true]);
    grantOptionalConsent(CURRENT_REVISION);

    expect((string) Parse::template('{{ consent_manager:head }}'))
        ->toContain('<script>optionalFeature()</script>')
        ->not->toContain('data-service-handle="optional"');
});

it('defers consent-gated content when consent predates the current revision', function () {
    config(['consent-manager.server_side_consent' => true]);
    grantOptionalConsent('2026-01-01T10:00:00+00:00');

    expect((string) Parse::template('{{ consent_manager:require service="optional" }}<p>Video</p>{{ /consent_manager:require }}'))
        ->toContain('<template data-consent-manager-script data-service-handle="optional"><p>Video</p></template>');
});

it('keeps visitor choices out of shared scripts and gated content', function (?string $strategy, bool $private) {
    config(['statamic.static_caching.strategy' => $strategy]);
    if ($private) {
        config(['consent-manager.server_side_consent' => true]);
    }
    grantOptionalConsent(CURRENT_REVISION);

    $markup = '{{ consent_manager:head }}{{ consent_manager:require service="optional" }}<p>Video</p>{{ /consent_manager:require }}';
    $withConsent = (string) Parse::template($markup);
    unset($_COOKIE[config('consent-manager.cookie_name')]);

    expect($withConsent)->toBe((string) Parse::template($markup))
        ->toContain('<script>requiredFeature()</script>', 'data-service-handle="optional"><p>Video</p>');
})->with([
    'default including CDN' => [null, false],
    'half measure' => ['half', true],
    'full measure' => ['full', true],
]);

it('defers optional scripts inside an Antlers cache even with server-side consent enabled', function () {
    config(['consent-manager.server_side_consent' => true]);
    grantOptionalConsent(CURRENT_REVISION);
    expect((string) Parse::template('{{ cache key="consent-head" }}{{ consent_manager:head }}{{ /cache }}'))
        ->toContain('data-service-handle="optional"');
});

it('ignores partially invalid cookies in server-side rendering', function () {
    config(['consent-manager.server_side_consent' => true]);
    $_COOKIE[config('consent-manager.cookie_name')] = json_encode([
        'revision_date' => CURRENT_REVISION,
        'services' => ['optional' => true, 'other' => 'no'],
    ]);
    expect((string) Parse::template('{{ consent_manager:head }}'))->toContain('data-service-handle="optional"');
});
