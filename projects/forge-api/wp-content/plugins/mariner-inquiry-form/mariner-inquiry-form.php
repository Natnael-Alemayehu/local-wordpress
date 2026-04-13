<?php
/**
 * Plugin Name: Mariner Stone & Tile — Project Inquiry Form
 * Description: Secure project inquiry form with XSS protection and server-side sanitization.
 * Version:     1.0.0
 * Author:      Your Name
 */

// Exit if accessed directly — security best practice
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// =============================================================================
// DATABASE TABLE SETUP
// Creates a custom table to store inquiry submissions when the plugin activates.
// =============================================================================

function mariner_create_table(): void {
    global $wpdb;

    $table_name      = $wpdb->prefix . 'mariner_inquiries';
    $charset_collate = $wpdb->get_charset_collate();

    // Only create the table if it doesn't already exist
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) === $table_name ) {
        return;
    }

    $sql = "CREATE TABLE $table_name (
        id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        client_name   VARCHAR(255)        NOT NULL,
        project_type  VARCHAR(100)        NOT NULL,
        project_details TEXT              NOT NULL,
        submitted_at  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

// Run table creation on plugin activation
register_activation_hook( __FILE__, 'mariner_create_table' );


// =============================================================================
// FORM HANDLER
// Processes POST submissions — validates the nonce, sanitizes all input,
// and saves the clean data to the database.
// =============================================================================

function mariner_handle_form_submission(): void {
    // Only process if our form was submitted
    if ( ! isset( $_POST['mariner_submit'] ) ) {
        return;
    }

    // Step 1 — Verify the nonce to confirm the request came from our site
    // This prevents Cross-Site Request Forgery (CSRF) attacks
    if ( ! isset( $_POST['mariner_nonce'] ) ||
         ! wp_verify_nonce( $_POST['mariner_nonce'], 'mariner_form_action' ) ) {
        wp_die( 'Security check failed. Please go back and try again.' );
    }

    // Step 2 — Sanitize each field before touching the database
    //
    // sanitize_text_field() — strips HTML tags, extra whitespace, and
    // encoded characters. Used for short single-line text inputs.
    $client_name = sanitize_text_field( $_POST['client_name'] ?? '' );

    // sanitize_key() — strips everything except lowercase letters, numbers,
    // dashes and underscores. Perfect for dropdown values.
    $project_type = sanitize_key( $_POST['project_type'] ?? '' );

    // Whitelist validation on the dropdown — only accept known values.
    // If someone manipulates the form to send an unexpected value, reject it.
    $allowed_project_types = [ 'tile', 'flooring', 'cabinets' ];
    if ( ! in_array( $project_type, $allowed_project_types, true ) ) {
        wp_die( 'Invalid project type selected.' );
    }

    // wp_kses() — "Kses Strips Evil Scripts"
    // Strips ALL HTML by passing an empty allowed-tags array.
    // A payload like <script>alert('XSS')</script> becomes:
    // alert('XSS')  — the tags are gone, only the text content remains.
    $project_details = wp_kses( $_POST['project_details'] ?? '', [] );

    // Additional pass with sanitize_textarea_field() to clean up
    // whitespace and encoded characters in the multi-line field
    $project_details = sanitize_textarea_field( $project_details );

    // Step 3 — Validate that required fields are not empty after sanitization
    if ( empty( $client_name ) || empty( $project_type ) || empty( $project_details ) ) {
        // Store error in a transient so we can display it after redirect
        set_transient( 'mariner_form_error', 'All fields are required.', 30 );
        wp_safe_redirect( wp_get_referer() );
        exit;
    }

    // Step 4 — Save the sanitized data to the database using a prepared statement
    // $wpdb->insert() automatically escapes values — no SQL injection possible
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mariner_inquiries',
        [
            'client_name'     => $client_name,
            'project_type'    => $project_type,
            'project_details' => $project_details,
        ],
        [ '%s', '%s', '%s' ]  // format specifiers — %s = string
    );

    // Step 5 — Store success message and redirect back to the form
    set_transient( 'mariner_form_success', 'Your inquiry has been submitted successfully.', 30 );
    wp_safe_redirect( wp_get_referer() );
    exit;
}

// Hook into init so the handler runs early — before any output is sent
add_action( 'init', 'mariner_handle_form_submission' );


// =============================================================================
// FORM SHORTCODE
// Registers [mariner_inquiry_form] shortcode.
// Add this shortcode to any WordPress page to display the form.
// =============================================================================

