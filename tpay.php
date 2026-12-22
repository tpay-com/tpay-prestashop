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

if (!defined('_PS_VERSION_')) {
    exit;
}

define('_TPAY_MARKETPLACE_RELEASE', false);

use Tpay\Config\Config;
use Tpay\Exception\BaseException;
use Tpay\Handler\InstallQueryHandler;
use Tpay\HookDispatcher;
use Tpay\Install\Install;
use Tpay\Install\Reset;
use Tpay\Install\Uninstall;
use Tpay\OpenApi\Api\TpayApi;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\Repository\TransactionsRepository;
use Tpay\Service\PaymentOptions\PaymentOptionsService;
use Tpay\States\FactoryState;
use Tpay\Util\Container;
use Tpay\Util\Helper;
use Tpay\Util\Logger\PsrLogger;
use Tpay\Util\NotificationResponse;
use Tpay\Util\OrderAccess;
use Tpay\Util\PsrCache;
use Tpay\Util\SdkTransport;

$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    exit('You should install the release package of the Tpay module or run composer install in the module directory');
}
require_once $autoloadPath;

/**
 * @property TpayApi|null $api
 */
class Tpay extends PaymentModule
{
    public const AUTH_TOKEN_CACHE_KEY = 'tpay_auth_token_%s';

    // an array, as in Module: PrestaShop counts getErrors() after an upgrade (null = TypeError on PHP 8, a warning on PHP 7)
    // phpcs:ignore
    public $_errors = [];

    /** @var string */
    public $name;

    /** @var string */
    public $tab;

    /** @var string */
    public $version;

    /** @var string */
    public $author;

    /** @var int */
    public $need_instance;

    /** @var array */
    public $ps_versions_compliancy;

    /** @var bool */
    public $bootstrap;

    /** @var bool */
    public $currencies;

    /** @var string */
    public $currencies_mode;

    /** @var int */
    public $is_eu_compatible;

    /** @var string */
    public $module_key;

    /** @var string */
    public $displayName;

    /** @var string */
    public $description;

    /** @var string */
    public $confirmUninstall;

    // phpcs:ignore
    public $_path;
    public $tabs = [
        [
            'class_name' => 'TpayConfiguration',
            'visible' => false,
            'name' => 'Tpay',
        ],
    ];

    /** @var HookDispatcher */
    private $hookDispatcher;

    private $api;

    /**
     * Basic module info.
     *
     * @throws Exception
     */
    public function __construct()
    {
        $this->name = 'tpay';
        $this->tab = 'payments_gateways';
        $this->version = '2.0.0';
        $this->author = 'Krajowy Integrator Płatności S.A.';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7',
            'max' => _PS_VERSION_,
        ];
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->is_eu_compatible = 1;
        $this->module_key = 'f2eb0ce26233d0b517ba41e81f2e62fe';
        parent::__construct();

