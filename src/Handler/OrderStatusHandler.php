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

namespace Tpay\Handler;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Tpay\Repository\TransactionsRepository;
use Tpay\Util\Helper;
use Tpay\Util\OrderGroup;

class OrderStatusHandler
{
    /** @var \OrderHistory */
    public $orderHistory;

    /** @var TransactionsRepository */
    private $transactionsRepository;

    public function __construct(\OrderHistory $orderHistory, TransactionsRepository $transactionsRepository)
    {
        $this->orderHistory = $orderHistory;
        $this->transactionsRepository = $transactionsRepository;
    }

    /**
     * Update the statuses of all orders paid with the transaction.
     *
     * The payment (total of the group) is booked once, on the last order of the group, which is processed first -
     * as PrestaShop does for a split cart in validateOrder().
     */
    public function setOrdersAsConfirmed(\Order $order, string $tpayPaymentId, bool $error = false): void
    {
        $group = OrderGroup::load($order);

        foreach (array_reverse($group['order_ids']) as $orderId) {
            $orderObject = new \Order($orderId);

            if (\Validate::isLoadedObject($orderObject)) {
                $this->changeOrderStatus(
                    $orderObject,
                    $tpayPaymentId,
                    $error,
                    $orderId === $group['last_order_id'] ? $group['total'] : null
                );
            }
        }
    }

    /**
     * Chargeback: the refunded status for all orders paid with the transaction (the whole group, as the payment),
     * orders already in the refunded status are skipped (the notification itself is processed once, see
     * TransactionsRepository::claimTransition()).
     */
    public function setOrdersAsRefunded(\Order $order): void
    {
        $refundStateId = (int) \Configuration::get('PS_OS_REFUND');

        try {
            $orderIds = OrderGroup::load($order)['order_ids'];
        } catch (\UnexpectedValueException $e) {
            $orderIds = [(int) $order->id];
        }

        foreach ($orderIds as $orderId) {
            $orderObject = new \Order((int) $orderId);

            if (!\Validate::isLoadedObject($orderObject) || (int) $orderObject->current_state === $refundStateId) {
                continue;
            }

            $orderHistory = new \OrderHistory();
            $orderHistory->id_order = (int) $orderId;
            $orderHistory->changeIdOrderState($refundStateId, (int) $orderId);
            $orderHistory->addWithemail(true, []);
        }
    }

    /**
     * Update order status.
     *
     * @param string|null $paymentAmount payment booked with the status change (null: the payment is booked on another order of the group)
     */
    private function changeOrderStatus(\Order $order, string $tpayPaymentId, bool $error = false, ?string $paymentAmount = null): void
    {
        $orderStateId = $this->getOrderStatus($order, $error);
        $orderStatusesHistory = $this->transactionsRepository->getOrderStatusHistory($order->id);
        if (!in_array($orderStateId, $orderStatusesHistory)) {
            // a retried notification (after a failed status change) must not book the payment again
            if (!$error && null !== $paymentAmount && !$this->hasTpayPayment($order, $tpayPaymentId)) {
                if (version_compare(_PS_VERSION_, '8.0.0', '>=')) {
                    // PHPStan also checks this branch against PrestaShop 1.7's float annotation.
                    // @phpstan-ignore argument.type
                    $order->addOrderPayment($paymentAmount, 'Tpay', $tpayPaymentId);
                } else {
                    // PHPStan also checks this branch against PrestaShop 8+'s string annotation.
                    // @phpstan-ignore argument.type
                    $order->addOrderPayment((float) $paymentAmount, 'Tpay', $tpayPaymentId);
                }
            }
            // a new history entry per order (the service instance would carry the id of the previous one)
            $orderHistory = new \OrderHistory();
            $orderHistory->id_order = (int) $order->id;
            $orderHistory->changeIdOrderState(
                (int) $orderStateId,
                (int) $order->id,
                true
            );
            $orderHistory->addWithemail(true);
        }
    }

    /** Checks the payments of the order reference (the whole split-cart group) for the Tpay transaction. */
    private function hasTpayPayment(\Order $order, string $tpayPaymentId): bool
    {
        foreach ($order->getOrderPayments() as $orderPayment) {
            if ((string) $orderPayment->transaction_id === $tpayPaymentId) {
                return true;
            }
        }

        return false;
    }

    private function getOrderStatus(\Order $order, bool $error = false): string
    {
        $products = $order->getProducts();
        $isVirtual = !empty($products);
        foreach ($products as $product) {
            if (empty($product['is_virtual'])) {
                $isVirtual = false;
                break;
            }
        }

        if ($error) {
            return (string) Helper::getMultistoreConfigurationValue('TPAY_ERROR');
        }

        // TPAY_VIRTUAL_CONFIRMED is optional (false when not set): fall back to TPAY_CONFIRMED
        $state = $isVirtual ? (string) Helper::getMultistoreConfigurationValue('TPAY_VIRTUAL_CONFIRMED') : '';

        return '' !== $state ? $state : (string) Helper::getMultistoreConfigurationValue('TPAY_CONFIRMED');
    }
}
