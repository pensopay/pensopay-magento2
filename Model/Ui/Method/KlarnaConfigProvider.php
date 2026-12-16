<?php

namespace Pensopay\Gateway\Model\Ui\Method;

use Pensopay\Gateway\Model\Ui\BnplConfigProvider;

final class KlarnaConfigProvider extends BnplConfigProvider
{
    const CODE = 'pensopay_gateway_klarna';
    protected string $_code = self::CODE;
}
