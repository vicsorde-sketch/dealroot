<?php
/**
 * Ideas from the enquiries.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Once a week, looks at what the enquiries of the last 90 days have in common and turns it into
 * a few concrete ideas for the website:
 *
 * - A topic many people ask about that no page of the site mentions, with the questions they ask,
 *   for a page or a list of frequently asked questions.
 * - A detail most enquiries lack, such as the date or the place, when the form has no field for it,
 *   so the first answer does not have to ask for it.
 *
 * Counting and searching the site is done here; the assistant only words the questions.
 */
class Ai_Ideas {

	const OPTION = 'dealroot_ai_ideas';
	const HOOK   = 'dealroot_ai_ideas';

	/**
	 * Days of enquiries looked at.
	 */
	const DAYS = 90;

	/**
	 * Enquiries about a topic before it is an idea.
	 */
	const MIN_TOPIC = 3;

	/**
	 * Enquiries read by the assistant before details count.
	 */
	const MIN_READ = 10;

	/**
	 * Share of enquiries without a detail before it is an idea.
	 */
	const MISSING_SHARE = 0.5;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::HOOK, array( __CLASS__, 'refresh' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_post_dealroot_hide_idea', array( __CLASS__, 'handle_hide' ) );
		add_action( 'admin_post_dealroot_faq_page', array( __CLASS__, 'handle_page' ) );
	}

