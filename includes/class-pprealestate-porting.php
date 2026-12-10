<?php
/**
 * Import / Export: listings to and from a CSV file, and the shared writer the
 * "switch from another plugin" importers use.
 *
 * The CSV columns are plain names (SKU, Title, Categories, Images, Phone, …
 * Monday hours), so a file exported here can be imported again. Lists inside a cell are separated
 * by "|"; a sub-category is written "Parent > Child".
 *
 * Importing: a row whose SKU matches a listing updates it, and a blank cell leaves
 * that detail as it is. Other rows create listings. Photos given as web addresses
 * are fetched afterwards in small batches, so a big file never times out.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Porting {

	const PAGE            = 'pprealestate-import';
	const A_EXPORT        = 'pprealestate_export';
	const A_IMPORT        = 'pprealestate_import';
	const A_PHOTOS        = 'pprealestate_import_photos';
	const SKU_META        = 'ppt_import_sku';
	const SOURCE_META     = '_pprealestate_source';
	const PHOTOS_META     = '_pprealestate_import_photos';
	const PHOTO_URL_META  = '_pprealestate_source_url';
	const GEO_QUEUE_META  = '_pprealestate_import_geo';
	const FAILED_PHOTOS   = 'pprealestate_import_failed_photos';
	const REVIEW_SRC_META = '_pprealestate_source_comment';
	const MAX_ROWS        = 5000;
	const MAX_BYTES       = 10485760; // 10 MB.
	const MAX_PHOTOS      = 20;
	const SEP             = '|';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_' . self::A_EXPORT, array( $this, 'export' ) );
		add_action( 'admin_post_' . self::A_IMPORT, array( $this, 'import' ) );
		add_action( 'admin_post_' . self::A_PHOTOS, array( $this, 'photos_fallback' ) );
		add_action( 'wp_ajax_' . self::A_PHOTOS, array( $this, 'photos_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'post_type' => PPRealEstate_Post_Types::TYPE, 'page' => self::PAGE ), $args ), admin_url( 'edit.php' ) );
	}

	public function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE, __( 'Import / Export', 'premiumpress-real-estate' ), __( 'Import / Export', 'premiumpress-real-estate' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function assets( string $hook ): void {
		if ( false === strpos( $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_script( 'pprealestate-porting', PPREALESTATE_URL . 'assets/js/porting.js', array(), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-porting',
			'pprealestatePorting',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'labels' => array(
					'working' => __( 'Working… please keep this page open.', 'premiumpress-real-estate' ),
					/* translators: %d: how many are left */
					'left'    => __( '%d left…', 'premiumpress-real-estate' ),
					'done'    => __( 'Done.', 'premiumpress-real-estate' ),
					'failed'  => __( 'Something went wrong. Reload the page and press the button again to carry on.', 'premiumpress-real-estate' ),
					'stuck'   => __( 'Nothing more could be done for now. Reloading to show what is left…', 'premiumpress-real-estate' ),
				),
			)
		);
	}

	/* ===== Columns ===== */

	/** @return array<string, string> field => header, in file order */
	public static function columns(): array {
		$cols = array(
			'sku'         => 'SKU',
			'title'       => 'Title',
			'description' => 'Description',
			'categories'  => 'Categories',
			'tags'        => 'Tags',
			'locations'   => 'Locations',
			'images'      => 'Images',
			'status'      => 'Status',
			'featured'    => 'Featured',
			'link'        => 'Link',
		);
		if ( PPRealEstate_Profiles::has_section( 'contact' ) ) {
			$cols += array(
				'phone'   => 'Phone',
				'website' => 'Website',
				'email'   => 'Email',
			);
		}
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			$cols += array(
				'address'  => 'Address',
				'city'     => 'City',
				'region'   => 'State / Region',
				'postcode' => 'ZIP / Postal code',
				'country'  => 'Country',
				'lat'      => 'Latitude',
				'lng'      => 'Longitude',
			);
		}
		if ( PPRealEstate_Profiles::has_section( 'hours' ) ) {
			foreach ( self::day_names() as $day => $name ) {
				$cols[ 'hours_' . $day ] = $name . ' hours';
			}
		}
		foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
			$cols[ 'f_' . $key ] = (string) ( $field['label'] ?? $key );
		}
		return $cols;
	}

	/** @return array<string, string> English day names; headers stay English so files match the themes'. */
	private static function day_names(): array {
		return array(
			'mon' => 'Monday',
			'tue' => 'Tuesday',
			'wed' => 'Wednesday',
			'thu' => 'Thursday',
			'fri' => 'Friday',
			'sat' => 'Saturday',
			'sun' => 'Sunday',
		);
	}

	/** A header as written in a file → our field, or '' when we don't use it. */
	public static function field_for_header( string $header ): string {
		$h = strtolower( trim( preg_replace( '/\s+/', ' ', str_replace( "\xEF\xBB\xBF", '', $header ) ) ) );
		$h = trim( $h, " \t\"'*:" );
		static $aliases = null;
		if ( null === $aliases ) {
			$aliases = array(
				'sku'         => array( 'sku' ),
				'title'       => array( 'title', 'name', 'listing title', 'business name', 'listing name', 'post_title', 'company' ),
				'description' => array( 'description', 'content', 'post_content', 'details', 'about' ),
				'categories'  => array( 'categories', 'category' ),
				'tags'        => array( 'tags', 'tag', 'keywords' ),
				'locations'   => array( 'locations', 'location', 'area', 'neighbourhood', 'neighborhood' ),
				'images'      => array( 'images', 'image', 'photos', 'photo', 'gallery', 'image urls', 'featured image', 'pictures' ),
				'status'      => array( 'status', 'post_status' ),
				'featured'    => array( 'featured', 'is featured' ),
				'link'        => array( 'link', 'permalink', 'listing url', 'listing link' ),
				'phone'       => array( 'phone', 'telephone', 'phone number', 'tel', 'mobile' ),
				'website'     => array( 'website', 'url', 'web', 'site', 'web site', 'homepage' ),
				'email'       => array( 'email', 'e-mail', 'email address' ),
				'address'     => array( 'address', 'street', 'street address', 'address line 1', 'address 1' ),
				'city'        => array( 'city', 'town', 'town / city', 'town/city' ),
				'region'      => array( 'state / region', 'state/region', 'region / state', 'state', 'region', 'county', 'province' ),
				'postcode'    => array( 'zip / postal code', 'postcode / zip', 'zip', 'postcode', 'post code', 'postal code', 'zip code', 'zipcode' ),
				'country'     => array( 'country' ),
				'lat'         => array( 'latitude', 'lat' ),
				'lng'         => array( 'longitude', 'lng', 'lon', 'long' ),
				'hours'       => array( 'opening hours', 'business hours', 'hours', 'working hours', 'opening times', 'hours of operation', 'open hours' ),
			);
			foreach ( self::day_names() as $day => $name ) {
				$n                         = strtolower( $name );
				$aliases[ 'hours_' . $day ] = array( $n . ' hours', $n, $day, 'hours ' . $n, 'opening hours: ' . $n, $n . ' opening hours' );
			}
			foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
				$aliases[ 'f_' . $key ] = array( strtolower( (string) ( $field['label'] ?? $key ) ), strtolower( $key ), strtolower( str_replace( '_', ' ', $key ) ) );
			}
		}
		foreach ( $aliases as $field => $names ) {
			if ( in_array( $h, $names, true ) ) {
				return $field;
			}
		}
		return '';
	}

	/* ===== Export ===== */

	public function export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::A_EXPORT );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="listings-' . gmdate( 'Y-m-d' ) . '.csv"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streams the download to the browser, no file is written.
		$out = fopen( 'php://output', 'w' );
		self::write_csv( $out );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the output stream opened above.
		fclose( $out );
		exit;
	}

	/**
	 * Write every listing (except trashed ones) as CSV.
	 *
	 * @param resource $out
	 */
	public static function write_csv( $out ): int {
		$cols = self::columns();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to the stream passed in.
		fwrite( $out, "\xEF\xBB\xBF" ); // So spreadsheet apps read the file as UTF-8.
		fputcsv( $out, array_values( $cols ), ',', '"', '' );
		$rows = 0;
		$page = 1;
		do {
			$ids = get_posts(
				array(
					'post_type'      => PPRealEstate_Post_Types::TYPE,
					'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future' ),
					'posts_per_page' => 200,
					'paged'          => $page,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$row = self::row_for( (int) $id );
				$line = array();
				foreach ( array_keys( $cols ) as $field ) {
					$line[] = self::csv_safe( $row[ $field ] ?? '' );
				}
				fputcsv( $out, $line, ',', '"', '' );
				++$rows;
			}
			++$page;
		} while ( count( $ids ) === 200 );
		return $rows;
	}

	/** Characters that make a spreadsheet treat a cell as a formula. */
	const FORMULA_START = array( '=', '+', '-', '@', "\t", "\r" );

	/** A cell a spreadsheet would run as a formula gets a leading apostrophe (taken off again on import). */
	private static function csv_safe( string $value ): string {
		return ( '' !== $value && in_array( $value[0], self::FORMULA_START, true ) && ! is_numeric( $value ) ) ? "'" . $value : $value;
	}

	/** Undo csv_safe(): "'+44 20 …" from an export reads back as "+44 20 …". */
	private static function csv_unsafe( string $value ): string {
		return ( strlen( $value ) > 1 && "'" === $value[0] && in_array( $value[1], self::FORMULA_START, true ) ) ? substr( $value, 1 ) : $value;
	}

	/** @return array<string, string> field => cell text for one listing */
	public static function row_for( int $id ): array {
		$post = get_post( $id );
		$sku  = (string) get_post_meta( $id, self::SKU_META, true );
		$row  = array(
			'sku'         => '' !== $sku ? $sku : 'ppt-' . $id,
			'title'       => html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'description' => self::plain( (string) $post->post_content ),
			'categories'  => implode( self::SEP, self::term_paths( $id, PPRealEstate_Post_Types::TAX_CATEGORY ) ),
			'tags'        => implode( self::SEP, self::term_paths( $id, PPRealEstate_Post_Types::TAX_TAG ) ),
			'locations'   => implode( self::SEP, self::term_paths( $id, PPRealEstate_Post_Types::TAX_LOCATION ) ),
			'images'      => implode( self::SEP, array_filter( array_map( 'wp_get_attachment_url', PPRealEstate_Listing::image_ids( $id ) ) ) ),
			'status'      => (string) $post->post_status,
			'featured'    => PPRealEstate_Lifecycle::is_featured( $id ) ? 'yes' : '',
			'link'        => (string) get_permalink( $id ),
		);
		foreach ( array( 'phone', 'website', 'email', 'address', 'city', 'region', 'postcode', 'country', 'lat', 'lng' ) as $key ) {
			$row[ $key ] = (string) get_post_meta( $id, $key, true );
		}
		$hours = PPRealEstate_Meta::hours( $id );
		if ( $hours ) {
			foreach ( array_keys( self::day_names() ) as $day ) {
				$row[ 'hours_' . $day ] = self::day_text( $hours[ $day ] ?? array() );
			}
		}
		foreach ( array_keys( PPRealEstate_Profiles::fields() ) as $key ) {
			$row[ 'f_' . $key ] = (string) get_post_meta( $id, $key, true );
		}
		return $row;
	}

	/** A description as plain text for a spreadsheet cell, paragraphs kept as blank lines. */
	public static function plain( string $content ): string {
		$text = (string) preg_replace( '/<!--.*?-->/s', '', $content );
		$text = (string) preg_replace( '#</p>\s*#i', "\n\n", $text );
		$text = (string) preg_replace( '#<br\s*/?>#i', "\n", $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', $text ) ) );
	}

	/** @return array<int, string> "Parent > Child" names of a listing's terms */
	private static function term_paths( int $id, string $tax ): array {
		$terms = get_the_terms( $id, $tax );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $t ) {
			$names = array( $t->name );
			$p     = (int) $t->parent;
			$guard = 0;
			while ( $p && $guard++ < 10 ) {
				$parent = get_term( $p, $tax );
				if ( ! $parent instanceof WP_Term ) {
					break;
				}
				array_unshift( $names, $parent->name );
				$p = (int) $parent->parent;
			}
			$out[] = html_entity_decode( implode( ' > ', $names ), ENT_QUOTES, 'UTF-8' );
		}
		return $out;
	}

	/** @param array<string, mixed> $d one stored day */
	private static function day_text( array $d ): string {
		if ( empty( $d['open'] ) ) {
			return 'Closed';
		}
		if ( ! empty( $d['h24'] ) ) {
			return 'Open 24 hours';
		}
		$parts = array();
		foreach ( (array) ( $d['ranges'] ?? array() ) as $r ) {
			$parts[] = $r['from'] . '-' . $r['to'];
		}
		return $parts ? implode( ', ', $parts ) : 'Closed';
	}

	/* ===== Import (CSV) ===== */

	public function import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::A_IMPORT );

		$name = isset( $_FILES['ppd_csv']['name'] ) && is_string( $_FILES['ppd_csv']['name'] ) ? sanitize_file_name( $_FILES['ppd_csv']['name'] ) : '';
		$tmp  = isset( $_FILES['ppd_csv']['tmp_name'] ) && is_string( $_FILES['ppd_csv']['tmp_name'] ) ? $_FILES['ppd_csv']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary path set by PHP, validated with is_uploaded_file() below.
		$size = isset( $_FILES['ppd_csv']['size'] ) ? (int) $_FILES['ppd_csv']['size'] : 0;
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) || ! in_array( $ext, array( 'csv', 'txt' ), true ) || $size <= 0 || $size > self::MAX_BYTES ) {
			self::finish( array( 'error' => __( 'Please choose a CSV file of up to 10 MB.', 'premiumpress-real-estate' ) ) );
		}
		// A big file takes a while: give it room, and count category totals once at the end.
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a long admin-only import.
		}
		wp_defer_term_counting( true );
		$report = self::import_file( $tmp );
		wp_defer_term_counting( false );
		self::finish( $report );
	}

	/** Identifies a row without an SKU by its name and town, so importing the same file again updates instead of duplicating. */
	const ROW_META = '_pprealestate_import_row';

	private static function row_key( string $title, string $city ): string {
		$norm = static function ( string $s ): string {
			return trim( (string) preg_replace( '/\s+/', ' ', strtolower( remove_accents( $s ) ) ) );
		};
		return md5( $norm( $title ) . '|' . $norm( $city ) );
	}

	/**
	 * The listing an earlier import made from a row with this name and town, or 0.
	 * Listings already used in this run are skipped, so two same-named rows stay two listings.
	 *
	 * @param array<int, int> $used
	 */
	private static function find_by_row( string $key, array $used ): int {
		$ids = get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => self::ROW_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $ids as $id ) {
			if ( ! in_array( (int) $id, $used, true ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * Import every row of a CSV file.
	 *
	 * @return array<string, mixed> created, updated, skipped, notes, photos
	 */
	public static function import_file( string $path ): array {
		$report = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'notes'   => array(),
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads the uploaded file line by line.
		$fh = fopen( $path, 'r' );
		if ( ! $fh ) {
			$report['error'] = __( 'The file could not be read.', 'premiumpress-real-estate' );
			return $report;
		}
		$first = (string) fgets( $fh );
		$delim = self::delimiter( $first );
		rewind( $fh );
		$head = fgetcsv( $fh, 0, $delim, '"', '' );
		$map  = array();
		foreach ( (array) $head as $i => $h ) {
			$field = self::field_for_header( (string) $h );
			if ( '' !== $field && ! in_array( $field, $map, true ) ) {
				$map[ $i ] = $field;
			}
		}
		if ( ! in_array( 'title', $map, true ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the file opened above.
			fclose( $fh );
			$report['error'] = __( 'The file needs a "Title" (or "Name") column in its first row.', 'premiumpress-real-estate' );
			return $report;
		}
		$line = 1;
		$used = array();
		while ( ( $cells = fgetcsv( $fh, 0, $delim, '"', '' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$line;
			if ( $line - 1 > self::MAX_ROWS ) {
				/* translators: %d: maximum number of rows */
				$report['notes'][] = sprintf( __( 'Stopped after %d rows. Split the file and import the rest separately.', 'premiumpress-real-estate' ), self::MAX_ROWS );
				break;
			}
			if ( array( null ) === $cells || '' === trim( implode( '', array_map( 'strval', $cells ) ) ) ) {
				continue;
			}
			$cell = array();
			foreach ( $map as $i => $field ) {
				$cell[ $field ] = isset( $cells[ $i ] ) ? self::csv_unsafe( trim( (string) $cells[ $i ] ) ) : '';
			}
			$data  = self::data_from_cells( $cell, $line, $report['notes'] );
			$id    = self::find_by_sku( $cell['sku'] ?? '', $cell['link'] ?? '' );
			$key   = '';
			if ( ! $id && '' === ( $cell['sku'] ?? '' ) && '' !== ( $data['title'] ?? '' ) ) {
				$key = self::row_key( (string) $data['title'], (string) ( $cell['city'] ?? '' ) );
				$id  = self::find_by_row( $key, $used );
			}
			if ( isset( $data['content'] ) ) {
				// An unchanged description keeps its formatting; a new or edited one is set as written.
				if ( $id && self::plain( (string) get_post_field( 'post_content', $id ) ) === self::plain( (string) $data['content'] ) ) {
					unset( $data['content'] );
				} elseif ( false === strpos( (string) $data['content'], '<' ) ) {
					$data['content'] = wpautop( (string) $data['content'] );
				}
			}
			if ( ! $id && '' === ( $data['title'] ?? '' ) ) {
				++$report['skipped'];
				/* translators: %d: row number in the file */
				$report['notes'][] = sprintf( __( 'Row %d has no title, so it was skipped.', 'premiumpress-real-estate' ), $line );
				continue;
			}
			$new = self::write_listing( $data, $id );
			if ( ! $new ) {
				++$report['skipped'];
				/* translators: %d: row number in the file */
				$report['notes'][] = sprintf( __( 'Row %d could not be saved.', 'premiumpress-real-estate' ), $line );
				continue;
			}
			$id ? ++$report['updated'] : ++$report['created'];
			$used[] = $new;
			if ( '' !== $key ) {
				update_post_meta( $new, self::ROW_META, $key );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the file opened above.
		fclose( $fh );
		return $report;
	}

	private static function delimiter( string $line ): string {
		$best = ',';
		$most = 0;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			$n = substr_count( $line, $d );
			if ( $n > $most ) {
				$most = $n;
				$best = $d;
			}
		}
		return $best;
	}

	/**
	 * The listing an SKU points at: our stored SKU, or the "ppt-<id>" an export writes.
	 * A "ppt-<id>" only means something on the site that exported it, so when the row's
	 * Link column points at another site it never matches here (the row is added instead).
	 */
	public static function find_by_sku( string $sku, string $link = '' ): int {
		$sku = trim( $sku );
		if ( '' === $sku ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::SKU_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $sku, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( $found ) {
			return (int) $found[0];
		}
		if ( preg_match( '/^ppt-(\d+)$/i', $sku, $m ) && ! self::from_another_site( $link )
			&& PPRealEstate_Post_Types::TYPE === get_post_type( (int) $m[1] ) && 'trash' !== get_post_status( (int) $m[1] ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/** Does a Link cell point somewhere other than this site? Blank means "can't tell", so no. */
	private static function from_another_site( string $link ): bool {
		$link = trim( $link );
		if ( '' === $link ) {
			return false;
		}
		$norm = static function ( string $url ): string {
			$p = wp_parse_url( $url );
			return strtolower( (string) preg_replace( '/^www\./i', '', (string) ( $p['host'] ?? '' ) ) ) . rtrim( (string) ( $p['path'] ?? '' ), '/' );
		};
		$home = $norm( home_url( '/' ) );
		return 0 !== strpos( $norm( $link ) . '/', $home . '/' );
	}

	/**
	 * Cells of one row → the writer's data. Blank cells are left out, so they change nothing.
	 *
	 * @param array<string, string> $c
	 * @param array<int, string>    $notes
	 * @return array<string, mixed>
	 */
	private static function data_from_cells( array $c, int $line, array &$notes ): array {
		$d    = array( 'meta' => array() );
		$has  = static function ( string $k ) use ( $c ): bool {
			return isset( $c[ $k ] ) && '' !== $c[ $k ];
		};
		if ( $has( 'sku' ) ) {
			$d['sku'] = sanitize_text_field( $c['sku'] );
		}
		if ( $has( 'title' ) ) {
			$d['title'] = sanitize_text_field( $c['title'] );
		}
		if ( $has( 'description' ) ) {
			$d['content'] = wp_kses_post( $c['description'] );
		}
		foreach ( array( 'categories', 'tags', 'locations' ) as $k ) {
			if ( $has( $k ) ) {
				$d[ $k ] = self::split_paths( $c[ $k ] );
			}
		}
		if ( $has( 'images' ) ) {
			$d['image_urls'] = array_values( array_filter( array_map( 'esc_url_raw', self::split_list( $c['images'] ) ) ) );
		}
		if ( $has( 'status' ) ) {
			$d['status'] = self::status( $c['status'] );
		}
		if ( $has( 'featured' ) ) {
			$d['featured'] = in_array( strtolower( $c['featured'] ), array( '1', 'yes', 'y', 'true', 'featured' ), true );
		}
		foreach ( array( 'phone', 'website', 'email', 'address', 'city', 'region', 'postcode', 'country' ) as $k ) {
			if ( $has( $k ) ) {
				$d['meta'][ $k ] = $c[ $k ];
			}
		}
		if ( $has( 'lat' ) && $has( 'lng' ) ) {
			$d['lat'] = $c['lat'];
			$d['lng'] = $c['lng'];
		}
		foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
			if ( $has( 'f_' . $key ) ) {
				$d['meta'][ $key ] = $c[ 'f_' . $key ];
			}
		}
		// Opening hours: a whole-week cell, then any day cells on top of it.
		$week = null;
		if ( $has( 'hours' ) ) {
			$week = self::parse_week( $c['hours'] );
			if ( null === $week ) {
				/* translators: %d: row number in the file */
				$notes[] = sprintf( __( 'Row %d: the opening hours could not be read, so they were left as they were.', 'premiumpress-real-estate' ), $line );
			}
		}
		foreach ( array_keys( self::day_names() ) as $day ) {
			if ( ! $has( 'hours_' . $day ) ) {
				continue;
			}
			$parsed = self::parse_day( $c[ 'hours_' . $day ] );
			if ( null === $parsed ) {
				/* translators: 1: row number, 2: day name */
				$notes[] = sprintf( __( 'Row %1$d: the %2$s hours could not be read.', 'premiumpress-real-estate' ), $line, self::day_names()[ $day ] );
				continue;
			}
			$week         = $week ?? array();
			$week[ $day ] = $parsed;
		}
		if ( null !== $week ) {
			$d['hours_days'] = $week;
		}
		return $d;
	}

	private static function status( string $s ): string {
		$s = strtolower( trim( $s ) );
		if ( in_array( $s, array( 'pending', 'pending review', 'awaiting approval' ), true ) ) {
			return 'pending';
		}
		if ( in_array( $s, array( 'draft', 'expired', 'inactive', 'hidden' ), true ) ) {
			return 'draft';
		}
		if ( 'private' === $s ) {
			return 'private';
		}
		return 'publish';
	}

	/** @return array<int, string> */
	private static function split_list( string $cell ): array {
		$sep   = false !== strpos( $cell, self::SEP ) ? self::SEP : ( preg_match( '#https?://#', $cell ) ? ',' : self::SEP );
		$parts = array_map( 'trim', explode( $sep, $cell ) );
		if ( ',' === $sep || 1 === count( $parts ) ) {
			// Image cells are often separated by spaces or new lines too.
			$parts = preg_split( '/[\s,|]+/', $cell );
		}
		return array_values( array_filter( array_map( 'trim', (array) $parts ), 'strlen' ) );
	}

	/** @return array<int, array<int, string>> each "Parent > Child" as a list of names */
	private static function split_paths( string $cell ): array {
		$items = false !== strpos( $cell, self::SEP ) ? explode( self::SEP, $cell ) : explode( ',', $cell );
		$out   = array();
		foreach ( $items as $item ) {
			$names = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', preg_split( '/\s*>\s*/', $item ) ) ), 'strlen' ) );
			if ( $names ) {
				$out[] = $names;
			}
		}
		return $out;
	}

	/* ===== Opening hours in a cell ===== */

	/**
	 * One day's cell: "Closed", "Open 24 hours", "09:00-17:00", "9am - 5pm", "9-12, 13:30-17:30".
	 *
	 * @return array{open:bool, h24:bool, ranges:array<int, array{from:string, to:string}>}|null
	 */
	public static function parse_day( string $cell ): ?array {
		$v = strtolower( trim( $cell ) );
		$v = str_replace( array( '–', '—', ' to ', '−' ), '-', $v );
		if ( '' === $v ) {
			return null;
		}
		if ( preg_match( '/^(closed|close|no|none|-|x|off)$/', $v ) ) {
			return array( 'open' => false, 'h24' => false, 'ranges' => array() );
		}
		if ( preg_match( '#24\s*(hours|hrs|h)|24\s*/\s*7|all day|^00:00\s*-\s*(00:00|24:00|23:59)$#', $v ) ) {
			return array( 'open' => true, 'h24' => true, 'ranges' => array() );
		}
		$ranges = array();
		foreach ( preg_split( '/\s*(?:,|;|&|\band\b|\/)\s*/', $v ) as $piece ) {
			if ( '' === trim( $piece ) ) {
				continue;
			}
			if ( ! preg_match( '/^(.+?)\s*-\s*(.+)$/', trim( $piece ), $m ) ) {
				return null;
			}
			$from = self::clock( $m[1] );
			$to   = self::clock( $m[2], $from );
			if ( '' === $from || '' === $to ) {
				return null;
			}
			$ranges[] = array( 'from' => $from, 'to' => $to );
		}
		return $ranges ? array( 'open' => true, 'h24' => false, 'ranges' => $ranges ) : null;
	}

	/**
	 * "9", "9am", "9:30 pm", "17.30", "0900" → "HH:MM", or ''.
	 * A morning opening with a short closing time below it ("9-5", "10:00-4:00") is read
	 * as closing in the afternoon. A closing time written with a leading zero or in
	 * 24-hour form ("18:00-00:00", "22:00-02:00") is taken as written: past midnight.
	 */
	public static function clock( string $t, string $after = '' ): string {
		$t = strtolower( trim( str_replace( array( '.', ' ' ), array( ':', '' ), $t ) ) );
		$leading_zero = (bool) preg_match( '/^0\d/', $t );
		if ( ! preg_match( '/^(\d{1,2})(?::?(\d{2}))?(am|pm|a|p)?$/', $t, $m ) ) {
			return '';
		}
		$h   = (int) $m[1];
		$min = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$ap  = $m[3] ?? '';
		if ( 'pm' === $ap || 'p' === $ap ) {
			$h = 12 === $h ? 12 : $h + 12;
		} elseif ( ( 'am' === $ap || 'a' === $ap ) && 12 === $h ) {
			$h = 0;
		} elseif ( '' === $ap && '' !== $after && ! $leading_zero && $h >= 1 && $h < 12 && (int) substr( $after, 0, 2 ) < 12
			&& $h * 60 + $min <= (int) substr( $after, 0, 2 ) * 60 + (int) substr( $after, 3, 2 ) ) {
			$h += 12; // "9-5" means 9am to 5pm.
		}
		if ( 24 === $h && 0 === $min ) {
			$h = 0;
		}
		if ( $h > 23 || $min > 59 ) {
			return '';
		}
		return sprintf( '%02d:%02d', $h, $min );
	}

	/**
	 * A whole week in one cell: "Mon-Fri 9:00-17:00; Sat 10-4; Sun closed", or
	 * "Monday: 9 AM–5 PM, Tuesday: …". Days it doesn't mention are closed.
	 *
	 * @return array<string, array<string, mixed>>|null
	 */
	public static function parse_week( string $cell ): ?array {
		$keys  = array_keys( self::day_names() );
		$names = '(mon|tue|wed|thu|fri|sat|sun)[a-z]*';
		$cell  = str_replace( array( '–', '—', '−', "\r" ), array( '-', '-', '-', '' ), $cell );
		$parts = preg_split( '/\s*[;\n]+\s*|,\s*(?=' . $names . ')/i', trim( $cell ) );
		$week  = array();
		foreach ( $keys as $k ) {
			$week[ $k ] = array( 'open' => false, 'h24' => false, 'ranges' => array() );
		}
		$any = false;
		foreach ( (array) $parts as $part ) {
			if ( ! preg_match( '/^' . $names . '(?:\s*[-–]\s*' . $names . ')?\s*:?\s*(.*)$/i', trim( $part ), $m ) ) {
				continue;
			}
			$from = array_search( strtolower( $m[1] ), $keys, true );
			$to   = isset( $m[2] ) && '' !== $m[2] ? array_search( strtolower( $m[2] ), $keys, true ) : $from;
			$day  = self::parse_day( $m[3] ?? '' );
			if ( false === $from || false === $to || null === $day ) {
				continue;
			}
			for ( $i = (int) $from, $n = 0; $n < 7; $i = ( $i + 1 ) % 7, $n++ ) {
				$week[ $keys[ $i ] ] = $day;
				if ( $i === (int) $to ) {
					break;
				}
			}
			$any = true;
		}
		return $any ? $week : null;
	}

	/* ===== The shared writer ===== */

	/**
	 * Create or update one listing. Keys left out of $d are not touched on an update.
	 *
	 * Keys: title, content, excerpt, status, author, date, date_gmt, slug, sku, source,
	 * categories / tags / locations (lists of name paths), meta (field => value),
	 * lat, lng, hours_days (day => {open,h24,ranges}), featured (bool), expires
	 * (unix time; 0 = never), expired (bool), image_ids, image_urls, reviews.
	 *
	 * Imports never send the plugin's emails ("new listing waiting", "your listing is live"):
	 * moving a directory in must not email every owner or the admin once per listing.
	 *
	 * @param array<string, mixed> $d
	 */
	public static function write_listing( array $d, int $id = 0 ): int {
		add_filter( 'pprealestate_send_email', '__return_false', 99 );
		self::$writing = true;
		try {
			return self::write( $d, $id );
		} finally {
			self::$writing = false;
			remove_filter( 'pprealestate_send_email', '__return_false', 99 );
		}
	}

	/**
	 * True while an import writes a listing. The save-time address lookup waits then:
	 * imports look addresses up afterwards, one a second, as the lookup service asks.
	 *
	 * @var bool
	 */
	public static $writing = false;

	/** @param array<string, mixed> $d */
	private static function write( array $d, int $id ): int {
		$post = array( 'post_type' => PPRealEstate_Post_Types::TYPE );
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'status' => 'post_status', 'author' => 'post_author', 'date' => 'post_date', 'date_gmt' => 'post_date_gmt', 'slug' => 'post_name' ) as $k => $col ) {
			if ( isset( $d[ $k ] ) && '' !== $d[ $k ] ) {
				$post[ $col ] = $d[ $k ];
			}
		}
		if ( $id ) {
			$post['ID'] = $id;
			$result     = count( $post ) > 2 ? wp_update_post( wp_slash( $post ), true ) : $id;
		} else {
			$post += array(
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
			);
			$result = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			return 0;
		}
		$id = (int) $result;

		if ( ! empty( $d['sku'] ) && ! preg_match( '/^ppt-' . $id . '$/', (string) $d['sku'] ) ) {
			update_post_meta( $id, self::SKU_META, (string) $d['sku'] );
		}
		if ( ! empty( $d['source'] ) ) {
			update_post_meta( $id, self::SOURCE_META, (string) $d['source'] );
		}
		foreach ( array( 'categories' => PPRealEstate_Post_Types::TAX_CATEGORY, 'tags' => PPRealEstate_Post_Types::TAX_TAG, 'locations' => PPRealEstate_Post_Types::TAX_LOCATION ) as $k => $tax ) {
			if ( empty( $d[ $k ] ) ) {
				continue;
			}
			$ids = array();
			foreach ( (array) $d[ $k ] as $path ) {
				$tid = self::term_path( (array) $path, $tax );
				if ( $tid ) {
					$ids[] = $tid;
				}
			}
			wp_set_object_terms( $id, $ids, $tax );
		}

		$before = PPRealEstate_Listing::address( $id );
		self::write_meta( $id, (array) ( $d['meta'] ?? array() ) );
		$after = PPRealEstate_Listing::address( $id );

		$pinned = false;
		if ( isset( $d['lat'], $d['lng'] ) ) {
			$lat = PPRealEstate_Meta::sanitize_coord( (string) $d['lat'] );
			$lng = PPRealEstate_Meta::sanitize_coord( (string) $d['lng'] );
			if ( '' !== $lat && '' !== $lng && abs( (float) $lat ) <= 90 ) {
				update_post_meta( $id, 'lat', $lat );
				update_post_meta( $id, 'lng', $lng );
				// Keep these coordinates: an address lookup won't replace them.
				update_post_meta( $id, '_pprealestate_geo_for', md5( $after ) );
				$pinned = true;
			}
		}
		// No coordinates given: with address lookup on, find them from the address later, in
		// small batches (the lookup service allows one request a second). A changed address
		// also drops the old map position, which no longer matches it.
		if ( ! $pinned && '' !== $after && PPRealEstate_Geo::lookup_enabled() ) {
			$had = (bool) PPRealEstate_Listing::coords( $id );
			if ( $had && $before !== $after ) {
				delete_post_meta( $id, 'lat' );
				delete_post_meta( $id, 'lng' );
				$had = false;
			}
			if ( ! $had ) {
				update_post_meta( $id, self::GEO_QUEUE_META, '1' );
			}
		}
		if ( isset( $d['hours_days'] ) && is_array( $d['hours_days'] ) ) {
			$current = PPRealEstate_Meta::hours( $id );
			$hours   = PPRealEstate_Meta::sanitize_hours( array_merge( (array) $current, $d['hours_days'] ) );
			if ( PPRealEstate_Meta::any_open( $hours ) ) {
				update_post_meta( $id, PPRealEstate_Meta::HOURS_META, $hours );
			} else {
				delete_post_meta( $id, PPRealEstate_Meta::HOURS_META );
			}
		}
		if ( isset( $d['featured'] ) ) {
			if ( $d['featured'] ) {
				update_post_meta( $id, PPRealEstate_Lifecycle::FEATURED_META, '1' );
			} else {
				delete_post_meta( $id, PPRealEstate_Lifecycle::FEATURED_META );
			}
		}
		if ( isset( $d['expires'] ) ) {
			if ( (int) $d['expires'] > 0 ) {
				update_post_meta( $id, PPRealEstate_Lifecycle::EXPIRES_META, (string) (int) $d['expires'] );
			} else {
				delete_post_meta( $id, PPRealEstate_Lifecycle::EXPIRES_META );
			}
		}
		if ( ! empty( $d['expired'] ) ) {
			update_post_meta( $id, PPRealEstate_Lifecycle::EXPIRED_FLAG, '1' );
		}

		if ( ! empty( $d['image_ids'] ) ) {
			self::attach_images( $id, array_map( 'intval', (array) $d['image_ids'] ), ! empty( $d['copy_images'] ) );
		}
		if ( ! empty( $d['image_urls'] ) ) {
			// Photos already in this site's Media Library are used as they are; only
			// the others are fetched. So re-importing an export never duplicates photos.
			$have   = PPRealEstate_Listing::image_ids( $id );
			$local  = array();
			$remote = array();
			foreach ( (array) $d['image_urls'] as $url ) {
				$aid = attachment_url_to_postid( (string) $url );
				if ( $aid && in_array( $aid, $have, true ) ) {
					continue;
				}
				$parent = $aid ? (int) get_post_field( 'post_parent', $aid ) : -1;
				if ( $aid && ( 0 === $parent || $id === $parent ) ) {
					$local[] = $aid;
				} else {
					$remote[] = (string) $url;
				}
			}
			if ( $local ) {
				self::attach_images( $id, $local );
			}
			if ( $remote ) {
				self::queue_photos( $id, $remote );
			}
		}
		if ( ! empty( $d['reviews'] ) ) {
			self::copy_reviews( $id, (array) $d['reviews'] );
		}
		return $id;
	}

	/** @param array<string, mixed> $meta */
	private static function write_meta( int $id, array $meta ): void {
		$types = array();
		foreach ( PPRealEstate_Meta::contact_fields() + PPRealEstate_Meta::location_fields() as $key => $def ) {
			$types[ $key ] = $def[1];
		}
		$fields = PPRealEstate_Profiles::fields();
		foreach ( $meta as $key => $raw ) {
			$raw = is_array( $raw ) ? implode( ',', $raw ) : trim( (string) $raw );
			if ( isset( $types[ $key ] ) ) {
				$value = 'email' === $types[ $key ] ? sanitize_email( $raw ) : ( 'url' === $types[ $key ] ? esc_url_raw( self::with_scheme( $raw ) ) : sanitize_text_field( $raw ) );
			} elseif ( isset( $fields[ $key ] ) ) {
				$value = PPRealEstate_Meta::sanitize_field( $fields[ $key ], self::loose_option( $fields[ $key ], $raw ) );
				if ( '' !== $value ) {
					// Fields kept as a category-style term (ad type, job type) are stored the theme's way.
					PPRealEstate_Profiles::set_field( $id, (string) $key, (array) $fields[ $key ], $value );
				}
				continue;
			} else {
				continue;
			}
			if ( '' !== $value ) {
				update_post_meta( $id, $key, $value );
			}
		}
	}

	private static function with_scheme( string $url ): string {
		return ( '' !== $url && ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) ? 'https://' . ltrim( $url, '/' ) : $url;
	}

	/**
	 * Match a select / checkbox value to its option ignoring case, so "cash" fills "Cash".
	 *
	 * @param array<string, mixed> $field
	 */
	private static function loose_option( array $field, string $raw ): string {
		$options = PPRealEstate_Profiles::options( $field );
		if ( ! $options ) {
			return $raw;
		}
		$out = array();
		foreach ( preg_split( '/\s*[,|]\s*/', $raw ) as $piece ) {
			foreach ( $options as $key => $label ) {
				// A value may be given as the stored key ("full-time") or its label ("Full-time").
				if ( 0 === strcasecmp( (string) $key, trim( $piece ) ) || 0 === strcasecmp( (string) $label, trim( $piece ) ) ) {
					$out[] = (string) $key;
					break;
				}
			}
		}
		return implode( ',', array_unique( $out ) );
	}

	/**
	 * Find or create a term from its names, top level first ("Food", "Cafés").
	 *
	 * @param array<int, string> $names
	 */
	public static function term_path( array $names, string $tax ): int {
		$parent = 0;
		foreach ( $names as $name ) {
			$name = trim( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$found = get_terms(
				array(
					'taxonomy'   => $tax,
					'name'       => $name,
					'parent'     => $parent,
					'hide_empty' => false,
					'number'     => 1,
					'fields'     => 'ids',
				)
			);
			if ( is_array( $found ) && $found ) {
				$parent = (int) $found[0];
				continue;
			}
			$made = wp_insert_term( $name, $tax, array( 'parent' => $parent ) );
			if ( is_wp_error( $made ) ) {
				$existing = $made->get_error_data( 'term_exists' );
				if ( ! $existing ) {
					return 0;
				}
				$made = array( 'term_id' => (int) $existing );
			}
			$parent = (int) $made['term_id'];
		}
		return $parent;
	}

	/**
	 * Photos already in the media library: attach them to the listing, the first as its main image.
	 *
	 * With $copy, a photo that belongs to another post is copied (a new Media Library item)
	 * rather than moved, so that post keeps its photo.
	 *
	 * @param array<int, int> $ids
	 */
	public static function attach_images( int $id, array $ids, bool $copy = false ): void {
		$order = 0;
		foreach ( array_values( array_unique( array_filter( $ids ) ) ) as $att ) {
			if ( 'attachment' !== get_post_type( $att ) || ! wp_attachment_is_image( $att ) ) {
				continue;
			}
			$parent = (int) get_post_field( 'post_parent', $att );
			if ( $copy && $parent && $parent !== $id ) {
				$att = self::copy_local_file( (string) get_attached_file( $att ), $id );
				if ( ! $att ) {
					continue;
				}
			}
			wp_update_post(
				array(
					'ID'          => $att,
					'post_parent' => $id,
					'menu_order'  => $order++,
				)
			);
			if ( ! has_post_thumbnail( $id ) ) {
				set_post_thumbnail( $id, $att );
			}
		}
	}

	/**
	 * Copy an image already in this site's uploads folder into the Media Library (no download).
	 * Anything outside the uploads folder, or not an image, is ignored. Returns the attachment id or 0.
	 */
	public static function copy_local_file( string $path, int $parent = 0 ): int {
		$up   = wp_get_upload_dir();
		$base = realpath( (string) $up['basedir'] );
		$real = realpath( $path );
		$type = wp_check_filetype( wp_basename( $path ) );
		if ( ! $base || ! $real || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $base ) ) )
			|| empty( $type['type'] ) || 0 !== strpos( (string) $type['type'], 'image/' ) ) {
			return 0;
		}
		$path = $real;
		$tmp  = wp_tempnam( wp_basename( $path ) );
		if ( ! $tmp || ! copy( $path, $tmp ) ) {
			return 0;
		}
		$id = media_handle_sideload(
			array(
				'name'     => wp_basename( $path ),
				'tmp_name' => $tmp,
			),
			$parent
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return (int) $id;
	}

	/** @param array<int, string> $urls */
	public static function queue_photos( int $id, array $urls ): void {
		$have = array();
		foreach ( get_children( array( 'post_parent' => $id, 'post_type' => 'attachment', 'fields' => 'ids' ) ) as $att ) {
			$have[] = (string) get_post_meta( (int) $att, self::PHOTO_URL_META, true );
		}
		$queue = (array) get_post_meta( $id, self::PHOTOS_META, true );
		foreach ( $urls as $url ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' !== $url && preg_match( '#^https?://#i', $url ) && ! in_array( $url, $have, true ) && ! in_array( $url, $queue, true ) ) {
				$queue[] = $url;
			}
		}
		$queue = array_slice( array_values( array_filter( $queue ) ), 0, self::MAX_PHOTOS );
		if ( $queue ) {
			update_post_meta( $id, self::PHOTOS_META, $queue );
		}
	}

	/**
	 * Copy reviews in as the plugin's own (type `review`, meta `rating`). Each is copied once.
	 *
	 * @param array<int, array<string, mixed>> $reviews
	 */
	private static function copy_reviews( int $id, array $reviews ): void {
		$done = array();
		foreach ( get_comments( array( 'post_id' => $id, 'type' => PPRealEstate_Engage::REVIEW_TYPE, 'status' => 'all' ) ) as $c ) {
			$done[] = (string) get_comment_meta( (int) $c->comment_ID, self::REVIEW_SRC_META, true );
		}
		foreach ( $reviews as $r ) {
			$src    = (string) ( $r['source'] ?? '' );
			$rating = (int) round( (float) ( $r['rating'] ?? 0 ) );
			if ( $rating < 1 || $rating > 5 || ( '' !== $src && in_array( $src, $done, true ) ) ) {
				continue;
			}
			wp_insert_comment(
				array(
					'comment_post_ID'      => $id,
					'comment_type'         => PPRealEstate_Engage::REVIEW_TYPE,
					'comment_content'      => sanitize_textarea_field( (string) ( $r['content'] ?? '' ) ),
					'comment_author'       => sanitize_text_field( (string) ( $r['author'] ?? '' ) ),
					'comment_author_email' => sanitize_email( (string) ( $r['email'] ?? '' ) ),
					'user_id'              => (int) ( $r['user_id'] ?? 0 ),
					'comment_date'         => (string) ( $r['date'] ?? current_time( 'mysql' ) ),
					'comment_date_gmt'     => (string) ( $r['date_gmt'] ?? current_time( 'mysql', true ) ),
					'comment_approved'     => ! empty( $r['approved'] ) ? 1 : 0,
					'comment_meta'         => array(
						'rating'              => $rating,
						self::REVIEW_SRC_META => $src,
					),
				)
			);
		}
		PPRealEstate_Engage::sync_rating( $id );
	}

	/* ===== After the import: fetching photos and finding map positions ===== */

	/** Listings still waiting for photos or a map position. */
	public static function photos_left(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a quick count for the import screen.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT m.post_id ) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE m.meta_key IN ( %s, %s ) AND p.post_type = %s AND p.post_status <> 'trash'",
				self::PHOTOS_META,
				self::GEO_QUEUE_META,
				PPRealEstate_Post_Types::TYPE
			)
		);
	}

	/** Only ordinary public http(s) addresses: never this server, a private network or a reserved range. */
	private static function public_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		$host = trim( (string) $parts['host'], '[]' );
		$ips  = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : (array) gethostbynamel( $host );
		if ( function_exists( 'dns_get_record' ) && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
			foreach ( (array) @dns_get_record( $host, DNS_AAAA ) as $rec ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing record is not an error.
				if ( ! empty( $rec['ipv6'] ) ) {
					$ips[] = $rec['ipv6'];
				}
			}
		}
		$ips = array_filter( $ips );
		if ( ! $ips ) {
			return false;
		}
		foreach ( $ips as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Download one image into the Media Library, attached to a listing. Works for image
	 * addresses without a file ending (many photo services): the type is read from the file itself.
	 *
	 * @return int|WP_Error attachment id
	 */
	private static function fetch_image( string $url, int $pid ) {
		if ( ! self::public_url( $url ) ) {
			return new WP_Error( 'ppd_bad_url', __( 'Not a public web address.', 'premiumpress-real-estate' ) );
		}
		$tmp = download_url( $url, 20 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$types = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);
		$mime  = (string) wp_get_image_mime( $tmp );
		if ( ! isset( $types[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'ppd_not_image', __( 'Not an image.', 'premiumpress-real-estate' ) );
		}
		$base = sanitize_file_name( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_FILENAME ) );
		$name = ( '' !== $base ? $base : 'photo' ) . '.' . $types[ $mime ];
		$id   = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$pid
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
		}
		return $id;
	}

	/** Remember a photo address that could not be fetched, to list it on the screen. */
	private static function note_failed_photo( int $pid, string $url ): void {
		$list   = get_option( self::FAILED_PHOTOS, array() );
		$list   = is_array( $list ) ? $list : array();
		$list[] = array( 'post' => $pid, 'url' => $url );
		update_option( self::FAILED_PHOTOS, array_slice( $list, -200 ), false );
	}

	/**
	 * One batch (about 20 seconds): photos for a few listings, then map positions.
	 *
	 * @return array{left:int, fetched:int, failed:int}
	 */
	public static function fetch_photos( int $listings = 3 ): array {
		$out   = array(
			'left'    => 0,
			'fetched' => 0,
			'failed'  => 0,
		);
		$start = time();
		$ids   = get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => $listings,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => self::PHOTOS_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		foreach ( $ids as $pid ) {
			$pid   = (int) $pid;
			$queue = array_values( array_filter( (array) get_post_meta( $pid, self::PHOTOS_META, true ) ) );
			if ( ! $queue ) {
				delete_post_meta( $pid, self::PHOTOS_META ); // Nothing usable left: stop counting it.
				continue;
			}
			while ( $queue && time() - $start < 20 ) {
				$url = (string) array_shift( $queue );
				// Taken off the queue first, so an address that times out the request isn't tried forever.
				if ( $queue ) {
					update_post_meta( $pid, self::PHOTOS_META, $queue );
				} else {
					delete_post_meta( $pid, self::PHOTOS_META );
				}
				$att = self::fetch_image( $url, $pid );
				if ( is_wp_error( $att ) || ! $att ) {
					self::note_failed_photo( $pid, $url );
					++$out['failed'];
				} else {
					update_post_meta( (int) $att, self::PHOTO_URL_META, $url );
					if ( ! has_post_thumbnail( $pid ) ) {
						set_post_thumbnail( $pid, (int) $att );
					}
					++$out['fetched'];
				}
			}
			if ( time() - $start >= 20 ) {
				break;
			}
		}

		// Map positions: one address a second, the lookup service's limit.
		if ( time() - $start < 18 ) {
			$geo = get_posts(
				array(
					'post_type'      => PPRealEstate_Post_Types::TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 15,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_key'       => self::GEO_QUEUE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				)
			);
			foreach ( $geo as $pid ) {
				if ( time() - $start >= 18 ) {
					break;
				}
				$pid = (int) $pid;
				delete_post_meta( $pid, self::GEO_QUEUE_META );
				$address = PPRealEstate_Listing::address( $pid );
				if ( '' === $address || ! PPRealEstate_Geo::lookup_enabled() || PPRealEstate_Listing::coords( $pid ) ) {
					continue; // Nothing to look up any more (or it already has a position).
				}
				$found = PPRealEstate_Geo::geocode( $address );
				if ( $found ) {
					update_post_meta( $pid, 'lat', (string) $found['lat'] );
					update_post_meta( $pid, 'lng', (string) $found['lng'] );
					update_post_meta( $pid, '_pprealestate_geo_for', md5( $address ) );
					++$out['fetched'];
				} else {
					++$out['failed'];
				}
				sleep( 1 );
			}
		}
		$out['left'] = self::photos_left();
		return $out;
	}

	public function photos_ajax(): void {
		check_ajax_referer( self::A_PHOTOS );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( self::fetch_photos() );
	}

	public function photos_fallback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::A_PHOTOS );
		self::fetch_photos();
		wp_safe_redirect( self::url() );
		exit;
	}

	/* ===== Screen ===== */

	/** @param array<string, mixed> $report */
	private static function finish( array $report ): void {
		set_transient( 'pprealestate_import_' . get_current_user_id(), $report, HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'ppd_report' => 1 ) ) );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$post_url = admin_url( 'admin-post.php' );
		PPRealEstate_Admin_UI::open( 'listings', __( 'Import / Export', 'premiumpress-real-estate' ), sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Download your %s as a spreadsheet, or add many at once from one.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) );
		PPRealEstate_Admin_UI::crumb();
		echo '<div class="ppd-porting">';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['ppd_report'] ) ) {
			$report = get_transient( 'pprealestate_import_' . get_current_user_id() );
			if ( is_array( $report ) ) {
				self::render_report( $report );
				delete_transient( 'pprealestate_import_' . get_current_user_id() );
			}
		}

		$left = self::photos_left();
		if ( $left ) {
			echo '<div class="notice notice-info inline"><p>';
			/* translators: %d: number of listings */
			echo esc_html( sprintf( /* translators: 1: number, 2: item name, lowercase (singular or plural to match) */ _n( '%1$d imported %2$s still needs its photos downloaded or its map position looked up.', '%1$d imported %2$s still need their photos downloaded or their map positions looked up.', $left, 'premiumpress-real-estate' ), $left, ( 1 === $left ? PPRealEstate_Profiles::one() : PPRealEstate_Profiles::many() ) ) );
			echo '</p><form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="' . esc_attr( self::A_PHOTOS ) . '">';
			wp_nonce_field( self::A_PHOTOS );
			echo '<p><button type="submit" class="button button-primary" data-ppd-run="' . esc_attr( self::A_PHOTOS ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::A_PHOTOS ) ) . '">' . esc_html__( 'Finish the import', 'premiumpress-real-estate' ) . '</button> <span class="ppd-run-status" role="status"></span></p></form></div>';
		}

		// Photos that could not be downloaded: listed once, so nothing fails silently.
		$failed = get_option( self::FAILED_PHOTOS, array() );
		if ( is_array( $failed ) && $failed && ! $left ) {
			echo '<div class="notice notice-warning inline"><p>';
			/* translators: %d: number of photos */
			echo esc_html( sprintf( _n( '%d photo could not be downloaded. Check the address opens an image, or add the photo to the listing by hand:', '%d photos could not be downloaded. Check each address opens an image, or add the photos to the listings by hand:', count( $failed ), 'premiumpress-real-estate' ), count( $failed ) ) );
			echo '</p><ul class="ul-disc">';
			foreach ( array_slice( $failed, 0, 30 ) as $f ) {
				$pid = (int) ( $f['post'] ?? 0 );
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>: <code>' . esc_html( (string) ( $f['url'] ?? '' ) ) . '</code></li>';
			}
			echo '</ul></div>';
			delete_option( self::FAILED_PHOTOS );
		}

		// Move from another plugin (only shown when one has listings on this site).
		PPRealEstate_Switch::render_section();

		$count = (int) wp_count_posts( PPRealEstate_Post_Types::TYPE )->publish;
		echo '<div class="ppd-a-twocards"><section class="ppd-a-card ppd-a-pad ppd-port-card"><span class="ppd-port-ic">';
		PPRealEstate_Admin_UI::e_icon( 'download', 22 );
		echo '</span><h2 class="ppd-a-h2">' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Download your %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</h2>';
		/* translators: %d: number of listings */
		echo '<p>' . esc_html( sprintf( /* translators: 1: number, 2: item name, lowercase (singular or plural to match) */ _n( 'Save your %1$d %2$s as a spreadsheet you can open in Excel or Google Sheets.', 'Save all %1$d %2$s as a spreadsheet you can open in Excel or Google Sheets.', $count, 'premiumpress-real-estate' ), $count, ( 1 === $count ? PPRealEstate_Profiles::one() : PPRealEstate_Profiles::many() ) ) ) . '</p>';
		echo '<ul class="ppd-port-uses"><li>' . esc_html__( 'Keep a copy as a backup.', 'premiumpress-real-estate' ) . '</li><li>' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Change lots of %s at once, then add the file back on the right to update them.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</li><li>' . esc_html__( 'Move them into a PremiumPress theme later.', 'premiumpress-real-estate' ) . '</li></ul>';
		echo '<form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="' . esc_attr( self::A_EXPORT ) . '">';
		wp_nonce_field( self::A_EXPORT );
		echo '<button type="submit" class="ppd-a-btn ppd-a-btn--primary">';
		PPRealEstate_Admin_UI::e_icon( 'download', 16 );
		echo ' ' . esc_html__( 'Download spreadsheet', 'premiumpress-real-estate' ) . '</button></form></section>';

		echo '<section class="ppd-a-card ppd-a-pad ppd-port-card"><span class="ppd-port-ic">';
		PPRealEstate_Admin_UI::e_icon( 'upload', 22 );
		echo '</span><h2 class="ppd-a-h2">' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Add %s from a spreadsheet', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</h2>';
		echo '<ol class="ppd-port-steps"><li>' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Make a spreadsheet with one %s on each row. Put the column names in the first row; only "Title" is needed.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</li>';
		echo '<li>' . esc_html__( 'Save it as a CSV file (in Excel: File, Save as, CSV).', 'premiumpress-real-estate' ) . '</li>';
		echo '<li>' . esc_html( sprintf( /* translators: 1: plural item name, e.g. listings, jobs, 2: singular item name, e.g. listing, job */ __( 'Choose the file below and click Upload. New rows become new %1$s; rows from a downloaded file update their %2$s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many(), PPRealEstate_Profiles::one() ) ) . '</li></ol>';
		echo '<details class="ppd-columns"><summary>' . esc_html__( 'Columns you can use', 'premiumpress-real-estate' ) . '</summary><p>' . esc_html__( 'Photos: put the pictures\' web addresses in an "Images" column, separated by |. They are copied into your Media Library after the upload.', 'premiumpress-real-estate' ) . '</p><p><code>' . esc_html( implode( ', ', self::columns() ) ) . '</code></p><p>' . ( PPRealEstate_Profiles::has_section( 'hours' ) ? esc_html__( 'Opening hours: one column per day ("Monday hours": 09:00-17:00, 9am-5pm, Closed, Open 24 hours), or one "Opening hours" column for the week (Mon-Fri 9:00-17:00; Sat 10-4; Sun closed).', 'premiumpress-real-estate' ) . ' ' : '' ) . esc_html__( 'Categories and locations: separate several with |, and write a sub-category as Parent > Child.', 'premiumpress-real-estate' ) . '</p></details>';
		echo '<form method="post" action="' . esc_url( $post_url ) . '" enctype="multipart/form-data"><input type="hidden" name="action" value="' . esc_attr( self::A_IMPORT ) . '">';
		wp_nonce_field( self::A_IMPORT );
		echo '<label class="ppd-port-drop" for="ppd-csv"><span class="ppd-port-drop-t">' . esc_html__( 'Choose a CSV file', 'premiumpress-real-estate' ) . '</span><input type="file" id="ppd-csv" name="ppd_csv" accept=".csv,text/csv" required></label>';
		echo '<button type="submit" class="ppd-a-btn ppd-a-btn--primary">';
		PPRealEstate_Admin_UI::e_icon( 'upload', 16 );
		echo ' ' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Upload and add %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</button></form></section></div>';
		echo '</div>';
		PPRealEstate_Admin_UI::close();
	}

	/** @param array<string, mixed> $report */
	public static function render_report( array $report ): void {
		if ( ! empty( $report['error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $report['error'] ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-success inline"><p>';
		echo esc_html(
			sprintf(
				/* translators: 1: listings added, 2: listings updated, 3: rows skipped */
				__( 'Import finished: %1$d added, %2$d updated, %3$d skipped.', 'premiumpress-real-estate' ),
				(int) ( $report['created'] ?? 0 ),
				(int) ( $report['updated'] ?? 0 ),
				(int) ( $report['skipped'] ?? 0 )
			)
		);
		echo '</p>';
		$notes = array_slice( (array) ( $report['notes'] ?? array() ), 0, 30 );
		if ( $notes ) {
			echo '<ul class="ul-disc">';
			foreach ( $notes as $note ) {
				echo '<li>' . esc_html( (string) $note ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}
}
