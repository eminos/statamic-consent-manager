<?php

use Illuminate\Support\Facades\File;
use Statamic\Facades\Parse;

it('resolves addon assets independently of the site Vite server', function (bool $siteHot, bool $addonHot) {
    // Statamic's AddonTestCase normally stubs Vite. Use real resolution in a
    // temporary site so the test never overwrites a developer's hot files.
    $this->withVite();
    $originalPath = base_path();
    $site = sys_get_temp_dir().'/consent-manager-'.bin2hex(random_bytes(8));

    try {
        $this->app->setBasePath($site);
        $directory = 'vendor/statamic-consent-manager/frontend';
        File::ensureDirectoryExists(public_path($directory));
        $manifest = file_get_contents(__DIR__.'/../../dist/frontend/manifest.json');
        file_put_contents(public_path($directory.'/manifest.json'), $manifest);

        if ($siteHot) {
            file_put_contents(public_path('hot'), 'http://site.test:5173');
        }
        if ($addonHot) {
            $hot = base_path('vendor/eminos/statamic-consent-manager/dist/frontend/vite.hot');
            File::ensureDirectoryExists(dirname($hot));
            file_put_contents($hot, 'http://addon.test:5174');
        }

        $this->createTestConfig([
            'categories' => [],
            'services' => [],
            'integrations' => [
                'google_tag' => ['enabled' => true, 'measurement_id' => 'GTM-TEST'],
                'meta_pixel' => ['enabled' => true, 'pixel_id' => '123'],
                'linkedin_insight' => ['enabled' => true, 'partner_id' => '456'],
            ],
        ]);

        $html = (string) Parse::template('{{ consent_manager:head }}{{ consent_manager:dialog }}{{ consent_manager:body }}');
        expect($html)->not->toContain('http://site.test:5173');
        foreach (json_decode($manifest, true, flags: JSON_THROW_ON_ERROR) as $source => $entry) {
            $url = $addonHot ? 'http://addon.test:5174/'.$source : '/'.$directory.'/'.$entry['file'];
            expect($html)->toContain($url);
        }

        if ($siteHot) {
            expect((string) Parse::template('{{ vite:asset src="resources/js/site.js" }}'))
                ->toBe('http://site.test:5173/resources/js/site.js');
        }
    } finally {
        $this->app->setBasePath($originalPath);
        File::deleteDirectory($site);
    }
})->with([
    'production' => [false, false],
    'site dev server' => [true, false],
    'both dev servers' => [true, true],
]);
