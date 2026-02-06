<?php
/**
 * Plugin Name: ElasticPress P2P integration
 * Plugin URI: https://github.com/petitphp/elasticpress-p2p
 * Description: Integrate Posts to Posts with ElasticPress
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Clément Boirie
 * Author URI:  https://github.com/petitphp
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: elasticpress-p2p
 * Requires Plugins: posts-to-posts, elasticpress
 */

namespace PetitPhp\ElasticpressP2P;

use ElasticPress\Elasticsearch;
use ElasticPress\Indexable\Post\Post;
use ElasticPress\Indexables;

/**
 * Build P2P mapping.
 *
 * @param array $mapping
 *
 * @return array
 */
function build_p2p_mapping( $mapping ) {

	$p2p_template = array(
		'template_p2p' => array(
			'path_match' => 'p2p.*',
			'mapping'    => array(
				'type'       => 'object',
				'path'       => 'full',
				'properties' => array(
					'p2p_id'   => array(
						'type' => 'long',
					),
					'p2p_from' => array(
						'type' => 'long',
					),
					'p2p_to'   => array(
						'type' => 'long',
					),
				),
			),
		),
	);

	$p2p_meta_template = array(
		'template_p2pmeta' => array(
			'path_match' => 'p2pmeta.*',
			'mapping'    => array(
				'type'       => 'object',
				'path'       => 'full',
				'properties' => array(
					'value'    => array(
						'type'   => 'text',
						'fields' => array(
							'sortable' => array(
								'type'         => 'keyword',
								'ignore_above' => 10922,
								'normalizer'   => 'lowerasciinormalizer',
							),
							'raw'      => array(
								'type'         => 'keyword',
								'ignore_above' => 10922,
							),
						),
					),
					'raw'      => array( /* Left for backwards compat */
						'type'         => 'keyword',
						'ignore_above' => 10922,
					),
					'long'     => array(
						'type' => 'long',
					),
					'double'   => array(
						'type' => 'double',
					),
					'boolean'  => array(
						'type' => 'boolean',
					),
					'date'     => array(
						'type'   => 'date',
						'format' => 'yyyy-MM-dd',
					),
					'datetime' => array(
						'type'   => 'date',
						'format' => 'yyyy-MM-dd HH:mm:ss',
					),
					'time'     => array(
						'type'   => 'date',
						'format' => 'HH:mm:ss',
					),
				),
			),
		),
	);

	// Inject P2P template and property
	if ( version_compare( (string) Elasticsearch::factory()->get_elasticsearch_version(), '7.0', '<' ) ) {
		// P2P template
		$mapping['mappings']['dynamic_templates'][] = $p2p_template;

		// P2P Meta template
		$mapping['mappings']['dynamic_templates'][] = $p2p_meta_template;

		// P2P property
		$mapping['mappings']['post']['properties']['p2p'] = array(
			'type' => 'object',
		);

		// P2P Meta property
		$mapping['mappings']['post']['properties']['p2pmeta'] = array(
			'type' => 'object',
		);
	} else {
		// P2P template - The 7.0 mapping doesn't use the `path` attribute.
		unset( $p2p_template['template_p2p']['mapping']['path'] );
		$mapping['mappings']['dynamic_templates'][] = $p2p_template;

		// P2P template - The 7.0 mapping doesn't use the `path` attribute.
		unset( $p2p_meta_template['template_p2pmeta']['mapping']['path'] );
		$mapping['mappings']['dynamic_templates'][] = $p2p_meta_template;

		// P2P property
		$mapping['mappings']['properties']['p2p'] = array(
			'type' => 'object',
		);

		// P2P Meta property
		$mapping['mappings']['properties']['p2pmeta'] = array(
			'type' => 'object',
		);
	}

	return $mapping;
}

add_filter( 'ep_post_mapping', __NAMESPACE__ . '\\build_p2p_mapping' );

/**
 * Index P2P connections for a post.
 *
 * @param array $post_args
 * @param int $post_id
 *
 * @return array
 */
function index_post_p2p_connections( $post_args, $post_id ) {
	/** Post Indexable @var Post $post_indexable */
	$post_indexable = Indexables::factory()->get( 'post' );
	if ( ! $post_indexable ) {
		return $post_args;
	}

	$post = get_post( $post_id );
	if ( null === $post ) {
		return $post_args;
	}

	$p2p_connections  = get_connections_for_post( $post );
	$post_args['p2p'] = array();
	foreach ( $p2p_connections as $p2p_connection ) {
		/* @var \WP_Query $connected_posts */
		$connected_posts = $p2p_connection->get_connected( $post );
		if ( $connected_posts->have_posts() ) {
			foreach ( $connected_posts->posts as $connected_post ) {
				$metas = p2p_get_meta( $connected_post->p2p_id );

				$post_args['p2p'][ $connected_post->p2p_type ][] = array(
					'p2p_id'   => $connected_post->p2p_id,
					'p2p_from' => $connected_post->p2p_from,
					'p2p_to'   => $connected_post->p2p_to,
				);

				if ( is_array( $metas ) && ! empty( $metas ) ) {
					$clean_metas = $post_indexable->prepare_meta_types( $metas );
					foreach ( $clean_metas as $meta_key => $meta_value ) {
						$post_args['p2pmeta'][ $connected_post->p2p_type ][ $meta_key ][] = $meta_value;
					}
				}
			}
		}
	}

	return $post_args;
}

