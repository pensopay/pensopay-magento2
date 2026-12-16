<?php

namespace Pensopay\Gateway\Model\Ui\Method;

use Pensopay\Gateway\Model\Ui\BnplConfigProvider;

final class AnydayConfigProvider extends BnplConfigProvider
{
    const CODE = 'pensopay_gateway_anyday';
    protected string $_code = self::CODE;
}
