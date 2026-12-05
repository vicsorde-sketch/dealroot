<?php
/**
 * Why deals are lost.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * A lost deal gets a reason with one click: too expensive, the date did not fit, no answer from
 * them, went elsewhere, not offered. The note of the lead suggests one. Counted per channel, the
 * reasons show more than the losses alone: "Enquiries from Google Ads are mostly lost on price"
 * says the ads bring people looking for the cheapest offer.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Lost_Reasons {

	const REASONS = array( 'price', 'date', 'no_reply', 'elsewhere', 'not_offered', 'other' );

	/**
	 * Days looked at on the overview.
	 */
	const DAYS = 90;

	/**
	 * Lost deals with a reason before the overview says anything.
	 */
	const ENOUGH = 3;

	/**
	 * Words that point to a reason, in the languages of Dealroot. Checked in this order.
	 */
	const PATTERNS = array(
		'no_reply'    => '(keine antwort|meldet sich nicht|nicht erreich|no answer|no reply|never answered|did not answer|not reachable|pas de réponse|ne répond|sin respuesta|no contesta|nessuna risposta|non risponde|geen reactie|reageert niet|brak odpowiedzi|nie odpowiada|не отвеча|не відпов|пропал|зник)',
		'elsewhere'   => '(konkurren|woanders|anderen anbieter|anderer anbieter|competitor|elsewhere|someone else|went with|concurren|ailleurs|en otro|altrove|ergens anders|gdzie indziej|konkurenc|конкурент|в другом месте|в іншому місці|в другой|в іншій)',
		'not_offered' => '(bieten wir nicht|machen wir nicht|nicht im angebot|haben wir nicht|we don\'t offer|do not offer|we don\'t do|not something we|ne proposons pas|no ofrecemos|non offriamo|bieden we niet|nie oferujemy|не делаем|не робимо|не предлагаем|не пропонуємо)',
		'price'       => '(teuer|zu viel|preis|günstiger|billiger|budget|expensive|price|cheaper|too much|trop cher|prix|caro|precio|costoso|prezzo|duur|prijs|goedkoper|drogo|cena|taniej|дорог|ціна|цін[аиу]|цен[аыу]|дешевле|дешевше)',
		'date'        => '(termin|datum|ausgebucht|zu spät|keine zeit|zu kurzfristig|date|fully booked|too late|no time|délai|date|trop tard|fecha|demasiado tarde|data|troppo tardi|tijd|te laat|volgeboekt|za późno|brak terminu|срок|дат[аыу]|поздно|пізно|не успе|не встиг)',
	);

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_post_dealroot_lost_reason', array( __CLASS__, 'handle' ) );
		add_action( 'dealroot_overview_after_report', array( __CLASS__, 'panel' ), 20 );
	}

	/**
	 * The reasons with their names.
	 *
	 * @return array<string, string>
	 */
	public static function labels() {
		return array(
			'price'       => __( 'Too expensive', 'dealroot' ),
			'date'        => __( 'The date did not fit', 'dealroot' ),
			'no_reply'    => __( 'No answer from them', 'dealroot' ),
			'elsewhere'   => __( 'Went elsewhere', 'dealroot' ),
			'not_offered' => __( 'We do not offer it', 'dealroot' ),
			'other'       => __( 'Other', 'dealroot' ),
		);
	}

	/**
	 * A reason the words point to, or "".
	 *
	 * @param string $text Note or what the owner said.
	 * @return string
	 */
	public static function guess( $text ) {
		$text = mb_strtolower( (string) $text );

		if ( '' === trim( $text ) ) {
			return '';
		}

		foreach ( self::PATTERNS as $reason => $pattern ) {
			if ( preg_match( '/' . $pattern . '/u', $text ) ) {
				return $reason;
			}
		}

		return '';
	}

	/**
	 * The reason the note of a lost lead suggests, when none is set yet.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function suggestion( $lead ) {
		if ( 'lost' !== $lead->status || '' !== (string) ( $lead->lost_reason ?? '' ) ) {
			return '';
		}

		return self::guess( (string) $lead->note );
	}

	/**
	 * Saves the reason picked on the lead screen.
	 */
	public static function handle() {
		$lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;

		check_admin_referer( 'dealroot_lost_reason_' . $lead_id );

		if ( ! current_user_can( Admin\Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to edit leads.', 'dealroot' ), 403 );
		}

		$reason = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$saved  = Leads::update( $lead_id, array( 'lost_reason' => $reason ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => Admin\Admin::PAGE,
					'lead'    => $lead_id,
					'updated' => $saved ? 1 : 0,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * The buttons to pick a reason, under the status of a lost lead.
	 *
	 * @param object $lead Lead.
	 */
	public static function picker( $lead ) {
		if ( 'lost' !== $lead->status ) {
			return;
		}

		$current    = (string) ( $lead->lost_reason ?? '' );
		$suggestion = self::suggestion( $lead );
		$labels     = self::labels();
		?>
		<form class="dealroot-lost" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="dealroot_lost_reason">
			<input type="hidden" name="lead_id" value="<?php echo (int) $lead->id; ?>">
			<?php wp_nonce_field( 'dealroot_lost_reason_' . $lead->id ); ?>
			<span class="dealroot-lost__label"><?php esc_html_e( 'Why was it lost?', 'dealroot' ); ?></span>
			<?php foreach ( $labels as $reason => $label ) : ?>
				<button type="submit" name="reason" value="<?php echo esc_attr( $reason ); ?>" class="dealroot-chip<?php echo $current === $reason ? ' is-current' : ''; ?><?php echo $suggestion === $reason ? ' is-suggested' : ''; ?>" aria-pressed="<?php echo $current === $reason ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
			<?php if ( '' !== $suggestion ) : ?>
				<span class="dealroot-muted dealroot-lost__hint">
					<?php
					/* translators: %s: reason */
					echo esc_html( sprintf( __( 'Your note sounds like: %s', 'dealroot' ), $labels[ $suggestion ] ) );
					?>
				</span>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Lost deals of a period with their reasons, in total and per channel.
	 *
	 * @param int      $days Days.
	 * @param int|null $now  Time, for tests.
	 * @return array{total: array<string, int>, channels: array<string, array<string, int>>, unknown: int}
	 */
	public static function stats( $days = self::DAYS, $now = null ) {
		global $wpdb;

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT channel, lost_reason, COUNT(*) AS n FROM %i WHERE status = 'lost' AND form_plugin <> 'woocommerce' AND updated_at >= %s GROUP BY channel, lost_reason",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', ( $now ?? time() ) - (int) $days * DAY_IN_SECONDS )
			)
		);

		$stats = array(
			'total'    => array(),
			'channels' => array(),
			'unknown'  => 0,
		);

		foreach ( $rows as $row ) {
			if ( ! in_array( $row->lost_reason, self::REASONS, true ) ) {
				$stats['unknown'] += (int) $row->n;
				continue;
			}

			$stats['total'][ $row->lost_reason ] = ( $stats['total'][ $row->lost_reason ] ?? 0 ) + (int) $row->n;

			$stats['channels'][ (string) $row->channel ][ $row->lost_reason ] = ( $stats['channels'][ (string) $row->channel ][ $row->lost_reason ] ?? 0 ) + (int) $row->n;
		}

		arsort( $stats['total'] );

		return $stats;
	}

	/**
	 * The channel that is lost on one reason clearly more often than the others, or null.
	 *
	 * @param array $stats Result of stats().
	 * @return array{channel: string, reason: string, count: int, of: int}|null
	 */
	public static function standout( array $stats ) {
		$all  = array_sum( $stats['total'] );
		$best = null;

		foreach ( $stats['channels'] as $channel => $reasons ) {
			$of = array_sum( $reasons );

			if ( $of < self::ENOUGH || '' === (string) $channel || $of === $all ) {
				continue;
			}

			arsort( $reasons );
			$reason = (string) key( $reasons );
			$count  = (int) current( $reasons );
			$share  = $count / $of;

			// At least half of its losses, and clearly more than across all channels.
			if ( 'other' === $reason || $share < 0.5 || $share < ( $stats['total'][ $reason ] ?? 0 ) / $all + 0.2 ) {
				continue;
			}

			if ( ! $best || $count > $best['count'] ) {
				$best = array(
					'channel' => (string) $channel,
					'reason'  => $reason,
					'count'   => $count,
					'of'      => $of,
				);
			}
		}

		return $best;
	}

	/**
	 * What to do about a reason.
	 *
	 * @param string $reason Reason.
	 * @return string
	 */
	public static function tip( $reason ) {
		$tips = array(
			'price'       => __( 'Show prices or a price range earlier, on the pages these visitors land on, and say what makes your offer worth it.', 'dealroot' ),
			'date'        => __( 'Say on the site how far ahead you are booked, and answer faster while the date is still free.', 'dealroot' ),
			'no_reply'    => __( 'Call within the first hour, or end your first answer with one easy question.', 'dealroot' ),
			'elsewhere'   => __( 'Answer faster: who answers first often wins.', 'dealroot' ),
			'not_offered' => __( 'Say on the site what you do not offer, so fewer of these enquiries come.', 'dealroot' ),
		);

		return $tips[ $reason ] ?? '';
	}

	/**
	 * The reasons on the overview.
	 */
	public static function panel() {
		$stats  = self::stats();
		$known  = array_sum( $stats['total'] );
		$labels = self::labels();

		if ( $known < self::ENOUGH && $stats['unknown'] < self::ENOUGH ) {
			return;
		}

		$standout = $known >= self::ENOUGH ? self::standout( $stats ) : null;
		?>
		<section class="dealroot-panel dealroot-lost-panel" aria-labelledby="dealroot-lost-title">
			<div class="dealroot-insights__head">
				<h2 id="dealroot-lost-title"><?php esc_html_e( 'Why deals are lost', 'dealroot' ); ?></h2>
				<?php /* translators: %s: number of days */ ?>
				<span class="dealroot-muted"><?php echo esc_html( sprintf( __( 'Last %s days', 'dealroot' ), number_format_i18n( self::DAYS ) ) ); ?></span>
			</div>
			<?php if ( $known >= self::ENOUGH ) : ?>
				<ul class="dealroot-bars">
					<?php foreach ( $stats['total'] as $reason => $count ) : ?>
						<li>
							<span class="dealroot-bars__label"><?php echo esc_html( $labels[ $reason ] ); ?></span>
							<span class="dealroot-bars__bar" style="--share: <?php echo esc_attr( (string) round( $count / $known * 100 ) ); ?>%"></span>
							<span class="dealroot-bars__value dealroot-num"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $standout ) : ?>
					<p class="dealroot-lost-panel__finding">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: channel, 2: reason, 3: number of deals, 4: number of deals */
								__( 'Enquiries from %1$s are lost on “%2$s” more often than others: %3$s of %4$s.', 'dealroot' ),
								Attribution::channel_label( $standout['channel'] ),
								$labels[ $standout['reason'] ],
								number_format_i18n( $standout['count'] ),
								number_format_i18n( $standout['of'] )
							) . ' ' . self::tip( $standout['reason'] )
						);
						?>
					</p>
				<?php elseif ( '' !== self::tip( (string) key( $stats['total'] ) ) ) : ?>
					<p class="dealroot-lost-panel__finding"><?php echo esc_html( self::tip( (string) key( $stats['total'] ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $stats['unknown'] ) : ?>
				<p class="dealroot-muted">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=dealroot-leads&status=lost' ) ); ?>">
						<?php
						/* translators: %s: number of deals */
						echo esc_html( sprintf( _n( '%s lost deal has no reason yet – one click each makes this clearer.', '%s lost deals have no reason yet – one click each makes this clearer.', $stats['unknown'], 'dealroot' ), number_format_i18n( $stats['unknown'] ) ) );
						?>
					</a>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}
}
