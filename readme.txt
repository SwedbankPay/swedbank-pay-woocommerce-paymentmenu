=== Swedbank Pay Payment Menu ===
Contributors: swedbankpay
Tags: ecommerce, swedbank, payex, payment gateway, woocommerce
Requires at least: 5.3
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 5.5.1
WC tested up to: 11.3.2
Stable tag: 4.9.1
License: Apache License 2.0
License URI: http://www.apache.org/licenses/LICENSE-2.0

This plugin provides the Swedbank Pay Payment Menu for WooCommerce.

== Description ==

Swedbank Pay Payments Gateway for WooCommerce. We support the following methods through our plugin:

* Credit and Debit cards (Visa, Mastercard, Visa Electron, Maestro, American Express, Dancard, among others).
* Invoice (Sweden and Norway)
* CreditAccount (Sweden)
* Swish (Sweden)
* Vipps (Norway)
* MobilePay (Denmark and Finland)
* Trustly
* Apple Pay
* Click to Pay
* Google Pay

** Google Pay, American Express and Dancard requires separate agreement with each issuer. Please contact us for more information.

You can contact us through here, https://www.swedbankpay.com/woocommerce.


##Who are we?
Swedbank Pay is one of Europe’s largest payment service providers handling 3,5    billion transactions every year with world class availability due to state of the art technology. With Swedbank Pay Payment Menu you will get access to a wide range of payment methods, both global ones as well as the Scandinavian – All in one single agreement from one single provider.

##Broad & Scalable offering!
Swedbank Pay Payment Menu offers a sleek payment window covering any payment method you may need to address the Scandinavian market. If you expand your business to other countries or other environments such as in-store or in-app we have the solutions for you.

##Local knowledge!
We have local representation in all Scandinavian countries to ensure local expertise. If you need any help our competent merchant support will assist you.

== Changelog ==