	/**
	 * Looks once a week while the assistant is on.
	 */
	public static function schedule() {
		$scheduled = wp_next_scheduled( self::HOOK );

		if ( Ai::enabled() && ! $scheduled ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::HOOK );
		} elseif ( ! Ai::enabled() && $scheduled ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Stored ideas.
	 *
	 * @return array{time: int, items: array, hidden: string[]}
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'time'   => (int) ( $stored['time'] ?? 0 ),
			'items'  => is_array( $stored['items'] ?? null ) ? $stored['items'] : array(),
			'hidden' => is_array( $stored['hidden'] ?? null ) ? array_map( 'strval', $stored['hidden'] ) : array(),
		);
	}

	/**
	 * Ideas that were not put aside.
	 *
	 * @return array[]
	 */
	public static function shown() {
		$stored = self::get();

		return array_values(
			array_filter(
				$stored['items'],
				static function ( $item ) use ( $stored ) {
					return ! in_array( (string) ( $item['key'] ?? '' ), $stored['hidden'], true );
				}
			)
		);
	}

	/**
	 * Works the ideas out again.
	 */
	public static function refresh() {
		if ( ! Ai::enabled() ) {
			return;
		}

		$items = array_merge( self::topic_ideas(), self::field_ideas() );

		update_option(
			self::OPTION,
			array(
				'time'   => time(),
				'items'  => $items,
				'hidden' => self::get()['hidden'],
			),
			false
		);
	}

	/**
	 * Topics many ask about that the site does not mention.
	 *
	 * @return array[]
	 */
	private static function topic_ideas() {
		$from  = gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS );
		$ideas = array();
		$seen  = array();

		foreach ( array_slice( Ai::topics( $from, '' ), 0, 5, true ) as $topic => $row ) {
			$topic = (string) $topic;

			if ( $row['leads'] < self::MIN_TOPIC || self::mentioned( $topic ) ) {
				continue;
			}

			$summaries = self::summaries( $topic, $from );

			// Two topics of the same enquiries, e.g. "Wreath" and "Funeral", are one idea.
			if ( count( array_intersect( $summaries, $seen ) ) * 2 > count( $summaries ) ) {
				continue;
			}

			$seen      = array_merge( $seen, $summaries );
			$questions = Ai::ask(
				'questions',
				array(
					'topic'     => $topic,
					'summaries' => $summaries,
				),
				120
			);

			$ideas[] = array(
				'key'       => 'topic:' . md5( $topic ),
				'type'      => 'topic',
				'topic'     => $topic,
				'leads'     => (int) $row['leads'],
				'questions' => is_wp_error( $questions ) ? array() : array_slice( array_map( 'sanitize_text_field', (array) ( $questions['questions'] ?? array() ) ), 0, 3 ),
			);

			if ( count( $ideas ) >= 2 ) {
				break;
			}
		}

		return $ideas;
	}

	/**
	 * Whether a published page, post or product mentions a topic.
	 *
	 * @param string $topic Topic.
	 * @return bool
	 */
	private static function mentioned( $topic ) {
		$query = new \WP_Query(
			array(
				's'                      => $topic,
				'post_type'              => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return (bool) $query->posts;
	}

	/**
	 * Summaries of the latest enquiries about a topic.
	 *
	 * @param string $topic Topic.
	 * @param string $from  UTC start.
	 * @return string[]
	 */
	private static function summaries( $topic, $from ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$summaries = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ai_summary FROM %i WHERE ai_summary <> '' AND status <> 'spam' AND created_at >= %s AND CONCAT('|', ai_topics, '|') LIKE %s ORDER BY id DESC LIMIT 15",
				Installer::table(),
				$from,
				'%|' . $wpdb->esc_like( $topic ) . '|%'
			)
		);

		return array_map( 'strval', (array) $summaries );
	}

	/**
	 * Details most enquiries lack while the forms have no field for them.
	 *
	 * @return array[]
	 */
	private static function field_ideas() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ai_details, fields FROM %i WHERE ai_state = 'done' AND ai_kind IN ('enquiry', 'order') AND form_plugin NOT IN ('woocommerce', 'manual') AND created_at >= %s ORDER BY id DESC LIMIT 300",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS )
			)
		);

		if ( count( (array) $rows ) < self::MIN_READ ) {
			return array();
		}

		// Words of form fields that ask for the detail, in the languages of the plugin.
		$fields = array(
			'when'  => '/(\\bdat(e|um|a)\\b|\\btermin|\\bwann\\b|\\bwhen\\b|\\bfecha\\b|\\bquand\\b|\\bjour\\b|\\bdzień|дата)/iu',
			'place' => '/(\\bort\\b|\\bstadt|\\bplz\\b|postleitzahl|adress|address|\\bcity\\b|\\btown\\b|\\bzip\\b|postcode|\\bville\\b|ciudad|città|plaats|miasto|місто|город|адрес)/iu',
		);

		$ideas = array();

		foreach ( $fields as $detail => $pattern ) {
			$missing = 0;
			$asked   = false;

			foreach ( (array) $rows as $row ) {
				$details = json_decode( (string) $row->ai_details, true );

				if ( empty( $details[ $detail ] ) ) {
					++$missing;
				}

				foreach ( (array) json_decode( (string) $row->fields, true ) as $field ) {
					$about = (string) ( $field['label'] ?? '' ) . ' ' . (string) ( $field['name'] ?? '' );

					if ( ( 'when' === $detail && in_array( $field['type'] ?? '', array( 'date', 'datetime-local' ), true ) ) || preg_match( $pattern, $about ) ) {
						$asked = true;
						break 2;
					}
				}
			}

			$share = $missing / count( (array) $rows );

			if ( ! $asked && $share >= self::MISSING_SHARE ) {
				$ideas[] = array(
					'key'    => 'field:' . $detail,
					'type'   => 'field',
					'detail' => $detail,
					'share'  => round( $share, 2 ),
				);
			}
		}

		return $ideas;
	}

	/**
	 * Puts an idea aside.
	 */
	public static function handle_hide() {
		check_admin_referer( 'dealroot_hide_idea' );

		if ( ! current_user_can( Admin\Admin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'dealroot' ), 403 );
		}

		$key    = isset( $_POST['idea'] ) ? sanitize_text_field( wp_unslash( $_POST['idea'] ) ) : '';
		$stored = self::get();

		if ( '' !== $key && ! in_array( $key, $stored['hidden'], true ) ) {
			$stored['hidden'][] = $key;
			$stored['hidden']   = array_slice( $stored['hidden'], -50 );
			update_option( self::OPTION, $stored, false );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=dealroot' ) );
		exit;
	}

	/**
	 * A draft page of questions and answers about a topic, from what people asked. The questions
	 * come from the enquiries; the answers are for the owner to write. Written in the language of
	 * the site, for its visitors.
	 *
	 * @param string $key Key of a topic idea.
	 * @return int|\WP_Error ID of the draft.
	 */
	public static function page( $key ) {
		$idea = null;

		foreach ( self::shown() as $item ) {
			if ( $item['key'] === $key && 'topic' === $item['type'] ) {
				$idea = $item;
			}
		}

		if ( ! $idea ) {
			return new \WP_Error( 'dealroot_no_idea', __( 'This idea is no longer there.', 'dealroot' ) );
		}

		$switched = switch_to_locale( get_locale() );
		$answer   = __( 'Write your answer here, in two or three sentences.', 'dealroot' );
		$blocks   = array(
			'<!-- wp:paragraph -->',
			'<p>' . esc_html(
				sprintf(
					/* translators: %s: topic */
					__( 'Answers to what our customers ask most about %s.', 'dealroot' ),
					$idea['topic']
				)
			) . '</p>',
			'<!-- /wp:paragraph -->',
		);

		foreach ( (array) ( $idea['questions'] ?? array() ) as $question ) {
			$blocks[] = '<!-- wp:heading {"level":3} -->';
			$blocks[] = '<h3 class="wp-block-heading">' . esc_html( $question ) . '</h3>';
			$blocks[] = '<!-- /wp:heading -->';
			$blocks[] = '<!-- wp:paragraph -->';
			$blocks[] = '<p>' . esc_html( $answer ) . '</p>';
			$blocks[] = '<!-- /wp:paragraph -->';
		}

		/* translators: %s: topic */
		$title = sprintf( __( 'Questions and answers: %s', 'dealroot' ), $idea['topic'] );

		if ( $switched ) {
			restore_previous_locale();
		}

		return wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => implode( "\n", $blocks ),
			),
			true
		);
	}

	/**
	 * Creates the draft page and opens it in the editor.
	 */
	public static function handle_page() {
		check_admin_referer( 'dealroot_faq_page' );

		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'dealroot' ), 403 );
		}

		$page = self::page( isset( $_POST['idea'] ) ? sanitize_text_field( wp_unslash( $_POST['idea'] ) ) : '' );

		if ( is_wp_error( $page ) ) {
			wp_die( esc_html( $page->get_error_message() ) );
		}

		wp_safe_redirect( admin_url( 'post.php?post=' . (int) $page . '&action=edit' ) );
		exit;
	}
}
