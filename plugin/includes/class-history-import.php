<?php
/**
 * The enquiries and orders a site had before Dealroot.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Most form plugins keep their entries, and WooCommerce keeps its orders with the source it
 * recorded. Dealroot reads those of the last twelve months once, when the owner asks for it, so
 * the reports show a year on the first day instead of an empty screen.
 *
 * - Entries of Flamingo and CFDB7 (Contact Form 7), Gravity Forms, WPForms, Fluent Forms,
 *   Forminator, Ninja Forms and Elementor Pro become leads with their date, form and fields.
 * - Their source is what the entry itself says: hidden fields such as utm_source or gclid, and
 *   campaign parameters in the address of the page it was sent from. Without either, the lead
 *   stays "Not tracked", as Dealroot cannot know more.
 * - Paid WooCommerce orders become won deals with their amount and the source WooCommerce
 *   recorded.
 *
 * Only entries older than the first lead Dealroot saved from the same plugin are read, so
 * nothing is counted twice, and an imported lead is never announced: no notification, no
 * conversion for the ad platforms, no message to anyone.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class History_Import {

	/**
	 * Option with the state of the import.
	 *
	 * @var string
	 */
	const OPTION = 'dealroot_history';

	/**
	 * Event that imports the next batch.
	 *
	 * @var string
	 */
	const HOOK = 'dealroot_history_import';

	/**
	 * How far back the import reads, in days.
	 *
	 * @var int
	 */
	const DAYS = 365;

	/**
	 * Entries read per source and run.
	 *
	 * @var int
	 */
	const BATCH = 100;

	/**
	 * Counted sources, kept for an hour, as counting reads several tables.
	 *
	 * @var string
	 */
	const COUNTED = 'dealroot_history_counted';

	/**
	 * Plugins that keep the entries of another form plugin, whose leads are its leads.
	 *
	 * @var array<string, string>
	 */
	const KEPT_FOR = array( 'cfdb7' => 'cf7' );

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_post_dealroot_history_import', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_dealroot_history_hide', array( __CLASS__, 'handle_hide' ) );
		// WP-Cron may not run on a quiet site: the screens of Dealroot move the import on too.
		add_action( 'admin_init', array( __CLASS__, 'nudge' ) );
	}

	/**
	 * Sources Dealroot can read, with their names.
	 *
	 * @return array<string, string> Form plugin key => name.
	 */
	public static function sources() {
		return array(
			'cfdb7'        => 'Contact Form 7 (CFDB7)',
			'cf7'          => 'Contact Form 7',
			'gravityforms' => 'Gravity Forms',
			'wpforms'      => 'WPForms',
			'fluentforms'  => 'Fluent Forms',
			'forminator'   => 'Forminator',
			'ninjaforms'   => 'Ninja Forms',
			'elementor'    => 'Elementor',
			'woocommerce'  => 'WooCommerce',
		);
	}

	/**
	 * State of the import.
	 *
	 * @return array{state: string, sources: array, imported: int, orders: int, started: int}
	 */
	public static function state() {
		$state = get_option( self::OPTION );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'state'    => '',
				'sources'  => array(),
				'imported' => 0,
				'orders'   => 0,
				'started'  => 0,
			)
		);
	}

	/**
	 * How many entries each source holds that Dealroot has not seen.
	 *
	 * @param bool $fresh Count again instead of using the last count.
	 * @return array<string, int> Form plugin key => entries, only sources with any.
	 */
	public static function counts( $fresh = false ) {
		$counted = get_transient( self::COUNTED );

		if ( ! $fresh && is_array( $counted ) ) {
			return $counted;
		}

		$counts = array();

		foreach ( array_keys( self::sources() ) as $key ) {
			try {
				$count = self::count( $key );
			} catch ( \Throwable $e ) {
				$count = 0;
			}

			if ( $count > 0 ) {
				$counts[ $key ] = $count;
			}
		}

		set_transient( self::COUNTED, $counts, HOUR_IN_SECONDS );

		return $counts;
	}

	/**
	 * Starts the import, from the button on the overview.
	 */
	public static function handle_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dealroot' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'dealroot_history_import' );

		$state = self::state();

		if ( 'running' !== $state['state'] ) {
			$sources = array();

			foreach ( self::counts( true ) as $key => $count ) {
				$sources[ $key ] = array(
					'total'  => $count,
					'cursor' => 0,
					'done'   => false,
					'until'  => self::until( $key ),
				);
			}

			update_option(
				self::OPTION,
				array(
					'state'    => $sources ? 'running' : 'done',
					'sources'  => $sources,
					'imported' => 0,
					'orders'   => 0,
					'started'  => time(),
				),
				false
			);

			// The first batch right away, so the screen shows progress when it opens again.
			self::run();
		}

		wp_safe_redirect( Admin\Shell::url( Admin\Admin::PAGE ) );
		exit;
	}

	/**
	 * Hides the offer for good.
	 */
	public static function handle_hide() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dealroot' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'dealroot_history_hide' );

		$state          = self::state();
		$state['state'] = 'running' === $state['state'] ? 'running' : 'hidden';
		update_option( self::OPTION, $state, false );

		wp_safe_redirect( Admin\Shell::url( Admin\Admin::PAGE ) );
		exit;
	}

	/**
	 * Moves a running import on when an admin screen opens and no run happened for a while.
	 */
	public static function nudge() {
		if ( wp_doing_ajax() || 'running' !== self::state()['state'] || get_transient( 'dealroot_history_lock' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}

		$next = wp_next_scheduled( self::HOOK );

		if ( $next && $next < time() - MINUTE_IN_SECONDS ) {
			self::run();
		}
	}

	/**
	 * Imports the next batch of every source and plans the next run.
	 */
	public static function run() {
		$state = self::state();

		if ( 'running' !== $state['state'] || get_transient( 'dealroot_history_lock' ) ) {
			return;
		}

		set_transient( 'dealroot_history_lock', 1, 2 * MINUTE_IN_SECONDS );

		foreach ( $state['sources'] as $key => $source ) {
			if ( ! empty( $source['done'] ) ) {
				continue;
			}

			try {
				$rows = self::rows( $key, (int) $source['cursor'], (string) $source['until'] );
			} catch ( \Throwable $e ) {
				$rows = array();
			}

			foreach ( $rows as $row ) {
				$state['sources'][ $key ]['cursor'] = max( (int) $state['sources'][ $key ]['cursor'], (int) $row['id'] );

				if ( self::save( $key, $row ) ) {
					'woocommerce' === $key ? ++$state['orders'] : ++$state['imported'];
				}
			}

			if ( count( $rows ) < self::BATCH ) {
				$state['sources'][ $key ]['done'] = true;
			}
		}

		$open = array_filter(
			$state['sources'],
			static function ( $source ) {
				return empty( $source['done'] );
			}
		);

		$state['state'] = $open ? 'running' : 'done';
		update_option( self::OPTION, $state, false );
		delete_transient( 'dealroot_history_lock' );
		delete_transient( self::COUNTED );

		if ( $open ) {
			wp_schedule_single_event( time() + 20, self::HOOK );
		}
	}

	/**
	 * The panel on the overview: what was found, the import running, or what it brought.
	 */
	public static function panel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$state = self::state();

		if ( 'hidden' === $state['state'] ) {
			return;
		}

		if ( 'done' === $state['state'] ) {
			// Shown for a week after the import, then the report speaks for itself.
			if ( $state['started'] < time() - WEEK_IN_SECONDS || ( ! $state['imported'] && ! $state['orders'] ) ) {
				return;
			}

			self::done_panel( $state );
			return;
		}

		if ( 'running' === $state['state'] ) {
			self::running_panel( $state );
			return;
		}

		$counts = self::counts();

		if ( ! $counts ) {
			return;
		}

		self::offer_panel( $counts );
	}

	/**
	 * Offers the import of what was found.
	 *
	 * @param array<string, int> $counts Entries per source.
	 */
	private static function offer_panel( array $counts ) {
		// CFDB7 and Flamingo hold the same messages when both are active: count them once.
		foreach ( self::KEPT_FOR as $extra => $plugin ) {
			if ( isset( $counts[ $extra ], $counts[ $plugin ] ) ) {
				unset( $counts[ $counts[ $extra ] < $counts[ $plugin ] ? $extra : $plugin ] );
			}
		}

		$names   = self::sources();
		$orders  = (int) ( $counts['woocommerce'] ?? 0 );
		$entries = array_sum( $counts ) - $orders;
		$where   = array();

		foreach ( $counts as $key => $count ) {
			if ( 'woocommerce' !== $key ) {
				$where[] = $names[ $key ];
			}
		}

		if ( $entries && $orders ) {
			$found = sprintf(
				/* translators: 1: number of enquiries, 2: names of form plugins, 3: number of orders */
				__( 'Your site has %1$s enquiries in %2$s and %3$s paid orders in WooCommerce from the last 12 months that Dealroot has not seen yet.', 'dealroot' ),
				number_format_i18n( $entries ),
				wp_sprintf_l( '%l', $where ),
				number_format_i18n( $orders )
			);
		} elseif ( $orders ) {
			$found = sprintf(
				/* translators: %s: number of orders */
				__( 'Your shop has %s paid orders from the last 12 months that Dealroot has not seen yet.', 'dealroot' ),
				number_format_i18n( $orders )
			);
		} else {
			$found = sprintf(
				/* translators: 1: number of enquiries, 2: names of form plugins */
				__( 'Your site has %1$s enquiries in %2$s from the last 12 months that Dealroot has not seen yet.', 'dealroot' ),
				number_format_i18n( $entries ),
				wp_sprintf_l( '%l', $where )
			);
		}
		?>
		<section class="dealroot-panel dealroot-history">
			<div class="dealroot-history__text">
				<h2><?php esc_html_e( 'Start with the past year, not with an empty report', 'dealroot' ); ?></h2>
				<p><?php echo esc_html( $found ); ?></p>
				<p class="dealroot-muted"><?php esc_html_e( 'Import them, and the reports show right away which channels brought enquiries and customers. Where an entry says where the visitor came from, in hidden UTM fields, a gclid or the address of the page, that source is kept; the others count as not tracked. Nobody is notified and nothing is sent to ad platforms.', 'dealroot' ); ?></p>
			</div>
			<div class="dealroot-history__actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="dealroot_history_import">
					<?php wp_nonce_field( 'dealroot_history_import' ); ?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Import the last 12 months', 'dealroot' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="dealroot_history_hide">
					<?php wp_nonce_field( 'dealroot_history_hide' ); ?>
					<button type="submit" class="button-link"><?php esc_html_e( 'No, thanks', 'dealroot' ); ?></button>
				</form>
			</div>
		</section>
		<?php
	}

	/**
	 * Progress of a running import.
	 *
	 * @param array $state State.
	 */
	private static function running_panel( array $state ) {
		$total = 0;

		foreach ( $state['sources'] as $source ) {
			$total += (int) $source['total'];
		}

		$done  = (int) $state['imported'] + (int) $state['orders'];
		$share = $total ? min( 100, (int) round( $done / $total * 100 ) ) : 0;
		?>
		<section class="dealroot-panel dealroot-history is-running">
			<div class="dealroot-history__text">
				<h2><?php esc_html_e( 'Importing the past year', 'dealroot' ); ?></h2>
				<p>
					<?php
					/* translators: 1: entries imported, 2: entries found */
					echo esc_html( sprintf( __( '%1$s of %2$s imported. This runs in the background; reload the page to see the progress.', 'dealroot' ), number_format_i18n( $done ), number_format_i18n( $total ) ) );
					?>
				</p>
				<span class="dealroot-history__track"><span style="--dr-share: <?php echo esc_attr( (string) $share ); ?>%"></span></span>
			</div>
		</section>
		<?php
	}

	/**
	 * What the import brought, with the way to the year's report.
	 *
	 * @param array $state State.
	 */
	private static function done_panel( array $state ) {
		$parts = array();

		if ( $state['imported'] ) {
			/* translators: %s: number of enquiries */
			$parts[] = sprintf( _n( '%s enquiry', '%s enquiries', (int) $state['imported'], 'dealroot' ), number_format_i18n( (int) $state['imported'] ) );
		}

		if ( $state['orders'] ) {
			/* translators: %s: number of orders */
			$parts[] = sprintf( _n( '%s order', '%s orders', (int) $state['orders'], 'dealroot' ), number_format_i18n( (int) $state['orders'] ) );
		}
		?>
		<section class="dealroot-panel dealroot-history is-done">
			<div class="dealroot-history__text">
				<h2>
					<?php
					/* translators: %s: e.g. "340 enquiries and 120 orders" */
					echo esc_html( sprintf( __( 'Imported: %s from the last 12 months', 'dealroot' ), wp_sprintf_l( '%l', $parts ) ) );
					?>
				</h2>
				<p class="dealroot-muted"><?php esc_html_e( 'They are marked as contacted, orders as won. Set the enquiries that became customers to won, and the report shows what each channel earned.', 'dealroot' ); ?></p>
			</div>
			<div class="dealroot-history__actions">
				<?php echo wp_kses( Admin\Shell::button( __( 'Show the last 12 months', 'dealroot' ), Admin\Shell::url( Admin\Admin::PAGE, array( 'period' => '12m' ) ), 'primary' ), Kses::screen() ); ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Saves one entry as a lead, unless it is there already.
	 *
	 * @param string $key Form plugin key.
	 * @param array  $row Entry: id, date (UTC), form_id, form_name, fields, url, extra.
	 * @return bool Whether a lead was saved.
	 */
	private static function save( $key, array $row ) {
		global $wpdb;

		$fields = Capture::clean_fields( (array) $row['fields'] );

		if ( ! $fields && empty( $row['extra'] ) ) {
			return false;
		}

		$contact = Capture::contact_of( $fields );
		$date    = (string) $row['date'];
		$plugin  = self::KEPT_FOR[ $key ] ?? $key;

		// Two plugins that keep the same message, e.g. Flamingo and CFDB7, may note it a moment apart.
		$apart = in_array( $plugin, self::KEPT_FOR, true ) ? 5 : 0;
		$sent  = (int) strtotime( $date . ' UTC' );

		$exists = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE form_plugin = %s AND created_at BETWEEN %s AND %s AND email = %s LIMIT 1',
				Installer::table(),
				$plugin,
				gmdate( 'Y-m-d H:i:s', $sent - $apart ),
				gmdate( 'Y-m-d H:i:s', $sent + $apart ),
				$contact['email']
			)
		);

		if ( $exists ) {
			return false;
		}

		// An order WooCommerce recorded without any source was typed in or opened from an app: direct.
		$direct = array_key_exists( 'touch', $row ) && array() === $row['touch'];
		$touch  = array_key_exists( 'touch', $row ) ? (array) $row['touch'] : self::touch( $fields, (string) ( $row['url'] ?? '' ) );

		if ( $direct ) {
			$columns = array(
				'channel'      => 'direct',
				'last_channel' => 'direct',
				'attribution'  => wp_json_encode( array( 'from' => 'history' ) ),
			);
		} elseif ( $touch ) {
			$columns = Attribution::to_columns(
				array(
					'first' => $touch,
					'last'  => $touch,
					'from'  => 'history',
				)
			);
		} else {
			$columns = array( 'attribution' => wp_json_encode( array( 'from' => 'history' ) ) );
		}

		$names = self::sources();
		$data  = array_merge(
			$columns,
			$contact,
			array(
				'form_plugin' => $plugin,
				'form_id'     => mb_substr( (string) $row['form_id'], 0, 64 ),
				'form_name'   => mb_substr( sanitize_text_field( (string) $row['form_name'] ), 0, 191 ),
				'fields'      => wp_json_encode( $fields ),
				'status'      => 'contacted',
				'currency'    => Settings::get( 'currency' ),
				'created_at'  => $date,
				'updated_at'  => $date,
				/* translators: %s: name of a form plugin, e.g. Gravity Forms */
				'note'        => sprintf( __( 'Imported from %s, sent before Dealroot was installed.', 'dealroot' ), $names[ $key ] ),
			),
			(array) ( $row['extra'] ?? array() )
		);

		$place = Lead_Place::from_fields( $fields );

		if ( $place ) {
			$data = array_merge( $data, $place );
		}

		$lead_id = Leads::insert( $data );

		if ( $lead_id && ! empty( $row['order'] ) && $row['order'] instanceof \WC_Order ) {
			$row['order']->update_meta_data( Forms\WooCommerce::META_KEY, $lead_id );
			$row['order']->save_meta_data();
		}

		return $lead_id > 0;
	}

	/**
	 * Where the visitor came from, as far as the entry tells: hidden fields named after a
	 * campaign parameter or a click ID, then the parameters in the address of the page.
	 *
	 * @param array  $fields Clean fields.
	 * @param string $url    Address of the page the form was sent from.
	 * @return array Touch, empty when nothing is known.
	 */
	private static function touch( array $fields, $url ) {
		$known = array_merge( Attribution::UTM_KEYS, array_keys( Attribution::CLICK_IDS ), array( 'fbclid' ) );
		$touch = array();

		foreach ( $fields as $field ) {
			foreach ( array( $field['name'] ?? '', $field['label'] ?? '' ) as $name ) {
				$name = strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9]+/', '_', (string) $name ), '_' ) );
				$name = (string) preg_replace( '/^(dealroot_|field_|input_|hidden_)/', '', $name );

				if ( in_array( $name, $known, true ) && ! isset( $touch[ $name ] ) ) {
					$touch[ $name ] = (string) $field['value'];
				} elseif ( in_array( $name, array( 'referrer', 'referer', 'ref' ), true ) && ! isset( $touch['ref'] ) ) {
					$touch['ref'] = (string) preg_replace( '#^https?://#i', '', (string) $field['value'] );
				}
			}
		}

		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );

		if ( '' !== $query ) {
			parse_str( $query, $params );

			foreach ( $known as $name ) {
				if ( ! isset( $touch[ $name ] ) && isset( $params[ $name ] ) && is_string( $params[ $name ] ) ) {
					$touch[ $name ] = $params[ $name ];
				}
			}
		}

		$touch = Attribution::sanitize_touch( $touch );

		if ( ! $touch ) {
			return array();
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( '' !== $path ) {
			$touch['lp'] = mb_substr( $path . ( '' !== $query ? '?' . $query : '' ), 0, 300 );
		}

		return $touch;
	}

	/**
	 * First moment Dealroot saved a lead from a plugin: entries before it are new to Dealroot.
	 *
	 * @param string $key Form plugin key.
	 * @return string UTC time.
	 */
	private static function until( $key ) {
		global $wpdb;

		$key = self::KEPT_FOR[ $key ] ?? $key;

		$first = (string) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT MIN(created_at) FROM %i WHERE form_plugin IN (%s, %s)',
				Installer::table(),
				$key,
				'woocommerce' === $key ? 'order' : $key
			)
		);

		return '' !== $first ? $first : current_time( 'mysql', true );
	}

	/**
	 * Start of the period read, in UTC.
	 *
	 * @return string
	 */
	private static function since() {
		return gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS );
	}

	/**
	 * A time in UTC as the site's own time, for tables that store local times.
	 *
	 * @param string $utc UTC time.
	 * @return string
	 */
	private static function local( $utc ) {
		return get_date_from_gmt( $utc, 'Y-m-d H:i:s' );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name with prefix.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Entries of a source Dealroot has not seen.
	 *
	 * @param string $key Form plugin key.
	 * @return int
	 */
	private static function count( $key ) {
		global $wpdb;

		$since = self::since();
		$until = self::until( $key );

		switch ( $key ) {
			case 'cf7':
				if ( ! post_type_exists( 'flamingo_inbound' ) ) {
					return 0;
				}

				return (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'flamingo_inbound' AND post_status = 'publish' AND post_date_gmt BETWEEN %s AND %s",
						$since,
						$until
					)
				);

			case 'cfdb7':
				$table = $wpdb->prefix . 'db7_forms';

				// The table stays when the plugin is switched off, so moving over works then too.
				if ( ! self::table_exists( $table ) ) {
					return 0;
				}

				return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_date BETWEEN %s AND %s', $table, self::local( $since ), self::local( $until ) ) );

			case 'gravityforms':
				$table = $wpdb->prefix . 'gf_entry';

				if ( ! class_exists( '\GFAPI' ) || ! self::table_exists( $table ) ) {
					return 0;
				}

				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'active' AND date_created BETWEEN %s AND %s", $table, $since, $until ) );

			case 'wpforms':
				$table = $wpdb->prefix . 'wpforms_entries';

				if ( ! function_exists( 'wpforms' ) || ! self::table_exists( $table ) ) {
					return 0;
				}

				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status NOT IN ('spam', 'trash', 'partial', 'abandoned') AND date BETWEEN %s AND %s", $table, $since, $until ) );

			case 'fluentforms':
				$table = $wpdb->prefix . 'fluentform_submissions';

				if ( ! defined( 'FLUENTFORM' ) || ! self::table_exists( $table ) ) {
					return 0;
				}

				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status NOT IN ('trashed', 'spam') AND created_at BETWEEN %s AND %s", $table, self::local( $since ), self::local( $until ) ) );

			case 'forminator':
				$table = $wpdb->prefix . 'frmt_form_entry';

				if ( ! class_exists( '\Forminator_API' ) || ! self::table_exists( $table ) ) {
					return 0;
				}

				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A fixed condition of this class.
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entry_type = 'custom-forms' AND is_spam = 0 AND date_created BETWEEN %s AND %s" . self::forminator_drafts(), $table, self::local( $since ), self::local( $until ) ) );

			case 'ninjaforms':
				if ( ! post_type_exists( 'nf_sub' ) ) {
					return 0;
				}

				return (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'nf_sub' AND post_status = 'publish' AND post_date_gmt BETWEEN %s AND %s",
						$since,
						$until
					)
				);

			case 'elementor':
				$table = $wpdb->prefix . 'e_submissions';

				if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) || ! self::table_exists( $table ) ) {
					return 0;
				}

				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status <> 'trash' AND created_at_gmt BETWEEN %s AND %s", $table, $since, $until ) );

			case 'woocommerce':
				if ( ! function_exists( 'wc_get_orders' ) ) {
					return 0;
				}

				return count( self::order_ids( 0, $until, 1000 ) );
		}

		return 0;
	}

	/**
	 * Entries of a source after a cursor, oldest first.
	 *
	 * @param string $key    Form plugin key.
	 * @param int    $cursor Last entry ID read.
	 * @param string $until  UTC time the source is read until.
	 * @return array[] Entries: id, date, form_id, form_name, fields, url.
	 */
	private static function rows( $key, $cursor, $until ) {
		switch ( $key ) {
			case 'cf7':
				return self::flamingo( $cursor, $until );
			case 'cfdb7':
				return self::cfdb7( $cursor, $until );
			case 'gravityforms':
				return self::gravity( $cursor, $until );
			case 'wpforms':
				return self::wpforms( $cursor, $until );
			case 'fluentforms':
				return self::fluent( $cursor, $until );
			case 'forminator':
				return self::forminator( $cursor, $until );
			case 'ninjaforms':
				return self::ninja( $cursor, $until );
			case 'elementor':
				return self::elementor( $cursor, $until );
			case 'woocommerce':
				return self::orders( $cursor, $until );
		}

		return array();
	}

	/**
	 * Contact Form 7, as saved by Flamingo.
	 *
	 * @param int    $cursor Last post ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function flamingo( $cursor, $until ) {
		global $wpdb;

		$posts = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_date_gmt FROM {$wpdb->posts} WHERE post_type = 'flamingo_inbound' AND post_status = 'publish' AND ID > %d AND post_date_gmt BETWEEN %s AND %s ORDER BY ID ASC LIMIT %d",
				$cursor,
				self::since(),
				$until,
				self::BATCH
			)
		);

		$rows = array();

		foreach ( $posts as $post ) {
			$id     = (int) $post->ID;
			$names  = get_post_meta( $id, '_fields', true );
			$meta   = get_post_meta( $id, '_meta', true );
			$fields = array();

			foreach ( is_array( $names ) ? array_keys( $names ) : array() as $name ) {
				$value = get_post_meta( $id, '_field_' . $name, true );

				// Of a file, Flamingo only keeps a checksum.
				if ( is_string( $value ) && preg_match( '/^[0-9a-f]{64}$/', $value ) ) {
					continue;
				}

				$fields[] = array(
					'label' => self::label( (string) $name ),
					'name'  => (string) $name,
					'type'  => '',
					'value' => $value,
				);
			}

			// Flamingo files each message under the title of its form.
			$terms = wp_get_object_terms( $id, 'flamingo_inbound_channel', array( 'fields' => 'all' ) );
			$form  = '';

			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( $term->parent || '' === $form ) {
					$form = html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' );
				}
			}

			$rows[] = array(
				'id'        => $id,
				'date'      => (string) $post->post_date_gmt,
				'form_id'   => self::cf7_form_id( $form ),
				'form_name' => $form,
				'fields'    => $fields,
				'url'       => is_array( $meta ) ? (string) ( $meta['url'] ?? '' ) : '',
			);
		}

		return $rows;
	}

	/**
	 * Contact Form 7, as saved by CFDB7: local times, and all fields of a message in one
	 * serialized array.
	 *
	 * @param int    $cursor Last entry ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function cfdb7( $cursor, $until ) {
		global $wpdb;

		$entries = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT form_id, form_post_id, form_value, form_date FROM %i WHERE form_id > %d AND form_date BETWEEN %s AND %s ORDER BY form_id ASC LIMIT %d',
				$wpdb->prefix . 'db7_forms',
				$cursor,
				self::local( self::since() ),
				self::local( $until ),
				self::BATCH
			)
		);

		$uploads = wp_upload_dir( null, false );
		$folder  = trailingslashit( (string) $uploads['baseurl'] ) . 'cfdb7_uploads/';
		$rows    = array();

		foreach ( $entries as $entry ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- The format of CFDB7; no objects are created.
			$saved  = @unserialize( (string) $entry->form_value, array( 'allowed_classes' => false ) );
			$fields = array();

			foreach ( is_array( $saved ) ? $saved : array() as $name => $value ) {
				$name = (string) $name;

				if ( 'cfdb7_status' === $name ) {
					continue;
				}

				$value = is_array( $value ) ? implode( ', ', array_filter( $value, 'is_scalar' ) ) : $value;
				$value = is_scalar( $value ) ? html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) : '';

				// Uploaded files are kept in a folder of CFDB7, under the name in the entry.
				if ( 'cfdb7_file' === substr( $name, -10 ) ) {
					$name  = substr( $name, 0, -10 );
					$value = '' !== $value ? $folder . rawurlencode( $value ) : '';
				}

				$fields[] = array(
					'label' => self::label( $name ),
					'name'  => $name,
					'type'  => '',
					'value' => $value,
				);
			}

			$rows[] = array(
				'id'        => (int) $entry->form_id,
				'date'      => get_gmt_from_date( (string) $entry->form_date ),
				'form_id'   => (string) $entry->form_post_id,
				'form_name' => html_entity_decode( get_the_title( (int) $entry->form_post_id ), ENT_QUOTES, 'UTF-8' ),
				'fields'    => $fields,
				'url'       => '',
			);
		}

		return $rows;
	}

	/**
	 * ID of a Contact Form 7 form by its title.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function cf7_form_id( $title ) {
		static $ids = array();

		if ( '' === $title ) {
			return '';
		}

		if ( ! isset( $ids[ $title ] ) ) {
			$found = get_posts(
				array(
					'post_type'      => 'wpcf7_contact_form',
					'title'          => $title,
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);

			$ids[ $title ] = $found ? (string) $found[0] : '';
		}

		return $ids[ $title ];
	}

	/**
	 * Gravity Forms.
	 *
	 * @param int    $cursor Last entry ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function gravity( $cursor, $until ) {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status = 'active' AND id > %d AND date_created BETWEEN %s AND %s ORDER BY id ASC LIMIT %d",
				$wpdb->prefix . 'gf_entry',
				$cursor,
				self::since(),
				$until,
				self::BATCH
			)
		);

		$rows  = array();
		$forms = array();

		foreach ( $ids as $id ) {
			$entry = \GFAPI::get_entry( (int) $id );

			if ( is_wp_error( $entry ) ) {
				$rows[] = self::skipped( (int) $id );
				continue;
			}

			$form_id = (int) $entry['form_id'];

			if ( ! isset( $forms[ $form_id ] ) ) {
				$forms[ $form_id ] = \GFAPI::get_form( $form_id );
			}

			$form   = $forms[ $form_id ];
			$fields = array();

			foreach ( is_array( $form ) ? (array) $form['fields'] : array() as $field ) {
				$value = method_exists( $field, 'get_value_export' ) ? $field->get_value_export( $entry, (string) $field->id, false, false ) : rgar( $entry, (string) $field->id );

				$fields[] = array(
					'label' => (string) $field->label,
					'name'  => (string) ( $field['inputName'] ? $field['inputName'] : ( $field['adminLabel'] ? $field['adminLabel'] : 'input_' . $field->id ) ),
					'type'  => (string) $field->type,
					'value' => is_scalar( $value ) ? (string) $value : '',
				);
			}

			$rows[] = array(
				'id'        => (int) $id,
				'date'      => (string) $entry['date_created'],
				'form_id'   => (string) $form_id,
				'form_name' => is_array( $form ) ? (string) $form['title'] : '',
				'fields'    => $fields,
				'url'       => (string) ( $entry['source_url'] ?? '' ),
			);
		}

		return $rows;
	}

	/**
	 * WPForms; only the paid versions keep entries.
	 *
	 * @param int    $cursor Last entry ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function wpforms( $cursor, $until ) {
		global $wpdb;

		$entries = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT entry_id, form_id, fields, date FROM %i WHERE status NOT IN ('spam', 'trash', 'partial', 'abandoned') AND entry_id > %d AND date BETWEEN %s AND %s ORDER BY entry_id ASC LIMIT %d",
				$wpdb->prefix . 'wpforms_entries',
				$cursor,
				self::since(),
				$until,
				self::BATCH
			)
		);

		$rows = array();

		foreach ( $entries as $entry ) {
			$saved  = json_decode( (string) $entry->fields, true );
			$fields = array();

			foreach ( is_array( $saved ) ? $saved : array() as $field ) {
				$fields[] = array(
					'label' => (string) ( $field['name'] ?? '' ),
					'name'  => (string) ( $field['name'] ?? '' ),
					'type'  => (string) ( $field['type'] ?? '' ),
					'value' => is_scalar( $field['value'] ?? '' ) ? (string) $field['value'] : '',
				);
			}

			$rows[] = array(
				'id'        => (int) $entry->entry_id,
				'date'      => (string) $entry->date,
				'form_id'   => (string) $entry->form_id,
				'form_name' => get_the_title( (int) $entry->form_id ),
				'fields'    => $fields,
				'url'       => '',
			);
		}

		return $rows;
	}

	/**
	 * Fluent Forms, which stores local times.
	 *
	 * @param int    $cursor Last submission ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function fluent( $cursor, $until ) {
		global $wpdb;

		$entries = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.id, s.form_id, s.response, s.source_url, s.created_at, f.title FROM %i s LEFT JOIN %i f ON f.id = s.form_id
				WHERE s.status NOT IN ('trashed', 'spam') AND s.id > %d AND s.created_at BETWEEN %s AND %s ORDER BY s.id ASC LIMIT %d",
				$wpdb->prefix . 'fluentform_submissions',
				$wpdb->prefix . 'fluentform_forms',
				$cursor,
				self::local( self::since() ),
				self::local( $until ),
				self::BATCH
			)
		);

		$rows = array();

		foreach ( $entries as $entry ) {
			$response = json_decode( (string) $entry->response, true );

			$rows[] = array(
				'id'        => (int) $entry->id,
				'date'      => get_gmt_from_date( (string) $entry->created_at ),
				'form_id'   => (string) $entry->form_id,
				'form_name' => (string) $entry->title,
				'fields'    => self::flat( is_array( $response ) ? $response : array() ),
				'url'       => (string) $entry->source_url,
			);
		}

		return $rows;
	}

	/**
	 * Forminator, which stores local times and its fields as meta rows.
	 *
	 * @param int    $cursor Last entry ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function forminator( $cursor, $until ) {
		global $wpdb;

		$entries = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT entry_id, form_id, date_created FROM %i WHERE entry_type = 'custom-forms' AND is_spam = 0 AND entry_id > %d AND date_created BETWEEN %s AND %s" . self::forminator_drafts() . ' ORDER BY entry_id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A fixed condition of this class.
				$wpdb->prefix . 'frmt_form_entry',
				$cursor,
				self::local( self::since() ),
				self::local( $until ),
				self::BATCH
			)
		);

		$rows   = array();
		$labels = array();

		foreach ( $entries as $entry ) {
			$form_id = (int) $entry->form_id;

			if ( ! isset( $labels[ $form_id ] ) ) {
				$labels[ $form_id ] = self::forminator_labels( $form_id );
			}

			$meta = (array) $wpdb->get_results(
				$wpdb->prepare( 'SELECT meta_key, meta_value FROM %i WHERE entry_id = %d', $wpdb->prefix . 'frmt_form_entry_meta', (int) $entry->entry_id )
			);

			$values = array();

			foreach ( $meta as $item ) {
				$values[ (string) $item->meta_key ] = maybe_unserialize( $item->meta_value );
			}

			$fields = array();

			foreach ( self::flat( $values ) as $field ) {
				$field['label'] = $labels[ $form_id ][ $field['name'] ] ?? $field['label'];
				$fields[]       = $field;
			}

			$form = \Forminator_API::get_form( $form_id );

			$rows[] = array(
				'id'        => (int) $entry->entry_id,
				'date'      => get_gmt_from_date( (string) $entry->date_created ),
				'form_id'   => (string) $form_id,
				'form_name' => ! is_wp_error( $form ) && ! empty( $form->settings['formName'] ) ? (string) $form->settings['formName'] : get_the_title( $form_id ),
				'fields'    => $fields,
				'url'       => '',
			);
		}

		return $rows;
	}

	/**
	 * Leaves out unfinished entries saved as drafts, in versions of Forminator that have them.
	 *
	 * @return string SQL condition.
	 */
	private static function forminator_drafts() {
		global $wpdb;

		static $has = null;

		if ( null === $has ) {
			$has = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $wpdb->prefix . 'frmt_form_entry', 'draft_id' ) );
		}

		return $has ? ' AND draft_id IS NULL' : '';
	}

	/**
	 * Field labels of a Forminator form, keyed by the field's slug.
	 *
	 * @param int $form_id Form ID.
	 * @return array<string, string>
	 */
	private static function forminator_labels( $form_id ) {
		$labels = array();
		$fields = \Forminator_API::get_form_fields( $form_id );

		foreach ( is_wp_error( $fields ) ? array() : (array) $fields as $field ) {
			$data = is_object( $field ) && method_exists( $field, 'to_formatted_array' ) ? $field->to_formatted_array() : (array) $field;

			if ( ! empty( $data['element_id'] ) ) {
				$labels[ $data['element_id'] ] = (string) ( $data['field_label'] ?? $data['element_id'] );
			}
		}

		return $labels;
	}

	/**
	 * Ninja Forms.
	 *
	 * @param int    $cursor Last post ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function ninja( $cursor, $until ) {
		global $wpdb;

		$posts = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_date_gmt FROM {$wpdb->posts} WHERE post_type = 'nf_sub' AND post_status = 'publish' AND ID > %d AND post_date_gmt BETWEEN %s AND %s ORDER BY ID ASC LIMIT %d",
				$cursor,
				self::since(),
				$until,
				self::BATCH
			)
		);

		$rows   = array();
		$forms  = array();
		$fields = $wpdb->prefix . 'nf3_fields';
		$titles = $wpdb->prefix . 'nf3_forms';

		foreach ( $posts as $post ) {
			$id      = (int) $post->ID;
			$form_id = (int) get_post_meta( $id, '_form_id', true );

			if ( ! isset( $forms[ $form_id ] ) ) {
				$forms[ $form_id ] = array(
					'title'  => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM %i WHERE id = %d', $titles, $form_id ) ),
					'fields' => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, label, `key`, type FROM %i WHERE parent_id = %d ORDER BY `order` ASC', $fields, $form_id ) ),
				);
			}

			$values = array();

			foreach ( $forms[ $form_id ]['fields'] as $field ) {
				$value = get_post_meta( $id, '_field_' . (int) $field->id, true );

				$values[] = array(
					'label' => (string) $field->label,
					'name'  => (string) $field->key,
					'type'  => (string) $field->type,
					'value' => is_array( $value ) ? implode( ', ', array_filter( $value, 'is_scalar' ) ) : (string) $value,
				);
			}

			$rows[] = array(
				'id'        => $id,
				'date'      => (string) $post->post_date_gmt,
				'form_id'   => (string) $form_id,
				'form_name' => $forms[ $form_id ]['title'],
				'fields'    => $values,
				'url'       => '',
			);
		}

		return $rows;
	}

	/**
	 * Elementor Pro, whose submissions name the page they were sent from.
	 *
	 * @param int    $cursor Last submission ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function elementor( $cursor, $until ) {
		global $wpdb;

		$entries = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, element_id, form_name, referer, created_at_gmt FROM %i WHERE status <> 'trash' AND id > %d AND created_at_gmt BETWEEN %s AND %s ORDER BY id ASC LIMIT %d",
				$wpdb->prefix . 'e_submissions',
				$cursor,
				self::since(),
				$until,
				self::BATCH
			)
		);

		$rows = array();

		foreach ( $entries as $entry ) {
			$values = (array) $wpdb->get_results(
				$wpdb->prepare( 'SELECT `key`, value FROM %i WHERE submission_id = %d ORDER BY id ASC', $wpdb->prefix . 'e_submissions_values', (int) $entry->id )
			);

			$fields = array();

			foreach ( $values as $value ) {
				$fields[] = array(
					'label' => self::label( (string) $value->key ),
					'name'  => (string) $value->key,
					'type'  => '',
					'value' => (string) $value->value,
				);
			}

			$rows[] = array(
				'id'        => (int) $entry->id,
				'date'      => (string) $entry->created_at_gmt,
				'form_id'   => (string) $entry->element_id,
				'form_name' => (string) $entry->form_name,
				'fields'    => $fields,
				'url'       => (string) $entry->referer,
			);
		}

		return $rows;
	}

	/**
	 * IDs of paid WooCommerce orders Dealroot has not seen, oldest first.
	 *
	 * @param int    $cursor Last order ID read.
	 * @param string $until  UTC time.
	 * @param int    $limit  Most orders.
	 * @return int[]
	 */
	private static function order_ids( $cursor, $until, $limit ) {
		$ids = wc_get_orders(
			array(
				'status'       => wc_get_is_paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => strtotime( self::since() . ' UTC' ) . '...' . strtotime( $until . ' UTC' ),
				'orderby'      => 'ID',
				'order'        => 'ASC',
				'limit'        => $limit + 50,
				'return'       => 'ids',
			)
		);

		$ids = array_values(
			array_filter(
				array_map( 'intval', (array) $ids ),
				static function ( $id ) use ( $cursor ) {
					return $id > $cursor;
				}
			)
		);

		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Paid WooCommerce orders, as won deals with the source WooCommerce recorded.
	 *
	 * @param int    $cursor Last order ID read.
	 * @param string $until  UTC time.
	 * @return array[]
	 */
	private static function orders( $cursor, $until ) {
		$rows = array();

		foreach ( self::order_ids( $cursor, $until, self::BATCH ) as $id ) {
			$order = wc_get_order( $id );

			if ( ! $order instanceof \WC_Order || $order->get_meta( Forms\WooCommerce::META_KEY ) ) {
				$rows[] = self::skipped( $id );
				continue;
			}

			$created = $order->get_date_created();
			$paid    = $order->get_date_paid() ? $order->get_date_paid() : $created;
			$items   = array();

			foreach ( $order->get_items() as $item ) {
				$items[] = $item->get_quantity() . ' × ' . $item->get_name();
			}

			$touch = Source_Fallback::order_touch( $order );

			$row = array(
				'id'        => $id,
				'date'      => $created ? gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) : current_time( 'mysql', true ),
				'form_id'   => (string) $id,
				/* translators: %s: order number. */
				'form_name' => sprintf( __( 'Order #%s', 'dealroot' ), $order->get_order_number() ),
				'fields'    => array(
					array(
						'label' => __( 'Name', 'dealroot' ),
						'name'  => 'billing_name',
						'type'  => 'text',
						'value' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					),
					array(
						'label' => __( 'Email', 'dealroot' ),
						'name'  => 'billing_email',
						'type'  => 'email',
						'value' => $order->get_billing_email(),
					),
					array(
						'label' => __( 'Phone', 'dealroot' ),
						'name'  => 'billing_phone',
						'type'  => 'tel',
						'value' => $order->get_billing_phone(),
					),
					array(
						'label' => __( 'City', 'dealroot' ),
						'name'  => 'billing_city',
						'type'  => 'text',
						'value' => $order->get_billing_city(),
					),
					array(
						'label' => __( 'Products', 'dealroot' ),
						'name'  => 'items',
						'type'  => 'textarea',
						'value' => implode( "\n", $items ),
					),
				),
				'url'       => '',
				'order'     => $order,
				'extra'     => array(
					'status'   => 'won',
					'value'    => (float) $order->get_total(),
					'currency' => $order->get_currency(),
					'won_at'   => $paid ? gmdate( 'Y-m-d H:i:s', $paid->getTimestamp() ) : null,
					/* translators: %s: order number */
					'note'     => sprintf( __( 'Order %s, imported from WooCommerce.', 'dealroot' ), $order->get_order_number() ),
				),
			);

			// Without anything WooCommerce recorded, the source stays unknown.
			if ( null !== $touch ) {
				$row['touch'] = $touch;
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * An entry that could not be read, so the cursor still moves past it.
	 *
	 * @param int $id Entry ID.
	 * @return array
	 */
	private static function skipped( $id ) {
		return array(
			'id'        => $id,
			'date'      => '',
			'form_id'   => '',
			'form_name' => '',
			'fields'    => array(),
			'url'       => '',
		);
	}

	/**
	 * Values of a submission saved as one array, e.g. by Fluent Forms, as fields. Parts of a
	 * name or an address become one field; keys of the form plugin itself are left out.
	 *
	 * @param array $values Name => value.
	 * @return array[]
	 */
	private static function flat( array $values ) {
		$fields = array();

		foreach ( $values as $name => $value ) {
			$name = (string) $name;

			if ( '' === $name || '_' === $name[0] || preg_match( '/nonce|captcha|token|referer|recaptcha|turnstile|honeypot/i', $name ) ) {
				continue;
			}

			if ( is_array( $value ) ) {
				$list  = array_values( $value ) === $value;
				$value = implode( $list ? ', ' : ' ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
			}

			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$fields[] = array(
				'label' => self::label( $name ),
				'name'  => $name,
				'type'  => false !== stripos( $name, 'email' ) ? 'email' : ( preg_match( '/phone|tel/i', $name ) ? 'tel' : '' ),
				'value' => (string) $value,
			);
		}

		return $fields;
	}

	/**
	 * A readable label from a field name, e.g. "your-email" => "Your email".
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function label( $name ) {
		// "your-email-123" of Contact Form 7 reads "Email", as in the leads Dealroot saves itself.
		$label = (string) preg_replace( '/^your[-_]|-\d+$/', '', $name );
		$label = trim( (string) preg_replace( '/[-_]+/', ' ', $label ) );

		return '' !== $label ? ucfirst( $label ) : $name;
	}
}
