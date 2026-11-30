<?php

namespace Pensopay\Gateway\Test\Unit\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Pensopay\Gateway\Helper\Data as PensopayHelperData;
use Pensopay\Gateway\Model\AccountMethods;
use Pensopay\Gateway\Model\Adapter\PensopayAdapter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AccountMethodsTest extends TestCase
{
    /** @var PensopayHelperData|MockObject */
    private $helper;
    /** @var PensopayAdapter|MockObject */
    private $adapter;
    /** @var ScopeConfigInterface|MockObject */
    private $scopeConfig;
    /** @var ReinitableConfigInterface|MockObject */
    private $appConfig;
    /** @var CacheInterface|MockObject */
    private $cache;

    private AccountMethods $accountMethods;

    protected function setUp(): void
    {
        $this->helper = $this->createMock(PensopayHelperData::class);
        $this->helper->method('getApiKey')->willReturn('key');
        $this->adapter = $this->createMock(PensopayAdapter::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->appConfig = $this->createMock(ReinitableConfigInterface::class);
        $this->cache = $this->createMock(CacheInterface::class);

        // Store 1 belongs to website 7.
        $store = $this->createMock(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(7);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->accountMethods = new AccountMethods(
            $this->helper,
            $this->adapter,
            $this->scopeConfig,
            $storeManager,
            $this->appConfig,
            $this->cache,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testUsesTheCacheWithoutCallingTheApi(): void
    {
        $this->helper->method('getAccountMethodsCache')->willReturn(['klarna']);
        $this->adapter->expects(self::never())->method('fetchAccountMethods');

        self::assertSame(['klarna'], $this->accountMethods->get(1));
    }

    public function testFetchesOnceOnACacheMissAndStoresTheResult(): void
    {
        $this->helper->method('getAccountMethodsCache')->willReturn(null);
        $this->stubApiKeys('k', 'k', 'k');
        $this->adapter->expects(self::once())->method('fetchAccountMethods')->with(1)->willReturn(['stripe_klarna']);
        $this->helper->expects(self::once())->method('writeAccountMethodsCache')->with(['stripe_klarna'], null, null);
        $this->appConfig->expects(self::once())->method('reinit');

        self::assertSame(['stripe_klarna'], $this->accountMethods->get(1));
        self::assertSame('stripe_klarna', $this->accountMethods->getKlarnaApiMethod(1));
    }

    public static function apiKeyScopeProvider(): array
    {
        return [
            'key set on the store'   => ['store', 'site', 'default', 1, null],
            'key set on the website' => ['site', 'site', 'default', null, 7],
            'key set on default'     => ['default', 'default', 'default', null, null],
        ];
    }

    /**
     * @dataProvider apiKeyScopeProvider
     */
    public function testStoresTheResultWhereTheApiKeyIsConfigured(
        string $storeKey,
        string $websiteKey,
        string $defaultKey,
        ?int $expectedStoreId,
        ?int $expectedWebsiteId
    ): void {
        $this->helper->method('getAccountMethodsCache')->willReturn(null);
        $this->stubApiKeys($storeKey, $websiteKey, $defaultKey);
        $this->adapter->method('fetchAccountMethods')->willReturn(['klarna']);
        $this->helper->expects(self::once())->method('writeAccountMethodsCache')
            ->with(['klarna'], $expectedStoreId, $expectedWebsiteId);

        $this->accountMethods->get(1);
    }

    public function testFailedFetchReturnsNullAndBacksOff(): void
    {
        $this->helper->method('getAccountMethodsCache')->willReturn(null);
        $this->adapter->expects(self::once())->method('fetchAccountMethods')->willReturn(null);
        $this->helper->expects(self::never())->method('writeAccountMethodsCache');
        $this->cache->expects(self::once())->method('save')
            ->with('1', AccountMethods::FETCH_FAILED_CACHE_KEY . '1', [], AccountMethods::FETCH_RETRY_SECONDS);

        self::assertNull($this->accountMethods->get(1));
        self::assertNull($this->accountMethods->get(1));
        self::assertSame('klarna', $this->accountMethods->getKlarnaApiMethod(1));
    }

    public function testDoesNotCallTheApiWhileBackingOff(): void
    {
        $this->helper->method('getAccountMethodsCache')->willReturn(null);
        $this->cache->method('load')->willReturn('1');
        $this->adapter->expects(self::never())->method('fetchAccountMethods');

        self::assertNull($this->accountMethods->get(1));
    }

    public function testDoesNotCallTheApiWithoutAnApiKey(): void
    {
        $helper = $this->createMock(PensopayHelperData::class);
        $helper->method('getAccountMethodsCache')->willReturn(null);
        $helper->method('getApiKey')->willReturn('');
        $this->adapter->expects(self::never())->method('fetchAccountMethods');

        $accountMethods = new AccountMethods(
            $helper,
            $this->adapter,
            $this->scopeConfig,
            $this->createMock(StoreManagerInterface::class),
            $this->appConfig,
            $this->cache,
            $this->createMock(LoggerInterface::class)
        );

        self::assertNull($accountMethods->get(1));
    }

    private function stubApiKeys(string $store, string $website, string $default): void
    {
        $this->scopeConfig->method('getValue')->willReturnCallback(
            fn ($path, $scope) => ['stores' => $store, 'websites' => $website, 'default' => $default][$scope]
        );
    }
}
