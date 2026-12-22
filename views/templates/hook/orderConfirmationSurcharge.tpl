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
<script type="text/javascript">
  document.addEventListener("DOMContentLoaded", function (event) {
    $(document).ready(function () {
      {literal}const surchargeTitle = "{/literal}{$surcharge_title|escape:'javascript':'UTF-8'}";
      {literal}const surchargeCost = "{/literal}{$surcharge_cost|escape:'javascript':'UTF-8'}";

      createFrontOfficeSurchargeCost(surchargeTitle, surchargeCost);

      {if $tpay_is_old_presta}
        legacyCreateFrontOfficeSurchargeCost(surchargeTitle, surchargeCost);
      {else}
        createBackOfficeSurchargeCost(surchargeTitle, surchargeCost);
      {/if}

      function createBackOfficeSurchargeCost(surchargeTitle, surchargeCost) {
        const table = $(".order-confirmation-table");
        if (table.find(".line-surcharge").length !== 0) {
          return;
        }
        const orderTotal = table.find(".total-value").first();
        if (orderTotal.length !== 0) {
          const row = $("<tr></tr>").addClass("line-surcharge")
            .append($("<td></td>").text(surchargeTitle))
            .append($("<td></td>").text(surchargeCost));
          orderTotal.before(row);
        }
      }

      function createFrontOfficeSurchargeCost(surchargeTitle, surchargeCost) {
        const table = $("#order-products");
        if (table.find(".line-surcharge").length !== 0) {
          return;
        }
        let targetRow = table.find(".line-shipping").first();
        if (targetRow.length === 0) {
          targetRow = table.find("tfoot tr").last();
        }
        if (targetRow.length !== 0) {
          const cells = targetRow.children("td");
          const labelColspan = cells.first().attr("colspan") || "3";
          const valueColspan = cells.length > 1 ? cells.last().attr("colspan") : null;
          const labelCell = $("<td></td>").attr("colspan", labelColspan).text(surchargeTitle);
          const valueCell = $("<td></td>").text(surchargeCost);
          if (valueColspan) {
            valueCell.attr("colspan", valueColspan);
          }
          const row = $("<tr></tr>").addClass("text-xs-right line-surcharge")
            .append(labelCell)
            .append(valueCell);
          targetRow.before(row);
        }
      }

      function legacyCreateFrontOfficeSurchargeCost(surchargeTitle, surchargeCost) {
        const table = $("#order-items table");
        if (table.find(".line-surcharge").length !== 0) {
          return;
        }
        const orderTotal = table.find(".font-weight-bold").first();
        if (orderTotal.length !== 0) {
          const row = $("<tr></tr>").addClass("line-surcharge")
            .append($("<td></td>").text(surchargeTitle))
            .append($("<td></td>").text(surchargeCost));
          orderTotal.before(row);
        }
      }

    });
  });
</script>
