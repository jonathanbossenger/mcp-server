<?php
/**
 * Plugin Name: MCP Server
 * Description: A plugin to enable MCP on this WordPress site.
 * Version: 1.0.0
 */

include __DIR__ . '/vendor/autoload.php';

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Register an ability to set up as a tool
add_action( 'abilities_api_init', 'mcp_server_register_ability');
function mcp_server_register_ability(){
    wp_register_ability( 'mcp-server/create-post', array(
        'label' => __( 'Create Post', 'mcp-server' ),
        'description' => __( 'Creates a new blog post with the provided content', 'mcp-server' ),
        'input_schema' => array(
            'type' => 'object',
            'properties' => array(
                'title' => array(
                    'type' => 'string',
                    'description' => __( 'The title of the post', 'mcp-server' )
                ),
                'content' => array(
                    'type' => 'string',
                    'description' => __( 'The content of the post. Must be valid block editor markup', 'mcp-server' )
                ),
                'status' => array(
                    'type' => 'string',
                    'description' => __( 'The status of the post', 'mcp-server' ),
                    'default' => 'draft',
                    'enum' => array( 'draft', 'publish' )
                )
            ),
            'required' => array( 'title', 'content' )
        ),
        'output_schema' => array(
            'type' => 'object',
            'properties' => array(
                'url' => array(
                    'type' => 'string',
                    'description' => __( 'The URL of the created post', 'mcp-server' )
                )
            )
        ),
        'execute_callback' => 'mcp_server_create_post',
        'permission_callback' => function( $input ) {
            return current_user_can( 'publish_posts' );
        }
    ));
}

/**
 * Callback function to create a post.
 *
 * @param array $input Input data for the post.
 * @return array Result containing post ID and URL.
 */
function mcp_server_create_post( $input ) {
    error_log( print_r( $input, true ) );
    // Validate input
    if ( ! isset( $input['title'], $input['content'] ) ) {
        error_log( 'Invalid input data: ' . print_r( $input, true ) );
        return new WP_Error( 'invalid_input', __( 'Invalid input data', 'mcp-server' ), array( 'status' => 400 ) );
    }
    // Create the post
    $post_data = array(
        'post_title'   => sanitize_text_field( $input['title'] ),
        'post_content' => wp_kses_post( $input['content'] ),
        'post_status'  => isset( $input['status'] ) ? sanitize_text_field( $input['status'] ) : 'draft',
        'post_author'  => get_current_user_id(),
    );
    $post_id = wp_insert_post( $post_data );
    if ( is_wp_error( $post_id ) ) {
        error_log( 'Failed to create post: ' . $post_id->get_error_message() );
        return new WP_Error( 'post_creation_failed', __( 'Failed to create post', 'mcp-server' ), array( 'status' => 500 ) );
    }
    // Return the result
    $result = array(
        'url'     => get_permalink( $post_id ),
    );
    error_log( 'Post created successfully: ' . print_r( $result, true ) );
    return $result;
}

// Get the adapter instance
$adapter = \WP\MCP\Core\McpAdapter::instance();

// Hook into the initialization
add_action('mcp_adapter_init', function( $adapter ) {
    // Server configuration happens here
    $adapter->create_server(
        'ai-experiments',                    // Unique server identifier
        'ai-experiments',                    // REST API namespace
        'mcp',                            // REST API route
        'AI Experiments MCP Server',                  // Server name
        'AI Experiments MCP server',       // Server description
        'v1.0.0',                        // Server version
        [                                 // Transport methods
            \WP\MCP\Transport\Http\RestTransport::class,
        ],
        \WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class, // Error handler
        \WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler::class, // Observability handler
        [ 'mcp-server/create-post' ],         // Abilities to expose as tools
        [],                              // Resources (optional)
        []                               // Prompts (optional)
    );
});