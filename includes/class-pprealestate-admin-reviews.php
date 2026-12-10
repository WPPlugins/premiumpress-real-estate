<?php
/**
 * Reviews (the theme's Comments screen): every review in one table, with tabs,
 * search, approve / spam / trash, bulk actions and an edit view. Reviews stay
 * WordPress comments of type `review` with a `rating`, as in the theme.
 *
 * Also: Members, a read-only list of the site's members (editing a member's
 * account is WordPress's own profile screen).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Admin_Reviews {

	const PAGE    = 'pprealestate-reviews';
	const MEMBERS = 'pprealestate-members';
	const A_ONE   = 'pprealestate_review_one';
	const A_BULK  = 'pprealestate_review_bulk';
	const A_EDIT  = 'pprealestate_review_edit';
	const PER     = 20;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 8 );
		add_action( 'admin_post_' . self::A_ONE, array( $this, 'handle_one' ) );
		add_action( 'admin_post_' . self::A_BULK, array( $this, 'handle_bulk' ) );
		add_action( 'admin_post_' . self::A_EDIT, array( $this, 'handle_edit' ) );
		add_action( 'load-edit-comments.php', array( $this, 'redirect_core' ) );
	}

	/** The profile picture, or the person's initials when the site shows no pictures. */
	private static function avatar( string $img, string $name ): string {
		return '' !== $img
			? '<span class="ppd-a-avimg">' . wp_kses_post( $img ) . '</span>'
			: '<span class="ppd-a-av">' . esc_html( PPRealEstate_Admin_UI::initials( $name ) ) . '</span>';
	}

	public static function url( array $args = array() ): string {
		return PPRealEstate_Admin_UI::url( self::PAGE, $args );
	}

	public function menu(): void {
		if ( PPRealEstate_Engage::reviews_on() ) {
			add_submenu_page( PPRealEstate_Admin_UI::parent(), __( 'Reviews', 'premiumpress-real-estate' ), __( 'Reviews', 'premiumpress-real-estate' ), 'moderate_comments', self::PAGE, array( $this, 'render' ), 5 );
		}
		add_submenu_page( PPRealEstate_Admin_UI::parent(), __( 'Members', 'premiumpress-real-estate' ), '', 'list_users', self::MEMBERS, array( $this, 'render_members' ) );
		add_action(
			'admin_head',
			static function () {
				remove_submenu_page( PPRealEstate_Admin_UI::parent(), self::MEMBERS );
			}
		);
	}

	/** WordPress's Comments screen filtered to reviews opens ours instead. */
	public function redirect_core(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only choosing which screen to show.
		if ( isset( $_GET['ppd_classic'] ) || ! isset( $_GET['comment_type'] ) || PPRealEstate_Engage::REVIEW_TYPE !== sanitize_key( wp_unslash( $_GET['comment_type'] ) ) ) {
			return;
		}
		$status = isset( $_GET['comment_status'] ) && 'moderated' === $_GET['comment_status'] ? 'hold' : '';
		// phpcs:enable
		wp_safe_redirect( self::url( '' !== $status ? array( 'status' => $status ) : array() ) );
		exit;
	}

	/** Edit link for one review. */
	public static function edit_url( int $id ): string {
		return self::url( array( 'edit' => $id ) );
	}

	public static function one_url( int $id, string $do ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::A_ONE,
					'id'     => $id,
					'do'     => $do,
				),
				admin_url( 'admin-post.php' )
			),
			self::A_ONE . '_' . $do . '_' . $id
		);
	}

	/** @return array<string, string> */
	private static function actions(): array {
		return array(
			'approve'   => __( 'Approve', 'premiumpress-real-estate' ),
			'unapprove' => __( 'Unapprove', 'premiumpress-real-estate' ),
			'spam'      => __( 'Mark as spam', 'premiumpress-real-estate' ),
			'trash'     => __( 'Move to trash', 'premiumpress-real-estate' ),
			'restore'   => __( 'Restore', 'premiumpress-real-estate' ),
			'delete'    => __( 'Delete permanently', 'premiumpress-real-estate' ),
		);
	}

	private static function apply( int $id, string $do ): bool {
		$c = get_comment( $id );
		if ( ! $c || PPRealEstate_Engage::REVIEW_TYPE !== $c->comment_type || ! current_user_can( 'moderate_comments' ) || ! current_user_can( 'edit_comment', $id ) ) {
			return false;
		}
		switch ( $do ) {
			case 'approve':
				$ok = (bool) wp_set_comment_status( $id, 'approve' );
				break;
			case 'unapprove':
				$ok = (bool) wp_set_comment_status( $id, 'hold' );
				break;
			case 'spam':
				$ok = (bool) wp_spam_comment( $id );
				break;
			case 'trash':
				$ok = (bool) wp_trash_comment( $id );
				break;
			case 'restore':
				$ok = 'spam' === $c->comment_approved ? (bool) wp_unspam_comment( $id ) : (bool) wp_untrash_comment( $id );
				break;
			case 'delete':
				$ok = in_array( (string) $c->comment_approved, array( 'trash', 'spam' ), true ) && (bool) wp_delete_comment( $id, true );
				break;
			default:
				$ok = false;
		}
		if ( $ok ) {
			PPRealEstate_Engage::sync_rating( (int) $c->comment_post_ID );
		}
		return $ok;
	}

	private static function back( int $n, string $did ): void {
		$ref  = wp_get_referer();
		$base = $ref && false !== strpos( $ref, 'page=' . self::PAGE ) ? remove_query_arg( array( 'edit', 'ppd_done', 'ppd_did' ), $ref ) : self::url();
		wp_safe_redirect(
			add_query_arg(
				array(
					'ppd_done' => $n,
					'ppd_did'  => $did,
				),
				$base
			)
		);
		exit;
	}

	public function handle_one(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( self::A_ONE . '_' . $do . '_' . $id );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		self::back( isset( self::actions()[ $do ] ) && self::apply( $id, $do ) ? 1 : 0, $do );
	}

	public function handle_bulk(): void {
		check_admin_referer( self::A_BULK );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_unique( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) : array();
		$n   = 0;
		if ( isset( self::actions()[ $do ] ) ) {
			foreach ( array_slice( $ids, 0, 200 ) as $id ) {
				$n += self::apply( (int) $id, $do ) ? 1 : 0;
			}
		}
		self::back( $n, $do );
	}

	public function handle_edit(): void {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( self::A_EDIT . '_' . $id );
		$c = get_comment( $id );
		if ( ! $c || PPRealEstate_Engage::REVIEW_TYPE !== $c->comment_type || ! current_user_can( 'moderate_comments' ) || ! current_user_can( 'edit_comment', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$text   = isset( $_POST['ppd_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ppd_text'] ) ) : '';
		$name   = isset( $_POST['ppd_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ppd_name'] ) ) : '';
		$rating = isset( $_POST['ppd_rating'] ) ? absint( $_POST['ppd_rating'] ) : 0;
		$status = isset( $_POST['ppd_status'] ) ? sanitize_key( wp_unslash( $_POST['ppd_status'] ) ) : '';
		wp_update_comment(
			array(
				'comment_ID'      => $id,
				'comment_content' => '' !== $text ? $text : (string) $c->comment_content,
				'comment_author'  => '' !== $name ? $name : (string) $c->comment_author,
			)
		);
		if ( $rating >= 1 && $rating <= 5 ) {
			update_comment_meta( $id, 'rating', $rating );
		}
		if ( in_array( $status, array( 'approve', 'hold' ), true ) ) {
			wp_set_comment_status( $id, $status );
		}
		PPRealEstate_Engage::sync_rating( (int) $c->comment_post_ID );
		wp_safe_redirect( self::url( array( 'edit' => $id, 'ppd_msg' => 'saved' ) ) );
		exit;
	}

	/* ===== Screen ===== */

	public function render(): void {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
		$edit   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$sort   = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'new';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$done   = isset( $_GET['ppd_done'] ) ? absint( $_GET['ppd_done'] ) : -1;
		$did    = isset( $_GET['ppd_did'] ) ? sanitize_key( wp_unslash( $_GET['ppd_did'] ) ) : '';
		$msg    = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		// phpcs:enable
		if ( $edit ) {
			self::render_edit( $edit, 'saved' === $msg );
			return;
		}
		$type  = PPRealEstate_Engage::REVIEW_TYPE;
		$count = static function ( string $st ) use ( $type ): int {
			return (int) get_comments(
				array(
					'type'   => $type,
					'status' => $st,
					'count'  => true,
				)
			);
		};
		$tabs = array(
			'all'     => array( __( 'All', 'premiumpress-real-estate' ), $count( 'all' ) ),
			'hold'    => array( __( 'Pending', 'premiumpress-real-estate' ), $count( 'hold' ) ),
			'approve' => array( __( 'Approved', 'premiumpress-real-estate' ), $count( 'approve' ) ),
			'spam'    => array( __( 'Spam', 'premiumpress-real-estate' ), $count( 'spam' ) ),
			'trash'   => array( __( 'Trash', 'premiumpress-real-estate' ), $count( 'trash' ) ),
		);
		if ( ! isset( $tabs[ $status ] ) ) {
			$status = 'all';
		}
		$args = array(
			'type'    => $type,
			'status'  => $status,
			'search'  => $search,
			'number'  => self::PER,
			'offset'  => ( $paged - 1 ) * self::PER,
			'orderby' => 'comment_date_gmt',
			'order'   => 'old' === $sort ? 'ASC' : 'DESC',
		);
		if ( 'high' === $sort || 'low' === $sort ) {
			$args['meta_key'] = 'rating'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sort chosen by the admin.
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'high' === $sort ? 'DESC' : 'ASC';
		}
		$list  = get_comments( $args );
		$total = (int) get_comments( array_merge( $args, array( 'count' => true, 'number' => 0, 'offset' => 0 ) ) );

		PPRealEstate_Admin_UI::open( 'reviews', __( 'Reviews', 'premiumpress-real-estate' ), sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Reviews left across your %s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) );
		if ( $done >= 0 && isset( self::actions()[ $did ] ) ) {
			/* translators: 1: number, 2: action, e.g. Approve */
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html( sprintf( _n( '%1$s review: %2$s.', '%1$s reviews: %2$s.', $done, 'premiumpress-real-estate' ), number_format_i18n( $done ), self::actions()[ $did ] ) ) . '</div>';
		}
		echo '<section class="ppd-a-card"><nav class="ppd-a-tabs ppd-a-tabs--card">';
		foreach ( $tabs as $k => $t ) {
			echo '<a class="ppd-a-tab' . ( $k === $status ? ' is-active' : '' ) . '" href="' . esc_url( self::url( 'all' === $k ? array() : array( 'status' => $k ) ) ) . '">' . esc_html( $t[0] ) . ' <span class="ppd-a-tabcount">' . esc_html( number_format_i18n( $t[1] ) ) . '</span></a>';
		}
		echo '<a class="ppd-a-tab" href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Engage::REPORTS_PAGE ) ) . '">' . esc_html__( 'Reports', 'premiumpress-real-estate' ) . ' <span class="ppd-a-tabcount">' . esc_html( number_format_i18n( PPRealEstate_Engage::open_reports() ) ) . '</span></a></nav>';

		echo '<form class="ppd-a-filters" method="get" action="' . esc_url( admin_url( 'edit.php' ) ) . '"><input type="hidden" name="post_type" value="' . esc_attr( PPRealEstate_Post_Types::TYPE ) . '"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		if ( 'all' !== $status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		}
		echo '<label class="ppd-a-field ppd-a-field--search ppd-a-field--grow"><span class="screen-reader-text">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</span>';
		PPRealEstate_Admin_UI::e_icon( 'search', 16 );
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search reviews…', 'premiumpress-real-estate' ) . '"></label><label class="ppd-a-field"><span class="screen-reader-text">' . esc_html__( 'Sort', 'premiumpress-real-estate' ) . '</span><select name="sort" onchange="this.form.submit()">';
		foreach ( array(
			'new'  => __( 'Newest first', 'premiumpress-real-estate' ),
			'old'  => __( 'Oldest first', 'premiumpress-real-estate' ),
			'high' => __( 'Highest rated', 'premiumpress-real-estate' ),
			'low'  => __( 'Lowest rated', 'premiumpress-real-estate' ),
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $sort, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label><button type="submit" class="ppd-a-btn">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</button></form>';

		if ( ! $list ) {
			echo '<div class="ppd-a-empty ppd-a-empty--big"><span class="ppd-a-empty-ic">';
			PPRealEstate_Admin_UI::e_icon( 'star', 22 );
			echo '</span><strong>' . esc_html__( 'No reviews here', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Reviews appear here as visitors leave them on your %s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</span></div></section>';
			PPRealEstate_Admin_UI::close();
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ppd-bulk><input type="hidden" name="action" value="' . esc_attr( self::A_BULK ) . '">';
		wp_nonce_field( self::A_BULK );
		echo '<div class="ppd-a-bulkbar" data-ppd-bulkbar hidden><span data-ppd-bulkcount></span><select name="do" aria-label="' . esc_attr__( 'Bulk action', 'premiumpress-real-estate' ) . '"><option value="">' . esc_html__( 'Choose an action', 'premiumpress-real-estate' ) . '</option>';
		foreach ( 'trash' === $status || 'spam' === $status ? array( 'restore', 'delete' ) : array( 'approve', 'unapprove', 'spam', 'trash' ) as $k ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( self::actions()[ $k ] ) . '</option>';
		}
		echo '</select><button type="submit" class="ppd-a-btn">' . esc_html__( 'Apply', 'premiumpress-real-estate' ) . '</button></div>';
		echo '<div class="ppd-a-tablewrap"><table class="ppd-a-table"><thead><tr><th class="ppd-a-check"><input type="checkbox" data-ppd-checkall aria-label="' . esc_attr__( 'Select all', 'premiumpress-real-estate' ) . '"></th><th>' . esc_html__( 'Author', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Review', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'In response to', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Status', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Date', 'premiumpress-real-estate' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'premiumpress-real-estate' ) . '</span></th></tr></thead><tbody>';
		$pills = array(
			'1'     => array( __( 'Approved', 'premiumpress-real-estate' ), 'green' ),
			'0'     => array( __( 'Pending', 'premiumpress-real-estate' ), 'orange' ),
			'spam'  => array( __( 'Spam', 'premiumpress-real-estate' ), 'red' ),
			'trash' => array( __( 'Trash', 'premiumpress-real-estate' ), 'grey' ),
		);
		foreach ( $list as $c ) {
			$id     = (int) $c->comment_ID;
			$rating = (int) get_comment_meta( $id, 'rating', true );
			$state  = (string) $c->comment_approved;
			$pill   = isset( $pills[ $state ] ) ? $pills[ $state ] : array( $state, 'grey' );
			$pid    = (int) $c->comment_post_ID;
			echo '<tr><td class="ppd-a-check"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr__( 'Select', 'premiumpress-real-estate' ) . '"></td>';
			echo '<td><div class="ppd-a-who">' . wp_kses_post( self::avatar( (string) get_avatar( $c, 36, 'mystery', '' ), (string) $c->comment_author ) ) . '<span><a class="ppd-a-itemname" href="' . esc_url( self::edit_url( $id ) ) . '">' . esc_html( '' !== $c->comment_author ? (string) $c->comment_author : __( 'Anonymous', 'premiumpress-real-estate' ) ) . '</a><small>' . esc_html( (string) $c->comment_author_email ) . '</small></span></div></td>';
			/* translators: %d: rating 1 to 5 */
			echo '<td class="ppd-a-revcell"><span class="ppd-a-revbadge">' . esc_html( sprintf( __( 'Review ★%d', 'premiumpress-real-estate' ), max( 0, min( 5, $rating ) ) ) ) . '</span><span class="ppd-a-revtext">' . esc_html( wp_trim_words( (string) $c->comment_content, 18 ) ) . '</span></td>';
			echo '<td><a href="' . esc_url( PPRealEstate_Admin_Editor::url( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a></td>';
			echo '<td>' . wp_kses_post( PPRealEstate_Admin_UI::pill( $pill[0], $pill[1] ) ) . '</td><td class="ppd-a-nowrap">' . esc_html( mysql2date( 'j M Y', $c->comment_date ) ) . '</td>';
			echo '<td><details class="ppd-a-menu"><summary aria-label="' . esc_attr__( 'More actions', 'premiumpress-real-estate' ) . '">';
			PPRealEstate_Admin_UI::e_icon( 'dots', 18 );
			echo '</summary><div class="ppd-a-menu-pop">';
			if ( in_array( $state, array( 'trash', 'spam' ), true ) ) {
				echo '<a href="' . esc_url( self::one_url( $id, 'restore' ) ) . '">' . esc_html__( 'Restore', 'premiumpress-real-estate' ) . '</a><a class="is-danger" href="' . esc_url( self::one_url( $id, 'delete' ) ) . '">' . esc_html__( 'Delete permanently', 'premiumpress-real-estate' ) . '</a>';
			} else {
				echo '1' === $state
					? '<a href="' . esc_url( self::one_url( $id, 'unapprove' ) ) . '">' . esc_html__( 'Unapprove', 'premiumpress-real-estate' ) . '</a>'
					: '<a href="' . esc_url( self::one_url( $id, 'approve' ) ) . '">' . esc_html__( 'Approve', 'premiumpress-real-estate' ) . '</a>';
				echo '<a href="' . esc_url( self::edit_url( $id ) ) . '">' . esc_html__( 'Edit', 'premiumpress-real-estate' ) . '</a>';
				if ( '1' === $state && 'publish' === get_post_status( $pid ) ) {
					echo '<a href="' . esc_url( (string) get_comment_link( $c ) ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'View on the %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</a>';
				}
				echo '<a href="' . esc_url( self::one_url( $id, 'spam' ) ) . '">' . esc_html__( 'Mark as spam', 'premiumpress-real-estate' ) . '</a><a class="is-danger" href="' . esc_url( self::one_url( $id, 'trash' ) ) . '">' . esc_html__( 'Move to trash', 'premiumpress-real-estate' ) . '</a>';
			}
			echo '</div></details></td></tr>';
		}
		echo '</tbody></table></div></form>';
		PPRealEstate_Admin_UI::pager(
			$paged,
			max( 1, (int) ceil( $total / self::PER ) ),
			$total,
			self::PER,
			static function ( int $n ) use ( $status, $search, $sort ): string {
				return self::url(
					array_filter(
						array(
							'status' => 'all' !== $status ? $status : '',
							's'      => $search,
							'sort'   => 'new' !== $sort ? $sort : '',
							'paged'  => $n > 1 ? $n : '',
						)
					)
				);
			}
		);
		echo '</section>';
		PPRealEstate_Admin_UI::close();
	}

	private static function render_edit( int $id, bool $saved ): void {
		$c = get_comment( $id );
		if ( ! $c || PPRealEstate_Engage::REVIEW_TYPE !== $c->comment_type || ! current_user_can( 'moderate_comments' ) || ! current_user_can( 'edit_comment', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$rating = (int) get_comment_meta( $id, 'rating', true );
		PPRealEstate_Admin_UI::open( 'reviews', __( 'Edit review', 'premiumpress-real-estate' ), get_the_title( (int) $c->comment_post_ID ) );
		echo '<a class="ppd-a-backlink" href="' . esc_url( self::url() ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 16 );
		echo esc_html__( 'Reviews', 'premiumpress-real-estate' ) . '</a>';
		if ( $saved ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Saved.', 'premiumpress-real-estate' ) . '</div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-a-sect"><input type="hidden" name="action" value="' . esc_attr( self::A_EDIT ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( self::A_EDIT . '_' . $id );
		echo '<div class="ppd-a-sect-copy"><h2>' . esc_html__( 'Review', 'premiumpress-real-estate' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: date */ __( 'Left on %s.', 'premiumpress-real-estate' ), mysql2date( (string) get_option( 'date_format' ), $c->comment_date ) ) ) . '</p></div><div class="ppd-a-card ppd-a-sect-card">';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Name shown', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html( (string) $c->comment_author_email ) . '</span></div><input type="text" class="ppd-a-input" name="ppd_name" value="' . esc_attr( (string) $c->comment_author ) . '" maxlength="100"></div>';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Rating', 'premiumpress-real-estate' ) . '</strong></div><select class="ppd-a-input ppd-a-input--short" name="ppd_rating">';
		for ( $i = 5; $i >= 1; $i-- ) {
			echo '<option value="' . esc_attr( (string) $i ) . '"' . selected( $rating, $i, false ) . '>' . esc_html( str_repeat( '★', $i ) . str_repeat( '☆', 5 - $i ) ) . '</option>';
		}
		echo '</select></div>';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Review text', 'premiumpress-real-estate' ) . '</strong></div><textarea class="ppd-a-input ppd-a-textarea" name="ppd_text" rows="6">' . esc_textarea( (string) $c->comment_content ) . '</textarea></div>';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Status', 'premiumpress-real-estate' ) . '</strong></div><select class="ppd-a-input ppd-a-input--short" name="ppd_status"><option value="approve"' . selected( '1', (string) $c->comment_approved, false ) . '>' . esc_html__( 'Approved', 'premiumpress-real-estate' ) . '</option><option value="hold"' . selected( '0', (string) $c->comment_approved, false ) . '>' . esc_html__( 'Pending', 'premiumpress-real-estate' ) . '</option></select></div>';
		echo '</div><div class="ppd-a-savebar"><a class="ppd-a-btn" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'premiumpress-real-estate' ) . '</a><button type="submit" class="ppd-a-btn ppd-a-btn--primary">' . esc_html__( 'Save changes', 'premiumpress-real-estate' ) . '</button></div></form>';
		PPRealEstate_Admin_UI::close();
	}

	/* ===== Members ===== */

	public function render_members(): void {
		if ( ! current_user_can( 'list_users' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$q = new WP_User_Query(
			array(
				'number'      => self::PER,
				'offset'      => ( $paged - 1 ) * self::PER,
				'orderby'     => 'registered',
				'order'       => 'DESC',
				'search'      => '' !== $search ? '*' . $search . '*' : '',
				'count_total' => true,
			)
		);
		$users  = (array) $q->get_results();
		$counts = count_many_users_posts( wp_list_pluck( $users, 'ID' ), PPRealEstate_Post_Types::TYPE, false );
		$p      = PPRealEstate_Profiles::current();
		PPRealEstate_Admin_UI::open( 'overview', __( 'Members', 'premiumpress-real-estate' ), __( 'Everyone with an account on your site.', 'premiumpress-real-estate' ) );
		echo '<a class="ppd-a-backlink" href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::OVERVIEW ) ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 16 );
		echo esc_html__( 'Overview', 'premiumpress-real-estate' ) . '</a><section class="ppd-a-card">';
		echo '<form class="ppd-a-filters" method="get" action="' . esc_url( admin_url( 'edit.php' ) ) . '"><input type="hidden" name="post_type" value="' . esc_attr( PPRealEstate_Post_Types::TYPE ) . '"><input type="hidden" name="page" value="' . esc_attr( self::MEMBERS ) . '"><label class="ppd-a-field ppd-a-field--search ppd-a-field--grow"><span class="screen-reader-text">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</span>';
		PPRealEstate_Admin_UI::e_icon( 'search', 16 );
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search members…', 'premiumpress-real-estate' ) . '"></label><button type="submit" class="ppd-a-btn">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</button>';
		if ( current_user_can( 'create_users' ) ) {
			echo '<a class="ppd-a-btn ppd-a-btn--primary ppd-a-push" href="' . esc_url( admin_url( 'user-new.php' ) ) . '">';
			PPRealEstate_Admin_UI::e_icon( 'plus', 16 );
			echo ' ' . esc_html__( 'Add member', 'premiumpress-real-estate' ) . '</a>';
		}
		echo '</form>';
		if ( ! $users ) {
			echo '<div class="ppd-a-empty ppd-a-empty--big"><strong>' . esc_html__( 'Nobody found', 'premiumpress-real-estate' ) . '</strong></div></section>';
			PPRealEstate_Admin_UI::close();
			return;
		}
		$roles = wp_roles()->get_names();
		echo '<div class="ppd-a-tablewrap"><table class="ppd-a-table"><thead><tr><th>' . esc_html__( 'Member', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Role', 'premiumpress-real-estate' ) . '</th><th>' . esc_html( (string) $p['plural'] ) . '</th><th>' . esc_html__( 'Joined', 'premiumpress-real-estate' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'premiumpress-real-estate' ) . '</span></th></tr></thead><tbody>';
		foreach ( $users as $u ) {
			$role = $u->roles ? (string) reset( $u->roles ) : '';
			echo '<tr><td><div class="ppd-a-who">' . wp_kses_post( self::avatar( (string) get_avatar( $u->ID, 36, 'mystery', '' ), (string) $u->display_name ) ) . '<span><strong>' . esc_html( $u->display_name ) . '</strong><small>' . esc_html( $u->user_email ) . '</small></span></div></td>';
			echo '<td>' . esc_html( isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role ) . '</td><td>' . esc_html( number_format_i18n( (int) ( $counts[ $u->ID ] ?? 0 ) ) ) . '</td><td class="ppd-a-nowrap">' . esc_html( mysql2date( 'j M Y', $u->user_registered ) ) . '</td>';
			echo '<td class="ppd-a-rowactions">' . ( current_user_can( 'edit_user', $u->ID ) ? '<a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html__( 'Edit account', 'premiumpress-real-estate' ) . '</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		PPRealEstate_Admin_UI::pager(
			$paged,
			max( 1, (int) ceil( $q->get_total() / self::PER ) ),
			(int) $q->get_total(),
			self::PER,
			static function ( int $n ) use ( $search ): string {
				return PPRealEstate_Admin_UI::url( self::MEMBERS, array_filter( array( 's' => $search, 'paged' => $n > 1 ? $n : '' ) ) );
			}
		);
		echo '</section>';
		PPRealEstate_Admin_UI::close();
	}
}
