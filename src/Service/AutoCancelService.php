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

namespace Tpay\Service;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Configuration as Cfg;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Repository\TransactionsRepository;
use Tpay\Util\Helper;
use Tpay\Util\NotificationResponse;
use Tpay\Util\OrderGroup;

class AutoCancelService
{
    /** @var TransactionsRepository */
    private $repository;

    /** @var \Tpay */
    private $tpay;

    public function __construct(TransactionsRepository $repository, \Tpay $tpay)
    {
        $this->repository = $repository;
        $this->tpay = $tpay;
    }

    public function cancelTransactions()
    {
        $orderIds = [];
        $transactionIds = [];

        $timespan = (int) Helper::getMultistoreConfigurationValue('TPAY_AUTO_CANCEL_DAYS');
        if ($timespan <= 0) {
            $timespan = 7;
        }

        $shopId = null;
        if (\Shop::isFeatureActive() && \Shop::CONTEXT_SHOP === \Shop::getContext()) {
            $contextShop = $this->tpay->getContext()->shop ?? null;
            if ($contextShop instanceof \Shop && (int) $contextShop->id > 0) {
                $shopId = (int) $contextShop->id;
            }
        }

        $qualifyingStateIds = array_values(array_unique(array_filter([
            (int) Helper::getMultistoreConfigurationValue('TPAY_PENDING'),
            (int) Helper::getMultistoreConfigurationValue('TPAY_ERROR'),
        ])));

        $transactions = $this->repository->getTransactionsQualifiedToCancel($timespan, $shopId, $qualifyingStateIds);

        foreach (is_array($transactions) ? $transactions : [] as $transaction) {
            if (!empty($transaction['valid'])) {
                continue;
            }

            $baseOrderId = (int) ($transaction['id_order'] ?? 0);
            if ($baseOrderId > 0) {
                $orderIds[] = $baseOrderId;
                $baseOrder = new \Order($baseOrderId);
                if (\Validate::isLoadedObject($baseOrder)) {
                    try {
                        foreach (OrderGroup::load($baseOrder)['order_ids'] as $groupOrderId) {
                            $groupOrder = new \Order((int) $groupOrderId);
                            if (\Validate::isLoadedObject($groupOrder) && !$groupOrder->valid) {
                                $orderIds[] = (int) $groupOrderId;
                            }
                        }
                    } catch (\UnexpectedValueException $e) {
                        // keep the base order only
                    }
                }
            }

            $transactionIds[] = (string) ($transaction['transaction_id'] ?? '');
        }

        foreach (array_unique($transactionIds) as $transactionId) {
            if ('' === $transactionId) {
                continue;
            }
            try {
                $this->tpay->api()->transactions()->cancelTransaction($transactionId);
            } catch (TpayException $e) {
                // continue with the remaining transactions
                \PrestaShopLogger::addLog('Tpay auto cancel: ' . NotificationResponse::sanitizeForLog($e->getMessage()), 3);
                continue;
            }
            $this->repository->updateTransactionStatusByTransactionId($transactionId, 'canceled');
        }

        $canceledStateId = (int) Cfg::get('PS_OS_CANCELED');
        if ($orderIds && $canceledStateId > 0) {
            // the bulk command handlers read the context employee, which the cron (front or CLI) does not have
            $contextEmployee = \Context::getContext()->employee ?? null;
            $hasValidEmployee = $contextEmployee instanceof \Employee && \Validate::isLoadedObject($contextEmployee);

            $commandName = null;
            $handler = null;

            if ($hasValidEmployee && class_exists('PrestaShop\PrestaShop\Core\Domain\Order\Command\BulkChangeOrderStatusCommand')) {
                $commandName = 'PrestaShop\PrestaShop\Core\Domain\Order\Command\BulkChangeOrderStatusCommand';
                $handler = 'PrestaShop\PrestaShop\Adapter\Order\CommandHandler\BulkChangeOrderStatusHandler';
            }
            if ($hasValidEmployee && !$commandName && class_exists('PrestaShop\PrestaShop\Core\Domain\Order\Command\ChangeOrdersStatusCommand')) {
                $commandName = 'PrestaShop\PrestaShop\Core\Domain\Order\Command\ChangeOrdersStatusCommand';
                $handler = 'PrestaShop\PrestaShop\Adapter\Order\CommandHandler\ChangeOrdersStatusHandler';
            }

            if ($commandName && $handler && class_exists($handler)) {
                $handlerInstance = new $handler();
                $handlerInstance->handle(
                    // @phpstan-ignore-next-line
                    new $commandName(array_values(array_unique($orderIds)), $canceledStateId)
                );
            } else {
                foreach (array_unique($orderIds) as $orderId) {
                    $order = new \Order((int) $orderId);
                    if (!\Validate::isLoadedObject($order) || (int) $order->current_state === $canceledStateId) {
                        continue;
                    }
                    $history = new \OrderHistory();
                    $history->id_order = (int) $orderId;
                    $history->changeIdOrderState($canceledStateId, (int) $orderId);
                    $history->addWithemail(true, []);
                }
            }
        }
    }
}
