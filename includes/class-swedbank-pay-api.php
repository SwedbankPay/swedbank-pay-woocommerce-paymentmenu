<?php
/**
 * Swedbank Pay API class file.
 *
 * @package SwedbankPay\Checkout\WooCommerce
 */

namespace SwedbankPay\Checkout\WooCommerce;

defined( 'ABSPATH' ) || exit;

use WP_Error;
use WC_Log_Levels;
use WC_Order;
use WC_Payment_Gateway;
use Swedbank_Pay_Payment_Gateway_Checkout;
use Krokedil\Swedbank\Pay\Helpers\Order;
use Krokedil\Swedbank\Pay\Helpers\Cart;
use Krokedil\Swedbank\Pay\Utility\ErrorUtility;
use Krokedil\Swedbank\Pay\Utility\LogUtility;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Client\Exception as ClientException;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Data\ResponseInterface as ResponseServiceInterface;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Request\TransactionCapture;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Request\TransactionCancel;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Request\TransactionReversal;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Request\GetPaymentorder;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Resource\Response\PaymentorderResponse;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Transaction\Resource\Request\TransactionObject;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Transaction\Resource\Request\Transaction as TransactionData;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Request\Purchase;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\Resource\PaymentorderObject;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Client\Client;
use KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Request\Verify;

