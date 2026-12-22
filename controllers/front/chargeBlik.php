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

use Configuration as Cfg;
use Tpay\CustomerData;
use Tpay\Handler\BasicPaymentHandler;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Repository\BlikRepository;
use Tpay\Repository\TransactionsRepository;
use Tpay\Service\SurchargeService;
use Tpay\Service\TransactionService;
use Tpay\Util\Blik;
use Tpay\Util\Helper;
use Tpay\Util\OrderAccess;
use Tpay\Util\OrderGroup;
use Tpay\Util\RequestGuard;
use Tpay\Util\TransactionId;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @property Tpay $module
 */
class TpayChargeBlikModuleFrontController extends ModuleFrontController
{
    public const TYPE = 'blik';

    public $cartId;

    /**
     * @throws PrestaShopException
     * @throws PrestaShopDatabaseException
     */
    public function initContent()
    {
        parent::initContent();

        $action = Tools::getValue('action');

        // POST only; new payment: session token, retry / transfer fallback: session token or order signature
        if (!RequestGuard::isPost($_SERVER['REQUEST_METHOD'] ?? 'GET') || !$this->isRequestConfirmed((string) $action)) {
            $this->rejectRequest();
        }

        if ('createTransaction' === $action) {
            // a new BLIK payment only for the cart of this session
            $cart = $this->getSessionCart();

            if (null === $cart) {
                $this->rejectRequest();
            }
        } else {
            // retry / transfer fallback / status: authorised per order and transaction in getAuthorizedTransaction()
            $cartId = (int) Tools::getValue('cartId');
            $cart = $cartId ? new Cart($cartId) : $this->context->cart;
        }

        $context = $this->context;
        $customer = new Customer($cart->id_customer);
        $address = new AddressCore($cart->id_address_invoice);
        $status = true;

        if ($this->currentCartValidate($cart) || !$this->module->active) {
            $status = false;
        }

        if (!Validate::isLoadedObject($customer)) {
            $status = false;
        }

        if (!$status) {
            echo json_encode(
                [
                    'status' => 'FAILURE',
                    'message' => $this->trans('Client identificator not provided.', [], 'Modules.Tpay.Shop'),
                ]
            );
            exit;
        }

        try {
            switch ($action) {
                case 'createTransaction':
                    $blikCode = Tools::getValue('blikCode', '');

                    // 6 digits, or empty = saved BLIK One-Click alias (registered customers only)
                    if (('' !== $blikCode && null === Blik::normalizeCode($blikCode))
                        || ('' === $blikCode && $customer->isGuest())
                    ) {
                        $this->rejectRequest();
                    }

                    // firstly - create order
                    $order = $this->createOrder($cart, $customer);
                    // I create an order if it does not exist with such a transaction id
                    $this->createTransaction($address, $customer, $context, $cart, $order);
                    break;
                case 'payBlikTransaction':
                    // the order the transaction was saved for (not the first order of a split cart)
                    $order = $this->getOrderOfTransaction(Tools::getValue('transactionId'));
                    $oldTransaction = $this->getAuthorizedTransaction($order, $cart, Tools::getValue('transactionId'));

                    if (null === $oldTransaction || null === Blik::normalizeCode(Tools::getValue('blikCode'))) {
                        $this->rejectRequest();
                    }

                    $this->payBlikTransaction($address, $customer, $context, $cart, $order, $oldTransaction);
                    break;
                case 'payByTransfer':
                    $order = new Order((int) Tools::getValue('orderIdForTransfer'));
                    $oldTransaction = $this->getAuthorizedTransaction($order, $cart, Tools::getValue('transactionId'));

                    if (null === $oldTransaction) {
                        $this->rejectRequest();
                    }

                    $this->payByTransfer($address, $customer, $context, $cart, $order, $oldTransaction);
                    break;
                case 'blik0Status':
                    $transactionId = Tools::getValue('transactionId');

                    // owner of the order (session or thank-you page signature)
                    if (null === $this->getAuthorizedTransaction($this->getOrderOfTransaction($transactionId), $cart, $transactionId)) {
                        $this->rejectRequest();
                    }

                    $this->blik0Status((string) $transactionId);
                    break;
            }
        } catch (TpayException $e) {
            PrestaShopLogger::addLog('Tpay chargeBlik: ' . $e->getMessage(), 3);
            $this->rejectRequest();
        }
        exit;
    }

