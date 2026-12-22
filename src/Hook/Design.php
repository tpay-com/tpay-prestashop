<?php
/**
 * @author Krajowy Integrator Płatności S.A.
 * @copyright Krajowy Integrator Płatności S.A.
 * @license MIT
 *
 * Copyright (c) 2026 Krajowy Integrator Płatności S.A.
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

declare(strict_types=1);

namespace Tpay\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Configuration as Cfg;
use Tpay\Config\Config;
use Tpay\Util\Cache;
use Tpay\Util\CronGuard;
use Tpay\Util\Helper;

class Design extends AbstractHook
{
    public const AVAILABLE_HOOKS = [
        'displayHeader',
        'displayProductAdditionalInfo',
        'displayCustomerAccount',
    ];

    /** Module header register scripts and styles. */
    public function displayHeader(): void
    {
        $this->context->controller->addCSS($this->module->getPath() . 'views/css/main.css');
        $this->addModuleJs('main.min.js');
        if (Helper::getMultistoreConfigurationValue('TPAY_AUTO_CANCEL_ACTIVE') && Helper::getMultistoreConfigurationValue('TPAY_AUTO_CANCEL_FRONTEND_RUN')) {
            $shopId = isset($this->context->shop) ? (int) $this->context->shop->id : 0;
            // the cron controller already ran today (same daily lock key as controllers/front/cron.php)
            if (null === Cache::get('auto-cancel-' . $shopId . '-' . (new \DateTime())->format('Y-m-d'))) {
                \Media::addJsDef([
                    'tpay_auto_cancel_url' => $this->context->link->getModuleLink(
                        'tpay',
                        'cron',
                        [CronGuard::TOKEN_PARAM => CronGuard::createToken($shopId)],
                        true
                    ),
                ]);
                $this->addModuleJs('autoCancel.js');
            }
        }

        $ajax = $this->context->link->getModuleLink('tpay', 'ajax', [], true);
        $paymentErrorController = $this->context->link->getModuleLink('tpay', 'ordererror', [], true);
        $cartController = $this->context->link->getPageLink(
            'cart',
            null,
            $this->context->language->id,
            [
                'ajax' => 1,
                'action' => 'refresh',
            ]
        );
        $translator = $this->module->getTranslator();
        \Media::addJsDef(
            [
                'messages' => [
                    'payment_error' => $translator->trans('Payment error', [], 'Modules.Tpay.Shop'),
                    'blik_error' => $translator->trans(
                        'The code you entered is invalid or has expired.',
                        [],
                        'Modules.Tpay.Shop'
                    ),
                ],
                'surcharge_controller' => $ajax,
                'payment_error_controller' => $paymentErrorController,
                'cart_url' => $cartController,
                'blik_limit_attempt_msg' => $translator->trans('The blik code has expired', [], 'Modules.Tpay.Shop'),
                'blik_accept_msg' => $translator->trans('Accept blik code on mobile app', [], 'Modules.Tpay.Shop'),
                'blik_not_accepted' => $translator->trans(
                    'Transaction was not accepted in the bank\'s application',
                    [],
                    'Modules.Tpay.Shop'
                ),
                'blik_rejected_msg' => $translator->trans('Transaction rejected by payer', [], 'Modules.Tpay.Shop'),
                'blik_insufficient_funds_msg' => $translator->trans('Insufficient Funds', [], 'Modules.Tpay.Shop'),

                'blik_msg' => [
                    61 => $translator->trans('invalid BLIK code or alias data format', [], 'Modules.Tpay.Shop'),
                    62 => $translator->trans('error connecting BLIK system', [], 'Modules.Tpay.Shop'),
                    63 => $translator->trans('invalid BLIK six-digit code', [], 'Modules.Tpay.Shop'),
                    64 => $translator->trans(
                        'can not pay with BLIK code or alias for non BLIK transaction',
                        [],
                        'Modules.Tpay.Shop'
                    ),
                    65 => $translator->trans(
                        'incorrect transaction status - should be pending',
                        [],
                        'Modules.Tpay.Shop'
                    ),
                    66 => $translator->trans('BLIK POS is not available', [], 'Modules.Tpay.Shop'),
                    82 => $translator->trans('given alias is non-unique', [], 'Modules.Tpay.Shop'),
                    84 => $translator->trans(
                        'given alias has not been registered or has been deregistered',
                        [],
                        'Modules.Tpay.Shop'
                    ),
                    85 => $translator->trans('given alias section is incorrect', [], 'Modules.Tpay.Shop'),
                    100 => $translator->trans('BLIK other error', [], 'Modules.Tpay.Shop'),
                    101 => $translator->trans('BLIK payment declined by user', [], 'Modules.Tpay.Shop'),
                    102 => $translator->trans('BLIK system general error', [], 'Modules.Tpay.Shop'),
                    103 => $translator->trans(
                        'BLIK insufficient funds / user authorization error',
                        [],
                        'Modules.Tpay.Shop'
                    ),
                    104 => $translator->trans('BLIK user or system timeout', [], 'Modules.Tpay.Shop'),
                ],
            ]
        );

        if (Helper::getMultistoreConfigurationValue('TPAY_CARD_ACTIVE') && Helper::getMultistoreConfigurationValue('TPAY_CARD_RSA')) {
            \Media::addJsDef(
                [
                    'redirect_path' => $this->context->link->getModuleLink(
                        'tpay',
                        'payment',
                        ['type' => Config::TPAY_PAYMENT_CARDS]
                    ),
                    'surcharge_controller' => $ajax,
                    'rsa_key' => Helper::getMultistoreConfigurationValue('TPAY_CARD_RSA'),
                ]
            );

            $this->addModuleJs('jquery.formance.min.js');
            $this->addModuleJs('jsencrypt.min.js');
            $this->addModuleJs('string_routines.js');
            $this->addModuleJs('jquery.payment.js');
            $this->addModuleJs('cardPayment.js');
        }

        if (Helper::getMultistoreConfigurationValue('TPAY_BLIK_ACTIVE') && Helper::getMultistoreConfigurationValue('TPAY_BLIK_WIDGET')) {
            $this->addModuleJs('blikPayment.js');
        }
    }

    /**
     * Registers a script of the module with the module version in its address, so that neither the browser nor the
     * combined assets cache of the shop serves the script of a previous version after an upgrade.
     */
    private function addModuleJs(string $file): void
    {
        $controller = $this->context->controller;

        if ($controller instanceof \FrontController) {
            $controller->registerJavascript(
                'modules-' . $this->module->name . '-' . $file,
                'modules/' . $this->module->name . '/views/js/' . $file,
                ['position' => 'bottom', 'priority' => 80, 'version' => $this->module->version]
            );

            return;
        }

        $controller->addJS($this->module->getPath() . 'views/js/' . $file);
    }

    /**
     * Hook for displaying tpay logo on product pages.
     *
     * @return string|void
     */
    public function displayProductAdditionalInfo()
    {
        if (Cfg::get('PS_CATALOG_MODE') || !Helper::getMultistoreConfigurationValue('TPAY_BANNER')) {
            return;
        }

        $this->context->smarty->assign(
            ['banner_img' => 'https://tpay.com/img/banners/tpay-160x75.svg']
        );

        return $this->module->fetch('module:tpay/views/templates/hook/paymentlogo.tpl');
    }

    /**
     * Show saved cards in account page
     *
     * @return string|void
     */
    public function displayCustomerAccount()
    {
        if (Helper::getMultistoreConfigurationValue('TPAY_CARD_ACTIVE')) {
            $this->context->smarty->assign(
                [
                    'accountCreditCards' => $this->context->link->getModuleLink('tpay', 'savedCards'),
                ]
            );

            return $this->module->fetch('module:tpay/views/templates/hook/account_credit_cards.tpl');
        }
    }
}
