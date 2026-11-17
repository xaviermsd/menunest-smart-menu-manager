<?php
/**
 * Finds content that can be added to a menu: pages, posts, products, any other
 * public post type, and categories, tags, product categories or any other taxonomy.
 *
 * Used by the plus button on the Menus screen and by the import mapping box.
 *
 * @package MenuNest
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Content search shared by the menu editor and the importer.
 */
final class MenuNest_Search {

	/**
	 * Shortest search that runs. One letter matches far too much on a big shop.
	 */
	const MIN_LENGTH = 2;

	/**
	 * Most results of each kind (posts, terms) in one answer.
	 */
	const LIMIT = 20;

	/**
	 * Post types and taxonomies that can be added to menus, for the "Search in" list.
	 *
	 * Keys look like "post_type:product" or "taxonomy:product_cat".
	 *
	 * @return array<string, string> Key => plural label, for example "Products".
	 */
	public static function kinds(): array {
		$kinds = array();
		foreach ( get_post_types( array( 'show_in_nav_menus' => true ), 'objects' ) as $type ) {
			$kinds[ 'post_type:' . $type->name ] = $type->labels->name;
		}
		foreach ( get_taxonomies( array( 'show_in_nav_menus' => true ), 'objects' ) as $taxonomy ) {
			$kinds[ 'taxonomy:' . $taxonomy->name ] = $taxonomy->labels->name;
		}
		return $kinds;
	}

	/**
	 * Singular names for each taxonomy, made clear when two share a name.
	 *
	 * WooCommerce calls product categories just "Category" and product tags "Tag", the
	 * same as blog categories and tags. Those get the content type in front:
	 * "Product Category" and "Post Category", so results can be told apart.
	 *
	 * @return array<string, string> Taxonomy name => label.
	 */
	public static function taxonomy_labels(): array {
		$taxonomies = get_taxonomies( array( 'show_in_nav_menus' => true ), 'objects' );
		$counts     = array_count_values( array_map( static fn( $tax ) => (string) $tax->labels->singular_name, $taxonomies ) );

		$labels = array();
		foreach ( $taxonomies as $name => $taxonomy ) {
			$label = (string) $taxonomy->labels->singular_name;
			$owner = get_post_type_object( (string) ( $taxonomy->object_type[0] ?? '' ) );
			if ( $counts[ $label ] > 1 && $owner ) {
				/* translators: 1: content type, for example "Product". 2: taxonomy, for example "Category". */
				$label = sprintf( __( '%1$s %2$s', 'menunest-smart-menu-manager' ), $owner->labels->singular_name, $label );
			}
			$labels[ $name ] = $label;
		}
		return $labels;
	}

	/**
	 * Search posts and terms by name.
	 *
	 * @param string $query Text to look for.
	 * @param string $kind  Optional "post_type:NAME" or "taxonomy:NAME" to search one kind only.
	 * @param int    $limit Most results of each kind.
	 * @return array<int, array{type:string, object:string, object_id:int, title:string, kind:string, detail:string}>
	 */
	public static function find( string $query, string $kind = '', int $limit = self::LIMIT ): array {
		$query = trim( $query );
		if ( mb_strlen( $query ) < self::MIN_LENGTH ) {
			return array();
		}

		$post_types = get_post_types( array( 'show_in_nav_menus' => true ), 'objects' );
		$taxonomies = get_taxonomies( array( 'show_in_nav_menus' => true ), 'objects' );

		// Narrow to one kind. An unknown kind finds nothing rather than everything.
		if ( '' !== $kind ) {
			list( $group, $name ) = array_pad( explode( ':', $kind, 2 ), 2, '' );
			$post_types           = 'post_type' === $group && isset( $post_types[ $name ] ) ? array( $name => $post_types[ $name ] ) : array();
			$taxonomies           = 'taxonomy' === $group && isset( $taxonomies[ $name ] ) ? array( $name => $taxonomies[ $name ] ) : array();
		}

		return array_merge(
			self::find_posts( $query, $post_types, $limit ),
			self::find_terms( $query, $taxonomies, $limit )
		);
	}

	/**
	 * Matching posts of the given types.
	 *
	 * @param string                       $query      Text to look for.
	 * @param array<string, \WP_Post_Type> $post_types Types to search.
	 * @param int                          $limit      Most results.
	 * @return array<int, array{type:string, object:string, object_id:int, title:string, kind:string, detail:string}>
	 */
	private static function find_posts( string $query, array $post_types, int $limit ): array {
		if ( ! $post_types ) {
			return array();
		}

		$posts = get_posts(
			array(
				's'                      => $query,
				'post_type'              => array_keys( $post_types ),
				'post_status'            => array( 'publish', 'private' ),
				// Private posts only for users who may read them.
				'perm'                   => 'readable',
				'numberposts'            => $limit,
				'suppress_filters'       => false,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();
		foreach ( $posts as $post ) {
			// The plain title: get_the_title() would add "Private: " in front, and private posts get their own tag below.
			$title  = html_entity_decode( wp_strip_all_tags( (string) apply_filters( 'the_title', $post->post_title, $post->ID ) ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
			$rows[] = array(
				'type'      => 'post_type',
				'object'    => $post->post_type,
				'object_id' => (int) $post->ID,
				'title'     => '' !== $title ? $title : __( '(no title)', 'menunest-smart-menu-manager' ),
				'kind'      => $post_types[ $post->post_type ]->labels->singular_name,
				'detail'    => 'private' === $post->post_status ? __( 'Private', 'menunest-smart-menu-manager' ) : '',
			);
		}
		return $rows;
	}

	/**
	 * Matching terms of the given taxonomies. Subcategories show their parents,
	 * so two "Accessories" categories can be told apart.
	 *
	 * @param string                      $query      Text to look for.
	 * @param array<string, \WP_Taxonomy> $taxonomies Taxonomies to search.
	 * @param int                         $limit      Most results.
	 * @return array<int, array{type:string, object:string, object_id:int, title:string, kind:string, detail:string}>
	 */
	private static function find_terms( string $query, array $taxonomies, int $limit ): array {
		if ( ! $taxonomies ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'               => array_keys( $taxonomies ),
				'name__like'             => $query,
				'hide_empty'             => false,
				'number'                 => $limit,
				'update_term_meta_cache' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$labels = self::taxonomy_labels();
		$rows   = array();
		foreach ( $terms as $term ) {
			$rows[] = array(
				'type'      => 'taxonomy',
				'object'    => $term->taxonomy,
				'object_id' => (int) $term->term_id,
				'title'     => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'kind'      => $labels[ $term->taxonomy ] ?? $taxonomies[ $term->taxonomy ]->labels->singular_name,
				'detail'    => self::term_path( $term ),
			);
		}
		return $rows;
	}

	/**
	 * Names of a term's parents, for example "Fish > Saltwater".
	 *
	 * @param \WP_Term $term Term.
	 * @return string Empty for a top-level term.
	 */
	private static function term_path( \WP_Term $term ): string {
		if ( ! $term->parent ) {
			return '';
		}
		$names = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof \WP_Term ) {
				$names[] = html_entity_decode( $ancestor->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		return implode( ' > ', $names );
	}
}
