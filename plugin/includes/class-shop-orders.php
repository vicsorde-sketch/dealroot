<?php
/**
 * Orders of a shop built into the theme.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Shops built into a theme or a small plugin often keep their orders as a post type of their
 * own, e.g. "Bestellungen". The purchase event in the browser does not always reach Dealroot:
 * the buyer declines cookies, blocks trackers or never comes back from the payment page. So the
 * orders are also read where the shop saves them: when an order of such a post type is paid,
 * it is saved as a won deal from the server, with buyer, amount and products. When the browser
 * reports the same order, both become one lead by the order number.
 *
 * Nothing is configured: the post type is recognised by its name, and number, amount, buyer,
 * products and payment status by the names and values of its fields, wherever the shop keeps
 * them, also inside an array.
 */
class Shop_Orders {

	/**
	 * Marks an order that was handed over, with the time.
	 */
	const DONE = '_dealroot_order';

	/**
	 * Time from which orders are handed over, so a shop's older orders are not added by an edit.
	 */
	const SINCE_OPTION = 'dealroot_shop_orders_since';

	/**
	 * Orders older than this are only added with the button.
	 */
	const FRESH = 7 * DAY_IN_SECONDS;

	/**
	 * Days the button reaches back.
	 */
	const BACKFILL_DAYS = 60;

	/**
	 * Words in the name of a post type that holds orders.
	 */
	const TYPE_WORDS = '/(order|bestellung|commande|pedido|ordine|bestelling|zamowieni|zamówieni|заказ|замовлен)/iu';

	/**
	 * Words in the name of a post type of orders that were never placed.
	 */
	const NOT_ORDER_WORDS = '/(abgebroch|abbruch|abbrüch|abandon|cart|warenkorb|basket|entwurf|draft|panier|carrito|carrello|winkelwagen|koszyk|корзин|кошик|abandonn|abbandon|porzuc|брош|покинут)/iu';

	/**
	 * Words of a status that undoes a sale.
	 */
	const CANCEL_WORDS = '/^(cancell?ed|refunded|voided|storniert|erstattet|rückerstattet|zurückerstattet|annulée?|remboursée?|cancelad[oa]|reembolsad[oa]|annullat[oa]|rimborsat[oa]|geannuleerd|terugbetaald|anulowan[aey]?|zwrócon[aey]?|отмен[её]н[оа]?|возвращ[её]н[оа]?|скасован[оа]?|повернут[оа]?)$/iu';

	/**
	 * Words of a status of an order that is not paid yet.
	 */
	const OPEN_WORDS = '/^(new|neu|pending|on[-_]?hold|offen|open|unpaid|unbezahlt|failed|fehlgeschlagen|awaiting[-_ ]?payment|nouvelle?|en[-_]?attente|nuevo|pendiente|nuovo|in[-_]?attesa|nieuw|nowe|oczekuj\w*|новый|ожида\w*|новий|очіку\w*)$/iu';

	/**
	 * Statuses of a post that are no order yet, whatever the shop calls the others.
	 */
	const NOT_YET = array( 'draft', 'auto-draft', 'pending', 'future', 'trash', 'inherit' );

	/**
	 * Values of a status that mean paid.
	 */
	const PAID_WORDS = '/^(paid|bezahlt|completed?|complete|succeeded|payé|paye|pagado|pagato|betaald|opłacon[aey]?|oplacon[aey]?|оплачен[оа]?|сплачен[оа]?)$/iu';

	/**
	 * Orders changed in this request, read once at its end.
	 *
	 * @var array<int, bool>
	 */
	private static $pending = array();

	/**
	 * Post types that hold orders, once found.
	 *
	 * @var string[]|null
	 */
	private static $types = null;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'added_post_meta', array( __CLASS__, 'meta_saved' ), 30, 2 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_saved' ), 30, 2 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'check' ), 30 );
		add_action( 'wp_trash_post', array( __CLASS__, 'binned' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'binned' ) );
		add_action( 'admin_post_dealroot_shop_orders_backfill', array( __CLASS__, 'handle_backfill' ) );
		add_action( self::CATCH_UP_HOOK, array( __CLASS__, 'catch_up' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule_catch_up' ) );
	}

	/**
	 * Orders the shop marked with a status of its own were not read before 1.3.1: they are
	 * added once, with their dates and without notices.
	 */
	const CATCH_UP_OPTION = 'dealroot_shop_orders_caught_up';
	const CATCH_UP_HOOK   = 'dealroot_shop_orders_catch_up';
	const CATCH_UP_DAYS   = 30;

	/**
	 * Plans the catch-up once.
	 */
	public static function schedule_catch_up() {
		if ( get_option( self::CATCH_UP_OPTION ) || ! self::enabled() || ! self::types() ) {
			return;
		}

		update_option( self::CATCH_UP_OPTION, time(), false );
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CATCH_UP_HOOK );
	}

