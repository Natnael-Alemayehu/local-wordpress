<?php
/**
 * Plugin Name: Radial Reserve - Tire Inventory API
 * Description: Secure read-only REST API exposing tire inventory to partner wholeselers.
 * Version: 1.0.0
 * Author: Nate
 */

if (!defined('ABSPATH')) {
    exit;
}

// Configuration
define('RADIAL_API_KEY', 'radial-partner-key-2024');


// Custom POST Type
function radial_register_cpt(): void {
    register_post_type('tire-inventory', [
        'labels' => [
            'name' => 'Tire Inventory',
            'singular_name' => 'Tire',
            'add_new_item' => 'Add New Tire',
            'edit_item' => 'Edit Tire', 
            'search_items' => 'Search Tires',
            'not_found' => 'No tires found.',
            'not_found_in_trash' => 'No tires found in trash.',
        ],
        'public' => false,
        'show_ui' => true,
        'show_in_rest' => true,
        'rest_base' => 'tire-inventory',
        'supports' => ['title'],
        'menu_icon' => 'dashicons-car', 
        'has_archive' => false,
    ]);
}

add_action('init', 'radial_register_cpt');


// REST API FIELD REGISTRATION
function radial_register_api_fields(): void {
    $fields = [
        'tire_sku' => 'string',
        'tire_size' => 'string',
        'tire_unit_price' => 'number',
        'tire_stock_count' => 'integer',
    ];

    foreach( $fields as $field_name => $field_type ) {
        register_rest_field(
            'tire-inventory',
            $field_name,
            [
                'get_callback' => function($object) use ($field_name, $field_type) {
                    $value = get_post_meta( $object['id'], $field_name, true );
                    return match($field_type) {
                        'integer' => (int) $value,
                        'number' => (float) $value,
                        default => $value,
                    };
                },
                'update_callback' => function($value, $object) use ($field_name, $field_type) {
                    $clean = match ($field_type) {
                        'integer' => absint($value),
                        'number' => (float) sanitize_text_field($value),
                        default => sanitize_text_field($value),
                    };
                    update_post_meta($object -> ID, $field_name, $clean);
                },
                'schema' => [
                    'type' => $field_type,
                    'context' => ['view', 'edit'],
                ],
            ]
        );
    }
}


// CSV import
function radial_import_csv(): void {
    $csv_path = plugin_dir_path(__FILE__) . 'tire-inventory.csv';

    // stop if the csv file doesn't exist
    if(!file_exists($csv_path)) {
        return;
    }

    // fopen() opens the file for reading - 'r' = read-only mode
    $handle = fopen($csv_path, 'r');

    if (! $handle) {
        return;
    }

    fgetcsv($handle);

    while(( $row = fgetcsv($handle)) !== false) {
        [$name, $sku, $size, $price, $stock] = $row;

        $sku = sanitize_text_field($sku);

        $existing = new WP_Query([
            'post_type' => 'tire-inventory',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query' => [
                [
                    'key' => 'tire_sku',
                    'value' => $sku,
                    'compare' => '=',
                ],
            ],
        ]);

        if ( $existing ->have_posts() ) {
            continue;
        }

        $post_id = wp_insert_post([
            'post_title' => sanitize_text_field($name), 
            'post_status' => 'publish',
            'post_type' => 'tire-inventory',
        ]);

        update_post_meta($post_id, 'tire_sku', sanitize_text_field($sku));
        update_post_meta($post_id, 'tire_size', sanitize_text_field($size));
        update_post_meta($post_id, 'tire_unit_price', (float) sanitize_text_field($price));
        update_post_meta($post_id, 'tire_stock_count', absint($stock));
    }

    fclose($handle);
}

register_activation_hook(__FILE__, 'radial_import_csv');


// Availability Status Calculator
function radial_get_availability(int $stock): array {
    if ($stock > 5 ) {
        return [
            'status' => 'In Stock',
            'delivery_estimate' => '1-day delivery',
        ];
    }

    if ($stock >= 1) {
        return [
            'status' => 'Low Stock',
            'delivery_estimate' => '2-day delivery',
        ];
    }

    return [
        'status' => 'Backordered',
        'delivery_estimate' => '7-day delivery',
    ];
}

// API Key Validation
function radial_validate_api_key(WP_REST_Request $request) : bool {
    $provided = sanitize_text_field($request -> get_header('X-Radial-Auth'));
    return $provided === RADIAL_API_KEY;
}

// Response Builder
function radial_format_tire(int $post_id): array {
    $stock = (int) get_post_meta($post_id, 'tire_stock_count', true);
    $available = radial_get_availability($stock);

    return [
        'id' => $post_id, 
        'name' => get_the_title($post_id), 
        'sku' => get_post_meta($post_id, 'tire_sku', true),
        'size' => get_post_meta($post_id, 'tire_size', true),
        'unit_price' => (float) get_post_meta($post_id, 'tire_unit_price', true),
        'stock_count' => $stock,
        'availability_status' => $available['status'],
        'delivery_estimate' => $available['delivery_estimate'],
    ];
}


