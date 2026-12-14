<?php

use Statamic\Facades\StaticCache;
use Statamic\Facades\User;
use Statamic\Facades\YAML;

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);

    // Not saved: a stored user would outlive the test.
    $this->actingAs(User::make()->id('admin')->email('admin@example.com')->makeSuper());
});

afterEach(function () {
    $this->cleanupTestConfig();
});

function saveGoogleTagSettings($test, array $googleTag, bool $reconsent = false)
{
    return $test->patchJson(cp_route('consent-manager.update'), [
        'categories' => [['type' => 'category', 'enabled' => true, 'handle' => 'analytics', 'name' => 'Analytics']],
        'services' => [],
        'require_reconsent' => $reconsent,
        'integrations' => ['google_tag' => array_merge(['enabled' => true], $googleTag)],
    ]);
}

it('accepts Google tag and Tag Manager IDs', function (string $id) {
    saveGoogleTagSettings($this, ['measurement_id' => $id])->assertOk();

    $saved = YAML::parse(file_get_contents(base_path('content/consent-manager.yaml')));
    expect($saved['integrations']['google_tag']['measurement_id'])->toBe($id);
})->with(['GTM-ABC1234', 'G-XYZ987ABC', 'AW-123456789', 'DC-1234567', 'MC-ABC123', 'GT-ABCD123', 'gtm-abc1234', 'GtM-AbC1234']);

it('rejects values that are not a Google tag ID', function (string $id) {
    saveGoogleTagSettings($this, ['measurement_id' => $id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['integrations.google_tag.measurement_id' => 'Enter a Tag Manager container ID (GTM-XXXXXXX) or a Google tag ID that starts with G-, AW-, DC-, MC- or GT-.']);
})->with(['UA-12345-1', 'GTM_ABC1234', 'G-1"><script>alert(1)</script>', 'ABC1234']);

it('rejects tag IDs longer than 30 characters', function () {
    saveGoogleTagSettings($this, ['measurement_id' => 'GTM-ABCDEFGHIJKLMNOPQRSTUVWXYZ1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['integrations.google_tag.measurement_id' => 'A tag ID is at most 30 characters long.']);
});

it('saves the other settings while the integration is off, even with an old ID', function () {
    saveGoogleTagSettings($this, ['enabled' => false, 'measurement_id' => 'UA-12345-1'])->assertOk();

    $saved = YAML::parse(file_get_contents(base_path('content/consent-manager.yaml')));
    expect($saved['integrations']['google_tag'])->toMatchArray(['enabled' => false, 'measurement_id' => 'UA-12345-1']);
});

it('requires a tag ID once the integration is enabled', function () {
    saveGoogleTagSettings($this, ['measurement_id' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['integrations.google_tag.measurement_id' => 'Enter a tag ID, or turn off the integration.']);
});

it('saves the Tag Manager consent event settings', function () {
    saveGoogleTagSettings($this, ['measurement_id' => 'GTM-ABC1234', 'consent_event' => true, 'consent_event_name' => 'cm_consent'])->assertOk();

    $saved = YAML::parse(file_get_contents(base_path('content/consent-manager.yaml')));
    expect($saved['integrations']['google_tag'])->toMatchArray(['consent_event' => true, 'consent_event_name' => 'cm_consent']);
});

it('only shows the consent event fields for Tag Manager container IDs', function () {
    $blueprint = YAML::parse(file_get_contents(__DIR__.'/../../resources/blueprints/consent-manager.yaml'));
    $googleTag = collect($blueprint['tabs']['integrations']['sections'][0]['fields'][0]['field']['fields'])->firstWhere('handle', 'google_tag')['field'];
    $fields = collect($googleTag['fields'])->keyBy('handle');

    expect($googleTag['display'])->toBe('Google tag / Google Tag Manager');
    expect($fields['consent_event']['field']['if'])->toBe(['measurement_id' => 'custom consentManagerIsGtm']);
    expect($fields['consent_event_name']['field']['if'])->toBe(['measurement_id' => 'custom consentManagerIsGtm', 'consent_event' => true]);
});

it("uses Google's names for consent types in the mapping", function () {
    $blueprint = YAML::parse(file_get_contents(__DIR__.'/../../resources/blueprints/consent-manager.yaml'));
    $googleTag = collect($blueprint['tabs']['integrations']['sections'][0]['fields'][0]['field']['fields'])->firstWhere('handle', 'google_tag')['field'];
    $consentTypes = collect(collect($googleTag['fields'])->firstWhere('handle', 'consent_mapping')['field']['fields'])->firstWhere('handle', 'storage_types')['field'];

    expect($consentTypes['display'])->toBe('Consent Types');
    foreach ($consentTypes['options'] as $value => $label) {
        expect($label)->toBe($value);
    }
});

it('clears static pages after a successful settings save', function (bool $reconsent) {
    config(['statamic.static_caching.strategy' => 'half']);
    StaticCache::shouldReceive('flush')->once();
    saveGoogleTagSettings($this, ['measurement_id' => 'GTM-ABC1234'], $reconsent)->assertOk();
})->with([false, true]);

it('does not clear caches on invalid settings', function () {
    config(['statamic.static_caching.strategy' => 'half']);
    StaticCache::shouldReceive('flush')->never();
    saveGoogleTagSettings($this, ['measurement_id' => 'broken'])->assertUnprocessable();
});

it('accepts a pasted tag ID with surrounding spaces', function () {
    saveGoogleTagSettings($this, ['measurement_id' => ' GtM-ABC1234 '])->assertOk();
});

it('preserves the revision on save and replaces it on an immediate re-consent request', function () {
    $this->freezeTime();
    $settings = ['measurement_id' => 'GTM-TEST'];
    $revision = fn () => YAML::parse(file_get_contents(base_path('content/consent-manager.yaml')))['consent_revision_date'];

    saveGoogleTagSettings($this, $settings)->assertOk();
    $initial = $revision();
    saveGoogleTagSettings($this, $settings)->assertOk();
    expect($revision())->toBe($initial);
    saveGoogleTagSettings($this, $settings, true)->assertOk();
    expect($revision())->not->toBe($initial);
});
