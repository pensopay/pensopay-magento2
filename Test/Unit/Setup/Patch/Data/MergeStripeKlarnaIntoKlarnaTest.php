<?php

namespace Pensopay\Gateway\Test\Unit\Setup\Patch\Data;

use Pensopay\Gateway\Setup\Patch\Data\MergeStripeKlarnaIntoKlarna as Patch;
use PHPUnit\Framework\TestCase;

class MergeStripeKlarnaIntoKlarnaTest extends TestCase
{
    private const SK = 'payment/pensopay_gateway_stripeklarna/';
    private const K = 'payment/pensopay_gateway_klarna/';

    // Stores 1 and 2 belong to website 1, store 3 to website 2.
    private const STORES = [1 => 1, 2 => 1, 3 => 2];
    private const WEBSITES = [1, 2];

    private static function row(string $scope, int $id, string $path, ?string $value): array
    {
        return ['scope' => $scope, 'scope_id' => $id, 'path' => $path, 'value' => $value];
    }

    public static function scenarioProvider(): array
    {
        return [
            'stripe klarna on at default, with title' => [
                [
                    self::row('default', 0, self::SK . 'active', '1'),
                    self::row('default', 0, self::SK . 'title', 'Klarna X'),
                ],
                [
                    [self::K . 'active', '1', 'default', 0],
                    [self::K . 'title', 'Klarna X', 'default', 0],
                    [self::SK . 'active', '0', 'default', 0],
                ],
            ],
            'stripe klarna on at default, switched off on website 2' => [
                [
                    self::row('default', 0, self::SK . 'active', '1'),
                    self::row('websites', 2, self::SK . 'active', '0'),
                ],
                [
                    [self::K . 'active', '1', 'default', 0],
                    [self::K . 'active', '0', 'websites', 2],
                    [self::SK . 'active', '0', 'default', 0],
                ],
            ],
            'stripe klarna on for one store only' => [
                [
                    self::row('stores', 3, self::SK . 'active', '1'),
                    self::row('stores', 3, self::SK . 'title', 'Klarna SE'),
                ],
                [
                    [self::K . 'active', '1', 'stores', 3],
                    [self::K . 'title', 'Klarna SE', 'stores', 3],
                    [self::SK . 'active', '0', 'stores', 3],
                ],
            ],
            'klarna already enabled keeps its own settings' => [
                [
                    self::row('default', 0, self::SK . 'active', '1'),
                    self::row('default', 0, self::SK . 'title', 'Theirs'),
                    self::row('default', 0, self::K . 'active', '1'),
                    self::row('default', 0, self::K . 'title', 'Mine'),
                ],
                [
                    [self::SK . 'active', '0', 'default', 0],
                ],
            ],
            'klarna explicitly off on a website served by stripe klarna' => [
                [
                    self::row('default', 0, self::SK . 'active', '1'),
                    self::row('websites', 1, self::K . 'active', '0'),
                ],
                [
                    [self::K . 'active', '1', 'default', 0],
                    [self::K . 'active', '1', 'websites', 1],
                    [self::SK . 'active', '0', 'default', 0],
                ],
            ],
            'stripe klarna disabled: nothing to do' => [
                [
                    self::row('default', 0, self::SK . 'active', '0'),
                    self::row('default', 0, self::SK . 'title', 'Unused'),
                ],
                [],
            ],
            'no config at all' => [[], []],
        ];
    }

    /**
     * @dataProvider scenarioProvider
     */
    public function testPlanWrites(array $rows, array $expected): void
    {
        self::assertSame($expected, Patch::planWrites($rows, self::STORES, self::WEBSITES));
    }

    /**
     * @dataProvider scenarioProvider
     */
    public function testRunningTwiceWritesNothingTheSecondTime(array $rows): void
    {
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[$row['scope'] . ':' . $row['scope_id'] . '|' . $row['path']] = $row;
        }
        foreach (Patch::planWrites($rows, self::STORES, self::WEBSITES) as [$path, $value, $scope, $id]) {
            $byKey["$scope:$id|$path"] = self::row($scope, $id, $path, $value);
        }

        self::assertSame([], Patch::planWrites(array_values($byKey), self::STORES, self::WEBSITES));
    }
}
