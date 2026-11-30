<?php

namespace Pensopay\Gateway\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\CurrencyInterface;
use Magento\Quote\Model\Quote;
use Pensopay\Gateway\Helper\Data as PensopayHelperData;
use Pensopay\Gateway\Model\AccountMethods;
use Pensopay\Gateway\Model\Ui\Method\KlarnaConfigProvider;
use Pensopay\Gateway\Model\Ui\Method\StripeKlarnaConfigProvider;
use Pensopay\Gateway\Observer\IsMethodAvailable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class IsMethodAvailableTest extends TestCase
{
    /** @var AccountMethods|MockObject */
    private $accountMethods;

    private IsMethodAvailable $observer;

    protected function setUp(): void
    {
        $this->accountMethods = $this->createMock(AccountMethods::class);
        $this->observer = new IsMethodAvailable($this->accountMethods);
    }

    public function testLegacyStripeKlarnaIsNeverAvailable(): void
    {
        $this->stubAccountMethods(['stripe_klarna']);

        self::assertFalse($this->isAvailable(StripeKlarnaConfigProvider::CODE, 'EUR', 'DE'));
    }

    public static function klarnaProvider(): array
    {
        return [
            'stripe only, DE/EUR'          => [['stripe_klarna'], 'EUR', 'DE', true],
            'stripe only, SE with DKK'     => [['stripe_klarna'], 'DKK', 'SE', true],
            'direct, SE/SEK'               => [['klarna'], 'SEK', 'SE', true],
            'direct, SE with DKK'          => [['klarna'], 'DKK', 'SE', false],
            'direct, HU/HUF'               => [['klarna', 'stripe_klarna'], 'HUF', 'HU', true],
            'direct, no billing country'   => [['klarna'], 'SEK', null, false],
            'neither integration on account' => [['card', 'mobilepay'], 'EUR', 'DE', false],
            'methods unknown falls back to direct, DE/EUR' => [null, 'EUR', 'DE', true],
            'methods unknown falls back to direct, SE with DKK' => [null, 'DKK', 'SE', false],
        ];
    }

    /**
     * @dataProvider klarnaProvider
     */
    public function testKlarnaAvailability(?array $cache, string $currency, ?string $country, bool $expected): void
    {
        $this->stubAccountMethods($cache);

        self::assertSame($expected, $this->isAvailable(KlarnaConfigProvider::CODE, $currency, $country));
    }

    private function stubAccountMethods(?array $methods): void
    {
        $this->accountMethods->method('get')->willReturn($methods);
        $this->accountMethods->method('getKlarnaApiMethod')
            ->willReturn(PensopayHelperData::resolveKlarnaApiMethod($methods));
    }

    private function isAvailable(string $code, string $currency, ?string $country): bool
    {
        $method = $this->createMock(MethodInterface::class);
        $method->method('getCode')->willReturn($code);

        $quoteCurrency = $this->createMock(CurrencyInterface::class);
        $quoteCurrency->method('getQuoteCurrencyCode')->willReturn($currency);

        // Mock the interface, not Quote\Address: the concrete class pulls in module-customer, whose
        // version CI does not pin and which can need framework interfaces newer than the matrix entry.
        $billing = $this->createMock(AddressInterface::class);
        $billing->method('getCountryId')->willReturn($country);

        $quote = $this->createMock(Quote::class);
        $quote->method('getStoreId')->willReturn(1);
        $quote->method('getCurrency')->willReturn($quoteCurrency);
        $quote->method('getBillingAddress')->willReturn($billing);

        $result = new DataObject(['is_available' => true]);
        $event = new Event(['result' => $result, 'method_instance' => $method, 'quote' => $quote]);

        $this->observer->execute(new Observer(['event' => $event]));

        return (bool)$result->getData('is_available');
    }
}
