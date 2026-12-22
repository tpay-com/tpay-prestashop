{**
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
*}
{if isset($surcharge_title)}
    {capture name='tpay_formatted_surcharge'}{displayPrice price=$surcharge_cost currency=$currency->id}{/capture}
    <script>
        $(document).ready(function () {
            const surchargeTitle = "{$surcharge_title|escape:'javascript':'UTF-8'}";
            const surchargeCost = "{$smarty.capture.tpay_formatted_surcharge|escape:'javascript':'UTF-8'}";

            {if $tpay_is_old_presta}
            legacyCreateSurchargeCost(
                surchargeTitle, surchargeCost
            );
            {else}
            createSurchargeCost(
                surchargeTitle, surchargeCost
            );
            {/if}

            function createSurchargeCost(surchargeTitle, surchargeCost) {
                const orderTotal = $("#orderProductsPanel").find("#orderTotal");
                if (orderTotal.length !== 0) {
                    const container = $('<div></div>').addClass('col-sm text-center');
                    const titleParagraph = $('<p></p>')
                        .addClass('text-muted m-0')
                        .append($('<strong></strong>').text(surchargeTitle));
                    const costStrong = $('<strong></strong>').text(surchargeCost);
                    container.append(titleParagraph).append(costStrong);
                    orderTotal.parent().before(container);
                }
            }

            function legacyCreateSurchargeCost(surchargeTitle, surchargeCost) {
                const orderTotal = $(".panel.panel-total tbody #total_order");
                const row = $('<tr></tr>').attr('id', 'total_surcharge')
                    .append($('<td></td>').addClass('text-right').text(surchargeTitle))
                    .append($('<td></td>').addClass('amount text-right nowrap').text(surchargeCost));
                orderTotal.before(row);
            }
        });
    </script>
{/if}
<style>
    .standard-refund-display, .partial-refund-display {
        display: none;
    }
</style>
