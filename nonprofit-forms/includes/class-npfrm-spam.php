<?php
/**
 * Spam protection without third-party services.
 *
 * Layers: honeypot field, signed time-trap token, per-visitor rate limit
 * (hashed, never stored as an IP), and a link-count check.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Spam checks.
 */
class NPFRM_Spam {

	const MIN_SECONDS = 3;
	const MAX_AGE     = WEEK_IN_SECONDS;
	const RATE_WINDOW = 600;

	/**
	 * Honeypot field name for a form. Looks like a normal field to a bot.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function honeypot_name( $form_id ) {
		return 'npfrm_website_' . substr( wp_hash( 'hp' . $form_id ), 0, 6 );
	}

	/**
	 * Build the hidden inputs: honeypot and time-trap token.
	 *
	 * @param int $form_id Form ID.
	 * @return string HTML.
	 */
	public static function render_inputs( $form_id ) {
		$time  = time();
		$token = $time . '.' . self::sign( $form_id, $time );
		$name  = self::honeypot_name( $form_id );
		return '<div class="npfrm-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'nonprofit-forms' )
			. '<input type="text" name="' . esc_attr( $name ) . '" value="" tabindex="-1" autocomplete="off" /></label></div>'
			. '<input type="hidden" name="npfrm_token" value="' . esc_attr( $token ) . '" />';
	}

	/**
	 * Sign a timestamp for a form.
	 *
	 * @param int $form_id Form ID.
	 * @param int $time    Unix time.
	 * @return string
	 */
	private static function sign( $form_id, $time ) {
		return hash_hmac( 'sha256', $form_id . '|' . $time, wp_salt( 'auth' ) );
	}

	/**
	 * Run all checks. Returns '' when clean, otherwise a reason code.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $post    Sanitized request data.
	 * @param array $texts   Submitted text values, for link counting.
	 * @return string
	 */
	public static function check( $form_id, array $post, array $texts ) {
		$hp = self::honeypot_name( $form_id );
		if ( ! empty( $post[ $hp ] ) ) {
			return 'honeypot';
		}

		$token = isset( $post['npfrm_token'] ) ? (string) $post['npfrm_token'] : '';
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return 'token';
		}
		$time = (int) $parts[0];
		if ( ! hash_equals( self::sign( $form_id, $time ), $parts[1] ) ) {
			return 'token';
		}
		$age = time() - $time;
		if ( $age < self::MIN_SECONDS ) {
			return 'too_fast';
		}
		if ( $age > self::MAX_AGE ) {
			return 'expired';
		}

		$links = 0;
		foreach ( $texts as $text ) {
			$links += preg_match_all( '#https?://|www\.#i', (string) $text );
		}
		/**
		 * Filter the number of links allowed in one submission.
		 *
		 * @param int $max Default 2.
		 */
		if ( $links > (int) apply_filters( 'npfrm_max_links', 2 ) ) {
			return 'links';
		}

		if ( self::has_keyword( $texts ) ) {
			return 'keyword';
		}

		if ( self::rate_limited() ) {
			return 'rate';
		}

		/**
		 * Add your own check. Return a non-empty reason string to block.
		 *
		 * @param string $reason  Empty when clean so far.
		 * @param int    $form_id Form ID.
		 * @param array  $post    Sanitized request data.
		 */
		return (string) apply_filters( 'npfrm_spam_reason', '', $form_id, $post );
	}

	/**
	 * Count this attempt and report if the visitor is over the limit.
	 * The visitor key is a salted hash that expires with the transient.
	 *
	 * @return bool
	 */
	private static function rate_limited() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'npfrm_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, self::RATE_WINDOW );
		return $n >= (int) apply_filters( 'npfrm_rate_limit', max( 1, (int) get_option( 'npfrm_rate_limit', 5 ) ) );
	}

	/**
	 * Does any answer contain a word or phrase from the owner's block list?
	 *
	 * @param array $texts Submitted text values.
	 * @return bool
	 */
	private static function has_keyword( array $texts ) {
		$list = preg_split( '/\r\n|\r|\n/', (string) get_option( 'npfrm_spam_keywords', '' ) );
		$list = array_filter( array_map( 'trim', (array) $list ) );
		if ( ! $list ) {
			return false;
		}
		$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( implode( ' ', $texts ) ) : strtolower( implode( ' ', $texts ) );
		foreach ( $list as $word ) {
			$word = function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word );
			if ( false !== strpos( $haystack, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this a throwaway email address? Controlled by a Settings switch.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function is_disposable( $email ) {
		if ( ! get_option( 'npfrm_block_disposable', 1 ) ) {
			return false;
		}
		$parts = explode( '@', strtolower( $email ) );
		$host  = end( $parts );
		$list  = (array) apply_filters( 'npfrm_disposable_domains', require NPFRM_DIR . 'includes/disposable-domains.php' );
		return in_array( $host, $list, true );
	}
}
