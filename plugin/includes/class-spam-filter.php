<?php
/**
 * Automatic spam filter.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Scores each new submission with simple, explainable signals and marks it as spam above a
 * threshold, without a captcha and without the AI assistant. Nothing leaves the site. A lead
 * taken out of Spam lets its sender through from then on.
 */
class Spam_Filter {

	const THRESHOLD = 5;

	const ALLOW_OPTION = 'dealroot_spam_allow';

	/**
	 * Senders let through by Dealroot Pro before the filter came to the free plugin.
	 */
	const PRO_ALLOW_OPTION = 'dealroot_pro_spam_allow';

	/**
	 * Words that real enquiries hardly ever contain, matched at the start of a word.
	 */
	const WORDS = array(
		'viagra',
		'cialis',
		'casino',
		'bitcoin',
		'cryptocurrenc',
		'kryptowährung',
		'криптовалют',
		'forex',
		'binary option',
		'onlyfans',
		'buy followers',
		'loan offer',
		'казино',
	);

	/**
	 * Phrases of unsolicited marketing offers. Agencies get real enquiries about these topics
	 * too, so they only count together with other signals.
	 */
	const PITCH = array(
		'backlink',
		'guest post',
		'seo services',
		'rank your website',
		'first page of google',
		'increase your traffic',
		'domain authority',
		'gastbeitrag',
		'article invité',
		'publicación de invitado',
		'articolo ospite',
		'продвижение сайта',
		'раскрутка сайта',
		'база email',
		'просування сайту',
	);

	/**
	 * Lines that only mass mailings contain.
	 */
	const OPT_OUT = array( 'unsubscribe', 'opt out', 'opt-out', 'reply stop', 'reply "stop"', 'se désabonner', 'отписаться от рассылки', 'відписатися від розсилки' );

	/**
	 * Senders who introduce themselves as an AI writing on behalf of a company, e.g. "I'm Ron,
	 * Acme's AI sales assistant". The name must follow the introduction directly and start with
	 * a capital letter, so "I'm looking for an AI assistant" or "Ich bin Inhaber und suche einen
	 * KI-Assistenten" never match.
	 */
	const BOT_INTRO = array(
		"(?i:i'm|i am|this is|my name is)\s+\p{Lu}[\p{L}\-]*(?:\s+\p{Lu}[\p{L}\-]*)?,?\s+(?:(?i:the|an?|your)\s+|[\p{L}\p{N}&.\-]+(?:\s+[\p{L}\p{N}&.\-]+)?'s\s+)?(?i:ai)[- ](?:(?i:sales|outreach|marketing|growth|booking|business development)\s+)?(?i:assistant|agent|sdr|bdr|rep|representative)\b",
		"(?i:i'm|i am)\s+(?i:an ai (?:assistant|agent)|an ai[,.])",
		"(?i:ich bin|hier ist|hier schreibt)\s+\p{Lu}[\p{L}\-]*(?:\s+\p{Lu}[\p{L}\-]*)?,?\s+(?:(?i:die|der|eine?|ihre?)\s+)?(?i:ki)-(?i:vertriebs|sales-)?(?i:assistent|assistentin|agent|agentin)\b",
		"(?i:je suis|ici)\s+\p{Lu}[\p{L}\-]*,?\s+(?i:l'|une?\s+)(?i:assistante?|agent)(?i:\s+commerciale?)?\s+(?i:ia)\b",
		"(?i:soy)\s+\p{Lu}[\p{L}\-]*,?\s+(?i:el|la|una?)\s+(?i:asistente|agente)(?i:\s+de\s+ventas)?\s+(?i:de\s+)?(?i:ia)\b",
		"(?i:я|меня зовут)\s+\p{Lu}[\p{L}\-]*,?\s+(?i:ии|ai)-(?i:ассистент|агент)",
	);