add_filter( 'ep_post_sync_args', __NAMESPACE__ . '\\index_post_p2p_connections', 10, 2 );

/**
 * Build P2P filter for the ES query.
 *
 * @param array $filters
 * @param array $args
 *
 * @return array
 */
function build_p2p_post_filter( $filters, $args ) {
	if ( empty( $args['connected_type'] ) || empty( $args['post_type'] ) ) {
		return $filters;
	}

	/* @var Post $post_indexable */
	$post_indexable = Indexables::factory()->get( 'post' );

	// Prepare the list of connected items.
	$connected_items = $args['connected_items'];
	if ( ! is_array( $connected_items ) ) {
		$connected_items = array( $connected_items );
	}
	$connected_items = format_connected_items( $connected_items );

	// Get the direction from the query's post_type.
	$connected_type = $args['connected_type'];
	/* @var \P2P_Connection_Type $connection_type */
	$connection_type = \P2P_Connection_Type_Factory::get_instance( $connected_type );
	if ( null === $connection_type ) {
		return $filters;
	}

	$direction = $connection_type->direction_from_types( 'post', $args['post_type'] );
	if ( ! $direction ) {
		return $filters;
	}

	// Reverse the direction
	$direction = 'from' === $direction ? 'to' : 'from';

	$key            = sprintf( 'p2p.%s.p2p_%s', $connected_type, $direction );
	$filters['p2p'] = array(
		'bool' => array(
			'must' => array(
				array(
					'terms' => array(
						$key => $connected_items,
					),
				),
			),
		),
	);

	$p2p_meta_query = array();
	if ( is_array( $args['connected_meta'] ) ) {
		foreach ( $args['connected_meta'] as $meta_key => $meta_value ) {
			if ( is_string( $meta_key ) && 'relation' !== $meta_key ) {
				$p2p_meta_query[] = array(
					'key'   => $meta_key,
					'value' => $meta_value,
				);

				continue;
			}

			$p2p_meta_query[ $meta_key ] = $meta_value;
		}
	}

	if ( ! empty( $p2p_meta_query ) ) {
		$filters['p2pmeta'] = rewrite_meta_query_terms(
			$post_indexable->build_meta_query( $p2p_meta_query ),
			$connected_type
		);
	}

	return $filters;
}

add_filter( 'ep_post_filters', __NAMESPACE__ . '\\build_p2p_post_filter', 10, 2 );

/**
 * Update ES index when a P2P connection is created.
 *
 * @param int $p2p_id
 *
 * @return void
 */
function on_created_connection( $p2p_id ): void {
	$p2p_ids = array( $p2p_id );

	reindex_posts_from_p2p_connections( $p2p_ids );
}

add_action( 'p2p_created_connection', __NAMESPACE__ . '\\on_created_connection' );

/**
 * Update ES index when P2P connections are deleted.
 *
 * @param int[] $p2p_ids
 *
 * @return void
 */
function on_deleted_connections( $p2p_ids ): void {
	reindex_posts_from_p2p_connections( $p2p_ids );
}

add_action( 'p2p_delete_connections', __NAMESPACE__ . '\\on_deleted_connections' );

/**
 * Include P2P data from ES document in post object.
 *
 * Use later to populate properties in the post.
 *
 * @param array $args
 *
 * @return array
 */
function post_object_properties( $args ) {
	$args[] = 'p2p';

	return $args;
}

add_filter( 'ep_search_post_return_args', __NAMESPACE__ . '\\post_object_properties' );

/**
 * Populate Posts 2 Posts (P2P) properties for each post in the result set after an Elasticsearch query.
 *
 * This function ensures that, when Posts 2 Posts (P2P) related query variables are specified
 * in a WP_Query, each returned WP_Post object will have additional "p2p" properties injected.
 * These properties include:
 *   - p2p_id:   The unique P2P connection ID.
 *   - p2p_type: The connection type key.
 *   - p2p_from: The ID of the 'from' post in the connection.
 *   - p2p_to:   The ID of the 'to' post in the connection.
 *
 * Posts are formatted by {@see QueryIntegration::format_hits_as_posts()} before this function runs.
 *
 * @param \WP_Post[] $new_posts The list of posts retrieved from the ES query, as objects.
 * @param array $ep_query The Elasticsearch query arguments.
 * @param \WP_Query $query The original WP_Query object.
 *
 * @return void
 */
