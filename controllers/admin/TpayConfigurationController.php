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

use Configuration as Cfg;
use Tpay\Adapter\ConfigurationAdapter;
use Tpay\Install\ConfigurationSaveForm;
use Tpay\Service\PaymentOptions\PaymentOptionsService;
use Tpay\Util\AdminFormBuilder;
use Tpay\Util\AdminPermission;
use Tpay\Util\Helper;
use Tpay\Util\JwsRootCa;
use Tpay\Util\MerchantId;
use Tpay\Util\NotificationResponse;
use Tpay\Util\SecretFields;

class TpayConfigurationController extends ModuleAdminController
{
    public const SEPARATE_PAYMENT_INFO = 'Show the method as a separate payment';

    public $configuration = [];
    public $channels = [];

    /** @var bool|null result of the form processing (postProcess() runs once per request) */
    private $postProcessResult;

    /** @var Tpay */
    public $module;

    public function __construct()
    {
        parent::__construct();

        $this->bootstrap = true;
        $lang = new Language((int) Cfg::get('PS_LANG_DEFAULT'));

        if (!$this->module->active) {
            Tools::redirectAdmin($this->context->link->getAdminLink('AdminHome'));
        }
    }

    /**
     * jQuery UI (sortable lists of payment channels) from the PrestaShop core.
     *
     * @param bool $isNewTheme
     */
    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        $this->addJqueryUI('ui.sortable');
    }

    public function getValuesFormFields(): array
    {
        $fields = [];

        foreach (Helper::getFields() as $field) {
            // secret fields are write-only
            if (SecretFields::isSecret($field)) {
                $fields[$field] = '';

                continue;
            }

            $value = Tools::getValue($field, Cfg::get($field));

            if ('TPAY_MERCHANT_SECRET' == $field) {
                $value = SecretFields::decodeMerchantSecret($value);
            }

            if ('TPAY_GENERIC_PAYMENTS[]' == $field) {
                $rawGeneric = Cfg::get('TPAY_GENERIC_PAYMENTS');
                $decodedGeneric = is_string($rawGeneric) && '' !== $rawGeneric ? json_decode($rawGeneric, true) : [];
                $value = is_array($decodedGeneric) ? $decodedGeneric : [];
            }

            if ('TPAY_CUSTOM_ORDER[]' == $field) {
                $rawCustomOrder = Cfg::get('TPAY_CUSTOM_ORDER');
                $decodedCustomOrder = is_string($rawCustomOrder) && '' !== $rawCustomOrder ? json_decode($rawCustomOrder, true) : [];
                $value = is_array($decodedCustomOrder) ? $decodedCustomOrder : [];
            }

            $fields[$field] = $value;
        }

        return $fields;
    }

    public function initContent()
    {
        $content = '';
        if ($this->postProcess()) {
            $this->confirmations[] = $this->trans('Settings saved', [], 'Modules.Tpay.Admin');
        }

        if ($this->contextIsGroup()) {
            $content .= $this->getWarningMultishopHtml();
        } else {
            $this->addMerchantIdWarning();
            $this->addCustomRootCaWarning();
            $content .= $this->displayForm();
            $content .= $this->context->smarty->fetch('module:tpay/views/templates/admin/configuration.tpl');
        }

        $this->context->smarty->assign(['content' => $content]);
        $this->module->clearCache();

        return $content;
    }

    public function createForm(): array
    {
        $this->getChannels();
        $formBuilder = new AdminFormBuilder($this->module, $this->context, $this->channels);

        return $formBuilder->createForms();
    }

    public function validatePostProcess(): bool
    {
        $res = true;

        if (Tools::getValue('TPAY_CARD_ACTIVE') && Tools::getValue('TPAY_CARD_WIDGET')) {
            if (empty(Tools::getValue('TPAY_CARD_RSA'))) {
                $this->errors['rsa'] = $this->trans('Invalid RSA key', [], 'Modules.Tpay.Admin');
                $res = false;
            }
        }

        if (empty(Tools::getValue('TPAY_CLIENT_ID'))) {
            $this->errors['client_id'] = $this->trans('Please fill in the client id', [], 'Modules.Tpay.Admin');
            $res = false;
        }

        if (empty(SecretFields::resolve('TPAY_SECRET_KEY', Tools::getValue('TPAY_SECRET_KEY'), Cfg::get('TPAY_SECRET_KEY')))) {
            $this->errors['secret_key'] = $this->trans('Please complete the secret key', [], 'Modules.Tpay.Admin');
            $res = false;
        }

        if (empty(SecretFields::resolve('TPAY_MERCHANT_SECRET', Tools::getValue('TPAY_MERCHANT_SECRET'), Cfg::get('TPAY_MERCHANT_SECRET')))) {
            $this->errors['merchant_secret'] = $this->trans('Please complete the secret merchant key', [], 'Modules.Tpay.Admin');
            $res = false;
        }

        if (Tools::getValue('TPAY_NOTIFICATION_EMAILS')) {
            if (!Validate::isEmail(Tools::getValue('TPAY_NOTIFICATION_EMAILS'))) {
                $this->errors['notification_emails'] = $this->trans('Invalid email notification', [], 'Modules.Tpay.Admin');
                $res = false;
            }
        }

        if (Tools::getValue('TPAY_PEKAO_INSTALLMENTS_ACTIVE')) {
            if (empty(Tools::getValue('TPAY_MERCHANT_ID'))) {
                $this->errors['merchant_id'] = $this->trans(
                    'When the installment simulator is enabled, the merchant ID field must be filled in',
                    [],
                    'Modules.Tpay.Admin'
                );
                $res = false;
            }
        }

        if (Tools::getValue('TPAY_AUTO_CANCEL_ACTIVE')) {
            $val = Tools::getValue('TPAY_AUTO_CANCEL_DAYS');
            if ($val > 30 || $val < 1) {
                $this->errors['auto_cancel'] = $this->trans(
                    'Auto cancel should be in range 1 - 30',
                    [],
                    'Modules.Tpay.Admin'
                );
                $res = false;
            }
        }

        return $res;
    }

    public function postProcess()
    {
        // called by PrestaShop and again from initContent(): process the form once
        if (null !== $this->postProcessResult) {
            return $this->postProcessResult;
        }

        $this->postProcessResult = (bool) $this->processConfigurationForm();

        return $this->postProcessResult;
    }

    /**
     * @return bool|void
     */
    private function processConfigurationForm()
    {
        $isSubmit = Tools::isSubmit('submit' . $this->module->name);

        // saving requires the "edit" permission of the tab
        if (!AdminPermission::canSave($isSubmit, $isSubmit && $this->access('edit'))) {
            $this->errors[] = $this->trans('You do not have permission to edit this.', [], 'Admin.Notifications.Error');

            return false;
        }

        if ($isSubmit) {
            try {
                if (!$this->validatePostProcess()) {
                    return false;
                }

                $output = '';

                $settings = new ConfigurationSaveForm(new ConfigurationAdapter(0), $this->context->shop);
                $settings->execute(true);
                $authorization = $this->module->authorization();

                if ($authorization && empty($this->errors)) {
                    $this->confirmations[] = $this->trans('Credentials are correct.', [], 'Modules.Tpay.Admin');
                } elseif (!$authorization) {
                    $this->warnings[] = $this->trans('Credentials are incorrect!', [], 'Modules.Tpay.Admin');
                }

                Tools::clearSmartyCache();

                PaymentOptionsService::clearChannelsCache();

                if ($this->errors) {
                    echo $output;

                    return false;
                }

                return true;
            } catch (Exception $exception) {
                PrestaShopLogger::addLog($exception->getMessage(), 3);
                $this->errors[] = $this->trans('Settings not saved', [], 'Modules.Tpay.Admin');
            }
        }
    }

    public function displayForm(): string
    {
        $langId = (int) Cfg::get('PS_LANG_DEFAULT');
        $helper = new HelperForm();

        $fields_form = $this->createForm();
        $helper->fields_value = $this->getValuesFormFields();

        $helper->tpl_vars = [
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        $helper->module = $this->module;
        $helper->name_controller = $this->module->name;
        $helper->token = Tools::getAdminTokenLite('TpayConfiguration');
        $helper->currentIndex = AdminController::$currentIndex;

        // Language
        $helper->default_form_language = $langId;
        $helper->allow_employee_form_lang = $langId;

        $helper->title = $this->module->displayName;
        $helper->show_toolbar = true;
        $helper->toolbar_scroll = true;
        $helper->submit_action = 'submit' . $this->module->name;

        return $helper->generateForm($fields_form);
    }

    /**
     * BLIK alias notifications require a configured merchant id.
     */
    protected function addMerchantIdWarning(): void
    {
        if (null !== MerchantId::fromConfiguration()) {
            return;
        }

        $this->warnings['merchant_id_missing'] = $this->trans(
            'The "Merchant ID" field (Basic settings) is empty or invalid. Fill it in with your login to the Tpay Merchant Panel (a number) - until then BLIK One-Click notifications (alias registration and removal) are rejected and saved BLIK aliases will not be updated.',
            [],
            'Modules.Tpay.Admin'
        );
    }

    /**
     * The root CA of Tpay notifications can be replaced only with the TPAY_JWS_ROOT_CA_FILE constant (server
     * configuration). The panel only shows that the override is active, it cannot change it.
     */
    protected function addCustomRootCaWarning(): void
    {
        if (!JwsRootCa::isCustom()) {
            return;
        }

        try {
            JwsRootCa::fromDeployConfiguration();
            $this->warnings['jws_root_ca_custom'] = $this->trans(
                'Tpay notifications are verified with a custom root CA certificate (the TPAY_JWS_ROOT_CA_FILE constant set on the server) instead of the Tpay CA certificate downloaded from Tpay. Use it only in a test environment or when you deliberately pin the Tpay CA.',
                [],
                'Modules.Tpay.Admin'
            );
        } catch (UnexpectedValueException $exception) {
            $this->warnings['jws_root_ca_invalid'] = $this->trans(
                'The TPAY_JWS_ROOT_CA_FILE constant is set on the server, but the file cannot be used as a root CA certificate - all Tpay notifications are rejected until the constant is corrected or removed.',
                [],
                'Modules.Tpay.Admin'
            );
        }
    }

    protected function getWarningMultishopHtml()
    {
        if (Shop::CONTEXT_GROUP == Shop::getContext()) {
            return '<p class="alert alert-warning">'
                . $this->trans(
                    'You cannot manage from a "Group Shop" context, select directly the shop you want to edit',
                    [],
                    'Modules.Tpay.Admin'
                )
                . '</p>';
        }

        return '';
    }

    protected function contextIsGroup(): bool
    {
        $res = false;

        if (Shop::isFeatureActive()) {
            if (Shop::CONTEXT_GROUP == Shop::getContext()) {
                $res = true;
            }
        }

        return $res;
    }

    private function getChannels()
    {
        if ($this->module->api()) {
            try {
                $this->channels = $this->module->api()->transactions()->getChannels()['channels'] ?? [];
            } catch (Throwable $exception) {
                PrestaShopLogger::addLog(NotificationResponse::sanitizeForLog($exception->getMessage()), 3);
            }
        }
    }
}
