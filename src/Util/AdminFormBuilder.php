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

namespace Tpay\Util;

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShopBundle\Translation\TranslatorComponent;
use Tpay\Config\Config;
use Tpay\Service\GenericPayments\GenericPaymentsManager;

class AdminFormBuilder
{
    public $channels = [];

    /** @var \Tpay */
    public $module;

    /** @var \Context */
    public $context;

    /** @var TranslatorComponent|null */
    private $translator;

    /** @var GenericPaymentsManager */
    private $genericPaymentsManager;

    public function __construct(\Tpay $module, \Context $context, array $channels)
    {
        $this->module = $module;
        $this->context = $context;
        $this->channels = $channels;
        $this->translator = $this->module->getTranslator();
        $this->genericPaymentsManager = new GenericPaymentsManager($this->channels, $this->translator);
    }

    public function createForms(): array
    {
        $form[] = $this->formBasicOptions();
        $form[] = $this->formPaymentOptions();
        $form[] = $this->genericPaymentsManager->buildGenericPaymentForm();
        $form[] = $this->formCardOptions();
        $form[] = $this->formPeKaoInstallments();
        $form[] = $this->formCancelOrder();
        $form[] = $this->formStatusesOptions();

        return $form;
    }

    private function formBasicOptions(): array
    {
        $form['form'] = [
            'legend' => [
                'title' => $this->translator->trans('Basic settings', [], 'Modules.Tpay.Admin'),
                'icon' => 'icon-cogs',
            ],
            'input' => [
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('API Client ID', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_CLIENT_ID',
                    'size' => 50,
                    'desc' => $this->translator->trans('Find in Merchant’s panel: Integration -> API -> Open API Keys', [], 'Modules.Tpay.Admin'),
                    'required' => true,
                ],
                // write-only: the saved value is not rendered, an empty field keeps it
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('API Secret', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_SECRET_KEY',
                    'size' => 50,
                    'desc' => $this->translator->trans('Find in Merchant’s panel: Integration -> API -> Open API Keys', [], 'Modules.Tpay.Admin')
                        . $this->getSecretFieldHint('TPAY_SECRET_KEY'),
                    'required' => !$this->isSecretSaved('TPAY_SECRET_KEY'),
                    'autocomplete' => false,
                    'placeholder' => $this->isSecretSaved('TPAY_SECRET_KEY') ? '••••••••' : '',
                ],
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('Merchant secret key (in notifications)', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_MERCHANT_SECRET',
                    'size' => 400,
                    'desc' => $this->translator->trans('Find in Merchant’s panel: Settings -> Notifications', [], 'Modules.Tpay.Admin')
                        . $this->getSecretFieldHint('TPAY_MERCHANT_SECRET'),
                    'required' => !$this->isSecretSaved('TPAY_MERCHANT_SECRET'),
                    'autocomplete' => false,
                    'placeholder' => $this->isSecretSaved('TPAY_MERCHANT_SECRET') ? '••••••••' : '',
                ],
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('Merchant ID', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_MERCHANT_ID',
                    'size' => 50,
                    'desc' => $this->translator->trans(
                        'Your login to the Tpay Merchant Panel (a number). Required for BLIK One-Click notifications and for the Pekao installments simulator.',
                        [],
                        'Modules.Tpay.Admin'
                    ),
                ],
                [
                    'type' => 'select',
                    'label' => $this->translator->trans('CRC field form', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_CRC_FORM',
                    'options' => [
                        'query' => [
                            ['id' => 'md5_all', 'name' => 'md5($order->id . $customer->secure_key . time())'],
                            [
                                'id' => 'order_id_and_rest',
                                'name' => '$order->id . "-" . md5($customer->secure_key . time())',
                            ],
                            ['id' => 'order_id', 'name' => '$order->id'],
                        ],
                        'id' => 'id',
                        'name' => 'name',
                    ],
                    'class' => 't',
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Use Sandbox Account', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_SANDBOX',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_sandbox_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_sandbox_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                    'desc' => '<b>' . $this->translator->trans('WARNING', [], 'Modules.Tpay.Admin') . '</b> '
                        . $this->translator->trans(
                            ' you will use sandbox mode - it is a different environment with mocked payment gateways - don\'t use it in production!',
                            [],
                            'Modules.Tpay.Admin'
                        ),
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Redirect directly to bank', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_REDIRECT_TO_CHANNEL',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_redirect_to_channel_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_redirect_to_channel_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('Notification email', [], 'Modules.Tpay.Admin'),
                    'desc' => $this->translator->trans(
                        'Set your own email with notifications.  Leave blank to use the email configured in the tpay panel.',
                        [],
                        'Modules.Tpay.Admin'
                    ),
                    'name' => 'TPAY_NOTIFICATION_EMAILS',
                    'size' => 50,
                    'required' => false,
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Surcharge for the use of payment', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_SURCHARGE_ACTIVE',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_surcharge_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_surcharge_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'radio',
                    'label' => $this->translator->trans('Surcharge type', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_SURCHARGE_TYPE',
                    'is_bool' => false,
                    'class' => 'child',
                    'values' => [
                        [
                            'id' => 'tpay_surcharge_type_on',
                            'value' => Config::TPAY_SURCHARGE_AMOUNT,
                            'label' => $this->translator->trans('Quota', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_surcharge_type_off',
                            'value' => Config::TPAY_SURCHARGE_PERCENT,
                            'label' => $this->translator->trans('Percentage', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('Surcharge value', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_SURCHARGE_VALUE',
                    'size' => 50,
                    'required' => false,
                ],
                [
                    'type' => '',
                    'name' => 'TPAY_NOTIFICATION_ADDRESS',
                    'label' => $this->translator->trans('Your address for notifications', [], 'Modules.Tpay.Admin'),
                    'desc' => $this->context->link->getModuleLink('tpay', 'notifications'),
                ],
            ],
            'submit' => [
                'title' => $this->translator->trans('Save', [], 'Modules.Tpay.Admin'),
            ],
        ];

        return $form;
    }

    private function formPeKaoInstallments(): array
    {
        $form['form'] = [
            'legend' => [
                'title' => $this->translator->trans('Pekao installments simulator settings', [], 'Modules.Tpay.Admin'),
                'icon' => 'icon-cogs',
            ],
            'input' => [
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Installment simulator active', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_PEKAO_INSTALLMENTS_ACTIVE',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('The installment simulator is available on the product page', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_PEKAO_INSTALLMENTS_PRODUCT_PAGE',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('The installment simulator is available in the shopping cart', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_PEKAO_INSTALLMENTS_SHOPPING_CART',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('The installment simulator is available in the checkout', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_PEKAO_INSTALLMENTS_CHECKOUT',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
            ],
            'submit' => [
                'title' => $this->translator->trans('Save', [], 'Modules.Tpay.Admin'),
            ],
        ];

        return $form;
    }

    private function formCancelOrder(): array
    {
        $form['form'] = [
            'legend' => [
                'title' => $this->translator->trans('Auto cancel orders and transactions settings', [], 'Modules.Tpay.Admin'),
                'icon' => 'icon-cogs',
            ],
            'input' => [
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Auto cancel active', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_AUTO_CANCEL_ACTIVE',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Use frontend to run CRON jobs', [], 'Modules.Tpay.Admin'),
                    'desc' => '<b>' . $this->translator->trans('WARNING', [], 'Modules.Tpay.Admin') . '</b> ' . $this->translator->trans('May cause some performance issues. Use this method if you cannot set cronjob to run CLI task once a day: `php modules/tpay/cron.php`', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_AUTO_CANCEL_FRONTEND_RUN',
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],
                [
                    'type' => 'text',
                    'label' => $this->translator->trans('Cancel orders and transactions after days', [], 'Modules.Tpay.Admin'),
                    'desc' => $this->translator->trans('If you offer customers traditional bank transfers (postal orders), set the transaction validity time to a minimum of 3 days. With a shorter timeframe, the order will be canceled before the funds are booked, and the customer\'s delayed payment will be automatically refunded. Alternatively, disable payment methods with extended processing times.', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_AUTO_CANCEL_DAYS',
                    'required' => true,
                ],
            ],
            'submit' => [
                'title' => $this->translator->trans('Save', [], 'Modules.Tpay.Admin'),
            ],
        ];

        return $form;
    }

    private function formPaymentOptions(): array
    {
        $form['form'] = [
            'legend' => [
                'title' => $this->translator->trans('Settings for standard payment', [], 'Modules.Tpay.Admin'),
                'icon' => 'icon-cogs',
            ],

            'submit' => [
                'title' => $this->translator->trans('Save', [], 'Modules.Tpay.Admin'),
            ],

            'input' => [
                $this->blikPaymentsForm(),
                $this->genericPaymentsManager->buildBlikBnplForm(),
                $this->blikWidgetForm(),
                $this->transferWidgetForm(),
                $this->genericPaymentsManager->customOrderForm(),
            ],
        ];

        if (\Shop::CONTEXT_SHOP == \Shop::getContext()) {
            array_unshift($form['form']['input'], $this->globalSettingsForm());
        }

        return $form;
    }

    private function formCardOptions(): array
    {
        $form['form'] = [
            'legend' => [
                'title' => $this->translator->trans('Credit card settings', [], 'Modules.Tpay.Admin'),
                'icon' => 'icon-cogs',
            ],
            'input' => [
                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Payment credit card', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_CARD_ACTIVE',
                    'desc' => $this->translator->trans('Show the method as a separate payment', [], 'Modules.Tpay.Admin'),
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],

                [
                    'type' => 'switch',
                    'label' => $this->translator->trans('Card widget', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_CARD_WIDGET',
                    'desc' => $this->translator->trans('Display the payment method in the widget. If you have other plugins that modify the shopping cart configuration, you should disable this option.', [], 'Modules.Tpay.Admin'),
                    'is_bool' => true,
                    'class' => 't',
                    'values' => [
                        [
                            'id' => 'tpay_active_on',
                            'value' => 1,
                            'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                        ],
                        [
                            'id' => 'tpay_active_off',
                            'value' => 0,
                            'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                        ],
                    ],
                ],

                [
                    'type' => 'text',
                    'label' => $this->translator->trans('RSA key', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_CARD_RSA',
                    'desc' => $this->translator->trans('Find in Merchant’s panel: Credit cards payment -> API', [], 'Modules.Tpay.Admin'),
                    'size' => 400,
                    'required' => false,
                ],
            ],
            'submit' => [
                'title' => $this->translator->trans('Save', [], 'Modules.Tpay.Admin'),
            ],
        ];

        return $form;
    }

    private function formStatusesOptions(): array
    {
        $form['form'] = [
            'legend' => [
                'title' => $this->translator->trans('Transaction statuses', [], 'Modules.Tpay.Admin'),
                'icon' => 'icon-cogs',
            ],
            'input' => [
                [
                    'type' => 'select',
                    'label' => $this->translator->trans('Status of the transaction in process', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_PENDING',
                    'options' => [
                        'query' => $this->getOrderStates(),
                        'id' => 'id_order_state',
                        'name' => 'name',
                    ],
                ],
                [
                    'type' => 'select',
                    'label' => $this->translator->trans('Status of paid transaction', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_CONFIRMED',
                    'options' => [
                        'query' => $this->getOrderStates(),
                        'id' => 'id_order_state',
                        'name' => 'name',
                    ],
                ],
                [
                    'type' => 'select',
                    'label' => $this->translator->trans('Payment error status', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_ERROR',
                    'options' => [
                        'query' => $this->getOrderStates(),
                        'id' => 'id_order_state',
                        'name' => 'name',
                    ],
                ],
                [
                    'type' => 'select',
                    'label' => $this->translator->trans('Status of a paid transaction with virtual products only', [], 'Modules.Tpay.Admin'),
                    'name' => 'TPAY_VIRTUAL_CONFIRMED',
                    'options' => [
                        'query' => $this->getOrderStates(),
                        'id' => 'id_order_state',
                        'name' => 'name',
                    ],
                ],
            ],
            'submit' => [
                'title' => $this->translator->trans('Save', [], 'Modules.Tpay.Admin'),
            ],
        ];

        return $form;
    }

    private function getOrderStates(): array
    {
        return \OrderState::getOrderStates($this->context->language->id);
    }

    private function globalSettingsForm(): array
    {
        return [
            'type' => 'switch',
            'label' => $this->translator->trans('Use global settings', [], 'Modules.Tpay.Admin'),
            'name' => 'TPAY_GLOBAL_SETTINGS',
            'desc' => $this->translator->trans('Use global settings', [], 'Modules.Tpay.Admin'),
            'is_bool' => true,
            'class' => 'd-none',
            'values' => [
                [
                    'id' => 'tpay_active_on',
                    'value' => 1,
                    'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                ],
                [
                    'id' => 'tpay_active_off',
                    'value' => 0,
                    'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                ],
            ],
        ];
    }

    private function blikPaymentsForm(): array
    {
        return [
            'type' => 'switch',
            'label' => $this->translator->trans('BLIK payments active', [], 'Modules.Tpay.Admin'),
            'name' => 'TPAY_BLIK_ACTIVE',
            'desc' => $this->translator->trans('Show the method as a separate payment', [], 'Modules.Tpay.Admin'),
            'is_bool' => true,
            'class' => 't',
            'values' => [
                [
                    'id' => 'tpay_active_on',
                    'value' => 1,
                    'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                ],
                [
                    'id' => 'tpay_active_off',
                    'value' => 0,
                    'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                ],
            ],
        ];
    }

    private function blikWidgetForm(): array
    {
        return [
            'type' => 'switch',
            'label' => $this->translator->trans('BLIK widget', [], 'Modules.Tpay.Admin'),
            'name' => 'TPAY_BLIK_WIDGET',
            'desc' => $this->translator->trans('Display the payment method in the widget. If you have other plugins that modify the shopping cart configuration, you should disable this option.', [], 'Modules.Tpay.Admin'),
            'is_bool' => true,
            'class' => 't',
            'values' => [
                [
                    'id' => 'tpay_active_on',
                    'value' => 1,
                    'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                ],
                [
                    'id' => 'tpay_active_off',
                    'value' => 0,
                    'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                ],
            ],
        ];
    }

    private function transferWidgetForm(): array
    {
        return [
            'type' => 'switch',
            'label' => $this->translator->trans('Transfer widget', [], 'Modules.Tpay.Admin'),
            'name' => 'TPAY_TRANSFER_WIDGET',
            'desc' => $this->translator->trans('Display the payment method in the widget. If you have other plugins that modify the shopping cart configuration, you should disable this option.', [], 'Modules.Tpay.Admin'),
            'is_bool' => true,
            'class' => 't',
            'values' => [
                [
                    'id' => 'tpay_active_on',
                    'value' => 1,
                    'label' => $this->translator->trans('Yes', [], 'Modules.Tpay.Admin'),
                ],
                [
                    'id' => 'tpay_active_off',
                    'value' => 0,
                    'label' => $this->translator->trans('No', [], 'Modules.Tpay.Admin'),
                ],
            ],
        ];
    }

    /**
     * Is a value of the secret field already saved?
     */
    private function isSecretSaved(string $field): bool
    {
        return '' !== trim((string) \Configuration::get($field));
    }

    private function getSecretFieldHint(string $field): string
    {
        if (!$this->isSecretSaved($field)) {
            return '';
        }

        return ' ' . $this->translator->trans(
            'The saved value is not displayed. Leave the field empty to keep it.',
            [],
            'Modules.Tpay.Admin'
        );
    }
}