	/**
	 * Requests that automated sales messages end with: a short call, a booking link, or a word
	 * to reply with to reach a person. They count only after such an introduction.
	 */
	const BOT_ASK = array(
		"(?i:reply)\s+(?i:with\s+)?[\"“']?(?i:human)\b",
		"(?i:open to|up for|worth|book|schedule|grab|hop on|jump on)\s+(?i:a\s+)?(?i:(?:quick|short|brief)\s+)?\d{1,2}[- ]?(?i:min)",
		"\b\d{1,2}[- ]?(?i:minute)\s+(?i:(?:scoping|discovery|intro|introductory|quick|strategy)\s+)?(?i:call|chat|meeting)\b",
		"(?i:calendly\.com|cal\.com)/",
	);

	/**
	 * Throwaway mailbox providers.
	 */
	const DISPOSABLE = array(
		'mailinator.com',
		'guerrillamail.com',
		'guerrillamail.de',
		'grr.la',
		'sharklasers.com',
		'10minutemail.com',
		'tempmail.com',
		'temp-mail.org',
		'temp-mail.io',
		'tempmailo.com',
		'tmpmail.org',
		'yopmail.com',
		'trashmail.com',
		'trash-mail.com',
		'getnada.com',
		'dispostable.com',
		'maildrop.cc',
		'mintemail.com',
		'throwawaymail.com',
		'fakeinbox.com',
		'mohmal.com',
		'emailondeck.com',
		'tempr.email',
		'spamgourmet.com',
		'mytemp.email',
		'burnermail.io',
		'moakt.com',
		'1secmail.com',
		'mailnesia.com',
		'einrot.com',
		'spambog.com',
		'wegwerfmail.de',
		'byom.de',
		'emailfake.com',
		'discard.email',
		'mailcatch.com',
		'inboxkitten.com',
		'tmail.ws',
		'spam4.me',
		'mail.tm',
		'mailpoof.com',
	);

