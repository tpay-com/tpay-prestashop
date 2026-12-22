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
if (!defined('_PS_VERSION_')) {
    exit;
}

use Tpay\Config\Config;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Repository\TransactionsRepository;
use Tpay\Util\Helper;
use Tpay\Util\OrderAccess;
use Tpay\Util\TransactionId;

/**
 * @property Tpay $module
 */
class TpayRenewPaymentModuleFrontController extends ModuleFrontController
{
    /** @throws PrestaShopException */
    public function initContent()
    {
        parent::initContent();

        $transactionId = Tools::getValue('transactionId');

        $request = [
            'groupId' => Config::GATEWAY_BLIK_0,
            'method' => 'pay_by_link',
        ];

        if ($transactionId) {
            // pending transaction of a pending order of the caller (session or signed link)
            if (!$this->isAuthorized($transactionId)) {
                Tools::redirect($this->context->link->getPageLink('history', true));

                return;
            }

            try {
                $response = $this->module->api->transactions()->createPaymentByTransactionId(
                    $request,
                    $transactionId
                );
            } catch (TpayException $e) {
                // the SDK validates the identifier format
                PrestaShopLogger::addLog('Tpay renewPayment: ' . $e->getMessage(), 3);
                $response = [];
            }

            if (isset($response['transactionPaymentUrl'])) {
                Tools::redirect($response['transactionPaymentUrl']);
            }
        }

        $this->context->smarty->assign(
            [
                'error' => $this->trans('Incorrect transaction id', [], 'Modules.Tpay.Shop'),
            ]
        );

        $this->setTemplate(Config::TPAY_PATH . '/renewPayment.tpl');
    }

    /**
     * @param mixed $transactionId
     */
    private function isAuthorized($transactionId): bool
    {
        if (!TransactionId::isValid($transactionId)) {
            return false;
        }

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $transaction = $transactionRepository->getTransactionByTransactionId($transactionId);

        if (!is_array($transaction) || (string) $transaction['transaction_id'] !== $transactionId
            || 'pending' !== ($transaction['status'] ?? '')
        ) {
            return false;
        }

        $order = new Order((int) $transaction['order_id']);

        return Validate::isLoadedObject($order)
            && (int) $order->current_state === (int) Helper::getMultistoreConfigurationValue('TPAY_PENDING')
            && OrderAccess::canAccessOrder(
                $order,
                $this->context,
                $this->module->name,
                OrderAccess::PURPOSE_RETURN,
                Tools::getValue(OrderAccess::SIGNATURE_PARAM, null)
            );
    }
}