	/**
	 * Adds the paid orders of the last weeks Dealroot does not know yet.
	 */
	public static function catch_up() {
		self::add_earlier( self::CATCH_UP_DAYS );
	}

	/**
	 * Hands over the paid orders of the last days that were not handed over.
	 *
	 * @param int $days Days back.
	 * @return int Orders added.
	 */
	private static function add_earlier( $days ) {
		if ( ! self::enabled() || ! self::types() ) {
			return 0;
		}

		$posts = get_posts(
			array(
				'post_type'   => self::types(),
				'post_status' => self::order_statuses(),
				'numberposts' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Once; a shop has fewer orders in these weeks.
				'fields'      => 'ids',
				'orderby'     => 'date',
				'order'       => 'ASC',
				'date_query'  => array( array( 'after' => gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) ),
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Once.
					array(
						'key'     => self::DONE,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		$added = 0;

		foreach ( $posts as $post_id ) {
			$added += self::hand_over( (int) $post_id, true ) ? 1 : 0;
		}

		return $added;
	}

	/**
	 * Statuses of posts that can be orders: published, private and every status a shop adds,
	 * e.g. "Paid" or "In preparation", as WooCommerce does with its own.
	 *
	 * @return string[]
	 */
	public static function order_statuses() {
		return array_values( array_diff( array_keys( get_post_stati() ), self::NOT_YET ) );
	}

	/**
	 * The status of the post in words, e.g. "bezahlt" for "bestellung-bezahlt" or "wc-completed",
	 * empty for the statuses of WordPress itself.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function own_status( $post_id ) {
		$status = (string) get_post_status( $post_id );

		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			return '';
		}

		$type   = (string) get_post_type( $post_id );
		$status = preg_replace( '/^(' . preg_quote( $type, '/' ) . '|wc|order|status)[-_]/i', '', $status );

		return str_replace( '_', '-', (string) $status );
	}

	/**
	 * Whether orders are read: with the purchase orders setting on and without WooCommerce,
	 * whose orders have their own integration.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) Settings::get( 'purchase_orders' ) && ! class_exists( '\\WooCommerce' );
	}

	/**
	 * Post types of the site that hold orders.
	 *
	 * @return string[]
	 */
	public static function types() {
		if ( null !== self::$types ) {
			return self::$types;
		}

		$types = array();

		foreach ( get_post_types( array( '_builtin' => false ), 'objects' ) as $type ) {
			if ( in_array( $type->name, array( 'shop_order', 'shop_order_refund', 'shop_order_placehold', 'edd_payment', 'wpsc-product' ), true ) || 0 === strpos( $type->name, 'dealroot' ) ) {
				continue;
			}

			$names = $type->name . ' ' . $type->label . ' ' . ( $type->labels->singular_name ?? '' );

			// Abandoned carts and drafts are kept like orders by many shops, but were never paid.
			if ( preg_match( self::TYPE_WORDS, $names ) && ! preg_match( self::NOT_ORDER_WORDS, $names ) ) {
				$types[] = $type->name;
			}
		}

		// Post types are registered on init; asked earlier, the list is not kept.
		if ( did_action( 'init' ) ) {
			self::$types = $types;
		}

		return $types;
	}

	/**
	 * Checks the order after its fields were saved: many shops save them after the post.
	 *
	 * @param int $meta_id Meta ID.
	 * @param int $post_id Post ID.
	 */
	public static function meta_saved( $meta_id, $post_id ) {
		self::check( (int) $post_id );
	}

	/**
	 * Hands an order over once when it is paid.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function check( $post_id ) {
		$post_id = (int) $post_id;

		if ( isset( self::$pending[ $post_id ] ) || ! self::enabled() ) {
			return;
		}

		$type = get_post_type( $post_id );

		if ( ! $type || ! in_array( $type, self::types(), true ) ) {
			return;
		}

		// Shops write the status, the number and the title one after another, often in this
		// order: the order is read when the request is done, with all of them in place.
		if ( ! self::$pending ) {
			add_action( 'shutdown', array( __CLASS__, 'hand_over_pending' ), 5 );
		}

		self::$pending[ $post_id ] = true;
	}

	/**
	 * Hands over the orders changed in this request.
	 */
	public static function hand_over_pending() {
		$pending       = array_keys( self::$pending );
		self::$pending = array();

		foreach ( $pending as $post_id ) {
			clean_post_cache( $post_id );

			// A sale told before that the shop cancelled or refunded since.
			if ( get_post_meta( $post_id, self::DONE, true ) ) {
				if ( self::cancelled( $post_id ) ) {
					Orders::undone( self::number( $post_id, self::fields( $post_id ) ), false );
				}
				continue;
			}

			$created = (int) get_post_time( 'U', true, $post_id );

			if ( time() - $created > self::FRESH || $created < self::since() ) {
				continue;
			}

			self::hand_over( $post_id, false );
		}
	}

	/**
	 * Saves a paid order as a won deal.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $earlier Added with the button: keeps the date of the order, without notices.
	 * @return bool Whether it was handed over.
	 */
	private static function hand_over( $post_id, $earlier ) {
		$status = (string) get_post_status( $post_id );

		// A draft is no order yet; an order a shop marks as new or unpaid waits for the payment.
		if ( in_array( $status, self::NOT_YET, true ) || preg_match( self::OPEN_WORDS, self::own_status( $post_id ) ) || preg_match( self::CANCEL_WORDS, self::own_status( $post_id ) ) ) {
			return false;
		}

		$order = self::read( $post_id );

		if ( ! $order ) {
			return false;
		}

		// Marked first, so fields saved after this one do not hand it over twice.
		update_post_meta( $post_id, self::DONE, time() );

		if ( $earlier ) {
			$order['date']  = get_post_time( 'Y-m-d H:i:s', true, $post_id );
			$order['quiet'] = true;
		}

		return Orders::paid( $order ) > 0;
	}

	/**
	 * An order told before that was moved to the bin or deleted: a test or a mistake, so its
	 * lead goes too. Shops cancel real orders with a status, see cancelled().
	 *
	 * @param int $post_id Post ID.
	 */
	public static function binned( $post_id ) {
		$post_id = (int) $post_id;
		$type    = get_post_type( $post_id );

		if ( ! $type || ! in_array( $type, self::types(), true ) || ! get_post_meta( $post_id, self::DONE, true ) ) {
			return;
		}

		Orders::undone( self::number( $post_id, self::fields( $post_id ) ), true );

		// Restored from the bin, it is read again like a new order.
		delete_post_meta( $post_id, self::DONE );
	}

	/**
	 * Whether the status of an order says it was cancelled or refunded.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function cancelled( $post_id ) {
		if ( preg_match( self::CANCEL_WORDS, self::own_status( $post_id ) ) ) {
			return true;
		}

		foreach ( self::fields( $post_id ) as $path => $value ) {
			if ( preg_match( '/(^|_)(status|state|zustand)$/', self::last( $path ) ) && is_scalar( $value ) && preg_match( self::CANCEL_WORDS, trim( (string) $value ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Custom fields of a post, flattened, without the hidden ones.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed> Path => value.
	 */
	private static function fields( $post_id ) {
		$fields = array();

		foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
			if ( 0 === strpos( (string) $key, '_' ) || ! isset( $values[0] ) ) {
				continue;
			}

			self::flatten( (string) $key, maybe_unserialize( $values[0] ), $fields );
		}

		return $fields;
	}

	/**
	 * The order of a post when it is paid: number, amount, currency, products and buyer.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null Null when it is not a paid order.
	 */
	public static function read( $post_id ) {
		$fields  = self::fields( $post_id );
		$status  = '';
		$payment = '';
		$test    = false;

		foreach ( $fields as $path => $value ) {
			$last = self::last( $path );

			// The status of the payment counts before any other, e.g. of the delivery.
			if ( preg_match( '/(^|_)(status|state|zustand)$/', $last ) ) {
				if ( '' === $payment && preg_match( '/(zahlung|payment|paid|pay|paiement|pago|pagamento|betaling|platnosc|płatnoś|оплат|платеж|платіж)/u', $path ) ) {
					$payment = (string) $value;
				} elseif ( '' === $status ) {
					$status = (string) $value;
				}
			}

			if ( preg_match( '/(method|methode|gateway|zahlungsart)$/', $last ) && 'test' === strtolower( (string) $value ) ) {
				$test = true;
			}
		}

		// The status of the post, e.g. "Paid", when no field tells about the payment.
		$status = '' !== $payment ? $payment : $status;

		// Without any status field a published order counts as paid, and so does an order in a
		// status of the shop's own that is neither open nor cancelled (see hand_over()), e.g.
		// "In preparation"; test payments never.
		if ( $test || ( '' !== $status && ! preg_match( self::PAID_WORDS, trim( $status ) ) ) ) {
			return null;
		}

		$number = self::number( $post_id, $fields );
		$value  = self::amount( $fields );

		if ( '' === $number || $value <= 0 ) {
			return null;
		}

		$buyer = self::buyer( $fields );

		return array(
			'number'   => $number,
			'value'    => $value,
			'currency' => self::currency( $fields ),
			'items'    => self::items( $post_id ),
			'name'     => $buyer['name'],
			'email'    => $buyer['email'],
			'phone'    => $buyer['phone'],
		);
	}

	/**
	 * Flattens fields to paths such as "order_data.customer.email".
	 *
	 * @param string $path   Path so far.
	 * @param mixed  $value  Value.
	 * @param array  $fields Flat fields, by path.
	 * @param int    $depth  Depth.
	 */
	private static function flatten( $path, $value, array &$fields, $depth = 0 ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}

		if ( is_array( $value ) ) {
			if ( $depth < 4 ) {
				foreach ( $value as $key => $inner ) {
					self::flatten( $path . '.' . $key, $inner, $fields, $depth + 1 );
				}
			}

			return;
		}

		if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
			$fields[ strtolower( $path ) ] = trim( (string) $value );
		}
	}