    /**
     * Single status request; the browser polls again while the answer is "pending".
     */
    public function blik0Status(string $transactionId)
    {
        $transaction = $this->module->api->transactions()->getTransactionById($transactionId);

        $this->ajaxRender(
            json_encode(
                [
                    'status' => Blik::evaluate(
                        $transaction,
                        Blik::normalizeAttemptCounter(Tools::getValue('transactionCounter'))
                    ),
                ]
            )
        );
    }

    /**
     * Create transaction
     *
     * @throws PrestaShopException
     * @throws Exception
     */
    public function createTransaction($address, $customer, $context, $cart, $order)
    {
        $transactionParams = $this->getCustomerData($address, $customer, $context, $order, self::TYPE);

        $isoCode = Language::getLanguage($cart->id_lang)['iso_code'];
        $transactionParams['lang'] = in_array($isoCode, ['pl', 'en']) ? $isoCode : 'en';

        $blikCode = (string) Blik::normalizeCode(Tools::getValue('blikCode', ''));
        $transaction = $this->createBlikZero($transactionParams, $blikCode, $customer->isGuest() ? null : $cart);
        $transactionId = $transaction['transactionId'];

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $transactionExists = $transactionRepository->getTransactionByTransactionId($transactionId);

        if (!$transactionExists) {
            $this->createTransactionInDb($transaction, $order->id, false);
        }

        $this->ajaxRender(
            json_encode(
                [
                    'status' => $transaction['status'],
                    'backUrl' => $this->module->getContext()->link->getModuleLink(
                        'tpay',
                        'blik',
                        [
                            'orderId' => $order->id,
                            'status' => $transaction['status'],
                            OrderAccess::SIGNATURE_PARAM => OrderAccess::sign(
                                OrderAccess::PURPOSE_RETURN,
                                (int) $order->id,
                                (int) $order->id_cart
                            ),
                        ]
                    ),
                    'orderId' => $order->id,
                    'transactionId' => $transactionId,
                ]
            )
        );
    }

    /**
     * @throws PrestaShopException
     * @throws Exception
     */
    public function payBlikTransaction($address, $customer, $context, $cart, $order, array $oldTransaction)
    {
        $oldTransactionId = (string) $oldTransaction['transaction_id'];
        $transactionParams = $this->getCustomerData($address, $customer, $context, $order, self::TYPE);

        $isoCode = Language::getLanguage($cart->id_lang)['iso_code'];
        $transactionParams['lang'] = in_array($isoCode, ['pl', 'en']) ? $isoCode : 'en';

        $blikCode = (string) Blik::normalizeCode(Tools::getValue('blikCode'));
        $transaction = $this->createBlikZero($transactionParams, $blikCode, $customer->isGuest() ? null : $cart);
        $transactionId = $transaction['transactionId'];

        $this->cancelTransaction($oldTransaction);
        $this->updateTransactionInDb($transaction, $order->id, $oldTransactionId, self::TYPE);

        // the browser polls blik0Status
        $this->ajaxRender(
            json_encode(
                [
                    'result' => 'success' == $transaction['result'] ? Blik::STATUS_PENDING : 'error',
                    'transactionId' => $transactionId,
                ]
            )
        );
    }

    /**
     * Process of saving the transaction
     *
     * @throws Exception
     */
    public function createTransactionInDb($transaction, $orderId, bool $redirect = true): void
    {
        if (isset($transaction['transactionId'])) {
            /** @var TransactionService $transactionService */
            $transactionService = $this->module->getService('tpay.service.transaction');
            $transactionService->transactionProcess(
                $transaction,
                self::TYPE,
                (int) $orderId,
                $redirect
            );
        }
    }

    /**
     * Process of saving the transaction
     *
     * @throws Exception
     */
    public function updateTransactionInDb($transaction, $orderId, $oldTransactionId, $paymentType): void
    {
        if (isset($transaction['transactionId'])) {
            /** @var TransactionService $transactionService */
            $transactionService = $this->module->getService('tpay.service.transaction');
            $transactionService->updateTransaction($transaction, $oldTransactionId, $paymentType, $orderId);
        }
    }

    /**
     * Get customer data
     *
     * @throws Exception
     */
    public function getCustomerData($address, $customer, $context, $order, $type): array
    {
        $customerData = new CustomerData($address, $customer, $context, $order);

        if (self::TYPE === $type) {
            $customerData->createBlikCallbacks(self::TYPE);
        } else {
            $customerData->createCallbacks($order, BasicPaymentHandler::TYPE);
        }

        $customerData->createDescription();

        return $customerData->getData();
    }

