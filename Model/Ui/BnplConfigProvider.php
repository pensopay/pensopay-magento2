<?php

namespace Pensopay\Gateway\Model\Ui;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Checkout config for buy now, pay later methods.
 *
 * Adds a mandatory borrowing disclaimer to the method's checkout config. The disclaimer
 * cannot be hidden: an empty configured value falls back to the default text.
 */
abstract class BnplConfigProvider extends ConfigProvider
{
    const DEFAULT_DISCLAIMER = 'Advarsel! Det koster penge at låne penge.';
    const XML_PATH_DISCLAIMER = 'payment/%s/disclaimer';

    protected ScopeConfigInterface $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @inheritDoc
     */
    public function getConfig()
    {
        $config = parent::getConfig();
        $config['payment'][$this->_code]['disclaimer'] = $this->getDisclaimer();

        return $config;
    }

    /**
     * Translated disclaimer for the current store, never empty.
     */
    public function getDisclaimer(): string
    {
        $value = trim((string) $this->scopeConfig->getValue(
            sprintf(self::XML_PATH_DISCLAIMER, $this->_code),
            ScopeInterface::SCOPE_STORE
        ));

        if ($value === '') {
            $value = self::DEFAULT_DISCLAIMER;
        }

        return (string) __($value);
    }
}
