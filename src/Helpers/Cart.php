<?php

namespace Krokedil\Swedbank\Pay\Helpers;

use Krokedil\Swedbank\Pay\Utility\SettingsUtility;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Transaction\Resource\Request\Transaction as TransactionData;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Resource\PaymentorderMetadata;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Resource\Request\Paymentorder;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Resource\PaymentorderPayeeInfo;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Resource\PaymentorderUrl;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Resource\PaymentorderPayer;
use SwedbankPay\Checkout\WooCommerce\Swedbank_Pay_Api;
use SwedbankPay\Checkout\WooCommerce\Swedbank_Pay_Order_Item;

defined( 'ABSPATH' ) || exit;

/**
 * Class Order
 *
 * This class represents a Swedbank Pay order, providing methods to retrieve and format order details,
 * including items, metadata, payee information, URLs, and payer information.
 * It also provides methods to calculate total amounts and VAT amounts for the order.
 */
class Cart extends PaymentDataHelper {

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Cart constructor.
	 *
	 * Initializes the order with the provided WC order or WC order refund object.
	 * Retrieves the payment gateway and sets the user agent based on the order's customer user agent.
	 *
	 * @param array|null $items Optional. If provided, these items will be used for generating the OrderItemsCollection.
	 */
	public function __construct( ?array $items = null ) {
		$this->formatted_items = $items;
		$this->gateway         = SettingsUtility::get_gateway_class();
		$this->user_agent      = wc_get_user_agent();

		if ( empty( $this->user_agent ) ) {
			$this->user_agent = 'WooCommerce/' . WC()->version;
		}

		$this->settings = get_option( "woocommerce_{$this->gateway->id}_settings", array() );
	}

	/**
	 * Get the payee reference either by creating one, or retrieving it from the session.
	 *
	 * @return string
	 */
	public static function get_payee_reference() {
		$payee_reference = WC()->session->get( 'swedbank_pay_payee_reference' );
		if ( empty( $payee_reference ) ) {
			$payee_reference = swedbank_pay_generate_payee_reference( wp_generate_password( 12, false, false ) );
			WC()->session->set( 'swedbank_pay_payee_reference', $payee_reference );
		}

		return $payee_reference;
	}

	/**
	 * Get the formatted items from the WC order.
	 *
	 * This method retrieves the order lines formatted for Swedbank Pay.
	 *
	 * @return array
	 */
	public function get_formatted_items() {
		$items           = array();
		$formatted_items = swedbank_pay_get_cart_lines();
		foreach ( $formatted_items as $item ) {
			// Swedbank does not allow negative values in any numeric field which will always be the case for WC_Order_Refund unless the row is a discount.
			$items[] = array_map(
				fn( $value ) => is_numeric( $value ) ? ( Swedbank_Pay_Order_Item::TYPE_DISCOUNT === $item[ Swedbank_Pay_Order_Item::FIELD_TYPE ] ? $value : abs( $value ) ) : $value,
				$item
			);

		}

		return $items;
	}

