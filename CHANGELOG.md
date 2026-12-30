# Changelog

## [[1.3.1]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.3.1)

### Fixed

- A returning payment is now always recorded against the order it was created for, and only when the payment reference, order number, amount and currency reported by the payment gateway match that order. If they do not match, or the order was changed after the payment was started, the order is not marked as paid, it keeps its status and the shopper is shown the payment failed page.
- When the payment gateway confirms a payment that is not recorded, the order now gets a note in its history (the customer is not notified), the transaction report shows it with the status n-genius-Review, and an entry is written to the log even when debug logging is off. This also covers a shopper who starts the payment again and then pays on the earlier payment page.
- An order is no longer recorded twice when its return link is opened several times at once, or at the same moment as the scheduled task.
- A new payment can no longer be started for an order whose payment already has an outcome, so the payment details of a paid order are not replaced.
- A shopper who returns from a payment for one order while another unpaid order is in progress keeps the cart of the unpaid order.
- Choosing Continue Shopping on the hosted payment page now returns the shopper to the store with their cart and login kept, instead of an empty cart.

## [[1.3.0]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.3.0)

### Added

- KSA wallet support, including Samsung Pay and masked virtual PAN reporting.
- Separate UAE and KSA onboarding links in the plugin settings.
- AFT international data settings, with recipient details collected at checkout.
- Void support for authorised SAR orders.

### Security

- Important security update: we recommend that all merchants update.

### Changed

- Compatibility with PHP 8.4 and N-Genius common library 1.4.2, which limits how long the plugin waits for the payment gateway to connect (10 seconds) and to reply (30 seconds).
- Voiding, capturing, refunding, sending or cancelling a Pay by Link and updating an order amount now require modify permission for the extension.
- An order amount can only be updated to a positive value, and only before a Pay by Link has been sent for the order.
- China UnionPay refunds that are awaiting confirmation are now shown as requested, and stock is only returned once a refund is confirmed.
- The saved API key is no longer shown on the settings page. Leave the field blank to keep the saved key, or enter a new key to replace it.

### Fixed

- Repeated upgrades no longer fail on existing database columns.
- Voiding an already voided order now shows a notice instead of sending a second request.
- Refunds now show a clear error when the order status cannot be retrieved.
- Corrected pagination on the transaction report.
- Refunds that the payment gateway did not confirm are no longer recorded as refunded.
- Transaction report filters and payment return links containing special characters are now handled correctly.
- A payment status reply that cannot be read, or a payment reference the payment gateway does not recognise, now shows the shopper a "Payment not yet confirmed" page and leaves the order pending instead of showing an error page.
- Shoppers who return while a payment is still in progress no longer have the order marked as failed; the order stays pending until the outcome is known.
- The cron now skips an order whose payment status cannot be read or is answered with an error, leaves it pending for a later run and carries on with the remaining orders.
- Voids, captures and refunds now show a clear error when the payment gateway cannot be reached, the access token cannot be retrieved or the payment gateway reply is empty or unreadable.
- Captures that the payment gateway did not confirm are no longer recorded as captured.
- The order transaction tab now loads when the payment status cannot be retrieved.
- Saving the settings now shows a confirmation message.
- The Cancel PBL button is now only offered for orders that were sent as a Pay by Link.
- Opening the payment return link again for an order whose outcome is already recorded no longer adds a second history line, reduces stock again or notifies the customer again.
- Payments, captures and refunds are no longer added to the customer's store credit balance, so a refund can no longer reduce the total of a later order.

## [[1.2.2]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.2.2)

### Fixed

- Continue Shopping Link: The hosted payment page now shows a Continue Shopping link beneath the Pay button, returning the customer to the store home page.

## [[1.2.1]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.2.1)

### Added

- Onboarding Link in Plugin Interface: Added an accessible link within the plugin interface that redirects merchants to the onboarding site for e-commerce payment solutions. The link is prominently placed in the plugin's settings panel, ensuring easy access for merchants to initiate the onboarding process.

## [[1.2.0]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.2.0)

### Added

- Updated to the Network logo.
- Integrated the N-Genius PayByLink feature, allowing customers to pay via a link sent to their email or phone.

### Tested

- Compatibility with N-Genius Common Library v1.3.0.

## [[1.1.2]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.1.2)

### Changed

- Updated the payment method name to “N-Genius Online by Network” for better brand consistency.
- Improve token error message display.

## [[1.1.1]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.1.1)

### Fixed

- Corrected logging issues in the cron process to ensure accurate log entries.
- Fixed number_format() issue on checkout for certain value amounts.

## [[1.1.0]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.1.0)

### Added

- Compatibility tested with OpenCart 4.0.2.3 and PHP 8.1.
- Added mandatory VISA fields to the Order API request body.
- Custom order metadata now sent to N-Genius merchant-defined data.

### Improved

- Enhanced support for China Union Pay and Samsung Pay.
- Improved decimal handling for UGX, XOF, OMR, BHD, and KWD currencies.
- Updated to N-Genius Common Class 1.0.9b.
- Increased request processing speed for N-Genius.

### Fixed

- General bug fixes and improvements.

## [[1.0.3]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.0.3)

### Added

- Compatibility tested with OpenCart 4.0.2.2 and PHP 8.1.
- Initial version for OpenCart 4.

## [[1.0.2]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.0.2)

### Added

- Compatibility tested with OpenCart 3.0.3.8 and PHP 7.4.

### Fixed

- Bug fixes and improvements.

## [[1.0.1]](https://github.com/network-international/ngenius-opencart-plugin/releases/tag/1.0.1)

### Added

- Initial release.
