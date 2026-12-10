<?php
/**
 * The Listings and Taxonomies screens in the theme's admin style, and the actions
 * they post (approve, feature, trash, add or delete a term). Editing a listing
 * still happens in WordPress's own editor.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Admin_Listings {

	const A_BULK = 'pprealestate_listings_bulk';
	const A_ONE  = 'pprealestate_listing_one';
	const A_TERM = 'pprealestate_term';
	const PER    = 20;

	public function register(): void {
		add_action( 'admin_post_' . self::A_BULK, array( $this, 'handle_bulk' ) );
		add_action( 'admin_post_' . self::A_ONE, array( $this, 'handle_one' ) );
		add_action( 'admin_post_' . self::A_TERM, array( $this, 'handle_term' ) );
	}

	/* ===== Helpers ===== */

	/**
	 * How complete a listing is: the share of the fields its site type shows that are filled in.
	 */
	public static function completeness( int $id ): int {
		$checks = array(
			'' !== trim( (string) get_the_title( $id ) ),
			'' !== trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ) ),
			PPRealEstate_Listing::primary_image_id( $id ) > 0,
			(bool) PPRealEstate_Listing::category( $id ),
		);
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			$checks[] = '' !== PPRealEstate_Listing::address( $id );
			$checks[] = null !== PPRealEstate_Listing::coords( $id );
		}
		if ( PPRealEstate_Profiles::has_section( 'contact' ) ) {
			$any = false;
			foreach ( array_keys( PPRealEstate_Meta::contact_fields() ) as $key ) {
				$any = $any || '' !== (string) get_post_meta( $id, $key, true );
			}
			$checks[] = $any;
		}
		if ( PPRealEstate_Profiles::has_section( 'hours' ) ) {
			$checks[] = PPRealEstate_Meta::any_open( PPRealEstate_Meta::hours( $id ) );
		}
		return (int) round( count( array_filter( $checks ) ) / max( 1, count( $checks ) ) * 100 );
	}

	/** @return array<int, int> Listing ids with an open report. */
	private static function reported_ids(): array {
		$ids = array();
		foreach ( get_comments(
			array(
				'type'   => PPRealEstate_Engage::REPORT_TYPE,
				'status' => PPRealEstate_Engage::REPORT_TYPE,
				'number' => 500,
				'fields' => 'all',
			)
		) as $c ) {
			$ids[] = (int) $c->comment_post_ID;
		}
		return array_values( array_unique( $ids ) );
	}

	/** @return array<string, string> Bulk/one-row action => label. */
	private static function actions(): array {
		return array(
			'publish'   => __( 'Approve / publish', 'premiumpress-real-estate' ),
			'draft'     => __( 'Move to drafts', 'premiumpress-real-estate' ),
			'feature'   => __( 'Mark as featured', 'premiumpress-real-estate' ),
			'unfeature' => __( 'Remove featured', 'premiumpress-real-estate' ),
			'trash'     => __( 'Move to trash', 'premiumpress-real-estate' ),
		);
	}

	/** Do one action to one listing, if this user may. */
	private static function apply( int $id, string $do ): bool {
		if ( PPRealEstate_Post_Types::TYPE !== get_post_type( $id ) ) {
			return false;
		}
		switch ( $do ) {
			case 'publish':
				if ( ! current_user_can( 'publish_post', $id ) && ! current_user_can( get_post_type_object( PPRealEstate_Post_Types::TYPE )->cap->publish_posts ) ) {
					return false;
				}
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return false;
				}
				return ! is_wp_error( wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true ) );
			case 'draft':
				return current_user_can( 'edit_post', $id ) && ! is_wp_error( wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ), true ) );
			case 'feature':
			case 'unfeature':
				if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_others_posts' ) ) {
					return false;
				}
				if ( 'feature' === $do ) {
					update_post_meta( $id, PPRealEstate_Lifecycle::FEATURED_META, '1' );
				} else {
					delete_post_meta( $id, PPRealEstate_Lifecycle::FEATURED_META );
				}
				return true;
			case 'trash':
				return current_user_can( 'delete_post', $id ) && (bool) wp_trash_post( $id );
		}
		return false;
	}

	/** Back to the list, keeping its filters, with a "done" count. */
	private static function back( int $done, string $did ): void {
		$ref  = wp_get_referer();
		$base = $ref && false !== strpos( $ref, 'page=' . PPRealEstate_Admin_UI::LISTINGS ) ? $ref : PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::LISTINGS );
		wp_safe_redirect(
			add_query_arg(
				array(
					'ppd_done' => $done,
					'ppd_did'  => $did,
				),
				remove_query_arg( array( 'ppd_done', 'ppd_did', 'ppd_trashed', 'ppd_untrashed', 'ppd_deleted' ), $base )
			)
		);
		exit;
	}

	public function handle_bulk(): void {
		check_admin_referer( self::A_BULK );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_unique( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) : array();
		if ( ! isset( self::actions()[ $do ] ) ) {
			self::back( 0, 'none' );
		}
		$n = 0;
		foreach ( array_slice( $ids, 0, 200 ) as $id ) {
			$n += self::apply( (int) $id, $do ) ? 1 : 0;
		}
		self::back( $n, $do );
	}

	public function handle_one(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( self::A_ONE . '_' . $do . '_' . $id );
		if ( ! isset( self::actions()[ $do ] ) ) {
			self::back( 0, 'none' );
		}
		self::back( self::apply( $id, $do ) ? 1 : 0, $do );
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

	/* ===== Listings screen ===== */

	public static function render_listings(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$p    = PPRealEstate_Profiles::current();
		$type = PPRealEstate_Post_Types::TYPE;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters; nothing is saved from them.
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$cat     = isset( $_GET['cat'] ) ? absint( $_GET['cat'] ) : 0;
		$feat    = isset( $_GET['featured'] ) ? sanitize_key( wp_unslash( $_GET['featured'] ) ) : '';
		$sort    = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'modified';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$done    = isset( $_GET['ppd_done'] ) ? absint( $_GET['ppd_done'] ) : -1;
		$did     = isset( $_GET['ppd_did'] ) ? sanitize_key( wp_unslash( $_GET['ppd_did'] ) ) : '';
		$trashed = isset( $_GET['ppd_trashed'] ) ? absint( $_GET['ppd_trashed'] ) : 0;
		// phpcs:enable

		$counts   = wp_count_posts( $type );
		$reported = self::reported_ids();
		$tabs     = array(
			'all'      => array( __( 'All', 'premiumpress-real-estate' ), (int) $counts->publish + (int) $counts->pending + (int) $counts->draft + (int) $counts->future + (int) $counts->private ),
			'publish'  => array( __( 'Published', 'premiumpress-real-estate' ), (int) $counts->publish ),
			'pending'  => array( __( 'Pending', 'premiumpress-real-estate' ), (int) $counts->pending ),
			'draft'    => array( __( 'Draft', 'premiumpress-real-estate' ), (int) $counts->draft ),
			'reported' => array( __( 'Reported', 'premiumpress-real-estate' ), count( $reported ) ),
		);
		if ( ! isset( $tabs[ $status ] ) ) {
			$status = 'all';
		}
		$sorts = array(
			'modified' => __( 'Recently updated', 'premiumpress-real-estate' ),
			'date'     => __( 'Newest first', 'premiumpress-real-estate' ),
			'title'    => __( 'Name A–Z', 'premiumpress-real-estate' ),
		);
		if ( ! isset( $sorts[ $sort ] ) ) {
			$sort = 'modified';
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => 'all' === $status || 'reported' === $status ? array( 'publish', 'pending', 'draft', 'future', 'private' ) : $status,
			'posts_per_page' => self::PER,
			'paged'          => $paged,
			'orderby'        => $sort,
			'order'          => 'title' === $sort ? 'ASC' : 'DESC',
		);
		if ( 'reported' === $status ) {
			$args['post__in'] = $reported ? $reported : array( 0 );
		}
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( $cat ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- admin filter chosen by the user.
				array(
					'taxonomy' => PPRealEstate_Post_Types::TAX_CATEGORY,
					'terms'    => $cat,
				),
			);
		}
		if ( 'yes' === $feat || 'no' === $feat ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin filter chosen by the user.
				'yes' === $feat
					? array(
						'key'   => PPRealEstate_Lifecycle::FEATURED_META,
						'value' => '1',
					)
					: array(
						'key'     => PPRealEstate_Lifecycle::FEATURED_META,
						'compare' => 'NOT EXISTS',
					),
			);
		}
		$q = new WP_Query( $args );

		$here = static function ( array $extra = array() ) use ( $status, $search, $cat, $feat, $sort ): string {
			return PPRealEstate_Admin_UI::url(
				PPRealEstate_Admin_UI::LISTINGS,
				array_filter(
					array_merge(
						array(
							'status'   => 'all' !== $status ? $status : '',
							's'        => $search,
							'cat'      => $cat ? $cat : '',
							'featured' => $feat,
							'sort'     => 'modified' !== $sort ? $sort : '',
						),
						$extra
					),
					static function ( $v ) {
						return '' !== $v && null !== $v;
					}
				)
			);
		};

		/* translators: %s: plural item name, lowercase */
		PPRealEstate_Admin_UI::open( 'listings', (string) $p['plural'], sprintf( __( 'Manage every %s.', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) ) );
		PPRealEstate_Admin_UI::crumb();

		if ( $done >= 0 && isset( self::actions()[ $did ] ) ) {
			/* translators: 1: number of items, 2: what was done, e.g. Move to trash */
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html( sprintf( _n( '%1$s item: %2$s.', '%1$s items: %2$s.', $done, 'premiumpress-real-estate' ), number_format_i18n( $done ), self::actions()[ $did ] ) ) . '</div>';
		}
		if ( $trashed ) {
			/* translators: %s: number of items */
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html( sprintf( _n( '%s item moved to the trash.', '%s items moved to the trash.', $trashed, 'premiumpress-real-estate' ), number_format_i18n( $trashed ) ) ) . '</div>';
		}

		echo '<section class="ppd-a-card"><nav class="ppd-a-tabs ppd-a-tabs--card">';
		foreach ( $tabs as $k => $t ) {
			echo '<a class="ppd-a-tab' . ( $k === $status ? ' is-active' : '' ) . '" href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::LISTINGS, 'all' === $k ? array() : array( 'status' => $k ) ) ) . '">' . esc_html( $t[0] ) . ' <span class="ppd-a-tabcount">' . esc_html( number_format_i18n( $t[1] ) ) . '</span></a>';
		}
		echo '</nav>';

		// Filters.
		echo '<form class="ppd-a-filters" method="get" action="' . esc_url( admin_url( 'edit.php' ) ) . '"><input type="hidden" name="post_type" value="' . esc_attr( $type ) . '"><input type="hidden" name="page" value="' . esc_attr( PPRealEstate_Admin_UI::LISTINGS ) . '">';
		if ( 'all' !== $status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		}
		echo '<label class="ppd-a-field ppd-a-field--search"><span class="screen-reader-text">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</span>';
		PPRealEstate_Admin_UI::e_icon( 'search', 16 );
		/* translators: %s: plural item name, lowercase */
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( sprintf( __( 'Search %s…', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ) ) . '"></label>';
		echo '<label class="ppd-a-field"><span class="screen-reader-text">' . esc_html__( 'Featured', 'premiumpress-real-estate' ) . '</span><select name="featured"><option value="">' . esc_html( sprintf( /* translators: %s: plural item name */ __( 'All %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ) ) . '</option><option value="yes"' . selected( $feat, 'yes', false ) . '>' . esc_html__( 'Featured only', 'premiumpress-real-estate' ) . '</option><option value="no"' . selected( $feat, 'no', false ) . '>' . esc_html__( 'Not featured', 'premiumpress-real-estate' ) . '</option></select></label>';
		echo '<label class="ppd-a-field"><span class="screen-reader-text">' . esc_html__( 'Category', 'premiumpress-real-estate' ) . '</span>';
		wp_dropdown_categories(
			array(
				'taxonomy'        => PPRealEstate_Post_Types::TAX_CATEGORY,
				'name'            => 'cat',
				'selected'        => $cat,
				'show_option_all' => __( 'All categories', 'premiumpress-real-estate' ),
				'hierarchical'    => true,
				'hide_empty'      => false,
				'value_field'     => 'term_id',
			)
		);
		echo '</label><label class="ppd-a-field"><span class="screen-reader-text">' . esc_html__( 'Sort', 'premiumpress-real-estate' ) . '</span><select name="sort">';
		foreach ( $sorts as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $sort, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label><button type="submit" class="ppd-a-btn">' . esc_html__( 'Filter', 'premiumpress-real-estate' ) . '</button>';
		echo '<a class="ppd-a-btn ppd-a-btn--primary ppd-a-push" href="' . esc_url( PPRealEstate_Admin_Editor::url( 0, array( 'new' => 1 ) ) ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'plus', 16 );
		/* translators: %s: singular item name, lowercase */
		echo ' ' . esc_html( sprintf( __( 'Add %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) ) ) . '</a></form>';

		if ( ! $q->have_posts() ) {
			echo '<div class="ppd-a-empty ppd-a-empty--big"><span class="ppd-a-empty-ic">';
			PPRealEstate_Admin_UI::e_icon( 'list', 22 );
			/* translators: %s: plural item name, lowercase */
			echo '</span><strong>' . esc_html( sprintf( __( 'No %s here', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ) ) . '</strong><span>' . esc_html__( 'Try another tab or clear the filters.', 'premiumpress-real-estate' ) . '</span></div></section>';
			self::classic_link();
			PPRealEstate_Admin_UI::close();
			return;
		}

		// The table, inside the bulk-action form.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ppd-bulk><input type="hidden" name="action" value="' . esc_attr( self::A_BULK ) . '">';
		wp_nonce_field( self::A_BULK );
		echo '<div class="ppd-a-bulkbar" data-ppd-bulkbar hidden><span data-ppd-bulkcount></span><select name="do" aria-label="' . esc_attr__( 'Bulk action', 'premiumpress-real-estate' ) . '"><option value="">' . esc_html__( 'Choose an action', 'premiumpress-real-estate' ) . '</option>';
		foreach ( self::actions() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select><button type="submit" class="ppd-a-btn">' . esc_html__( 'Apply', 'premiumpress-real-estate' ) . '</button></div>';

		echo '<div class="ppd-a-tablewrap"><table class="ppd-a-table ppd-a-table--listings"><thead><tr><th class="ppd-a-check"><input type="checkbox" data-ppd-checkall aria-label="' . esc_attr__( 'Select all', 'premiumpress-real-estate' ) . '"></th><th>' . esc_html__( 'Name', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Photos', 'premiumpress-real-estate' ) . '</th>' . ( PPRealEstate_Engage::reviews_on() ? '<th>' . esc_html__( 'Reviews', 'premiumpress-real-estate' ) . '</th>' : '' ) . '<th>' . esc_html__( 'Status', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Complete', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Featured', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Date', 'premiumpress-real-estate' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'premiumpress-real-estate' ) . '</span></th></tr></thead><tbody>';
		$pills = array(
			'publish' => array( __( 'Published', 'premiumpress-real-estate' ), 'green' ),
			'pending' => array( __( 'Pending', 'premiumpress-real-estate' ), 'orange' ),
			'draft'   => array( __( 'Draft', 'premiumpress-real-estate' ), 'grey' ),
			'future'  => array( __( 'Scheduled', 'premiumpress-real-estate' ), 'blue' ),
			'private' => array( __( 'Private', 'premiumpress-real-estate' ), 'grey' ),
		);
		foreach ( $q->posts as $post ) {
			$id    = (int) $post->ID;
			$img   = PPRealEstate_Listing::primary_image_id( $id );
			$stats = PPRealEstate_Engage::stats( $id );
			$pct   = self::completeness( $id );
			$feat1 = PPRealEstate_Lifecycle::is_featured( $id );
			$pill  = isset( $pills[ $post->post_status ] ) ? $pills[ $post->post_status ] : array( $post->post_status, 'grey' );
			if ( PPRealEstate_Lifecycle::is_expired( $id ) ) {
				$pill = array( __( 'Expired', 'premiumpress-real-estate' ), 'red' );
			}
			$edit = (string) get_edit_post_link( $id, 'raw' );
			echo '<tr><td class="ppd-a-check"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: listing title */ __( 'Select %s', 'premiumpress-real-estate' ), get_the_title( $post ) ) ) . '"></td>';
			echo '<td><div class="ppd-a-item"><span class="ppd-a-thumb">';
			if ( $img ) {
				echo wp_get_attachment_image( $img, array( 88, 88 ), false, array( 'loading' => 'lazy', 'alt' => '' ) );
			} else {
				PPRealEstate_Admin_UI::e_icon( 'image', 18 );
			}
			echo '</span><span><a class="ppd-a-itemname" href="' . esc_url( $edit ) . '">' . esc_html( '' !== get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'premiumpress-real-estate' ) ) . '</a><small>#' . esc_html( (string) $id ) . ( in_array( $id, $reported, true ) ? ' &middot; <span class="ppd-a-flagged">' . esc_html__( 'Reported', 'premiumpress-real-estate' ) . '</span>' : '' ) . '</small></span></div></td>';
			echo '<td class="ppd-a-meta"><span>';
			PPRealEstate_Admin_UI::e_icon( 'image', 15 );
			echo ' ' . esc_html( number_format_i18n( count( PPRealEstate_Listing::image_ids( $id ) ) ) ) . '</span></td>';
			if ( PPRealEstate_Engage::reviews_on() ) {
				echo '<td class="ppd-a-meta">' . ( $stats['count'] ? '<span class="ppd-a-stars-sm">★</span> ' . esc_html( number_format_i18n( $stats['avg'], 1 ) ) . ' <small>(' . esc_html( number_format_i18n( $stats['count'] ) ) . ')</small>' : '<span class="ppd-a-muted">—</span>' ) . '</td>';
			}
			echo '<td>' . wp_kses_post( PPRealEstate_Admin_UI::pill( $pill[0], $pill[1] ) ) . '</td>';
			echo '<td><span class="ppd-a-bar"><span class="ppd-a-bar-in ppd-a-bar--' . ( $pct >= 70 ? 'green' : ( $pct >= 40 ? 'orange' : 'red' ) ) . '" style="width:' . esc_attr( (string) $pct ) . '%"></span></span><b class="ppd-a-pct">' . esc_html( $pct . '%' ) . '</b></td>';
			echo '<td><a class="ppd-a-feat' . ( $feat1 ? ' is-on' : '' ) . '" href="' . esc_url( self::one_url( $id, $feat1 ? 'unfeature' : 'feature' ) ) . '" title="' . esc_attr( $feat1 ? __( 'Featured: click to remove', 'premiumpress-real-estate' ) : __( 'Click to feature', 'premiumpress-real-estate' ) ) . '" aria-pressed="' . ( $feat1 ? 'true' : 'false' ) . '">';
			PPRealEstate_Admin_UI::e_icon( 'star', 18 );
			echo '</a></td>';
			echo '<td class="ppd-a-nowrap">' . esc_html( get_the_date( 'j M Y', $post ) ) . '</td>';
			echo '<td><details class="ppd-a-menu"><summary aria-label="' . esc_attr__( 'More actions', 'premiumpress-real-estate' ) . '">';
			PPRealEstate_Admin_UI::e_icon( 'dots', 18 );
			echo '</summary><div class="ppd-a-menu-pop"><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'premiumpress-real-estate' ) . '</a>';
			if ( 'publish' === $post->post_status ) {
				echo '<a href="' . esc_url( (string) get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'premiumpress-real-estate' ) . '</a>';
			} else {
				echo '<a href="' . esc_url( (string) get_preview_post_link( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview', 'premiumpress-real-estate' ) . '</a><a href="' . esc_url( self::one_url( $id, 'publish' ) ) . '">' . esc_html__( 'Approve / publish', 'premiumpress-real-estate' ) . '</a>';
			}
			if ( current_user_can( 'delete_post', $id ) ) {
				echo '<a class="is-danger" href="' . esc_url( self::one_url( $id, 'trash' ) ) . '">' . esc_html__( 'Move to trash', 'premiumpress-real-estate' ) . '</a>';
			}
			echo '</div></details></td></tr>';
		}
		echo '</tbody></table></div></form>';
		PPRealEstate_Admin_UI::pager(
			$paged,
			max( 1, (int) $q->max_num_pages ),
			(int) $q->found_posts,
			self::PER,
			static function ( int $n ) use ( $here ): string {
				return $here( array( 'paged' => $n > 1 ? $n : '' ) );
			}
		);
		echo '</section>';
		self::classic_link();
		PPRealEstate_Admin_UI::close();
	}

	private static function classic_link(): void {
		echo '<p class="ppd-a-foot"><a href="' . esc_url( admin_url( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE . '&ppd_classic=1' ) ) . '">' . esc_html__( 'Open the classic WordPress list (quick edit, more bulk actions)', 'premiumpress-real-estate' ) . '</a></p>';
	}

	/* ===== Taxonomies screen ===== */

	/** @return array<string, string> Taxonomy => tab label. */
	private static function taxonomies(): array {
		$out = array( PPRealEstate_Post_Types::TAX_CATEGORY => __( 'Categories', 'premiumpress-real-estate' ) );
		if ( taxonomy_exists( PPRealEstate_Post_Types::TAX_LOCATION ) ) {
			$out[ PPRealEstate_Post_Types::TAX_LOCATION ] = __( 'Locations', 'premiumpress-real-estate' );
		}
		$out[ PPRealEstate_Post_Types::TAX_TAG ] = __( 'Tags', 'premiumpress-real-estate' );
		return $out;
	}

	public static function render_taxonomies(): void {
		$all = self::taxonomies();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which tab; nothing is saved.
		$tax    = isset( $_GET['tax'] ) ? sanitize_key( wp_unslash( $_GET['tax'] ) ) : PPRealEstate_Post_Types::TAX_CATEGORY;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$msg    = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		$edit   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		// phpcs:enable
		if ( ! isset( $all[ $tax ] ) ) {
			$tax = PPRealEstate_Post_Types::TAX_CATEGORY;
		}
		$obj = get_taxonomy( $tax );
		if ( ! $obj || ! current_user_can( $obj->cap->manage_terms ) ) {
			return;
		}
		if ( $edit ) {
			self::render_term_edit( $tax, $edit, $all[ $tax ], $msg );
			return;
		}
		$hier = is_taxonomy_hierarchical( $tax );
		PPRealEstate_Admin_UI::open( 'listings', __( 'Taxonomies', 'premiumpress-real-estate' ), __( 'The categories, locations and tags people browse by.', 'premiumpress-real-estate' ) );
		PPRealEstate_Admin_UI::crumb();

		$notes = array(
			'added'   => array( 'ok', __( 'Added.', 'premiumpress-real-estate' ) ),
			'deleted' => array( 'ok', __( 'Deleted. Anything that used it keeps everything else.', 'premiumpress-real-estate' ) ),
			'exists'  => array( 'warn', __( 'That name is already in use here.', 'premiumpress-real-estate' ) ),
			'empty'   => array( 'warn', __( 'Type a name first.', 'premiumpress-real-estate' ) ),
			'failed'  => array( 'warn', __( 'That could not be saved. Please try again.', 'premiumpress-real-estate' ) ),
		);
		if ( isset( $notes[ $msg ] ) ) {
			echo '<div class="ppd-a-note ppd-a-note--' . esc_attr( $notes[ $msg ][0] ) . '">' . esc_html( $notes[ $msg ][1] ) . '</div>';
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'search'     => $search,
				'orderby'    => 'name',
			)
		);
		$terms = is_array( $terms ) ? $terms : array();
		// Parents first, children under them.
		$rows = array();
		if ( $hier && '' === $search ) {
			$by = array();
			foreach ( $terms as $t ) {
				$by[ (int) $t->parent ][] = $t;
			}
			$walk = static function ( int $parent, int $depth ) use ( &$walk, &$rows, $by ): void {
				foreach ( isset( $by[ $parent ] ) ? $by[ $parent ] : array() as $t ) {
					$rows[] = array( $t, $depth );
					$walk( (int) $t->term_id, $depth + 1 );
				}
			};
			$walk( 0, 0 );
		} else {
			foreach ( $terms as $t ) {
				$rows[] = array( $t, 0 );
			}
		}

		echo '<div class="ppd-a-grid ppd-a-grid--tax"><section class="ppd-a-card"><nav class="ppd-a-tabs ppd-a-tabs--card">';
		foreach ( $all as $k => $label ) {
			$n = wp_count_terms( array( 'taxonomy' => $k, 'hide_empty' => false ) );
			echo '<a class="ppd-a-tab' . ( $k === $tax ? ' is-active' : '' ) . '" href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::TAXONOMIES, array( 'tax' => $k ) ) ) . '">' . esc_html( $label ) . ' <span class="ppd-a-tabcount">' . esc_html( number_format_i18n( is_wp_error( $n ) ? 0 : (int) $n ) ) . '</span></a>';
		}
		echo '</nav><form class="ppd-a-filters" method="get" action="' . esc_url( admin_url( 'edit.php' ) ) . '"><input type="hidden" name="post_type" value="' . esc_attr( PPRealEstate_Post_Types::TYPE ) . '"><input type="hidden" name="page" value="' . esc_attr( PPRealEstate_Admin_UI::TAXONOMIES ) . '"><input type="hidden" name="tax" value="' . esc_attr( $tax ) . '">';
		echo '<label class="ppd-a-field ppd-a-field--search"><span class="screen-reader-text">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</span>';
		PPRealEstate_Admin_UI::e_icon( 'search', 16 );
		/* translators: %s: tab name, lowercase, e.g. categories */
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( sprintf( __( 'Search %s…', 'premiumpress-real-estate' ), mb_strtolower( $all[ $tax ] ) ) ) . '"></label><button class="ppd-a-btn" type="submit">' . esc_html__( 'Search', 'premiumpress-real-estate' ) . '</button></form>';

		if ( ! $rows ) {
			echo '<div class="ppd-a-empty ppd-a-empty--big"><span class="ppd-a-empty-ic">';
			PPRealEstate_Admin_UI::e_icon( 'tag', 22 );
			echo '</span><strong>' . esc_html__( 'Nothing here yet', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html__( 'Add the first one with the form on the right.', 'premiumpress-real-estate' ) . '</span></div></section>';
		} else {
			echo '<div class="ppd-a-tablewrap"><table class="ppd-a-table"><thead><tr><th>' . esc_html__( 'Name', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Slug', 'premiumpress-real-estate' ) . '</th><th>' . esc_html( (string) PPRealEstate_Profiles::current()['plural'] ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'premiumpress-real-estate' ) . '</span></th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$t     = $row[0];
				$count = (int) $t->count;
				echo '<tr><td><span class="ppd-a-indent" style="--ppd-depth:' . esc_attr( (string) $row[1] ) . '">' . ( $row[1] ? '<span class="ppd-a-branch" aria-hidden="true">└</span> ' : '' ) . '<a class="ppd-a-itemname" href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::TAXONOMIES, array( 'tax' => $tax, 'edit' => (int) $t->term_id ) ) ) . '">' . esc_html( $t->name ) . '</a></span></td>';
				echo '<td class="ppd-a-muted">' . esc_html( $t->slug ) . '</td><td>';
				if ( PPRealEstate_Post_Types::TAX_CATEGORY === $tax && $count ) {
					echo '<a href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::LISTINGS, array( 'cat' => (int) $t->term_id ) ) ) . '">' . esc_html( number_format_i18n( $count ) ) . '</a>';
				} else {
					echo esc_html( number_format_i18n( $count ) );
				}
				echo '</td><td class="ppd-a-rowactions"><a href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::TAXONOMIES, array( 'tax' => $tax, 'edit' => (int) $t->term_id ) ) ) . '">' . esc_html__( 'Edit', 'premiumpress-real-estate' ) . '</a>';
				if ( current_user_can( $obj->cap->delete_terms ) && (int) get_option( 'default_' . $tax ) !== (int) $t->term_id ) {
					/* translators: %s: term name */
					echo '<a class="is-danger" data-ppd-confirm="' . esc_attr( sprintf( /* translators: 1: category or location name, 2: plural item name, e.g. Listings */ __( 'Delete "%1$s"? %2$s in it are kept.', 'premiumpress-real-estate' ), $t->name, PPRealEstate_Profiles::many( true ) ) ) . '" href="' . esc_url( self::term_url( 'delete', $tax, (int) $t->term_id ) ) . '">' . esc_html__( 'Delete', 'premiumpress-real-estate' ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div></section>';
		}

		// Add form.
		if ( current_user_can( $obj->cap->edit_terms ) ) {
			/* translators: %s: tab name, e.g. Categories */
			echo '<section class="ppd-a-card ppd-a-pad"><h2 class="ppd-a-h2">' . esc_html( sprintf( __( 'Add to %s', 'premiumpress-real-estate' ), $all[ $tax ] ) ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-a-stack">';
			wp_nonce_field( self::A_TERM . '_add_' . $tax );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::A_TERM ) . '"><input type="hidden" name="do" value="add"><input type="hidden" name="tax" value="' . esc_attr( $tax ) . '">';
			echo '<label class="ppd-a-flabel" for="ppd-term-name">' . esc_html__( 'Name', 'premiumpress-real-estate' ) . '</label><input class="ppd-a-input" type="text" id="ppd-term-name" name="name" maxlength="200" required>';
			if ( $hier ) {
				echo '<label class="ppd-a-flabel" for="ppd-term-parent">' . esc_html__( 'Inside', 'premiumpress-real-estate' ) . '</label>';
				wp_dropdown_categories(
					array(
						'taxonomy'         => $tax,
						'name'             => 'parent',
						'id'               => 'ppd-term-parent',
						'class'            => 'ppd-a-input',
						'hide_empty'       => false,
						'hierarchical'     => true,
						'show_option_none' => __( '— Top level —', 'premiumpress-real-estate' ),
						'option_none_value' => '0',
					)
				);
			}
			echo '<button type="submit" class="ppd-a-btn ppd-a-btn--primary">';
			PPRealEstate_Admin_UI::e_icon( 'plus', 16 );
			echo ' ' . esc_html__( 'Add', 'premiumpress-real-estate' ) . '</button>';
			echo '<p class="ppd-a-muted">' . esc_html__( 'For a description or a custom web address, open Edit after adding.', 'premiumpress-real-estate' ) . '</p></form></section>';
		}
		echo '</div>';
		PPRealEstate_Admin_UI::close();
	}

	/** One category / area / tag: name, web address, parent and description. */
	private static function render_term_edit( string $tax, int $id, string $label, string $msg ): void {
		$t   = get_term( $id, $tax );
		$obj = get_taxonomy( $tax );
		if ( ! $t instanceof WP_Term || ! $obj || ! current_user_can( $obj->cap->edit_terms ) ) {
			wp_die( esc_html__( 'You are not allowed to edit that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$back = PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::TAXONOMIES, array( 'tax' => $tax ) );
		PPRealEstate_Admin_UI::open( 'listings', $t->name, $label );
		echo '<nav class="ppd-a-crumbs"><a href="' . esc_url( $back ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 16 );
		echo esc_html( $label ) . '</a><span>/</span><strong>' . esc_html( $t->name ) . '</strong></nav>';
		if ( 'saved' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Saved.', 'premiumpress-real-estate' ) . '</div>';
		} elseif ( 'exists' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--warn">' . esc_html__( 'That name or web address is already in use here.', 'premiumpress-real-estate' ) . '</div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-a-sect"><input type="hidden" name="action" value="' . esc_attr( self::A_TERM ) . '"><input type="hidden" name="do" value="edit"><input type="hidden" name="tax" value="' . esc_attr( $tax ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( self::A_TERM . '_edit_' . $tax . '_' . $id );
		/* translators: %s: number of listings */
		echo '<div class="ppd-a-sect-copy"><h2>' . esc_html( $t->name ) . '</h2><p>' . esc_html( sprintf( /* translators: 1: number, 2: item name, lowercase (singular or plural to match) */ _n( 'Used on %1$s %2$s.', 'Used on %1$s %2$s.', (int) $t->count, 'premiumpress-real-estate' ), number_format_i18n( (int) $t->count ), ( 1 === (int) $t->count ? PPRealEstate_Profiles::one() : PPRealEstate_Profiles::many() ) ) ) . '</p>';
		$link = get_term_link( $t );
		if ( ! is_wp_error( $link ) ) {
			echo '<p><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'View its page', 'premiumpress-real-estate' ) . '</a></p>';
		}
		echo '</div><div class="ppd-a-card ppd-a-sect-card">';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Name', 'premiumpress-real-estate' ) . '</strong></div><input type="text" class="ppd-a-input" name="name" value="' . esc_attr( $t->name ) . '" maxlength="200" required></div>';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Web address', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html__( 'The last part of its page address. Lower-case letters, numbers and hyphens.', 'premiumpress-real-estate' ) . '</span></div><input type="text" class="ppd-a-input" name="slug" value="' . esc_attr( $t->slug ) . '" maxlength="200"></div>';
		if ( is_taxonomy_hierarchical( $tax ) ) {
			echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Inside', 'premiumpress-real-estate' ) . '</strong></div>';
			wp_dropdown_categories(
				array(
					'taxonomy'          => $tax,
					'name'              => 'parent',
					'class'             => 'ppd-a-input',
					'selected'          => (int) $t->parent,
					'exclude_tree'      => $id,
					'hide_empty'        => false,
					'hierarchical'      => true,
					'show_option_none'  => __( '— Top level —', 'premiumpress-real-estate' ),
					'option_none_value' => '0',
				)
			);
			echo '</div>';
		}
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong>' . esc_html__( 'Description', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html__( 'Shown on its page by many themes.', 'premiumpress-real-estate' ) . '</span></div><textarea class="ppd-a-input ppd-a-textarea" name="description" rows="5">' . esc_textarea( $t->description ) . '</textarea></div>';
		echo '</div><div class="ppd-a-savebar"><a class="ppd-a-btn" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancel', 'premiumpress-real-estate' ) . '</a><button type="submit" class="ppd-a-btn ppd-a-btn--primary">' . esc_html__( 'Save changes', 'premiumpress-real-estate' ) . '</button></div></form>';
		PPRealEstate_Admin_UI::close();
	}

	private static function term_url( string $do, string $tax, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::A_TERM,
					'do'     => $do,
					'tax'    => $tax,
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::A_TERM . '_' . $do . '_' . $tax . '_' . $id
		);
	}

	public function handle_term(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- verified below, per action.
		$do  = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$tax = isset( $_REQUEST['tax'] ) ? sanitize_key( wp_unslash( $_REQUEST['tax'] ) ) : '';
		// phpcs:enable
		if ( ! isset( self::taxonomies()[ $tax ] ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$obj  = get_taxonomy( $tax );
		$back = static function ( string $msg ) use ( $tax ): void {
			wp_safe_redirect(
				PPRealEstate_Admin_UI::url(
					PPRealEstate_Admin_UI::TAXONOMIES,
					array(
						'tax'     => $tax,
						'ppd_msg' => $msg,
					)
				)
			);
			exit;
		};
		if ( 'add' === $do ) {
			check_admin_referer( self::A_TERM . '_add_' . $tax );
			if ( ! $obj || ! current_user_can( $obj->cap->edit_terms ) ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
			}
			$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$parent = isset( $_POST['parent'] ) ? absint( $_POST['parent'] ) : 0;
			if ( '' === $name ) {
				$back( 'empty' );
			}
			if ( $parent && ( ! is_taxonomy_hierarchical( $tax ) || ! term_exists( $parent, $tax ) ) ) {
				$parent = 0;
			}
			$r = wp_insert_term( $name, $tax, array( 'parent' => $parent ) );
			if ( is_wp_error( $r ) ) {
				$back( 'term_exists' === $r->get_error_code() ? 'exists' : 'failed' );
			}
			$back( 'added' );
		}
		if ( 'edit' === $do ) {
			$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
			check_admin_referer( self::A_TERM . '_edit_' . $tax . '_' . $id );
			if ( ! $obj || ! current_user_can( $obj->cap->edit_terms ) || ! get_term( $id, $tax ) instanceof WP_Term ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
			}
			$args = array(
				'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'slug'        => isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '',
				'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			);
			if ( is_taxonomy_hierarchical( $tax ) && isset( $_POST['parent'] ) ) {
				$parent         = absint( $_POST['parent'] );
				$args['parent'] = $parent && $parent !== $id && term_exists( $parent, $tax ) && ! in_array( $id, get_ancestors( $parent, $tax, 'taxonomy' ), true ) ? $parent : 0;
			}
			if ( '' === $args['name'] ) {
				unset( $args['name'] );
			}
			if ( '' === $args['slug'] ) {
				unset( $args['slug'] );
			}
			$r = wp_update_term( $id, $tax, $args );
			wp_safe_redirect(
				PPRealEstate_Admin_UI::url(
					PPRealEstate_Admin_UI::TAXONOMIES,
					array(
						'tax'     => $tax,
						'edit'    => $id,
						'ppd_msg' => is_wp_error( $r ) ? 'exists' : 'saved',
					)
				)
			);
			exit;
		}
		if ( 'delete' === $do ) {
			$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			check_admin_referer( self::A_TERM . '_delete_' . $tax . '_' . $id );
			if ( ! $obj || ! current_user_can( $obj->cap->delete_terms ) || (int) get_option( 'default_' . $tax ) === $id ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
			}
			$r = wp_delete_term( $id, $tax );
			$back( true === $r ? 'deleted' : 'failed' );
		}
		$back( 'failed' );
	}
}
