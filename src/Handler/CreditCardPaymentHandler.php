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

use Tpay\Config\Config;
use Tpay\Exception\PaymentException;
use Tpay\Exception\TransactionException;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;
use Tpay\Repository\CreditCardsRepository;
use Tpay\Service\CardService;
use Tpay\Service\TransactionService;
use Tpay\Util\CardFingerprint;
use Tpay\Util\CardVendor;
use Tpay\Util\Helper;
use Tpay\Util\NotificationResponse;
use Tpay\Util\OrderAccess;

class CreditCardPaymentHandler implements PaymentMethodHandler
{
    public const TYPE = 'cards';

    /** @var CreditCardsRepository */
    private $cardRepository;

    /** @var CardService */
    private $cardService;
    private $clientData;

    /** @var \Tpay */
    private $module;

    /** @var \Order */
    private $order;

    /** @var \Customer */
    private $customer;

    /** @var \Context */
    private $context;

    /** @var array */
    private $data = [];

    public function getName(): string
    {
        return self::TYPE;
    }

    /**
     * @throws TransactionException
     * @throws PaymentException
     */
    public function createPayment(\Tpay $module, \Order $order, \Customer $customer, \Context $context, array $clientData, array $data)
    {
        $this->module = $module;
        $this->order = $order;
        $this->customer = $customer;
        $this->clientData = $clientData;
        $this->context = $context;
        $this->data = $data;

        $savedId = $data['savedId'] ?? null;
        /** @var CreditCardsRepository $cardRepository */
        $cardRepository = $module->getService('tpay.repository.credit_card');
        $this->cardRepository = $cardRepository;
        /** @var CardService $cardService */
        $cardService = $module->getService('tpay.service.card_service');
        $this->cardService = $cardService;
        $this->updateLang($data);

        if (!empty($savedId)) {
            $this->processSavedCardPayment($savedId);

            return;
        }

        $this->processPaymentNewCard();
    }

    /**
     * Process of saving the transaction
     *
     * @throws \Exception
     */
    public function initTransactionProcess($transaction, $orderId): void
    {
        if (isset($transaction['transactionId'])) {
            /** @var TransactionService $transactionService */
            $transactionService = $this->module->getService('tpay.service.transaction');
            $transactionService->transactionProcess(
                $transaction,
                self::TYPE,
                (int) $orderId,
                false
            );
        }
    }

    protected function updateLang(array $data): void
    {
        $isoLang = isset($data['isolang']) && is_string($data['isolang']) ? $data['isolang'] : 'en';
        $this->clientData['lang'] = in_array($isoLang, ['pl', 'en'], true) ? $isoLang : 'en';
    }

    /**
     * Check is saved card not empty
     *
     * @throws TransactionException
     */
    private function processSavedCardPayment($savedCardId): void
    {
        $transaction = $this->createTransaction();
        $savedCard = $this->cardService->transactionSavedCard($savedCardId, $this->customer->id);

        if (empty($savedCard)) {
            \PrestaShopLogger::addLog('Unauthorized payment try (empty token)', 3);
            \Tools::redirect($transaction['transactionPaymentUrl']);
        }

        $this->payBySavedCard($savedCard, $transaction);
    }

    /**
     * Create new card
     *
     * @throws PaymentException|TransactionException
     * @throws \Exception
     */
    private function processPaymentNewCard(): void
    {
        $transaction = $this->createTransaction();

        if (isset($transaction['transactionId'])) {
            $redirectType = (string) ($this->data['redirect_type'] ?? $_POST['redirect_type'] ?? '');
            $isRedirectMode = 'redirect' === $redirectType
                || !(bool) Helper::getMultistoreConfigurationValue('TPAY_CARD_WIDGET')
                || '' === trim((string) Helper::getMultistoreConfigurationValue('TPAY_CARD_RSA'));
            if ($isRedirectMode && isset($transaction['transactionPaymentUrl'])) {
                \Tools::redirect($transaction['transactionPaymentUrl']);
            }

            // Try to sale with provided card data
            $response = $this->makeCardPayment($transaction);

            if (isset($response['result']) && 'failure' === $response['result'] && isset($response['transactionPaymentUrl'])) {
                \Tools::redirect($response['transactionPaymentUrl']);
            }

            if (isset($response['status']) && 'correct' === $response['status']) {
                \Tools::redirect(
                    $this->context->link->getModuleLink(
                        'tpay',
                        'confirmation',
                        ['type' => Config::TPAY_PAYMENT_CARDS]
                        + OrderAccess::signedReturnParams((int) $this->order->id, (int) $this->order->id_cart)
                    )
                );
            }

            if (isset($response['transactionPaymentUrl'])) {
                \Tools::redirect($response['transactionPaymentUrl']);
            }
        }
        \PrestaShopLogger::addLog(
            'Unable to create new card payment. Response: ' . NotificationResponse::sanitizeForLog((string) json_encode(SensitiveDataMasker::maskData($transaction))),
            3
        );
        \Tools::redirect(
            $this->context->link->getModuleLink(
                'tpay',
                'ordererror',
                ['type' => Config::TPAY_PAYMENT_CARDS]
                + OrderAccess::signedReturnParams((int) $this->order->id, (int) $this->order->id_cart)
            )
        );
    }

