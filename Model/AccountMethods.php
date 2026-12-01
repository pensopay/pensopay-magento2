<?php

namespace Pensopay\Gateway\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Pensopay\Gateway\Helper\Data as PensopayHelperData;
use Pensopay\Gateway\Model\Adapter\PensopayAdapter;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The payment methods enabled on the merchant's pensopay account (GET /v2/methods).
 *
 * Reads the cached list from config. When there is none yet (the cache is only refreshed when the payment
 * configuration is saved, so e.g. right after an upgrade), fetches it from the API once and stores it at the
 * scope the API key is configured, so checkout doesn't have to guess.
 */
class AccountMethods
{
    const FETCH_FAILED_CACHE_KEY = 'pensopay_account_methods_fetch_failed_';
    // After a failed fetch, wait this long before trying again, so an unreachable API does not add a
    // blocking request to every checkout page load.
    const FETCH_RETRY_SECONDS = 300;

    /** @var array<string, array|null> store id => methods, per request */
    private array $loaded = [];

    public function __construct(
        private PensopayHelperData        $pensoHelper,
        private PensopayAdapter           $adapter,
        private ScopeConfigInterface      $scopeConfig,
        private StoreManagerInterface     $storeManager,
        private ReinitableConfigInterface $appConfig,
        private CacheInterface            $cache,
        private LoggerInterface           $logger
    ) {
    }

    /**
     * The account's method API ids, or null when unknown (no cache and the API could not be reached).
     */
    public function get($storeId = null): ?array
    {
        $storeId = $storeId === null ? null : (int)$storeId;
        $key = (string)$storeId;
        if (!array_key_exists($key, $this->loaded)) {
            $this->loaded[$key] = $this->load($storeId);
        }
        return $this->loaded[$key];
    }

    /**
     * Which pensopay API method the combined Klarna method sends for this store.
     */
    public function getKlarnaApiMethod($storeId = null): string
    {
        return PensopayHelperData::resolveKlarnaApiMethod($this->get($storeId));
    }

    private function load(?int $storeId): ?array
    {
        $cached = $this->pensoHelper->getAccountMethodsCache($storeId);
        if ($cached !== null) {
            return $cached;
        }

        if ($this->pensoHelper->getApiKey($storeId) === '') {
            return null;
        }

        $failedKey = self::FETCH_FAILED_CACHE_KEY . (int)$storeId;
        if ($this->cache->load($failedKey)) {
            return null;
        }

        $methods = $this->adapter->fetchAccountMethods($storeId);
        if ($methods === null) {
            $this->cache->save('1', $failedKey, [], self::FETCH_RETRY_SECONDS);
            return null;
        }

        try {
            [$scopeStoreId, $scopeWebsiteId] = $this->apiKeyScope($storeId);
            $this->pensoHelper->writeAccountMethodsCache($methods, $scopeStoreId, $scopeWebsiteId);
            // The writer only touches the database; clear the config cache so later requests see the list.
            $this->appConfig->reinit();
        } catch (Throwable $e) {
            $this->logger->error('Pensopay account methods were fetched but could not be saved: ' . $e->getMessage());
        }

        return $methods;
    }

    /**
     * The scope the API key is configured at, as [storeId, websiteId] for writeAccountMethodsCache():
     * the store when it overrides its website, else the website when it overrides default, else default.
     */
    private function apiKeyScope(?int $storeId): array
    {
        if (!$storeId) {
            return [null, null];
        }

        $path = PensopayHelperData::API_KEY_XML_PATH;
        $websiteId = (int)$this->storeManager->getStore($storeId)->getWebsiteId();

        $storeKey = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORES, $storeId);
        $websiteKey = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_WEBSITES, $websiteId);
        if ($storeKey !== $websiteKey) {
            return [$storeId, null];
        }

        $defaultKey = $this->scopeConfig->getValue($path, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
        if ($websiteKey !== $defaultKey) {
            return [null, $websiteId];
        }

        return [null, null];
    }
}
