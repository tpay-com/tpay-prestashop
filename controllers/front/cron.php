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

use Tpay\Util\Cache;
use Tpay\Util\Container;
use Tpay\Util\CronGuard;
use Tpay\Util\Helper;

class TpayCronModuleFrontController extends ModuleFrontController
{
    /** @var bool If set to true, will be redirected to authentication page */
    public $auth = false;

    /** @var bool */
    public $ajax = true;

    public function display()
    {
        $isCli = Tools::isPHPCLI();
        $active = (bool) Helper::getMultistoreConfigurationValue('TPAY_AUTO_CANCEL_ACTIVE');
        $frontendRun = (bool) Helper::getMultistoreConfigurationValue('TPAY_AUTO_CANCEL_FRONTEND_RUN');

        if (!$active || (!$frontendRun && !$isCli)) {
            header('HTTP/1.1 403 Forbidden', true, 403);
            $this->ajaxRender((string) json_encode(['error' => 'Forbidden call.']));
            exit;
        }

        $shopId = isset($this->context->shop) ? (int) $this->context->shop->id : 0;
        if (!$isCli) {
            $token = Tools::getValue(CronGuard::TOKEN_PARAM, '');
            if (!CronGuard::isTokenValid($shopId, $token)) {
                header('HTTP/1.1 403 Forbidden', true, 403);
                $this->ajaxRender((string) json_encode(['error' => 'Forbidden call.']));
                exit;
            }

            $lockKey = 'auto-cancel-' . $shopId . '-' . (new DateTime())->format('Y-m-d');
            if (!Cache::add($lockKey, '1', 86400)) {
                $this->ajaxRender('[]');

                return;
            }
        }

        $autoCancel = Container::getInstance()->get('tpay.services.auto_cancel');
        $autoCancel->cancelTransactions();

        $this->ajaxRender('[]');
    }
}