    /**
     * Exactly 6 digits.
     *
     * @param mixed $blikCode
     *
     * @return false|string
     */
    public function validateBlikCode($blikCode)
    {
        $code = Blik::normalizeCode($blikCode);

        return null === $code ? false : $code;
    }

    private function currentCartValidate($cart): bool
    {
        return 0 === $cart->id_customer || 0 === $cart->id_address_delivery || 0 === $cart->id_address_invoice;
    }

    /**
     * Validate order
     */
    private function blikValidateOrder($cartId, $orderTotal, $customer): void
    {
        $this->module->validateOrder(
            (int) $cartId,
            (int) Helper::getMultistoreConfigurationValue('TPAY_PENDING'),
            $orderTotal,
            $this->module->displayName,
            null,
            [],
            (int) $this->context->currency->id,
            !$customer->isGuest(),
            $customer->secure_key
        );
    }

    /**
     * @throws Exception
     */
    private function getOrderTotal($cart): float
    {
        $surcharge = new SurchargeService($this->context->cart);
        $orderTotal = $cart->getOrderTotal();
        $surchargeTotal = $surcharge->getSurchargeValue($orderTotal);

        return (float) $orderTotal + $surchargeTotal;
    }

    private function createOrder($cart, $customer)
    {
        $order = new Order(Order::getIdByCartId($cart->id));
        if (!$order->id) {
            if (Validate::isLoadedObject($cart) && !$cart->OrderExists()) {
                $this->blikValidateOrder($cart->id, $this->getOrderTotal($cart), $customer);
                $order = new Order($this->module->currentOrder);
            }
        }

        return $order;
    }

    /**
     * @throws Exception
     */
    private function getBlikAlias($cart, $blikCode = '')
    {
        // Use new blik token
        $userAlias = 'user_' . $cart->id_customer . '_' . Helper::generateRandomString(5);

        // Use alias
        if (empty($blikCode)) {
            /** @var BlikRepository $blikRepository */
            $blikRepository = $this->module->getService('tpay.repository.blik');
            $userAlias = $blikRepository->getBlikAliasIdByUserId($cart->id_customer);
        }

        return $userAlias;
    }

    private function createBlikZero(array $data, string $blikCode = '', $cart = null): array
    {
        $transaction = $this->module->api->transactions()->createTransactionWithInstantRedirection($data);
        $transactionId = $transaction['transactionId'];

        return $this->blik($transactionId, $blikCode, $cart);
    }

    private function blik(string $transactionId, string $blikCode, $cart = null): array
    {
        $additional_payment_data = [
            'channelId' => 64,
            'method' => 'pay_by_link',
            'blikPaymentData' => [
                'type' => 0,
            ],
        ];

        if ($cart) {
            $additional_payment_data['blikPaymentData']['aliases'] = [
                'value' => $this->getBlikAlias($cart, $blikCode),
                'type' => 'UID',
                'label' => Cfg::get('PS_SHOP_NAME'),
            ];

            if (!empty($blikCode)) {
                $additional_payment_data['blikPaymentData']['blikToken'] = $this->validateBlikCode($blikCode);
            }
        } else {
            $additional_payment_data['blikPaymentData']['blikToken'] = $blikCode;
        }

        return $this->module->api->transactions()->createInstantPaymentByTransactionId($additional_payment_data, $transactionId);
    }

    private function payByTransfer($address, $customer, $context, $cart, $order, array $oldTransaction)
    {
        $oldTransactionId = (string) $oldTransaction['transaction_id'];
        // amount = total of all orders of the cart (set by CustomerData); no new transaction for a paid group
        $group = OrderGroup::load($order);

        if ($group['paid_grosze'] >= $group['total_grosze']) {
            $this->rejectRequest();
        }

        $transactionParams = $this->getCustomerData($address, $customer, $context, $order, 'transfer');
        $isoCode = Language::getLanguage($cart->id_lang)['iso_code'];
        $transactionParams['lang'] = in_array($isoCode, ['pl', 'en']) ? $isoCode : 'en';

        if (empty($transactionParams['payer']['name']) || ' ' == $transactionParams['payer']['name']) {
            $transactionParams['payer']['name'] = sprintf(
                '%s %s',
                $customer->firstname,
                $customer->lastname
            );
        }

        if (empty($transactionParams['payer']['email'])) {
            $transactionParams['payer']['email'] = $customer->email;
        }

        $transaction = $this->module->api->transactions()->createTransaction($transactionParams);

        if (!isset($transaction['transactionPaymentUrl'])) {
            $this->ajaxRender(
                json_encode(
                    [
                        'status' => 'error',
                    ]
                )
            );

            // do not cancel the previous transaction when no replacement was created
            return;
        }

        $this->cancelTransaction($oldTransaction);
        $this->updateTransactionInDb($transaction, $order->id, $oldTransactionId, 'transfer');

        $this->ajaxRender(
            json_encode(
                [
                    'status' => 'correct',
                    'payment_url' => $transaction['transactionPaymentUrl'],
                ]
            )
        );
    }

