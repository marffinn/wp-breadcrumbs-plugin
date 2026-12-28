<?php
/**
 * Breadcrumb renderer: builds the full WordPress hierarchy and renders
 * a plain, text-only <nav> trail with Schema.org BreadcrumbList microdata.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFB_Renderer {

	/** @var array */
	private $settings;

	/** @var array */
	private $args;

	/** @var array */
	private $crumbs = array();

	public function __construct( $settings, $args = array() ) {
		$this->settings = $settings;
		$this->args     = wp_parse_args( is_array( $args ) ? $args : array(), $settings );
	}

	/**
	 * Main output.
	 */
	public function output() {
		// The front page is the root of the trail; only show it when explicitly allowed.
		if ( is_front_page() && empty( $this->args['show_on_front'] ) ) {
			return '';
		}

		$this->build_crumbs();

		if ( empty( $this->crumbs ) ) {
			return '';
		}

		$html = $this->open_wrapper() . $this->render_list() . '</nav>';

		return apply_filters( 'sfb_output', $html, $this->crumbs, $this->args );
	}

	/**
	 * Build the breadcrumb trail.
	 */
	private function build_crumbs() {
		$this->crumbs = array();

		// Root crumb.
		if ( ! empty( $this->args['show_home'] ) ) {
			$this->add_crumb( $this->args['home_text'], home_url( '/' ), true );
		}

		if ( is_front_page() ) {
			$paged = $this->get_paged();
			if ( $paged > 1 && ! empty( $this->args['show_current'] ) ) {
				$this->add_page_crumb( $paged );
			}
			$this->finalize_crumbs();
			return;
		}

		// Every context adds the linked ancestors and returns the current item.
		$current = $this->build_context();

		if ( $current && ! empty( $this->args['show_current'] ) ) {
			$title = isset( $current['title'] ) ? $current['title'] : '';
			$url   = isset( $current['url'] ) ? $current['url'] : '';
			$paged = $this->get_paged();

			if ( $paged > 1 ) {
				// Paged archives: link the archive itself, then append the page number.
				if ( '' !== $title ) {
					$this->add_crumb( $title, $url );
				}
				$this->add_page_crumb( $paged );
			} else {
				$link = ( ! empty( $this->args['link_current'] ) && ! empty( $url ) ) ? $url : '';
				$this->add_crumb( $title, $link );
			}
		}

		$this->finalize_crumbs();
	}

	/**
	 * Resolve the current request to a trail context.
	 *
	 * @return array|null Array with 'title' and 'url' of the current item, or null.
	 */
	private function build_context() {
		if ( is_home() ) {
			// Blog posts page.
			$posts_page_id = (int) get_option( 'page_for_posts' );
			if ( $posts_page_id ) {
				return array(
					'title' => get_the_title( $posts_page_id ),
					'url'   => get_permalink( $posts_page_id ),
				);
			}
			return null;
		}

		if ( is_singular() ) {
			return $this->build_singular();
		}

		if ( is_category() || is_tag() || is_tax() ) {
			return $this->build_taxonomy();
		}

		if ( is_post_type_archive() ) {
			$post_type = get_queried_object();
			$url       = ( $post_type instanceof WP_Post_Type ) ? get_post_type_archive_link( $post_type->name ) : '';
			return array(
				'title' => post_type_archive_title( '', false ),
				'url'   => $url ? $url : '',
			);
		}

		if ( is_author() ) {
			$author_id = (int) get_queried_object_id();
			return array(
				'title' => get_the_author_meta( 'display_name', $author_id ),
				'url'   => get_author_posts_url( $author_id ),
			);
		}

		if ( is_search() ) {
			return array(
				'title' => sprintf(
					/* translators: %s: search query. */
					__( 'Search results for “%s”', 'starfix-breadcrumbs' ),
					get_search_query()
				),
				'url'   => get_search_link(),
			);
		}

		if ( is_day() || is_month() || is_year() ) {
			return $this->build_date();
		}

		if ( is_404() ) {
			return array(
				'title' => __( 'Page not found', 'starfix-breadcrumbs' ),
				'url'   => '',
			);
		}

		return null;
	}

	/**
	 * Singular post, page, attachment or custom post type.
	 *
	 * @return array|null
	 */
	private function build_singular() {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		if ( 'attachment' === $post->post_type ) {
			return $this->build_attachment( $post );
		}

		$this->add_singular_ancestors( $post );

		return array(
			'title' => get_the_title( $post ),
			'url'   => get_permalink( $post ),
		);
	}

	/**
	 * Add the archive / hierarchy / taxonomy trail that leads to a singular post.
	 *
	 * @param WP_Post $post Post whose ancestors should be added.
	 */
	private function add_singular_ancestors( $post ) {
		$post_type = get_post_type_object( $post->post_type );

		// Archive link for custom post types.
		if ( $post_type && $post_type->has_archive && 'post' !== $post->post_type ) {
			$archive_link = get_post_type_archive_link( $post->post_type );
			if ( $archive_link ) {
				$this->add_crumb( $post_type->labels->name, $archive_link );
			}
		}

		// Hierarchical post types (pages, hierarchical CPTs): walk the ancestor chain.
		if ( $post_type && $post_type->hierarchical ) {
			$ancestors = array_reverse( get_post_ancestors( $post ) );
			foreach ( $ancestors as $ancestor_id ) {
				$this->add_crumb( get_the_title( $ancestor_id ), get_permalink( $ancestor_id ) );
			}
			return;
		}

		// Blog posts: primary category with its full ancestry.
		if ( 'post' === $post->post_type ) {
			$categories = get_the_category( $post->ID );
			if ( ! empty( $categories ) ) {
				$category = $this->get_primary_category( $categories, $post->ID );
				$this->add_term_hierarchy( $category );
			}
			return;
		}

		// Custom post types: trail through the first public taxonomy with terms.
		$taxonomy = $this->get_primary_taxonomy( $post );
		if ( $taxonomy ) {
			$terms = get_the_terms( $post->ID, $taxonomy->name );
			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				$term = reset( $terms );
				$this->add_term_hierarchy( $term );
			}
		}
	}

	/**
	 * Media attachment: parent post hierarchy, then the attachment title.
	 *
	 * @param WP_Post $post Attachment post.
	 * @return array
	 */
	private function build_attachment( $post ) {
		if ( ! empty( $post->post_parent ) ) {
			$parent = get_post( $post->post_parent );
			if ( $parent instanceof WP_Post ) {
				$this->add_singular_ancestors( $parent );
				$this->add_crumb( get_the_title( $parent ), get_permalink( $parent ) );
			}
		} else {
			// Unattached upload: fall back to its own taxonomy trail, if any.
			$taxonomy = $this->get_primary_taxonomy( $post );
			if ( $taxonomy ) {
				$terms = get_the_terms( $post->ID, $taxonomy->name );
				if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
					$term = reset( $terms );
					$this->add_term_hierarchy( $term );
				}
			}
		}

		return array(
			'title' => get_the_title( $post ),
			'url'   => get_permalink( $post ),
		);
	}

	/**
	 * Category, tag or custom taxonomy archive.
	 *
	 * @return array|null
	 */
	private function build_taxonomy() {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return null;
		}

		// Archive link for custom post type taxonomies.
		$taxonomy = get_taxonomy( $term->taxonomy );
		if ( $taxonomy && ! empty( $taxonomy->object_type ) ) {
			foreach ( (array) $taxonomy->object_type as $object_type ) {
				if ( 'post' === $object_type ) {
					continue;
				}
				$post_type = get_post_type_object( $object_type );
				if ( $post_type && $post_type->has_archive ) {
					$archive_link = get_post_type_archive_link( $post_type->name );
					if ( $archive_link ) {
						$this->add_crumb( $post_type->labels->name, $archive_link );
						break;
					}
				}
			}
		}

		// Parent terms only; the queried term becomes the current crumb.
		$this->add_term_hierarchy( $term, false );

		return array(
			'title' => $term->name,
			'url'   => $this->term_link( $term ),
		);
	}

	/**
	 * Date archives: year, month and day.
	 *
	 * @return array|null
	 */
	private function build_date() {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );

		// Plain permalinks (?m=YYYYMMDD) only populate the "m" query var.
		if ( ! $year ) {
			$m = preg_replace( '/[^0-9]/', '', (string) get_query_var( 'm' ) );
			if ( strlen( $m ) >= 4 ) {
				$year = (int) substr( $m, 0, 4 );
			}
			if ( strlen( $m ) >= 6 ) {
				$month = (int) substr( $m, 4, 2 );
			}
			if ( strlen( $m ) >= 8 ) {
				$day = (int) substr( $m, 6, 2 );
			}
		}

		if ( $year < 1 ) {
			return null;
		}

		$month    = max( 1, min( 12, $month ) );
		$day      = max( 1, min( 31, $day ) );
		$datetime = gmmktime( 0, 0, 0, $month, $day, $year );

		if ( is_year() ) {
			return array(
				'title' => date_i18n( 'Y', $datetime ),
				'url'   => get_year_link( $year ),
			);
		}

		$this->add_crumb( date_i18n( 'Y', $datetime ), get_year_link( $year ) );

		if ( is_month() ) {
			return array(
				'title' => date_i18n( 'F Y', $datetime ),
				'url'   => get_month_link( $year, $month ),
			);
		}

		// Day archive.
		$this->add_crumb( date_i18n( 'F Y', $datetime ), get_month_link( $year, $month ) );

		return array(
			'title' => date_i18n( get_option( 'date_format' ), $datetime ),
			'url'   => get_day_link( $year, $month, $day ),
		);
	}

	/**
	 * Get the primary category for a post (Yoast SEO / Rank Math aware).
	 *
	 * @param WP_Term[] $categories Categories assigned to the post.
	 * @param int       $post_id    Post ID.
	 * @return WP_Term|false
	 */
	private function get_primary_category( $categories, $post_id ) {
		$category = null;

		// Yoast SEO.
		if ( class_exists( 'WPSEO_Primary_Term' ) ) {
			$primary    = new WPSEO_Primary_Term( 'category', $post_id );
			$primary_id = $primary->get_primary_term();
			if ( $primary_id ) {
				$term = get_term( $primary_id, 'category' );
				if ( $term && ! is_wp_error( $term ) ) {
					$category = $term;
				}
			}
		}

		// Rank Math.
		if ( ! $category ) {
			$rank_math = get_post_meta( $post_id, 'rank_math_primary_category', true );
			if ( $rank_math ) {
				$term = get_term( $rank_math, 'category' );
				if ( $term && ! is_wp_error( $term ) ) {
					$category = $term;
				}
			}
		}

		if ( ! $category ) {
			$category = reset( $categories );
		}

		return apply_filters( 'sfb_primary_category', $category, $post_id );
	}

	/**
	 * Pick the taxonomy to use for a custom post type crumb.
	 * Prefers hierarchical public taxonomies with assigned terms.
	 *
	 * @param WP_Post $post Post object.
	 * @return WP_Taxonomy|null
	 */
	private function get_primary_taxonomy( $post ) {
		$taxonomies = get_object_taxonomies( $post->post_type, 'objects' );
		$fallback   = null;

		foreach ( $taxonomies as $taxonomy ) {
			if ( empty( $taxonomy->public ) ) {
				continue;
			}

			$terms = get_the_terms( $post->ID, $taxonomy->name );
			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				continue;
			}

			if ( ! empty( $taxonomy->hierarchical ) ) {
				return $taxonomy;
			}

			if ( null === $fallback ) {
				$fallback = $taxonomy;
			}
		}

		return $fallback;
	}

	/**
	 * Add a term and its parents.
	 *
	 * @param WP_Term $term         Term object.
	 * @param bool    $include_self Whether to add the term itself.
	 */
	private function add_term_hierarchy( $term, $include_self = true ) {
		if ( ! $term || is_wp_error( $term ) || ! isset( $term->term_id, $term->taxonomy ) ) {
			return;
		}

		$parents = array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
		foreach ( $parents as $parent_id ) {
			$parent = get_term( $parent_id, $term->taxonomy );
			if ( $parent && ! is_wp_error( $parent ) ) {
				$this->add_crumb( $parent->name, $this->term_link( $parent ) );
			}
		}

		if ( $include_self ) {
			$this->add_crumb( $term->name, $this->term_link( $term ) );
		}
	}

	/**
	 * Safe term link (never returns WP_Error).
	 *
	 * @param WP_Term $term Term object.
	 * @return string
	 */
	private function term_link( $term ) {
		$link = get_term_link( $term );
		return is_wp_error( $link ) ? '' : $link;
	}

	/**
	 * Current page number for paged archives.
	 *
	 * @return int
	 */
	private function get_paged() {
		$paged = (int) get_query_var( 'paged' );
		return max( 1, $paged );
	}

	/**
	 * Add the "Page N" crumb.
	 *
	 * @param int $paged Page number.
	 */
	private function add_page_crumb( $paged ) {
		$this->add_crumb(
			sprintf(
				/* translators: %d: page number. */
				__( 'Page %d', 'starfix-breadcrumbs' ),
				$paged
			),
			''
		);
	}

	/**
	 * Add a single crumb.
	 *
	 * @param string $title   Crumb label.
	 * @param string $url     Crumb URL (empty for plain text).
	 * @param bool   $is_home Whether this is the home crumb.
	 */
	private function add_crumb( $title, $url = '', $is_home = false ) {
		$title = $this->truncate( trim( (string) $title ) );
		if ( '' === $title ) {
			return;
		}

		$this->crumbs[] = array(
			'title'      => $title,
			'url'        => (string) $url,
			'is_home'    => (bool) $is_home,
			'is_current' => false,
		);
	}

	/**
	 * Truncate long titles.
	 *
	 * @param string $text Title.
	 * @return string
	 */
	private function truncate( $text ) {
		$max = isset( $this->args['max_length'] ) ? absint( $this->args['max_length'] ) : 0;
		if ( $max > 0 && mb_strlen( $text ) > $max ) {
			$text = rtrim( mb_substr( $text, 0, $max ) ) . '…';
		}
		return $text;
	}

	/**
	 * Mark the last crumb as current and run the crumbs filter.
	 */
	private function finalize_crumbs() {
		$this->mark_current();

		$this->crumbs = (array) apply_filters( 'sfb_crumbs', $this->crumbs, $this->args );
		$this->crumbs = array_values( array_filter( $this->crumbs, 'is_array' ) );

		$this->mark_current();
	}

	/**
	 * Flag the last crumb as the current one and normalise crumb keys.
	 */
	private function mark_current() {
		$last = count( $this->crumbs ) - 1;
		foreach ( $this->crumbs as $index => &$crumb ) {
			$crumb['title']      = isset( $crumb['title'] ) ? (string) $crumb['title'] : '';
			$crumb['url']        = isset( $crumb['url'] ) ? (string) $crumb['url'] : '';
			$crumb['is_home']    = ! empty( $crumb['is_home'] );
			$crumb['is_current'] = ( $index === $last );
		}
		unset( $crumb );
	}

	/**
	 * Open the <nav> wrapper.
	 */
	private function open_wrapper() {
		$id    = ! empty( $this->args['id'] ) ? ' id="' . esc_attr( $this->args['id'] ) . '"' : '';
		$class = 'sfb-breadcrumbs';
		if ( ! empty( $this->args['class'] ) ) {
			$class .= ' ' . $this->args['class'];
		}

		$schema_attr = '';
		if ( ! empty( $this->args['schema'] ) ) {
			$schema_attr = ' itemscope itemtype="https://schema.org/BreadcrumbList"';
		}

		$layout = isset( $this->args['layout'] ) ? sanitize_html_class( $this->args['layout'] ) : 'plain';
		if ( ! in_array( $layout, array( 'plain', 'pill', 'bar', 'boxed' ), true ) ) { $layout = 'plain'; }
		return '<nav class="' . esc_attr( $class ) . '" data-layout="' . esc_attr( $layout ) . '" data-align="' . esc_attr( isset( $this->args['alignment'] ) ? $this->args['alignment'] : 'left' ) . '"' . $id . ' aria-label="' . esc_attr__( 'Breadcrumb', 'starfix-breadcrumbs' ) . '"' . $schema_attr . '>';
	}

	/**
	 * Render the <ol> list as a plain text trail.
	 */
	private function render_list() {
		$separator = isset( $this->args['separator'] ) ? (string) $this->args['separator'] : '';
		$schema    = ! empty( $this->args['schema'] );
		$total     = count( $this->crumbs );
		$position  = 0;
		$html      = '<ol class="sfb-list">';

		foreach ( $this->crumbs as $crumb ) {
			$position++;
			$is_last = ( $position === $total );
			$title   = isset( $crumb['title'] ) ? $crumb['title'] : '';
			$url     = isset( $crumb['url'] ) ? $crumb['url'] : '';

			$classes = 'sfb-item';
			if ( ! empty( $crumb['is_home'] ) ) {
				$classes .= ' sfb-home';
			}
			if ( $is_last ) {
				$classes .= ' sfb-current';
			}

			$html .= '<li class="' . esc_attr( $classes ) . '"';
			if ( $schema ) {
				$html .= ' itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem"';
			}
			$html .= '>';

			if ( '' !== $url ) {
				$html .= '<a class="sfb-link" href="' . esc_url( $url ) . '"';
				if ( $is_last ) {
					$html .= ' aria-current="page"';
				}
				if ( $schema ) {
					$html .= ' itemprop="item"';
				}
				$html .= '>';
				if ( $schema ) {
					$html .= '<span itemprop="name">' . esc_html( $title ) . '</span>';
				} else {
					$html .= esc_html( $title );
				}
				$html .= '</a>';
			} else {
				$html .= '<span class="sfb-current-text"';
				if ( $is_last ) {
					$html .= ' aria-current="page"';
				}
				if ( $schema ) {
					$html .= ' itemprop="name"';
				}
				$html .= '>' . esc_html( $title ) . '</span>';
			}

			if ( $schema ) {
				$html .= '<meta itemprop="position" content="' . esc_attr( $position ) . '" />';
			}

			// Plain text separator between crumbs (never after the last one).
			if ( ! $is_last && '' !== $separator ) {
				$html .= '<span class="sfb-sep" aria-hidden="true">' . esc_html( $separator ) . '</span>';
			}

			$html .= '</li>';
		}

		$html .= '</ol>';
		return $html;
	}
}
