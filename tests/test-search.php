<?php
/**
 * Tests for the content search behind the plus button and the import mapping box.
 *
 * @package MenuNest
 */

declare( strict_types=1 );

/**
 * @covers MenuNest_Search
 */
class MenuNest_Search_Test extends WP_UnitTestCase {

	/**
	 * A shop-like setup: a "product" post type and a "product_cat" taxonomy, as WooCommerce registers them.
	 */
	public function set_up(): void {
		parent::set_up();
		register_post_type(
			'product',
			array(
				'public'            => true,
				'show_in_nav_menus' => true,
				'labels'            => array(
					'name'          => 'Products',
					'singular_name' => 'Product',
				),
			)
		);
		register_taxonomy(
			'product_cat',
			'product',
			array(
				'public'            => true,
				'hierarchical'      => true,
				'show_in_nav_menus' => true,
				'labels'            => array(
					'name'          => 'Product categories',
					'singular_name' => 'Product category',
				),
			)
		);
	}

	public function tear_down(): void {
		unregister_post_type( 'product' );
		unregister_taxonomy( 'product_cat' );
		parent::tear_down();
	}

	/**
	 * Rows as "Kind: Title" strings, easy to assert on.
	 *
	 * @param array<int, array<string, mixed>> $rows Search rows.
	 * @return array<int, string>
	 */
	private function labels( array $rows ): array {
		return array_map(
			static function ( array $row ): string {
				return $row['kind'] . ': ' . $row['title'];
			},
			$rows
		);
	}

