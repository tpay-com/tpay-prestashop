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

namespace Tpay\States;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Configuration as Cfg;

class FactoryState
{
    /** @phpstan-ignore-next-line */
    private $module;

    /** @phpstan-ignore-next-line */
    private $orderState;

    public function __construct(\Tpay $module, \OrderState $orderState)
    {
        $this->module = $module;
        $this->orderState = $orderState;
    }

    public function getStatusTypes(): array
    {
        return [
            'pending',
            'confirmed',
            'error',
        ];
    }

    /** Get all states by configuration */
    public function getAllStatuses(): array
    {
        $states = [];

        if (Cfg::get('TPAY_PENDING')) {
            $states['pending'] = Cfg::get('TPAY_PENDING');
        }

        if (Cfg::get('TPAY_CONFIRMED')) {
            $states['confirmed'] = Cfg::get('TPAY_CONFIRMED');
        }

        if (Cfg::get('TPAY_VIRTUAL_CONFIRMED')) {
            $states['virtual_confirmed'] = Cfg::get('TPAY_VIRTUAL_CONFIRMED');
        }

        if (Cfg::get('TPAY_ERROR')) {
            $states['error'] = Cfg::get('TPAY_ERROR');
        }

        return $states;
    }

    /**
     * Create or reuse existing Tpay order states without overwriting configuration with null on reinstall.
     * Also initializes TPAY_VIRTUAL_CONFIRMED when not configured yet.
     *
     * @throws \Exception
     */
    public function execute(): void
    {
        $resolvedIds = [];

        foreach ($this->getStatusTypes() as $type) {
            $status = $this->statusBuilder(
                $type,
                new \OrderState()
            );

            $existingId = $this->findExistingOrderStateId($status, $type);
            if ($existingId > 0) {
                $status->id = $existingId;
            } else {
                $status->create();
            }

            if ((int) $status->id > 0) {
                $this->assignConfiguration($status, $type);
                $resolvedIds[$type] = (int) $status->id;
            }
        }

        $this->ensureVirtualConfirmedInitialized($resolvedIds['confirmed'] ?? (int) Cfg::get('PS_OS_PAYMENT'));
    }

    public function assignConfiguration($state, $name)
    {
        $stateId = (int) ($state->id ?? 0);
        if ($stateId <= 0) {
            return;
        }

        $nameUpper = 'TPAY_' . \Tools::strtoupper($name);

        if (\Shop::isFeatureActive()) {
            $shops = \Shop::getCompleteListOfShopsID();

            foreach ($shops as $shop) {
                Cfg::updateValue($nameUpper, $stateId, false, null, (int) $shop);
            }
        }

        Cfg::updateGlobalValue($nameUpper, $stateId);
    }

    private function ensureVirtualConfirmedInitialized(int $defaultStateId): void
    {
        if ($defaultStateId <= 0) {
            return;
        }

        $globalCurrent = (int) Cfg::getGlobalValue('TPAY_VIRTUAL_CONFIRMED');
        if ($globalCurrent <= 0 || !$this->isValidActiveOrderStateId($globalCurrent)) {
            Cfg::updateGlobalValue('TPAY_VIRTUAL_CONFIRMED', $defaultStateId);
        }

        if (\Shop::isFeatureActive()) {
            foreach (\Shop::getCompleteListOfShopsID() as $shop) {
                $shopId = (int) $shop;
                $shopCurrent = (int) Cfg::get('TPAY_VIRTUAL_CONFIRMED', null, null, $shopId);
                if ($shopCurrent <= 0 || !$this->isValidActiveOrderStateId($shopCurrent)) {
                    Cfg::updateValue('TPAY_VIRTUAL_CONFIRMED', $defaultStateId, false, null, $shopId);
                }
            }
        }
    }

