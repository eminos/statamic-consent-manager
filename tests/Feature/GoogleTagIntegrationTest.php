<?php

use Eminos\StatamicConsentManager\Integrations\GoogleTagIntegration;
use Statamic\Facades\Parse;

afterEach(function () {
    $this->cleanupTestConfig();
});

it('shows distinct Google Tag purposes under custom category handles', function () {
    $mapping = [
        ['category' => 'experience', 'storage_types' => ['functionality_storage']],
        ['category' => 'measurement', 'storage_types' => ['analytics_storage']],
        ['category' => 'advertising', 'storage_types' => ['ad_storage', 'ad_user_data', 'ad_personalization']],
    ];
    $this->createTestConfig([
        'categories' => array_map(fn ($item) => ['handle' => $item['category'], 'name' => ucfirst($item['category'])], $mapping),
        'services' => [],
        'integrations' => ['google_tag' => [
            'enabled' => true,
            'measurement_id' => 'G-EXAMPLE',
            'consent_mapping' => $mapping,
        ]],
    ]);

    $output = (string) Parse::template('{{ consent_manager:dialog }}');
    expect($output)
        ->toContain('Google Tag (Functionality)')
        ->toContain('Google Tag (Analytics)')
        ->toContain('Google Tag (Advertising)')
        ->toContain('Stores preferences for website features, such as language settings.')
        ->not->toContain((new GoogleTagIntegration())->description());

    foreach (['experience', 'measurement', 'advertising'] as $handle) {
        expect(substr_count($output, 'data-consent-manager-service-toggle="google_tag_'.$handle.'"'))->toBe(1);
    }

    preg_match('/<script type="application\/json" data-consent-manager="payload">(.*?)<\/script>/s', $output, $matches);
    $payload = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    expect(array_column($payload['services'], 'handle'))->toBe(['google_tag_experience', 'google_tag_measurement', 'google_tag_advertising']);
    expect($payload['integrations']['google_tag']['service_mapping'])->toBe([
        'google_tag_experience' => ['functionality_storage'],
        'google_tag_measurement' => ['analytics_storage'],
        'google_tag_advertising' => ['ad_storage', 'ad_user_data', 'ad_personalization'],
    ]);
});

it('describes each mapped consent type', function (string $storage, string $purpose, string $description) {
    $service = (new GoogleTagIntegration())->generateServices(['service_mapping' => ['google_tag_custom' => [$storage]]])[0];

    expect($service['name'])->toBe('Google Tag ('.$purpose.')');
    expect($service['description'])->toBe($description);
    expect($service['handle'])->toBe('google_tag_custom');
    expect($service['storage_types'])->toBe([$storage]);
})->with([
    ['functionality_storage', 'Functionality', 'Stores preferences for website features, such as language settings.'],
    ['personalization_storage', 'Personalization', 'Stores information for personalized content, such as video recommendations.'],
    ['security_storage', 'Security', 'Stores information for authentication, fraud prevention, and other security features.'],
    ['analytics_storage', 'Analytics', 'Stores information to measure website visits and usage.'],
    ['ad_storage', 'Advertising', 'Stores information for advertising.'],
    ['ad_user_data', 'Advertising', 'Allows user data to be sent to Google for advertising.'],
    ['ad_personalization', 'Advertising', 'Allows personalized advertising.'],
]);

it('combines mixed purposes without repeating advertising labels or descriptions', function () {
    $storageTypes = ['analytics_storage', 'ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage'];
    $service = (new GoogleTagIntegration())->generateServices(['service_mapping' => ['google_tag_custom' => $storageTypes]])[0];

    expect($service['name'])->toBe('Google Tag (Analytics, Advertising)');
    expect(substr_count($service['description'], 'Stores information to measure website visits and usage.'))->toBe(1);
    expect($service['description'])->toContain('Allows user data to be sent to Google for advertising.', 'Allows personalized advertising.');
    expect($service['storage_types'])->toBe($storageTypes);
});

it('falls back to the integration description for unrecognized consent types', function () {
    $integration = new GoogleTagIntegration();
    $service = $integration->generateServices(['service_mapping' => ['google_tag_custom' => ['future_storage']]])[0];

    expect($service['name'])->toBe($integration->name());
    expect($service['description'])->toBe($integration->description());
});