// API callback
function radial_get_inventory(WP_REST_Request $request): WP_REST_Response {
    if(!radial_validate_api_key($request)) {
        return new WP_REST_Response(
            ['error' => 'Unauthorized. Provide a valid X-Radial-Auth header.'],
            401
        );
    }

    $sku = $request -> get_param('sku');
    $size = $request -> get_param('size');

    if (empty($sku) && empty($size)) {
        return new WP_REST_Response (
            ['error' => 'Provide either a ?sku= or ?size= query parameter.'],
            400
        );
    }

    if ( !empty($sku)) {
        $query = new WP_Query([
            'post_type' => 'tire-inventory',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'meta_query' => [
                [
                    'key' => 'tire_sku',
                    'value' => sanitize_text_field($sku),
                    'compare' => '=',
                ],
            ],
        ]);

        if ( ! $query -> have_posts() ) {
            return new WP_REST_Response(
                ['error' => "No tire found with sku" . sanitize_text_field($sku)],
                404
            );
        }
        $query -> the_post();
        $tire = radial_format_tire(get_the_ID());
        wp_reset_postdata();

        return new WP_REST_Response($tire, 200);
    }

    $query = new WP_Query([
        'post_type' => 'tire-inventory',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'meta_query' => [
            [
                'key' => 'tire_size',
                'value' => sanitize_text_field($size),
                'compare' => '=',
            ],
        ],
    ]);

    if (! $query -> have_posts()) {
        return new WP_REST_Response(
            ['error'=> "No tires found for size" . sanitize_text_field($size)],
            404
        );
    }

    $results = [];

    while ($query -> have_posts()) {
        $query -> the_post();
        $results[] = radial_format_tire(get_the_ID());
    }

    wp_reset_postdata();

    return new WP_REST_Response( $results, 200 );
}


// Route Registraiton

function radial_register_routes(): void {
    register_rest_route(
        'radial-reserve/v1',
        '/inventory',
        [
            'methods' => 'GET',
            'callback' => 'radial_get_inventory',
            'permission_callback' => '__return_true',
            'args' => [
                'sku' => [
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'size' => [
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]
    );
}

add_action('rest_api_init', 'radial_register_routes');

// Admin Meta Box

function radial_add_meta_boxes(): void {
    add_meta_box(
        'radial_tire_fields',
        'Tire Details',
        'radial_render_meta_box',
        'tire-inventory',
        'normal',
        'high'
    );
}

add_action('add_meta_boxes', 'radial_add_meta_boxes');

function radial_render_meta_box(WP_Post $post): void {
    wp_nonce_field('radial_save_meta', 'radial_meta_nonce');

    $sku = get_post_meta($post->ID, 'tire_sku', true);
    $size = get_post_meta($post->ID, 'tire_size', true);
    $price = get_post_meta($post->ID, 'tire_unit_price', true);
    $stock = get_post_meta($post->ID, 'tire_stock_count', true);

    ?>
    <table class="form-table">
        <tr>
            <th><label for="tire_sku">SKU</label></th>
            <td>
                <input type="text" id="tire_sku" name="tire_sku" 
                    value="<?php echo esc_attr($sku);?>"
                    style="width:100%", placeholder="e.g. TR-HP-002">
            </td>
        </tr>
        <tr>
            <th><label for="tire_size">Tire Size</label></th>
            <td>
                <input type="text" id="tire_size" name="tire_size"
                    value="<?php echo esc_attr($size);?>"
                    style="width:100%;" placeholder="e.g. 245/40R18">
            </td>
        </tr>
        <tr>
            <th><label for="tire_unit_price">Unit Price ($)</label></th>
            <td>
                <input type="number" id="tire_unit_price" name="tire_unit_price"
                    value="<?php echo esc_attr($price);?>"
                    step="0.01" min="0" placeholder="e.g. 189.99">
            </td>
        </tr>
        <tr>
            <th><label for="tire_stock_count">Stock Count</label></th>
            <td>
                <input type="number" id="tire_stock_count" name="tire_stock_count"
                    value="<?php echo esc_attr($stock);?>"
                    min="0" placeholder="e.g. 12">
            </td>
        </tr>
    </table>
    <?php
}


function radial_save_meta(int $post_id): void {
    if (! isset($_POST['radial_meta_nonce']) ||
        ! wp_verify_nonce($_POST['radial_meta_nonce'], 'radial_save_meta')) {
            return ;
    }

    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE) return;
    if ( !current_user_can('edit_post', $post_id) ) return;

    if (isset($_POST['tire_sku'])) {
        update_post_meta($post_id, 'tire_sku', sanitize_text_field($_POST['tire_sku']));
    }

    if (isset($_POST['tire_size'])) {
        update_post_meta($post_id, 'tire_size', sanitize_text_field($_POST['tire_size']));
    }

    if (isset($_POST['tire_stock_count'])) {
        update_post_meta($post_id, 'tire_stock_count', absint($_POST['tire_stock_count']));
    }
}

add_action('save_post_tire-inventory', 'radial_save_meta');