function populate_posts_p2p_properties( $new_posts, $ep_query, $query ): void {
	// Ignore custom post fields.
	$field = $query->get( 'fields', '' );
	if ( '' !== $field ) {
		return;
	}

	$post_type       = $query->get( 'post_type' );
	$connected_type  = $query->get( 'connected_type' );
	$connected_items = $query->get( 'connected_items', array() );

	// If the query doesn't contain a P2P query, remove custom `p2p` attribute and return the list.
	if ( empty( $connected_type ) ) {
		foreach ( $new_posts as $new_post ) {
			if ( isset( $new_post->p2p ) ) {
				unset( $new_post->p2p );
			}
		}

		return;
	}

	// Prepare the list of connected items. Use to find the correct connection after.
	if ( ! is_array( $connected_items ) ) {
		$connected_items = array( $connected_items );
	}
	$connected_items = format_connected_items( $connected_items );

	// Get the direction from the query's post_type. Use to find the correct connection after.
	/* @var \P2P_Connection_Type $connection_type */
	$connection_type = \P2P_Connection_Type_Factory::get_instance( $connected_type );
	if ( null === $connection_type ) {
		foreach ( $new_posts as $new_post ) {
			if ( isset( $new_post->p2p ) ) {
				unset( $new_post->p2p );
			}
		}

		return;
	}

	$direction = $connection_type->direction_from_types( 'post', $post_type );
	if ( ! $direction ) {
		return;
	}

	// Reverse the direction.
	$direction = 'from' === $direction ? 'to' : 'from';
	$key       = 'p2p_' . $direction;

	foreach ( $new_posts as $new_post ) {
		// Should not be possible since we queried posts for this connection type.
		if ( ! isset( $new_post->p2p[ $connected_type ] ) ) {
			unset( $new_post->p2p );
			continue;
		}

		// Loop through all connections and find the one for this query.
		foreach ( $new_post->p2p[ $connected_type ] as $connection ) {
			if ( ! in_array( $connection[ $key ], $connected_items, true ) ) {
				continue;
			}

			$new_post->p2p_id   = $connection['p2p_id'];
			$new_post->p2p_from = $connection['p2p_from'];
			$new_post->p2p_to   = $connection['p2p_to'];
			$new_post->p2p_type = $connected_type;
			unset( $new_post->p2p );
			break;
		}
	}
}

add_action( 'ep_wp_query_non_cached_search', __NAMESPACE__ . '\\populate_posts_p2p_properties', 10, 3 );

/**
 * Get P2P connections for a post.
 *
 * @param \WP_Post $post
 *
 * @return \P2P_Connection_Type[]
 */
function get_connections_for_post( \WP_Post $post ): array {
	$ptype = get_post_type( $post );

	return array_filter(
		\P2P_Connection_Type_Factory::get_all_instances(),
		static function ( \P2P_Connection_Type $connection_type ) use ( $ptype ) {
			$contain_ptype = false;
			foreach ( array( 'from', 'to' ) as $direction ) {
				/* @var \P2P_Side $side */
				$side = $connection_type->get_field( 'side', $direction );
				if ( 'post' === $side->get_object_type() ) {
					if ( $ptype === $side->first_post_type() ) {
						$contain_ptype = true;
					}
				}
			}

			return $contain_ptype;
		}
	);
}

/**
 * Format `connected_items` argument as an array of integer.
 *
 * @param array $connected_items
 *
 * @return int[]
 */
function format_connected_items( array $connected_items ): array {
	return array_map(
		static function ( $connected_item ) {
			if ( is_array( $connected_item ) && isset( $connected_item['ID'] ) ) {
				return (int) $connected_item['ID'];
			}

			if ( is_object( $connected_item ) && property_exists( $connected_item, 'ID' ) ) {
				return (int) $connected_item->ID;
			}

			return (int) $connected_item;
		},
		$connected_items
	);
}

/**
 * Reindex posts for each P2P connections.
 *
 * @param int[] $p2p_ids
 *
 * @return void
 */
function reindex_posts_from_p2p_connections( $p2p_ids ): void {
	/** Post Indexable @var Post $post_indexable */
	$post_indexable = Indexables::factory()->get( 'post' );
	if ( ! $post_indexable ) {
		return;
	}

	$posts_to_index = array();
	foreach ( $p2p_ids as $p2p_id ) {
		$p2p_connection = p2p_get_connection( $p2p_id );
		if ( ! $p2p_connection ) {
			continue;
		}

		foreach ( array( 'p2p_from', 'p2p_to' ) as $key ) {
			$posts_to_index[] = $p2p_connection->$key;
		}
	}

	if ( ! empty( $posts_to_index ) ) {
		$post_indexable->bulk_index( $posts_to_index );
	}
}

function rewrite_meta_query_terms( array $meta_query_terms, string $connected_type ): array {
	$out         = array();
	$meta_prefix = sprintf( 'p2pmeta.%s.', $connected_type );
	foreach ( $meta_query_terms as $term => $expr ) {
		if ( str_starts_with( $term, 'meta.' ) ) {
			$term = $meta_prefix . substr( $term, 5 );
		}

		if ( is_array( $expr ) ) {
			$expr = rewrite_meta_query_terms( $expr, $connected_type );
		} elseif ( str_starts_with( $expr, 'meta.' ) ) {
			$expr = $meta_prefix . substr( $expr, 5 );
		}

		$out[ $term ] = $expr;
	}

	return $out;
}
