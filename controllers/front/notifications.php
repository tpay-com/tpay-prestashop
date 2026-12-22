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

use Tpay\Exception\NotificationHandlingException;
use Tpay\Handler\OrderStatusHandler;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasExpired;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasRegister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUnregister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUpdated;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\Repository\BlikRepository;
use Tpay\Repository\CreditCardsRepository;
use Tpay\Repository\TransactionsRepository;
use Tpay\Util\BlikAlias;
use Tpay\Util\Helper;
use Tpay\Util\JwsRootCa;
use Tpay\Util\MerchantId;
use Tpay\Util\NotificationResponse;
use Tpay\Util\NotificationShop;
use Tpay\Util\OrderGroup;
use Tpay\Util\PaymentNotificationValidator;
use Tpay\Util\PsrCache;
use Tpay\Util\SdkTransport;
use Tpay\Util\SecretFields;
use Tpay\Util\TransactionStatus;

/**
 * @property Tpay $module
 */
class TpayNotificationsModuleFrontController extends ModuleFrontController
{
    /** @var OrderStatusHandler */
    private $statusHandler;

    public function initContent()
    {
        // plain text response
        foreach (NotificationResponse::headers() as $header) {
            header($header, true);
        }

        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            $this->badRequestResponse();
        }

        try {
            /** @var OrderStatusHandler $statusHandler */
            $statusHandler = $this->module->getService('tpay.handler.order_status_handler');
            $this->statusHandler = $statusHandler;

            // multistore: use the configuration of the shop of the paid order
            $this->useShopOfNotifiedOrder();

            // TPAY_GLOBAL_SETTINGS: the same configuration source as the payment that is notified
            $isProduction = true !== (bool) Helper::getMultistoreConfigurationValue('TPAY_SANDBOX');

            // without TPAY_MERCHANT_ID the SDK rejects BLIK alias notifications;
            // TPAY_JWS_ROOT_CA_FILE (PHP constant) replaces the downloaded Tpay CA, an unusable file is an error
            $notificationHandler = new JWSVerifiedPaymentNotification(
                new CacheCertificateProvider(
                    new Tpay\OpenApi\Utilities\Cache(null, new PsrCache()),
                    JwsRootCa::fromDeployConfiguration(),
                    SdkTransport::create()
                ),
                SecretFields::decodeMerchantSecret(Helper::getMultistoreConfigurationValue('TPAY_MERCHANT_SECRET')),
                $isProduction,
                null,
                MerchantId::fromConfiguration()
            );

            $notification = $notificationHandler->getNotification();

            $this->handleNotification($notification);

            echo NotificationResponse::BODY_OK;
        } catch (TpayException $e) {
            PrestaShopLogger::addLog('Tpay notification rejected: ' . NotificationResponse::sanitizeForLog($e->getMessage()), 3);
            echo NotificationResponse::BODY_INVALID;
            $this->badRequestResponse();
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('Tpay notification error: ' . NotificationResponse::sanitizeForLog($e->getMessage()), 3);
            echo NotificationResponse::BODY_INTERNAL_ERROR;
            $this->badRequestResponse();
        }

