<?php
/**
 * Visitor engagement on listings: star reviews, favourites, "report this" and a
 * contact-the-owner form.
 *
 * Reviews and owner replies are comments (a reply never counts towards the
 * rating), favourites are kept on the member's profile, and reports are private
 * comments that are never shown publicly. Contact messages are emailed, not stored.
 *
 * The forms work without JavaScript (normal POST, then back to the listing with
 * a message); engage.js only adds the one-tap favourite toggle.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Engage {

	const REVIEW_TYPE   = 'review';
	const REPORT_TYPE   = 'ppt_report';
	const REPLY_TYPE    = 'review_reply';
	const A_REPLY       = 'pprealestate_review_reply';
	const REPLY_MAX     = 1000;
	const FAV_META      = 'ppt_favorites';
	const A_REVIEW      = 'pprealestate_review';
	const A_REPORT      = 'pprealestate_report';
	const A_CONTACT     = 'pprealestate_contact';
	const A_FAV         = 'pprealestate_fav';
	const REPORTS_PAGE  = 'pprealestate-reports';
	const HOURLY_LIMIT  = 5;
	/** Contact messages one listing can receive per hour. */
	const LISTING_LIMIT = 10;

	public function register(): void {
		foreach ( array( self::A_REVIEW, self::A_REPORT, self::A_CONTACT ) as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'route' ) );
			add_action( 'admin_post_nopriv_' . $action, array( $this, 'route' ) );
		}
		add_action( 'wp_ajax_' . self::A_FAV, array( $this, 'ajax_fav' ) );
		add_action( 'admin_post_' . self::A_FAV, array( $this, 'post_fav' ) );
		add_action( 'admin_post_' . self::A_REPLY, array( $this, 'save_reply' ) );
		add_action( 'admin_post_nopriv_' . self::A_REPLY, array( $this, 'save_reply' ) ); // Sends a logged-out owner to the login page.
		add_action( 'delete_comment', array( $this, 'delete_replies' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );

		// Reviews live in their own section, so keep them (and reports) out of the
		// theme's comment list, count and form on listings.
		add_filter( 'comments_open', array( $this, 'close_comments' ), 10, 2 );
		add_filter( 'get_comments_number', array( $this, 'comments_number' ), 10, 2 );
		add_filter( 'comments_template_query_args', array( $this, 'comment_query' ) );
		add_filter( 'comments_array', array( $this, 'comments_array' ), 10, 2 );

		add_action( 'wp_insert_comment', array( $this, 'maybe_sync' ), 10, 2 );
		add_action( 'transition_comment_status', array( $this, 'maybe_sync_status' ), 10, 3 );
		add_action( 'deleted_comment', array( $this, 'maybe_sync_deleted' ), 10, 2 );

		add_action( 'admin_menu', array( $this, 'reports_menu' ) );
		add_action( 'admin_post_pprealestate_report_dismiss', array( $this, 'dismiss_report' ) );
	}

	public function assets(): void {
		wp_register_script( 'pprealestate-engage', PPREALESTATE_URL . 'assets/js/engage.js', array(), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-engage',
			'pprealestateEngage',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::A_FAV,
				'nonce'  => wp_create_nonce( self::A_FAV ),
				'labels' => array(
					'save'  => __( 'Save', 'premiumpress-real-estate' ),
					'saved' => __( 'Saved', 'premiumpress-real-estate' ),
				),
			)
		);
	}

	/* ===== Favourites ===== */

	/** @return array<int, int> */
	public static function favourite_ids( int $user_id ): array {
		$v = $user_id > 0 ? get_user_meta( $user_id, self::FAV_META, true ) : array();
		return is_array( $v ) ? array_values( array_unique( array_filter( array_map( 'intval', $v ) ) ) ) : array();
	}

	public static function toggle_favourite( int $user_id, int $post_id ): bool {
		$ids = self::favourite_ids( $user_id );
		if ( in_array( $post_id, $ids, true ) ) {
			$ids = array_values( array_diff( $ids, array( $post_id ) ) );
			$on  = false;
		} else {
			array_unshift( $ids, $post_id );
			$on = true;
		}
		update_user_meta( $user_id, self::FAV_META, $ids );
		return $on;
	}

	/** Heart button. Guests get a link to log in and come back. */
	public static function fav_button( int $post_id, string $class = '' ): string {
		wp_enqueue_script( 'pprealestate-engage' );
		$icon = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.3 3 4.5 6.7 4.5c2.1 0 3.6 1.2 4.3 2.4.7-1.2 2.2-2.4 4.3-2.4 3.7 0 5.8 3.8 4.3 7.2C19.5 16.4 12 21 12 21Z"/></svg>';
		if ( ! is_user_logged_in() ) {
			return '<a class="ppd-fav ' . esc_attr( $class ) . '" href="' . esc_url( wp_login_url( (string) get_permalink( $post_id ) ) ) . '" title="' . esc_attr__( 'Log in to save', 'premiumpress-real-estate' ) . '">' . $icon . '<span class="screen-reader-text">' . esc_html__( 'Log in to save', 'premiumpress-real-estate' ) . '</span></a>';
		}
		$on = in_array( $post_id, self::favourite_ids( get_current_user_id() ), true );
		// A real form, so it also works without JavaScript.
		return sprintf(
			'<form class="ppd-fav-form %1$s" method="post" action="%2$s"><input type="hidden" name="action" value="%3$s"><input type="hidden" name="id" value="%4$d">%5$s<button type="submit" class="ppd-fav%6$s" aria-pressed="%7$s" data-ppd-fav="%4$d">%8$s<span class="screen-reader-text">%9$s</span></button></form>',
			esc_attr( $class ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::A_FAV ),
			$post_id,
			wp_nonce_field( self::A_FAV, '_wpnonce', true, false ),
			$on ? ' is-on' : '',
			$on ? 'true' : 'false',
			$icon,
			$on ? esc_html__( 'Saved', 'premiumpress-real-estate' ) : esc_html__( 'Save', 'premiumpress-real-estate' )
		);
	}

	public function ajax_fav(): void {
		check_ajax_referer( self::A_FAV );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || 'publish' !== get_post_status( $id ) || PPRealEstate_Post_Types::TYPE !== get_post_type( $id ) ) {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( array( 'on' => self::toggle_favourite( get_current_user_id(), $id ) ) );
	}

	public function post_fav(): void {
		check_admin_referer( self::A_FAV );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id && 'publish' === get_post_status( $id ) && PPRealEstate_Post_Types::TYPE === get_post_type( $id ) ) {
			self::toggle_favourite( get_current_user_id(), $id );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
		exit;
	}

	/* ===== Reviews ===== */

	/** @return array{avg:float, count:int} */
	public static function stats( int $post_id ): array {
		$reviews = get_comments(
			array(
				'post_id' => $post_id,
				'type'    => self::REVIEW_TYPE,
				'status'  => 'approve',
				'fields'  => 'ids',
			)
		);
		$sum = 0;
		$n   = 0;
		foreach ( $reviews as $cid ) {
			$r = (int) get_comment_meta( (int) $cid, 'rating', true );
			if ( $r >= 1 && $r <= 5 ) {
				$sum += $r;
				++$n;
			}
		}
		return array(
			'avg'   => $n ? round( $sum / $n, 1 ) : 0.0,
			'count' => $n,
		);
	}

	/** Keep the listing's `rating` meta equal to the approved average (theme format). */
	public static function sync_rating( int $post_id ): void {
		if ( PPRealEstate_Post_Types::TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$s = self::stats( $post_id );
		if ( $s['count'] < 1 ) {
			delete_post_meta( $post_id, 'rating' );
			return;
		}
		$avg = $s['avg'];
		update_post_meta( $post_id, 'rating', ( floor( $avg ) == $avg ) ? (string) (int) $avg : number_format( $avg, 1, '.', '' ) ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * @param int        $id
	 * @param WP_Comment $comment
	 */
	public function maybe_sync( $id, $comment ): void {
		if ( $comment instanceof WP_Comment && self::REVIEW_TYPE === $comment->comment_type ) {
			self::sync_rating( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * @param string     $new
	 * @param string     $old
	 * @param WP_Comment $comment
	 */
	public function maybe_sync_status( $new, $old, $comment ): void {
		$this->maybe_sync( 0, $comment );
	}

	/**
	 * @param int        $id
	 * @param WP_Comment $comment
	 */
	public function maybe_sync_deleted( $id, $comment ): void {
		$this->maybe_sync( $id, $comment );
	}

	/** Does this site type use star reviews? (Classifieds uses questions in the theme instead.) */
	public static function reviews_on(): bool {
		return false !== ( PPRealEstate_Profiles::current()['reviews'] ?? true );
	}

	/** Has this member already reviewed the listing? */
	public static function has_reviewed( int $post_id, int $user_id ): bool {
		return $user_id > 0 && (bool) get_comments(
			array(
				'post_id' => $post_id,
				'type'    => self::REVIEW_TYPE,
				'user_id' => $user_id,
				'status'  => 'all',
				'count'   => true,
			)
		);
	}

	/** Can the current user reply to reviews on this listing? Its owner and admins can. */
	public static function can_reply( int $post_id ): bool {
		$uid = get_current_user_id();
		return $uid > 0 && ( (int) get_post_field( 'post_author', $post_id ) === $uid || current_user_can( 'manage_options' ) );
	}

	/** The owner's reply under a review, or null. */
	public static function reply( int $review_id ): ?WP_Comment {
		$r = get_comments(
			array(
				'parent' => $review_id,
				'type'   => self::REPLY_TYPE,
				'status' => 'approve',
				'number' => 1,
			)
		);
		return $r ? $r[0] : null;
	}

	/** Add, change or remove the owner's reply under a review. Works without JavaScript. */
	public function save_reply(): void {
		$rid  = isset( $_POST['review_id'] ) ? absint( $_POST['review_id'] ) : 0;
		$rev  = $rid ? get_comment( $rid ) : null;
		$pid  = $rev ? (int) $rev->comment_post_ID : 0;
		$back = $pid ? (string) get_permalink( $pid ) : home_url( '/' );
		if ( ! is_user_logged_in() ) {
			self::back( wp_login_url( $back ), 'login' );
		}
		$nonce = isset( $_POST['_ppd_nonce'] ) ? sanitize_key( wp_unslash( $_POST['_ppd_nonce'] ) ) : '';
		if ( ! $rev || ! wp_verify_nonce( $nonce, self::A_REPLY . '_' . $rid ) ) {
			self::back( $back, 'failed', 'reviews' );
		}
		if ( self::REVIEW_TYPE !== $rev->comment_type || '1' !== (string) $rev->comment_approved || ! self::is_listing( $pid ) || ! self::can_reply( $pid ) ) {
			self::back( $back, 'failed', 'reviews' );
		}
		$existing = self::reply( $rid );
		if ( isset( $_POST['ppd_do'] ) && 'delete' === sanitize_key( wp_unslash( $_POST['ppd_do'] ) ) ) {
			if ( $existing ) {
				wp_delete_comment( (int) $existing->comment_ID, true );
			}
			self::back( $back, 'reply_removed', 'review-' . $rid );
		}
		$text = isset( $_POST['ppd_reply'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['ppd_reply'] ) ) ) : '';
		if ( '' === $text ) {
			self::back( $back, 'reply_empty', 'review-' . $rid );
		}
		$text = mb_substr( $text, 0, self::REPLY_MAX );
		if ( $existing ) {
			wp_update_comment(
				array(
					'comment_ID'      => (int) $existing->comment_ID,
					'comment_content' => $text,
				)
			);
		} else {
			$user = wp_get_current_user();
			wp_insert_comment(
				array(
					'comment_post_ID'      => $pid,
					'comment_parent'       => $rid,
					'comment_type'         => self::REPLY_TYPE,
					'comment_content'      => $text,
					'comment_approved'     => 1,
					'user_id'              => (int) $user->ID,
					'comment_author'       => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
					'comment_author_email' => (string) $user->user_email,
				)
			);
			self::reply_email( $rev, $pid );
		}
		self::back( $back, 'replied', 'review-' . $rid );
	}

	/**
	 * The owner's reply under a review, plus Reply / Edit / Remove for the owner and admins.
	 * Returns escaped HTML.
	 */
	public static function reply_html( WP_Comment $review ): string {
		$rid   = (int) $review->comment_ID;
		$pid   = (int) $review->comment_post_ID;
		$reply = self::reply( $rid );
		$out   = '';
		if ( $reply ) {
			$out .= '<div class="ppd-review__reply">'
				/* translators: %s: item title */
				. '<p class="ppd-review__reply-head"><strong>' . esc_html( sprintf( __( 'Reply from %s', 'premiumpress-real-estate' ), $reply->comment_author ) ) . '</strong></p>'
				. '<p class="ppd-review__text">' . nl2br( esc_html( $reply->comment_content ) ) . '</p></div>';
		}
		if ( '1' !== (string) $review->comment_approved || ! self::can_reply( $pid ) ) {
			return $out;
		}
		$uid    = wp_unique_id( 'ppd-rp-' );
		$action = esc_url( admin_url( 'admin-post.php' ) );
		$hidden = '<input type="hidden" name="action" value="' . esc_attr( self::A_REPLY ) . '"><input type="hidden" name="review_id" value="' . esc_attr( (string) $rid ) . '">' . wp_nonce_field( self::A_REPLY . '_' . $rid, '_ppd_nonce', true, false );
		$out   .= '<details class="ppd-disclosure ppd-review__reply-form"><summary>' . ( $reply ? esc_html__( 'Edit your reply', 'premiumpress-real-estate' ) : esc_html__( 'Reply', 'premiumpress-real-estate' ) ) . '</summary>'
			. '<form method="post" action="' . $action . '" class="ppd-form ppd-form--compact">' . $hidden
			. '<p class="ppd-form__field"><label for="' . esc_attr( $uid ) . '">' . esc_html__( 'Your public reply', 'premiumpress-real-estate' ) . '</label>'
			. '<textarea id="' . esc_attr( $uid ) . '" name="ppd_reply" rows="3" required maxlength="' . esc_attr( (string) self::REPLY_MAX ) . '">' . esc_textarea( $reply ? $reply->comment_content : '' ) . '</textarea></p>'
			. '<p class="ppd-form__actions"><button type="submit" class="ppd-button wp-element-button">' . esc_html__( 'Post reply', 'premiumpress-real-estate' ) . '</button>';
		if ( $reply ) {
			$out .= ' <button type="submit" name="ppd_do" value="delete" formnovalidate class="ppd-button ppd-button--ghost">' . esc_html__( 'Remove reply', 'premiumpress-real-estate' ) . '</button>';
		}
		$help = PPRealEstate_Settings::get()['emails']
			? sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Shown under the review with your %s\'s name. The reviewer is told by email.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() )
			: sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Shown under the review with your %s\'s name.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() );
		$out .= '</p><p class="ppd-form__help">' . esc_html( $help ) . '</p></form></details>';
		return $out;
	}

	/** A form's privacy line: the given sentence plus a link to the site's privacy policy, when it has one. */
	public static function privacy_note( string $sentence ): string {
		$link = function_exists( 'get_the_privacy_policy_link' ) ? get_the_privacy_policy_link() : '';
		return esc_html( $sentence ) . ( '' !== $link ? ' ' . $link : '' );
	}

	/** Tell the reviewer the business has answered (new replies only, not edits). */
	private static function reply_email( WP_Comment $review, int $post_id ): void {
		$to = (string) $review->comment_author_email;
		if ( ! PPRealEstate_Settings::get()['emails'] || ! is_email( $to ) || (int) $review->user_id === get_current_user_id() ) {
			return;
		}
		// One email per review, however often a reply is removed and posted again.
		if ( get_comment_meta( (int) $review->comment_ID, '_ppd_reply_mailed', true ) ) {
			return;
		}
		update_comment_meta( (int) $review->comment_ID, '_ppd_reply_mailed', 1 );
		$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
		$site  = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		wp_mail(
			$to,
			/* translators: %s: item title */
			sprintf( __( '%s replied to your review', 'premiumpress-real-estate' ), $title ),
			/* translators: 1: item title, 2: link to the review, 3: site name */
			sprintf( __( "%1\$s has replied to your review.\n\nRead it here: %2\$s\n\n— %3\$s", 'premiumpress-real-estate' ), $title, (string) get_permalink( $post_id ) . '#ppd-review-' . (int) $review->comment_ID, $site ),
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);
	}

	/**
	 * A deleted review takes its reply with it.
	 *
	 * @param int        $id
	 * @param WP_Comment $comment
	 */
	public function delete_replies( $id, $comment ): void {
		if ( ! $comment instanceof WP_Comment || self::REVIEW_TYPE !== $comment->comment_type ) {
			return;
		}
		$replies = get_comments(
			array(
				'parent' => (int) $id,
				'type'   => self::REPLY_TYPE,
				'status' => 'all',
				'fields' => 'ids',
			)
		);
		foreach ( $replies as $reply_id ) {
			wp_delete_comment( (int) $reply_id, true );
		}
	}

	/** The reviews section for a listing page. */
	public static function reviews_html( int $post_id ): string {
		if ( ! self::reviews_on() ) {
			return '';
		}
		$s       = self::stats( $post_id );
		$reviews = get_comments(
			array(
				'post_id' => $post_id,
				'type'    => self::REVIEW_TYPE,
				'status'  => 'approve',
				'number'  => 50,
			)
		);
		return PPRealEstate_Frontend::template(
			'reviews',
			array(
				'post_id' => $post_id,
				'stats'   => $s,
				'reviews' => $reviews,
			)
		);
	}

	/** Stars as text + a visual row. */
	public static function stars( float $rating ): string {
		$full = (int) round( $rating );
		/* translators: %s: rating, e.g. 4.5 */
		$out = '<span class="ppd-stars" role="img" aria-label="' . esc_attr( sprintf( __( 'Rated %s out of 5', 'premiumpress-real-estate' ), number_format_i18n( $rating, 1 ) ) ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$out .= '<span class="ppd-star' . ( $i <= $full ? ' is-on' : '' ) . '" aria-hidden="true">&#9733;</span>';
		}
		return $out . '</span>';
	}

	/* ===== Form router (review / report / contact) ===== */

	public function route(): void {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$back   = $id ? (string) get_permalink( $id ) : home_url( '/' );

		if ( ! $id || 'publish' !== get_post_status( $id ) || PPRealEstate_Post_Types::TYPE !== get_post_type( $id ) ) {
			self::back( home_url( '/' ), 'failed' );
		}
		$nonce = isset( $_POST['_ppd_nonce'] ) ? sanitize_key( wp_unslash( $_POST['_ppd_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action . '_' . $id ) ) {
			self::back( $back, 'failed' );
		}
		$in = wp_unslash( $_POST ); // Cleaned field by field below.
		if ( is_wp_error( PPRealEstate_Antispam::check( $action, $in ) ) ) {
			self::back( $back, 'spam' );
		}

		if ( self::A_REVIEW === $action && self::reviews_on() ) {
			$this->save_review( $id, $in, $back );
		} elseif ( self::A_REPORT === $action ) {
			$this->save_report( $id, $in, $back );
		} elseif ( self::A_CONTACT === $action ) {
			$this->send_contact( $id, $in, $back );
		}
		self::back( $back, 'failed' );
	}

	/** @param array<string, mixed> $in */
	private function save_review( int $id, array $in, string $back ): void {
		if ( ! is_user_logged_in() ) {
			self::back( wp_login_url( $back ), 'login' );
		}
		$user = wp_get_current_user();
		if ( (int) get_post_field( 'post_author', $id ) === (int) $user->ID ) {
			self::back( $back, 'own', 'reviews' );
		}
		if ( self::has_reviewed( $id, (int) $user->ID ) ) {
			self::back( $back, 'twice', 'reviews' );
		}
		$rating = isset( $in['ppd_rating'] ) ? (int) $in['ppd_rating'] : 0;
		$text   = isset( $in['ppd_review'] ) ? sanitize_textarea_field( (string) $in['ppd_review'] ) : '';
		if ( $rating < 1 || $rating > 5 ) {
			self::back( $back, 'rating', 'reviews' );
		}

		$data = array(
			'comment_post_ID'      => $id,
			'comment_content'      => $text,
			'comment_type'         => self::REVIEW_TYPE,
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'comment_author_url'   => '',
			'comment_author_IP'    => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			'comment_agent'        => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 254 ) : '',
			'comment_date'         => current_time( 'mysql' ),
			'comment_date_gmt'     => current_time( 'mysql', true ),
			'comment_parent'       => 0,
			'user_id'              => (int) $user->ID,
		);
		// WordPress's own comment checks: flood limit, duplicates, the disallowed words
		// list, link limits, and spam filters such as Akismet.
		// The "previously approved comment" rule is left out: approval follows the
		// "must be manually approved" setting below, as it always has for reviews.
		$data = (array) apply_filters( 'preprocess_comment', $data ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own comment filter, run as wp_new_comment() does.
		add_filter( 'pre_option_comment_previously_approved', '__return_zero' );
		$allowed = wp_allow_comment( $data, true );
		remove_filter( 'pre_option_comment_previously_approved', '__return_zero' );
		if ( is_wp_error( $allowed ) ) {
			self::back( $back, 'comment_duplicate' === $allowed->get_error_code() ? 'twice' : 'slow', 'reviews' );
		}
		// Follows Settings ▸ Discussion: "Comment must be manually approved".
		$approved = $allowed;
		if ( 1 === (int) $approved && get_option( 'comment_moderation' ) && ! current_user_can( 'moderate_comments' ) ) {
			$approved = 0;
		}
		$data['comment_approved'] = $approved;
		$data['comment_meta']     = array( 'rating' => $rating );
		$cid                      = wp_insert_comment( wp_slash( $data ) );
		if ( ! $cid ) {
			self::back( $back, 'failed', 'reviews' );
		}
		if ( 0 === (int) $approved && '0' === (string) $approved ) {
			wp_notify_moderator( $cid );
		}
		self::sync_rating( $id );
		self::back( $back, 1 === (int) $approved && '1' === (string) $approved ? 'reviewed' : 'review_pending', 'reviews' );
	}

	/** @return array<string, string> */
	public static function report_reasons(): array {
		return array(
			'spam'      => __( 'Spam or a scam', 'premiumpress-real-estate' ),
			'wrong'     => __( 'Wrong or out-of-date information', 'premiumpress-real-estate' ),
			'closed'    => __( 'Closed or no longer available', 'premiumpress-real-estate' ),
			'offensive' => __( 'Offensive or inappropriate', 'premiumpress-real-estate' ),
			'other'     => __( 'Something else', 'premiumpress-real-estate' ),
		);
	}

	/** Who is acting: the user id, or a hash of the IP for guests (never stored raw in keys). */
	private static function who(): string {
		if ( is_user_logged_in() ) {
			return 'u' . get_current_user_id();
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'ip' . md5( $ip . wp_salt( 'nonce' ) );
	}

	/** Allow at most HOURLY_LIMIT of an action per person per hour. */
	private static function over_limit( string $kind ): bool {
		return self::over_key( 'pprealestate_rl_' . $kind . '_' . md5( self::who() ), self::HOURLY_LIMIT );
	}

	/** Count one use of $key this hour; true once $max is reached. */
	private static function over_key( string $key, int $max ): bool {
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return true;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return false;
	}

	/** @param array<string, mixed> $in */
	private function save_report( int $id, array $in, string $back ): void {
		$reasons = self::report_reasons();
		$reason  = isset( $in['ppd_reason'] ) ? sanitize_key( (string) $in['ppd_reason'] ) : '';
		if ( ! isset( $reasons[ $reason ] ) ) {
			self::back( $back, 'failed', 'report' );
		}
		$dupe = 'pprealestate_rep_' . md5( self::who() . '|' . $id );
		if ( get_transient( $dupe ) ) {
			self::back( $back, 'reported', 'report' );
		}
		if ( self::over_limit( 'report' ) ) {
			self::back( $back, 'slow', 'report' );
		}
		$note = isset( $in['ppd_note'] ) ? sanitize_textarea_field( (string) $in['ppd_note'] ) : '';
		$user = wp_get_current_user();
		wp_insert_comment(
			array(
				'comment_post_ID'      => $id,
				'comment_content'      => $reasons[ $reason ] . ( '' !== $note ? "\n\n" . $note : '' ),
				'comment_type'         => self::REPORT_TYPE,
				'comment_approved'     => self::REPORT_TYPE,
				'comment_author'       => $user->exists() ? $user->display_name : __( 'Visitor', 'premiumpress-real-estate' ),
				'comment_author_email' => $user->exists() ? $user->user_email : '',
				'user_id'              => $user->exists() ? (int) $user->ID : 0,
			)
		);
		set_transient( $dupe, 1, DAY_IN_SECONDS );
		if ( PPRealEstate_Settings::get()['emails'] ) {
			wp_mail(
				(string) get_option( 'admin_email' ),
				/* translators: %s: item title */
				sprintf( __( 'Reported: %s', 'premiumpress-real-estate' ), html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ),
				/* translators: 1: reason, 2: note, 3: link to the item, 4: link to the reports screen */
				sprintf( __( "Reason: %1\$s\n\n%2\$s\n\nThe item: %3\$s\nAll reports: %4\$s", 'premiumpress-real-estate' ), $reasons[ $reason ], $note, (string) get_permalink( $id ), admin_url( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE . '&page=' . self::REPORTS_PAGE ) ),
				array( 'Content-Type: text/plain; charset=UTF-8' )
			);
		}
		self::back( $back, 'reported', 'report' );
	}

	/**
	 * Where contact messages for a listing go. Listings run by the site's own team
	 * use the listing's email; a member's listing goes to the member's account email,
	 * so the form can only ever reach a real, signed-up person.
	 */
	public static function contact_email( int $id ): string {
		$author = (int) get_post_field( 'post_author', $id );
		$owner  = $author ? get_userdata( $author ) : false;
		$listed = (string) get_post_meta( $id, 'email', true );
		if ( ( ! $owner || user_can( $owner, 'edit_others_posts' ) ) && is_email( $listed ) ) {
			return $listed;
		}
		$email = $owner ? (string) $owner->user_email : '';
		return is_email( $email ) ? $email : '';
	}

	/** @param array<string, mixed> $in */
	private function send_contact( int $id, array $in, string $back ): void {
		$to = self::contact_email( $id );
		if ( '' === $to || ! PPRealEstate_Profiles::has_section( 'contact' ) ) {
			self::back( $back, 'failed', 'contact' );
		}
		$name    = isset( $in['ppd_name'] ) ? mb_substr( sanitize_text_field( (string) $in['ppd_name'] ), 0, 100 ) : '';
		$from    = isset( $in['ppd_email'] ) ? sanitize_email( (string) $in['ppd_email'] ) : '';
		$message = isset( $in['ppd_message'] ) ? mb_substr( sanitize_textarea_field( (string) $in['ppd_message'] ), 0, 3000 ) : '';
		if ( '' === $name || ! is_email( $from ) || strlen( $message ) < 10 ) {
			self::back( $back, 'contact_missing', 'contact' );
		}
		// A few per visitor, and a few per listing, each hour.
		if ( self::over_limit( 'contact' ) || self::over_key( 'pprealestate_rl_contact_item_' . $id, self::LISTING_LIMIT ) ) {
			self::back( $back, 'slow', 'contact' );
		}
		$site = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$sent = wp_mail(
			$to,
			/* translators: 1: item title, 2: site name */
			sprintf( __( 'New enquiry about "%1$s" on %2$s', 'premiumpress-real-estate' ), html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), $site ),
			/* translators: 1: sender name, 2: sender email, 3: message, 4: link to the item, 5: site name */
			sprintf( __( "%1\$s (%2\$s) sent you a message:\n\n%3\$s\n\nReply to this email to answer them directly.\n\nAbout: %4\$s\n— %5\$s", 'premiumpress-real-estate' ), $name, $from, $message, (string) get_permalink( $id ), $site ),
			array(
				'Content-Type: text/plain; charset=UTF-8',
				'Reply-To: ' . str_replace( array( "\r", "\n", '"' ), '', $name ) . ' <' . $from . '>',
			)
		);
		self::back( $back, $sent ? 'sent' : 'failed', 'contact' );
	}

	/** Message shown on the listing page after a form (?ppd_msg=…). */
	public static function flash(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$code = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		$map  = array(
			'reviewed'        => array( 'success', __( 'Thanks for your review!', 'premiumpress-real-estate' ) ),
			'review_pending'  => array( 'success', __( 'Thanks! Your review will appear once it has been approved.', 'premiumpress-real-estate' ) ),
			'twice'           => array( 'error', __( 'You have already reviewed this.', 'premiumpress-real-estate' ) ),
			'own'             => array( 'error', sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'You can\'t review your own %s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ),
			'rating'          => array( 'error', __( 'Please choose a star rating.', 'premiumpress-real-estate' ) ),
			'replied'         => array( 'success', __( 'Your reply has been posted.', 'premiumpress-real-estate' ) ),
			'reply_removed'   => array( 'success', __( 'Your reply has been removed.', 'premiumpress-real-estate' ) ),
			'reply_empty'     => array( 'error', __( 'Please write a reply.', 'premiumpress-real-estate' ) ),
			'reported'        => array( 'success', __( 'Thanks, we\'ll take a look.', 'premiumpress-real-estate' ) ),
			'sent'            => array( 'success', __( 'Your message has been sent.', 'premiumpress-real-estate' ) ),
			'contact_missing' => array( 'error', __( 'Please add your name, a valid email address and a message.', 'premiumpress-real-estate' ) ),
			'slow'            => array( 'error', __( 'You\'ve done that a few times already. Please try again later.', 'premiumpress-real-estate' ) ),
			'spam'            => array( 'error', __( 'Sorry, that didn\'t go through. Please wait a moment and try again.', 'premiumpress-real-estate' ) ),
			'failed'          => array( 'error', __( 'Something went wrong. Please try again.', 'premiumpress-real-estate' ) ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return '';
		}
		return '<div class="ppd-alert ppd-alert--' . esc_attr( $map[ $code ][0] ) . '" role="' . ( 'error' === $map[ $code ][0] ? 'alert' : 'status' ) . '">' . esc_html( $map[ $code ][1] ) . '</div>';
	}

	private static function back( string $url, string $code, string $anchor = '' ): void {
		$url = add_query_arg( 'ppd_msg', $code, $url );
		wp_safe_redirect( '' !== $anchor ? $url . '#ppd-' . $anchor : $url );
		exit;
	}

	/* ===== Keep the theme's comments out of it ===== */

	private static function is_listing( $post_id ): bool {
		return PPRealEstate_Post_Types::TYPE === get_post_type( (int) $post_id );
	}

	/**
	 * @param bool $open
	 * @param int  $post_id
	 */
	public function close_comments( $open, $post_id ): bool {
		return self::is_listing( $post_id ) ? false : (bool) $open;
	}

	/**
	 * @param int|string $count
	 * @param int        $post_id
	 * @return int|string
	 */
	public function comments_number( $count, $post_id ) {
		return self::is_listing( $post_id ) ? 0 : $count;
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function comment_query( $args ): array {
		if ( ! empty( $args['post_id'] ) && self::is_listing( $args['post_id'] ) ) {
			$args['type__not_in'] = array( self::REVIEW_TYPE, self::REPORT_TYPE, self::REPLY_TYPE );
		}
		return (array) $args;
	}

	/**
	 * @param array<int, WP_Comment> $comments
	 * @param int                    $post_id
	 * @return array<int, WP_Comment>
	 */
	public function comments_array( $comments, $post_id ): array {
		if ( ! self::is_listing( $post_id ) ) {
			return (array) $comments;
		}
		return array_values(
			array_filter(
				(array) $comments,
				static function ( $c ) {
					return ! in_array( $c->comment_type, array( self::REVIEW_TYPE, self::REPORT_TYPE, self::REPLY_TYPE ), true );
				}
			)
		);
	}

	/* ===== Reports screen ===== */

	public static function open_reports(): int {
		return (int) get_comments(
			array(
				'type'   => self::REPORT_TYPE,
				'status' => self::REPORT_TYPE,
				'count'  => true,
			)
		);
	}

	public function reports_menu(): void {
		$n     = self::open_reports();
		$label = __( 'Reports', 'premiumpress-real-estate' ) . ( $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . number_format_i18n( $n ) . '</span></span>' : '' );
		add_submenu_page( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE, __( 'Reports', 'premiumpress-real-estate' ), $label, 'moderate_comments', self::REPORTS_PAGE, array( $this, 'render_reports' ) );
	}

	/** Link that dismisses one report; with $offline it also takes the listing offline. */
	private static function report_url( int $id, bool $offline = false ): string {
		$args = array(
			'action' => 'pprealestate_report_dismiss',
			'id'     => $id,
		);
		if ( $offline ) {
			$args['offline'] = 1;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'pprealestate_report_dismiss_' . $id );
	}

	public function render_reports(): void {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return;
		}
		$reports = get_comments(
			array(
				'type'   => self::REPORT_TYPE,
				'status' => self::REPORT_TYPE,
				'number' => 200,
			)
		);
		$n = count( $reports );
		PPRealEstate_Admin_UI::open( 'reports', __( 'Reports', 'premiumpress-real-estate' ), sprintf( /* translators: %s: plural item name, capitalised, e.g. Listings */ __( '%s visitors have told you about.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many( true ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		if ( 'dismissed' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Report dismissed. The %s stays as it is.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</div>';
		} elseif ( 'offline' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html( sprintf( /* translators: 1: singular item name, e.g. listing, job, 2: plural item name, capitalised, e.g. Listings */ __( 'The %1$s is now offline (saved as a draft) and the report is closed. You can put it back live from %2$s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one(), PPRealEstate_Profiles::many( true ) ) ) . '</div>';
		}
		if ( ! $reports ) {
			echo '<section class="ppd-a-card"><div class="ppd-a-empty ppd-a-empty--big"><span class="ppd-a-empty-ic">';
			PPRealEstate_Admin_UI::e_icon( 'checkc', 22 );
			echo '</span><strong>' . esc_html__( 'All clear', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html( sprintf( /* translators: %s: one item with its article, e.g. a listing, an ad */ __( 'No visitor has reported anything. When someone uses "Report this" on %s, it shows up here and you get an email.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::a_one() ) ) . '</span></div></section>';
			PPRealEstate_Admin_UI::close();
			return;
		}
		/* translators: %d: number of open reports */
		echo '<p class="ppd-rp-lead">' . esc_html( sprintf( _n( '%d report to look at.', '%d reports to look at.', $n, 'premiumpress-real-estate' ), $n ) ) . ' ' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Check the %s, then either take it offline or dismiss the report if nothing needs changing.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</p>';

		$tones   = array(
			'spam'      => 'red',
			'offensive' => 'red',
			'wrong'     => 'orange',
			'closed'    => 'grey',
			'other'     => 'blue',
		);
		$reasons = self::report_reasons();
		echo '<section class="ppd-a-card ppd-rp-list">';
		foreach ( $reports as $r ) {
			$pid    = (int) $r->comment_post_ID;
			$parts  = preg_split( "/\r?\n\r?\n/", trim( (string) $r->comment_content ), 2 );
			$label  = (string) ( $parts[0] ?? '' );
			$note   = trim( (string) ( $parts[1] ?? '' ) );
			$reason = (string) array_search( $label, $reasons, true );
			$img    = PPRealEstate_Listing::primary_image_id( $pid );
			$live   = 'publish' === get_post_status( $pid );
			echo '<article class="ppd-rp">';
			echo '<a class="ppd-rp-thumb" href="' . esc_url( PPRealEstate_Admin_Editor::url( $pid ) ) . '">';
			if ( $img ) {
				echo wp_get_attachment_image( $img, 'thumbnail', false, array( 'alt' => '' ) );
			} else {
				echo '<span>' . esc_html( PPRealEstate_Admin_UI::initials( get_the_title( $pid ) ) ) . '</span>';
			}
			echo '</a><div class="ppd-rp-main"><div class="ppd-rp-head"><a class="ppd-rp-title" href="' . esc_url( PPRealEstate_Admin_Editor::url( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>';
			echo PPRealEstate_Admin_UI::pill( '' !== $label ? $label : __( 'Reported', 'premiumpress-real-estate' ), $tones[ $reason ] ?? 'blue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pill().
			if ( ! $live ) {
				echo PPRealEstate_Admin_UI::pill( __( 'Offline', 'premiumpress-real-estate' ), 'grey' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pill().
			}
			echo '</div>';
			if ( '' !== $note ) {
				echo '<blockquote class="ppd-rp-note">' . nl2br( esc_html( $note ) ) . '</blockquote>';
			} else {
				echo '<p class="ppd-rp-none">' . esc_html__( 'No extra details were given.', 'premiumpress-real-estate' ) . '</p>';
			}
			/* translators: 1: who sent it, 2: how long ago */
			echo '<p class="ppd-rp-meta">' . esc_html( sprintf( __( 'Sent by %1$s, %2$s ago', 'premiumpress-real-estate' ), $r->comment_author, human_time_diff( (int) strtotime( $r->comment_date_gmt . ' UTC' ) ) ) ) . '</p></div>';
			echo '<div class="ppd-rp-actions">';
			if ( $live ) {
				echo '<a class="ppd-a-btn" href="' . esc_url( (string) get_permalink( $pid ) ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'View %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</a>';
			}
			echo '<a class="ppd-a-btn" href="' . esc_url( PPRealEstate_Admin_Editor::url( $pid ) ) . '">' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Edit %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</a>';
			if ( $live && current_user_can( 'edit_post', $pid ) ) {
				echo '<a class="ppd-a-btn ppd-a-btn--danger" href="' . esc_url( self::report_url( (int) $r->comment_ID, true ) ) . '" data-ppd-confirm="' . esc_attr( sprintf( /* translators: %s: listing title */ __( 'Take "%s" offline? It is saved as a draft, so you can put it back later.', 'premiumpress-real-estate' ), get_the_title( $pid ) ) ) . '">' . esc_html__( 'Take offline', 'premiumpress-real-estate' ) . '</a>';
			}
			echo '<a class="ppd-a-btn ppd-a-btn--primary" href="' . esc_url( self::report_url( (int) $r->comment_ID ) ) . '">' . esc_html__( 'Dismiss', 'premiumpress-real-estate' ) . '</a>';
			echo '</div></article>';
		}
		echo '</section>';
		PPRealEstate_Admin_UI::close();
	}

	public function dismiss_report(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'pprealestate_report_dismiss_' . $id );
		$c = get_comment( $id );
		if ( ! current_user_can( 'moderate_comments' ) || ! $c || self::REPORT_TYPE !== $c->comment_type ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$msg = 'dismissed';
		if ( ! empty( $_GET['offline'] ) ) {
			$pid = (int) $c->comment_post_ID;
			if ( ! current_user_can( 'edit_post', $pid ) || PPRealEstate_Post_Types::TYPE !== get_post_type( $pid ) ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
			}
			wp_update_post(
				array(
					'ID'          => $pid,
					'post_status' => 'draft',
				)
			);
			$msg = 'offline';
		}
		wp_delete_comment( $id, true );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE . '&page=' . self::REPORTS_PAGE . '&ppd_msg=' . $msg ) );
		exit;
	}
}
