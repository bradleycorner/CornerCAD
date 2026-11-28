<?php
/**
 * Plugin Name: FCMC Membership Auto-Complete
 * Description: A paid order that contains only the membership product goes straight to Completed
 *              instead of waiting in Processing — there is nothing to ship or fulfil. Orders with any
 *              other item keep WooCommerce's normal behaviour. Membership status is unaffected either
 *              way: fcmc-membership-lifecycle.php treats processing and completed as paid, and
 *              recomputes from order history (idempotent) on both.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True if every line item on the order is the membership product.
 *
 * FCMC_MEMBERSHIP_PRODUCT_ID is defined in fcmc-membership-registration.php, which loads after this
 * file; it is only read inside the filter below, which runs long after every mu-plugin has loaded.
 *
 * @param WC_Order|false $order
 */
function fcmc_order_is_membership_only( $order ) {
	if ( ! $order instanceof WC_Order || ! defined( 'FCMC_MEMBERSHIP_PRODUCT_ID' ) ) {
		return false;
	}
	$items = $order->get_items( 'line_item' );
	if ( ! $items ) {
		return false;
	}
	foreach ( $items as $item ) {
		if ( FCMC_MEMBERSHIP_PRODUCT_ID !== (int) $item->get_product_id() ) {
			return false;
		}
	}
	return true;
}

/**
 * Status WooCommerce assigns when a payment completes (card / Google Pay via WooPayments).
 */
add_filter(
	'woocommerce_payment_complete_order_status',
	function ( $status, $order_id, $order = null ) {
		if ( 'processing' !== $status ) {
			return $status;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		return fcmc_order_is_membership_only( $order ) ? 'completed' : $status;
	},
	10,
	3
);