	/**
	 * The last part of a path.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function last( $path ) {
		$parts = explode( '.', $path );

		return (string) end( $parts );
	}

	/**
	 * Whether a path belongs to someone other than the buyer, e.g. the recipient of a gift.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function other_person( $path ) {
		return (bool) preg_match( '/(empfaenger|empfänger|recipient|shipping|liefer|delivery|destinatai|destinatar|odbiorc|получател|отримувач|ontvanger|kurier|courier)/u', $path );
	}

	/**
	 * Order number: a field named like it, otherwise a code in the title, otherwise the post ID.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $fields  Flat fields.
	 * @return string
	 */
	private static function number( $post_id, array $fields ) {
		$found = '';
		$title = preg_match( '/[A-Z]{1,6}[-_]?\d[\w-]{2,40}|#\d{2,20}/', (string) get_the_title( $post_id ), $match ) ? ltrim( $match[0], '#' ) : '';

		// The number in the title, e.g. "BZ-2026-000148 – Leon", is the one the buyer sees on the
		// thank-you page and in the email, so the browser reports it too; a bare digit field
		// next to it is an internal counter or ID.
		$counter = '' !== $title && ! ctype_digit( $title );

		foreach ( $fields as $path => $value ) {
			$last = self::last( $path );

			if ( ! preg_match( '/(nummer|number|numero|número|nr|no|num|номер)$/u', $last ) || ! preg_match( '/^[\w.\-#\/:]{1,64}$/', $value ) || self::other_person( $path ) || preg_match( '/(haus|house|street|strasse|straße|plz|zip|postal|(^|_|-)(tel|telefon|phone|handy|mobil)|kunden|customer|client|ust_?id|vat|tax|steuer|iban|konto|account|card|karte|transak|transact)/u', $last ) ) {
				continue;
			}

			if ( $counter && ctype_digit( $value ) ) {
				continue;
			}

			// A field named after the order wins over a number of something else.
			if ( preg_match( '/(order|bestell|commande|pedido|ordine|bestelling|zamow|zamów|заказ|замовл)/u', $last ) ) {
				return $value;
			}

			$found = '' === $found ? $value : $found;
		}

		if ( '' !== $found ) {
			return $found;
		}

		return '' !== $title ? $title : (string) $post_id;
	}

