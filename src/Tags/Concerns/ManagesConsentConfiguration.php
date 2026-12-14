<?php

namespace Eminos\StatamicConsentManager\Tags\Concerns;

use Eminos\StatamicConsentManager\Integrations\IntegrationManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Facades\YAML;
use Statamic\View\Antlers\Language\Runtime\GlobalRuntimeState;

trait ManagesConsentConfiguration
{
    private const CONFIG_FILENAME = 'consent-manager';

    private const CONFIG_CACHE = 'consent-manager.config';
    private const SERVICES_CACHE = 'consent-manager.services';

    protected function getContentPath(): string
    {
        return base_path('content/'.self::CONFIG_FILENAME.'.yaml');
    }

    protected function configuration(): ?array
    {
        $attributes = request()->attributes;
        if ($attributes->has(self::CONFIG_CACHE)) {
            return $attributes->get(self::CONFIG_CACHE);
        }

        $path = $this->getContentPath();

        $config = File::exists($path) ? (YAML::parse(File::get($path)) ?? []) : null;
        $attributes->set(self::CONFIG_CACHE, $config);

        return $config;
    }

    protected function shouldSkipInLivePreview(): bool
    {
        return request()->has('live-preview') && !config('consent-manager.enable_in_live_preview', false);
    }

    protected function normalizeServices(array $services): array
    {
        $normalized = [];

        foreach ($services as $service) {
            if (!is_array($service)) {
                continue;
            }

            $name = $service['name'] ?? '';
            $handle = $service['handle'] ?? Str::slug($name);

            if (!$handle) {
                continue;
            }

            $normalized[] = [
                'handle' => $handle,
                'name' => $name,
                'description' => $service['description'] ?? '',
                'categories' => array_values(array_filter($service['categories'] ?? [])),
                'scripts' => $service['scripts'] ?? [],
            ];
        }

        return $normalized;
    }

    protected function integrationsConfig(array $config, array $categories): array
    {
        $manager = new IntegrationManager();
        $integrationsData = $config['integrations'] ?? [];

        if (!is_array($integrationsData)) {
            $integrationsData = [];
        }

        return $manager->process($integrationsData, $categories);
    }

    protected function generateIntegrationServices(array $integrations): array
    {
        $manager = new IntegrationManager();
        return $manager->generateServices($integrations);
    }

    protected function getAllAvailableServices(): array
    {
        $attributes = request()->attributes;
        if ($attributes->has(self::SERVICES_CACHE)) {
            return $attributes->get(self::SERVICES_CACHE);
        }

        $config = $this->configuration();
        $categories = $config['categories'] ?? [];
        $services = $config['services'] ?? [];
        $integrations = $this->integrationsConfig($config, $categories);

        $integrationServices = $this->generateIntegrationServices($integrations);
        $normalizedServices = $this->normalizeServices($services);
        
        $services = array_merge($integrationServices, $normalizedServices);
        $attributes->set(self::SERVICES_CACHE, $services);

        return $services;
    }

    protected function hasConsentForService(string $serviceId): bool
    {
        foreach ($this->getAllAvailableServices() as $service) {
            if (($service['handle'] ?? '') !== $serviceId) {
                continue;
            }

            foreach ($this->configuration()['categories'] ?? [] as $category) {
                $handle = $category['handle'] ?? Str::slug($category['name'] ?? '');
                if (($category['required'] ?? false) && in_array($handle, $service['categories'] ?? [], true)) {
                    return true;
                }
            }

            break;
        }

        // A shared response must never contain a visitor's active optional scripts.
        if (!config('consent-manager.server_side_consent')
            || config('statamic.static_caching.strategy')
            || GlobalRuntimeState::$isCacheEnabled) {
            return false;
        }

        $cookie = $_COOKIE[config('consent-manager.cookie_name', 'consent_manager')] ?? null;
        $choice = is_string($cookie) ? json_decode($cookie) : null;
        if (!is_object($choice->services ?? null)) {
            return false;
        }

        foreach ($choice->services as $granted) {
            if (!is_bool($granted)) {
                return false;
            }
        }

        $revision = $choice->revision_date ?? null;
        $current = $this->configuration()['consent_revision_date'] ?? null;
        if (($revision !== null && !is_string($revision)) || ($current && $revision !== $current)) {
            return false;
        }

        return $choice->services->{$serviceId} ?? false;
    }
}
