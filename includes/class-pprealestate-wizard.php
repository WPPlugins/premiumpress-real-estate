<?php
/**
 * First-run setup: site type (only when there is a choice) → what it is about →
 * where → basics → sample content → homepage → done. Every step can be skipped, nothing is pre-ticked that sends
 * data anywhere, and nothing is installed. It ends with links to the new
 * directory — the thing people actually want to see.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Wizard {

	const ACTION = 'pprealestate_wizard';
	const DONE   = 'pprealestate_setup_done';
	/** Set once the homepage question has been answered (yes or no), so it stops being a to-do. */
	const HOME   = 'pprealestate_home_answered';

	/** The niche answer, the town answer and the categories the niche step made. */
	const NICHE       = 'pprealestate_niche';
	const PLACE       = 'pprealestate_home_place';
	const NICHE_TERMS = 'pprealestate_niche_terms';

	/**
	 * The Directory theme's niches (its design groups), each with categories taken
	 * from the theme's own sample listings. "general" is the one the sample
	 * listings belong to.
	 *
	 * @return array<string, array{label:string, text:string, cats:array<int, string>}>
	 */
	public static function niches(): array {
		return (array) ( self::data()['niches'] ?? array() );
	}

	/** This plugin's setup data: niches (from its theme) and which ones the sample content suits. */
	private static function data(): array {
		static $data = null;
		if ( null === $data ) {
			$data = (array) require PPREALESTATE_DIR . 'includes/wizard-data.php';
		}
		return $data;
	}

	/** True when the niche step applies (the business directory site type). */
	private static function has_niches(): bool {
		return (bool) self::niches();
	}

	/** The town chosen in setup, as a Location term id (0 when none or since deleted). */
	public static function home_place(): int {
		$id = (int) get_option( self::PLACE, 0 );
		return $id && get_term( $id, PPRealEstate_Post_Types::TAX_LOCATION ) instanceof WP_Term ? $id : 0;
	}

	/**
	 * Set up the categories for a niche. Categories this step made earlier and
	 * nobody has used yet are removed first, so changing your mind leaves no clutter.
	 */
	private static function apply_niche( string $key ): void {
		$all = self::niches();
		if ( ! isset( $all[ $key ] ) ) {
			return;
		}
		$made = get_option( self::NICHE_TERMS, array() );
		foreach ( is_array( $made ) ? $made : array() as $id ) {
			$t = get_term( (int) $id, PPRealEstate_Post_Types::TAX_CATEGORY );
			if ( $t instanceof WP_Term && 0 === (int) $t->count ) {
				wp_delete_term( (int) $id, PPRealEstate_Post_Types::TAX_CATEGORY );
			}
		}
		$new = array();
		foreach ( $all[ $key ]['cats'] as $name ) {
			if ( term_exists( $name, PPRealEstate_Post_Types::TAX_CATEGORY ) ) {
				continue;
			}
			$r = wp_insert_term( $name, PPRealEstate_Post_Types::TAX_CATEGORY );
			if ( ! is_wp_error( $r ) ) {
				$new[] = (int) $r['term_id'];
			}
		}
		update_option( self::NICHE, $key, false );
		update_option( self::NICHE_TERMS, $new, false );
	}

	/** Save the town as a Location (reusing one with the same name). */
	private static function apply_place( string $name ): void {
		$name = trim( $name );
		if ( '' === $name ) {
			return;
		}
		$found = term_exists( $name, PPRealEstate_Post_Types::TAX_LOCATION );
		$id    = $found ? (int) ( is_array( $found ) ? $found['term_id'] : $found ) : 0;
		if ( ! $id ) {
			$r  = wp_insert_term( $name, PPRealEstate_Post_Types::TAX_LOCATION );
			$id = is_wp_error( $r ) ? 0 : (int) $r['term_id'];
		}
		if ( $id ) {
			update_option( self::PLACE, $id, false );
		}
	}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public static function url( string $step = '' ): string {
		$url = admin_url( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE . '&page=' . PPRealEstate_Settings::SETUP );
		return '' !== $step ? add_query_arg( 'step', $step, $url ) : $url;
	}

	/** @return array<int, string> Steps in order; "type" only when there is a choice. */
	private static function steps(): array {
		$steps = array( 'basics', 'content', 'home', 'design', 'done' );
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			array_unshift( $steps, 'place' );
		}
		if ( self::has_niches() ) {
			array_unshift( $steps, 'niche' );
		}
		if ( count( PPRealEstate_Profiles::enabled() ) > 1 ) {
			array_unshift( $steps, 'type' );
		}
		return $steps;
	}

	private static function next( string $step ): string {
		$steps = self::steps();
		$i     = array_search( $step, $steps, true );
		return false !== $i && isset( $steps[ $i + 1 ] ) ? $steps[ $i + 1 ] : 'done';
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ) );
		}
		check_admin_referer( self::ACTION );
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$skip = ! empty( $_POST['skip'] );

		if ( ! $skip && 'type' === $step ) {
			PPRealEstate_Profiles::set( isset( $_POST['site_type'] ) ? sanitize_key( wp_unslash( $_POST['site_type'] ) ) : '' );
		} elseif ( ! $skip && 'niche' === $step ) {
			self::apply_niche( isset( $_POST['niche'] ) ? sanitize_key( wp_unslash( $_POST['niche'] ) ) : '' );
		} elseif ( ! $skip && 'place' === $step ) {
			self::apply_place( isset( $_POST['place'] ) ? sanitize_text_field( wp_unslash( $_POST['place'] ) ) : '' );
		} elseif ( ! $skip && 'basics' === $step ) {
			$current = PPRealEstate_Settings::get();
			$in      = isset( $_POST['ppd'] ) && is_array( $_POST['ppd'] ) ? wp_unslash( $_POST['ppd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by the settings sanitiser.
			$merged  = array_merge( $current, $in );
			foreach ( array( 'moderate', 'geocode', 'maps', 'emails' ) as $flag ) {
				$merged[ $flag ] = ! empty( $in[ $flag ] );
			}
			update_option( PPRealEstate_Settings::OPTION, ( new PPRealEstate_Settings() )->sanitize( $merged ) );
		} elseif ( 'content' === $step && ! empty( $_POST['remove_samples'] ) ) {
			PPRealEstate_Sample::remove();
		} elseif ( ! $skip && 'content' === $step && self::samples_fit() && ! PPRealEstate_Sample::has_sample() ) {
			PPRealEstate_Sample::import();
		} elseif ( ! $skip && 'design' === $step && isset( $_POST['design'] ) ) {
			PPRealEstate_Design::set( sanitize_key( wp_unslash( $_POST['design'] ) ) );
		} elseif ( 'home' === $step ) {
			if ( ! $skip ) {
				self::use_as_homepage();
			}
			update_option( self::HOME, $skip ? 'no' : 'yes', false );
		}

		$next = self::next( $step );
		if ( 'done' === $next ) {
			update_option( self::DONE, 1 );
		}
		wp_safe_redirect( self::url( $next ) );
		exit;
	}

	/** The sample listings are general local businesses: offer them only for that niche (or no niche chosen). */
	private static function samples_fit(): bool {
		$n = (string) get_option( self::NICHE, '' );
		return ! self::has_niches() || '' === $n || in_array( $n, (array) ( self::data()['samples_fit'] ?? array() ), true );
	}

	/** Where to change the site menu: the Site Editor's Navigation on block themes, Menus otherwise. */
	public static function menu_url(): string {
		return wp_is_block_theme() ? admin_url( 'site-editor.php?p=%2Fnavigation' ) : admin_url( 'nav-menus.php' );
	}

	/** The finish screen's plain next steps, each with where to do it. */
	private static function next_steps(): void {
		$p      = PPRealEstate_Profiles::current();
		$submit = PPRealEstate_Pages::url( 'submit' );
		$items  = array();
		if ( '' !== $submit ) {
			/* translators: %s: plural item name, lowercase */
			$text    = sprintf( __( 'Invite people to add their own %s. Send them this link:', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) );
			$items[] = '<li><span>' . esc_html( $text ) . '</span><span class="ppd-wizard__copy"><input type="text" readonly value="' . esc_attr( $submit ) . '" aria-label="' . esc_attr__( 'Link to the add page', 'premiumpress-real-estate' ) . '" data-ppd-copy-src><button type="button" class="ppd-a-btn ppd-a-btn--sm" data-ppd-copy data-done="' . esc_attr__( 'Copied', 'premiumpress-real-estate' ) . '">' . esc_html__( 'Copy', 'premiumpress-real-estate' ) . '</button></span></li>';
		}
		if ( ! get_option( 'users_can_register' ) ) {
			$items[] = '<li><span>' . esc_html__( 'Visitors can\'t create an account yet, so they can\'t add anything. Tick "Anyone can register" in WordPress\'s General settings.', 'premiumpress-real-estate' ) . '</span><a class="ppd-a-btn ppd-a-btn--sm" href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Open General settings', 'premiumpress-real-estate' ) . '</a></li>';
		}
		$items[] = '<li><span>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Your %s pages are in your site menu. Rename or reorder them there.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</span><a class="ppd-a-btn ppd-a-btn--sm" href="' . esc_url( self::menu_url() ) . '">' . esc_html__( 'Edit the menu', 'premiumpress-real-estate' ) . '</a></li>';
		if ( PPRealEstate_Profiles::has_section( 'location' ) && empty( PPRealEstate_Settings::get()['maps'] ) ) {
			$items[] = '<li><span>' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Show maps on %s and search results.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</span><a class="ppd-a-btn ppd-a-btn--sm" href="' . esc_url( PPRealEstate_Settings::section_url( 'maps' ) ) . '">' . esc_html__( 'Turn on maps', 'premiumpress-real-estate' ) . '</a></li>';
		}
		echo '<h2 class="ppd-wizard__h2">' . esc_html__( 'Next steps', 'premiumpress-real-estate' ) . '</h2><ul class="ppd-wizard__todo">' . wp_kses( implode( '', $items ), self::todo_allowed() ) . '</ul>';
	}

	/** @return array<string, array<string, bool>> */
	private static function todo_allowed(): array {
		return array(
			'li'     => array(),
			'span'   => array( 'class' => true ),
			'a'      => array(
				'class' => true,
				'href'  => true,
			),
			'input'  => array(
				'type'             => true,
				'readonly'         => true,
				'value'            => true,
				'aria-label'       => true,
				'data-ppd-copy-src' => true,
			),
			'button' => array(
				'type'          => true,
				'class'         => true,
				'data-ppd-copy' => true,
				'data-done'     => true,
			),
		);
	}

	/** True when the Directory page is the site's front page. */
	public static function is_homepage(): bool {
		$dir = PPRealEstate_Pages::id( 'directory' );
		return $dir && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $dir;
	}

	/**
	 * Show the Directory page as the front page (WordPress's own Settings ▸ Reading
	 * choice), with a short welcome line above the search the first time.
	 */
	private static function use_as_homepage(): void {
		$dir = PPRealEstate_Pages::id( 'directory' );
		if ( ! $dir ) {
			return;
		}
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $dir );
		$content = (string) get_post_field( 'post_content', $dir );
		if ( false === strpos( $content, 'wp:paragraph' ) ) {
			$p = PPRealEstate_Profiles::current();
			$where = self::home_place() ? get_term( self::home_place(), PPRealEstate_Post_Types::TAX_LOCATION ) : null;
			if ( $where instanceof WP_Term ) {
				/* translators: 1: site name, 2: plural item name, lowercase, 3: town */
				$text = sprintf( __( 'Welcome to %1$s. Find %2$s in %3$s by name, category or place.', 'premiumpress-real-estate' ), get_bloginfo( 'name' ), mb_strtolower( (string) $p['plural'] ), $where->name );
			} else {
				/* translators: 1: site name, 2: plural item name, lowercase */
				$text = sprintf( __( 'Welcome to %1$s. Find %2$s by name, category or place.', 'premiumpress-real-estate' ), get_bloginfo( 'name' ), mb_strtolower( (string) $p['plural'] ) );
			}
			wp_update_post(
				array(
					'ID'           => $dir,
					'post_content' => '<!-- wp:paragraph -->' . "\n" . '<p>' . esc_html( $text ) . '</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n" . $content,
				)
			);
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'pprealestate-admin', PPREALESTATE_URL . 'assets/css/admin.css', array(), PPREALESTATE_VERSION );

		$steps = self::steps();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : $steps[0];
		if ( ! in_array( $step, $steps, true ) ) {
			$step = $steps[0];
		}
		$pos = (int) array_search( $step, $steps, true );
		$p   = PPRealEstate_Profiles::current();

		PPRealEstate_Admin_UI::open( 'settings', __( 'Set up your site', 'premiumpress-real-estate' ), sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'A few plain questions, then your %s is ready.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) );
		echo '<div class="ppd-wizard">';
		/* translators: 1: step number, 2: number of steps */
		echo '<ol class="ppd-wizard__steps" data-title="' . esc_attr( sprintf( __( 'Your setup · %1$d of %2$d', 'premiumpress-real-estate' ), $pos, count( $steps ) - 1 ) ) . '" aria-label="' . esc_attr__( 'Setup steps', 'premiumpress-real-estate' ) . '">';
		$names = array(
			'type'    => __( 'Site type', 'premiumpress-real-estate' ),
			'niche'   => __( 'What it is about', 'premiumpress-real-estate' ),
			'place'   => __( 'Where', 'premiumpress-real-estate' ),
			'basics'  => __( 'Basics', 'premiumpress-real-estate' ),
			'content' => __( 'Sample content', 'premiumpress-real-estate' ),
			'home'    => __( 'Homepage', 'premiumpress-real-estate' ),
			'design'  => __( 'Design', 'premiumpress-real-estate' ),
			'done'    => __( 'Ready', 'premiumpress-real-estate' ),
		);
		foreach ( $steps as $i => $s ) {
			$state = $i < $pos ? 'is-done' : ( $i === $pos ? 'is-current' : '' );
			// Every step can be opened directly; nothing is lost, each step saves on its own.
			printf( '<li class="%1$s"><a href="%4$s"%3$s>%2$s</a></li>', esc_attr( $state ), esc_html( $names[ $s ] ), $i === $pos ? ' aria-current="step"' : '', esc_url( self::url( $s ) ) );
		}
		echo '</ol><div class="ppd-wizard__card">';

		if ( 'done' !== $step ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::ACTION );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="step" value="' . esc_attr( $step ) . '">';
		}

		if ( 'type' === $step ) {
			echo '<h1>' . esc_html__( 'What kind of site are you building?', 'premiumpress-real-estate' ) . '</h1>';
			echo '<p class="ppd-lead">' . esc_html__( 'This sets the wording and the fields on each item. You can change it later in Settings.', 'premiumpress-real-estate' ) . '</p><div class="ppd-types">';
			$all = PPRealEstate_Profiles::all();
			foreach ( PPRealEstate_Profiles::enabled() as $key ) {
				printf(
					'<button type="submit" name="site_type" value="%1$s" class="ppd-type%4$s"><strong>%2$s</strong><span>%3$s</span></button>',
					esc_attr( $key ),
					esc_html( (string) $all[ $key ]['label'] ),
					esc_html( (string) $all[ $key ]['description'] ),
					PPRealEstate_Profiles::current_key() === $key ? ' is-current' : ''
				);
			}
			echo '</div>';
		} elseif ( 'niche' === $step ) {
			$now = (string) get_option( self::NICHE, '' );
			echo '<h1>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'What is your %s about?', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</h1>';
			echo '<p class="ppd-lead">' . esc_html__( 'Pick the closest one and we\'ll add its categories for you. You can rename, add or remove categories any time.', 'premiumpress-real-estate' ) . '</p><div class="ppd-types">';
			foreach ( self::niches() as $key => $n ) {
				printf(
					'<button type="submit" name="niche" value="%1$s" class="ppd-type ppd-type--niche%4$s">%6$s<strong>%2$s</strong><span>%3$s</span><small>%5$s</small></button>',
					esc_attr( $key ),
					esc_html( $n['label'] ),
					esc_html( $n['text'] ),
					$now === $key ? ' is-current' : '',
					esc_html( implode( ', ', array_slice( $n['cats'], 0, 4 ) ) . '…' ),
					file_exists( PPREALESTATE_DIR . 'assets/niches/' . $key . '.webp' ) ? '<img class="ppd-type__icon" src="' . esc_url( PPREALESTATE_URL . 'assets/niches/' . $key . '.webp' ) . '" alt="" width="56" height="56" loading="lazy">' : ''
				);
			}
			echo '</div>';
		} elseif ( 'place' === $step ) {
			$place = self::home_place();
			$term  = $place ? get_term( $place, PPRealEstate_Post_Types::TAX_LOCATION ) : null;
			echo '<h1>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Where is your %s?', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</h1>';
			echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'The town, city or area it covers. It becomes the first location, and new %s start there.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</p>';
			printf(
				'<p><label for="ppd-w-place" class="screen-reader-text">%1$s</label><input type="text" id="ppd-w-place" name="place" class="regular-text" value="%2$s" placeholder="%3$s" maxlength="100" autocomplete="address-level2"></p>',
				esc_html__( 'Town, city or area', 'premiumpress-real-estate' ),
				esc_attr( $term instanceof WP_Term ? $term->name : '' ),
				esc_attr__( 'For example Bristol or Austin', 'premiumpress-real-estate' )
			);
			echo '<p>' . esc_html__( 'Covering more than one place? Add the others later under Taxonomies, Locations.', 'premiumpress-real-estate' ) . '</p>';
		} elseif ( 'basics' === $step ) {
			$s = PPRealEstate_Settings::get();
			echo '<h1>' . esc_html__( 'A few basics', 'premiumpress-real-estate' ) . '</h1>';
			echo '<p class="ppd-lead">' . esc_html__( 'Sensible defaults are already set. Change anything you like — it\'s all in Settings later too.', 'premiumpress-real-estate' ) . '</p>';
			echo '<table class="form-table" role="presentation"><tbody>';
			printf(
				'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="ppd[moderate]" value="1" %2$s> %3$s</label></td></tr>',
				esc_html__( 'Approve new items', 'premiumpress-real-estate' ),
				checked( $s['moderate'], true, false ),
				esc_html__( 'Check items people submit before they go live (recommended)', 'premiumpress-real-estate' )
			);
			printf(
				'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="ppd[emails]" value="1" %2$s> %3$s</label></td></tr>',
				esc_html__( 'Email notifications', 'premiumpress-real-estate' ),
				checked( $s['emails'], true, false ),
				esc_html__( 'Tell me about new submissions, and tell owners when theirs is approved or expiring', 'premiumpress-real-estate' )
			);
			printf(
				'<tr><th scope="row"><label for="ppd-w-duration">%1$s</label></th><td><input type="number" id="ppd-w-duration" name="ppd[duration]" value="%2$d" min="0" max="3650" class="small-text"> %3$s <p class="description">%4$s</p></td></tr>',
				esc_html__( 'Items stay live for', 'premiumpress-real-estate' ),
				(int) $s['duration'],
				esc_html__( 'days', 'premiumpress-real-estate' ),
				esc_html__( '0 = forever.', 'premiumpress-real-estate' )
			);
			if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
				printf(
					'<tr><th scope="row"><label for="ppd-w-units">%1$s</label></th><td><select id="ppd-w-units" name="ppd[units]"><option value="mi" %2$s>%3$s</option><option value="km" %4$s>%5$s</option></select></td></tr>',
					esc_html__( 'Distances in', 'premiumpress-real-estate' ),
					selected( $s['units'], 'mi', false ),
					esc_html__( 'Miles', 'premiumpress-real-estate' ),
					selected( $s['units'], 'km', false ),
					esc_html__( 'Kilometres', 'premiumpress-real-estate' )
				);
				printf(
					'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="ppd[maps]" value="1" %2$s> %3$s</label><p class="description">%4$s</p></td></tr>',
					esc_html__( 'Maps', 'premiumpress-real-estate' ),
					checked( $s['maps'], true, false ),
					esc_html__( 'Show maps', 'premiumpress-real-estate' ),
					esc_html__( 'Map images are loaded from OpenStreetMap\'s servers, which see the visitor\'s IP address. Off unless you tick it.', 'premiumpress-real-estate' )
				);
				printf(
					'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="ppd[geocode]" value="1" %2$s> %3$s</label><p class="description">%4$s</p></td></tr>',
					esc_html__( 'Address lookup', 'premiumpress-real-estate' ),
					checked( $s['geocode'], true, false ),
					esc_html__( 'Find map positions from addresses automatically', 'premiumpress-real-estate' ),
					esc_html__( 'Uses OpenStreetMap\'s free Nominatim service, which receives the address. Off unless you tick it.', 'premiumpress-real-estate' )
				);
			}
			echo '</tbody></table>';
		} elseif ( 'content' === $step ) {
			$many = mb_strtolower( (string) $p['plural'] );
			$n    = count( PPRealEstate_Sample::items() );
			if ( PPRealEstate_Sample::has_sample() ) {
				$have = get_posts(
					array(
						'post_type'      => PPRealEstate_Post_Types::TYPE,
						'post_status'    => 'any',
						'posts_per_page' => 50,
						'meta_key'       => PPRealEstate_Sample::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin only, small.
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				);
				/* translators: %d: number of sample listings */
				echo '<h1>' . esc_html( sprintf( /* translators: 1: number, 2: item name, lowercase (singular or plural to match) */ _n( 'You have %1$d sample %2$s', 'You have %1$d sample %2$s', count( $have ), 'premiumpress-real-estate' ), count( $have ), ( 1 === count( $have ) ? PPRealEstate_Profiles::one() : PPRealEstate_Profiles::many() ) ) ) . '</h1>';
				echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'They were added so you can see how your %s looks. Keep them for now, or remove them if you\'re ready to add your own.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
				echo '<ul class="ppd-wizard__names">';
				foreach ( $have as $sp ) {
					echo '<li>' . esc_html( get_the_title( $sp ) ) . '</li>';
				}
				echo '</ul><p class="ppd-wizard__hint">' . esc_html( sprintf( /* translators: 1: what the site is, capitalised, e.g. Directory, 2: plural item name, e.g. listings, jobs */ __( 'You can also remove them later under Design, %1$s pages. Your own %2$s are never touched.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ), PPRealEstate_Profiles::many() ) ) . '</p>';
			} elseif ( $n && self::samples_fit() ) {
				/* translators: %s: plural item name, lowercase */
				echo '<h1>' . esc_html( sprintf( __( 'Add some sample %s?', 'premiumpress-real-estate' ), $many ) ) . '</h1>';
				/* translators: %d: number of sample items */
				echo '<p class="ppd-lead">' . esc_html( sprintf( translate_nooped_plural( (array) PPRealEstate_Profiles::current()['sample_wizard'], $n, 'premiumpress-real-estate' ), $n ) ) . '</p>';
				echo '<p class="ppd-wizard__hint">' . esc_html( sprintf( /* translators: %s: what the site is, capitalised, e.g. Directory */ __( 'They\'re marked as samples, so you can remove them all in one go later, under Design, %s pages.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ) ) ) . '</p>';
			} else {
				/* translators: %s: plural item name, lowercase */
				echo '<h1>' . esc_html( sprintf( __( 'Sample %s', 'premiumpress-real-estate' ), $many ) ) . '</h1>';
				echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: 1: plural item name, e.g. listings, jobs, 2: what the site is, e.g. directory, job board, 3: singular item name, e.g. listing, job */ __( 'There are no sample %1$s for this kind of %2$s yet. Your categories are ready, so the quickest way to see how it looks is to add your first %3$s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many(), PPRealEstate_Profiles::noun(), PPRealEstate_Profiles::one() ) ) . '</p>';
			}
		} elseif ( 'design' === $step ) {
			echo '<h1>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'How should your %s look?', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</h1>';
			echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Click the one you want. Only your %s pages change, and you can switch any time under Design.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
			PPRealEstate_Design::cards( 'design' );
		} elseif ( 'home' === $step ) {
			$dir = PPRealEstate_Pages::id( 'directory' );
			echo '<h1>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Make the %s your homepage?', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</h1>';
			if ( ! $dir ) {
				echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: 1: what the site is, capitalised, e.g. Directory */ __( 'The %1$s page is missing, so there is nothing to show yet. You can recreate it under Design, %1$s pages.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ) ) ) . '</p>';
			} elseif ( self::is_homepage() ) {
				echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Your %s is already your homepage, so visitors see the search and the cards as soon as they arrive.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
			} else {
				$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
				$now   = $front ? sprintf( /* translators: %s: page title */ __( 'Right now visitors land on your "%s" page.', 'premiumpress-real-estate' ), get_the_title( $front ) ) : __( 'Right now visitors land on your latest blog posts.', 'premiumpress-real-estate' );
				echo '<p class="ppd-lead">' . esc_html( $now . ' ' . sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Show your %s there instead, with its search and cards, so people can start looking straight away.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
				echo '<p>' . esc_html__( 'You can change this any time in WordPress under Settings, Reading.', 'premiumpress-real-estate' ) . '</p>';
			}
		} else {
			$dir = PPRealEstate_Pages::url( 'directory' );
			echo '<h1>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Your %s is ready', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</h1>';
			echo '<p class="ppd-lead">' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Have a look at it, or add your first %s. Anything still to do is listed on your Overview page.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</p><p class="ppd-wizard__next">';
			if ( '' !== $dir ) {
				/* translators: %s: plural item name, lowercase */
				echo '<a class="button button-primary button-hero" href="' . esc_url( $dir ) . '">' . esc_html( sprintf( __( 'View your %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ) ) . '</a> ';
			}
			/* translators: %s: singular item name */
			echo '<a class="button button-hero" href="' . esc_url( PPRealEstate_Admin_Editor::url( 0, array( 'new' => 1 ) ) ) . '">' . esc_html( sprintf( __( 'Add your first %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) ) ) . '</a> ';
			echo '<a class="button button-hero" href="' . esc_url( admin_url( 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE . '&page=' . PPRealEstate_Settings::PAGE ) ) . '">' . esc_html__( 'Settings', 'premiumpress-real-estate' ) . '</a></p>';
			self::next_steps();
			/* translators: %s: theme name, e.g. Directory theme */
			echo '<p class="ppd-wizard__upsell">' . esc_html( sprintf( __( 'Want ready-made designs, paid %1$s and payments? The PremiumPress %2$s uses the same data, so you can switch any time.', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ), (string) $p['theme_name'] ) ) . ' <a href="' . esc_url( PPRealEstate_Profiles::theme_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Take a look', 'premiumpress-real-estate' ) . '</a></p>';
		}

		if ( 'done' !== $step ) {
			echo '<p class="ppd-wizard__actions">';
			if ( 'home' === $step && PPRealEstate_Pages::id( 'directory' ) && ! self::is_homepage() ) {
				echo '<button type="submit" class="button button-primary button-large">' . esc_html__( 'Yes, make it my homepage', 'premiumpress-real-estate' ) . '</button> ';
				echo '<button type="submit" name="skip" value="1" class="button-link">' . esc_html__( 'No, keep my homepage', 'premiumpress-real-estate' ) . '</button>';
			} elseif ( 'home' === $step ) {
				echo '<button type="submit" name="skip" value="1" class="button button-primary button-large">' . esc_html__( 'Continue', 'premiumpress-real-estate' ) . '</button>';
			} elseif ( 'content' === $step && PPRealEstate_Sample::has_sample() ) {
				echo '<button type="submit" name="skip" value="1" class="button button-primary button-large">' . esc_html__( 'Keep them and continue', 'premiumpress-real-estate' ) . '</button> ';
				echo '<button type="submit" name="remove_samples" value="1" class="button-link">' . esc_html__( 'Remove them', 'premiumpress-real-estate' ) . '</button>';
			} elseif ( 'content' === $step && count( PPRealEstate_Sample::items() ) && self::samples_fit() ) {
				/* translators: %d: number of sample listings */
				echo '<button type="submit" class="button button-primary button-large">' . esc_html( sprintf( /* translators: 1: number, 2: plural item name, e.g. listings */ __( 'Add %1$d sample %2$s', 'premiumpress-real-estate' ), count( PPRealEstate_Sample::items() ), PPRealEstate_Profiles::many() ) ) . '</button> ';
				echo '<button type="submit" name="skip" value="1" class="button-link">' . esc_html__( 'No thanks', 'premiumpress-real-estate' ) . '</button>';
			} elseif ( 'content' === $step ) {
				echo '<button type="submit" name="skip" value="1" class="button button-primary button-large">' . esc_html__( 'Continue', 'premiumpress-real-estate' ) . '</button>';
			} else {
				if ( ! in_array( $step, array( 'type', 'niche', 'design' ), true ) ) { // Picking a card is the answer on these.
					echo '<button type="submit" class="button button-primary button-large">' . esc_html__( 'Continue', 'premiumpress-real-estate' ) . '</button> ';
				}
				echo '<button type="submit" name="skip" value="1" class="button-link">' . esc_html__( 'Skip this step', 'premiumpress-real-estate' ) . '</button>';
			}
			echo '</p></form>';
		}
		echo '</div>';
		if ( 'done' !== $step ) {
			echo '<p class="ppd-wizard__exit"><a href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::OVERVIEW ) ) . '">' . esc_html__( 'Exit setup', 'premiumpress-real-estate' ) . '</a></p>';
		}
		echo '</div>';
		PPRealEstate_Admin_UI::close();
	}
}
