<?php

namespace Pensopay\Gateway\Test\Unit\Helper;

use Pensopay\Gateway\Helper\Data;
use PHPUnit\Framework\TestCase;

/**
 * Klarna routing (ENG-3732): one Magento "Klarna" method serves both the direct Klarna
 * integration and Klarna via Stripe. Mirrors the WooCommerce cases from ENG-3731.
 */
class KlarnaRoutingTest extends TestCase
{
    public static function accountMethodsProvider(): array
    {
        return [
            'no cached account methods' => [null, 'stripe_klarna'],
            'only Klarna via Stripe'    => [['card', 'stripe_klarna'], 'stripe_klarna'],
            'only direct Klarna'        => [['card', 'klarna'], 'klarna'],
            'both, direct wins'         => [['stripe_klarna', 'klarna'], 'klarna'],
            'neither'                   => [['card', 'mobilepay'], 'stripe_klarna'],
            'empty account'             => [[], 'stripe_klarna'],
        ];
    }

    /**
     * @dataProvider accountMethodsProvider
     */
    public function testResolvesTheActiveKlarnaIntegration(?array $accountMethods, string $expected): void
    {
        self::assertSame($expected, Data::resolveKlarnaApiMethod($accountMethods));
    }

    public static function marketProvider(): array
    {
        return [
            // Direct Klarna: billing country must be paired with its local currency.
            'direct SE/SEK'               => ['klarna', 'SEK', 'SE', true],
            'direct DK/DKK'               => ['klarna', 'DKK', 'DK', true],
            'direct DE/EUR'               => ['klarna', 'EUR', 'DE', true],
            'direct HU/HUF (direct only)' => ['klarna', 'HUF', 'HU', true],
            'direct lowercase input'      => ['klarna', 'sek', 'se', true],
            'direct SE with DKK'          => ['klarna', 'DKK', 'SE', false],
            'direct unsupported country'  => ['klarna', 'EUR', 'LU', false],
            'direct missing country'      => ['klarna', 'EUR', '', false],
            // Klarna via Stripe: independent currency and country lists.
            'stripe SE with DKK'          => ['stripe_klarna', 'DKK', 'SE', true],
            'stripe DE/EUR'               => ['stripe_klarna', 'EUR', 'DE', true],
            'stripe HUF not supported'    => ['stripe_klarna', 'HUF', 'HU', false],
            'stripe unsupported country'  => ['stripe_klarna', 'EUR', 'LU', false],
            'stripe missing country'      => ['stripe_klarna', 'EUR', '', false],
        ];
    }

    /**
     * @dataProvider marketProvider
     */
    public function testMarketSupport(string $method, string $currency, string $country, bool $expected): void
    {
        self::assertSame($expected, Data::isKlarnaMarketSupported($method, $currency, $country));
    }

    public function testKlarnaMethodIsMappedToBothApiIds(): void
    {
        self::assertSame(
            ['klarna', 'stripe_klarna'],
            Data::ACCOUNT_METHOD_API_IDS[\Pensopay\Gateway\Model\Ui\Method\KlarnaConfigProvider::CODE]
        );
    }

    public function testLegacyStripeKlarnaStaysAPensopayMethodForOldOrders(): void
    {
        self::assertContains(
            \Pensopay\Gateway\Model\Ui\Method\StripeKlarnaConfigProvider::CODE,
            Data::PENSOPAY_METHOD_CODES
        );
    }
}