	/**
	 * Amount paid: the field named total, otherwise the largest named like an amount.
	 *
	 * @param array $fields Flat fields.
	 * @return float
	 */
	private static function amount( array $fields ) {
		$total = 0.0;
		$other = 0.0;

		foreach ( $fields as $path => $value ) {
			$last = self::last( $path );

			if ( ! is_numeric( str_replace( ',', '.', $value ) ) ) {
				continue;
			}

			$number = round( (float) str_replace( ',', '.', $value ), 2 );

			if ( preg_match( '/(gesamt|total|grand|amount_paid|endbetrag|итого|razem|totale)/u', $last ) && ! preg_match( '/(zwischen|sub|netto|net|tax|mwst|vat|steuer|shipping|liefer|discount|rabatt)/u', $last ) ) {
				$total = max( $total, $number );
			} elseif ( preg_match( '/(summe|sum|amount|betrag|montant|importe|importo|bedrag|kwota|сумма|сума)$/u', $last ) && ! preg_match( '/(zwischen|sub|netto|net|tax|mwst|vat|steuer|discount|rabatt)/u', $path ) ) {
				$other = max( $other, $number );
			}
		}

		return $total > 0 ? $total : $other;
	}

	/**
	 * Currency of the order, or the default currency of Dealroot.
	 *
	 * @param array $fields Flat fields.
	 * @return string
	 */
	private static function currency( array $fields ) {
		foreach ( $fields as $path => $value ) {
			if ( preg_match( '/(currency|waehrung|währung|devise|moneda|valuta|waluta|валют)/u', self::last( $path ) ) && preg_match( '/^[A-Za-z]{3}$/', $value ) ) {
				return strtoupper( $value );
			}
		}

		return (string) Settings::get( 'currency' );
	}