    /**
     * Previous transaction to replace (BLIK retry / transfer fallback), or null when the id format, the order,
     * the cart, the caller or the stored transaction does not match.
     *
     * @param mixed $transactionId
     */
    private function getAuthorizedTransaction(Order $order, Cart $cart, $transactionId): ?array
    {
        if (!TransactionId::isValid($transactionId)) {
            return null;
        }

        if (!Validate::isLoadedObject($order) || !Validate::isLoadedObject($cart) || (int) $order->id_cart !== (int) $cart->id) {
            return null;
        }

        if (!OrderAccess::canAccessOrder(
            $order,
            $this->context,
            $this->module->name,
            OrderAccess::PURPOSE_BLIK_RETRY,
            Tools::getValue(OrderAccess::SIGNATURE_PARAM, null)
        )) {
            return null;
        }

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $transaction = $transactionRepository->getTransactionByTransactionId($transactionId);

        if (!is_array($transaction) || (int) $transaction['order_id'] !== (int) $order->id
            || (string) $transaction['transaction_id'] !== $transactionId
        ) {
            return null;
        }

        return $transaction;
    }

    /**
     * The cart of the current session; a cartId sent by the browser must match it.
     */
    private function getSessionCart(): ?Cart
    {
        $cart = $this->context->cart;
        $requestedCartId = Tools::getValue('cartId', '');

        if (!$cart instanceof Cart || !Validate::isLoadedObject($cart)) {
            return null;
        }

        if ('' !== $requestedCartId && (string) (int) $cart->id !== (string) $requestedCartId) {
            return null;
        }

        $sessionCustomerId = OrderAccess::getSessionCustomerId($this->context);

        if ($sessionCustomerId <= 0 || $sessionCustomerId !== (int) $cart->id_customer) {
            return null;
        }

        return $cart;
    }

    /**
     * Order linked in the shop database with the given transaction (empty Order when unknown).
     *
     * @param mixed $transactionId
     */
    private function getOrderOfTransaction($transactionId): Order
    {
        if (!TransactionId::isValid($transactionId)) {
            return new Order();
        }

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $transaction = $transactionRepository->getTransactionByTransactionId($transactionId);

        return new Order(is_array($transaction) ? (int) $transaction['order_id'] : 0);
    }

    private function isRequestConfirmed(string $action): bool
    {
        if ('createTransaction' === $action) {
            return RequestGuard::isTokenValid(Tools::getToken(false), Tools::getValue(RequestGuard::TOKEN_FIELD, null));
        }

        if (in_array($action, ['payBlikTransaction', 'payByTransfer'], true)) {
            if (RequestGuard::isTokenValid(Tools::getToken(false), Tools::getValue(RequestGuard::TOKEN_FIELD, null))) {
                return true;
            }

            $order = 'payByTransfer' === $action
                ? new Order((int) Tools::getValue('orderIdForTransfer'))
                : $this->getOrderOfTransaction(Tools::getValue('transactionId'));

            return Validate::isLoadedObject($order) && OrderAccess::verifySignature(
                OrderAccess::PURPOSE_BLIK_RETRY,
                (int) $order->id,
                (int) $order->id_cart,
                Tools::getValue(OrderAccess::SIGNATURE_PARAM, null)
            );
        }

        return true;
    }

    private function rejectRequest(): void
    {
        header('HTTP/1.1 400 Bad Request', true, 400);
        echo json_encode(
            [
                'status' => 'error',
                'result' => 'error',
            ]
        );
        exit;
    }

    /**
     * Cancels the previous (still pending) transaction of the order in Tpay.
     */
    private function cancelTransaction(array $transaction): void
    {
        if ('pending' !== ($transaction['status'] ?? '')) {
            return;
        }

        try {
            $this->module->api->transactions()->cancelTransaction((string) $transaction['transaction_id']);
        } catch (TpayException $e) {
            PrestaShopLogger::addLog('Tpay: unable to cancel transaction: ' . $e->getMessage(), 3);
        }
    }
}
