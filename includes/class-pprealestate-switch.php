<?php
/**
 * Switch from another directory plugin: copy the listings Directorist, GeoDirectory
 * or Business Directory Plugin left in this site's database into this plugin.
 *
 * The other plugin can be active or switched off; its data is read straight from
 * the database. Nothing of it is changed or deleted: its photos are copied into the
 * new listings, never moved. Each listing is copied once, so the import can be run again to pick up
 * listings added since. It runs in small batches so big directories don't time out.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Switch {

	const ACTION = 'pprealestate_switch';
	const BATCH  = 20;

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'fallback' ) );
	}

	/**
	 * This plugin's sources (switch-data.php): key => [name, post_type, reader].
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function data(): array {
		static $data = null;
		if ( null === $data ) {
			$file = PPREALESTATE_DIR . 'includes/switch-data.php';
			$data = file_exists( $file ) ? (array) require $file : array();
		}
		return $data;
	}

	/** @return array<string, string> source => name */
	public static function names(): array {
		$out = array();
		foreach ( (array) ( self::data()['sources'] ?? array() ) as $key => $src ) {
			$out[ (string) $key ] = (string) $src['name'];
		}
		return $out;
	}

	private static function post_type( string $source ): string {
		$type = self::data()['sources'][ $source ]['post_type'] ?? '';
		return is_array( $type ) ? (string) reset( $type ) : (string) $type;
	}

	/** Statuses a source listing can have and still be copied (other plugins add their own). */
	const STATUSES = array( 'publish', 'pending', 'draft', 'private', 'future', 'expired', 'gd-closed', 'rtcl-expired', 'archive', 'hidden' );

	/**
	 * The SQL that picks a source's listings (alias p): its post type(s), copyable statuses,
	 * and, when several plugins share a post type, the meta key only its own listings carry.
	 */
	private static function source_where( string $source ): string {
		global $wpdb;
		$src   = (array) ( self::data()['sources'][ $source ] ?? array() );
		$types = array_values( array_filter( array_map( 'strval', (array) ( $src['post_type'] ?? array() ) ) ) );
		if ( ! $types ) {
			return '1=0';
		}
		$in  = static function ( array $v ) use ( $wpdb ): string {
			return implode( ',', array_map( static function ( $x ) use ( $wpdb ) { return $wpdb->prepare( '%s', $x ); }, $v ) );
		};
		$sql = 'p.post_type IN (' . $in( $types ) . ') AND p.post_status IN (' . $in( self::STATUSES ) . ')';
		// One meta key, or a list: a listing counts when it has any of them.
		$marks = array_values( array_filter( array_map( 'strval', (array) ( $src['has_meta'] ?? array() ) ) ) );
		if ( $marks ) {
			$sql .= " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} hm WHERE hm.post_id = p.ID AND hm.meta_key IN (" . $in( $marks ) . ') )';
		}
		return $sql;
	}

	/** Source listings that could not be copied, per source, so a run never retries them forever. */
	const FAILED_OPTION = 'pprealestate_switch_failed';

	/** @return array<int, int> */
	private static function failed( string $source ): array {
		$all = get_option( self::FAILED_OPTION, array() );
		return is_array( $all ) && isset( $all[ $source ] ) ? array_map( 'intval', (array) $all[ $source ] ) : array();
	}

	private static function mark_failed( string $source, int $sid ): void {
		$all = get_option( self::FAILED_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$all[ $source ] = array_values( array_unique( array_merge( self::failed( $source ), array( $sid ) ) ) );
		update_option( self::FAILED_OPTION, $all, false );
	}

	/**
	 * Listing ids of a source that haven't been copied yet (leaving out ones that failed before).
	 *
	 * @return array<int, int>
	 */
	private static function pending_ids( string $source, int $limit ): array {
		global $wpdb;
		if ( '' === self::post_type( $source ) ) {
			return array();
		}
		$failed = self::failed( $source );
		$where  = self::source_where( $source );
		// Reads another plugin's rows, which WP_Query can't see while that plugin is switched off.
		// $where is made only of values escaped with prepare() in source_where().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				WHERE {$where}
				AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.meta_key = %s AND m.meta_value = CONCAT( %s, p.ID ) )
				ORDER BY p.ID ASC LIMIT %d",
				PPRealEstate_Porting::SOURCE_META,
				$source . ':',
				$limit + count( $failed )
			)
		);
		// phpcs:enable
		return array_slice( array_values( array_diff( array_map( 'intval', (array) $ids ), $failed ) ), 0, $limit );
	}

	/** @return array{total:int, left:int, failed:int} */
	public static function counts( string $source ): array {
		global $wpdb;
		$where = self::source_where( $source );
		// Counts another plugin's rows for the import screen. $where is made only of values
		// escaped with prepare() in source_where().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$where} AND p.ID > %d", 0 ) );
		// Same rule as pending_ids(): not copied yet, whatever has happened to earlier copies.
		$waiting = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				WHERE {$where}
				AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.meta_key = %s AND m.meta_value = CONCAT( %s, p.ID ) )",
				PPRealEstate_Porting::SOURCE_META,
				$source . ':'
			)
		);
		// phpcs:enable
		$failed = count( self::failed( $source ) );
		return array(
			'total'  => $total,
			'left'   => max( 0, $waiting - $failed ),
			'failed' => $failed,
		);
	}

	/**
	 * Copy the next batch. Returns what is left.
	 *
	 * @return array{left:int, copied:int, failed:int, busy:bool}
	 */
	public static function run( string $source ): array {
		$lock = 'pprealestate_switch_lock_' . $source;
		if ( get_transient( $lock ) ) {
			// Another tab is copying this source right now: don't copy the same listings twice.
			return array(
				'left'   => self::counts( $source )['left'],
				'copied' => 0,
				'failed' => 0,
				'busy'   => true,
			);
		}
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
		$copied = 0;
		$failed = 0;
		try {
			foreach ( self::pending_ids( $source, self::BATCH ) as $sid ) {
				$data = self::read( $source, $sid );
				if ( ! $data ) {
					$data = array( 'status' => 'draft' );
				}
				if ( '' === trim( (string) ( $data['title'] ?? '' ) ) ) {
					$data['title'] = __( '(no title)', 'premiumpress-real-estate' );
				}
				$data['source'] = $source . ':' . $sid;
				$new = PPRealEstate_Porting::write_listing( $data );
				if ( $new ) {
					// A plugin's own last step for a copied item (e.g. keep a filled job filled).
					$after = self::data()['sources'][ $source ]['after'] ?? null;
					if ( is_callable( $after ) ) {
						call_user_func( $after, (int) $new, $data );
					}
					++$copied;
				} else {
					self::mark_failed( $source, $sid );
					++$failed;
				}
			}
		} finally {
			delete_transient( $lock );
		}
		return array(
			'left'   => self::counts( $source )['left'],
			'copied' => $copied,
			'failed' => $failed,
			'busy'   => false,
		);
	}

	/**
	 * One source listing → the writer's data.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function read( string $source, int $sid ): ?array {
		$post = get_post( $sid );
		if ( ! $post ) {
			return null;
		}
		$status = in_array( $post->post_status, array( 'publish', 'pending', 'draft', 'private', 'future' ), true ) ? $post->post_status : 'draft';
		$d      = array(
			'title'    => html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'content'  => (string) $post->post_content,
			'excerpt'  => (string) $post->post_excerpt,
			'status'   => $status,
			'author'   => (int) $post->post_author,
			'date'     => (string) $post->post_date,
			'date_gmt' => (string) $post->post_date_gmt,
			'slug'     => (string) $post->post_name,
			'meta'     => array(),
			// Never expires unless the other plugin set a date; this site's own
			// listing duration is not applied to copied listings.
			'expires'  => 0,
			// Photos attached to the other plugin's listing are copied, not moved, so its listing keeps them.
			'copy_images' => true,
		);
		$reader = self::data()['sources'][ $source ]['reader'] ?? null;
		return is_callable( $reader ) ? call_user_func( $reader, $sid, $post, $d ) : null;
	}









	/* ===== Shared ===== */

	/** Does one of the other plugin's tables exist? (Older or partial installs may lack some.) */
	public static function table_exists( string $table ): bool {
		global $wpdb;
		static $seen = array();
		if ( ! isset( $seen[ $table ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off check for another plugin's table.
			$seen[ $table ] = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		return $seen[ $table ];
	}

	/**
	 * A listing's terms as name paths, read from the database so it works while the
	 * other plugin (and so its taxonomy) is switched off.
	 *
	 * @return array<int, array<int, string>>
	 */
	public static function term_paths( int $sid, string $tax ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the taxonomy may not be registered while its plugin is off.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.parent, t.name FROM {$wpdb->term_relationships} r
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id
				JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				WHERE r.object_id = %d AND tt.taxonomy = %s",
				$sid,
				$tax
			)
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$names  = array( html_entity_decode( (string) $r->name, ENT_QUOTES, 'UTF-8' ) );
			$parent = (int) $r->parent;
			$guard  = 0;
			while ( $parent && $guard++ < 10 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
				$p = $wpdb->get_row( $wpdb->prepare( "SELECT tt.parent, t.name FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.term_id = %d AND tt.taxonomy = %s", $parent, $tax ) );
				if ( ! $p ) {
					break;
				}
				array_unshift( $names, html_entity_decode( (string) $p->name, ENT_QUOTES, 'UTF-8' ) );
				$parent = (int) $p->parent;
			}
			$out[] = $names;
		}
		return $out;
	}

	/**
	 * Top-level comments on the source listing that carry a 1–5 rating.
	 *
	 * @param callable(WP_Comment):float $rating
	 * @return array<int, array<string, mixed>>
	 */
	public static function comment_reviews( int $sid, string $source, callable $rating ): array {
		$out = array();
		foreach ( get_comments( array( 'post_id' => $sid, 'status' => 'all', 'parent' => 0 ) ) as $c ) {
			if ( ! $c instanceof WP_Comment || in_array( $c->comment_approved, array( 'spam', 'trash' ), true ) ) {
				continue;
			}
			$r = $rating( $c );
			if ( $r < 1 ) {
				continue;
			}
			$out[] = array(
				'source'   => $source . ':' . (int) $c->comment_ID,
				'rating'   => min( 5, $r ),
				'content'  => (string) $c->comment_content,
				'author'   => (string) $c->comment_author,
				'email'    => (string) $c->comment_author_email,
				'user_id'  => (int) $c->user_id,
				'date'     => (string) $c->comment_date,
				'date_gmt' => (string) $c->comment_date_gmt,
				'approved' => '1' === (string) $c->comment_approved,
			);
		}
		return $out;
	}

	/* ===== Screen and handlers ===== */

	/** The "Switch from another plugin" block on the Import / Export screen. Only shows sources that have listings. */
	public static function render_section(): void {
		$rows = array();
		foreach ( self::names() as $key => $name ) {
			$c = self::counts( $key );
			if ( $c['total'] > 0 ) {
				$rows[ $key ] = $c + array( 'name' => $name );
			}
		}
		if ( ! $rows ) {
			return;
		}
		echo '<section class="ppd-a-card ppd-a-pad ppd-port-switch"><h2 class="ppd-a-h2">' . esc_html( (string) ( self::data()['title'] ?? '' ) ) . '</h2>';
		echo '<p>' . esc_html( (string) ( self::data()['intro'] ?? '' ) ) . '</p>';
		echo '<table class="widefat striped ppd-switch"><tbody>';
		foreach ( $rows as $key => $c ) {
			echo '<tr><th scope="row">' . esc_html( $c['name'] ) . '</th><td>';
			/* translators: 1: number found, 2: item name, lowercase (singular or plural to match) */
			echo esc_html( sprintf( _n( '%1$d %2$s found', '%1$d %2$s found', $c['total'], 'premiumpress-real-estate' ), $c['total'], ( 1 === $c['total'] ? PPRealEstate_Profiles::one() : PPRealEstate_Profiles::many() ) ) ) . ', ';
			/* translators: %d: number of listings still to copy */
			echo esc_html( sprintf( _n( '%d still to copy', '%d still to copy', $c['left'], 'premiumpress-real-estate' ), $c['left'] ) );
			if ( $c['failed'] ) {
				/* translators: 1: number skipped, 2: item name, lowercase (singular or plural to match) */
				echo '<br><span class="description">' . esc_html( sprintf( _n( '%1$d %2$s could not be copied and was skipped.', '%1$d %2$s could not be copied and were skipped.', $c['failed'], 'premiumpress-real-estate' ), $c['failed'], ( 1 === $c['failed'] ? PPRealEstate_Profiles::one() : PPRealEstate_Profiles::many() ) ) ) . '</span>';
			}
			echo '</td><td>';
			if ( $c['left'] > 0 ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="source" value="' . esc_attr( $key ) . '">';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="ppd-a-btn ppd-a-btn--primary" data-ppd-run="' . esc_attr( self::ACTION ) . '" data-source="' . esc_attr( $key ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '">';
				/* translators: %s: plugin name */
				echo esc_html( sprintf( __( 'Copy from %s', 'premiumpress-real-estate' ), $c['name'] ) ) . '</button> <span class="ppd-run-status" role="status"></span></form>';
			} else {
				echo esc_html__( 'All copied.', 'premiumpress-real-estate' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	private static function source_from_request(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the caller.
		$s = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		return isset( self::names()[ $s ] ) ? $s : '';
	}

	public function ajax(): void {
		check_ajax_referer( self::ACTION );
		$source = self::source_from_request();
		if ( ! current_user_can( 'manage_options' ) || '' === $source ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( self::run( $source ) );
	}

	public function fallback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$source = self::source_from_request();
		if ( '' !== $source ) {
			self::run( $source );
		}
		wp_safe_redirect( PPRealEstate_Porting::url() );
		exit;
	}
}