/**
 * Swedbank_Pay_Api Class.
 *
 * @SuppressWarnings(PHPMD.CamelCaseClassName)
 * @SuppressWarnings(PHPMD.CamelCaseMethodName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 * @SuppressWarnings(PHPMD.CamelCasePropertyName)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.StaticAccess)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyFields)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Swedbank_Pay_Api {
	public const MODE_TEST = 'test';
	public const MODE_LIVE = 'live';

	public const INTENT_AUTOCAPTURE   = 'AutoCapture';
	public const INTENT_AUTHORIZATION = 'Authorization';
	public const INTENT_SALE          = 'Sale';

	public const OPERATION_PURCHASE = 'Purchase';

	public const TYPE_VERIFICATION  = 'Verification';
	public const TYPE_AUTHORIZATION = 'Authorization';
	public const TYPE_CAPTURE       = 'Capture';
	public const TYPE_SALE          = 'Sale';
	public const TYPE_CANCELLATION  = 'Cancellation';
	public const TYPE_REVERSAL      = 'Reversal';

	// What triggered a transaction to be processed, shown in the order note.
	public const SOURCE_CALLBACK         = 'callback';
	public const SOURCE_QUEUE            = 'queue';
	public const SOURCE_THANKYOU         = 'thankyou';
	public const SOURCE_ORDER_MANAGEMENT = 'order_management';
	public const SOURCE_REVERSAL_CHECK   = 'reversal_check';

	// Payment order statuses that can no longer be paid.
	public const PAYMENT_ORDER_FINAL_STATUSES = array( 'Aborted', 'Failed', 'Cancelled', 'Reversed' );

	/**
	 * The access token for authenticating with the Swedbank Pay API.
	 *
	 * @var string
	 */
	private $access_token;

	/**
	 * The payee ID for the Swedbank Pay API.
	 *
	 * @var string
	 */
	private $payee_id;

	/**
	 * The mode for the Swedbank Pay API (test or live).
	 *
	 * @var string
	 */
	private $mode;

	/**
	 * An array to store payment orders, indexed by order ID or other identifiers.
	 *
	 * @var array
	 */
	private $payment_orders = array();

	/**
	 * The payment gateway instance, which can be either Swedbank_Pay_Payment_Gateway_Checkout or WC_Payment_Gateway.
	 *
	 * @var Swedbank_Pay_Payment_Gateway_Checkout|WC_Payment_Gateway
	 */
	private $gateway;

	/**
	 * Constructor for the Swedbank_Pay_Api class.
	 *
	 * @param Swedbank_Pay_Payment_Gateway_Checkout|WC_Payment_Gateway $gateway The payment gateway instance to use for API interactions. This can be an instance of Swedbank_Pay_Payment_Gateway_Checkout or WC_Payment_Gateway, depending on the context in which the API class is being used.
	 */
	public function __construct( $gateway ) {
		$this->gateway = $gateway;
	}

	/**
	 * Prepare item for API.
	 *
	 * Sanitize and apply necessary limitations for compatibility with the API.
	 *
	 * @param array $items The Swedbank Pay order items.
	 * @return array The prepared items.
	 */
	public static function prepare_for_api( $items ) {
		if ( isset( $item[ Swedbank_Pay_Order_Item::FIELD_DESCRIPTION ] ) ) {
			// limited to 40 characters in the API.
			$item[ Swedbank_Pay_Order_Item::FIELD_DESCRIPTION ] = mb_substr( trim( $items[ Swedbank_Pay_Order_Item::FIELD_DESCRIPTION ] ), 0, 40 );
		}

		return $items;
	}

	/**
	 * Set the access token for the API client.
	 *
	 * @param string $access_token The access token to set.
	 * @return self Returns the instance of the class for method chaining.
	 */
	public function set_access_token( $access_token ) {
		$this->access_token = $access_token;

		return $this;
	}

	/**
	 * Get the access token for the API client.
	 *
	 * @return string The access token.
	 */
	public function get_access_token() {
		return $this->access_token;
	}

	/**
	 * Set the payee ID for the API client.
	 *
	 * @param string $payee_id The payee ID to set.
	 * @return self Returns the instance of the class for method chaining.
	 */
	public function set_payee_id( $payee_id ) {
		$this->payee_id = $payee_id;

		return $this;
	}

	/**
	 * Set the mode for the API client.
	 *
	 * @param string $mode The mode to set (test or live).
	 * @return self Returns the instance of the class for method chaining.
	 */
	public function set_mode( $mode ) {
		$this->mode = $mode;

		return $this;
	}

	/**
	 * Extracts host URLs from an array of URLs.
	 *
	 * This method filters out invalid URLs and returns a unique list of host URLs.
	 *
	 * @param array $urls An array of URLs to extract host URLs from.
	 * @return array An array of unique host URLs.
	 */
	public static function get_host_urls( $urls ) {
		$result = array();
		foreach ( $urls as $url ) {
			if ( filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$parsed   = wp_parse_url( $url );
				$result[] = sprintf( '%s://%s', $parsed['scheme'], $parsed['host'] );
			}
		}

		return array_values( array_unique( $result ) );
	}

	/**
	 * Get the Swedbank Pay client.
	 *
	 * This method creates a new Client instance, sets the access token, payee ID, mode (test or production),
	 * and user agent. It also applies a filter to allow modification of the client.
	 *
	 * @hook swedbank_pay_client
	 * @return Client
	 */
	public static function get_client() {
		$client = new Client();

		$user_agent = sprintf(
			'%s WordPress/%s; %s - WooCommerce: %s - Swedbank Pay: %s - Krokedil',
			$client->getUserAgent(),
			get_bloginfo( 'version' ),
			get_bloginfo( 'url' ),
			defined( 'WC_VERSION' ) ? WC_VERSION : '',
			SWEDBANK_PAY_VERSION
		);

		/**
		 * Filters the User-Agent sent with Swedbank Pay API requests.
		 *
		 * @param string $user_agent The User-Agent string.
		 */
		$user_agent = apply_filters( 'swedbank_pay_user_agent', $user_agent );

		$settings = get_option( 'woocommerce_payex_checkout_settings' );
		$client->setAccessToken( $settings['access_token'] ?? '' )
				->setPayeeId( $settings['payee_id'] ?? '' )
				->setMode( wc_string_to_bool( $settings['testmode'] ?? 'no' ) ? Client::MODE_TEST : Client::MODE_PRODUCTION )
				->setUserAgent( $user_agent )
				->setApiVersion( '3.1' )
				->setHeaders();

		$base_url = $client->getBaseUrl();
		/**
		 * Filters whether the payex.com domain in the API base URL should be replaced with swedbankpay.com.
		 *
		 * @param bool $replace Whether to replace the domain. Default true.
		 */
		$replace_base_url = apply_filters( 'swedbank_pay_replace_base_url', true );
		if ( $replace_base_url && strpos( $base_url, 'payex.com' ) !== false ) {
			$base_url = str_replace( 'payex.com', 'swedbankpay.com', $base_url );
			$client->setBaseUrl( $base_url );
		}

		/**
		 * Filters the configured Swedbank Pay API client.
		 *
		 * @param Client $client The API client, with the access token, payee ID, mode and base URL set.
		 */
		return apply_filters( 'swedbank_pay_client', $client );
	}

	/**
	 * Create a Client for payment.
	 *
	 * @param WC_Order    $order WC Order.
	 * @param string|null $instrument The instrument to use for the payment, e.g. 'CreditCard'. This is optional and may not be needed for all flows or gateways.
	 *
	 * @return WP_Error|ResponseServiceInterface
	 */
	public function initiate_purchase( WC_Order $order, $instrument = null ) {
		$helper = new Order( $order );

		$payment_order = $helper->get_payment_order();

		// Set the instrument if provided.
		if ( ! empty( $instrument ) ) {
			$payment_order->setInstrument( $instrument );
		}

		$payment_order_object = new PaymentorderObject();
		$payment_order_object->setPaymentorder( $payment_order );

		$purchase_request = new Purchase( $payment_order_object );
		$purchase_request->setClient( self::get_client() );

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response_service
			 */
			$response_service = $purchase_request->send();
			LogUtility::log_request( '[CHECKOUT]: Initiate purchase', $purchase_request, WC_Log_Levels::DEBUG );

			return $response_service;
		} catch ( ClientException $e ) {

			LogUtility::log_request(
				'[CHECKOUT]: Initiate purchase',
				$purchase_request,
				WC_Log_Levels::ERROR,
				array(
					'error' => sprintf( '%s: API Exception: %s', __METHOD__, $e->getMessage() ),
				)
			);

			return Swedbank_Pay()->system_report()->request(
				new WP_Error(
					400,
					$this->format_error_message( $purchase_request->getClient()->getResponseBody(), $e->getMessage() )
				)
			);
		}
	}

	/**
	 * Create a Client for payment.
	 *
	 * @param string|null $instrument The instrument to use for the payment, e.g. 'CreditCard'. This is optional and may not be needed for all flows or gateways.
	 *
	 * @return WP_Error|ResponseServiceInterface
	 */
	public function initiate_embedded_purchase( $instrument = null ) {
		$helper = new Cart();

		// Required for zero amount orders. Only checks for subscriptions.
		$is_verify = Swedbank_Pay_Subscription::cart_has_zero_order();

		$payment_order = $helper->get_payment_order( $is_verify );

		// Set the instrument if provided.
		if ( ! empty( $instrument ) ) {
			$payment_order->setInstrument( $instrument );
		}

		$payment_order_object = new PaymentorderObject();
		$payment_order_object->setPaymentorder( $payment_order );

		if ( $is_verify ) {
			$purchase_request = new Verify( $payment_order_object );
			$purchase_request->setExpands( array( 'paid' ) );
		} else {
			$purchase_request = new Purchase( $payment_order_object );
		}

		$purchase_request->setClient( self::get_client() );

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response_service
			 */
			$response_service = $purchase_request->send();
			LogUtility::log_request( '[CHECKOUT]: Initiate embedded purchase', $purchase_request );

			return $response_service;
		} catch ( ClientException $e ) {

			LogUtility::log_request(
				'[CHECKOUT]: Initiate embedded purchase',
				$purchase_request,
				WC_Log_Levels::ERROR,
				array(
					'error' => sprintf( '%s: API Exception: %s', __METHOD__, $e->getMessage() ),
				)
			);

			return Swedbank_Pay()->system_report()->request(
				new WP_Error(
					400,
					$this->format_error_message( $purchase_request->getClient()->getResponseBody(), $e->getMessage() )
				)
			);
		}
	}

	/**
	 * Get a embedded payment.
	 *
	 * @return WP_Error|array
	 */
	public function get_embedded_purchase() {
		$payment_order_id = WC()->session->get( 'swedbank_pay_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			return new WP_Error( 'no_payment_order', 'No payment session in progress.' );
		}

		$parts             = explode( '/', $payment_order_id );
		$short_id          = array_pop( $parts );
		$context           = array(
			'payment_order_id' => $short_id,
		);
		LogUtility::$title = "[CHECKOUT]: Get embedded checkout for payment order ID #{$short_id}";

		$view_session_url = WC()->session->get( 'swedbank_pay_view_session_url' );
		$result           = $this->request( 'GET', $view_session_url );
		if ( is_wp_error( Swedbank_Pay()->system_report()->request( $result ) ) ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $result->get_error_message() );
			Swedbank_Pay()->logger()->error(
				"[CHECKOUT]: Get embedded checkout for payment order ID #{$short_id}",
				$context
			);

			return $result;
		}

		return $result;
	}

	/**
	 * Update a embedded payment.
	 *
	 * @param string|null   $instrument The instrument to use for the payment, e.g. 'CreditCard'. This is optional and may not be needed for all flows or gateways.
	 * @param WC_Order|null $order The order object to get the order number from if it exists.
	 *
	 * @return WP_Error|ResponseServiceInterface
	 */
	public function update_embedded_purchase( $instrument = null, $order = null ) {
		$payment_order_id = WC()->session->get( 'swedbank_pay_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			return new WP_Error( 'no_payment_order', 'No payment session in progress.' );
		}

		$update_payment_url = WC()->session->get( 'swedbank_pay_update_order_url' );
		$helper             = new Cart();

		$payment_order = $helper->get_update_payment_order( $order );

		// Set the instrument if provided.
		if ( ! empty( $instrument ) ) {
			$payment_order->setInstrument( $instrument );
		}

		$payment_order_object = new PaymentorderObject();
		$payment_order_object->setPaymentorder( $payment_order );

		$parts    = explode( '/', $payment_order_id );
		$short_id = array_pop( $parts );

		$context = array(
			'payment_order_id' => $short_id,
		);

		LogUtility::$title = "[CHECKOUT]: Update embedded checkout for payment order ID #{$short_id}";
		$result            = $this->request( 'PATCH', $update_payment_url, $payment_order_object );
		if ( is_wp_error( Swedbank_Pay()->system_report()->request( $result ) ) ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $result->get_error_message() );
			Swedbank_Pay()->logger()->error(
				"[CHECKOUT]: Update embedded purchase for payment order ID #{$short_id}",
				$context
			);

			return $result;
		}

		return $result;
	}

	/**
	 * Abort an embedded payment.
	 *
	 * @param string $abort_reason The reason reported to Swedbank Pay. Defaults to 'CancelledBySystem' since the plugin, not the shopper, initiates the abort. Filterable via 'swedbank_pay_abort_reason'.
	 *
	 * @return WP_Error|array
	 */
	public function abort_embedded_purchase( $abort_reason = 'CancelledBySystem' ) {
		$payment_order_id = WC()->session->get( 'swedbank_pay_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			return new WP_Error( 'no_payment_order', 'No payment order to abort.' );
		}

		return $this->abort_purchase( $payment_order_id, $abort_reason );
	}

	/**
	 * Abort a payment order.
	 *
	 * @param string $payment_order_id The payment order ID, e.g. '/psp/paymentorders/{id}'.
	 * @param string $abort_reason The reason reported to Swedbank Pay. Defaults to 'CancelledBySystem' since the plugin, not the shopper, initiates the abort. Filterable via 'swedbank_pay_abort_reason'.
	 *
	 * @return WP_Error|array
	 */
	public function abort_purchase( $payment_order_id, $abort_reason = 'CancelledBySystem' ) {
		$parts    = explode( '/', $payment_order_id );
		$short_id = array_pop( $parts );
		$context  = array(
			'payment_order_id' => $short_id,
		);

		LogUtility::$title = "[CHECKOUT]: Abort payment order ID #{$short_id}";

		$body   = array(
			'paymentorder' => array(
				'operation'   => 'Abort',
				'abortReason' =>
					/**
					 * Filters the reason sent to Swedbank Pay when a payment order is aborted.
					 *
					 * @param string $abort_reason The abort reason, 'CancelledBySystem' or 'CancelledByConsumer'. Default 'CancelledBySystem'.
					 */
					apply_filters( 'swedbank_pay_abort_reason', $abort_reason ),
			),
		);
		$result = $this->request( 'PATCH', $payment_order_id, $body );
		if ( is_wp_error( Swedbank_Pay()->system_report()->request( $result ) ) ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $result->get_error_message() );
			Swedbank_Pay()->logger()->error(
				"[CHECKOUT]: Abort payment order ID #{$short_id}",
				$context
			);

			return $result;
		}

		return $result;
	}

	/**
	 * Do API Request.
	 *
	 * @param string              $method HTTP method (GET, POST, etc.).
	 * @param string              $url The API endpoint URL to send the request to. This can be a full URL or just the endpoint path.
	 * @param array|string|object $params The parameters to include in the API request. This can be an associative array, a JSON string, or an object that can be converted to an array. The method will handle the conversion and sanitization of the parameters as needed.
	 *
	 * @return array|\WP_Error
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function request( $method, $url, $params = array() ) {
		// Get rid of full url. There's should be an endpoint only.
		if ( filter_var( $url, FILTER_VALIDATE_URL ) ) {
			$parsed = wp_parse_url( $url );
			$url    = $parsed['path'];
			if ( ! empty( $parsed['query'] ) ) {
				$url .= '?' . $parsed['query'];
			}
		}

		if ( empty( $url ) ) {
			return new WP_Error( 'validation', 'Invalid url' );
		}

		// Process params.
		array_walk_recursive(
			$params,
			function ( &$input ) {
				if ( is_object( $input ) && method_exists( $input, 'toArray' ) ) {
					$input = $input->toArray();
				}
			}
		);

		$context = array(
			'method'           => $method,
			'url'              => $url,
			'params'           => wp_json_encode( $params, JSON_PRETTY_PRINT ),
			'action'           => $action ?? 'api_request',
			'payment_order_id' => isset( WC()->session ) ? WC()->session->get( 'swedbank_pay_paymentorder_id' ) : null,
		);

		$start  = microtime( true );
		$client = self::get_client();

		try {
			$client->request( $method, $url, $params );
			$response_body = $client->getResponseBody();
			$result        = json_decode( $response_body, true );
			$time          = microtime( true ) - $start;

			$context['time'] = $time;
			LogUtility::log_request( '', $client, WC_Log_Levels::DEBUG, $context );

			return $result;
		} catch ( \KrokedilSwedbankPayDeps\SwedbankPay\Api\Client\Exception $exception ) {
			$http_code = (int) $client->getResponseCode();
			$time      = microtime( true ) - $start;

			$context['error'] = sprintf(
				'[%.4F] Client Exception. Check debug info: %s',
				$time,
				$client->getDebugInfo()
			);
			LogUtility::log_request( '', $client, WC_Log_Levels::ERROR, $context );

			// https://tools.ietf.org/html/rfc7807 .
			$response_body = $client->getResponseBody() ?? '{}';
			$data          = json_decode( $response_body, true );
			if ( json_last_error() === JSON_ERROR_NONE &&
				isset( $data['title'] ) &&
				isset( $data['detail'] )
			) {
				// Format error message.
				$message = sprintf( '%s. %s', $data['title'], $data['detail'] );

				// Get details.
				if ( isset( $data['problems'] ) ) {
					$detailed = '';
					$problems = $data['problems'];
					foreach ( $problems as $problem ) {
						$detailed .= sprintf( '%s: %s', $problem['name'], $problem['description'] ) . "\r\n";
					}

					if ( ! empty( $detailed ) ) {
						$message .= "\r\n" . $detailed;
					}
				}

				return new WP_Error( $http_code, $message );
			}

			return new WP_Error( 'api_generic', 'API Exception. Please check logs' );
		}
	}

	/**
	 * Check if payment is captured.
	 *
	 * @param string $payment_id_url The URL of the payment order to check, which should include the payment order ID.
	 *
	 * @return bool
	 */
	public function is_captured( $payment_id_url ) {
		$payment_order_id  = explode( '/', $payment_id_url );
		$payment_order_id  = array_pop( $payment_order_id );
		LogUtility::$title = "[ORDER MANAGEMENT]: Check if payment is captured for payment ID #{$payment_order_id}";

		// Fetch transactions list.
		$result            = $this->request( 'GET', "{$payment_id_url}/financialtransactions" );
		$transactions_list = $result['financialTransactions']['financialTransactionsList'];

		// Check if have captured transactions.
		foreach ( $transactions_list as $transaction ) {
			// TYPE_SALE is a so-called "1-phase" transaction, which means that the amount is captured immediately after the authorization.
			// Attempting to still capture these will result in an error from the API.
			if ( in_array( $transaction['type'], array( self::TYPE_CAPTURE, self::TYPE_SALE ) ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
				// @todo Calculate captured amount
				return true;
			}
		}

		return false;
	}

	/**
	 * Finalize Payment Order.
	 *
	 * @param WC_Order    $order WC order.
	 * @param string|null $transaction_number Swedbank transaction ID.
	 * @param string      $source What triggered this, one of the SOURCE_* constants.
	 *
	 * @return true|WP_Error
	 */
	public function finalize_payment( $order, $transaction_number = null, $source = '' ) {
		$payment_order_id = $order->get_meta( '_payex_paymentorder_id' );

		$context = array(
			'order_id'         => $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'payment_order_id' => $payment_order_id,
			'source'           => $source,
		);

		Swedbank_Pay()->logger()->info( "[FINALIZE]: Finalize payment for order #{$order->get_order_number()}. Payment ID: {$payment_order_id}. Transaction number: {$transaction_number}", $context );
		if ( empty( $payment_order_id ) ) {
			Swedbank_Pay()->logger()->error( "[FINALIZE]: Payment Order ID is missing for order #{$order->get_order_number()}.", $context );
			return new WP_Error(
				'error',
				sprintf(
					'Payment Order ID is missing. Order ID: %s',
					$order->get_id()
				)
			);
		}

		LogUtility::$title = "[FINALIZE]: Retrieve paid transaction for order #{$order->get_order_number()}";
		$data              = $this->request( 'GET', "{$payment_order_id}/paid" );
		if ( is_wp_error( $data ) ) {
			$context['error'] = $data->get_error_message();
			Swedbank_Pay()->logger()->error( "[FINALIZE]: Failed to retrieve paid transaction for order #{$order->get_order_number()}.", $context );

			return $data;
		}

		if ( ! $transaction_number ) {
			$transaction_number            = $data['paid']['number'] ?? '';
			$context['transaction_number'] = $transaction_number;
		}

		LogUtility::$title = "[FINALIZE]: Retrieve transactions list for order #{$order->get_order_number()}";
		$result            = $this->request( 'GET', "{$payment_order_id}/financialtransactions" );
		$transactions_list = $result['financialTransactions']['financialTransactionsList'] ?? array();
		// @todo Sort by "created" field using array_multisort
		foreach ( $transactions_list as $transaction ) {
			if ( $transaction_number === $transaction['number'] ) {
				Swedbank_Pay()->logger()->debug( "[FINALIZE]: Handle transaction #{$transaction_number} for order #{$order->get_order_number()}.", $context );
				return $this->process_transaction( $order, $transaction, $source );
			}
		}

		// Some Authorize, Sale transaction are not in the list
		// Financial transaction list is empty, initiate workaround / failback.
		if ( 0 === count( $transactions_list ) ) {
			Swedbank_Pay()->logger()->debug( "[FINALIZE]: Transaction list is empty for order #{$order->get_order_number()}. Run workaround/failback for transaction #{$transaction_number}", $context );

			$type                 = $data['paid']['transactionType'] ?? '';
			$fallback_paid_number = $data['paid']['number'] ?? '';

			// A cancellation has no financial transaction, and `paid` still reports the authorization.
			if ( (string) $transaction_number !== (string) ( $data['paid']['number'] ?? '' ) ) {
				$payment_order = $this->get_payment_order( $payment_order_id );
				if ( ! is_wp_error( $payment_order ) && 'Cancelled' === $payment_order->getStatus() ) {
					Swedbank_Pay()->logger()->debug( "[FINALIZE]: Payment order is cancelled. Handle transaction #{$transaction_number} for order #{$order->get_order_number()} as a cancellation.", $context );
					$type = self::TYPE_CANCELLATION;

					// The type was not read from `paid`, so don't say so in the order note.
					$fallback_paid_number = '';
				}
			}

			$transaction = array(
				'id'                   => "{$payment_order_id}/financialtransactions/" . uniqid( 'fake' ),
				'created'              => date( 'Y-m-d H:i:s' ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
				'updated'              => date( 'Y-m-d H:i:s' ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
				'type'                 => $type,
				'number'               => $transaction_number,
				'amount'               => $data['paid']['amount'] ?? 0,
				'vatAmount'            => 0,
				'description'          => $data['paid']['id'],
				'payeeReference'       => $data['paid']['payeeReference'] ?? '',
				'fallback_paid_number' => $fallback_paid_number,
			);

			return $this->process_transaction( $order, $transaction, $source );
		}

		return new WP_Error(
			'not_found',
			sprintf(
				'Transaction #%s not found in the transactions list.',
				$transaction_number
			)
		);
	}

	/**
	 * Process Transaction.
	 *
	 * @param WC_Order $order The WooCommerce order object to process the transaction for.
	 * @param array    $transaction An associative array containing transaction details, such as 'number', 'type', 'amount', etc.
	 * @param string   $source What triggered this, one of the SOURCE_* constants.
	 *
	 * @return true|WP_Error
	 */
	public function process_transaction( WC_Order $order, array $transaction, $source = '' ) {
		$transaction_id = $transaction['number'];
		$context        = array(
			'order_id'         => $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'transaction_id'   => $transaction_id,
			'transaction_type' => $transaction['type'],
			'source'           => $source,
		);

		// Reload order meta to ensure we have the latest changes and avoid conflicts from parallel scripts.
		$order->read_meta_data();
		$old_status = $order->get_status();

		// Don't update order status if transaction ID was applied before.
		$transactions = $order->get_meta( '_swedbank_pay_transactions' );
		$transactions = empty( $transactions ) ? array() : (array) $transactions;

		// For free trial subscriptions orders, the list of transactions will always be empty. To allow still processing the transaction, we need to allow an empty list to continue.
		if ( ! empty( $transactions ) && in_array( $transaction_id, $transactions, true ) ) {
			Swedbank_Pay()->logger()->debug(
				"[PROCESS TRANSACTION]: Skip transaction processing #{$transaction_id}. Order number: {$order->get_order_number()}",
				$context
			);

			return true;
		}

		Swedbank_Pay()->logger()->debug(
			sprintf( '[PROCESS TRANSACTION]: Process transaction for order #%s: %s', $order->get_order_number(), wp_json_encode( $transaction ) ),
			$context
		);

		// Fetch payment info.
		$payment_order_id = $order->get_meta( '_payex_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			Swedbank_Pay()->logger()->error( "[PROCESS TRANSACTION]: Payment Order ID is missing for order #{$order->get_order_number()}. Cannot retrieve payment order details.", $context );
			return new \WP_Error( 'missing_payment_id', 'Payment order ID is unknown.' );
		}

		LogUtility::$title = "[PROCESS TRANSACTION]: Retrieve payment order for order #{$order->get_order_number()}";
		$payment_order     = $this->get_payment_order( $payment_order_id );
		if ( is_wp_error( $payment_order ) ) {
			$context['error'] = $payment_order->get_error_message();
			Swedbank_Pay()->logger()->error( "[PROCESS TRANSACTION]: Failed to retrieve payment order for order #{$order->get_order_number()}.", $context );
			return $payment_order;
		}

		// Apply action.
		switch ( $transaction['type'] ) {
			case self::TYPE_VERIFICATION: // Zero total orders, e.g. free trials. Checked in get_payment_mismatch().
			case self::TYPE_AUTHORIZATION:
			case self::TYPE_SALE:
				// WooCommerce lets payment_complete() reopen a cancelled order, so check that the payment is still valid.
				$payment_order_status = $payment_order->getStatus();
				if ( in_array( $payment_order_status, self::PAYMENT_ORDER_FINAL_STATUSES, true ) ) {
					Swedbank_Pay()->logger()->warning( "[PROCESS TRANSACTION]: Skip {$transaction['type']} #{$transaction_id} for order #{$order->get_order_number()}. The payment order is {$payment_order_status}.", $context );
					$message = sprintf(
						// translators: 1: transaction type, 2: transaction ID, 3: payment order status.
						__( 'Payment was not completed. %1$s %2$s was skipped because the payment is %3$s in Swedbank Pay.', 'swedbank-pay-payment-menu' ),
						$transaction['type'],
						$transaction_id,
						$payment_order_status
					);
					$order->add_order_note( $this->get_transaction_note( $message, $order, $transaction, $source, $old_status ) );
					break;
				}

				// List of different messages based on the transaction type.
				$messages = array(
					// translators: 1: transaction ID.
					self::TYPE_SALE          => __( 'Payment has been completed. Transaction: %s', 'swedbank-pay-payment-menu' ),
					// translators: 1: transaction ID.
					self::TYPE_AUTHORIZATION => __( 'Payment has been authorized. Transaction: %s', 'swedbank-pay-payment-menu' ),
					// translators: 1: transaction ID.
					self::TYPE_VERIFICATION  => __( 'Payment has been verified. Transaction: %s', 'swedbank-pay-payment-menu' ),
				);
				$message  = sprintf( $messages[ $transaction['type'] ], $transaction_id );

				// Serialize the ownership check and payment_complete() so two orders can't both claim the payment order.
				$lock = empty( $order->get_date_paid() ) ? $this->lock_payment_order( $payment_order_id, $context ) : null;
				try {
					$mismatch = empty( $order->get_date_paid() ) ? $this->get_payment_mismatch( $order, $transaction, $payment_order_id ) : null;
					if ( null !== $mismatch ) {
						Swedbank_Pay()->logger()->warning( "[PROCESS TRANSACTION]: Skip {$transaction['type']} #{$transaction_id} for order #{$order->get_order_number()}. {$mismatch}", $context );
						$message = sprintf(
							// translators: 1: transaction type, 2: transaction ID, 3: reason.
							__( 'Payment was not completed. %1$s %2$s: %3$s Verify the payment in Swedbank Pay before processing the order.', 'swedbank-pay-payment-menu' ),
							$transaction['type'],
							$transaction_id,
							$mismatch
						);
						$order->set_status( 'on-hold' );
						$order->add_order_note( $this->get_transaction_note( $message, $order, $transaction, $source, $old_status ) );
						break;
					}

					if ( empty( $order->get_date_paid() ) ) {
						$order->payment_complete( $transaction_id );
					} else {
						$message .= '. ' . __( 'Not applied, the order is already paid.', 'swedbank-pay-payment-menu' );
					}
				} finally {
					$this->unlock_payment_order( $lock );
				}

				$order->add_order_note( $this->get_transaction_note( $message, $order, $transaction, $source, $old_status ) );
				break;
			case self::TYPE_CAPTURE:
				$remaining_capture = $payment_order->getRemainingCaptureAmount();
				$is_full_capture   = null === $remaining_capture;

				if ( $is_full_capture ) {
					Swedbank_Pay()->logger()->debug(
						// translators: 1: payment order ID, 2: transaction ID, 3: transaction amount, 4: order amount.
						sprintf(
							'[PROCESS TRANSACTION]: Warning: Payment Order ID: %s. Transaction %s. Transaction amount: %s. Order amount: %s. Field remainingCaptureAmount is missing. Full action?',
							$payment_order_id,
							$transaction_id,
							$transaction['amount'] / 100,
							$order->get_total()
						),
						$context
					);
				}

				$captured_amount = wc_price( $transaction['amount'] / 100, array( 'currency' => $order->get_currency() ) );

				// Add the order note for the capture based on if it was full or partial.
				if ( $is_full_capture ) {
					$message = sprintf(
						// translators: 1: transaction ID, 2: transaction amount.
						__( 'Payment has been fully captured. Transaction: %1$s. Amount: %2$s', 'swedbank-pay-payment-menu' ),
						$transaction_id,
						$captured_amount
					);
					$order->add_order_note( $this->get_transaction_note( $message, $order, $transaction, $source, $old_status ) );
				} else {
					$price   = wc_price( $remaining_capture / 100, array( 'currency' => $order->get_currency() ) );
					$message = sprintf(
						// translators: 1: transaction ID, 2: transaction amount, 3: remaining amount.
						__( 'Payment has been partially captured: Transaction: %1$s. Amount: %2$s. Remaining amount: %3$s', 'swedbank-pay-payment-menu' ),
						$transaction_id,
						$captured_amount,
						$price
					);
					$order->add_order_note( $this->get_transaction_note( $message, $order, $transaction, $source, $old_status ) );
				}
				break;
			case self::TYPE_CANCELLATION:
				// WooCommerce adds a status change to this note itself, so only add the status when it won't change.
				$this->update_order_status(
					$order,
					'cancelled',
					$transaction_id,
					$this->get_transaction_note(
						// translators: 1: transaction ID.
						sprintf( __( 'Payment has been cancelled. Transaction: %s', 'swedbank-pay-payment-menu' ), $transaction_id ),
						$order,
						$transaction,
						$source,
						$order->has_status( 'cancelled' ) ? $old_status : null
					)
				);

				break;
			case self::TYPE_REVERSAL:
				$remaining_reversal = $payment_order->getRemainingReversalAmount();
				$is_full_refund     = null === $remaining_reversal;

				if ( $is_full_refund ) {
					Swedbank_Pay()->logger()->debug(
						sprintf(
							'[PROCESS TRANSACTION]: Warning: Payment Order ID: %s. Transaction %s. Transaction amount: %s. Order amount: %s. Field remainingReversalAmount is missing. Full action?', //phpcs:ignore
							$payment_order_id,
							$transaction_id,
							$transaction['amount'] / 100,
							$order->get_total()
						),
						$context
					);
				}

				// Update order status.
				if ( $is_full_refund ) {
					// Already reversed at Swedbank Pay, so the status change must not refund again.
					remove_action(
						'woocommerce_order_status_changed',
						Swedbank_Pay_Admin::class . '::order_status_changed_transaction',
						0
					);
					remove_action(
						'woocommerce_order_status_refunded',
						Swedbank_Pay_Admin::class . '::refund_before_core_fallback',
						1
					);

					// Prevent refund creation.
					remove_action(
						'woocommerce_order_status_refunded',
						'wc_order_fully_refunded'
					);

					$message = sprintf(
						'Payment has been refunded. Transaction: %s. Amount: %s',
						$transaction_id,
						$transaction['amount'] / 100
					);

					// WooCommerce drops the note when the status doesn't change, e.g. a refund started by setting Refunded.
					if ( $order->has_status( 'refunded' ) ) {
						$order->add_order_note( $this->get_transaction_note( $message, $order, $transaction, $source, $old_status ) );
					} else {
						$order->update_status(
							'refunded',
							$this->get_transaction_note( $message, $order, $transaction, $source )
						);
					}
				} else {
					$remaining_amount = $remaining_reversal / 100;

					$message = sprintf(
						'Payment has been partially refunded: Transaction: %s. Amount: %s. Remaining amount: %s', //phpcs:ignore
						$transaction_id,
						$transaction['amount'] / 100,
						$remaining_amount
					);

					$order->add_order_note(
						$this->get_transaction_note( $message, $order, $transaction, $source, $old_status )
					);
				}

				// @todo Create Credit Memo.
				// @todo Prent duplicated Credit Memo creation (by backend, by admin, by transaction callback).
				break;
			default:
				Swedbank_Pay()->logger()->debug( sprintf( '[PROCESS TRANSACTION]: Unknown transaction type %s for order #%s', $transaction['type'], $order->get_order_number() ), $context );
				return new WP_Error( sprintf( 'Error: Unknown type %s', $transaction['type'] ) );
		}

		// Save transaction ID.
		$transactions[] = $transaction_id;
		$order->update_meta_data( '_swedbank_pay_transactions', $transactions );
		$order->save();

		Swedbank_Pay()->logger()->debug( "[PROCESS TRANSACTION]: Transaction #{$transaction['number']} for order #{$order->get_order_number()} has been processed.", $context );

		return true;
	}

	/**
	 * Take a database lock for a payment order.
	 *
	 * @param string $payment_order_id The payment order ID.
	 * @param array  $context The log context.
	 * @return string|null The lock name, or null if the lock was not acquired.
	 */
	private function lock_payment_order( $payment_order_id, array $context ) {
		global $wpdb;

		$name = 'swedbank_pay_po_' . md5( $payment_order_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A named lock has no WordPress API.
		if ( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 10 ) ) ) {
			return $name;
		}

		// Continue without the lock rather than leave a legitimate payment unprocessed.
		Swedbank_Pay()->logger()->warning( "[PROCESS TRANSACTION]: Could not lock payment order {$payment_order_id}, continuing without it.", $context );
		return null;
	}

	/**
	 * Release a payment order lock.
	 *
	 * @param string|null $name The lock name from lock_payment_order().
	 * @return void
	 */
	private function unlock_payment_order( $name ) {
		global $wpdb;

		if ( null === $name ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A named lock has no WordPress API.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	/**
	 * Check that a payment transaction actually pays for the order.
	 *
	 * @param WC_Order $order The order.
	 * @param array    $transaction The payment transaction.
	 * @param string   $payment_order_id The payment order ID.
	 * @return string|null The reason the transaction does not match, or null if it does.
	 */
	private function get_payment_mismatch( WC_Order $order, array $transaction, $payment_order_id ) {
		$paid_order = swedbank_pay_get_other_paid_order( $payment_order_id, $order->get_id() );
		if ( $paid_order ) {
			// translators: 1: order number.
			return sprintf( __( 'The payment already belongs to order #%s.', 'swedbank-pay-payment-menu' ), $paid_order->get_order_number() );
		}

		$format = fn( $amount ) => html_entity_decode( wp_strip_all_tags( wc_price( $amount / 100, array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );

		// A verification pays nothing, so it may only complete an order with nothing due. A subscription changing its payment method is not paid by it.
		if ( self::TYPE_VERIFICATION === $transaction['type'] ) {
			if ( swedbank_pay_is_zero( $order->get_total() ) || ( function_exists( 'wcs_is_subscription' ) && \wcs_is_subscription( $order ) ) ) {
				return null;
			}

			// translators: 1: order total.
			return sprintf( __( 'A verification does not pay the order total %s.', 'swedbank-pay-payment-menu' ), $format( (int) round( $order->get_total() * 100 ) ) );
		}

		if ( ! isset( $transaction['amount'] ) ) {
			return null;
		}

		// Match the amount sent in the payment order, including the merchant's filter.
		$total = $order->get_total();
		if ( has_filter( 'swedbank_pay_order_amount' ) ) {
			$helper = new Order( $order );
			// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- Documented in Helpers\Order::get_payment_order().
			$total = apply_filters( 'swedbank_pay_order_amount', $total, $helper->get_formatted_items(), $order );
		}
		$expected = (int) round( $total * 100 );
		$paid     = (int) $transaction['amount'];

		if ( $paid === $expected ) {
			return null;
		}

		return sprintf(
			// translators: 1: paid amount, 2: order total.
			__( 'The paid amount %1$s does not match the order total %2$s.', 'swedbank-pay-payment-menu' ),
			$format( $paid ),
			$format( $expected )
		);
	}

	/**
	 * Add what triggered a transaction, and how the order status changed, to its order note.
	 *
	 * @param string      $message The order note.
	 * @param WC_Order    $order The order.
	 * @param array       $transaction The processed transaction.
	 * @param string      $source One of the SOURCE_* constants.
	 * @param string|null $old_status The status before processing. Pass null when WooCommerce notes the change itself.
	 * @return string
	 */
	private function get_transaction_note( $message, WC_Order $order, array $transaction, $source, $old_status = null ) {
		$parts = array( $message );

		if ( ! empty( $source ) ) {
			// translators: 1: what triggered the transaction, e.g. "callback".
			$parts[] = sprintf( __( 'Source: %s', 'swedbank-pay-payment-menu' ), $this->get_source_label( $source ) );
		}

		if ( ! empty( $transaction['fallback_paid_number'] ) && (string) $transaction['fallback_paid_number'] !== (string) $transaction['number'] ) {
			// translators: 1: the paid transaction number the type was read from.
			$parts[] = sprintf( __( 'Transaction type read from paid transaction %s', 'swedbank-pay-payment-menu' ), $transaction['fallback_paid_number'] );
		}

		if ( null !== $old_status ) {
			$new_status = $order->get_status();
			$parts[]    = $old_status === $new_status
				// translators: 1: order status.
				? sprintf( __( 'Order status: %s', 'swedbank-pay-payment-menu' ), wc_get_order_status_name( $new_status ) )
				// translators: 1: previous order status, 2: new order status.
				: sprintf( __( 'Order status: %1$s → %2$s', 'swedbank-pay-payment-menu' ), wc_get_order_status_name( $old_status ), wc_get_order_status_name( $new_status ) );
		}

		return implode( '. ', array_map( fn( $part ) => rtrim( $part, '.' ), $parts ) ) . '.';
	}

	/**
	 * Get a readable label for a transaction source.
	 *
	 * @param string $source One of the SOURCE_* constants.
	 * @return string
	 */
	private function get_source_label( $source ) {
		$labels = array(
			self::SOURCE_CALLBACK         => __( 'callback', 'swedbank-pay-payment-menu' ),
			self::SOURCE_QUEUE            => __( 'callback queue', 'swedbank-pay-payment-menu' ),
			self::SOURCE_THANKYOU         => __( 'order received page', 'swedbank-pay-payment-menu' ),
			self::SOURCE_ORDER_MANAGEMENT => __( 'order management', 'swedbank-pay-payment-menu' ),
			self::SOURCE_REVERSAL_CHECK   => __( 'reversal check', 'swedbank-pay-payment-menu' ),
		);

		return $labels[ $source ] ?? $source;
	}

	/**
	 * Update Order Status.
	 *
	 * @param WC_Order    $order The order to update.
	 * @param string      $status The new status to set for the order. This should be a valid WooCommerce order status slug, e.g. 'pending', 'processing', 'completed', etc.
	 * @param string|null $transaction_id The transaction ID associated with the status update, if applicable. This is optional and can be null if not needed.
	 * @param string|null $message An optional message to add as an order note when updating the status. This can provide additional context for the status change.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 */
	public function update_order_status( WC_Order $order, $status, $transaction_id = null, $message = null ) {
		remove_action(
			'woocommerce_order_status_changed',
			Swedbank_Pay_Admin::class . '::order_status_changed_transaction',
			0
		);

		$order_id = $order->get_id();

		$context = array(
			'action'           => 'update_order_status',
			'order_id'         => $order_id,
			'order_number'     => $order->get_order_number(),
			'payment_order_id' => $order->get_meta( '_payex_paymentorder_id' ),
			'transaction_id'   => $transaction_id,
			'status'           => $status,
		);

		Swedbank_Pay()->logger()->info( "[UPDATE STATUS]: Update order #{$context['order_number']} status to '{$context['status']}' with transaction ID: '{$context['transaction_id']}'", $context );

		switch ( $status ) {
			case 'checkout-draft':
			case 'pending':
				// Set pending.
				if ( ! $order->has_status( 'pending' ) ) {
					$order->update_status( 'pending', $message );
				} elseif ( $message ) {
					$order->add_order_note( $message );
				}

				break;
			case 'on-hold':
				// Set on-hold.
				if ( ! $order->has_status( 'on-hold' ) ) {
					$order->update_status( 'on-hold', $message );
				} elseif ( $message ) {
					$order->add_order_note( $message );
				}

				$order->set_transaction_id( $transaction_id );

				break;
			case 'processing':
			case 'completed':
				if ( empty( $order->get_date_paid() ) ) {
					$order->payment_complete( $transaction_id );
					if ( $message ) {
						$order->add_order_note( $message );
					}
				} else {
					$order->update_status(
						apply_filters(
							'woocommerce_payment_complete_order_status', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
							$status,
							$order->get_id(),
							$order
						),
						$message
					);

					$order->set_transaction_id( $transaction_id );
				}

				break;
			case 'cancelled':
				// Set cancelled.
				if ( ! $order->has_status( 'cancelled' ) ) {
					$order->update_status( 'cancelled', $message );
				} elseif ( $message ) {
					$order->add_order_note( $message );
				}

				$order->set_transaction_id( $transaction_id );

				break;
			case 'refunded':
				$order->update_status( 'refunded', $message );
				$order->set_transaction_id( $transaction_id );

				break;
			case 'failed':
				if ( ! $order->is_paid() ) {
					$order->update_status( 'failed', $message );
				} elseif ( $message ) {
					$order->add_order_note( $message );
				}

				$order->set_transaction_id( $transaction_id );

				break;
			default:
				$order->update_status( $status, $message );
		}

		$order->save();
	}

	/**
	 * Fetch the typed v3.1 paymentOrder resource for the given ID, with per-request caching.
	 *
	 * @param string $payment_order_id Payment order resource path, e.g. "/psp/paymentorders/...".
	 * @return \KrokedilSwedbankPayDeps\SwedbankPay\Api\Service\Paymentorder\V3\Resource\Data\PaymentOrderInterface|\WP_Error
	 */
	private function get_payment_order( $payment_order_id ) {
		if ( empty( $payment_order_id ) ) {
			return new WP_Error( 'missing_payment_id', 'Payment order ID is unknown.' );
		}

		if ( isset( $this->payment_orders[ $payment_order_id ] ) ) {
			return $this->payment_orders[ $payment_order_id ];
		}

		$request = ( new GetPaymentorder() )
			->setClient( self::get_client() )
			->setRequestEndpoint( $payment_order_id );

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response
			 */
			$response = $request->send();
		} catch ( ClientException $e ) {
			return new WP_Error(
				'get_paymentorder',
				$this->format_error_message( $request->getClient()->getResponseBody(), $e->getMessage() )
			);
		}

		/**
		 * ResponseServiceInterface is the expected type from the send() method.
		 *
		 * @var PaymentorderResponse $resource
		 */
		$resource      = $response->getResponseResource();
		$payment_order = $resource ? $resource->getPaymentOrder() : null;
		if ( ! $payment_order ) {
			return new WP_Error( 'get_paymentorder', 'Payment order resource missing in response.' );
		}

		$this->payment_orders[ $payment_order_id ] = $payment_order;

		return $payment_order;
	}

	/**
	 * Can Capture.
	 *
	 * @param WC_Order $order The order to check.
	 *
	 * @return bool
	 */
	public function can_capture( WC_Order $order ) {
		LogUtility::$title = "[ORDER MANAGEMENT]: Retrieve capture status for order #{$order->get_order_number()}";
		$payment_order     = $this->get_payment_order( $order->get_meta( '_payex_paymentorder_id' ) );
		if ( is_wp_error( $payment_order ) ) {
			return false;
		}

		$remaining = $payment_order->getRemainingCaptureAmount();
		return null !== $remaining && (float) $remaining > 0.1;
	}

	/**
	 * Can Cancel.
	 *
	 * @param WC_Order $order The order to check.
	 *
	 * @return bool
	 */
	public function can_cancel( WC_Order $order ) {
		LogUtility::$title = "[ORDER MANAGEMENT]: Retrieve cancellation status for order #{$order->get_order_number()}";
		$payment_order     = $this->get_payment_order( $order->get_meta( '_payex_paymentorder_id' ) );
		if ( is_wp_error( $payment_order ) ) {
			return false;
		}

		$remaining = $payment_order->getRemainingCancellationAmount();
		return null !== $remaining && (float) $remaining > 0.1;
	}

	/**
	 * Can Refund.
	 *
	 * @param WC_Order $order The order to check refund capability for.
	 *
	 * @return bool
	 */
	public function can_refund( WC_Order $order ) {
		LogUtility::$title = "[ORDER MANAGEMENT]: Retrieve refund status for order #{$order->get_order_number()}";
		$payment_order     = $this->get_payment_order( $order->get_meta( '_payex_paymentorder_id' ) );
		if ( is_wp_error( $payment_order ) ) {
			return false;
		}

		$remaining = $payment_order->getRemainingReversalAmount();
		return null !== $remaining && (float) $remaining > 0.1;
	}

	/**
	 * Capture Checkout.
	 *
	 * @param WC_Order $order The order to capture.
	 * @param array    $items Optional list of items to capture, used for partial captures. If empty, a full capture will be attempted. Each item should be an array with keys 'reference', 'name', 'quantity', 'unit', 'unitPrice', and 'totalAmount'.
	 *
	 * @return \WP_Error|array
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.MissingImport)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public function capture_checkout( WC_Order $order, array $items = array() ) {
		$payment_order_id = $order->get_meta( '_payex_paymentorder_id' );

		if ( empty( $payment_order_id ) ) {
			return new \WP_Error( 'missing_payment_id', 'Unable to get the payment order ID' );
		}

		$pending_reversal_error = $this->maybe_block_pending_reversal( $order );
		if ( is_wp_error( $pending_reversal_error ) ) {
			return $pending_reversal_error;
		}

		$context = array(
			'order_id'         => $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'payment_order_id' => $payment_order_id,
			'action'           => 'capture_checkout',
		);

		$helper           = new Order( $order, $items );
		$transaction_data = $helper->get_transaction_data()->setDescription(
			$this->get_transaction_description( sprintf( 'Capture for Order #%s', $order->get_order_number() ), $order, self::TYPE_CAPTURE )
		);

		$transaction = new TransactionObject();
		$transaction->setTransaction( $transaction_data );

		$request_service = ( new TransactionCapture( $transaction ) )
			->setClient( self::get_client() )
			->setPaymentOrderId( $payment_order_id )
			->setExpands( array( 'financialtransactions', 'paid' ) );

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response_service */
			$response_service = $request_service->send();

			LogUtility::log_request(
				'[ORDER MANAGEMENT]: capture checkout',
				$request_service->getClient(),
				WC_Log_Levels::DEBUG,
				$context
			);

			$transaction = $this->financial_transaction_to_array(
				$response_service->getResponseResource()->getLatestFinancialTransaction()
			);

			if ( is_wp_error( $transaction ) ) {
				$context['error'] = $transaction->get_error_message();
				LogUtility::log_request(
					'[ORDER MANAGEMENT]: capture checkout',
					$request_service->getClient(),
					WC_Log_Levels::ERROR,
					$context
				);

				return $transaction;
			}

			$this->process_transaction( $order, $transaction, self::SOURCE_ORDER_MANAGEMENT );

			return $transaction;
		} catch ( ClientException $e ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $e->getMessage() );
			LogUtility::log_request(
				'[ORDER MANAGEMENT]: capture checkout',
				$request_service->getClient(),
				WC_Log_Levels::ERROR,
				$context
			);

			return new WP_Error(
				'capture',
				$this->format_error_message( $request_service->getClient()->getResponseBody(), $e->getMessage() )
			);
		}
	}

	/**
	 * Cancel the Swedbank payment.
	 *
	 * @param \WC_Order $order The order object.
	 * @return array|WP_Error
	 */
	public function cancel_checkout( WC_Order $order ) {
		$payment_order_id = $order->get_meta( '_payex_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			return new \WP_Error( 'missing_payment_id', 'Unable to get the payment order ID' );
		}

		$pending_reversal_error = $this->maybe_block_pending_reversal( $order );
		if ( is_wp_error( $pending_reversal_error ) ) {
			return $pending_reversal_error;
		}

		$context = array(
			'order_id'         => $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'payment_order_id' => $payment_order_id,
			'action'           => 'cancel_checkout',
		);

		$helper = new Order( $order );

		$transaction_data =
		( $helper->get_transaction_data() )
			->setDescription( $this->get_transaction_description( sprintf( 'Cancel Order #%s', $order->get_order_number() ), $order, self::TYPE_CANCELLATION ) )
			->setPayeeReference(
				/**
				 * Filters the payee reference of the cancel transaction.
				 *
				 * @param string $payee_reference The generated payee reference.
				 */
				apply_filters(
					'swedbank_pay_payee_reference',
					swedbank_pay_generate_payee_reference( $order->get_id() )
				)
			);

		// Cancel does not accept order items.
		$transaction_data->offsetUnset( TransactionData::ORDER_ITEMS );

		$transaction = new TransactionObject();
		$transaction->setTransaction( $transaction_data );

		$request_service = ( new TransactionCancel( $transaction ) )
			->setClient( self::get_client() )
			->setPaymentOrderId( $payment_order_id )
			->setExpands( array( 'financialtransactions', 'paid', 'cancelled' ) );

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response_service
			 */
			$response_service = $request_service->send();

			LogUtility::log_request(
				'[ORDER MANAGEMENT]: cancel checkout',
				$request_service->getClient(),
				WC_Log_Levels::DEBUG,
				$context
			);

			$financial_transaction = $response_service->getResponseResource()->getLatestFinancialTransaction();

			// A cancellation only applies to an authorized (uncaptured) amount and its financial transaction is optional, so the financial transactions list may be empty.
			if ( ! empty( $financial_transaction ) ) {
				$transaction = $this->financial_transaction_to_array( $financial_transaction );

				$this->process_transaction( $order, $transaction, self::SOURCE_ORDER_MANAGEMENT );

				return $transaction;
			}

			// No financial transaction was returned, so confirm the cancellation through the payment order status instead.
			$payment_order = $response_service->getResponseResource()->getPaymentOrder();
			$status        = $payment_order ? $payment_order->getStatus() : null;

			if ( 'Cancelled' !== $status ) {
				$context['error'] = sprintf( 'Cancellation not confirmed. Payment order status: %s.', $status );
				LogUtility::log_request(
					'[ORDER MANAGEMENT]: cancel checkout',
					$request_service->getClient(),
					WC_Log_Levels::ERROR,
					$context
				);

				return new WP_Error(
					'cancel',
					__( 'The payment could not be cancelled. Please verify the payment status in Swedbank Pay.', 'swedbank-pay-payment-menu' )
				);
			}

			// The number belongs to the cancelled sub-resource, not to the payment
			// order. The status above already confirms the cancellation without it.
			$cancelled      = $payment_order->getCancelled();
			$transaction_id = empty( $cancelled ) ? null : $cancelled->offsetGet( 'number' );

			$message = empty( $transaction_id )
				? __( 'Payment has been cancelled.', 'swedbank-pay-payment-menu' )
				// translators: 1: transaction ID.
				: sprintf( __( 'Payment has been cancelled. Transaction: %s', 'swedbank-pay-payment-menu' ), $transaction_id );

			$message = $this->get_transaction_note(
				$message,
				$order,
				array(),
				self::SOURCE_ORDER_MANAGEMENT,
				$order->has_status( 'cancelled' ) ? $order->get_status() : null
			);

			// Record it as handled, like process_transaction() does, so its callback is skipped.
			if ( ! empty( $transaction_id ) ) {
				// Reload so a callback processed in parallel isn't overwritten.
				$order->read_meta_data( true );
				$transactions   = $order->get_meta( '_swedbank_pay_transactions' );
				$transactions   = empty( $transactions ) ? array() : (array) $transactions;
				$transactions[] = $transaction_id;
				$order->update_meta_data( '_swedbank_pay_transactions', $transactions );
			}

			$this->update_order_status( $order, 'cancelled', $transaction_id, $message );

			return array(
				'number' => $transaction_id,
				'type'   => self::TYPE_CANCELLATION,
			);
		} catch ( ClientException $e ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $e->getMessage() );
			LogUtility::log_request(
				'[ORDER MANAGEMENT]: cancel checkout',
				$request_service->getClient(),
				WC_Log_Levels::ERROR,
				$context
			);

			return new WP_Error(
				'cancel',
				$this->format_error_message( $request_service->getClient()->getResponseBody(), $e->getMessage() )
			);
		}
	}

	/**
	 * Refund amount for an order.
	 *
	 * @param WC_Order $order The order object.
	 * @param float    $amount The amount to refund.
	 *
	 * @return array|\WP_Error Returns the refunded transaction data or WP_Error on failure.
	 * @throws ClientException Throws ClientException on API errors.
	 */
	public function refund_amount( WC_Order $order, $amount ) {
		$payment_order_id = $order->get_meta( '_payex_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			return new WP_Error( 0, 'Unable to get the payment order ID' );
		}

		$pending_reversal_error = $this->maybe_block_pending_reversal( $order );
		if ( is_wp_error( $pending_reversal_error ) ) {
			return $pending_reversal_error;
		}

		$context = array(
			'order_id'         => $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'payment_order_id' => $payment_order_id,
			'action'           => 'refund_amount',
			'amount'           => $amount,
		);

		$helper           = new Order( $order );
		$transaction_data = $helper->get_transaction_data();

		$this->scale_transaction_to_amount( $transaction_data, (int) round( $amount * 100 ) );
		$transaction_data->setDescription( $this->get_transaction_description( sprintf( 'Refund Order #%s.', $order->get_order_number() ), $order, self::TYPE_REVERSAL ) );

		$transaction = new TransactionObject();
		$transaction->setTransaction( $transaction_data );

		$request_service = ( new TransactionReversal( $transaction ) )
			->setClient( self::get_client() )
			->setPaymentOrderId( $payment_order_id )
			->setExpands( array( 'financialtransactions', 'paid' ) );

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response_service
			 */
			$response_service = $request_service->send();

			LogUtility::log_request(
				'[ORDER MANAGEMENT]: refund amount',
				$request_service->getClient(),
				WC_Log_Levels::DEBUG,
				$context
			);

			$pending = $this->maybe_init_async_reversal( $request_service, $order, $transaction_data );
			if ( null !== $pending ) {
				return $pending;
			}

			$transaction = $this->financial_transaction_to_array(
				$response_service->getResponseResource()->getLatestFinancialTransaction()
			);

			if ( is_wp_error( $transaction ) ) {
				$context['error'] = $transaction->get_error_message();
				LogUtility::log_request(
					'[ORDER MANAGEMENT]: refund amount',
					$request_service->getClient(),
					WC_Log_Levels::ERROR,
					$context
				);

				return $transaction;
			}

			$this->process_transaction( $order, $transaction, self::SOURCE_ORDER_MANAGEMENT );

			return $transaction;
		} catch ( ClientException $e ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $e->getMessage() );
			LogUtility::log_request(
				'[ORDER MANAGEMENT]: refund amount',
				$request_service->getClient(),
				WC_Log_Levels::ERROR,
				$context
			);

			return new WP_Error(
				'refund',
				$this->format_error_message( $request_service->getClient()->getResponseBody(), $e->getMessage() )
			);
		}
	}

	/**
	 * Get the description for a capture, cancel or refund transaction.
	 *
	 * Swedbank Pay rejects a transaction description longer than 40 characters, so it is truncated.
	 *
	 * @param string   $description The default description.
	 * @param WC_Order $order The order the transaction belongs to.
	 * @param string   $type The transaction type, one of the TYPE_* constants.
	 *
	 * @return string
	 */
	private function get_transaction_description( $description, $order, $type ) {
		return mb_substr(
			/**
			 * Filters the description sent with a capture, cancel or refund transaction.
			 *
			 * The description is truncated to 40 characters, the maximum Swedbank Pay accepts.
			 *
			 * @since 4.6.3
			 * @param string   $description The default description.
			 * @param WC_Order $order The order the transaction belongs to. For a refund, this is the parent order.
			 * @param string   $type The transaction type: 'Capture', 'Cancellation' or 'Reversal'.
			 */
			(string) apply_filters( 'swedbank_pay_transaction_description', $description, $order, $type ),
			0,
			40
		);
	}

	/**
	 * Scale a transaction built from the whole order down to the amount being reversed.
	 *
	 * Swedbank Pay wants vatAmount to match the summed vatAmount of the order items when items
	 * are present, and to stay below the transaction amount. A partial amount cannot do both
	 * while carrying the whole order's items, so the items go and the VAT is prorated. Prorated
	 * rather than read off the refund, because an amount-mode refund leaves WC_Order_Refund with
	 * no line items and no taxes. Approximate on an order mixing VAT rates.
	 *
	 * @param TransactionData $transaction_data The transaction describing the whole order.
	 * @param int             $amount The amount to reverse, in minor units.
	 *
	 * @return void
	 */
	private function scale_transaction_to_amount( TransactionData $transaction_data, $amount ) {
		$order_amount = (int) $transaction_data->getAmount();
		$order_vat    = (int) $transaction_data->getVatAmount();

		$transaction_data->setAmount( $amount );

		// The whole order: the VAT already matches the items it carries.
		if ( $amount === $order_amount ) {
			return;
		}

		$transaction_data->offsetUnset( TransactionData::ORDER_ITEMS );
		$transaction_data->setVatAmount( $order_amount > 0 ? (int) round( $amount * $order_vat / $order_amount ) : 0 );
	}

	/**
	 * Refund Checkout.
	 *
	 * @param \WC_Order_Refund $refund_order The refund order object.
	 *
	 * @return \WP_Error|array
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.MissingImport)
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public function refund_checkout( \WC_Order_Refund $refund_order ) {
		$order            = wc_get_order( $refund_order->get_parent_id() );
		$payment_order_id = $order->get_meta( '_payex_paymentorder_id' );
		if ( empty( $payment_order_id ) ) {
			return new WP_Error( 0, 'Unable to get the payment order ID' );
		}

		$pending_reversal_error = $this->maybe_block_pending_reversal( $order );
		if ( is_wp_error( $pending_reversal_error ) ) {
			return $pending_reversal_error;
		}

		$helper           = new Order( $refund_order );
		$transaction_data = $helper->get_transaction_data();
		$amount           = $transaction_data->getAmount();
		$transaction_data = $transaction_data
			->setDescription( $this->get_transaction_description( sprintf( 'Refund Order #%s', $order->get_order_number() ), $order, self::TYPE_REVERSAL ) );

		$transaction = new TransactionObject();
		$transaction->setTransaction( $transaction_data );

		$request_service = ( new TransactionReversal( $transaction ) )
			->setClient( self::get_client() )
			->setPaymentOrderId( $payment_order_id )
			->setExpands( array( 'financialtransactions', 'paid' ) );

		$context = array(
			'order_id'         => $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'payment_order_id' => $payment_order_id,
			'action'           => 'refund_payment',
			'amount'           => $amount,
		);

		try {
			/**
			 * ResponseServiceInterface is the expected type from the send() method.
			 *
			 * @var ResponseServiceInterface $response_service */
			$response_service = $request_service->send();

			LogUtility::log_request(
				'[ORDER MANAGEMENT]: refund checkout',
				$request_service->getClient(),
				WC_Log_Levels::DEBUG,
				$context
			);

			$pending = $this->maybe_init_async_reversal( $request_service, $order, $transaction_data );
			if ( null !== $pending ) {
				return $pending;
			}

			$transaction = $this->financial_transaction_to_array(
				$response_service->getResponseResource()->getLatestFinancialTransaction()
			);

			if ( is_wp_error( $transaction ) ) {
				$context['error'] = $transaction->get_error_message();
				LogUtility::log_request(
					'[ORDER MANAGEMENT]: refund checkout',
					$request_service->getClient(),
					WC_Log_Levels::ERROR,
					$context
				);

				return $transaction;
			}

			$this->process_transaction( $order, $transaction, self::SOURCE_ORDER_MANAGEMENT );

			return $transaction;
		} catch ( ClientException $e ) {
			$context['error'] = sprintf( '%s: API Exception: %s', __METHOD__, $e->getMessage() );
			LogUtility::log_request(
				'[ORDER MANAGEMENT]: refund checkout',
				$request_service->getClient(),
				WC_Log_Levels::ERROR,
				$context
			);

			return new WP_Error(
				'refund',
				$this->format_error_message( $request_service->getClient()->getResponseBody(), $e->getMessage() )
			);
		}
	}

	/**
	 * Block post purchase operations while a reversal is awaiting confirmation.
	 *
	 * Swedbank Pay accepts no further capture, cancel or reversal on a payment order that
	 * has a reversal in progress, so the request is stopped here rather than being rejected
	 * by the API. Re-checks the payment order first, so an order whose callback never
	 * arrived heals itself the next time an operation is attempted.
	 *
	 * @param WC_Order $order The order to check.
	 *
	 * @return WP_Error|false `pending_reversal` when a reversal is still awaiting confirmation,
	 *                        `pending_reversal_check_failed` when its status could not be
	 *                        verified, false when nothing is pending.
	 */
	public function maybe_block_pending_reversal( WC_Order $order ) {
		$async_reversal = Swedbank_Pay()->async_reversal();
		if ( ! $async_reversal->has_pending( $order ) ) {
			return false;
		}

		// Try to resolve the pending reversal(s) before blocking.
		$recheck = $async_reversal->check_pending_reversals( $order );

		if ( ! $async_reversal->has_pending( $order ) ) {
			return false;
		}

		// Still pending, but distinguish the two reasons: waiting on Swedbank Pay is not the
		// same as being unable to ask them. Both block the operation, since the outcome is
		// unknown either way, but the merchant should be told which it is.
		if ( is_wp_error( $recheck ) ) {
			return new WP_Error(
				'pending_reversal_check_failed',
				sprintf(
					// translators: %s: the error reported while checking the reversal.
					__( 'A refund on this order is awaiting confirmation from Swedbank Pay, and its status could not be verified: %s. Please try again in a moment.', 'swedbank-pay-payment-menu' ),
					$recheck->get_error_message()
				)
			);
		}

		return new WP_Error(
			'pending_reversal',
			__( 'A refund on this order is still awaiting confirmation from Swedbank Pay. Please wait until it has been confirmed before performing another action on the payment.', 'swedbank-pay-payment-menu' )
		);
	}

	/**
	 * Register the reversal as pending when Swedbank Pay accepted it without completing it.
	 *
	 * HTTP 202 means the reversal is not in the response; the outcome arrives via the callback.
	 *
	 * @param mixed    $request_service The reversal request that was sent.
	 * @param WC_Order $order The order being refunded.
	 * @param mixed    $transaction_data The transaction data sent in the request.
	 *
	 * @return array|null The pending transaction array, or null when the reversal completed.
	 */
	private function maybe_init_async_reversal( $request_service, $order, $transaction_data ) {
		if ( 202 !== (int) $request_service->getClient()->getResponseCode() ) {
			return null;
		}

		return Swedbank_Pay()->async_reversal()->init_pending( $order, $transaction_data );
	}

	/**
	 * Bridge a typed v3.1 FinancialTransaction to the array shape that
	 * {@see process_transaction()} expects.
	 *
	 * @param mixed $ft FinancialTransaction|null.
	 * @return array|WP_Error WP_Error when no transaction is available, otherwise the array shape.
	 */
	private function financial_transaction_to_array( $ft ) {
		if ( empty( $ft ) ) {
			return new WP_Error(
				'missing_financial_transaction',
				'No financial transaction was returned by the API.'
			);
		}

		return array(
			'number'         => $ft->getNumber(),
			'type'           => $ft->getType(),
			// Financial transactions only appear in the list once they are completed.
			'state'          => 'Completed',
			'amount'         => $ft->getAmount(),
			'created'        => $ft->getCreated(),
			'updated'        => $ft->getUpdated(),
			'description'    => $ft->getDescription(),
			'payeeReference' => $ft->getPayeeReference(),
		);
	}

	/**
	 * Parse and format error response
	 *
	 * @param string $response_body The raw response body from the API, expected to be a JSON string containing error details. The method will attempt to decode this and extract meaningful error messages to present to the user.
	 * @param string $err_msg The original error message from the exception, used as fallback if the response body doesn't contain more details about the error.
	 *
	 * @return string
	 */
	private function format_error_message( $response_body, $err_msg = '' ) {
		$response_body = json_decode( $response_body, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return $response_body;
		}

		$message = isset( $response_body['detail'] ) ? $response_body['detail'] : '';
		if ( isset( $response_body['problems'] ) && count( $response_body['problems'] ) > 0 ) {
			foreach ( $response_body['problems'] as $problem ) {
				// Specify error message for invalid phone numbers. It's such fields like:
				// Payment.Cardholder.Msisdn
				// Payment.Cardholder.HomePhoneNumber
				// Payment.Cardholder.WorkPhoneNumber
				// Payment.Cardholder.BillingAddress.Msisdn
				// Payment.Cardholder.ShippingAddress.Msisdn.
				if ( ( strpos( $problem['name'], 'Msisdn' ) !== false ) ||
					strpos( $problem['name'], 'HomePhoneNumber' ) !== false ||
					strpos( $problem['name'], 'WorkPhoneNumber' ) !== false
				) {
					$message = ErrorUtility::get_invalid_phone_message();

					break;
				}

				if ( strpos( $problem['name'], 'StreetAddress' ) !== false ) {
					$message = ErrorUtility::get_invalid_street_address_message();

					break;
				}

				$message .= "\n" . sprintf( '%s: %s', $problem['name'], $problem['description'] );
			}
		}

		if ( empty( $message ) ) {
			$message = ! empty( $err_msg ) ? $err_msg : __( 'Error', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}

		return $message;
	}
}
