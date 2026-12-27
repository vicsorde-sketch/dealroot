<?php
/**
 * How the business compares with similar ones.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * "You answer in three hours; similar businesses in forty minutes, and they win twice as many
 * enquiries." Businesses that take part send a few key figures of the last 90 days to Dealroot
 * Cloud once a week and get back how the same figures spread among businesses of their industry
 * and country. The more sites use Dealroot, the closer the comparison: nobody without their
 * data can show it.
 *
 * - Only with consent, given on the overview; one click ends it and deletes the figures.
 * - Only figures leave the site: counts, shares, minutes and amounts. No lead, no name, no
 *   address, no text.
 * - Other businesses are only ever shown as the middle and the quarters of at least five.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Benchmarks {

	/**
	 * Option with the consent, the industry and the country.
	 *
	 * @var string
	 */
	const OPTION = 'dealroot_bench';

	/**
	 * Option with the last comparison.
	 *
	 * @var string
	 */
	const RESULT = 'dealroot_bench_result';

	/**
	 * Weekly event.
	 *
	 * @var string
	 */
	const HOOK = 'dealroot_bench_weekly';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::HOOK, array( __CLASS__, 'refresh' ) );
		add_action( 'admin_post_dealroot_bench_join', array( __CLASS__, 'handle_join' ) );
		add_action( 'admin_post_dealroot_bench_leave', array( __CLASS__, 'handle_leave' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Industries to choose from.
	 *
	 * @return array<string, string>
	 */
	public static function industries() {
		return array(
			'trades'       => __( 'Trades and craftsmen', 'dealroot' ),
			'construction' => __( 'Construction and renovation', 'dealroot' ),
			'cleaning'     => __( 'Cleaning and facility services', 'dealroot' ),
			'automotive'   => __( 'Cars and workshops', 'dealroot' ),
			'events'       => __( 'Events and weddings', 'dealroot' ),
			'florist'      => __( 'Florists', 'dealroot' ),
			'beauty'       => __( 'Beauty and cosmetics', 'dealroot' ),
			'health'       => __( 'Health and therapy', 'dealroot' ),
			'fitness'      => __( 'Fitness and sports', 'dealroot' ),
			'legal'        => __( 'Lawyers and tax advisors', 'dealroot' ),
			'finance'      => __( 'Finance and insurance', 'dealroot' ),
			'real_estate'  => __( 'Real estate', 'dealroot' ),
			'agency'       => __( 'Marketing and web agencies', 'dealroot' ),
			'software'     => __( 'Software and IT', 'dealroot' ),
			'education'    => __( 'Courses and education', 'dealroot' ),
			'hospitality'  => __( 'Hotels and restaurants', 'dealroot' ),
			'travel'       => __( 'Travel', 'dealroot' ),
			'retail'       => __( 'Shops and retail', 'dealroot' ),
			'b2b'          => __( 'Business services', 'dealroot' ),
			'creative'     => __( 'Photo, video and design', 'dealroot' ),
			'other'        => __( 'Something else', 'dealroot' ),
		);
	}

	/**
	 * Countries to choose from, in their own languages.
	 *
	 * @return array<string, string>
	 */
	public static function countries() {
		return array(
			'DE' => 'Deutschland',
			'AT' => 'Österreich',
			'CH' => 'Schweiz / Suisse',
			'NL' => 'Nederland',
			'BE' => 'België / Belgique',
			'FR' => 'France',
			'ES' => 'España',
			'IT' => 'Italia',
			'PL' => 'Polska',
			'UA' => 'Україна',
			'GB' => 'United Kingdom',
			'IE' => 'Ireland',
			'US' => 'United States',
			'CA' => 'Canada',
			'AU' => 'Australia',
			'XX' => __( 'Another country', 'dealroot' ),
		);
	}

	/**
	 * Settings of the comparison.
	 *
	 * @return array{on: int, industry: string, country: string}
	 */
	public static function settings() {
		$saved = get_option( self::OPTION );

		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'on'       => 0,
				'industry' => '',
				'country'  => '',
			)
		);
	}

	/**
	 * Plans the weekly comparison.
	 */
	public static function schedule() {
		if ( self::settings()['on'] && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::HOOK );
		}
	}

	/**
	 * The key figures of the last 90 days, only those with enough data behind them.
	 *
	 * @param int|null $now Time, for tests.
	 * @return array<string, float>
	 */
	public static function metrics( $now = null ) {
		global $wpdb;

		$now  = $now ?? time();
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT created_at, contacted_at, status, value, currency, channel FROM %i
				WHERE created_at >= %s AND status <> 'spam' AND form_plugin NOT IN ('manual', 'woocommerce', 'order')
					AND ai_kind NOT IN ('spam', 'job')",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', $now - 90 * DAY_IN_SECONDS )
			)
		);

		$metrics = array();

		if ( count( $rows ) < 5 ) {
			return $metrics;
		}

		$metrics['leads_month'] = round( count( $rows ) / 3, 1 );

		$minutes  = array();
		$answered = array( 0, 0 );
		$decided  = array( 0, 0 );
		$values   = array();
		$channels = array();
		$currency = (string) Settings::get( 'currency' );

		foreach ( $rows as $row ) {
			$created = (int) strtotime( $row->created_at . ' UTC' );
			$channel = (string) $row->channel;

			$channels[ $channel ] = ( $channels[ $channel ] ?? 0 ) + 1;

			if ( ! empty( $row->contacted_at ) ) {
				$minutes[] = max( 0, ( (int) strtotime( $row->contacted_at . ' UTC' ) - $created ) / MINUTE_IN_SECONDS );
			}

			// A day old, so there was time to answer.
			if ( $created < $now - DAY_IN_SECONDS ) {
				++$answered[1];
				$answered[0] += ! empty( $row->contacted_at ) && strtotime( $row->contacted_at . ' UTC' ) - $created <= HOUR_IN_SECONDS ? 1 : 0;
			}

			// Two weeks old, so most were decided.
			if ( $created < $now - 14 * DAY_IN_SECONDS ) {
				++$decided[1];
				$decided[0] += 'won' === $row->status ? 1 : 0;
			}

			if ( 'won' === $row->status && null !== $row->value && (float) $row->value > 0 && ( '' === (string) $row->currency || $row->currency === $currency ) ) {
				$values[] = (float) $row->value;
			}
		}

		if ( count( $minutes ) >= 5 ) {
			sort( $minutes );
			$metrics['answer_minutes'] = round( $minutes[ (int) floor( ( count( $minutes ) - 1 ) / 2 ) ], 1 );
		}

		if ( $answered[1] >= 5 ) {
			$metrics['answered_hour'] = round( $answered[0] / $answered[1], 3 );
		}

		if ( $decided[1] >= 10 ) {
			$metrics['win_rate'] = round( $decided[0] / $decided[1], 3 );
		}

		if ( count( $values ) >= 3 ) {
			sort( $values );
			$metrics['deal_value'] = round( $values[ (int) floor( ( count( $values ) - 1 ) / 2 ) ], 2 );
		}

		$total = count( $rows );
		$map   = array(
			'share_paid_search' => array( 'paid_search' ),
			'share_organic'     => array( 'organic_search' ),
			'share_social'      => array( 'organic_social' ),
			'share_paid_social' => array( 'paid_social' ),
			'share_referral'    => array( 'referral', 'word_of_mouth' ),
			'share_ai'          => array( 'ai_assistant' ),
			'share_direct'      => array( 'direct' ),
		);

		foreach ( $map as $key => $keys ) {
			$count = 0;

			foreach ( $keys as $channel ) {
				$count += $channels[ $channel ] ?? 0;
			}

			$metrics[ $key ] = round( $count / $total, 3 );
		}

		return $metrics;
	}

	/**
	 * Sends the figures and keeps the comparison that comes back.
	 *
	 * @return array|\WP_Error
	 */
	public static function refresh() {
		$settings = self::settings();

		if ( ! $settings['on'] ) {
			return new \WP_Error( 'dealroot_bench_off', 'Not taking part.' );
		}

		$metrics  = self::metrics();
		$response = Ai::cloud(
			'POST',
			'/v1/bench/report',
			array(
				'industry' => $settings['industry'],
				'country'  => $settings['country'],
				'currency' => (string) Settings::get( 'currency' ),
				'metrics'  => (object) $metrics,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$result = array(
			'scope'   => (string) ( $response['scope'] ?? 'none' ),
			'peers'   => (int) ( $response['peers'] ?? 0 ),
			'total'   => (int) ( $response['total'] ?? 0 ),
			'metrics' => is_array( $response['metrics'] ?? null ) ? $response['metrics'] : array(),
			'own'     => $metrics,
			'time'    => time(),
		);

		update_option( self::RESULT, $result, false );

		return $result;
	}

	/**
	 * Joins, from the overview.
	 */
	public static function handle_join() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dealroot' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'dealroot_bench_join' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		$industry = isset( $_POST['industry'] ) ? sanitize_key( wp_unslash( $_POST['industry'] ) ) : '';
		$country  = isset( $_POST['country'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['country'] ) ) ) : '';
		// phpcs:enable

		if ( isset( self::industries()[ $industry ] ) && isset( self::countries()[ $country ] ) ) {
			update_option(
				self::OPTION,
				array(
					'on'       => 1,
					'industry' => $industry,
					'country'  => $country,
				),
				false
			);
			self::refresh();
			self::schedule();
		}

		wp_safe_redirect( Admin\Shell::url( Admin\Admin::PAGE ) . '#dealroot-bench' );
		exit;
	}

	/**
	 * Leaves: the figures are deleted in the cloud too.
	 */
	public static function handle_leave() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dealroot' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'dealroot_bench_leave' );

		Ai::cloud( 'POST', '/v1/bench/leave', array() );
		delete_option( self::OPTION );
		delete_option( self::RESULT );
		wp_clear_scheduled_hook( self::HOOK );

		wp_safe_redirect( Admin\Shell::url( Admin\Admin::PAGE ) );
		exit;
	}

	/**
	 * Rows of the comparison: own value, the middle of the others, and how it stands.
	 *
	 * @return array<int, array{label: string, own: string, median: string, verdict: string, tone: string, key: string}>
	 */
	public static function rows() {
		$result = get_option( self::RESULT );

		if ( ! is_array( $result ) || empty( $result['metrics'] ) ) {
			return array();
		}

		$currency = (string) Settings::get( 'currency' );
		$percent  = static function ( $value ) {
			return number_format_i18n( (float) $value * 100 ) . ' %';
		};
		$time     = static function ( $minutes ) {
			$minutes = (float) $minutes;

			if ( $minutes < 90 ) {
				/* translators: %s: number of minutes */
				return sprintf( _n( '%s minute', '%s minutes', (int) round( $minutes ), 'dealroot' ), number_format_i18n( round( $minutes ) ) );
			}

			if ( $minutes < 48 * 60 ) {
				/* translators: %s: number of hours */
				return sprintf( _n( '%s hour', '%s hours', (int) round( $minutes / 60 ), 'dealroot' ), number_format_i18n( round( $minutes / 60 ) ) );
			}

			/* translators: %s: number of days */
			return sprintf( _n( '%s day', '%s days', (int) round( $minutes / 1440 ), 'dealroot' ), number_format_i18n( round( $minutes / 1440 ) ) );
		};
		$defs     = array(
			'answer_minutes' => array( __( 'Time to the first answer', 'dealroot' ), $time, false ),
			'answered_hour'  => array( __( 'Answered within an hour', 'dealroot' ), $percent, true ),
			'win_rate'       => array( __( 'Enquiries that became customers', 'dealroot' ), $percent, true ),
			'deal_value'     => array(
				__( 'Typical order value', 'dealroot' ),
				static function ( $value ) use ( $currency ) {
					return Admin\Format::money( (float) $value, $currency );
				},
				true,
			),
			'leads_month'    => array(
				__( 'Enquiries per month', 'dealroot' ),
				static function ( $value ) {
					return number_format_i18n( (float) $value );
				},
				true,
			),
		);
		$rows     = array();

		foreach ( $defs as $key => list( $label, $format, $higher ) ) {
			if ( ! isset( $result['metrics'][ $key ], $result['own'][ $key ] ) ) {
				continue;
			}

			$own    = (float) $result['own'][ $key ];
			$spread = $result['metrics'][ $key ];
			$better = $higher ? $own >= (float) $spread['p75'] : $own <= (float) $spread['p25'];
			$worse  = $higher ? $own <= (float) $spread['p25'] : $own >= (float) $spread['p75'];

			$rows[] = array(
				'key'     => $key,
				'label'   => $label,
				'own'     => $format( $own ),
				'median'  => $format( $spread['median'] ),
				'verdict' => $better ? __( 'better than most', 'dealroot' ) : ( $worse ? __( 'behind most', 'dealroot' ) : __( 'about the same', 'dealroot' ) ),
				'tone'    => $better ? 'good' : ( $worse ? 'bad' : 'even' ),
			);
		}

		return $rows;
	}

	/**
	 * Who the business is compared with, in words.
	 *
	 * @return string
	 */
	public static function scope_text() {
		$result   = get_option( self::RESULT );
		$settings = self::settings();
		$industry = self::industries()[ $settings['industry'] ] ?? '';
		$country  = self::countries()[ $settings['country'] ] ?? '';

		if ( ! is_array( $result ) ) {
			return '';
		}

		switch ( $result['scope'] ) {
			case 'industry_country':
				/* translators: 1: number of businesses, 2: industry, 3: country */
				return sprintf( __( 'Compared with %1$s businesses in %2$s, %3$s, over the last 90 days.', 'dealroot' ), number_format_i18n( (int) $result['peers'] ), $industry, $country );
			case 'industry':
				/* translators: 1: number of businesses, 2: industry */
				return sprintf( __( 'Compared with %1$s businesses in %2$s in all countries, over the last 90 days.', 'dealroot' ), number_format_i18n( (int) $result['peers'] ), $industry );
			case 'all':
				/* translators: %s: number of businesses */
				return sprintf( __( 'Compared with %s businesses of all industries using Dealroot, over the last 90 days. As more businesses of your industry take part, the comparison narrows to them.', 'dealroot' ), number_format_i18n( (int) $result['peers'] ) );
		}

		/* translators: %s: number of businesses */
		return sprintf( __( '%s businesses take part so far. Comparisons start as soon as five are in a group; your figures already count.', 'dealroot' ), number_format_i18n( max( 1, (int) $result['total'] ) ) );
	}

	/**
	 * The comparison as one sentence for the voice report: the clearest gap.
	 *
	 * @return string
	 */
	public static function sentence() {
		foreach ( self::rows() as $row ) {
			if ( 'even' !== $row['tone'] && in_array( $row['key'], array( 'answer_minutes', 'answered_hour', 'win_rate' ), true ) ) {
				/* translators: 1: what is compared, 2: own value, 3: value of similar businesses */
				return sprintf( __( '%1$s: you %2$s, similar businesses %3$s.', 'dealroot' ), $row['label'], $row['own'], $row['median'] );
			}
		}

		return '';
	}

	/**
	 * The panel on the overview.
	 */
	public static function panel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::settings();

		if ( ! $settings['on'] ) {
			self::invite();
			return;
		}

		$rows = self::rows();
		?>
		<section class="dealroot-panel dealroot-bench" id="dealroot-bench" aria-labelledby="dealroot-bench-title">
			<h2 id="dealroot-bench-title"><?php esc_html_e( 'You and similar businesses', 'dealroot' ); ?></h2>
			<p class="dealroot-muted"><?php echo esc_html( self::scope_text() ); ?></p>
			<?php if ( $rows ) : ?>
				<table class="dealroot-bench__table">
					<thead>
						<tr>
							<th scope="col"></th>
							<th scope="col"><?php esc_html_e( 'You', 'dealroot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Similar businesses', 'dealroot' ); ?></th>
							<th scope="col"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr class="is-<?php echo esc_attr( $row['tone'] ); ?>">
								<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
								<td><strong><?php echo esc_html( $row['own'] ); ?></strong></td>
								<td><?php echo esc_html( $row['median'] ); ?></td>
								<td class="dealroot-bench__verdict"><?php echo esc_html( $row['verdict'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p class="dealroot-bench__leave">
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dealroot_bench_leave' ), 'dealroot_bench_leave' ) ); ?>"><?php esc_html_e( 'Stop taking part and delete my figures', 'dealroot' ); ?></a>
			</p>
		</section>
		<?php
	}

	/**
	 * The invitation, with industry and country.
	 */
	private static function invite() {
		$country = strtoupper( (string) Settings::get( 'phone_country' ) );
		$country = isset( self::countries()[ $country ] ) ? $country : strtoupper( substr( get_locale(), -2 ) );
		?>
		<section class="dealroot-panel dealroot-bench is-invite" id="dealroot-bench" aria-labelledby="dealroot-bench-title">
			<h2 id="dealroot-bench-title"><?php esc_html_e( 'How do you compare with similar businesses?', 'dealroot' ); ?></h2>
			<p><?php esc_html_e( 'How fast do others in your industry answer? How many of their enquiries become customers? Take part and see it here every week.', 'dealroot' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dealroot-bench__form">
				<input type="hidden" name="action" value="dealroot_bench_join">
				<?php wp_nonce_field( 'dealroot_bench_join' ); ?>
				<label>
					<span><?php esc_html_e( 'Your industry', 'dealroot' ); ?></span>
					<select name="industry" required>
						<option value=""><?php esc_html_e( 'Choose…', 'dealroot' ); ?></option>
						<?php foreach ( self::industries() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<span><?php esc_html_e( 'Country', 'dealroot' ); ?></span>
					<select name="country">
						<?php foreach ( self::countries() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $country, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Compare, anonymously', 'dealroot' ); ?></button>
			</form>
			<p class="dealroot-muted"><?php esc_html_e( 'Only figures of the last 90 days go to Dealroot Cloud once a week: how many enquiries, how fast they were answered, how many became customers, the typical order value and the share of each channel. No lead, name or text. Others are only shown as the middle of at least five businesses. You can stop at any time, and your figures are deleted.', 'dealroot' ); ?></p>
		</section>
		<?php
	}
}
