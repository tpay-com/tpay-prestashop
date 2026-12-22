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

use PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException;
use Tpay\Repository\TransactionsRepository;
use Tpay\Service\SurchargeService;
use Tpay\Util\OrderGroup;

class EmailOrder extends AbstractHook
{
    public const AVAILABLE_HOOKS = [
        'actionEmailAddAfterContent',
        'displayInvoiceLegalFreeText',
        'displayPDFInvoice',
    ];

    /** @var \Order|null */
    private static $validatedOrder;

    public static function setValidatedOrder(?\Order $order): void
    {
        self::$validatedOrder = $order;
    }

    /**
     * Registered legal free text hook; returns empty string so PrestaShop falls back to PS_INVOICE_LEGAL_FREE_TEXT.
     */
    public function displayInvoiceLegalFreeText($params): string
    {
        return '';
    }

    /**
     * @throws LocalizationException
     * @throws \Exception
     */
    public function actionEmailAddAfterContent($params)
    {
        $normalizedParams = is_array($params) ? $params : [];
        $order = $this->resolveOrderForEmail($normalizedParams);
        $clearValidatedOrder = isset($normalizedParams['template'])
            && 'order_conf' === (string) $normalizedParams['template']
            && self::$validatedOrder instanceof \Order
            && $order instanceof \Order
            && (int) self::$validatedOrder->id === (int) $order->id;

        try {
            if (!$this->module->active
                || !$order
                || ($order->module !== $this->module->name)
                || !empty($this->context->controller->errors)
                || (isset($normalizedParams['template']) && substr_count((string) $normalizedParams['template'], 'error') > 0)
            ) {
                return $params;
            }

            // split cart: only the last order of the group carries the payment surcharge
            if (!$this->isSurchargeTargetOrder($order)) {
                return $params;
            }

            $cart = $this->resolveCartForOrder($order);
            $surchargeCost = $this->resolveSurchargeForOrderAndCart($order, $cart);
            if ($surchargeCost <= 0.00) {
                return $params;
            }

            $templateHtml = isset($normalizedParams['template_html']) ? (string) $normalizedParams['template_html'] : '';
            $search = false !== strpos($templateHtml, '<tr class="conf_body">')
                ? '<tr class="conf_body">'
                : '<tr class="order_summary">';

            $emailHeader = strstr($templateHtml, $search, true);
            $emailFooter = strstr($templateHtml, $search);

            if (false !== $emailHeader && '' !== $emailHeader) {
                $currencyIso = $this->resolveCurrencyIsoForOrder($order);
                $params['template_html'] = $emailHeader . $this->renderExtraChargeDataInMail(
                    $surchargeCost,
                    $currencyIso
                ) . $emailFooter;
            }

            return $params;
        } finally {
            if ($clearValidatedOrder) {
                self::$validatedOrder = null;
            }
        }
    }

    /**
     * @throws LocalizationException
     * @throws \Exception
     */
    public function displayPDFInvoice($params): string
    {
        if (!isset($params['object']) || !$params['object'] instanceof \OrderInvoice) {
            return '';
        }

        $orderId = (int) $params['object']->id_order;
        $order = new \Order($orderId);
        $storedSurcharge = $this->findStoredOrderSurchargeCost($orderId);
        if (null !== $storedSurcharge) {
            $surchargeValue = $storedSurcharge;
        } elseif (
            self::$validatedOrder instanceof \Order
            && (int) self::$validatedOrder->id === $orderId
            && \Validate::isLoadedObject($order)
            && $order->module === $this->module->name
            && $this->isSurchargeTargetOrder($order)
        ) {
            $surchargeValue = $this->resolveSurchargeForOrderAndCart($order, $this->resolveCartForOrder($order));
        } else {
            $surchargeValue = 0.00;
        }

        if ($surchargeValue > 0.00) {
            $currencyIso = \Validate::isLoadedObject($order)
                ? $this->resolveCurrencyIsoForOrder($order)
                : (string) ($this->context->currency->iso_code ?? 'PLN');

            $this->context->smarty->assign(
                [
                    'surchargeCost' => $this->formatPrice($surchargeValue, $currencyIso),
                ]
            );

            return $this->module->fetch('module:tpay/views/templates/admin/invoiceSurcharge.tpl');
        }

        return '';
    }

    private function renderExtraChargeDataInMail(float $surchargeCost, string $currencyIso): string
    {
        if ($surchargeCost <= 0.00) {
            return '';
        }

        $this->context->smarty->assign(
            [
                'surchargeCost' => $this->formatPrice($surchargeCost, $currencyIso),
            ]
        );

        return $this->module->fetch('module:tpay/views/templates/hook/emailSurcharge.tpl');
    }

