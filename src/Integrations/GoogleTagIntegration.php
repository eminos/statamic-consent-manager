<?php

namespace Eminos\StatamicConsentManager\Integrations;

class GoogleTagIntegration extends Integration
{
    public const TAG_ID_PATTERN = '/^(?:GTM|G|AW|DC|MC|GT)-[A-Z0-9]+$/iD';
    public const TAG_ID_MAX_LENGTH = 30;

    private const STORAGE_PURPOSES = [
        'functionality_storage' => 'functionality',
        'personalization_storage' => 'personalization',
        'security_storage' => 'security',
        'analytics_storage' => 'analytics',
        'ad_storage' => 'advertising',
        'ad_user_data' => 'advertising',
        'ad_personalization' => 'advertising',
    ];

    private const DEFAULT_CONSENT_EVENT = 'consent_manager_update';

    protected string $loadingStrategy = 'always'; // Uses Google Consent Mode

    public function key(): string
    {
        return 'google_tag';
    }

    public function name(): string
    {
        return 'Google Tag';
    }

    public function process(array $settings, array $categories): ?array
    {
        if (!($settings['enabled'] ?? false) || !is_string($settings['measurement_id'] ?? null)) {
            return null;
        }

        $tagId = strtoupper(trim($settings['measurement_id']));
        if (strlen($tagId) > self::TAG_ID_MAX_LENGTH || !preg_match(self::TAG_ID_PATTERN, $tagId)) {
            return null;
        }

        $serviceMapping = [];

        foreach ($settings['consent_mapping'] ?? [] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $category = $item['category'] ?? null;
            $storageTypes = $item['storage_types'] ?? [];

            if (!$category || !is_array($storageTypes) || empty($storageTypes)) {
                continue;
            }

            $serviceHandle = 'google_tag_' . $category;
            $serviceMapping[$serviceHandle] = array_values($storageTypes);
        }

        return [
            'enabled' => true,
            'measurement_id' => $tagId,
            'service_mapping' => $serviceMapping,
            'consent_event' => $this->consentEventName($tagId, $settings),
        ];
    }

    /**
     * Data layer event pushed after each consent update. Only Tag Manager
     * containers can use it as a trigger, so other tag IDs never get one.
     */
    private function consentEventName(string $tagId, array $settings): ?string
    {
        if (!str_starts_with($tagId, 'GTM-') || !($settings['consent_event'] ?? false)) {
            return null;
        }

        $name = trim((string) ($settings['consent_event_name'] ?? ''));

        return $name !== '' ? $name : self::DEFAULT_CONSENT_EVENT;
    }

    public function generateServices(array $config): array
    {
        $services = [];

        foreach ($config['service_mapping'] ?? [] as $serviceHandle => $storageTypes) {
            $category = str_replace('google_tag_', '', $serviceHandle);
            $presentation = $this->describeStorageTypes($storageTypes);
            
            $services[] = [
                'handle' => $serviceHandle,
                'name' => $presentation['name'],
                'description' => $presentation['description'],
                'type' => 'integration',
                'integration_key' => $this->key(),
                'categories' => [$category],
                'storage_types' => $storageTypes,
            ];
        }

        return $services;
    }

    private function describeStorageTypes(array $storageTypes): array
    {
        $translations = require __DIR__.'/../../resources/lang/en/dialog.php';
        $defaults = $translations['integrations']['google_tag'];
        $purposes = [];
        $descriptions = [];
        $hasCustomPurposeDescription = false;

        foreach (array_unique($storageTypes) as $storageType) {
            $purpose = self::STORAGE_PURPOSES[$storageType] ?? null;
            if ($purpose === null) {
                continue;
            }

            $purposes[$purpose] = __('consent-manager::dialog.integrations.google_tag.purposes.'.$purpose);
            $description = __('consent-manager::dialog.integrations.google_tag.storage_descriptions.'.$storageType);
            $hasCustomPurposeDescription = $hasCustomPurposeDescription || $description !== $defaults['storage_descriptions'][$storageType];
            $descriptions[] = $description;
        }

        $legacyDescription = $this->description();
        $useLegacyDescription = $legacyDescription !== $defaults['description'] && ! $hasCustomPurposeDescription;

        return [
            'name' => $purposes ? __('consent-manager::dialog.integrations.google_tag.service_name', [
                'name' => $this->name(),
                'purposes' => implode(', ', $purposes),
            ]) : $this->name(),
            'description' => $descriptions && ! $useLegacyDescription ? implode(' ', $descriptions) : $legacyDescription,
        ];
    }
}
