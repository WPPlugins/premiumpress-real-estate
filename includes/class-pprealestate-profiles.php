<?php
/**
 * Site types ("profiles"). One plugin serves every PremiumPress niche, the way the
 * themes do: a profile sets the labels, the listing fields, which sections apply
 * and which theme the Upgrade screen points to.
 *
 * The chosen site type and field data are stored in the same format as the
 * PremiumPress themes, so a site that upgrades keeps them.
 *
 * Only released profiles are enabled (filter `pprealestate_enabled_profiles`).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Profiles {

	/** Shared with the PremiumPress themes. */
	const OPTION = 'ppt_theme';

	/** @var array<string, array<string, mixed>>|null */
	private static $defs = null;

	/**
	 * Every profile the plugin knows.
	 *
	 * Field types: text, number, select (one option), checkbox (several options,
	 * stored comma-separated like the theme), url. `card` marks fields shown on
	 * listing cards.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$defs ) {
			return self::$defs;
		}

		// Each plugin's own site types, fields, filters and sorts.
		self::$defs = (array) apply_filters( 'pprealestate_profiles', (array) require PPREALESTATE_DIR . 'includes/profile-data.php' );

		return self::$defs;
	}

	/** @return array<int, string> Keys of released profiles, in registry order. */
	public static function enabled(): array {
		$on = (array) apply_filters( 'pprealestate_enabled_profiles', array( PPREALESTATE_PROFILE ) );
		return array_values( array_intersect( array_keys( self::all() ), $on ) );
	}

	/**
	 * The active profile key. The shared option wins when it names an enabled
	 * profile; with a single enabled profile that one is used; otherwise '' until
	 * the site owner chooses.
	 */
	public static function current_key(): string {
		$enabled = self::enabled();
		$saved   = (string) get_option( self::OPTION, '' );
		if ( in_array( $saved, $enabled, true ) ) {
			return $saved;
		}
		if ( 1 === count( $enabled ) ) {
			return $enabled[0];
		}
		return '';
	}

	/** The active profile, falling back to the first enabled one for rendering. */
	public static function current(): array {
		$key = self::current_key();
		if ( '' === $key ) {
			$enabled = self::enabled();
			$key     = $enabled ? $enabled[0] : PPREALESTATE_PROFILE;
		}
		$all = self::all();
		return $all[ $key ] + array( 'key' => $key );
	}

	/** Does the site owner still need to pick a site type? */
	public static function needs_choice(): bool {
		return '' === self::current_key() && count( self::enabled() ) > 1;
	}

	public static function set( string $key ): bool {
		if ( ! in_array( $key, self::enabled(), true ) ) {
			return false;
		}
		update_option( self::OPTION, $key );
		PPRealEstate_Plugin::request_flush();
		return true;
	}

	/**
	 * Record the profile in the shared option, so a later theme upgrade opens in
	 * the same niche. This plugin runs one site type, and only runs when it is in
	 * charge of the site's listings, so its type is the site's type.
	 */
	public static function remember_single(): void {
		$enabled = self::enabled();
		if ( 1 === count( $enabled ) && (string) get_option( self::OPTION, '' ) !== $enabled[0] ) {
			update_option( self::OPTION, $enabled[0] );
		}
	}

	/** The word for the whole site, e.g. "directory" or "job board" (capitalised on request). */
	public static function noun( bool $capital = false ): string {
		$noun = (string) ( self::current()['noun'] ?? __( 'directory', 'premiumpress-real-estate' ) );
		return $capital ? ucfirst( $noun ) : $noun;
	}

	/** One item, e.g. "listing", "ad", "job". */
	public static function one( bool $capital = false ): string {
		$one = (string) self::current()['singular'];
		return $capital ? $one : mb_strtolower( $one );
	}

	/** Several items, e.g. "listings", "ads", "jobs". */
	public static function many( bool $capital = false ): string {
		$many = (string) self::current()['plural'];
		return $capital ? $many : mb_strtolower( $many );
	}

	/** One item with its article, e.g. "a listing", "an ad". */
	public static function a_one( bool $capital = false ): string {
		$a = (string) ( self::current()['a_singular'] ?? '' );
		if ( '' === $a ) {
			/* translators: %s: singular item name, lowercase */
			$a = sprintf( __( 'a %s', 'premiumpress-real-estate' ), self::one() );
		}
		return $capital ? ucfirst( $a ) : $a;
	}

	public static function has_section( string $section ): bool {
		return in_array( $section, (array) self::current()['sections'], true );
	}

	/** @return array<string, array<string, mixed>> */
	public static function fields(): array {
		// The owner's list from Custom Fields once saved, else the site type's own.
		return class_exists( 'PPRealEstate_Fields' ) ? PPRealEstate_Fields::active() : (array) self::current()['fields'];
	}

	/**
	 * Every field key any enabled profile uses — registered for all of them, so
	 * switching profile never hides stored data from the REST API.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all_fields(): array {
		$out = array();
		$all = self::all();
		foreach ( self::enabled() as $key ) {
			$out += (array) $all[ $key ]['fields'];
		}
		// Fields the owner added on Custom Fields.
		if ( class_exists( 'PPRealEstate_Fields' ) ) {
			$out += PPRealEstate_Fields::active();
		}
		return $out;
	}

	/** Upgrade link for the active profile, tagged so our site can see which plugin sent the visit. */
	public static function theme_url( string $anchor = '' ): string {
		$url = add_query_arg(
			array(
				'utm_source'   => PPREALESTATE_UTM,
				'utm_medium'   => 'wp-admin',
				'utm_campaign' => PPREALESTATE_UTM,
				'utm_term'     => 'wp-admin',
			),
			(string) self::current()['theme_url']
		);
		return '' !== $anchor ? $url . '#' . $anchor : $url;
	}

	/** Currency symbol from the site language: £ for en_GB, € for euro locales, else $. */
	public static function currency_symbol(): string {
		$locale = get_locale();
		$symbol = '$';
		if ( 'en_GB' === $locale ) {
			$symbol = '£';
		} elseif ( preg_match( '/^(de|fr|es|it|nl|pt_PT|fi|el|sk|sl|et|lv|lt|ga)(_|$)/', $locale ) ) {
			$symbol = '€';
		}
		return (string) apply_filters( 'pprealestate_currency_symbol', $symbol );
	}

	/**
	 * A field's options as stored value => label. Plain lists store the label itself
	 * (the theme's custom-field style); keyed lists store the theme's own slugs.
	 *
	 * @param array<string, mixed> $field
	 * @return array<string, string>
	 */
	public static function options( array $field ): array {
		$opts = (array) ( $field['options'] ?? array() );
		// A vocabulary the site owner can edit: offer its terms (not the group headings).
		if ( ! empty( $field['tax_options'] ) && ! empty( $field['tax'] ) && taxonomy_exists( (string) $field['tax'] ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => (string) $field['tax'],
					'hide_empty' => false,
					'orderby'    => 'name',
				)
			);
			if ( is_array( $terms ) && $terms ) {
				$parents = array_map( 'intval', wp_list_pluck( $terms, 'parent' ) );
				$opts    = array();
				foreach ( $terms as $term ) {
					if ( ! in_array( (int) $term->term_id, $parents, true ) ) {
						$opts[ (string) $term->slug ] = html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' );
					}
				}
			}
		}
		if ( array_values( $opts ) === $opts ) {
			$opts = array_combine( array_map( 'strval', $opts ), array_map( 'strval', $opts ) );
		}
		return array_map( 'strval', $opts );
	}

	/**
	 * Read a field for a listing. Fields with `tax` are stored as a term of that
	 * taxonomy (the term slug is the value), everything else as post meta.
	 *
	 * @param array<string, mixed> $field
	 */
	public static function get_field( int $post_id, string $key, array $field ): string {
		if ( ! empty( $field['tax'] ) ) {
			$terms = get_the_terms( $post_id, (string) $field['tax'] );
			if ( ! is_array( $terms ) || ! $terms ) {
				return '';
			}
			// Tick-box fields keep every term (comma-separated slugs); others keep one.
			return 'checkbox' === ( $field['type'] ?? '' ) ? implode( ',', wp_list_pluck( $terms, 'slug' ) ) : (string) $terms[0]->slug;
		}
		return (string) get_post_meta( $post_id, $key, true );
	}

	/**
	 * Store a sanitised field value ('' removes it).
	 *
	 * @param array<string, mixed> $field
	 */
	public static function set_field( int $post_id, string $key, array $field, string $value ): void {
		if ( ! empty( $field['tax'] ) ) {
			$tax = (string) $field['tax'];
			if ( ! taxonomy_exists( $tax ) ) {
				return;
			}
			if ( '' === $value ) {
				wp_set_object_terms( $post_id, array(), $tax );
				return;
			}
			$labels = self::options( $field );
			$slugs  = 'checkbox' === ( $field['type'] ?? '' ) ? array_filter( array_map( 'trim', explode( ',', $value ) ) ) : array( $value );
			foreach ( $slugs as $slug ) {
				if ( ! term_exists( $slug, $tax ) ) {
					wp_insert_term( $labels[ $slug ] ?? $slug, $tax, array( 'slug' => $slug ) );
				}
			}
			wp_set_object_terms( $post_id, array_values( $slugs ), $tax );
			return;
		}
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
		/**
		 * A profile field was saved (admin or front end). Niche rules hook in here.
		 */
		do_action( 'pprealestate_field_saved', $post_id, $key, $value );
	}

	/**
	 * A listing's field ready for display. Niche code can reword it through the
	 * `pprealestate_display_field` filter (for example "Free" for a free ad's price).
	 *
	 * @param array<string, mixed> $field
	 */
	public static function display( int $post_id, string $key, array $field ): string {
		$text = self::display_value( $field, self::get_field( $post_id, $key, $field ) );
		return (string) apply_filters( 'pprealestate_display_field', $text, $key, $post_id, $field );
	}

	/**
	 * A field's value ready for display: comma-lists spaced, money prefixed.
	 *
	 * @param array<string, mixed> $field
	 */
	public static function display_value( array $field, string $value ): string {
		$value = trim( $value );
		if ( '' === $value || 'title' === ( $field['type'] ?? '' ) ) {
			return '';
		}
		if ( 'date' === ( $field['type'] ?? '' ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$ts = strtotime( $value . ' 12:00:00' );
			return $ts ? wp_date( (string) get_option( 'date_format' ), $ts ) : $value;
		}
		if ( ! empty( $field['money'] ) && is_numeric( $value ) ) {
			$n = (float) $value;
			return self::currency_symbol() . number_format_i18n( $n, floor( $n ) == $n ? 0 : 2 ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
		}
		if ( 'checkbox' === ( $field['type'] ?? '' ) ) {
			$labels = self::options( $field );
			$shown  = array();
			foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $one ) {
				$shown[] = $labels[ $one ] ?? $one;
			}
			return implode( ', ', $shown );
		}
		if ( 'select' === ( $field['type'] ?? '' ) ) {
			$labels = self::options( $field );
			return $labels[ $value ] ?? $value;
		}
		return $value;
	}
}
