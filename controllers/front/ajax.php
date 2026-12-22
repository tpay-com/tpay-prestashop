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
use Tpay\Service\SurchargeService;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @property Tpay $module
 */
class TpayAjaxModuleFrontController extends ModuleFrontController
{
    public $ajax;

    public function __construct()
    {
        parent::__construct();
    }

    public function init()
    {
        $this->ajax = true;
        parent::init();
    }

    /** @throws PrestaShopException */
    public function initContent()
    {
        parent::initContent();
        $this->ajax = true;
        $state = Tools::getValue('state');

        if ('surcharge' === Tools::getValue('action')) {
            $this->surcharge(
                $state
            );
        }

        exit;
    }

    /**
     * @throws PrestaShopException
     */
    public function renderFragment($tpayPayment): void
    {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        $this->ajaxRender(
            json_encode(
                [
                    'cart_summary_subtotals_container' => $this->render('checkout/_partials/cart-summary-subtotals'),
                    'cart_summary_totals' => $this->render('checkout/_partials/cart-summary-totals'),
                    'status' => true,
                    'state' => $tpayPayment,
                ]
            )
        );
        exit;
    }

    /**
     * @throws PrestaShopException
     * @throws Exception
     */
    private function surcharge($state)
    {
        $cart = $this->context->cart ?? null;
        if (!$cart instanceof Cart || !Validate::isLoadedObject($cart)) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (!headers_sent()) {
                header('Content-Type: application/json');
            }
            $this->ajaxRender((string) json_encode(['status' => false, 'state' => false]));
            exit;
        }

        $surchargeService = new SurchargeService($cart);
        $orderTotal = (float) $cart->getOrderTotal();
        $isTpaySelected = in_array(strtolower((string) $state), ['true', '1'], true);

        $paymentFee = $surchargeService->getSurchargeValue($orderTotal);
        $orderTotalWithFee = $orderTotal + $paymentFee;

        if (!$isTpaySelected || $paymentFee <= 0) {
            $presenterCart = $this->cart_presenter->present($cart);
            $this->context->smarty->assign(
                [
                    'configuration' => $this->getTemplateVarConfiguration(),
                    'cart' => $presenterCart,
                ]
            );

            $this->renderFragment($isTpaySelected);
        }

        $orderTotalNoTax = $cart->getOrderTotal(false);
        $orderTotalNoTaxWithFee = $orderTotalNoTax + $paymentFee;

        $totalIncludingTax = $orderTotalWithFee;
        $totalExcludingTax = $orderTotalNoTaxWithFee;

        $taxConfiguration = new TaxConfiguration();
        $presenterCart = $this->cart_presenter->present($cart);
        $currencyIso = (string) ($this->context->currency->iso_code ?? 'PLN');
        $locale = method_exists($this->context, 'getCurrentLocale') ? $this->context->getCurrentLocale() : null;
        $formatPrice = static function (float $amount) use ($locale, $currencyIso): string {
            return null !== $locale
                ? $locale->formatPrice($amount, $currencyIso)
                : number_format($amount, 2, '.', '') . ' ' . $currencyIso;
        };

        $presenterCart['subtotals']['payment'] = [
            'type' => 'payment',
            'label' => $this->trans('Online payment fee', [], 'Shop.Theme.Checkout'),
            'amount' => $paymentFee,
            'value' => $formatPrice((float) $paymentFee),
        ];

        $presenterCart['totals'] = [
            'total' => [
                'type' => 'total',
                'label' => $this->trans('Total', [], 'Shop.Theme.Checkout'),
                'amount' => $taxConfiguration->includeTaxes() ? $totalIncludingTax : $totalExcludingTax,
                'value' => $formatPrice(
                    $taxConfiguration->includeTaxes() ? (float) $totalIncludingTax : (float) $totalExcludingTax
                ),
            ],
            'total_including_tax' => [
                'type' => 'total',
                'label' => $this->trans('Total (tax incl.)', [], 'Shop.Theme.Checkout'),
                'amount' => $totalIncludingTax,
                'value' => $formatPrice((float) $totalIncludingTax),
            ],
            'total_excluding_tax' => [
                'type' => 'total',
                'label' => $this->trans('Total (tax excl.)', [], 'Shop.Theme.Checkout'),
                'amount' => $totalExcludingTax,
                'value' => $formatPrice((float) $totalExcludingTax),
            ],
        ];

        $this->context->smarty->assign(
            [
                'configuration' => $this->getTemplateVarConfiguration(),
                'cart' => $presenterCart,
            ]
        );

        $this->renderFragment($isTpaySelected);
    }
}
