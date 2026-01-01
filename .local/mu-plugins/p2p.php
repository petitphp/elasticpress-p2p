<?php
/**
 * Plugin Name: P2P connections
 * Description: Register P2P connection types.
 */

add_action(
	'p2p_init',
	function () {
		p2p_register_connection_type(
			array(
				'name'   => 'posts_to_pages',
				'from'   => 'post',
				'to'     => 'page',
				'fields' => array(
					'count' => array(
						'title' => 'Count',
						'type'  => 'text',
					),
					'role'  => array(
						'title'  => 'Role',
						'type'   => 'select',
						'values' => array( 'engineer', 'support', 'manager' )
					),
				)
			)
		);
	}
);

add_action( 'template_redirect', function () {
	$q = new \WP_Query(
		[
			'post_type'       => 'page',
			'connected_type'  => 'posts_to_pages',
			'connected_items' => 1,
			'ep_integrate'    => true,
		]
	);
} );