function mariner_render_form(): string {
    // Check for success or error messages from a previous submission
    $success = get_transient( 'mariner_form_success' );
    $error   = get_transient( 'mariner_form_error' );

    // Delete transients immediately after reading them — they're one-time messages
    delete_transient( 'mariner_form_success' );
    delete_transient( 'mariner_form_error' );

    // Build the output string — we use ob_start() to capture HTML cleanly
    // ob_start() = output buffering. Instead of echoing directly, PHP
    // captures everything into a buffer we can return as a string.
    // This is the standard WordPress pattern for shortcodes.
    ob_start();
    ?>

    <div class="mariner-form-wrapper" style="max-width:600px; margin:0 auto; font-family:sans-serif;">
        <h2>Project Inquiry</h2>

        <?php if ( $success ) : ?>
            <div style="background:#d4edda; border:1px solid #c3e6cb; color:#155724; padding:12px; border-radius:4px; margin-bottom:20px;">
                <?php
                // esc_html() — escapes HTML special characters for safe output.
                // Converts < > & " ' into their HTML entities so they display
                // as text and cannot be interpreted as HTML or scripts.
                echo esc_html( $success );
                ?>
            </div>
        <?php endif; ?>

        <?php if ( $error ) : ?>
            <div style="background:#f8d7da; border:1px solid #f5c6cb; color:#721c24; padding:12px; border-radius:4px; margin-bottom:20px;">
                <?php echo esc_html( $error ); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <?php
            // wp_nonce_field() outputs a hidden input containing a unique
            // security token tied to this form action and the current session.
            // We verify this token in the handler to confirm the submission
            // is legitimate and not forged from an external source.
            wp_nonce_field( 'mariner_form_action', 'mariner_nonce' );
            ?>

            <div style="margin-bottom:16px;">
                <label for="client_name" style="display:block; font-weight:bold; margin-bottom:4px;">
                    Client Name <span style="color:red;">*</span>
                </label>
                <input
                    type="text"
                    id="client_name"
                    name="client_name"
                    required
                    style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px; box-sizing:border-box;"
                >
            </div>

            <div style="margin-bottom:16px;">
                <label for="project_type" style="display:block; font-weight:bold; margin-bottom:4px;">
                    Project Type <span style="color:red;">*</span>
                </label>
                <select
                    id="project_type"
                    name="project_type"
                    required
                    style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px; box-sizing:border-box;"
                >
                    <option value="">— Select a project type —</option>
                    <option value="tile">Tile</option>
                    <option value="flooring">Flooring</option>
                    <option value="cabinets">Cabinets</option>
                </select>
            </div>

            <div style="margin-bottom:16px;">
                <label for="project_details" style="display:block; font-weight:bold; margin-bottom:4px;">
                    Project Details <span style="color:red;">*</span>
                </label>
                <textarea
                    id="project_details"
                    name="project_details"
                    rows="6"
                    required
                    placeholder="Describe your project requirements..."
                    style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px; box-sizing:border-box;"
                ></textarea>
            </div>

            <button
                type="submit"
                name="mariner_submit"
                value="1"
                style="background:#2c3e50; color:#fff; padding:10px 24px; border:none; border-radius:4px; cursor:pointer; font-size:16px;"
            >
                Submit Inquiry
            </button>

        </form>
    </div>

    <?php
    // ob_get_clean() stops buffering and returns everything captured as a string
    return ob_get_clean();
}

add_shortcode( 'mariner_inquiry_form', 'mariner_render_form' );


// =============================================================================
// ADMIN PAGE — VIEW SUBMISSIONS
// Adds a menu item to the WP admin dashboard so the site owner can view
// all submitted inquiries safely. All output is escaped before rendering.
// =============================================================================

function mariner_add_admin_menu(): void {
    add_menu_page(
        'Project Inquiries',        // page title
        'Project Inquiries',        // menu label
        'manage_options',           // capability required to see this page
        'mariner-inquiries',        // menu slug
        'mariner_render_admin_page' // callback function
    );
}

add_action( 'admin_menu', 'mariner_add_admin_menu' );


function mariner_render_admin_page(): void {
    global $wpdb;

    $table_name  = $wpdb->prefix . 'mariner_inquiries';
    $submissions = $wpdb->get_results( "SELECT * FROM $table_name ORDER BY submitted_at DESC" );

    ?>
    <div class="wrap">
        <h1>Project Inquiries</h1>

        <?php if ( empty( $submissions ) ) : ?>
            <p>No inquiries submitted yet.</p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Client Name</th>
                        <th>Project Type</th>
                        <th>Project Details</th>
                        <th>Submitted</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $submissions as $row ) : ?>
                        <tr>
                            <?php
                            // esc_html() on every output — even data we saved ourselves.
                            // This is the "always escape on output" rule. It ensures that
                            // even if something unexpected made it into the database,
                            // it cannot execute when rendered in the browser.
                            ?>
                            <td><?php echo esc_html( $row->id ); ?></td>
                            <td><?php echo esc_html( $row->client_name ); ?></td>
                            <td><?php echo esc_html( $row->project_type ); ?></td>
                            <td><?php echo esc_html( $row->project_details ); ?></td>
                            <td><?php echo esc_html( $row->submitted_at ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}