    private function payBySavedCard($cardToken, $transaction): void
    {
        $request = [
            'groupId' => Config::CARD_GROUP_ID,
            'cardPaymentData' => [
                'token' => $cardToken,
            ],
            'method' => 'sale',
        ];

        $result = $this->module->api->transactions()->createPaymentByTransactionId(
            $request,
            $transaction['transactionId']
        );

        if (isset($result['result'], $result['status']) && 'correct' === $result['status']) {
            \Tools::redirect(
                $this->context->link->getModuleLink(
                    'tpay',
                    'confirmation',
                    ['type' => Config::TPAY_PAYMENT_CARDS]
                    + OrderAccess::signedReturnParams((int) $this->order->id, (int) $this->order->id_cart)
                )
            );
        }

        $redirectUrl = $result['transactionPaymentUrl'] ?? $transaction['transactionPaymentUrl'] ?? '';
        if (is_string($redirectUrl) && '' !== $redirectUrl) {
            \Tools::redirect($redirectUrl);
        }

        \PrestaShopLogger::addLog(
            'Unable to process saved card payment. Response: ' . NotificationResponse::sanitizeForLog((string) json_encode(SensitiveDataMasker::maskData($result))),
            3
        );
        \Tools::redirect(
            $this->context->link->getModuleLink(
                'tpay',
                'ordererror',
                ['type' => Config::TPAY_PAYMENT_CARDS]
                + OrderAccess::signedReturnParams((int) $this->order->id, (int) $this->order->id_cart)
            )
        );
    }

    /**
     * Create api transaction
     *
     * @throws TransactionException
     */
    private function createTransaction()
    {
        $this->clientData['pay']['groupId'] = Config::CARD_GROUP_ID;
        $this->clientData['pay']['method'] = 'sale';

        $result = $this->module->api->transactions()->createTransaction(
            $this->clientData
        );

        if (!isset($result['transactionId'])) {
            throw TransactionException::unableToCreateTransaction($result);
        }

        // saved before the card is charged: a payment without 3DS can be notified before the redirect,
        // the notification must find the row (with TPAY_CRC_FORM = md5_all it cannot be recovered from the crc)
        $this->initTransactionProcess($result, $this->order->id);

        return $result;
    }

    /**
     * @throws \Exception
     */
    private function makeCardPayment($transaction)
    {
        // encrypted card data (base64), FILTER_SANITIZE_STRING is deprecated since PHP 8.1
        $cardDataInput = isset($_POST['carddata']) && is_string($_POST['carddata']) ? $_POST['carddata'] : null;
        // saved only on the customer's consent; identifier: see CardFingerprint
        $saveCard = 'on' === ($_POST['card_save'] ?? null);

        if ($saveCard) {
            // known vendors (otherwise "unknown") and exactly 4 digits
            $cardVendor = CardVendor::normalize($_POST['card_vendor'] ?? null);
            $cardShortCode = (string) CardVendor::normalizeShortCode($_POST['card_short_code'] ?? null);
            $crc = $this->clientData['hiddenDescription'];

            if ($cardVendor && $cardShortCode && $crc) {
                $cardHash = CardFingerprint::forShop((int) $this->customer->id, $cardVendor, $cardShortCode);

                //  check if exists card
                if ($this->cardRepository->getCreditCardByCardHashAndCrc($cardHash, $crc)) {
                    $this->cardService->updateUserCardDetails(
                        $cardHash,
                        $crc
                    );
                } else {
                    $this->cardService->saveUserCardDetails(
                        $cardVendor,
                        $cardShortCode,
                        $cardHash,
                        $this->customer->id,
                        $crc
                    );
                }
            }
        }

        $request = [
            'groupId' => Config::CARD_GROUP_ID,
            'cardPaymentData' => [
                'card' => $cardDataInput,
                'save' => $saveCard,
            ],
            'method' => 'sale',
        ];

        return $this->module->api->transactions()->createPaymentByTransactionId(
            $request,
            $transaction['transactionId']
        );
    }
}
