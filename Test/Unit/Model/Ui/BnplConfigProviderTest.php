<?php

namespace Pensopay\Gateway\Test\Unit\Model\Ui;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use Magento\Store\Model\ScopeInterface;
use Pensopay\Gateway\Model\Ui\BnplConfigProvider;
use Pensopay\Gateway\Model\Ui\Method\AnydayConfigProvider;
use Pensopay\Gateway\Model\Ui\Method\KlarnaConfigProvider;
use Pensopay\Gateway\Model\Ui\Method\ViabillConfigProvider;
use PHPUnit\Framework\TestCase;

/**
 * BNPL borrowing disclaimer (ENG-3809): ViaBill, Anyday and Klarna always expose a disclaimer
 * in their checkout config, falling back to the default text when none is configured.
 */
class BnplConfigProviderTest extends TestCase
{
    private ?RendererInterface $originalRenderer = null;

    protected function setUp(): void
    {
        $this->originalRenderer = Phrase::getRenderer();
    }

    protected function tearDown(): void
    {
        Phrase::setRenderer($this->originalRenderer);
    }

    public static function providerClassProvider(): array
    {
        return [
            'ViaBill' => [ViabillConfigProvider::class, 'pensopay_gateway_viabill'],
            'Anyday'  => [AnydayConfigProvider::class, 'pensopay_gateway_anyday'],
            'Klarna'  => [KlarnaConfigProvider::class, 'pensopay_gateway_klarna'],
        ];
    }

    /**
     * @dataProvider providerClassProvider
     */
    public function testReadsTheMethodsDisclaimerAtStoreScope(string $class, string $code): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())
            ->method('getValue')
            ->with("payment/{$code}/disclaimer", ScopeInterface::SCOPE_STORE)
            ->willReturn(BnplConfigProvider::DEFAULT_DISCLAIMER);

        $config = (new $class($scopeConfig))->getConfig();

        self::assertSame(
            [
                'redirectUrl' => 'pensopaygw/payment/redirect',
                'disclaimer'  => BnplConfigProvider::DEFAULT_DISCLAIMER,
            ],
            $config['payment'][$code]
        );
    }

    /**
     * @dataProvider providerClassProvider
     */
    public function testUsesTheMerchantsCustomDisclaimer(string $class, string $code): void
    {
        $config = (new $class($this->scopeConfigReturning('  Lån koster penge  ')))->getConfig();

        self::assertSame('Lån koster penge', $config['payment'][$code]['disclaimer']);
    }

    public static function emptyValueProvider(): array
    {
        return [
            'null (not configured)' => [null],
            'empty string'          => [''],
            'whitespace only'       => ["  \n\t "],
        ];
    }

    /**
     * @dataProvider emptyValueProvider
     */
    public function testFallsBackToTheDefaultSoTheDisclaimerCannotBeHidden(?string $value): void
    {
        $config = (new ViabillConfigProvider($this->scopeConfigReturning($value)))->getConfig();

        self::assertSame(
            BnplConfigProvider::DEFAULT_DISCLAIMER,
            $config['payment'][ViabillConfigProvider::CODE]['disclaimer']
        );
    }

    public function testTranslatesTheDisclaimer(): void
    {
        $renderer = $this->createMock(RendererInterface::class);
        $renderer->method('render')->willReturnCallback(
            static fn (array $source) => $source[0] === BnplConfigProvider::DEFAULT_DISCLAIMER
                ? 'Warning! Borrowing money costs money.'
                : $source[0]
        );
        Phrase::setRenderer($renderer);

        $provider = new AnydayConfigProvider($this->scopeConfigReturning(null));

        self::assertSame('Warning! Borrowing money costs money.', $provider->getDisclaimer());
    }

    private function scopeConfigReturning(?string $value): ScopeConfigInterface
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($value);

        return $scopeConfig;
    }
}