    private function isValidActiveOrderStateId(int $orderStateId): bool
    {
        if ($orderStateId <= 0) {
            return false;
        }

        return (bool) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'order_state WHERE id_order_state = ' . (int) $orderStateId . ' AND deleted = 0'
        );
    }

    private function findExistingOrderStateId($status, string $type): int
    {
        $configKey = 'TPAY_' . \Tools::strtoupper($type);
        $configuredId = (int) Cfg::getGlobalValue($configKey);
        if ($configuredId <= 0) {
            $configuredId = (int) Cfg::get($configKey);
        }
        if ($configuredId > 0 && $this->isValidActiveOrderStateId($configuredId)) {
            return $configuredId;
        }

        if (empty($status->stateLanguage) || !is_array($status->stateLanguage)) {
            return 0;
        }

        $excludeIdOrderState = \Tools::getIsset('id_order_state') ? (int) \Tools::getValue('id_order_state') : null;
        foreach (\Language::getLanguages() as $lang) {
            $idLang = (int) ($lang['id_lang'] ?? 0);
            $iso = (string) ($lang['iso_code'] ?? '');
            if ($idLang <= 0) {
                continue;
            }

            $candidates = array_unique(array_filter([
                $status->stateLanguage[$iso] ?? null,
                $status->stateLanguage['pl'] ?? null,
                $status->stateLanguage['en'] ?? null,
            ]));

            foreach ($candidates as $candidateName) {
                $foundId = $this->findOrderStateIdByLocalizedName((string) $candidateName, $idLang, $excludeIdOrderState);
                if ($foundId > 0) {
                    return $foundId;
                }
            }
        }

        return 0;
    }

    private function findOrderStateIdByLocalizedName(string $name, int $idLang, ?int $excludeIdOrderState): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT os.id_order_state'
            . ' FROM ' . _DB_PREFIX_ . 'order_state_lang osl'
            . ' INNER JOIN ' . _DB_PREFIX_ . 'order_state os ON (os.`id_order_state` = osl.`id_order_state` AND osl.`id_lang` = ' . $idLang . ')'
            . ' WHERE osl.id_lang = ' . $idLang
            . ' AND osl.name = \'' . pSQL($name) . '\''
            . ' AND os.deleted = 0'
            . ($excludeIdOrderState ? ' AND osl.id_order_state != ' . (int) $excludeIdOrderState : '')
            . ' ORDER BY os.id_order_state DESC'
        );
    }

    /**
     * @throws \Exception
     */
    public function statusBuilder(string $type, \OrderState $orderState, $moduleName = 'tpay')
    {
        switch ($type) {
            case 'pending':
                $state = new PendingState($orderState, $moduleName);
                break;
            case 'error':
                $state = new ErrorState($orderState, $moduleName);
                break;
            case 'confirmed':
                $state = new ConfirmedState($orderState, $moduleName);
                break;
            default:
                throw new \Exception('Incorrect type when creating status for orders');
        }

        return $state;
    }

    /**
     * Checks if the status is available
     */
    public function statusAvailable($names): bool
    {
        if (!empty($names->stateLanguage)) {
            foreach (\Language::getLanguages() as $lang) {
                return $this->existsLocalizedNameInDatabase(
                    $names->stateLanguage[$lang['iso_code']] ?? $names->stateLanguage['en'],
                    (int) $lang['id_lang'],
                    \Tools::getIsset('id_order_state') ? (int) \Tools::getValue('id_order_state') : null
                );
            }
        }

        return false;
    }

    private function existsLocalizedNameInDatabase($name, $idLang, $excludeIdOrderState): bool
    {
        // @phpstan-ignore-next-line
        if (method_exists(\OrderState::class, 'existsLocalizedNameInDatabase')) {
            return \OrderState::existsLocalizedNameInDatabase($name, $idLang, $excludeIdOrderState);
        }

        return (bool) \Db::getInstance()->getValue(
            'SELECT COUNT(*) AS count'
            . ' FROM ' . _DB_PREFIX_ . 'order_state_lang osl'
            . ' INNER JOIN ' . _DB_PREFIX_ . 'order_state os ON (os.`id_order_state` = osl.`id_order_state` AND osl.`id_lang` = ' . $idLang . ')'
            . ' WHERE osl.id_lang = ' . $idLang
            . ' AND osl.name =  \'' . pSQL($name) . '\''
            . ' AND os.deleted = 0'
            . ($excludeIdOrderState ? ' AND osl.id_order_state != ' . $excludeIdOrderState : '')
        );
    }
}