        exit;
    }

    /**
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function addTestModeNoteToOrder(Order $order): void
    {
        $id_customer_thread = CustomerThread::getIdCustomerThreadByEmailAndIdOrder($order->getCustomer()->email, $order->id);
        if (!$id_customer_thread) {
            $customer_thread = new CustomerThread();
            $customer_thread->id_contact = 0;
            $customer_thread->id_customer = (int) $order->id_customer;
            $customer_thread->id_shop = (int) $this->context->shop->id;
            $customer_thread->id_order = (int) $order->id;
            $customer_thread->id_lang = (int) $this->context->language->id;
            $customer_thread->email = $order->getCustomer()->email;
            $customer_thread->status = 'open';
            $customer_thread->token = Tools::passwdGen(12);
            $customer_thread->add();
        } else {
            $customer_thread = new CustomerThread((int) $id_customer_thread);
        }

        $customer_message = new CustomerMessage();
        $customer_message->id_customer_thread = $customer_thread->id;
        $customer_message->message = 'Odebrano potwierdzenie płatności Tpay w trybie testowym - środki nie zostały pobrane od klienta';
        $customer_message->id_employee = 0;
        $customer_message->private = true;
        $customer_message->add();
    }

    private function handleNotification($notification): void
    {
        switch (true) {
            case $notification instanceof BasicPayment:
                $this->handleBasicPayment($notification);
                break;
            case $notification instanceof BlikAliasRegister:
                $this->handleBlikRegister($notification);
                break;
            case $notification instanceof BlikAliasUnregister:
            case $notification instanceof BlikAliasExpired:
                $this->handleBlikUnregister($notification);
                break;
            case $notification instanceof BlikAliasUpdated:
                // nothing to update: the module keeps only the alias value
                break;
            default:
                throw new TpayException('Unsupported notification type: ' . get_class($notification));
        }
    }

    private function handleBlikRegister(BlikAliasRegister $notification): void
    {
        $aliasValue = (string) $notification->value->getValue();
        $customer = $this->getCustomerOfBlikAlias($aliasValue);

        if (null === $customer) {
            return;
        }

        if (BlikAlias::isExpired($notification->expirationDate ? $notification->expirationDate->getValue() : null)) {
            PrestaShopLogger::addLog('Tpay: pominieto ALIAS_REGISTER aliasu po terminie waznosci', 2);

            return;
        }

        /** @var BlikRepository $blikRepository */
        $blikRepository = $this->module->getService('tpay.repository.blik');
        $blikRepository->saveBlikAlias((int) $customer->id, $aliasValue);
    }

    /**
     * @param BlikAliasExpired|BlikAliasUnregister $notification
     */
    private function handleBlikUnregister($notification): void
    {
        $aliasValue = (string) $notification->value->getValue();
        $customer = $this->getCustomerOfBlikAlias($aliasValue);

        if (null === $customer) {
            return;
        }

        /** @var BlikRepository $blikRepository */
        $blikRepository = $this->module->getService('tpay.repository.blik');
        $blikRepository->removeBlikAlias((int) $customer->id, $aliasValue);
    }

    /**
     * Customer of an alias of the module from the shop of the context; null (notification acknowledged, nothing
     * saved) for an alias in another format, e.g. of another integration of the same Tpay account.
     */
    private function getCustomerOfBlikAlias(string $aliasValue): ?Customer
    {
        $customerId = BlikAlias::customerId($aliasValue);
        $customer = null === $customerId ? null : new Customer($customerId);

        if (null === $customer || !Validate::isLoadedObject($customer)
            || !NotificationShop::isSameShop((int) $customer->id_shop, (int) $this->context->shop->id)
        ) {
            PrestaShopLogger::addLog('Tpay: pominieto powiadomienie aliasu BLIK: alias spoza modulu lub klient innego sklepu', 2);

            return null;
        }

        return $customer;
    }

    private function handleBasicPayment($notification): void
    {
        /** @var BasicPayment $notification */
        if ($notification->isTestNotification()) {
            PrestaShopLogger::addLog(
                // only the transaction id, sanitized (no dump of the whole notification)
                'Odebrano testowe powiadomienie Tpay: ' . NotificationResponse::sanitizeForLog((string) $notification->tr_id->getValue())
            );

            return;
        }

        $trStatus = $notification->tr_status->getValue();
        $trError = $notification->tr_error->getValue();
        $trCrc = $notification->tr_crc->getValue();
        $trId = $notification->tr_id->getValue();

        // Tpay no longer supports overpayments / underpayments: any reported payment error is rejected (HTTP 400),
        // the order state is not changed.
        if (!PaymentNotificationValidator::isNoError($trError)) {
            PrestaShopLogger::addLog(
                NotificationResponse::sanitizeForLog(
                    sprintf('Tpay: odrzucono powiadomienie %s (CRC %s): tr_error=%s', $trId, $trCrc, var_export($trError, true))
                ),
                3
            );

            throw new TpayException('Payment error reported in notification');
        }

        if (!in_array($trStatus, ['TRUE', 'CHARGEBACK'], true)) {
            return;
        }

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $transaction = $transactionRepository->getTransactionByCrc($trCrc);

        if ($transaction) {
            $order = new Order((int) $transaction['order_id']);
        } elseif ('TRUE' === $trStatus) {
            // recovery of a missing transaction row: the order is validated BEFORE anything is written
            $order = new Order($this->getOrderIdFromCrc((string) $trCrc));
        } else {
            throw new NotificationHandlingException('Transaction not found for CRC: ' . $trCrc);
        }

        if (!Validate::isLoadedObject($order) || $order->module !== $this->module->name) {
            PrestaShopLogger::addLog(
                NotificationResponse::sanitizeForLog(
                    sprintf('Tpay: odrzucono powiadomienie %s (CRC %s): brak zamowienia Tpay', $trId, $trCrc)
                ),
                3
            );

            throw new TpayException('Order not found');
        }

        // the order must belong to the shop of the context
        if (!NotificationShop::isSameShop((int) $order->id_shop, (int) $this->context->shop->id)) {
            PrestaShopLogger::addLog(
                NotificationResponse::sanitizeForLog(
                    sprintf(
                        'Tpay: odrzucono powiadomienie %s (CRC %s): zamowienie sklepu %d, powiadomienie sklepu %d',
                        $trId,
                        $trCrc,
                        (int) $order->id_shop,
                        (int) $this->context->shop->id
                    )
                ),
                3
            );

            throw new TpayException('Order not found');
        }

        $this->validatePaymentAgainstOrder($order, $notification);

        if (!$transaction) {
            $transaction = $this->forceSaveTransaction(
                $transactionRepository,
                $notification->getNotificationAssociative(),
                (int) $order->id
            );
        }

        if (1 === $notification->test_mode->getValue()) {
            PrestaShopLogger::addLog(
                NotificationResponse::sanitizeForLog(
                    sprintf(
                        'Powiadomienie Tpay dla zamówienia w trybie testowym %d (%s)',
                        (int) $order->id,
                        $trId
                    )
                ),
                1
            );

            $this->addTestModeNoteToOrder($order);

            return;
        }

        $this->transactionStatusUpdate(
            $transactionRepository,
            $transaction,
            $trStatus
        );

        if ($notification->card_token && $notification->card_token->getValue()) {
            /** @var CreditCardsRepository $cardsRepository */
            $cardsRepository = $this->module->getService('tpay.repository.credit_card');
            $hasToken = (bool) $cardsRepository->getCreditCardTokenByCardCrc($trCrc);

            if (!$hasToken) {
                $cardsRepository->updateToken(
                    $trCrc,
                    $notification->card_token->getValue()
                );
            }
        }
    }

    private function transactionStatusUpdate(TransactionsRepository $transactionRepository, array $transaction, string $status): void
    {
        $transition = TransactionStatus::transitionFor($status);

        if (null === $transition) {
            return;
        }

        $crc = (string) $transaction['crc'];
        $currentStatus = (string) ($transaction['status'] ?? '');

        // atomic transition: a repeated (or concurrent) notification is processed once
        if (!$transactionRepository->claimTransition($crc, $transition['to'], $transition['from'])) {
            return;
        }

        try {
            $order = new Order((int) $transaction['order_id']);

            if (TransactionStatus::confirmsPayment($status)) {
                // only a payment books the payment and sets the paid status
                $this->statusHandler->setOrdersAsConfirmed($order, (string) $transaction['transaction_id']);

                return;
            }

            // CHARGEBACK: all orders of the group, as the payment
            $this->statusHandler->setOrdersAsRefunded($order);
        } catch (Throwable $exception) {
            // the notification is rejected and retried by Tpay, so the transition must be retried as well
            $revertTo = in_array($currentStatus, $transition['from'], true) ? $currentStatus : $transition['from'][count($transition['from']) - 1];
            $transactionRepository->revertStatusTransition($crc, $transition['to'], $revertTo);

            throw $exception;
        }
    }

    /**
     * Switches the context to the shop of the order named by tr_crc, or for a BLIK alias notification to the shop
     * of the customer of the alias (otherwise the shop of the request stays).
     */
    private function useShopOfNotifiedOrder(): void
    {
        $rawBody = (string) file_get_contents('php://input');
        $crc = NotificationShop::extractCrc($rawBody);

        if (null === $crc) {
            $this->useShopOfBlikAliasCustomer(NotificationShop::extractBlikAlias($rawBody));

            return;
        }

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->module->getService('tpay.repository.transaction');
        $transaction = $transactionRepository->getTransactionByCrc($crc);

        try {
            $orderId = is_array($transaction) ? (int) $transaction['order_id'] : $this->getOrderIdFromCrc($crc);
        } catch (NotificationHandlingException $e) {
            return;
        }

        $order = new Order($orderId);

        if (!Validate::isLoadedObject($order) || $order->module !== $this->module->name) {
            return;
        }

        $this->switchShop((int) $order->id_shop);
    }

    private function useShopOfBlikAliasCustomer(?string $aliasValue): void
    {
        $customerId = null === $aliasValue ? null : BlikAlias::customerId($aliasValue);

        if (null === $customerId) {
            return;
        }

        $customer = new Customer($customerId);

        if (Validate::isLoadedObject($customer)) {
            $this->switchShop((int) $customer->id_shop);
        }
    }

    private function switchShop(int $shopId): void
    {
        if ($shopId <= 0 || $shopId === (int) $this->context->shop->id) {
            return;
        }

        $shop = new Shop($shopId);

        if (!Validate::isLoadedObject($shop)) {
            return;
        }

        Shop::setContext(Shop::CONTEXT_SHOP, (int) $shop->id);
        $this->context->shop = $shop;
    }

    /**
     * @throws NotificationHandlingException
     */
    private function getOrderIdFromCrc(string $crc): int
    {
        $crcForm = Helper::getMultistoreConfigurationValue('TPAY_CRC_FORM');

        if ('order_id' === $crcForm) {
            return (int) $crc;
        }

        if ('order_id_and_rest' === $crcForm) {
            return (int) strstr($crc, '-', true);
        }

        throw new NotificationHandlingException('CRC mismatch and recovery disabled. CRC: ' . $crc);
    }

    /**
     * Saves the missing transaction row; called only after the order, currency and amount were validated.
     * The crc is unique: a row saved meanwhile by a concurrent request is kept and returned.
     *
     * @throws Exception
     */
    private function forceSaveTransaction(TransactionsRepository $transactionRepository, array $notificationData, int $orderId): array
    {
        $transactionRepository->insertTransactionIfMissing(
            $orderId,
            (string) $notificationData['tr_crc'],
            (string) $notificationData['tr_id'],
            'transfer'
        );

        $transaction = $transactionRepository->getTransactionByCrc($notificationData['tr_crc']);

        if (!is_array($transaction)) {
            throw new NotificationHandlingException('Transaction not saved for CRC: ' . $notificationData['tr_crc']);
        }

        return $transaction;
    }

    private function badRequestResponse(): void
    {
        header('HTTP/1.1 400 Bad Request', true, 400);
        exit;
    }

    /**
     * Exact match of currency and amounts (tr_amount and tr_paid, integer grosze) - fail-closed.
     * A notification without tr_currency is treated as PLN (the field is optional in the Tpay webhook).
     *
     * @throws TpayException
     */
    private function validatePaymentAgainstOrder(Order $order, BasicPayment $notification): void
    {
        // the transaction pays all orders created from the cart, so the amount is the total of the group
        try {
            $orderTotal = OrderGroup::load($order)['total'];
        } catch (UnexpectedValueException $e) {
            PrestaShopLogger::addLog('Tpay: ' . NotificationResponse::sanitizeForLog($e->getMessage()), 3);

            throw new TpayException('Order amount mismatch');
        }

        $orderCurrency = (string) (new Currency((int) $order->id_currency))->iso_code;
        $trAmount = $notification->tr_amount->getValue();
        $trPaid = $notification->tr_paid->getValue();
        $trCurrency = $notification->tr_currency ? $notification->tr_currency->getValue() : null;

        $reason = PaymentNotificationValidator::validate(
            $notification->tr_error->getValue(),
            $trAmount,
            $trPaid,
            $trCurrency,
            $orderTotal,
            $orderCurrency
        );

        if (null === $reason) {
            return;
        }

        PrestaShopLogger::addLog(
            NotificationResponse::sanitizeForLog(
                sprintf(
                    'Tpay: odrzucono powiadomienie %s dla zamowienia %d (%s): zamowienia %s=%s %s, tr_amount=%s, tr_paid=%s, tr_currency=%s',
                    (string) $notification->tr_id->getValue(),
                    (int) $order->id,
                    $reason,
                    (string) $order->reference,
                    $orderTotal,
                    $orderCurrency,
                    var_export($trAmount, true),
                    var_export($trPaid, true),
                    var_export($trCurrency, true)
                )
            ),
            3
        );

        if (in_array($reason, [PaymentNotificationValidator::ERROR_CURRENCY_MISSING, PaymentNotificationValidator::ERROR_CURRENCY_MISMATCH], true)) {
            throw new TpayException('Order currency mismatch');
        }

        throw new TpayException('Order amount mismatch');
    }
}
