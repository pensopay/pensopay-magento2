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
use Pensopay\Gateway\Model\Ui\Method\KlarnaConfigProvider;
use Pensopay\Gateway\Model\Ui\Method\StripeKlarnaConfigProvider;
use Pensopay\Gateway\Observer\IsMethodAvailable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class IsMethodAvailableTest extends TestCase
{
    /** @var PensopayHelperData|MockObject */
    private $helper;

    private IsMethodAvailable $observer;

    protected function setUp(): void
    {
        $this->helper = $this->createMock(PensopayHelperData::class);
        $this->observer = new IsMethodAvailable($this->helper);
    }

    public function testLegacyStripeKlarnaIsNeverAvailable(): void
    {
        $this->helper->method('getAccountMethodsCache')->willReturn(['stripe_klarna']);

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
            'no cache yet falls back to stripe' => [null, 'EUR', 'DE', true],
        ];
    }

    /**
     * @dataProvider klarnaProvider
     */
    public function testKlarnaAvailability(?array $cache, string $currency, ?string $country, bool $expected): void
    {
        $this->helper->method('getAccountMethodsCache')->willReturn($cache);

        self::assertSame($expected, $this->isAvailable(KlarnaConfigProvider::CODE, $currency, $country));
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