    private function resolveOrderForEmail(array $params): ?\Order
    {
        if (isset($params['order']) && $params['order'] instanceof \Order && \Validate::isLoadedObject($params['order'])) {
            return $params['order'];
        }

        if (isset($params['id_order']) && (int) $params['id_order'] > 0) {
            $byId = new \Order((int) $params['id_order']);
            if (\Validate::isLoadedObject($byId)) {
                return $byId;
            }
        }

        if (self::$validatedOrder instanceof \Order
            && \Validate::isLoadedObject(self::$validatedOrder)
            && (empty($this->module->currentOrder) || (int) self::$validatedOrder->id === (int) $this->module->currentOrder)
            && $this->isCompatibleWithContextCart(self::$validatedOrder)
        ) {
            return self::$validatedOrder;
        }

        if (!empty($this->module->currentOrder)) {
            $current = new \Order((int) $this->module->currentOrder);
            if (\Validate::isLoadedObject($current) && $this->isCompatibleWithContextCart($current)) {
                return $current;
            }
        }

        $cart = $this->context->cart ?? null;
        if ($cart instanceof \Cart && \Validate::isLoadedObject($cart)) {
            $fromCart = \Order::getByCartId((int) $cart->id);
            if ($fromCart instanceof \Order && \Validate::isLoadedObject($fromCart)) {
                return $fromCart;
            }
        }

        return null;
    }

    private function isCompatibleWithContextCart(\Order $order): bool
    {
        $cart = $this->context->cart ?? null;
        if (!$cart instanceof \Cart || !\Validate::isLoadedObject($cart) || (int) $cart->id <= 0) {
            return true;
        }

        return (int) $order->id_cart <= 0 || (int) $order->id_cart === (int) $cart->id;
    }

    private function isSurchargeTargetOrder(\Order $order): bool
    {
        if ((int) $order->id <= 0) {
            return true;
        }

        try {
            return (int) $order->id === OrderGroup::load($order)['last_order_id'];
        } catch (\UnexpectedValueException $e) {
            return true;
        }
    }

    private function resolveCartForOrder(\Order $order): ?\Cart
    {
        $contextCart = $this->context->cart ?? null;
        if ($contextCart instanceof \Cart && \Validate::isLoadedObject($contextCart) && (int) $contextCart->id === (int) $order->id_cart) {
            return $contextCart;
        }

        if ((int) $order->id_cart > 0) {
            $cart = new \Cart((int) $order->id_cart);
            if (\Validate::isLoadedObject($cart)) {
                return $cart;
            }
        }

        return null;
    }

    private function resolveCurrencyIsoForOrder(\Order $order): string
    {
        if ((int) $order->id_currency > 0) {
            $currency = new \Currency((int) $order->id_currency);
            if (\Validate::isLoadedObject($currency) && !empty($currency->iso_code)) {
                return (string) $currency->iso_code;
            }
        }

        return (string) ($this->context->currency->iso_code ?? 'PLN');
    }

    /**
     * @throws \Exception
     */
    private function resolveSurchargeForOrderAndCart(\Order $order, ?\Cart $cart): float
    {
        $storedSurcharge = $this->findStoredOrderSurchargeCost((int) $order->id);
        if (null !== $storedSurcharge) {
            return $storedSurcharge;
        }

        if (null === $cart) {
            return 0.00;
        }

        $surchargeService = new SurchargeService($cart);

        return $surchargeService->getSurchargeValue((float) $cart->getOrderTotal(true, \Cart::BOTH));
    }

    private function formatPrice(float $amount, string $currencyIso): string
    {
        $locale = method_exists($this->context, 'getCurrentLocale') ? $this->context->getCurrentLocale() : null;
        if (null !== $locale) {
            return $locale->formatPrice($amount, $currencyIso);
        }

        return number_format($amount, 2, '.', '') . ' ' . $currencyIso;
    }

    /**
     * Returns stored surcharge from tpay_transaction, or null when no transaction row exists yet for the order.
     *
     * @throws \Exception
     */
    private function findStoredOrderSurchargeCost(int $orderId): ?float
    {
        if ($orderId <= 0) {
            return null;
        }

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $rawSurcharge = $transactionRepository->getSurchargeValueByOrderId($orderId);
        if (false === $rawSurcharge || null === $rawSurcharge) {
            return null;
        }

        return (float) $rawSurcharge;
    }
}