        $this->displayName = $this->trans('Tpay', [], 'Modules.Tpay.Admin');
        $this->description = $this->trans('Accepting online payments', [], 'Modules.Tpay.Admin');
        $this->confirmUninstall = $this->trans('Delete this module?', [], 'Modules.Tpay.Admin');
        $this->hookDispatcher = new HookDispatcher($this);
    }

    /** Boot API when it's needed */
    public function __get($name)
    {
        if ('api' === $name) {
            if (null === $this->api) {
                $this->initAPI();
            }

            return $this->api;
        }
    }

    /** Dispatch hooks */
    public function __call(string $methodName, array $arguments = [])
    {
        return $this->getHookDispatcher()->dispatch(
            $methodName,
            !empty($arguments[0]) ? $arguments[0] : []
        );
    }

    public function hookPaymentOptions(array $params)
    {
        return $this->getHookDispatcher()->dispatch('hookPaymentOptions', $params);
    }

    public function api()
    {
        if (null === $this->api) {
            $this->initAPI();
        }

        return $this->api;
    }

    public function authorization(): bool
    {
        try {
            $api = $this->api();
            if (null === $api) {
                return false;
            }
            $api->authorization();

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function buildInfo(): string
    {
        return sprintf(
            'prestashop:%s|tpay-prestashop:%s|tpay-openapi-php:%s|PHP:%s',
            $this->getPrestaVersion(),
            $this->version,
            $this->getPackageVersion(),
            phpversion()
        );
    }

    /**
     * @return false|object|null
     *
     * @throws Exception
     */
    public function getService(string $serviceName)
    {
        return Container::getInstance()->get($serviceName);
    }

    public function getPath(): string
    {
        return $this->_path;
    }

    /**
     * Module installation.
     *
     * @throws Exception
     * @throws BaseException
     */
    public function install(): bool
    {
        if (version_compare(phpversion(), '7.1', '<')) {
            $this->_errors[] = $this->trans(
                sprintf(
                    'Your PHP version is too old, please upgrade to a newer version. Your version is %s,'
                    . ' library requires %s',
                    phpversion(),
                    '7.1'
                ),
                [],
                'Modules.Tpay.Admin'
            );
        }

        if (!parent::install() || false === (new Install(
            $this, new InstallQueryHandler(), $this->getContext()
        ))->install()) {
            $this->_errors[] = $this->trans('Installation error', [], 'Modules.Tpay.Admin');
        }

        if (!$this->addOrderStates()) {
            $this->_errors[] = $this->trans('Error adding order statuses', [], 'Modules.Tpay.Admin');
        }

        if (!empty($this->_errors)) {
            return false;
        }

        $this->registerHook('displayInvoiceLegalFreeText');
        $this->registerHook('actionEmailAddAfterContent');
        $this->registerHook('actionValidateOrder');
        $this->registerHook('displayAdminOrder');
        $this->registerHook('displayOrderConfirmation');
        $this->registerHook('displayPDFInvoice');
        $this->registerHook('displayAdminOrderMainBottom');
        $this->registerHook('displayOrderDetail');
        $this->registerHook('displayProductAdditionalInfo');
        $this->registerHook('displayShoppingCart');
        $this->registerHook('displayCheckoutSummaryTop');

        $this->registerHook($this->getHookDispatcher()->getAvailableHooks());

        return true;
    }

    /**
     * Module uninstall.
     *
     * @throws PrestaShopException
     * @throws BaseException
     */
    public function uninstall(): bool
    {
        if (!parent::uninstall() || false === (new Uninstall($this, new InstallQueryHandler()))->uninstallDb()) {
            $this->_errors[] = $this->trans('Installation error', [], 'Modules.Tpay.Admin');
        }

        return !(!empty($this->_errors));
    }

    public function reset()
    {
        if (false === (new Reset())->resetDb()) {
            $this->_errors[] = $this->trans('Reset module error', [], 'Modules.Tpay.Admin');

            return false;
        }

        return true;
    }

    public function disable($force_all = false)
    {
        if (isset($_SERVER['PATH_INFO']) && false !== strpos($_SERVER['PATH_INFO'], 'reset/tpay')) {
            return $this->reset();
        }

        return parent::disable($force_all);
    }

    /** Module hooks */
    public function getHookDispatcher(): HookDispatcher
    {
        return $this->hookDispatcher;
    }

    /** Return current context */
    public function getContext(): Context
    {
        return $this->context;
    }

    /**
     * Clears only the cache entries of the module: the cache directory is shared with PrestaShop and the SDK
     * (JWS certificates, OAuth token), erasing it would also reset the SDK certificate state.
     */
    public function clearCache(): void
    {
        PaymentOptionsService::clearChannelsCache();
    }

    /** Admin config settings check an render form. */
    public function getContent(): void
    {
        Tools::redirectAdmin($this->getContext()->link->getAdminLink('TpayConfiguration'));
    }

    public function checkCurrency($cart): bool
    {
        $currency_order = new Currency($cart->id_currency);

        return (bool) ('PLN' == $currency_order->iso_code);
    }

    public function fetch($templatePath, $cache_id = null, $compile_id = null)
    {
        global $smarty;
        $isOldPresta = false;

        // @phpstan-ignore-next-line
        if (version_compare(_PS_VERSION_, '1.7.6.0', '<')) {
            $isOldPresta = true;
            if (false === ($smarty->registered_resources['module'] instanceof Tpay\Util\LegacySmartyResourceModule)) {
                $module_resources = ['theme' => _PS_THEME_DIR_ . 'modules/'];

                // @phpstan-ignore-next-line
                if (_PS_PARENT_THEME_DIR_) {
                    $module_resources['parent'] = _PS_PARENT_THEME_DIR_ . 'modules/';
                }

                $module_resources['modules'] = _PS_MODULE_DIR_;
                $smarty->registerResource(
                    'module',
                    new Tpay\Util\LegacySmartyResourceModule(
                        $module_resources,
                        $smarty->registered_resources['module']->isAdmin
                    )
                );
            }
        }

        $smarty->assign('tpay_is_old_presta', $isOldPresta);

        return parent::fetch($templatePath, $cache_id, $compile_id);
    }

    public function hookDisplayProductAdditionalInfo($params): string
    {
        $output = (string) $this->getHookDispatcher()->dispatch('displayProductAdditionalInfo', is_array($params) ? $params : []);

        if (Helper::getMultistoreConfigurationValue('TPAY_PEKAO_INSTALLMENTS_ACTIVE')
            && Helper::getMultistoreConfigurationValue('TPAY_PEKAO_INSTALLMENTS_PRODUCT_PAGE')
        ) {
            $this->getContext()->smarty->assign([
                'installmentText' => $this->trans('Calculate installment!', [], 'Modules.Tpay.Admin'),
                'merchantId' => Helper::getMultistoreConfigurationValue('TPAY_MERCHANT_ID'),
                'minAmount' => Config::PEKAO_INSTALLMENT_MIN,
                'maxAmount' => Config::PEKAO_INSTALLMENT_MAX,
            ]);

            $output .= $this->fetch('module:tpay/views/templates/hook/product_installment.tpl');
        }

        return $output;
    }

    public function hookDisplayOrderConfirmation($params): string
    {
        if (!$this->active) {
            return '';
        }

        if ($params['order']->module !== $this->name) {
            return '';
        }

        $surchargeHtml = (string) $this->getHookDispatcher()->dispatch(
            'displayOrderConfirmation',
            is_array($params) ? $params : []
        );

        /** @var TransactionsRepository $transactionRepository */
        $transactionRepository = $this->getService('tpay.repository.transaction');
        $order = $this->getOrderOfPayment($params['order'], $transactionRepository);
        $transaction = $transactionRepository->getTransactionByOrderId($order->id);

        if ($transaction && $this->isCardPayment($transaction)) {
            return $surchargeHtml;
        }
        if ($transaction && 'pending' == $transaction['status'] && $this->isBlikPayment($transaction)) {
            $moduleLink = $this->getContext()->link->getModuleLink('tpay', 'chargeBlik', [], true);

            $regulationUrl = 'https://tpay.com/user/assets/files_for_download/payment-terms-and-conditions.pdf';
            $clauseUrl = 'https://tpay.com/user/assets/files_for_download/information-clause-payer.pdf';

            if ('pl' == $this->getContext()->language->iso_code) {
                $regulationUrl = 'https://tpay.com/user/assets/files_for_download/regulamin.pdf';
                $clauseUrl = 'https://tpay.com/user/assets/files_for_download/klauzula-informacyjna-platnik.pdf';
            }

            $blikData = [
                'orderId' => $order->id,
                'cartId' => $order->id_cart,
                'blikUrl' => $moduleLink,
                'transactionId' => $transaction['transaction_id'],
                'tpayStatus' => $transaction['status'],
                'assets_path' => $this->getPath(),
                'regulationUrl' => $regulationUrl,
                'clauseUrl' => $clauseUrl,
                'action' => Tools::getValue('action', ''),
                // signature for BLIK retry / transfer fallback (guests are logged out on the confirmation page)
                'tpaySig' => OrderAccess::sign(
                    OrderAccess::PURPOSE_BLIK_RETRY,
                    (int) $order->id,
                    (int) $order->id_cart
                ),
            ];
            $this->getContext()->smarty->assign($blikData);

            return $this->fetch('module:tpay/views/templates/hook/thank_you_page.tpl') . $surchargeHtml;
        }
        if ($transaction && $transaction['transaction_id'] && $this->isTransferOrCardPayment($transaction)) {
            $result = [];
            $api = $this->api();

            if (null !== $api) {
                try {
                    $result = $api->transactions()->getTransactionById($transaction['transaction_id']);
                } catch (Throwable $e) {
                    PrestaShopLogger::addLog('Tpay: unable to get transaction status: ' . NotificationResponse::sanitizeForLog($e->getMessage()), 3);
                }
            }

            $thankYouData = [
                'assets_path' => $this->getPath(),
                // "Retry payment" of thank_you_page_error.tpl (signed: guests are logged out on this page)
                'retry_order' => (int) $order->id,
                'retry_sig' => OrderAccess::sign(
                    OrderAccess::PURPOSE_RETURN,
                    (int) $order->id,
                    (int) $order->id_cart
                ),
            ];

            $this->getContext()->smarty->assign($thankYouData);

            if (isset($result['status']) && in_array($result['status'], ['correct', 'success'])) {
                return $this->fetch('module:tpay/views/templates/hook/thank_you_page_success.tpl') . $surchargeHtml;
            }

            return $this->fetch('module:tpay/views/templates/hook/thank_you_page_error.tpl') . $surchargeHtml;
        }

        if (!$transaction) {
            $this->getContext()->smarty->assign([
                // @phpstan-ignore-next-line
                'errors' => $this->getContext()->cookie->tpay_errors,
                'retry_order' => $order->id,
                'retry_sig' => OrderAccess::sign(
                    OrderAccess::PURPOSE_RETURN,
                    (int) $order->id,
                    (int) $order->id_cart
                ),
                'assets_path' => $this->getPath(),
            ]);
            unset($this->getContext()->cookie->tpay_errors);

            return $this->fetch('module:tpay/views/templates/hook/thank_you_page_error.tpl') . $surchargeHtml;
        }

        return $surchargeHtml;
    }

    /**
     * The Tpay transaction of a split cart is saved for the last order of the group (PaymentModule::$currentOrder).
     */
    private function getOrderOfPayment(Order $order, TransactionsRepository $transactionRepository): Order
    {
        if ($transactionRepository->getTransactionByOrderId($order->id)) {
            return $order;
        }

        try {
            $lastOrderId = Tpay\Util\OrderGroup::load($order)['last_order_id'];
        } catch (UnexpectedValueException $e) {
            return $order;
        }

        return $lastOrderId !== (int) $order->id ? new Order($lastOrderId) : $order;
    }

    private function isBlikPayment($transaction): bool
    {
        return 'blik' === $transaction['payment_type'] || 'renew-payment' == Tools::getValue('action');
    }

    private function isTransferOrCardPayment($transaction): bool
    {
        return 'transfer' === $transaction['payment_type'] || 'cards' === $transaction['payment_type'];
    }

    private function isCardPayment($transaction): bool
    {
        return 'cards' === $transaction['payment_type'];
    }

    /** Module call API. */
    private function initAPI()
    {
        // TPAY_GLOBAL_SETTINGS: credentials and environment from the same source as the rest of the configuration
        $clientId = Helper::getMultistoreConfigurationValue('TPAY_CLIENT_ID');
        $secretKey = Helper::getMultistoreConfigurationValue('TPAY_SECRET_KEY');
        $isProduction = true !== (bool) Helper::getMultistoreConfigurationValue('TPAY_SANDBOX');

        if ($clientId && $secretKey) {
            try {
                Logger::setLogger(new PsrLogger());

                $this->api = new TpayApi(
                    new Tpay\OpenApi\Utilities\Cache(null, new PsrCache()),
                    $clientId,
                    $secretKey,
                    $isProduction,
                    null,
                    $this->buildInfo(),
                    SdkTransport::create()
                );
            } catch (Exception $exception) {
                PrestaShopLogger::addLog($exception->getMessage(), 3);
            }
        }
    }

    /** @throws Exception */
    private function addOrderStates(): bool
    {
        $createState = new FactoryState(
            $this,
            new OrderState()
        );
        $createState->execute();

        return true;
    }

    private function getPrestaVersion(): string
    {
        $dir = realpath(__DIR__ . '/../../config/settings.inc.php');
        if ($dir && file_exists($dir)) {
            include $dir;
        }

        if (defined('_PS_VERSION_')) {
            return _PS_VERSION_;
        }

        return 'n/a';
    }

    private function getPackageVersion(): string
    {
        $dir = __DIR__ . '/composer.json';
        if (file_exists($dir)) {
            $composerJson = json_decode(file_get_contents($dir), true)['require'] ?? [];

            return $composerJson['tpay-com/tpay-openapi-php'];
        }

        return 'n/a';
    }
}