[See changelog for all versions](https://raw.githubusercontent.com/SwedbankPay/swedbank-pay-woocommerce-paymentmenu/main/changelog.txt).

== Screenshots ==

- Configuration
- Checkout
- Payment page

== Installation ==
After you have completed the installation of our plugin, it is now time to start configuring and connecting the plugin towards our services.

If you have an active agreement with us already, you can then use the hyperlinks underneath the fields "Payee ID" and "Access Token" to retrieve and generate these values. Payee ID is used to designate and identify the account that the plugin should report the transaction to and the access token will validate that you have the authority to make transactions for that account. You are only required to do this once during the setup.

If you are in the process of becoming a customer or simply curious about how our services work, feel free to use the generic details below so that you can generate our selection and make transactions.

**PayeeId:**
6bbb4542-f42d-49b6-a481-2af773d42719

**Access token:**
711d04061a42ed2b83d978c0a2215e5f6499040698576dc61b18d0551199116d

You can find information about our cards and other methods here,
https://developer.swedbankpay.com/resources/test-data

* Please note that in order to fully test our service for invoice, a valid BankID user needs to be configured in their development sandbox.




*After performing the tasks above, it is now time to finalize the configuration.*

**Description** - Use this field to describe what methods are available to your customer through our services.

**Language** - Decide which language you would like to be the default. Currently there is support Swedish, Norweigan, Danish, Finnish and English. We always offer every payer the option of choosing any of the other supported languages during the payment process so your default will not hinder them from finalizing their transaction.

**Instant Capture** - Be aware that Captures on orders are only allowed to be made if, you as the Merchant have fulfilled your end of the transaction. For physical products, that means when the order is shipped out to the customer. For digital products or services, you are allowed to use this feature but the responsibility to follow the laws and regulations presented by local and global authorities.

**Terms of Service** - Provide us with an URL that contains a PDF or similar resource containing your conditions.

**LogoUrl** - Provide us with an URL that contains a .PNG or .JPG with your logotype.

You are now done with configuring our plugin.

= Minimum Requirements =
* PHP 7.4 or greater is recommended
* WooCommerce 5 or greater is recommended

== Upgrade Notice ==
= 1.2.0 =
Please update to version 1.2.0.

== Changelog ==
= 2026.12.14    - version 4.9.1 =
* Tweak         - The Payment Menu payment method is now always called "Swedbank Pay" in the classic and the block checkout, and therefore also in order emails, on the thank-you page and in My Account, followed by the payment instrument where it is known, for example "Swedbank Pay (Card)". The Title setting has been removed.
* Tweak         - Invoice and Installment account now show the Swedbank Pay icon in the checkout, and PaywerkBnpl is titled "Pay later" with its own icon.
* Fix           - The "Exclude Order Lines" setting now also applies to captures, refunds and Seamless Menu cart updates, not only to the creation of the payment, so these no longer fail when order lines do not pass Swedbank Pay's validation.

= 2026.11.30    - version 4.9.0 =
* Feature       - The Swedbank Pay payment methods in the checkout now show an icon after the title, in both the classic and the block checkout. The icon can be changed with the `swedbank_pay_payment_method_icon_url` filter.
* Enhancement   - The requests sent to Swedbank Pay now include the WordPress, WooCommerce and plugin versions and the site URL. The User-Agent can be changed with the `swedbank_pay_user_agent` filter.
* Enhancement   - General improvements.

= 2026.11.02    - version 4.8.1 =
* Enhancement   - The order notes added by the plugin now say what triggered them, such as a callback, the order received page or an action in the order admin, and how the order status changed. A note is also added when a payment notification is skipped, for example because the order is already paid.
* Fix           - Fixed an issue where a cancelled order could be reopened and set to Processing by a late or repeated payment notification, which reduced the stock again and sent the customer another order confirmation. An order is no longer marked as paid when its payment has been cancelled, aborted, failed or reversed in Swedbank Pay.

= 2026.10.26    - version 4.8.0 =
* Feature       - Added the "Overlay Menu" checkout flow, which displays the Swedbank Pay payment menu over the checkout page so customers can pay without leaving the store.
* Fix           - Viewing the WooCommerce system status report no longer writes a PHP deprecation notice to the error log when a logged request has no error message.

= 2026.10.12    - version 4.7.1 =
* Fix           - Setting an order's status to Refunded now refunds the payment at Swedbank Pay, including what is left on a partly refunded order. It can be turned off with the new "Refund on status change" setting.
* Fix           - Fixed an issue where an order was marked as paid when its order received page was opened, even if the customer had not paid. The order is now only marked as paid once Swedbank Pay has confirmed the payment.
* Fix           - Fixed an issue where unticking the "Logging" setting did not stop the plugin from writing to its log. Requests and callbacks are no longer logged once the setting is turned off.
* Fix           - Removed the "Detailed logging" setting, which had no effect on what was logged.

= 2026.10.05    - version 4.7.0 =
* Feature       - Added support for refunds that Swedbank Pay confirms after a delay, such as Banklink refunds in the Baltics. The refund is registered in WooCommerce right away, and the order is put on hold if Swedbank Pay later turns the refund down or never confirms it.
* Feature       - Added a check that limits the separate instruments to the ones activated on the Swedbank Pay account, so a payment method that is not activated can no longer be enabled or offered at checkout.
* Fix           - Fixed an issue in the Seamless Menu checkout where a change of billing country was not passed on to Swedbank Pay, so payment methods that depend on the shopper's country, such as Pay later, could be offered or hidden based on the country the checkout started with.
* Fix           - Fixed an issue where a refund of less than 1 in the store currency, for example 0.50 EUR, was rejected with "Amount must be positive.", and where a refunded line of exactly 0.01 was left out of the refund.
* Fix           - Fixed an issue where a full refund reported by Swedbank Pay in a callback could make the plugin try to refund the order a second time.
* Fix           - Fixed an issue where the checkout flow setting could still be changed to Seamless Menu on a store using the Block Checkout, which only supports Redirect Menu.

= 2026.09.28    - version 4.6.3 =
* Enhancement   - Added a new `swedbank_pay_transaction_description` filter for changing the description sent to Swedbank Pay with a capture, cancellation or refund.
* Enhancement   - Shoppers now see a generic error message when a Swedbank Pay payment fails, instead of the raw API error with internal field names. The full error is still recorded in the plugin log.
* Fix           - Fixed an issue where the checkout could not be started when the payment order description exceeded Swedbank Pay's 40-character limit, for example after being extended through the `swedbank_pay_payment_description` filter.
* Fix           - Fixed an issue where refunding an order by entering an amount, rather than selecting line items, was rejected by Swedbank Pay on any order that included VAT.
* Fix           - Fixed an issue where the record of already refunded items was stored with duplicated rows and inflated quantities, which made the quantities offered for a later refund of the same order wrong.
* Fix           - Fixed an issue where the shipping cost was left out of a refund, so the shipping was never returned to the customer even though WooCommerce showed the order as refunded.
* Fix           - Fixed an issue where the shipping and fee amounts could not be entered on the order screen when taxes were enabled, which made it impossible to refund the shipping cost.

= 2026.09.21    - version 4.6.2 =
* Enhancement   - Added a new `swedbank_pay_culture` filter for overriding the checkout language.
* Fix           - Fixed an issue in the inline embedded checkout where placing an order could abort a payment that was already in progress, leaving the order on Pending payment after the customer had paid.
* Fix           - Fixed an issue where capturing, cancelling or refunding an order paid with a separate instrument stopped working after the checkout flow was changed to Seamless Menu, leaving the order status change unprocessed without any error.
* Fix           - Fixed an issue where the callback for a captured or refunded payment was logged as a failure, because the payment was looked up by its authorization instead of by the transaction the callback was about.
* Fix           - Fixed an issue where cancelling an order added an order note that ended in an empty transaction number, making the cancellation harder to match against the merchant portal.
* Fix           - Fixed an issue where a failed API request logged only the base URL and an empty response.

= 2026.08.18    - version 4.6.1 =
* Tweak         - Updated the link in the WooCommerce order admin leading to the payment order in the Swedbank Pay merchant portal.
* Fix           - Fixed a fatal error ("Division by zero") that occurred when performing a partial refund by amount from the WooCommerce order admin without specifying a quantity on the order line.
* Fix           - Fixed an issue in seamless checkout where a completed payment could be left unreconciled and the order cancelled, because a failed update replaced the payment order without aborting it first.

= 2026.06.11    - version 4.6.0 =
* Feature       - Updated the Swedbank Pay PHP SDK to version 6.3.0.
* Enhancement   - Added a new "Support" tab in plugin settings with quick access to help links and support resources.
* Tweak         - Removed the plugin's dependency on the PHP BCMath extension.
* Tweak         - Removed the "Language" plugin setting; checkout language is now automatically determined from the current WordPress locale.
* Tweak         - Added country code to order creation requests sent to Swedbank Pay.
* Fix           - Fixed the "Cancel Payment" button in the order admin, which showed an error and left the order uncancelled even though the payment had already been cancelled with Swedbank Pay. Cancellations now complete correctly, mark the order as cancelled, and record the outcome as an order note.
* Fix           - Fixed an issue where the description field was not displayed at checkout.
* Fix           - Fixed an issue where the split instrument setting was not being saved.
* Fix           - Fixed an issue where the reference sent to Swedbank Pay could differ between the redirect and seamless flows.
* Fix           - Fixed an "Undefined array key" PHP warning. 

= 2026.06.02    - version 4.5.0 =
* Feature       - Added a 'Subsite' setting for split settlement with Swedbank Pay. Requires a prior agreement with Swedbank Pay.
* Fix           - Fixed an issue where error messages were not shown on the settings page.

= 2026.05.26    - version 4.4.2 =
* Fix           - Resolved an "undefined array key" PHP warning.
* Tweak         - Removed the plugin's dependency on the PHP BCMath extension.
* Tweak         - Removed the "Language" setting. The checkout language is now automatically derived from the current WordPress locale.

= 2026.04.27    - version 4.4.1 =
* Fix           - Fixed an issue where automatic capture was sometimes used even when disabled in the plugin settings.
* Fix           - Corrected the Trustly label on the settings page.
* Tweak         - Added the 'Payee Reference' field to the admin order metabox.

= 2026.03.23    - version 4.4.0 =
* Feature       - Added support for splitting the payment methods from Swedbank Pay into separate payment methods in WooCommerce. Currently only supported for the redirect flow.
* Fix           - The selected language setting is now also used for the 'Seamless Menu' checkout flow.
* Tweak         - Changed the default API base URL from payex.com to swedbankpay.com. Use the 'swedbank_pay_replace_base_url' filter to opt out.

= 2026.03.16    - version 4.3.4 =
* Enhancement   - Added support for Estonian, Latvian, and Lithuanian.
* Enhancement   - Improved and extended logging, including support for custom log titles, making entries easier to identify.
* Fix           - Phone number input at checkout is now properly sanitized.

= 2026.03.09    - version 4.3.3 =
* Enhancement   - Client information is now sent with payment orders to set platform name, integration module name and version for the payment.
* Enhancement   - Improved error handling by allowing exceptions to propagate to WooCommerce.
* Fix           - Resolved a fatal error that could occur on the 'thank you' page.
* Fix           - When a customer cancels payment for a 'pay for order' order, they are now correctly redirected back to the order payment page.
* Tweak         - Enabled editing of orders that include WooCommerce Subscriptions.

= 2026.02.11    - version 4.3.2 =
* Enhancement   - Updated the code to be inline with WordPress coding standards.
* Enhancement   - Removed the custom database table for transactions, since it was not being used for any functionality other then storing data.
* Fix           - Fixed an issue where the phonenumber was not correctly formatted correctly when paying for an existing order.

= 2025.12.10    - version 4.3.1 =
* Enhancement   - Reduced the amount of requests made to Swedbank Pay when the customer gets to the thankyou page for an order that could happen in some cases.
* Fix           - Fixed an issue where some payments would automatically be set to Completed in WooCommerce when the callback from Swedbank Pay was processed for some payment methods.
* Fix           - Fixed an issue where the overlay from WooCommerce would cover some modal windows shown by Swedbank Pay during the checkout when using the Seamless Menu checkout flow.
* Fix           - Fixed an issue where the description for shipping methods was not included in the order lines sent to Swedbank Pay.

= 2025.12.02    - version 4.3.0 =
* Feature       - Added a new checkout flow, Seamless Menu, which provides a more integrated payment experience within the WooCommerce checkout page.
* Feature       - Added an option to automatically capture the payment when the order is marked as Completed in WooCommerce. This can be toggled in the plugin settings. Note, you can still manually capture payments if needed through the metabox action buttons.
* Feature       - Added an option to automatically cancel the payment when the order is marked as Cancelled in WooCommerce. This can be toggled in the plugin settings. Note, you can still manually cancel payments if needed through the metabox action buttons.
* Tweak         - Replaced jquery-blockui with wc-jquery-blockui for eligible WooCommerce versions.
* Tweak         - Added UTM parameters in support form link for better tracking of support requests.

= 2025.10.23    - version 4.2.1 =
* Tweak         - Replaced the internal support form page with a direct link to the external website's support page.

= 2025.10.16    - version 4.2.0 =
* Tweak         - Refund processing has been optimized for improved speed and reliability.
* Tweak         - IP address validation has been removed and replaced with a new mechanism that validates callback data, preventing valid callbacks from being incorrectly rejected.
* Fix           - API requests no longer fail when the order line's description is too long. The item name is now used and trimmed if it exceeds the allowed length.
* Fix           - Admin scripts now load only on Swedbank Pay orders, preventing read-only fields on other orders.
* Fix           - Fixed a critical error when cancelling or refunding an order.

= 2025.09.30    - version 4.1.1 =
* Tweak         - This version include no changes, only modifications to the changelog.

= 2025.09.30    - version 4.1.0 =
* Feature       - Added support for WooCommerce Subscriptions.
* Tweak         - The order status is now determined directly by WooCommerce. Previously, an authorized order was set to "on-hold".
* Tweak         - A captured order will now be set to "completed" instead of the previous "processing" status.

= 2025.09.02    - version 4.0.1 =
* Fix           - Update files included in the release.

= 2025.09.01    - version 4.0.0 =
* Feature       - Added support for the WooCommerce Action Scheduler.
* Feature       - Added setting to exclude order lines from the payment request to improve compatibility gift cards.
* Feature       - Improved tracing and logging of errors for easier troubleshooting.
* Feature       - Added an entry in the system report for encountered errors, and the plugin settings.
* Feature       - Added PHP scoping for prevent dependencies conflict with other plugins or themes.
* Fix           - Addressed various PHP warnings.
* Fix           - Addressed warning related to referencing text domain before loaded.
