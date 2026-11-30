<?php

declare(strict_types=1);

namespace Pensopay\Gateway\Setup\Patch\Data;

use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * ENG-3732: direct Klarna and Klarna via Stripe are now served by one method, pensopay_gateway_klarna.
 * Moves merchants' pensopay_gateway_stripeklarna settings onto it so nobody loses Klarna on upgrade.
 *
 * Rules, per scope (default, websites, stores), using the values in effect before the patch:
 * - "migrating" scope: legacy Stripe Klarna is enabled there and Klarna is not.
 * - Klarna "active" ends up enabled in every migrating scope, and unchanged everywhere else. Only the
 *   minimum rows needed for that are written, top-down, so a scope that disabled Stripe Klarna does not
 *   inherit a newly enabled Klarna from its parent.
 * - Other settings are copied from Stripe Klarna in migrating scopes, but only where Klarna has no
 *   value of its own in that scope.
 * - Stripe Klarna is switched off wherever it was explicitly enabled.
 */
class MergeStripeKlarnaIntoKlarna implements DataPatchInterface
{
    const SOURCE = 'payment/pensopay_gateway_stripeklarna/';
    const TARGET = 'payment/pensopay_gateway_klarna/';
    const COPY_FIELDS = [
        'title',
        'sort_order',
        'allowspecific',
        'specificcountry',
        'cardlogo_enable',
        'cardlogo_size',
    ];

    public function __construct(
        private ModuleDataSetupInterface $moduleDataSetup,
        private WriterInterface $configWriter
    ) {
    }

    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->moduleDataSetup->getTable('core_config_data'), ['scope', 'scope_id', 'path', 'value'])
                ->where('path LIKE ?', self::SOURCE . '%')
                ->orWhere('path LIKE ?', self::TARGET . '%')
        );
        $storeWebsites = $connection->fetchPairs(
            $connection->select()
                ->from($this->moduleDataSetup->getTable('store'), ['store_id', 'website_id'])
                ->where('store_id > 0')
        );
        $websiteIds = $connection->fetchCol(
            $connection->select()
                ->from($this->moduleDataSetup->getTable('store_website'), ['website_id'])
                ->where('website_id > 0')
        );

        foreach (self::planWrites($rows, $storeWebsites, $websiteIds) as [$path, $value, $scope, $scopeId]) {
            $this->configWriter->save($path, $value, $scope, $scopeId);
        }

        return $this;
    }

    /**
     * Works out which config rows to write. Pure, so it can be unit tested without a database.
     *
     * @param array $rows          core_config_data rows: ['scope', 'scope_id', 'path', 'value'].
     * @param array $storeWebsites store_id => website_id.
     * @param array $websiteIds    list of website ids.
     *
     * @return array list of [path, value, scope, scopeId].
     */
    public static function planWrites(array $rows, array $storeWebsites, array $websiteIds): array
    {
        $values = [];
        foreach ($rows as $row) {
            $values[$row['scope'] . ':' . (int)$row['scope_id']][$row['path']] = $row['value'];
        }

        // Each scope with its inheritance chain, ordered top-down.
        $scopes = [['default', 0, ['default:0']]];
        foreach ($websiteIds as $websiteId) {
            $websiteId = (int)$websiteId;
            $scopes[] = ['websites', $websiteId, ["websites:$websiteId", 'default:0']];
        }
        foreach ($storeWebsites as $storeId => $websiteId) {
            $storeId = (int)$storeId;
            $websiteId = (int)$websiteId;
            $scopes[] = ['stores', $storeId, ["stores:$storeId", "websites:$websiteId", 'default:0']];
        }

        $migrating = [];
        $desiredActive = [];
        foreach ($scopes as [$scope, $scopeId, $chain]) {
            $key = "$scope:$scopeId";
            $targetActive = self::effective($values, $chain, self::TARGET . 'active') ?? '0';
            $migrating[$key] = self::effective($values, $chain, self::SOURCE . 'active') === '1'
                && $targetActive !== '1';
            $desiredActive[$key] = $migrating[$key] ? '1' : $targetActive;
        }

        $writes = [];

        // Klarna "active": write only where the value in effect would otherwise differ from the desired one.
        $after = $values;
        foreach ($scopes as [$scope, $scopeId, $chain]) {
            $key = "$scope:$scopeId";
            if ((self::effective($after, $chain, self::TARGET . 'active') ?? '0') !== $desiredActive[$key]) {
                $after[$key][self::TARGET . 'active'] = $desiredActive[$key];
                $writes[] = [self::TARGET . 'active', $desiredActive[$key], $scope, $scopeId];
            }
        }

        // Other settings: copy what the merchant set on Stripe Klarna, never overwriting Klarna's own values.
        foreach ($scopes as [$scope, $scopeId]) {
            $key = "$scope:$scopeId";
            if (!$migrating[$key]) {
                continue;
            }
            $scopeValues = $values[$key] ?? [];
            foreach (self::COPY_FIELDS as $field) {
                if (array_key_exists(self::SOURCE . $field, $scopeValues)
                    && !array_key_exists(self::TARGET . $field, $scopeValues)
                ) {
                    $writes[] = [self::TARGET . $field, $scopeValues[self::SOURCE . $field], $scope, $scopeId];
                }
            }
        }

        // Switch the legacy method off wherever it was explicitly enabled.
        foreach ($scopes as [$scope, $scopeId]) {
            if (($values["$scope:$scopeId"][self::SOURCE . 'active'] ?? null) === '1') {
                $writes[] = [self::SOURCE . 'active', '0', $scope, $scopeId];
            }
        }

        return $writes;
    }

    /**
     * The value in effect for a path: the first scope in the chain that sets it, or null (config.xml default).
     */
    private static function effective(array $values, array $chain, string $path): ?string
    {
        foreach ($chain as $key) {
            if (isset($values[$key]) && array_key_exists($path, $values[$key])) {
                return $values[$key][$path] === null ? null : (string)$values[$key][$path];
            }
        }
        return null;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
