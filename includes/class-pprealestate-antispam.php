<?php
/**
 * Invisible spam protection for the plugin's public forms: a honeypot field that
 * people never see, plus a signed timestamp that rejects forms submitted in
 * under three seconds (bots) or replayed after a day. No puzzles, no third-party
 * services, nothing sent anywhere.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Antispam {

	const MIN_SECONDS = 3;
	const MAX_SECONDS = DAY_IN_SECONDS;

	/** Hidden fields to print inside a form. */
	public static function fields( string $form ): string {
		$t = (string) time();
		return sprintf(
			'<div class="ppd-hp" aria-hidden="true"><label>%1$s <input type="text" name="ppd_website_url" value="" tabindex="-1" autocomplete="off"></label></div><input type="hidden" name="ppd_t" value="%2$s"><input type="hidden" name="ppd_ts" value="%3$s">',
			esc_html__( 'Leave this field empty', 'premiumpress-real-estate' ),
			esc_attr( $t ),
			esc_attr( self::sign( $form, $t ) )
		);
	}

	/**
	 * Check a submitted form. True when it looks human, WP_Error otherwise.
	 *
	 * @param array<string, mixed> $post Unslashed request data.
	 * @return true|WP_Error
	 */
	public static function check( string $form, array $post ) {
		$error = new WP_Error( 'ppd_spam', __( 'Sorry, that didn\'t go through. Please wait a moment and try again.', 'premiumpress-real-estate' ) );

		if ( ! empty( $post['ppd_website_url'] ) ) {
			return $error;
		}
		$t   = isset( $post['ppd_t'] ) ? (string) $post['ppd_t'] : '';
		$sig = isset( $post['ppd_ts'] ) ? (string) $post['ppd_ts'] : '';
		if ( ! ctype_digit( $t ) || ! hash_equals( self::sign( $form, $t ), $sig ) ) {
			return $error;
		}
		$age = time() - (int) $t;
		if ( $age < self::MIN_SECONDS || $age > self::MAX_SECONDS ) {
			return $error;
		}
		return true;
	}

	private static function sign( string $form, string $t ): string {
		return hash_hmac( 'sha256', $form . '|' . $t, wp_salt( 'nonce' ) );
	}
}