	/**
	 * Reasons of the submission that is being stored.
	 *
	 * @var array|null
	 */
	private static $pending = null;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'dealroot_lead_data', array( $this, 'check' ), 20, 3 );
		add_action( 'dealroot_lead_created', array( $this, 'remember' ), 5 );
		add_action( 'dealroot_lead_status_changed', array( $this, 'restored' ), 10, 3 );
	}

	/**
	 * A lead taken out of Spam: its sender is let through from now on.
	 *
	 * @param int    $lead_id Lead ID.
	 * @param string $status  New status.
	 * @param string $old     Previous status.
	 */
	public function restored( $lead_id, $status, $old ) {
		global $wpdb;

		if ( 'spam' !== $old || 'spam' === $status ) {
			return;
		}

		$lead = Leads::get( $lead_id );

		if ( ! $lead ) {
			return;
		}

		self::allow( (string) $lead->email );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Installer::table(), array( 'spam_reasons' => '' ), array( 'id' => (int) $lead_id ) );
	}

	/**
	 * Marks the submission as spam when it scores high enough.
	 *
	 * @param array      $data        Column values.
	 * @param array      $fields      Normalized fields.
	 * @param array|null $attribution Tracking data, null when not tracked.
	 * @return array
	 */
	public function check( $data, $fields, $attribution ) {
		self::$pending = null;

		if ( ! Settings::get( 'spam_rules' ) || ! empty( $data['status'] ) || in_array( $data['form_plugin'] ?? '', array( 'manual', 'woocommerce', 'order' ), true ) ) {
			return $data;
		}

		$reasons = self::reasons( $data, (array) $fields, $attribution );

		if ( self::is_spam( $reasons ) ) {
			$data['status'] = 'spam';
			self::$pending  = $reasons;
		}

		return $data;
	}

	/**
	 * Stores why a lead was marked as spam.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public function remember( $lead_id ) {
		if ( null === self::$pending ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Installer::table(), array( 'spam_reasons' => mb_substr( (string) wp_json_encode( self::$pending ), 0, 1000 ) ), array( 'id' => (int) $lead_id ) );
		self::$pending = null;
	}

	/**
	 * Signals found in a submission.
	 *
	 * @param array      $data        Column values.
	 * @param array      $fields      Fields.
	 * @param array|null $attribution Tracking data.
	 * @return array<string, array{score: int, detail: string}>
	 */
	public static function reasons( array $data, array $fields, $attribution ) {
		$email = strtolower( (string) ( $data['email'] ?? '' ) );

		if ( '' !== $email && in_array( self::fingerprint( $email ), self::allowed(), true ) ) {
			return array();
		}

		$name    = (string) ( $data['name'] ?? '' );
		$text    = self::text( $fields, $name );
		$lower   = mb_strtolower( $text );
		$reasons = array();

		foreach ( preg_split( '/\R/', (string) Settings::get( 'spam_words' ) ) as $word ) {
			$word = mb_strtolower( trim( $word ) );

			if ( '' !== $word && false !== mb_strpos( $lower, $word ) ) {
				$reasons['custom'] = self::reason( 5, $word );
				break;
			}
		}

		$links = preg_match_all( '#(https?://|www\.)\S+#i', self::text( $fields, '', false ) );

		if ( preg_match( '#(https?://|www\.)#i', $name ) ) {
			$reasons['link_in_name'] = self::reason( 4 );
		}

		if ( $links >= 3 ) {
			$reasons['links'] = self::reason( 3, (string) $links );
		} elseif ( $links > 0 ) {
			$reasons['links'] = self::reason( 1, (string) $links );
		}

		$words = self::found( $lower, self::WORDS );

		if ( $words ) {
			$reasons['words'] = self::reason( min( 4, 2 * count( $words ) ), implode( ', ', array_slice( $words, 0, 3 ) ) );
		}

		$pitch = self::found( $lower, self::PITCH );

		if ( $pitch ) {
			$reasons['pitch'] = self::reason( min( 2, count( $pitch ) ), implode( ', ', array_slice( $pitch, 0, 3 ) ) );
		}

		// A real visitor who clicked an ad is never treated as an automated sales message.
		if ( ! self::from_ad( $data ) && self::matches( $text, self::BOT_INTRO ) ) {
			$reasons['bot'] = self::reason( 3 );

			if ( self::matches( $text, self::BOT_ASK ) ) {
				$reasons['bot_ask'] = self::reason( 2 );
			}
		}

		if ( self::found( $lower, self::OPT_OUT ) ) {
			$reasons['opt_out'] = self::reason( 2 );
		}

		$domain = substr( (string) strrchr( $email, '@' ), 1 );

		if ( '' !== $domain && in_array( $domain, self::DISPOSABLE, true ) ) {
			$reasons['disposable'] = self::reason( 3, $domain );
		}

		if ( self::gibberish( $name ) ) {
			$reasons['gibberish'] = self::reason( 2 );
		}

		if ( self::foreign_script( $text ) ) {
			$reasons['script'] = self::reason( 2 );
		}

		if ( self::repeated( $email, (string) ( $data['phone'] ?? '' ) ) ) {
			$reasons['repeat'] = self::reason( 2 );
		}

		// Without the tracker cookie the form was most likely sent by a script, not a browser.
		if ( empty( $attribution ) && 'none' === Settings::get( 'consent_mode' ) && Settings::get( 'tracking_enabled' ) ) {
			$reasons['no_browser'] = self::reason( 1 );
		}

		return $reasons;
	}

	/**
	 * Spam needs enough points from at least two different signals, or a word from the site
	 * owner's own list.
	 *
	 * @param array $reasons Reasons.
	 * @return bool
	 */
	public static function is_spam( array $reasons ) {
		if ( isset( $reasons['custom'] ) ) {
			return true;
		}

		return count( $reasons ) >= 2 && array_sum( wp_list_pluck( $reasons, 'score' ) ) >= self::THRESHOLD;
	}

	/**
	 * Explanations, in the language of the current user.
	 *
	 * @param array $reasons Stored reasons.
	 * @return string[]
	 */
	public static function explain( array $reasons ) {
		$labels = array(
			/* translators: %s: word from the list of spam words */
			'custom'       => __( 'contains “%s” from your spam list', 'dealroot' ),
			'link_in_name' => __( 'a web address in the name', 'dealroot' ),
			/* translators: %s: number of links */
			'links'        => __( '%s links in the message', 'dealroot' ),
			/* translators: %s: words, e.g. "casino, viagra" */
			'words'        => __( 'typical spam words: %s', 'dealroot' ),
			/* translators: %s: phrases, e.g. "backlink, guest post" */
			'pitch'        => __( 'phrases of marketing offers: %s', 'dealroot' ),
			'opt_out'      => __( 'an unsubscribe line like in mass mailings', 'dealroot' ),
			'bot'          => __( 'the sender says it is an AI writing for a company', 'dealroot' ),
			'bot_ask'      => __( 'asks for a short call or to reply “human”, like automated sales messages', 'dealroot' ),
			/* translators: %s: email domain */
			'disposable'   => __( 'a throwaway email address (%s)', 'dealroot' ),
			'gibberish'    => __( 'random letters as the name', 'dealroot' ),
			'script'       => __( 'written in a different alphabet than your site', 'dealroot' ),
			'repeat'       => __( 'sent several times within a day', 'dealroot' ),
			'no_browser'   => __( 'sent without a browser visit', 'dealroot' ),
			'account'      => __( 'a log-in or password form, not an enquiry', 'dealroot' ),
		);

		$out = array();

		foreach ( $reasons as $code => $reason ) {
			if ( isset( $labels[ $code ] ) ) {
				$out[] = false !== strpos( $labels[ $code ], '%s' ) ? sprintf( $labels[ $code ], $reason['detail'] ?? '' ) : $labels[ $code ];
			}
		}

		return $out;
	}

	/**
	 * Lets a sender through from now on. Only a fingerprint of the address is kept.
	 *
	 * @param string $email Email address.
	 */
	public static function allow( $email ) {
		$email = strtolower( sanitize_email( $email ) );

		if ( '' === $email ) {
			return;
		}

		$own     = get_option( self::ALLOW_OPTION, array() );
		$allowed = array_slice( array_values( array_unique( array_merge( array( self::fingerprint( $email ) ), is_array( $own ) ? $own : array() ) ) ), 0, 1000 );

		update_option( self::ALLOW_OPTION, $allowed, false );
	}

	/**
	 * Non-reversible form of an email address, so the list holds no personal data.
	 *
	 * @param string $email Lowercase email address.
	 * @return string
	 */
	private static function fingerprint( $email ) {
		return substr( hash_hmac( 'sha256', $email, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Fingerprints of senders restored with "Not spam".
	 *
	 * @return string[]
	 */
	public static function allowed() {
		$allowed = get_option( self::ALLOW_OPTION, array() );
		$pro     = get_option( self::PRO_ALLOW_OPTION, array() );

		return array_merge( is_array( $allowed ) ? $allowed : array(), is_array( $pro ) ? $pro : array() );
	}

	/**
	 * Text of a submission.
	 *
	 * @param array  $fields Fields.
	 * @param string $name   Name.
	 * @param bool   $all    Include hidden fields and website fields, which hold addresses by design.
	 * @return string
	 */
	private static function text( array $fields, $name, $all = true ) {
		$parts = array( $name );

		foreach ( $fields as $field ) {
			if ( ! $all && in_array( $field['type'] ?? '', array( 'hidden', 'url', 'email' ), true ) ) {
				continue;
			}

			$value   = $field['value'] ?? '';
			$parts[] = is_array( $value ) ? implode( ' ', array_filter( $value, 'is_scalar' ) ) : (string) $value;
		}

		return implode( "\n", $parts );
	}

	/**
	 * Entries of a list that appear in a text at the start of a word.
	 *
	 * @param string   $text    Lowercase text.
	 * @param string[] $entries Words and phrases.
	 * @return string[]
	 */
	private static function found( $text, array $entries ) {
		$found = array();

		foreach ( $entries as $entry ) {
			if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $entry, '/' ) . '/u', $text ) ) {
				$found[] = $entry;
			}
		}

		return $found;
	}

	/**
	 * Whether any of the regular expressions matches. Curly apostrophes count as straight ones.
	 *
	 * @param string   $text     Text as written, since some patterns look for capital letters.
	 * @param string[] $patterns Regular expressions without delimiters.
	 * @return bool
	 */
	private static function matches( $text, array $patterns ) {
		$text = str_replace( array( '’', '‘' ), "'", $text );

		foreach ( $patterns as $pattern ) {
			if ( preg_match( '~' . $pattern . '~u', $text ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the visitor came from a click on an ad.
	 *
	 * @param array $data Column values.
	 * @return bool
	 */
	private static function from_ad( array $data ) {
		foreach ( array( 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid' ) as $click_id ) {
			if ( ! empty( $data[ $click_id ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Names like "xKjdHqwT" or "Bcdfghk" that no person has.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	private static function gibberish( $name ) {
		foreach ( preg_split( '/[\s\-]+/u', trim( $name ) ) as $word ) {
			if ( preg_match( '/^\p{Latin}{6,}$/u', $word ) && ! preg_match( '/[aeiouyäöüàáâãåæéèêëíìîïóòôõøúùûœ]/iu', $word ) ) {
				return true;
			}

			if ( preg_match( '/\p{Ll}\p{Lu}.*\p{Ll}\p{Lu}/u', $word ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the message is mostly in an alphabet the site does not use, e.g. Cyrillic on a
	 * German site or Latin letters on a Russian one.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function foreign_script( $text ) {
		$language = strtolower( substr( get_locale(), 0, 2 ) );

		if ( in_array( $language, array( 'ru', 'uk', 'bg', 'sr', 'be', 'kk', 'mk' ), true ) ) {
			$expected = 'Cyrillic';
		} elseif ( in_array( $language, array( 'zh', 'ja', 'ko', 'ar', 'he', 'fa', 'th', 'hi', 'el', 'ka', 'hy' ), true ) ) {
			return false;
		} else {
			$expected = 'Latin';
		}

		$latin    = preg_match_all( '/\p{Latin}/u', $text );
		$cyrillic = preg_match_all( '/\p{Cyrillic}/u', $text );
		$other    = preg_match_all( '/[\p{Han}\p{Hangul}\p{Arabic}\p{Thai}\p{Devanagari}]/u', $text );
		$total    = $latin + $cyrillic + $other;

		if ( $total < 20 ) {
			return false;
		}

		$own = 'Latin' === $expected ? $latin : $cyrillic;

		// Russian or Ukrainian sites often get messages with Latin letters too, so only other scripts count there.
		if ( 'Cyrillic' === $expected ) {
			return $other / $total > 0.6;
		}

		return $own / $total < 0.4;
	}

	/**
	 * Whether the same sender wrote at least twice in the last 24 hours already.
	 *
	 * @param string $email Email.
	 * @param string $phone Phone.
	 * @return bool
	 */
	private static function repeated( $email, $phone ) {
		global $wpdb;

		if ( '' === $email && '' === $phone ) {
			return false;
		}

		$table = Installer::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND ( ( email <> '' AND email = %s ) OR ( phone <> '' AND phone = %s ) )", $since, $email, $phone ) );

		return $count >= 2;
	}

	/**
	 * One reason.
	 *
	 * @param int    $score  Points.
	 * @param string $detail Detail for the explanation.
	 * @return array{score: int, detail: string}
	 */
	private static function reason( $score, $detail = '' ) {
		return array(
			'score'  => (int) $score,
			'detail' => mb_substr( $detail, 0, 100 ),
		);
	}
}
