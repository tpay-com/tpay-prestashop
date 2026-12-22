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
function CardPayment(url, pubkey)
{
    this.url = url;
    this.pubkey = pubkey;
    $("#card_payment_form").attr("action", url);

    var numberInput = $('#card_number'),
        expiryInput = $('#expiry_date'),
        cvcInput = $('#cvc'),
        termsOfServiceInput = $('input[name="conditions_to_approve[terms-and-conditions]"]');
    const TRIGGER_EVENTS = 'input change blur';

    function SubmitPayment()
    {
        let cardRedirectType = document.querySelector('input[name=redirect_type]');
        if (cardRedirectType && cardRedirectType.value === 'redirect'){
            $('#card_payment_form').submit();
            return;
        }

        const selectedSavedCard = [...document.querySelectorAll('input[name=savedId]')].find(
            card => card.checked && card.value !== '0' && card.id !== 'newCard'
        );
        if (selectedSavedCard) {
            $("#payment-confirmation button").fadeOut();
            $(".tpay-card-wrapper .tpay-preload").fadeIn();
            numberInput.val('');
            expiryInput.val('');
            cvcInput.val('');
            $('#card_payment_form').submit();
            return;
        }

        if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') {
            setWrong(numberInput);
            return;
        }

        var cardNumber = numberInput.val().replace(/\s/g, ''),
            cd = cardNumber + '|' + expiryInput.val()
	            .replace(/\s/g, '') + '|' + cvcInput.val().replace(/\s/g, '') + '|' + document.location.origin,
            encrypt = new JSEncrypt(),
            decoded = Base64.decode(pubkey),
            encrypted;
        encrypt.setPublicKey(decoded);
        encrypted = encrypt.encrypt(cd);
        if (!encrypted) {
            setWrong(numberInput);
            return;
        }
        $("#payment-confirmation button").fadeOut();
        $(".tpay-card-wrapper .tpay-preload").fadeIn();
        $("#carddata").val(encrypted);
        $("#card_vendor").val($.payment.cardType(cardNumber));
        $("#card_short_code").val(cardNumber.substr(-4));

        numberInput.val('');
        expiryInput.val('');
        cvcInput.val('');

        // the shop identifies a saved card by itself
        $('#card_payment_form').submit();

    }

    function setWrong(elem)
    {
        elem.addClass('wrong').removeClass('valid');
    }

    function setValid(elem)
    {
        elem.addClass('valid').removeClass('wrong');
    }


	function checkValidate(elem, state)
	{
		elem.addClass('valid');
		elem.removeClass('wrong');

		if(!state) {
			elem.addClass('wrong');
			elem.removeClass('valid');
		}
	}


    function validateCcNumber($elem)
    {
        var isValid = false,
            ccNumber = $.payment.formatCardNumber($elem.val()),
            supported = ['mastercard', 'maestro', 'visa'],
            type = $.payment.cardType(ccNumber),
            notValidNote = $('#info_msg_not_valid'),
            cardTypeHolder = $('.tpay-card-icon'),
            notSupportedNote = $('#info_msg_not_supported');
        $elem.val($.payment.formatCardNumber($elem.val()));
        cardTypeHolder.attr('class', 'tpay-card-icon');
        if (supported.indexOf(type) < 0 && type !== null && ccNumber.length > 1) {
            showElem(notSupportedNote);
            hideElem(notValidNote);
            setWrong($elem);
        } else if (supported.indexOf(type) > -1 && $.payment.validateCardNumber(ccNumber)) {
            setValid($elem);
            hideElem(notSupportedNote);
            hideElem(notValidNote);
            isValid = true;
        } else if (ccNumber.length < 4) {
            hideElem(notSupportedNote);
            hideElem(notValidNote);
            setWrong($elem);
        } else {
            setWrong($elem);
            showElem(notValidNote);
            hideElem(notSupportedNote);
        }
        if (type !== '') {
            cardTypeHolder.addClass('tpay-' + type + '-icon');
        }

        return isValid;
    }

    function hideElem($elem)
    {
        $elem.css('display', 'none');
    }

    function showElem($elem)
    {
        $elem.css('display', 'block');
    }

    function validateExpiryDate($elem)
    {
        var isValid = false, expiration;
        $elem.val($.payment.formatExpiry($elem.val()));
        expiration = $elem.payment('cardExpiryVal');
        if (!$.payment.validateCardExpiry(expiration.month, expiration.year)) {
            setWrong($elem);
        } else {
            setValid($elem);
            isValid = true;
        }

        return isValid;
    }

    function validateCvc($elem)
    {
        var isValid = false;
        if (!$.payment.validateCardCVC($elem.val(), $.payment.cardType(numberInput.val().replace(/\s/g, '')))) {
            setWrong($elem);
        } else {
            setValid($elem);
            isValid = true;
        }

        return isValid;
    }


	function validateClause(element) {
		let isValid;

		const notValidCause = $('#info_msg_cause');

        if (0 === element.length) {
            isValid = true;
        } else {
            isValid = element.is(':checked');
        }

		if(!isValid) {
			showElem(notValidCause);
			setWrong(element);
			checkValidate(element, false);
		} else {
			hideElem(notValidCause);
			setValid(element);
			checkValidate(element, true);
		}

		return isValid;
	}

    function checkForm()
    {
        const savedCards = document.querySelectorAll('input[name=savedId]');
        let cardRedirectType = document.querySelector('input[name=redirect_type]');
        if (cardRedirectType && cardRedirectType.value === 'redirect'){
            return validateClause(termsOfServiceInput);
        }
        const selectedSavedCard = [...savedCards].find(card => card.checked && card.value !== '0' && card.id !== 'newCard');
        let isValidForm = false;
        if (
	        (
				validateCcNumber(numberInput) &&
				validateExpiryDate(expiryInput) &&
				validateCvc(cvcInput) &&
				validateClause(termsOfServiceInput)
	        ) ||
	        (
		        validateClause(termsOfServiceInput) &&
                selectedSavedCard
	        )
        ) {
            isValidForm = true;
        }

        return isValidForm;
    }

    function isCardContainerChosen(e)
    {
        var cardContainer = $('#card_payment_form').parents('div').eq(1);

        if (!cardContainer.is(':visible')){
            return false;
        }

        e.preventDefault();
        e.stopPropagation();

        return true;
    }

    $('#payment-confirmation button').click(function (e) {
        if(isCardContainerChosen(e) && checkForm()) {
            SubmitPayment();
		}
    });

    numberInput.on(TRIGGER_EVENTS, function () {
        validateCcNumber($(this));
    });

    expiryInput.on(TRIGGER_EVENTS, function () {
        validateExpiryDate($(this));
    });

    cvcInput.on(TRIGGER_EVENTS, function () {
        validateCvc($(this));
    });

    let input = document.querySelector('input[name="conditions_to_approve[terms-and-conditions]"]');
    if (null !== input) {
        input.addEventListener('click', (e) => {
            validateClause(termsOfServiceInput);
        })
    }
}

