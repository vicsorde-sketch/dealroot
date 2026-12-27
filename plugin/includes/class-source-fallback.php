<?php
/**
 * A source for every lead.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Some enquiries come without the tracking cookie: the visitor declined cookies, paid in another
 * browser, or the shop placed the order from its server. Reports then showed "(not set)".
 *
 * Every lead gets a source here. An order takes the source WooCommerce recorded with it (WooCommerce
 * keeps its own order attribution), as long as Dealroot has none; anything else counts as direct,
 * as analytics tools count visits without a known origin, and the lead says why.
 *
 * An order the shop told about from its server waits an hour first: the browser of the buyer
 * usually comes back with the source within minutes.
 */
class Source_Fallback {

	const HOOK     = 'dealroot_fill_source';
	const BACKFILL = 'dealroot_fill_sources';

	/**
	 * Minutes an order the shop told about waits for the browser of the buyer.
	 */
	const WAIT = 60;

	/**
	 * Leads filled per run of the backfill.
	 */
	const BATCH = 200;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'dealroot_lead_created', array( $this, 'created' ), 30 );
		add_action( self::HOOK, array( __CLASS__, 'fill' ) );
		add_action( self::BACKFILL, array( __CLASS__, 'backfill' ) );
		add_action( 'admin_init', array( __CLASS__, 'start_backfill' ) );
	}

	/**
	 * Once after the update: the leads that came before get a source too.
	 */
	public static function start_backfill() {
		if ( get_option( 'dealroot_sources_filled' ) ) {
			return;
		}

		update_option( 'dealroot_sources_filled', 1, false );
		wp_schedule_single_event( time(), self::BACKFILL );
	}

	/**
	 * A new lead without a source gets one, an order after a few minutes.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public function created( $lead_id ) {
		$lead = Leads::get( $lead_id );

		if ( ! $lead || '' !== (string) $lead->channel || 'manual' === $lead->form_plugin ) {
			return;
		}

		if ( 'order' === $lead->form_plugin ) {
			wp_schedule_single_event( time() + self::WAIT * MINUTE_IN_SECONDS, self::HOOK, array( (int) $lead_id ) );
			return;
		}

		self::fill( $lead_id );
	}

	/**
	 * Gives a lead that still has no source the one of its order, or direct.
	 *
	 * @param int $lead_id Lead ID.
	 * @return bool Whether the lead got a source.
	 */
	public static function fill( $lead_id ) {
		global $wpdb;

		$lead = Leads::get( $lead_id );

		if ( ! $lead || '' !== (string) $lead->channel || 'manual' === $lead->form_plugin ) {
			return false;
		}

		$touch = self::from_order( $lead );
		$from  = null === $touch ? 'none' : 'woocommerce';
		$touch = null === $touch ? array() : $touch;

		$columns = array(
			'channel'       => Attribution::channel( $touch ),
			'source'        => Attribution::source( $touch ),
			'medium'        => Attribution::medium( $touch ),
			'campaign'      => $touch['utm_campaign'] ?? '',
			'last_channel'  => Attribution::channel( $touch ),
			'last_source'   => Attribution::source( $touch ),
			'last_medium'   => Attribution::medium( $touch ),
			'last_campaign' => $touch['utm_campaign'] ?? '',
			'attribution'   => wp_json_encode(
				$touch
					? array(
						'first' => $touch,
						'last'  => $touch,
						'from'  => $from,
					)
					: array( 'from' => $from )
			),
		);

		if ( '' === (string) $lead->landing_page && ! empty( $touch['lp'] ) ) {
			$columns['landing_page'] = $touch['lp'];
		}

		// The source of a later visit may have arrived meanwhile: only a lead still without one changes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$changed = (int) $wpdb->update(
			Installer::table(),
			$columns,
			array(
				'id'      => (int) $lead_id,
				'channel' => '',
			)
		);

		return $changed > 0;
	}

	/**
	 * The source WooCommerce recorded with the order of a lead.
	 *
	 * @param object $lead Lead.
	 * @return array|null Touch, null when there is no order or nothing recorded.
	 */
	private static function from_order( $lead ) {
		if ( ! function_exists( 'wc_get_order' ) || ! in_array( $lead->form_plugin, array( 'woocommerce', 'order' ), true ) ) {
			return null;
		}

		$order = wc_get_order( absint( $lead->form_id ) );

		return $order instanceof \WC_Order ? self::order_touch( $order ) : null;
	}

	/**
	 * The source WooCommerce recorded with an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array|null Touch, empty for a visit without a source, null when nothing is recorded.
	 */
	public static function order_touch( $order ) {
		$meta = static function ( $key ) use ( $order ) {
			return (string) $order->get_meta( '_wc_order_attribution_' . $key );
		};

		$type = $meta( 'source_type' );

		if ( '' === $type ) {
			return null;
		}

		$touch = array(
			'utm_source'   => $meta( 'utm_source' ),
			'utm_medium'   => $meta( 'utm_medium' ),
			'utm_campaign' => $meta( 'utm_campaign' ),
			'utm_content'  => $meta( 'utm_content' ),
			'utm_term'     => $meta( 'utm_term' ),
			'ref'          => (string) preg_replace( '#^https?://#i', '', $meta( 'referrer' ) ),
			'lp'           => $meta( 'session_entry' ),
		);

		// WooCommerce names the kind of visit: typed in or placed by the shop have no source, and
		// a link on another website is told by that website, as Dealroot tells it.
		if ( in_array( $type, array( 'typein', 'admin', 'mobile_app', 'referral' ), true ) ) {
			$touch['utm_source'] = '';
			$touch['utm_medium'] = '';
		}

		if ( ! in_array( $type, array( 'referral', 'organic', 'utm' ), true ) ) {
			$touch['ref'] = '';
		}

		// WooCommerce calls the source "(direct)" and the medium "(none)" for typed-in visits.
		foreach ( array( 'utm_source', 'utm_medium' ) as $key ) {
			if ( in_array( $touch[ $key ], array( '(direct)', '(none)', '(not set)' ), true ) ) {
				$touch[ $key ] = '';
			}
		}

		// A visit WooCommerce recorded without any source is still an answer: direct.
		return Attribution::sanitize_touch( $touch );
	}

	/**
	 * Fills the leads that came before this, a batch at a time.
	 */
	public static function backfill() {
		global $wpdb;

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id FROM %i WHERE channel = '' AND form_plugin <> 'manual' AND created_at < %s ORDER BY id LIMIT %d",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - self::WAIT * MINUTE_IN_SECONDS ),
				self::BATCH
			)
		);

		foreach ( $ids as $id ) {
			self::fill( (int) $id );
		}

		if ( count( $ids ) === self::BATCH && ! wp_next_scheduled( self::BACKFILL ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::BACKFILL );
		}
	}

	/**
	 * Whether the source of a lead was given by Dealroot rather than recorded: from its order
	 * in WooCommerce, or direct for want of any.
	 *
	 * @param object $lead Lead.
	 * @return string woocommerce, none or empty.
	 */
	public static function given( $lead ) {
		$attribution = json_decode( (string) $lead->attribution, true );

		return is_array( $attribution ) && in_array( $attribution['from'] ?? '', array( 'woocommerce', 'none' ), true ) ? $attribution['from'] : '';
	}
}
