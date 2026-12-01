## Pensopay_Gateway

Important: This plugin supports pensopay v2 payments via app.pensopay.com. If you are not sure it’s the right one, please reach out to us before proceeding.

With pensopay payments v2 you are able to integrate pensopay v2 gateway on your Magento 2 Store.
In moments you will be able to receive payments via credit card, MobilePay, Apple Pay, Google Pay, Klarna, Viabill, Anyday, Swish.

Tested in Magento 2.4.4 - 2.4.9

Module supports:
* Authorize
* Capture
* Partial Capture
* Refund
* Partial Refund
* Cancel
* Payment Fees
* Multiple Stores with Multiple Accounts

### Installation
```
composer require pensopay/magento2-gateway
php bin/magento module:enable Pensopay_Gateway
php bin/magento setup:upgrade
php bin/magento setup:di:compile
``` 

**Please note that FTP installation will not work as this module has requirements that will be auto installed when using composer**

### Klarna
One setting, **pensopay Klarna**, covers both direct Klarna and Klarna via Stripe, the same way Swish covers Swish and Swish via Stripe.
The integration is chosen from the payment methods enabled on your pensopay account (saving the payment configuration refreshes them,
and they are fetched automatically if they haven't been yet): direct Klarna is used when it is enabled, Klarna via Stripe when only that is enabled.
If the methods can't be fetched, direct Klarna is used. Klarna is only offered for markets the chosen integration supports;
direct Klarna requires the billing country's local currency.

When upgrading, existing "pensopay Klarna" (Stripe) settings are moved to the combined method automatically.

### Running unit tests
Unit tests live in `Test/Unit` and run with Magento's PHPUnit setup from the root of a Magento install:
```
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist vendor/pensopay/magento2-gateway/Test/Unit
```
(Use `app/code/Pensopay/Gateway/Test/Unit` instead if the module is installed under `app/code`.)
