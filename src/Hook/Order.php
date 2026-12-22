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

use Order as PrestaOrder;
use Tpay\Repository\TransactionsRepository;
use Tpay\Service\SurchargeService;
use Tpay\Util\OrderGroup;

class Order extends AbstractHook
{
    public const AVAILABLE_HOOKS = [
        'displayOrderDetail',
        'displayOrderConfirmation',
        'actionValidateOrder',
    ];

    /**
     * Hook display order detail.
     *
     * @throws \Exception
     */
    public function displayOrderDetail($params): string
    {
        return $this->getSurchargeSmartyTemplate($params);
    }

    /**
     * Hook display order confirmation.
     *
     * @throws \Exception
     */
    public function displayOrderConfirmation($params): string
    {
        return $this->getSurchargeSmartyTemplate($params);
    }

    /**
     * @throws \PrestaShopException
     * @throws \Exception
     */
    public function actionValidateOrder($params)
    {
        if (!isset($params['order']) || !$params['order'] instanceof PrestaOrder || 'tpay' !== $params['order']->module) {
            EmailOrder::setValidatedOrder(null);

            return;
        }

        if (isset($params['order']->id)) {
            $order = $params['order'];
            EmailOrder::setValidatedOrder($order);

            // split cart: the surcharge (computed from the whole cart) goes to the last order of the group only
            if ((int) $order->id !== OrderGroup::load($order)['last_order_id']) {
                return;
            }

            $cart = \Cart::getCartByOrderId($order->id);

            /** @var SurchargeService $surchargeService */
            $surchargeService = $this->module->getService('tpay.service.surcharge');
            $surchargeValue = $surchargeService->getSurchargeValue($cart->getOrderTotal(true, \Cart::BOTH));

            if ($surchargeValue > 0.00) {
                $this->addSurchargeToOrderCreated(
                    $surchargeValue,
                    $order,
                    $cart
                );
            }
        }
    }

    /**
     * Add a surcharge to a created order
     *
     * @throws \PrestaShopException
     */
    public function addSurchargeToOrderCreated($surchargeValue, $order, $cart)
    {
        if (!$order instanceof PrestaOrder) {
            return;
        }
        $computePresicion = 2;
        if (method_exists($this->context, 'getComputingPrecision')) {
            $computePresicion = $this->context->getComputingPrecision();
        // @phpstan-ignore-next-line
        } elseif (defined('_PS_PRICE_COMPUTE_PRECISION_') && _PS_PRICE_COMPUTE_PRECISION_ !== null) {
            $computePresicion = _PS_PRICE_COMPUTE_PRECISION_;
        }

        // add to the totals of this order; total_paid_real is set by the booked payment
        $order->total_paid_tax_excl = \Tools::ps_round(
            (float) $order->total_paid_tax_excl + $surchargeValue,
            $computePresicion
        );
        $order->total_paid_tax_incl = \Tools::ps_round(
            (float) $order->total_paid_tax_incl + $surchargeValue,
            $computePresicion
        );

        $order->total_paid = \Tools::ps_round(
            (float) $order->total_paid + $surchargeValue,
            $computePresicion
        );

        $order->update();
    }

    /**
     * @throws \Exception
     */
    private function getSurchargeSmartyTemplate($params = []): string
    {
        if (!isset($params['order']) || 'tpay' !== $params['order']->module) {
            return '';
        }

        $orderId = $params['order']->id;
        $order = new PrestaOrder($orderId);
        $currency = new \Currency($order->id_currency);
        /** @var SurchargeService $surchargeService */
        $surchargeService = $this->module->getService('tpay.service.surcharge');
        /** @var TransactionsRepository $transactionService */
        $transactionService = $this->module->getService('tpay.repository.transaction');

        if ($surchargeService->hasOrderSurcharge($transactionService, $orderId)) {
            $surchargeValue = $surchargeService->getOrderSurcharge($transactionService, $orderId);
            if ($surchargeValue > 0.00) {
                $this->context->smarty->assign(
                    [
                        'surcharge_title' => $this->module->getTranslator()->trans('Online payment fee', [], 'Modules.Tpay.Shop'),
                        'surcharge_cost' => number_format($surchargeValue, 2, '.', '') . ' ' . $currency->getSign(),
                    ]
                );

                return $this->module->fetch('module:tpay/views/templates/hook/orderConfirmationSurcharge.tpl');
            }
        }

        return '';
    }
}
