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
use Order;
use PrestaShopBundle\Translation\TranslatorComponent;
use Tpay\Repository\RefundsRepository;
use Tpay\Repository\TransactionsRepository;
use Tpay\Service\SurchargeService;
use Tpay\Util\Amount;
use Tpay\Util\Cache;
use Tpay\Util\NotificationResponse;
use Tpay\Util\RefundGuard;

class Admin extends AbstractHook
{
    public const AVAILABLE_HOOKS = [
        'displayAdminOrderMainBottom',
        'displayAdminOrder',
    ];

    private static $refundsRendered = false;

    /** @var TranslatorComponent|null */
    private $translator;

    public function __construct(\Tpay $module)
    {
        $this->translator = $module->getTranslator();
        parent::__construct($module);
    }

    /**
     * Returns on the order page in the administration
     *
     * @return string|void
     */
    public function displayAdminOrderMainBottom(array $params, $legacyTheme = false)
    {
        if (!$this->module->active || null === $this->module->api) {
            return;
        }
        if (true === self::$refundsRendered) {
            return;
        }
        self::$refundsRendered = true;

        $orderId = (int) $params['id_order'];
        $order = new \Order($orderId);
        $orderPayments = $order->getOrderPayments()[0] ?? false;
        $refundSubmit = (bool) \Tools::getValue('tpay-refund');
        $employeeId = $this->getEmployeeId();
        $errors = [];
        if ($orderPayments && 'Tpay' === $orderPayments->payment_method) {
            $alreadyRefundedGrosze = $this->getOrderRefunds($orderId);
            $this->consumeRefundFlashMessage($orderId, $employeeId);

            // POST + one-time form token of this order and employee + permission to edit orders
            if ($refundSubmit) {
                $submittedToken = \Tools::getValue(RefundGuard::TOKEN_FIELD);
                $tokenValid = RefundGuard::verifyAndConsumeNonceToken($orderId, $employeeId, $submittedToken);
                if (!RefundGuard::isRefundAllowed(
                    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
                    $tokenValid,
                    $this->canEditOrders()
                )) {
                    $this->redirectAfterRefund(
                        $orderId,
                        $employeeId,
                        'error',
                        $this->translator->trans('Unable to process refund - the form has expired, please try again', [], 'Modules.Tpay.Admin')
                    );
                }

                $transactionId = (string) $orderPayments->transaction_id;
                $refundAmount = $this->parseRefundAmount(\Tools::getValue('tpay_refund_amount'));
                $paidGrosze = (int) (Amount::toGrosze((string) $orderPayments->amount) ?? 0);
                $remainingGrosze = max(0, $paidGrosze - $alreadyRefundedGrosze);
                $maxRefundAmount = number_format($remainingGrosze / 100, 2, '.', '');
                $refundGrosze = Amount::toGrosze($refundAmount);

                if (null === $refundGrosze || $refundGrosze <= 0) {
                    $errors = $this->translator->trans('Unable to process refund - invalid amount', [], 'Modules.Tpay.Admin');
                } elseif ($refundGrosze > $remainingGrosze) {
                    $errors = sprintf(
                        $this->translator->trans('Unable to process refund - amount is greater than allowed %s', [], 'Modules.Tpay.Admin'),
                        $maxRefundAmount
                    );
                }

                if (!empty($errors)) {
                    $this->redirectAfterRefund($orderId, $employeeId, 'error', (string) $errors);
                }

                try {
                    $result = $this->processRefund($transactionId, (float) $refundAmount);
                    if (isset($result['result']) && 'success' === $result['result'] && 'correct' === ($result['status'] ?? '')) {
                        /** @var RefundsRepository $refunds */
                        $refunds = $this->module->getService('tpay.repository.refund');
                        $refunds->insertRefund(
                            $orderId,
                            $transactionId,
                            $refundAmount
                        );

                        $this->createHistory($order, new \OrderHistory());

                        $this->redirectAfterRefund(
                            $orderId,
                            $employeeId,
                            'success',
                            $this->translator->trans('Refund successful. Return option is being processed please wait.', [], 'Modules.Tpay.Admin')
                        );
                    }

                    if (isset($result['result']) && 'failed' === $result['result']) {
                        $errorMessage = $this->getRefundErrorMessage($result['errors'] ?? []);
                        $this->redirectAfterRefund(
                            $orderId,
                            $employeeId,
                            'error',
                            null !== $errorMessage ? (string) $errorMessage : $this->translator->trans('Unable to process refund - invalid amount', [], 'Modules.Tpay.Admin')
                        );
                    }

                    $this->redirectAfterRefund(
                        $orderId,
                        $employeeId,
                        'error',
                        $this->translator->trans('Unable to process refund - invalid amount', [], 'Modules.Tpay.Admin')
                    );
                } catch (\Throwable $TException) {
                    $this->redirectAfterRefund(
                        $orderId,
                        $employeeId,
                        'error',
                        NotificationResponse::sanitizeForLog($TException->getMessage())
                    );
                }
            }

            $this->context->smarty->assign(
                [
                    'tpay_refund_token' => $employeeId > 0 ? RefundGuard::createNonceToken($orderId, $employeeId) : '',
                ]
            );

            $view = 'module:tpay/views/templates/hook/refunds.tpl';
            if ($legacyTheme) {
                $view = 'module:tpay/views/templates/hook/refundsLegacy.tpl';
            }

            return $this->module->fetch($view);
        }
    }

