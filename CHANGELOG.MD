# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Security

- Fixed an authorization flaw (IDOR, CWE-639) in the front controllers. `confirmation`,
  `ordererror`, `blik` and `payment` (retry) redirected to the order confirmation page with
  the customer's `secure_key` for any order id taken from the request, and `chargeBlik` acted
  on any `cartId`/`orderIdForTransfer` from the request. A third party could read other
  customers' order confirmations and place orders or create transactions from other customers'
  carts and orders. These endpoints now verify ownership through a signed token or the
  shopper's session before acting.

## [1.15.3]

### Added

- Added warning in plugin configuration screen regarding auto cancel and long booking times for selected payment methods

### Changed

- Updated Tpay OpenAPI SDK to version 2.6.0

### Fixed

- Fixed issue where creating transaction may recalulate totals for existing order
- Fixed issue where description for BLIK payments did not contain order number or payer name

## [1.15.2]

### Fixed
- Fatal error on the storefront (`Unable to retrieve Symfony AppKernel`) in the marketplace
  build of the module. The MBO dependency check now only runs while an admin controller is
  handling the request, and no longer crashes the whole shop if the Symfony router can't be
  built.
- Prevent automatic transaction cancellation from breaking checkout when frontend execution is enabled.
 
### Changed
- Payment channels list is cached for 15 minutes (per environment and merchant account) instead of being fetched from
  the API on every render of the payment options; saving the module settings clears the cache.
  When the channels request fails (rate limit, outage) the last known list (up to 24 h) is used,
  so the payment options stay in the checkout.
- Hides Tpay transaction status widget from success page for cards payments.
- Removed unused CSS import for `tabler-icons`

## [1.15.1]

### Fixed
- Change a key

## [1.15.0]

### Fixed
- Module is validable by PrestaShop Validator

## [1.14.7]

### Added

- Currency to notification
- Adjusting new design for WCAG

## [1.14.6]

### Fixed

- Issue with additional payment surcharge on Prestashop 9+ (use of removed price formater)

## [1.14.5]

### Added

- ClientId in userAgent suffix

## [1.14.4]

### Changed

- Reduced response size for BLIK status check

## [1.14.3]

### Fixed

- Prevent showing "failed to pay with tpay" on success page when non tpay payment method is used

## [1.14.2]

### Added

- Retry payment on transaction error
- Partially paid orders support

### Fixed
- Update transactionId in Blik payment response to support retry

## [1.14.1]

### Added

- Validation of `phone`, `address`, `city`, and `code` fields using Tpay SDK classes

## [1.14.0]

### Added

- Notification amount validation
- Test notification detection

## [1.13.3]

### Changed

- New SDK notifications support

## [1.13.2]

### Fixed

- TranslatorInterface type for shop version 1.7.7

## [1.13.1]

### Added

- Validation for notification request

## [1.13.0]

### Added

- Blik BNPL as separate option

## [1.12.4]

### Fixed

- Translations for older version

## [1.12.3]

### Fixed

- Validation for IPv6

## [1.12.2]

### Fixed

- Resolved issue introduced in 1.12.1

## [1.12.1]

### Changed

- Enforced length limit (trimming) on UserAgent field sent to payment gateway

## [1.12.0]

### Changed

- Using new translations

## [1.11.2]

### Changed

- Increased callback urls length

## [1.11.1]

### Fixed

- Invalid customer name passed to payments backend

## [1.11.0]

### Added

- New translations to refunds errors
- New fields in payer

### Changed

- Success page for cards payment

### Fixed

- Blik lvl0 payment after declined payment by card on site
- Wrong condition in Admin.php
- Loading animation
- Typo in settings title

## [1.10.6]

### Fixed

- Support for Prestashop 9.0

## [1.10.5]

### Added

- Option to automatically cancel payment pending orders after selected number of days

## [1.10.4]

### Fixed

- Presta version recognition
- Payment error page fallback to recover payment

## [1.10.3]

### Fixed

- issue with placing order when Friendly URL disabled

## [1.10.2]

### Added

- Improved BLIK lvl0 visuals

### Fixed

- BLIK code validation issues

## [1.10.1]

### Fixed

- Handling checkout when accept TOS checkbox is disabled

## [1.10.0]

### Added

- Improve transaction save

## [1.9.10]

### Fixed

- Fixed card form submitting

## [1.9.9]

### Fixed

- Fixed translations
- Fixed bank widget lang

## [1.9.8]

### Fixed

- Fixed bank widget choose feature

## [1.9.7]

### Fixed

- Commented out unnecessary JS that caused problems on various themes
- Provide lang parameter to transaction

## [1.9.6]

### Added

- Added installment simulator
- Added reset function

### Fixed

- Fixed payment terms info

## [1.9.5]

### Added

- Added custom order for banks and generic payments

### Fixed

- Fixed admin notification

## [1.9.4]

### Fixed

- Fixed package version info

## [1.9.3]

### Added

- Added browser check

## [1.9.2]

### Fixed

- Adapt plugin to an older version of Prestashop

## [1.9.1]

### Added

- Added regulations in english

## [1.9.0]

### Added

- Added generic payment method
- Added a widget view switch

---

### Fixed

- Fixed button view for card and blik
- Fixed blik code validation

## [1.8.5]

### Added

- Added information about the notification address

---

### Fixed

- Fixed secure code validation
- Fixed cache storage
- Fixed uninstallation process

## [1.8.4]

### Fixed

- PHP >7.1 compatibility fixed
- Fixed installation to other language versions Prestashop

## [1.8.3]

### Fixed

- Fixed notification

## [1.8.2]

### Added

- Payment method Pekao Raty

---

### Fixed

- Fix hook
- Fixed translations
- Paypo and installments fix
- Fixed exception logging

## [1.8.1]

### Fixed

- Prestashop >1.7 compatibility fixed
- Parametr CRC fixed

## [1.8]

### Added

- Initial release
