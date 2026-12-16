<?php

namespace Pensopay\Gateway\Model\Ui\Method;

use Pensopay\Gateway\Model\Ui\BnplConfigProvider;

final class ViabillConfigProvider extends BnplConfigProvider
{
    const CODE = 'pensopay_gateway_viabill';
    protected string $_code = self::CODE;
}