	/**
	 * Name, email address and phone number of the buyer.
	 *
	 * @param array $fields Flat fields.
	 * @return array{name: string, email: string, phone: string}
	 */
	private static function buyer( array $fields ) {
		$list = array();

		foreach ( $fields as $path => $value ) {
			// Entries of a list are products, not the buyer.
			if ( ! self::other_person( $path ) && ! preg_match( '/\.\d+(\.|$)/', $path ) ) {
				$list[] = array(
					'label' => self::last( $path ),
					'name'  => self::last( $path ),
					'type'  => '',
					'value' => $value,
				);
			}
		}

		return Capture::contact_of( $list );
	}

	/**
	 * Products: a list of entries with a name, as shops keep the cart.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	private static function items( $post_id ) {
		$names = array();

		foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
			if ( 0 === strpos( (string) $key, '_' ) || ! isset( $values[0] ) ) {
				continue;
			}

			self::find_items( maybe_unserialize( $values[0] ), $names, 0 );
		}

		return array_slice( array_values( array_unique( $names ) ), 0, 20 );
	}

	/**
	 * Collects product names from lists of arrays.
	 *
	 * @param mixed    $value Value.
	 * @param string[] $names Names found.
	 * @param int      $depth Depth.
	 */
	private static function find_items( $value, array &$names, $depth ) {
		if ( ! is_array( $value ) || $depth > 3 ) {
			return;
		}

		foreach ( $value as $key => $entry ) {
			if ( is_int( $key ) && is_array( $entry ) ) {
				$name = '';

				foreach ( array( 'name', 'title', 'titel', 'produkt', 'product', 'product_name', 'item_name', 'nom', 'nombre', 'nome', 'naam', 'nazwa', 'название', 'назва' ) as $field ) {
					if ( isset( $entry[ $field ] ) && is_scalar( $entry[ $field ] ) && '' !== trim( (string) $entry[ $field ] ) ) {
						$name = trim( (string) $entry[ $field ] );
						break;
					}
				}

				$count = (int) ( $entry['menge'] ?? $entry['quantity'] ?? $entry['qty'] ?? $entry['anzahl'] ?? 1 );

				if ( '' !== $name ) {
					$names[] = ( $count > 1 ? $count . ' × ' : '' ) . mb_substr( $name, 0, 200 );
					continue;
				}
			}

			self::find_items( $entry, $names, $depth + 1 );
		}
	}

	/**
	 * Time from which orders are handed over: when this part of Dealroot first ran.
	 *
	 * @return int
	 */
	private static function since() {
		$since = (int) get_option( self::SINCE_OPTION );

		if ( ! $since ) {
			$since = time() - self::FRESH;
			add_option( self::SINCE_OPTION, $since, '', false );
		}

		return $since;
	}

	/**
	 * Adds the paid orders of the last weeks that are not in Dealroot yet, with their dates.
	 */
	public static function handle_backfill() {
		check_admin_referer( 'dealroot_shop_orders_backfill' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dealroot' ), 403 );
		}

		$added = self::add_earlier( self::BACKFILL_DAYS );

		wp_safe_redirect( add_query_arg( 'dealroot_orders_added', $added, admin_url( 'admin.php?page=' . Admin\Admin::SETTINGS_PAGE ) ) . '#dealroot-section-sales' );
		exit;
	}
}