    public function displayAdminOrder($params): string
    {
        $orderId = $params['id_order'];
        $order = new \Order($orderId);

        if ('tpay' !== $order->module) {
            return '';
        }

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
                        'surcharge_title' => $this->translator->trans('Online payment fee', [], 'Modules.Tpay.Admin'),
                        'surcharge_cost' => $surchargeValue,
                        'currency' => $currency,
                        'order' => $order,
                    ]
                );
            }
        }
        $content = $this->module->fetch('module:tpay/views/templates/admin/orderView.tpl');

        // there is no displayAdminOrderMainBottom hook
        if (version_compare(_PS_VERSION_, '1.7.7.0', '<')) {
            $content .= $this->displayAdminOrderMainBottom($params, true);
        }

        return $content;
    }

    private function getEmployeeId(): int
    {
        $employee = $this->context->employee ?? null;

        return $employee instanceof \Employee && \Validate::isLoadedObject($employee) ? (int) $employee->id : 0;
    }

    private function canEditOrders(): bool
    {
        $employee = $this->context->employee ?? null;

        if (!$employee instanceof \Employee || !\Validate::isLoadedObject($employee)) {
            return false;
        }

        try {
            return (bool) \Access::isGranted('ROLE_MOD_TAB_ADMINORDERS_UPDATE', (int) $employee->id_profile);
        } catch (\Exception $exception) {
            return false;
        }
    }

    private function getRefundErrorMessage(array $errors)
    {
        $errorMessages = $this->getRefundErrorCodeMessages();

        foreach ($errors as $error) {
            if (!isset($error['errorCode'])) {
                continue;
            }

            $code = $error['errorCode'];

            if (isset($errorMessages[$code])) {
                return $errorMessages[$code];
            }
        }

        return $this->translator->trans(
            'Refund error.
                                   Check that the refund amount is correct and does not exceed the value of the order',
            [],
            'Modules.Tpay.Admin'
        );
    }

    private function getRefundErrorCodeMessages()
    {
        return [
            'transaction_does_not_exist' => $this->translator->trans(
                'Refund error. Provided transaction id does not exist, is not available or the transaction has not been paid',
                [],
                'Modules.Tpay.Admin'
            ),
            'refund_period_expired' => $this->translator->trans(
                'Refund error. Refund period for this transaction has expired',
                [],
                'Modules.Tpay.Admin'
            ),
            'cannot_refund_marketplace_transaction' => $this->translator->trans(
                'Refund error. You cannot refund marketplace transaction',
                [],
                'Modules.Tpay.Admin'
            ),
            'cannot_refund_collect_transaction' => $this->translator->trans(
                'Refund error. You cannot refund collect transaction',
                [],
                'Modules.Tpay.Admin'
            ),
            'cannot_create_refund' => $this->translator->trans(
                'Refund error. You can not make a refund for a transaction that has already had a refund request within the last 60 seconds',
                [],
                'Modules.Tpay.Admin'
            ),
            'already_refunded' => $this->translator->trans(
                'Refund error. You cannot refund transaction with status refunded',
                [],
                'Modules.Tpay.Admin'
            ),
            'incorrect_precision' => $this->translator->trans(
                'Refund error. Amount Value is outside of declared precision',
                [],
                'Modules.Tpay.Admin'
            ),
        ];
    }

    private function createHistory($order, \OrderHistory $orderHistory)
    {
        $refundStateId = (int) Cfg::get('PS_OS_REFUND');
        if ($refundStateId <= 0 || (int) $order->current_state === $refundStateId) {
            return;
        }
        $orderHistory->id_order = (int) $order->id;
        $orderHistory->changeIdOrderState($refundStateId, (int) $order->id);
        $orderHistory->addWithemail(true, []);
    }

    private function parseRefundAmount($amount)
    {
        return number_format(
            (float) str_replace([',', ' '], ['.', ''], (string) $amount),
            2,
            '.',
            ''
        );
    }

    /** Processing refund */
    private function processRefund(string $transactionId, float $refundAmount)
    {
        return $this->module->api()->transactions()->createRefundByTransactionId(
            ['amount' => $refundAmount],
            $transactionId
        );
    }

    /**
     * Show refunds in order and return total already refunded amount in integer grosze.
     *
     * @throws \Exception
     */
    private function getOrderRefunds(int $orderId): int
    {
        /** @var RefundsRepository $refunds */
        $refunds = $this->module->getService('tpay.repository.refund');
        $orderRefunds = $refunds->getOrderRefunds($orderId);
        $smartyRefunds = [];
        $totalRefundedGrosze = 0;

        foreach (is_array($orderRefunds) ? $orderRefunds : [] as $refund) {
            $smartyRefunds[] = [
                'tpay_refund_date' => $refund['date'],
                'tpay_transaction_id' => $refund['transaction_id'],
                'tpay_refund_amount' => $refund['amount'],
            ];
            $totalRefundedGrosze += (int) (Amount::toGrosze((string) ($refund['amount'] ?? '0')) ?? 0);
        }
        $this->context->smarty->assign(
            [
                'tpayRefunds' => $smartyRefunds,
            ]
        );

        return $totalRefundedGrosze;
    }

    private function redirectAfterRefund(int $orderId, int $employeeId, string $type, string $message): void
    {
        if ($employeeId > 0) {
            Cache::set(
                self::refundFlashKey($orderId, $employeeId),
                (string) json_encode(['type' => $type, 'message' => $message]),
                120
            );
        }

        \Tools::redirectAdmin($this->getAdminOrderViewUrl($orderId));
    }

    private function consumeRefundFlashMessage(int $orderId, int $employeeId): void
    {
        if ($employeeId <= 0) {
            return;
        }

        $key = self::refundFlashKey($orderId, $employeeId);
        $raw = Cache::get($key);
        if (!is_string($raw) || '' === $raw) {
            return;
        }

        Cache::delete($key);
        $flash = json_decode($raw, true);
        if (!is_array($flash) || !isset($flash['type'], $flash['message'])) {
            return;
        }

        if ('success' === $flash['type']) {
            $this->context->smarty->assign(['tpay_refund_success' => (string) $flash['message']]);
        } else {
            $this->context->smarty->assign(['tpay_refund_error' => (string) $flash['message']]);
        }
    }

    private function getAdminOrderViewUrl(int $orderId): string
    {
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            try {
                $url = $this->context->link->getAdminLink(
                    'AdminOrders',
                    true,
                    ['route' => 'admin_orders_view', 'orderId' => $orderId],
                    ['id_order' => $orderId, 'vieworder' => 1]
                );
                if ('' !== $url) {
                    return $url;
                }
            } catch (\Exception $exception) {
                // fallback to legacy AdminOrders link below
            }
        }

        return $this->context->link->getAdminLink(
            'AdminOrders',
            true,
            [],
            ['id_order' => $orderId, 'vieworder' => 1]
        );
    }

    private static function refundFlashKey(int $orderId, int $employeeId): string
    {
        return 'refund_flash_' . $orderId . '_' . $employeeId;
    }
}
