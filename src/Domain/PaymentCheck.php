<?php
/**
 * Rules a payment must meet to pay an order.
 *
 * @package Zeny\WooCommerce
 */

namespace Zeny\WooCommerce\Domain;

/**
 * Decides whether a payment pays an order. It must come from the key's
 * environment, be paid through the order's own link, and have collected
 * exactly the order total, in the order's currency. Anything else is a problem for a person to
 * look at, never a paid order.
 */
final class PaymentCheck {

	public const MODE_MISMATCH   = 'mode_mismatch';
	public const LINK_MISMATCH   = 'link_mismatch';
	public const NOT_PAID        = 'payment_not_paid';
	public const AMOUNT_MISMATCH = 'amount_mismatch';

	/**
	 * The first problem found, or null when the payment pays the order.
	 *
	 * @param array<mixed>  $payment       Payment object from the API.
	 * @param string        $payment_mode  Mode the payment was read in (event mode, or the key's for an API read).
	 * @param array<string> $link_ids      Every link id the order ever had: a shopper can pay an older one.
	 * @param Money         $order_total   Order total.
	 * @param string        $expected_mode Mode of the configured key.
	 */
	public static function problem( array $payment, string $payment_mode, array $link_ids, Money $order_total, string $expected_mode ): ?string {
		if ( null === Mode::fromString( $payment_mode ) || $payment_mode !== $expected_mode ) {
			return self::MODE_MISMATCH;
		}
		$link = $payment['paymentLink'] ?? null;
		if ( ! is_string( $link ) || '' === $link || ! in_array( $link, $link_ids, true ) ) {
			return self::LINK_MISMATCH;
		}
		if ( 'paid' !== ( $payment['status'] ?? null ) ) {
			return self::NOT_PAID;
		}
		$received = Money::fromApi( self::collected( $payment, $order_total->currency() ) );
		if ( null === $received || ! $received->equals( $order_total ) ) {
			return self::AMOUNT_MISMATCH;
		}
		return null;
	}

	/**
	 * What the shopper paid, as the API's Money. A payment is always worth
	 * rupiah: when the order is in another currency, amountReceived is only its
	 * value at that day's rate, and the card was charged latestAttempt.charge.
	 *
	 * @param array<mixed> $payment  Payment object from the API.
	 * @param string       $currency Order currency.
	 * @return mixed
	 */
	private static function collected( array $payment, string $currency ) {
		if ( Money::IDR === $currency ) {
			// amountReceived is what was collected; amount is only what was asked.
			return $payment['amountReceived'] ?? null;
		}
		$attempt = $payment['latestAttempt'] ?? null;
		return is_array( $attempt ) ? ( $attempt['charge'] ?? null ) : null;
	}
}