function googleTagSiteConfig(array $googleTag = [], array $extra = []): array
{
    return array_merge([
        'categories' => [
            ['handle' => 'necessary', 'name' => 'Necessary', 'required' => true],
            ['handle' => 'analytics', 'name' => 'Analytics'],
            ['handle' => 'marketing', 'name' => 'Marketing'],
        ],
        'services' => [],
        'consent_revision_date' => '2026-12-01T10:00:00+00:00',
        'integrations' => ['google_tag' => array_merge([
            'enabled' => true,
            'measurement_id' => 'GTM-ABC1234',
            'consent_mapping' => [
                ['category' => 'necessary', 'storage_types' => ['security_storage']],
                ['category' => 'analytics', 'storage_types' => ['analytics_storage']],
                ['category' => 'marketing', 'storage_types' => ['ad_storage', 'ad_user_data', 'ad_personalization']],
            ],
        ], $googleTag)],
    ], $extra);
}

function googleTagPayload(): array
{
    preg_match('/<script type="application\/json" data-consent-manager="payload">(.*?)<\/script>/s', (string) Parse::template('{{ consent_manager:dialog }}'), $matches);

    return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['integrations']['google_tag'] ?? [];
}

it('renders Google\'s snippet with the consent default in the head, and leaves loading the tag to the integration module', function () {
    $this->createTestConfig(googleTagSiteConfig());

    $head = (string) Parse::template('{{ consent_manager:head }}');

    expect($head)
        ->toContain("gtag('consent', 'default', {")
        // The module loads Google's tag from this URL once the visitor's saved choice has been sent.
        ->toMatch('/<script type="module" src="[^"]*" data-tag-url="https:\/\/www\.googletagmanager\.com\/gtm\.js\?id=GTM-ABC1234" data-consent-manager-google-tag="GTM-ABC1234"><\/script>/')
        ->not->toContain('<script async')
        ->not->toContain("gtag('js'")
        ->not->toContain("gtag('config'");
    expect((string) Parse::template('{{ consent_manager:body }}'))->not->toContain('gtag(');
});

it('falls back to rendering Google\'s snippet in the body when the head tag is not used', function () {
    $this->createTestConfig(googleTagSiteConfig());

    expect((string) Parse::template('{{ consent_manager:body }}'))
        ->toContain("gtag('consent', 'default', {")
        ->toContain('data-tag-url="https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234"');
});

it('gives the integration module the tag ID and mapping without duplicating required category data', function () {
    $this->createTestConfig(googleTagSiteConfig());

    expect(googleTagPayload())->toMatchArray([
        'measurement_id' => 'GTM-ABC1234',
        'service_mapping' => [
            'google_tag_necessary' => ['security_storage'],
            'google_tag_analytics' => ['analytics_storage'],
            'google_tag_marketing' => ['ad_storage', 'ad_user_data', 'ad_personalization'],
        ],
    ])->not->toHaveKey('required_services');
});

it('normalizes the tag ID and refuses malformed IDs', function (string $saved, ?string $loaded) {
    $this->createTestConfig(googleTagSiteConfig(['measurement_id' => $saved]));

    expect(googleTagPayload()['measurement_id'] ?? null)->toBe($loaded);
})->with([
    'lowercase with spaces' => [' gtm-abc1234 ', 'GTM-ABC1234'],
    'analytics ID' => ['G-XYZ987', 'G-XYZ987'],
    'markup injection' => ['G-1"><script>alert(1)</script>', null],
    'prefix only' => ['GTM-', null],
    'unknown prefix' => ['UA-12345-1', null],
    'extra hyphen' => ['GTM-ABC-DEF', null],
    'too long' => ['GTM-ABCDEFGHIJKLMNOPQRSTUVWXYZ1', null],
    'mixed case' => [' GtM-AbC ', 'GTM-ABC'],
    'no prefix' => ['ABC1234', null],
]);

it('only enables the data layer consent event for Tag Manager container IDs', function (string $id, bool $enabled, ?string $name, ?string $expected) {
    $this->createTestConfig(googleTagSiteConfig(['measurement_id' => $id, 'consent_event' => $enabled, 'consent_event_name' => $name]));

    expect(googleTagPayload()['consent_event'])->toBe($expected);
})->with([
    'default name' => ['GTM-ABC1234', true, null, 'consent_manager_update'],
    'blank name' => ['GTM-ABC1234', true, '  ', 'consent_manager_update'],
    'custom name' => ['GTM-ABC1234', true, 'cm_consent', 'cm_consent'],
    'toggle off' => ['GTM-ABC1234', false, 'cm_consent', null],
    'Google tag ID' => ['G-ABC1234', true, 'cm_consent', null],
]);