	/**
	 * Get the metadata for the order.
	 *
	 * This method retrieves the metadata for the order, including the order ID.
	 *
	 * @hook swedbank_pay_order_metadata
	 * @return PaymentorderMetadata
	 */
	public function get_metadata() {
		$metadata = ( new PaymentorderMetadata() )->setData( 'order_id', 'order_id' );
		/**
		 * Filters the metadata of the payment order sent to Swedbank Pay.
		 *
		 * @param PaymentorderMetadata $metadata The payment order metadata.
		 * @param Cart                 $helper   The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_metadata', $metadata, $this );
	}

	/**
	 * Get the payee information for the order.
	 *
	 * This method retrieves the payee information, including order reference, payee reference, payee ID, and payee name.
	 *
	 * @return PaymentorderPayeeInfo
	 */
	public function get_payee_info() {
		$payload = array(
			'payeeId'        => $this->gateway->payee_id,
			'payeeReference' =>
				/**
				 * Filters the payee reference of the payment order.
				 *
				 * @param string $payee_reference The payee reference stored in the session for the cart.
				 */
				apply_filters(
					'swedbank_pay_payee_reference',
					self::get_payee_reference(),
				),
			'payeeName'      =>
				/**
				 * Filters the payee name, the name of the store shown in Swedbank Pay.
				 *
				 * @param string $payee_name The payee name. Default the site title.
				 * @param string $gateway_id The ID of the payment gateway.
				 */
				apply_filters(
					'swedbank_pay_payee_name',
					get_bloginfo( 'name' ),
					$this->gateway->id
				),
		);

		$subsite = $this->settings['subsite'] ?? '';
		if ( ! empty( $subsite ) ) {
			$payload['subsite'] = $subsite;
		}

		$payee = new PaymentorderPayeeInfo( $payload );
		/**
		 * Filters the payee information of the payment order sent to Swedbank Pay.
		 *
		 * Can be used to set or override the subsite of the payment order.
		 *
		 * @link https://docs.krokedil.com/swedbank-pay-payment-menu/customization/actions-filters/#set-or-override-the-subsite-for-payment-orders Set or override the subsite for payment orders.
		 * @param PaymentorderPayeeInfo $payee  The payee information.
		 * @param Cart                  $helper The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_payee', $payee, $this );
	}

	/**
	 * Get the URLs for the payment order.
	 *
	 * This method retrieves the URLs for the payment order, including complete URL, cancel URL, callback URL, terms of service URL, and logo URL.
	 *
	 * @hook swedbank_pay_urls
	 * @return PaymentorderUrl
	 */
	public function get_url_data() {
		$payee_reference = self::get_payee_reference();
		$callback_url    = add_query_arg(
			array(
				'type'            => 'inline_embedded',
				'payee_reference' => $payee_reference,
			),
			WC()->api_request_url( get_class( $this->gateway ) )
		);

		$complete_url = $this->gateway->get_return_url();
		$payment_url  = add_query_arg( 'payex-payment-complete', $payee_reference, wc_get_checkout_url() );
		$url_data     = ( new PaymentorderUrl() )
			->setHostUrls(
				Swedbank_Pay_Api::get_host_urls(
					array(
						$complete_url,
						$callback_url,
						$payment_url,
						$this->gateway->terms_url,
						$this->gateway->logo_url,
					)
				)
			)
			->setCompleteUrl( $complete_url )
			->setPaymentUrl( $payment_url )
			->setCallbackUrl( $callback_url )
			->setTermsOfService( $this->gateway->terms_url )
			->setLogoUrl( $this->gateway->logo_url );

		/**
		 * Filters the URLs of the payment order sent to Swedbank Pay, e.g. the complete, callback and terms of service URLs.
		 *
		 * @param PaymentorderUrl $url_data The payment order URLs.
		 * @param Cart            $helper   The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_urls', $url_data, $this );
	}

	/**
	 * Get the payer information for the order.
	 *
	 * This method retrieves the payer information, including payer reference, first name, last name, email, and phone number.
	 * It also checks if the products in the order require shipping and sets the digital products flag accordingly.
	 *
	 * @hook swedbank_pay_payer
	 * @return PaymentorderPayer
	 */
	public function get_payer() {
		$payer = ( new PaymentorderPayer() )
				->setPayerReference( $this->get_customer_uuid() )
				->setFirstName( WC()->customer->get_billing_first_name() )
				->setLastName( WC()->customer->get_billing_last_name() )
				->setEmail( WC()->customer->get_billing_email() )
				->setMsisdn( self::format_phone_number( WC()->customer->get_billing_phone(), WC()->customer->get_billing_country() ) )
				->setCountryCode( WC()->customer->get_billing_country() );

		$needs_shipping = false;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			if ( $product && $product->needs_shipping() ) {
				$needs_shipping = true;
				break;
			}
		}

		if ( ! $needs_shipping ) {
			$payer->setDigitalProducts( true );
		}

		/**
		 * Filters the payer information of the payment order sent to Swedbank Pay.
		 *
		 * @param PaymentorderPayer $payer  The payer information, with the details of the customer.
		 * @param Cart              $helper The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_payer', $payer, $this );
	}

	/**
	 * Get the payment order.
	 *
	 * This method constructs a Paymentorder object with the necessary details for the payment.
	 * It includes operation type, currency, amount, VAT amount, description, user agent, language, product name,
	 * implementation type, URLs, payee information, metadata, and payer information.
	 *
	 * @hook swedbank_pay_payment_order
	 * @param bool $verify Optional. If true, the operation will be set to 'Verify' and amount and VAT amount will not be set. Default is false.
	 * @return Paymentorder
	 */
	public function get_payment_order( $verify = false ) {
		$payment_order = ( new Paymentorder() )
			->setOperation( $verify ? self::OPERATION_VERIFY : self::OPERATION_PURCHASE )
			->setCurrency( get_woocommerce_currency() )
			->setDescription(
				mb_substr(
					/**
					 * Filters the description of the payment order. It is limited to 40 characters.
					 *
					 * @param string $description The description. Default 'Order #{payee reference}'.
					 */
					apply_filters(
						'swedbank_pay_payment_description',
						sprintf(
							/* translators: 1: order id */
							__( 'Order #%1$s', 'swedbank-pay-payment-menu' ),
							self::get_payee_reference()
						)
					),
					0,
					40
				)
			)
			->setUserAgent( $this->user_agent )
			->setLanguage( $this->gateway->culture )
			->setProductName( 'Checkout3' )
			->setImplementation( 'PaymentsOnly' )
			->setDisablePaymentMenu( false )
			->setUrls( $this->get_url_data() )
			->setPayeeInfo( $this->get_payee_info() );

		// The Verify operation does not support amount and vatAmount.
		if ( ! $verify ) {
			$items = $this->get_formatted_items();

			$payment_order->setAmount(
				(int) round(
					/**
					 * Filters the total amount of the payment order, in major units. It is converted to minor units before it is sent to Swedbank Pay.
					 *
					 * @param float    $total The total amount, e.g. 199.95.
					 * @param array    $items The formatted order items.
					 * @param \WC_Cart $cart  The cart.
					 */
					apply_filters(
						'swedbank_pay_order_amount',
						WC()->cart->get_total( 'edit' ),
						$items,
						WC()->cart
					) * 100
				)
			)
			->setVatAmount(
				/**
				 * Filters the total VAT amount of the payment order, in minor units.
				 *
				 * @param int      $vat_amount The VAT amount.
				 * @param array    $items      The formatted order items.
				 * @param \WC_Cart $cart       The cart.
				 */
				apply_filters(
					'swedbank_pay_order_vat',
					$this->calculate_vat_amount( $items ),
					$items,
					WC()->cart
				)
			);

			if ( ! $this->gateway->exclude_order_lines ) {
				$payment_order->setOrderItems( $this->get_order_items() );
			}
		}

		$payment_order->setPayer( $this->get_payer() );

		self::set_client_information( $payment_order ); // Set the client information.

		/**
		 * Filters the payment order sent to Swedbank Pay when a payment is created.
		 *
		 * @param Paymentorder $payment_order The payment order.
		 * @param Cart         $helper        The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_payment_order', $payment_order, $this );
	}

	/**
	 * Get the update payment order object.
	 *
	 * This method constructs a Paymentorder object for updating an existing payment order.
	 *
	 * @hook swedbank_pay_update_payment_order
	 *
	 * @param \WC_Order|null $order The order object to get the order number from if it exists.
	 *
	 * @return Paymentorder
	 */
	public function get_update_payment_order( $order = null ) {
		$items                 = $this->get_formatted_items();
		$this->formatted_items = $items;
		$payment_order         = ( new Paymentorder() )
			->setOperation( 'UpdateOrder' )
			->setAmount(
				(int) round(
					/**
					 * Filters the total amount of the payment order, in major units. It is converted to minor units before it is sent to Swedbank Pay.
					 *
					 * @param float    $total The total amount, e.g. 199.95.
					 * @param array    $items The formatted order items.
					 * @param \WC_Cart $cart  The cart.
					 */
					apply_filters(
						'swedbank_pay_order_amount',
						WC()->cart->get_total( 'edit' ),
						$items,
						WC()->cart
					) * 100
				)
			)
			->setVatAmount(
				/**
				 * Filters the total VAT amount of the payment order, in minor units.
				 *
				 * @param int      $vat_amount The VAT amount.
				 * @param array    $items      The formatted order items.
				 * @param \WC_Cart $cart       The cart.
				 */
				apply_filters(
					'swedbank_pay_order_vat',
					$this->calculate_vat_amount( $items ),
					$items,
					WC()->cart
				)
			);

		if ( ! $this->gateway->exclude_order_lines ) {
			$payment_order->setOrderItems( $this->get_order_items() );
		}

		self::set_client_information( $payment_order ); // Set the client information.

		// If the order is provided, Set the order reference in the payee info to ensure it is updated in Swedbank Pay's system.
		if ( ! empty( $order ) ) {
			$payee_info = $payment_order->getPayeeInfo() ?: new PaymentorderPayeeInfo(); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Safe to use short ternary here.
			$payee_info->setOrderReference( $order->get_order_number() );
			$payment_order->setPayeeInfo(
				/**
				 * Filters the payee information of the payment order sent to Swedbank Pay.
				 *
				 * Can be used to set or override the subsite of the payment order.
				 *
				 * @link https://docs.krokedil.com/swedbank-pay-payment-menu/customization/actions-filters/#set-or-override-the-subsite-for-payment-orders Set or override the subsite for payment orders.
				 * @param PaymentorderPayeeInfo $payee  The payee information.
				 * @param Cart                  $helper The cart helper building the payment data.
				 */
				apply_filters( 'swedbank_pay_payee', $payee_info, $this )
			);
		}

		/**
		 * Filters the payment order sent to Swedbank Pay when the payment is updated with the current cart.
		 *
		 * @param Paymentorder $payment_order The payment order.
		 * @param Cart         $helper        The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_update_payment_order', $payment_order, $this );
	}

	/**
	 * Get the transaction data for the order.
	 *
	 * This method constructs a TransactionData object with the necessary details for the transaction.
	 * It includes amount, VAT amount, description, payee reference, and order items.
	 *
	 * @hook swedbank_pay_transaction_data
	 * @return TransactionData
	 */
	public function get_transaction_data() {
		$items = $this->get_formatted_items();

		$transaction_data = ( new TransactionData() )
			->setAmount( $this->calculate_total_amount( $items ) )
			->setVatAmount( $this->calculate_vat_amount( $items ) )
			->setPayeeReference( self::get_payee_reference() );

		if ( ! $this->gateway->exclude_order_lines ) {
			$transaction_data->setOrderItems( $this->get_order_items() );
		}

		/**
		 * Filters the transaction data sent to Swedbank Pay.
		 *
		 * @param TransactionData $transaction_data The transaction data.
		 * @param Cart            $helper           The cart helper building the payment data.
		 */
		return apply_filters( 'swedbank_pay_transaction_data', $transaction_data, $this );
	}

	/**
	 * Generates a unique customer UUID.
	 *
	 * If the user is logged in, it retrieves the UUID from user meta.
	 * If not, it generates a UUID based on the user's email or a unique ID.
	 *
	 * @return string
	 */
	public function get_customer_uuid() {
		$user_id = WC()->customer->get_id();

		if ( $user_id > 0 ) {
			$payer_reference = get_user_meta( $user_id, '_payex_customer_uuid', true );
			if ( empty( $payer_reference ) ) {
				$payer_reference = $user_id;
				update_user_meta( $user_id, '_payex_customer_uuid', $payer_reference );
			}
		} else {
			$payer_reference = uniqid( WC()->customer->get_email() );
		}

		/**
		 * Filters the payer reference, the reference that identifies the customer in Swedbank Pay.
		 *
		 * @param string|int $payer_reference The payer reference. The user ID for logged in customers, otherwise a unique ID based on the email address.
		 * @param int        $user_id         The user ID of the customer, 0 for guests.
		 */
		return apply_filters( 'swedbank_pay_generate_uuid', $payer_reference, $user_id );
	}
}
