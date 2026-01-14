<?php

class ElasticpressP2PTest extends \WP_UnitTestCase {

	const CONNECTION_TYPE = 'posts_to_pages';

	private static $post_one;
	private static $post_two;
	private static $page_one;
	private static $page_two;

	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		/* @var \P2P_Connection_Type $posts_to_pages */
		$posts_to_pages = p2p_register_connection_type( array(
			'name' => self::CONNECTION_TYPE,
			'from' => 'post',
			'to'   => 'page'
		) );
		self::$post_one = $factory->post->create_and_get();
		self::$post_two = $factory->post->create_and_get();
		self::$page_one = $factory->post->create_and_get( array( 'post_type' => 'page' ) );
		self::$page_two = $factory->post->create_and_get( array( 'post_type' => 'page' ) );

		$posts_to_pages->connect( self::$post_one, self::$page_one );
		$posts_to_pages->connect( self::$post_one, self::$page_two );
		$posts_to_pages->connect( self::$post_two, self::$page_two );
	}

	/**
	 * @return void
	 */
	public function test_p2p_post_mapping() {
		$mapping = \ElasticPress\Indexables::factory()->get( 'post' )->generate_mapping();

		$this->assertArrayHasKey( 'p2p', $mapping['mappings']['properties'] );
	}

	/**
	 * @return void
	 */
	public function test_post_index() {
		$doc = \ElasticPress\Indexables::factory()->get( 'post' )->prepare_document( self::$post_one );

		$this->assertArrayHasKey( 'p2p', $doc, 'Assert that the document has a p2p property' );
		$this->assertArrayHasKey( self::CONNECTION_TYPE, $doc['p2p'], 'Assert that the document has a p2p property for the connection type' );
		$this->assertCount( 2, $doc['p2p'][ self::CONNECTION_TYPE ], 'Assert that the document has 2 p2p connections for the connection type' );
	}

	public function test_query_post_filters() {
		$query = new \WP_Query();
		$query->set( 'post_type', array( 'page' ) );
		$query->set( 'connected_type', self::CONNECTION_TYPE );
		$query->set( 'connected_items', array( self::$post_one ) );
		$query->set( 'ep_integrate', true );

		$query_vars = $query->query_vars;

		$doc = \ElasticPress\Indexables::factory()->get( 'post' )->format_args( $query_vars, $query );
		var_dump( $doc );die;
	}
}