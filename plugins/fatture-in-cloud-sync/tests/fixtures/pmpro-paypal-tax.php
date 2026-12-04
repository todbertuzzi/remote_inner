<?php
/**
 * Unmodified upstream methods, used to exercise the real tax and gateway call sequence.
 * PMPro 3.8.9 classes/class.memberorder.php (blob 22080d4d5253a03e620ecb11ae36385deca8734e).
 * https://github.com/strangerstudios/paid-memberships-pro/blob/3.8.9/classes/class.memberorder.php
 * PayPal 1.1.4 classes/class-pmprogateway-paypal.php (blob 42f1bd4e7ec179524bc15b9f5239ac051da1857d).
 * https://github.com/strangerstudios/pmpro-paypal/blob/1.1.4/classes/class-pmprogateway-paypal.php
 * Copyright Stranger Studios; GPL-2.0-or-later. Network and persistence are substituted in the test.
 */
trait UpstreamPMProTax {
		function getTaxForPrice($price)
		{
			//get options
			$tax_state = get_option("pmpro_tax_state");
			$tax_rate = get_option("pmpro_tax_rate");

			//default
			$tax = 0.00;

			//calculate tax
			if($tax_state && $tax_rate)
			{
				//we have values, is this order in the tax state?
				if(!empty($this->billing) && trim(strtoupper($this->billing->state)) == trim(strtoupper($tax_state)))
				{
					//return value, pass through filter
					$tax = round((float)$price * (float)$tax_rate, 2);
				}
			}

			//set values array for filter
			$values = array("price" => $price, "tax_state" => $tax_state, "tax_rate" => $tax_rate);
			if(!empty($this->billing->street))
				$values['billing_street'] = $this->billing->street;
			if(!empty($this->billing->street2))
				$values['billing_street2'] = $this->billing->street2;
			if(!empty($this->billing->state))
				$values['billing_state'] = $this->billing->state;
			if(!empty($this->billing->city))
				$values['billing_city'] = $this->billing->city;
			if(!empty($this->billing->zip))
				$values['billing_zip'] = $this->billing->zip;
			if(!empty($this->billing->country))
				$values['billing_country'] = $this->billing->country;

			//filter
			$tax = (float)apply_filters("pmpro_tax", $tax, $values, $this);
			return $tax;
		}

}
trait UpstreamPayPalProcess {
	public function process( &$order ) {
		// Free level — no payment needed.
		if ( (float) $order->subtotal <= 0 && ! pmpro_isLevelRecurring( $order->membership_level ) ) {
			$order->status = 'success';
			return true;
		}

		// Prepare for offsite async payment.
		$order->payment_type = "PayPal";
		$order->status = 'token';
		$order->saveOrder();
		pmpro_save_checkout_data_to_order( $order );

		$api   = new PMPro_PayPal_API();
		$level = $order->getMembershipLevelAtCheckout();

		global $pmpro_currency;
		$currency = ! empty( $pmpro_currency ) ? $pmpro_currency : 'USD';

		// Calculate initial payment amount with tax.
		$initial_subtotal       = $order->subtotal;
		$initial_tax            = $order->getTaxForPrice( $initial_subtotal );
		$initial_payment_amount = pmpro_round_price( (float) $initial_subtotal + (float) $initial_tax );

		if ( pmpro_isLevelRecurring( $level ) ) {
			// --- Recurring subscription flow ---

			// Calculate recurring amount with tax.
			$recurring_subtotal       = $level->billing_amount;
			$recurring_tax            = $order->getTaxForPrice( $recurring_subtotal );
			$recurring_payment_amount = pmpro_round_price( (float) $recurring_subtotal + (float) $recurring_tax );

			// Build a level clone with tax-inclusive amounts for plan creation.
			$plan_level = clone $level;
			$plan_level->initial_payment = $initial_payment_amount;
			$plan_level->billing_amount  = $recurring_payment_amount;

			// Get or create PayPal product and plan.
			$plan_id = self::get_or_create_plan( $plan_level, $currency );
			if ( is_wp_error( $plan_id ) ) {
				$order->error      = $plan_id->get_error_message();
				$order->shorterror = $plan_id->get_error_message();
				return false;
			}

			// Calculate profile start date (applies pmpro_set_profile_date filter).
			// The helper returns UTC wall time, so use a literal Z designator; 'c' would mislabel it with the site's UTC offset.
			$profile_start_date = pmpro_calculate_profile_start_date( $order, 'Y-m-d\TH:i:s\Z' );

			$user = get_userdata( $order->user_id );

			$subscription_args = array(
				'plan_id'    => $plan_id,
				'start_time' => $profile_start_date,
				'subscriber' => array(
					'email_address' => empty( $user->user_email ) ? '' : $user->user_email,
				),
				'application_context' => array(
					'brand_name'          => get_bloginfo( 'name' ),
					'shipping_preference' => 'NO_SHIPPING',
					'user_action'         => 'SUBSCRIBE_NOW',
					'return_url'          => apply_filters( 'pmpro_confirmation_url', add_query_arg( 'pmpro_level', $level->id, pmpro_url( 'confirmation' ) ), $order->user_id, $level ),
					'cancel_url'          => add_query_arg( 'pmpro_level', $level->id, pmpro_url( 'checkout' ) ),
				),
			);

			/**
			 * Filter the PayPal subscription args before creation.
			 *
			 * @param array  $subscription_args PayPal subscription arguments.
			 * @param object $level             PMPro level object.
			 */
			$subscription_args = apply_filters( 'pmpro_paypal_create_subscription_args', $subscription_args, $level );

			$result = $api->create_subscription( $subscription_args );
			if ( is_wp_error( $result ) ) {
				$order->error      = $result->get_error_message();
				$order->shorterror = $result->get_error_message();
				return false;
			}

			// Save subscription ID to order.
			$order->subscription_transaction_id = $result['id'];
			$order->saveOrder();

			// Find approve link and redirect.
			// PayPal's checkout page expects to be opened in a popup via their JS SDK.
			// Server-side redirects carry a Referer header that PayPal rejects with
			// INVALID_TOKEN. Stripping the referer simulates the clean popup context.
			$links = $result['links'] ?? array();
			foreach ( $links as $link ) {
				if ( 'approve' === ( $link['rel'] ?? '' ) ) {
					header( 'Referrer-Policy: no-referrer' );
					wp_redirect( $link['href'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Offsite redirect to the PayPal approval URL returned by the PayPal API.
					exit;
				}
			}

			$order->error      = __( 'Could not find PayPal approval link.', 'pmpro-paypal' );
			$order->shorterror = $order->error;
			return false;

		} else {
			// --- One-time payment flow ---

			$order_args = array(
				'intent'         => 'CAPTURE',
				'purchase_units' => array(
					array(
						'amount' => array(
							'currency_code' => $currency,
							'value'         => pmpro_round_price_as_string( $initial_payment_amount ),
						),
						'description' => substr( $level->name, 0, 127 ),
					),
				),
				'application_context' => array(
					'brand_name'          => substr( get_bloginfo( 'name' ), 0, 127 ),
					'shipping_preference' => 'NO_SHIPPING',
					'user_action'         => 'PAY_NOW',
					'return_url'          => apply_filters( 'pmpro_confirmation_url', add_query_arg( 'pmpro_level', $level->id, pmpro_url( 'confirmation' ) ), $order->user_id, $level ),
					'cancel_url'          => add_query_arg( 'pmpro_level', $level->id, pmpro_url( 'checkout' ) ),
				),
			);

			/**
			 * Filter the PayPal order args before creation.
			 *
			 * @param array  $order_args PayPal order arguments.
			 * @param object $level      PMPro level object.
			 */
			$order_args = apply_filters( 'pmpro_paypal_create_order_args', $order_args, $level );

			$result = $api->create_order( $order_args );
			if ( is_wp_error( $result ) ) {
				$order->error      = $result->get_error_message();
				$order->shorterror = $result->get_error_message();
				return false;
			}

			// Save PayPal order ID to order meta.
			update_pmpro_membership_order_meta( $order->id, 'paypal_order_id', $result['id'] );

			// Find approve link and redirect.
			$links = $result['links'] ?? array();
			foreach ( $links as $link ) {
				if ( 'approve' === ( $link['rel'] ?? '' ) ) {
					// PayPal rejects checkout requests that carry a third-party Referer header.
					header( 'Referrer-Policy: no-referrer' );
					wp_redirect( $link['href'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Offsite redirect to the PayPal approval URL returned by the PayPal API.
					exit;
				}
			}

			$order->error      = __( 'Could not find PayPal approval link.', 'pmpro-paypal' );
			$order->shorterror = $order->error;
			return false;
		}
	}

	// ---------------------------------------------------------------
	// Check Token Orders (async checkout completion)
	// ---------------------------------------------------------------

}