//// Card init
document.addEventListener("DOMContentLoaded", function (e) {
    const savedCards = document.querySelector('input[name=savedId]');
    const newCardForm = document.querySelector('.tpay-card-new');

    if (savedCards !== null) {
        savedCards.checked = true;

        handleCardForm(newCardForm);
        handleCardFormNewCard(newCardForm);
    }
});

function handleCardForm(newCardForm)
{
    const savedCards = document.querySelectorAll('input[name=savedId]');
    const separatorLine = document.querySelector('.separator-line');

    if (savedCards && newCardForm) {
        for (const card of savedCards) {
            if (card.id === 'newCard' || card.value === '0') {
                continue;
            }
            card.addEventListener('click', (e) => {
                newCardForm.classList.remove('tpay-fadeIn');
                newCardForm.classList.add('tpay-fadeOut');
                if (separatorLine) {
                    separatorLine.style.display = 'none';
                }
            }, false);
        }
    }

}

function handleCardFormNewCard(newCardForm)
{
    const btn = document.querySelector('#newCard');
    const separatorLine = document.querySelector('.separator-line');

    if (btn !== null && newCardForm) {
        btn.addEventListener("click", (e) => {
            newCardForm.classList.remove('tpay-fadeOut');
            newCardForm.classList.add('tpay-fadeIn');
            if (separatorLine) {
                separatorLine.style.display = 'block';
            }
        });
    }
}

$('body').on('click', '[data-link-action=delete-credit-card]', function () {
    const action = $(this).attr('href');
    const id = $(this).attr('data-id');
    const token = $(this).attr('data-token');
    handleCardFormRemove(action, id, token);

    return false;
});

function handleCardFormRemove(action, id, token)
{
    $.ajax({
        type: 'POST',
        cache: false,
        dataType: "json",
        url: action,
        data: {
            'id': id,
            'token': token
        },
        success: function (jsonData) {
            if (jsonData['results'] === 'success') {
                $('[data-card-id=' + id + ']').hide();
            } else {
            }
        }
    });
}