	public function test_finds_products_and_product_categories(): void {
		$product = self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => 'Blue Tang',
			)
		);
		$cat     = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Blue Fish',
			)
		);

		$rows = MenuNest_Search::find( 'Blue' );

		$this->assertContains( 'Product: Blue Tang', $this->labels( $rows ) );
		$this->assertContains( 'Product category: Blue Fish', $this->labels( $rows ) );

		$by_title = array_column( $rows, null, 'title' );
		$this->assertSame( 'post_type', $by_title['Blue Tang']['type'] );
		$this->assertSame( 'product', $by_title['Blue Tang']['object'] );
		$this->assertSame( $product, $by_title['Blue Tang']['object_id'] );
		$this->assertSame( 'taxonomy', $by_title['Blue Fish']['type'] );
		$this->assertSame( 'product_cat', $by_title['Blue Fish']['object'] );
		$this->assertSame( $cat, $by_title['Blue Fish']['object_id'] );
	}

	public function test_finds_pages_posts_and_categories(): void {
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Reef care guide',
			)
		);
		self::factory()->post->create( array( 'post_title' => 'Reef news' ) );
		self::factory()->category->create( array( 'name' => 'Reef food' ) );

		$labels = $this->labels( MenuNest_Search::find( 'Reef' ) );

		$this->assertContains( 'Page: Reef care guide', $labels );
		$this->assertContains( 'Post: Reef news', $labels );
		$this->assertContains( 'Category: Reef food', $labels );
	}

	public function test_one_kind_only(): void {
		self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => 'Coral Glue',
			)
		);
		self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Coral',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Coral guide',
			)
		);

		$this->assertSame( array( 'Product: Coral Glue' ), $this->labels( MenuNest_Search::find( 'Coral', 'post_type:product' ) ) );
		$this->assertSame( array( 'Product category: Coral' ), $this->labels( MenuNest_Search::find( 'Coral', 'taxonomy:product_cat' ) ) );
	}

	public function test_unknown_or_hidden_kind_finds_nothing(): void {
		self::factory()->post->create( array( 'post_title' => 'Coral news' ) );
		register_post_type(
			'secret_thing',
			array(
				'public'            => false,
				'show_in_nav_menus' => false,
			)
		);
		self::factory()->post->create(
			array(
				'post_type'  => 'secret_thing',
				'post_title' => 'Coral secret',
			)
		);

		$this->assertSame( array(), MenuNest_Search::find( 'Coral', 'post_type:nope' ) );
		$this->assertSame( array(), MenuNest_Search::find( 'Coral', 'post_type:secret_thing' ) );
		$this->assertSame( array(), MenuNest_Search::find( 'Coral', 'nonsense' ) );
		$this->assertNotContains( 'Coral secret', array_column( MenuNest_Search::find( 'Coral' ), 'title' ) );

		unregister_post_type( 'secret_thing' );
	}

	public function test_needs_two_characters(): void {
		self::factory()->post->create( array( 'post_title' => 'A' ) );
		$this->assertSame( array(), MenuNest_Search::find( 'A' ) );
		$this->assertSame( array(), MenuNest_Search::find( '  ' ) );
	}

	public function test_skips_drafts_and_marks_private_posts(): void {
		// Private posts are only found for users who can read them, like the admins on the Menus screen.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create(
			array(
				'post_title'  => 'Tank draft',
				'post_status' => 'draft',
			)
		);
		self::factory()->post->create(
			array(
				'post_title'  => 'Tank private',
				'post_status' => 'private',
			)
		);

		$rows = array_column( MenuNest_Search::find( 'Tank' ), null, 'title' );

		$this->assertArrayNotHasKey( 'Tank draft', $rows );
		$this->assertSame( 'Private', $rows['Tank private']['detail'] );
	}

	public function test_private_posts_hidden_from_users_who_cannot_read_them(): void {
		// A custom role that may edit menus but not read other people's private posts.
		add_role( 'menu_editor', 'Menu editor', array( 'edit_theme_options' => true ) );
		$author = self::factory()->user->create( array( 'role' => 'administrator' ) );
		self::factory()->post->create(
			array(
				'post_title'  => 'Vault private',
				'post_status' => 'private',
				'post_author' => $author,
			)
		);
		self::factory()->post->create( array( 'post_title' => 'Vault public' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'menu_editor' ) ) );

		$titles = array_column( MenuNest_Search::find( 'Vault' ), 'title' );

		$this->assertContains( 'Vault public', $titles );
		$this->assertNotContains( 'Vault private', $titles );
		remove_role( 'menu_editor' );
	}

	public function test_subcategories_show_their_parents(): void {
		$fish  = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Fish',
			)
		);
		$salt  = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Saltwater',
				'parent'   => $fish,
			)
		);
		$tangs = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Tangs',
				'parent'   => $salt,
			)
		);

		$rows = array_column( MenuNest_Search::find( 'Tangs' ), null, 'object_id' );

		$this->assertSame( 'Fish > Saltwater', $rows[ $tangs ]['detail'] );
		$this->assertSame( '', array_column( MenuNest_Search::find( 'Fish' ), null, 'object_id' )[ $fish ]['detail'] );
	}

	public function test_titles_are_plain_text(): void {
		self::factory()->post->create( array( 'post_title' => 'Rocks &amp; <b>Sand</b>' ) );
		self::factory()->category->create( array( 'name' => 'Rocks & Pebbles' ) );

		$titles = array_column( MenuNest_Search::find( 'Rocks' ), 'title' );

		$this->assertContains( 'Rocks & Sand', $titles );
		$this->assertContains( 'Rocks & Pebbles', $titles );
	}

	public function test_woocommerce_style_labels_are_told_apart(): void {
		// WooCommerce names product categories just "Category", like blog categories.
		register_taxonomy(
			'product_cat',
			'product',
			array(
				'public'            => true,
				'hierarchical'      => true,
				'show_in_nav_menus' => true,
				'labels'            => array(
					'name'          => 'Product categories',
					'singular_name' => 'Category',
				),
			)
		);
		self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Lamps for sale',
			)
		);
		self::factory()->category->create( array( 'name' => 'Lamps news' ) );

		$labels = $this->labels( MenuNest_Search::find( 'Lamps' ) );

		$this->assertContains( 'Product Category: Lamps for sale', $labels );
		$this->assertContains( 'Post Category: Lamps news', $labels );
		$this->assertSame( 'Tag', MenuNest_Search::taxonomy_labels()['post_tag'], 'Names without a clash stay as they are.' );
	}

	public function test_kinds_list_menu_content_types(): void {
		$kinds = MenuNest_Search::kinds();

		$this->assertSame( 'Products', $kinds['post_type:product'] );
		$this->assertSame( 'Product categories', $kinds['taxonomy:product_cat'] );
		$this->assertArrayHasKey( 'post_type:page', $kinds );
		$this->assertArrayHasKey( 'taxonomy:category', $kinds );
		$this->assertArrayNotHasKey( 'post_type:attachment', $kinds );
	}
}
