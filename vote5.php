<?php
/**
 * Plugin Name: vote5
 * Plugin URI: https://getbutterfly.com/wordpress-plugins/vote5/
 * Description: The vote5 plugin allows users to vote on posts and administrators to manage votes, ban/unban IP addresses and search/filter votes. The plugin log displays a paginated table with attached posts, IPs and time of vote. The administrator is able to modify votes and see which posts have been modified. All votes are stored as custom values.
 * Author: Ciprian Popescu
 * Author URI: https://getbutterfly.com/
 * Version: 4.3.1
 * Text Domain: vote5
 * License: GNU General Public License v3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * vote5
 * Copyright (C) 2011-2025 Ciprian Popescu (getbutterfly@gmail.com)
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

if ( ! function_exists( 'add_filter' ) ) {
    header( 'Status: 403 Forbidden' );
    header( 'HTTP/1.1 403 Forbidden' );
    exit();
}

define( 'VOTE5_PLUGIN_URL', WP_PLUGIN_URL . '/' . dirname( plugin_basename( __FILE__ ) ) );
define( 'VOTE5_PLUGIN_PATH', WP_PLUGIN_DIR . '/' . dirname( plugin_basename( __FILE__ ) ) );
define( 'VOTE5_VERSION', '4.3.1' );

$v5_dbVersion = 3;

// AJAX functions // to be moved to external functions file
function vote5_ajax_ban_action_callback() {
    global $wpdb;

    check_ajax_referer( 'vote5_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized access' );
    }

    $odvm_ip = sanitize_text_field( $_POST['odvm_ip'] );
    if ( ! filter_var( $odvm_ip, FILTER_VALIDATE_IP ) ) {
        wp_die( 'Invalid IP address' );
    }

    $sql = $wpdb->prepare(
        'INSERT INTO ' . $wpdb->prefix . 'vote5_bans (banned_ip) VALUES (%s) ON DUPLICATE KEY UPDATE banned_ip = %s',
        $odvm_ip,
        $odvm_ip
    );
    $wpdb->query( $sql );

    wp_send_json_success( 'IP ' . esc_html( $odvm_ip ) . ' banned successfully!' );
}
function vote5_ajax_unban_action_callback() {
    global $wpdb;

    check_ajax_referer( 'vote5_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized access' );
    }

    $odvm_ip = sanitize_text_field( $_POST['odvm_ip'] );
    if ( ! filter_var( $odvm_ip, FILTER_VALIDATE_IP ) ) {
        wp_die( 'Invalid IP address' );
    }

    $sql = $wpdb->prepare(
        'DELETE FROM ' . $wpdb->prefix . 'vote5_bans WHERE banned_ip = %s',
        $odvm_ip
    );
    $wpdb->query( $sql );

    wp_send_json_success( 'IP ' . esc_html( $odvm_ip ) . ' unbanned successfully!' );
}
function vote5_ajax_trash_action_callback() {
    global $wpdb;

    check_ajax_referer( 'vote5_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized access' );
    }

    $odvm_post = absint( $_POST['odvm_post'] );
    $odvm_vote = absint( $_POST['odvm_vote'] );

    if ( ! $odvm_post || ! $odvm_vote ) {
        wp_die( 'Invalid parameters' );
    }

    $sql = $wpdb->prepare(
        'DELETE FROM ' . $wpdb->prefix . 'vote5_votes WHERE id = %d',
        $odvm_vote
    );
    $wpdb->query( $sql );

    $currentLikes = (int) get_post_meta( $odvm_post, '_liked', true );
    update_post_meta( $odvm_post, '_liked', max( 0, $currentLikes - 1 ) );

    wp_send_json_success( 'Vote deleted successfully!' );
}
add_action( 'wp_ajax_ajax_ban_action', 'vote5_ajax_ban_action_callback' );
add_action( 'wp_ajax_ajax_unban_action', 'vote5_ajax_unban_action_callback' );
add_action( 'wp_ajax_ajax_trash_action', 'vote5_ajax_trash_action_callback' );

/*
 * Frontend AJAX functions
 */
require_once 'like.php';

add_action( 'wp_ajax_vote5_ajax_action', 'vote5_ajax_action' );
add_action( 'wp_ajax_nopriv_vote5_ajax_action', 'vote5_ajax_action' );
// END AJAX functions

function vote5_custom_admin_style() {
    wp_enqueue_script( 'fa5', 'https://use.fontawesome.com/releases/v5.15.3/js/all.js', [], '5.15.3', true );
}
add_action( 'admin_enqueue_scripts', 'vote5_custom_admin_style' );

function vote5_custom_style() {
    wp_register_style( 'vote5', plugins_url( 'css/vote5.css', __FILE__ ), [], VOTE5_VERSION );

    wp_register_script( 'vote5-frontend', plugins_url( 'js/frontend.js', __FILE__ ), [ 'jquery' ], VOTE5_VERSION, true );
    wp_localize_script(
        'vote5-frontend',
        'vote5_ajax_var',
        [
            'ajaxurl'        => esc_url( admin_url( 'admin-ajax.php' ) ),
            'msg_thankyou'   => esc_js( get_option( 'v5_msg_thankyou' ) ),
            'msg_restricted' => esc_js( get_option( 'v5_msg_restricted' ) ),
            'nonce'          => wp_create_nonce( 'vote5_frontend_nonce' ),
        ]
    );
}
add_action( 'wp_enqueue_scripts', 'vote5_custom_style' );

function vote5_set_options() {
    global $wpdb, $v5_dbVersion;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table_name = $wpdb->prefix . 'vote5_votes';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
        $sql = 'CREATE TABLE ' . $table_name . ' (
			id MEDIUMINT(9) NOT NULL AUTO_INCREMENT,
			time TIMESTAMP NOT NULL,
			post_id BIGINT(20) NOT NULL,
			ip VARCHAR(15) NOT NULL,
            browser TEXT NOT NULL,
			UNIQUE KEY id (id)
		);';

        dbDelta( $sql );

        add_option( 'v5_dbVersion', $v5_dbVersion );
    }
    maybe_convert_table_to_utf8mb4( $table_name );

    $table_name = $wpdb->prefix . 'vote5_bans';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
        $sql = 'CREATE TABLE ' . $table_name . ' (
			`banned_ip` varchar(255) NOT NULL,
            PRIMARY KEY (`banned_ip`)
		);';

        dbDelta( $sql );

        add_option( 'v5_dbVersion', $v5_dbVersion );
    }
    maybe_convert_table_to_utf8mb4( $table_name );

    if ( $v5_dbVersion < 3 || $v5_dbVersion == '2.1' ) {
        dbDelta( 'ALTER TABLE `' . $wpdb->prefix . '_vote5_votes` ADD `browser` TEXT NOT NULL' );
    }

    add_option( 'v5_onPage', 1 );
    add_option( 'v5_text', 'Vote' );

    add_option( 'v5_context', 1 );
    add_option( 'v5_category', 0 );
    add_option( 'v5_days', 1 );
    add_option( 'v5_cpt', '' );

    add_option( 'gbva_ppp', 10 );
    add_option( 'v5_background_colour', '#00CCFF' );
    add_option( 'v5_text_colour', '#FFFFFF' );

    add_option( 'v5_msg_thankyou', 'Thank you for your vote!' );
    add_option( 'v5_msg_restricted', 'You have already voted!' );
}

register_activation_hook( __FILE__, 'vote5_set_options' );

function vote5_unset_options() {
    global $wpdb;

    $wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'vote5_votes' );
    $wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'vote5_bans' );

    delete_option( 'v5_jquery' );
    delete_option( 'v5_onPage' );
    delete_option( 'v5_text' );
    delete_option( 'v5_context' );
    delete_option( 'v5_category' );
    delete_option( 'v5_days' );
    delete_option( 'v5_cpt' );
    delete_option( 'gbva_ppp' );
    delete_option( 'most_liked_posts' );
    delete_option( 'v5_dbVersion' );
    delete_option( 'v5_background_colour' );
    delete_option( 'v5_text_colour' );
    delete_option( 'v5_msg_thankyou' );
    delete_option( 'v5_msg_restricted' );
}

register_uninstall_hook( __FILE__, 'vote5_unset_options' );
####


#### ADMIN OPTIONS ####
function vote5_main() {
    add_options_page( 'vote5', 'vote5', 'manage_options', 'vote5', 'vote5_admin_main' );
}
add_action( 'admin_menu', 'vote5_main' );

// enqueue scripts and styles
add_action( 'admin_enqueue_scripts', 'vote5_enqueue_color_picker' );
function vote5_enqueue_color_picker( $hook_suffix ) {
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'vote5-functions', plugins_url( 'js/functions.js', __FILE__ ), [ 'wp-color-picker' ], VOTE5_VERSION, true );

    wp_localize_script(
        'vote5-functions',
        'vote5AdminVars',
        [
            'nonce' => wp_create_nonce( 'vote5-admin-nonce' ),
        ]
    );
}

function vote5_admin_main() {
    global $wpdb;

    $table_name      = $wpdb->prefix . 'vote5_votes';
    $table_name_bans = $wpdb->prefix . 'vote5_bans';
    ?>
    <div class="wrap">
        <h1><?php _e( 'vote5', 'vote5' ); ?></h1>

        <?php
        $active_tab = isset( $_GET['tab'] ) ? $_GET['tab'] : 'gb_settings';
        if ( isset( $_GET['tab'] ) ) {
            $active_tab = $_GET['tab'];
        }
        ?>
        <h2 class="nav-tab-wrapper">
            <a href="<?php echo admin_url( 'options-general.php?page=vote5&amp;tab=gb_settings' ); ?>" class="nav-tab <?php echo $active_tab == 'gb_settings' ? 'nav-tab-active' : ''; ?>"><?php _e( 'Settings', 'vote5' ); ?></a>
            <a href="<?php echo admin_url( 'options-general.php?page=vote5&amp;tab=gb_general' ); ?>" class="nav-tab <?php echo $active_tab == 'gb_general' ? 'nav-tab-active' : ''; ?>"><?php _e( 'General Results', 'vote5' ); ?></a>
            <a href="<?php echo admin_url( 'options-general.php?page=vote5&amp;tab=gb_log' ); ?>" class="nav-tab <?php echo $active_tab == 'gb_log' ? 'nav-tab-active' : ''; ?>"><?php _e( 'Log', 'vote5' ); ?></a>
            <a href="<?php echo admin_url( 'options-general.php?page=vote5&amp;tab=gb_filter' ); ?>" class="nav-tab <?php echo $active_tab == 'gb_filter' ? 'nav-tab-active' : ''; ?>"><?php _e( 'Search/Filter', 'vote5' ); ?></a>
            <a href="<?php echo admin_url( 'options-general.php?page=vote5&amp;tab=gb_reports' ); ?>" class="nav-tab <?php echo $active_tab == 'gb_reports' ? 'nav-tab-active' : ''; ?>"><?php _e( 'Reports', 'vote5' ); ?></a>
            <a href="<?php echo admin_url( 'options-general.php?page=vote5&amp;tab=gb_help' ); ?>" class="nav-tab <?php echo $active_tab == 'gb_help' ? 'nav-tab-active' : ''; ?>"><?php _e( 'Help', 'vote5' ); ?></a>
        </h2>
        <br>

        <?php if ( $active_tab === 'gb_reports' ) { ?>
            <h2><?php _e( 'Advanced Reports', 'vote5' ); ?></h2>

            <h3><?php _e( 'Last 30 days votes', 'vote5' ); ?></h3>
            <?php
            global $wpdb;

            $results = $wpdb->get_results( 'SELECT COUNT(*) AS rTotal, DATE(`time`) AS rDay FROM ' . $wpdb->prefix . 'vote5_votes GROUP BY DATE(`time`) ORDER BY DATE(`time`) DESC LIMIT 30', ARRAY_A );

            echo '<table class="widefat">';
                echo '<thead><tr><th>' . __( 'Day', 'vote5' ) . '</th><th>' . __( 'Votes', 'vote5' ) . '</th></tr></thead>';
            foreach ( $results as $row ) {
                echo '<tr>';
                    echo '<td>' . $row['rDay'] . '</td>';
                    echo '<td>' . $row['rTotal'] . '</td>';
                echo '</tr>';
            }
            echo '</table>';
        } elseif ( $active_tab === 'gb_settings' ) {
            if ( isset( $_POST['gb_save'] ) ) {
                update_option( 'v5_onPage', sanitize_text_field( $_POST['v5_onPage'] ) );
                update_option( 'v5_text', sanitize_text_field( $_POST['v5_text'] ) );

                update_option( 'v5_context', sanitize_text_field( $_POST['v5_context'] ) );
                update_option( 'v5_category', sanitize_text_field( $_POST['v5_category'] ) );
                update_option( 'v5_days', (int) $_POST['v5_days'] );
                update_option( 'v5_cpt', sanitize_text_field( $_POST['v5_cpt'] ) );

                update_option( 'gbva_ppp', (int) $_POST['gbva_ppp'] );

                update_option( 'v5_background_colour', sanitize_text_field( $_POST['v5_background_colour'] ) );
                update_option( 'v5_text_colour', sanitize_text_field( $_POST['v5_text_colour'] ) );

                update_option( 'v5_msg_thankyou', trim( $_POST['v5_msg_thankyou'] ) );
                update_option( 'v5_msg_restricted', trim( $_POST['v5_msg_restricted'] ) );

                echo '<div class="updated notice is-dismissible"><p>' . __( 'Settings updated successfully!', 'vote5' ) . '</p></div>';
            }
            ?>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
            <script>
            document.addEventListener("DOMContentLoaded", function () {
                // PHP provides data for the chart
                const chartData = {
                    labels: [
                        <?php
                        $results = $wpdb->get_results(
                            'SELECT COUNT(*) AS rTotal, DATE(`time`) AS rDay 
                            FROM ' . $wpdb->prefix . 'vote5_votes 
                            GROUP BY DATE(`time`) 
                            ORDER BY DATE(`time`) DESC LIMIT 90',
                            ARRAY_A
                        );
                        $dates   = array_reverse( array_column( $results, 'rDay' ) ); // Reverse for recent on the right
                        foreach ( $dates as $date ) {
                            echo '"' . $date . '", ';
                        }
                        ?>
                    ],
                    datasets: [{
                        label: '<?php _e( 'Votes', 'vote5' ); ?>',
                        data: [
                            <?php
                            $totals = array_reverse( array_column( $results, 'rTotal' ) ); // Reverse for recent on the right
                            foreach ( $totals as $total ) {
                                echo $total . ', ';
                            }
                            ?>
                        ],
                        borderColor: 'rgba(56, 173, 169, 1.0)', // Line color
                        backgroundColor: 'rgba(56, 173, 169, 0.2)', // Fill under the line
                        borderWidth: 2,
                        fill: true, // Enable area under the line
                        tension: 0.2 // Smooth curves
                    }]
                };

                const chartOptions = {
                    responsive: true,
                    maintainAspectRatio: false, // Allow it to stretch
                    plugins: {
                        title: { display: false, },
                        legend: { display: false }
                    },
                    scales: {
                        x: {
                            title: { display: true, text: '<?php _e( 'Day', 'vote5' ); ?>' }
                        },
                        y: {
                            title: { display: true, text: '<?php _e( 'Votes', 'vote5' ); ?>' },
                            beginAtZero: true // Start y-axis at zero
                        }
                    }
                };

                const ctx = document.getElementById('chart_canvas').getContext('2d');
                new Chart(ctx, {
                    type: 'line',
                    data: chartData,
                    options: chartOptions
                });
            });
            </script>

            <h2><?php _e( 'Votes Report - Last 30 Days', 'vote5' ); ?></h2>

            <div style="width: 100%; height: 100%; padding: 16px; background-color: #ffffff; box-sizing: border-box;">
                <canvas id="chart_canvas" style="width: 100%; height: 320px;"></canvas>
            </div>

            <hr>
            <div class="postbox">
                <div class="inside">
                    <p><small>You are using <b>vote5</b> plugin version <b><?php echo VOTE5_VERSION; ?></b>.</small></p>
                    <p>For support, feature requests and bug reporting, please visit the <a href="https://getbutterfly.com/" rel="external">official website</a>.</p>
                    <p>&copy;<?php echo wp_date( 'Y' ); ?> <a href="https://getbutterfly.com/" rel="external"><strong>getButterfly</strong>.com</a> &middot; <small>Code wrangling since 2005</small></p>
                </div>
            </div>

            <hr>
            <h2>vote5 Settings</h2>
            <p>Uncheck the option below and manually place <code>&lt;?php if (function_exists('vote5_get')) { vote5_get('get'); } ?&gt;</code> in your post/page template (e.g. <code>single.php</code>, <code>singular.php</code>, <code>page.php</code> or <code>single-cpt.php</code>) for better control.</p>

            <p>Alternatively, use the <code>[vote5-button]</code> shortcode to add the vote button wherever you want.</p>

            <?php settings_fields( 'v5_options' ); ?>

            <form method="post">
                <table class="form-table">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="v5_onPage">Button Settings</label></th>
                            <td>
                                <p>
                                    <?php echo ( (int) get_option( 'v5_onPage' ) === 1 ) ? '<input type="checkbox" name="v5_onPage" id="v5_onPage" value="1" checked>' : '<input type="checkbox" name="v5_onPage" id="v5_onPage" value="1">'; ?> <label for="v5_onPage">Show button automatically (after <code>the_content()</code> tag)</label>
                                </p>
                                <p>
                                    <select name="v5_context" id="v5_context">
                                        <option value="1"
                                        <?php
                                        if ( get_option( 'v5_context' ) == 1 ) {
                                            echo ' selected';}
                                        ?>
                                        >Show on posts only</option>
                                        <option value="2"
                                        <?php
                                        if ( get_option( 'v5_context' ) == 2 ) {
                                            echo ' selected';}
                                        ?>
                                        >Show on pages only</option>
                                        <option value="3"
                                        <?php
                                        if ( get_option( 'v5_context' ) == 3 ) {
                                            echo ' selected';}
                                        ?>
                                        >Show on both posts and pages</option>
                                    </select>
                                </p>
                                <p>
                                    <select name="v5_cpt" id="v5_cpt">
                                        <option value="">Select a custom post type to activate it</option>
                                        <option value="<?php echo get_option( 'v5_cpt' ); ?>" selected><?php echo get_option( 'v5_cpt' ); ?></option>
                                        <?php
                                        $post_types = get_post_types( '', 'names' );
                                        foreach ( $post_types as $post_type ) {
                                            if ( $post_type != 'post' && $post_type != 'page' && $post_type != 'attachment' && $post_type != 'revision' && $post_type != 'deprecated_log' && $post_type != 'nav_menu_item' ) {
                                                echo '<option value="' . $post_type . '">Show on "' . $post_type . '" post type only</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                </p>
                                <p>
                                    <?php wp_dropdown_categories( 'show_option_all=All&show_count=1&hierarchical=1&hide_empty=0&name=v5_category&selected=' . get_option( 'v5_category' ) . '' ); ?>
                                    <br><small>The custom post type selection will override the post/pages selection. The category selector only works with post categories.</small>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label>Button Colour</label></th>
                            <td>
                                <p>
                                    <label for="v5_background_colour"><?php _e( 'Button background colour', 'vote5' ); ?></label><br>
                                    <input type="text" name="v5_background_colour" class="gs_colorPicker" data-default-color="#00CCFF" value="<?php echo get_option( 'v5_background_colour' ); ?>">
                                </p>
                                <p>
                                    <label for="v5_text_colour"><?php _e( 'Button text colour', 'vote5' ); ?></label><br>
                                    <input type="text" name="v5_text_colour" class="gs_colorPicker" data-default-color="#FFFFFF" value="<?php echo get_option( 'v5_text_colour' ); ?>">
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label>Button Labels</label></th>
                            <td>
                                <p>
                                    <input type="text" name="v5_text" id="v5_text" value="<?php echo esc_attr( get_option( 'v5_text' ) ); ?>" class="regular-text"> <label for="v5_text">Text label</label>
                                    <br><small>Text to display in the button. Use words like <b>like</b>, <b>love</b>, <b>vote</b> or <b>appreciate</b>.</small>
                                </p>
                                <p>
                                    <input type="text" name="v5_msg_thankyou" id="v5_msg_thankyou" value="<?php echo esc_attr( get_option( 'v5_msg_thankyou' ) ); ?>" class="regular-text"> <label for="v5_msg_thankyou">Text label</label>
                                    <br><small>Text to display after a successful vote.</small>
                                </p>
                                <p>
                                    <input type="text" name="v5_msg_restricted" id="v5_msg_restricted" value="<?php echo esc_attr( get_option( 'v5_msg_restricted' ) ); ?>" class="regular-text"> <label for="v5_msg_restricted">Text label</label>
                                    <br><small>Text to display after a restricted vote.</small>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label>Vote Settings</label></th>
                            <td>
                                <p>
                                    <input name="v5_days" id="v5_days" type="number" min="1" max="9999" value="<?php echo get_option( 'v5_days' ); ?>"> <label for="v5_days"><?php _e( 'Days between allowed voting', 'vote5' ); ?></label>
                                    <br><small>How many days until cookie expires and IP is allowed to vote again.</small>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label>Admin Settings</label></th>
                            <td>
                                <p>
                                    <input name="gbva_ppp" id="gbva_ppp" type="number" min="1" max="9999" value="<?php echo get_option( 'gbva_ppp' ); ?>"> <label for="gbva_ppp"><?php _e( 'Items per page', 'vote5' ); ?></label>
                                    <br><small>How many items to show per page (applies to general results and log)</small>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <p>
                                    <input class="button button-primary" type="submit" name="gb_save" value="Save Changes">
                                </p>
                            </th>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </form>
            <?php
        } elseif ( $active_tab === 'gb_general' ) {
            if ( isset( $_POST['gb_votesubmit'] ) ) {
                $gb_postid    = $_POST['gb_postid'];
                $gb_votecount = $_POST['gb_votecount'];

                update_post_meta( $gb_postid, '_liked', $gb_votecount );
                echo '<div class="updated notice is-dismissible"><p>Votes updated successfully!</p></div>';
            }
            ?>
            <h2><?php _e( 'General Results', 'vote5' ); ?></h2>
            <table class="wp-list-table widefat posts" cellpadding="0">
                <thead>
                    <tr>
                        <th scope="col" class="manage-column">Post ID</th>
                        <th scope="col" class="manage-column">Post Title</th>
                        <th scope="col" class="manage-column asc">Number of Organic Votes*</th>
                        <th scope="col" class="manage-column">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // BEGIN PAGINATION HEAD
                    $pr   = get_option( 'gbva_ppp' ); // rows per page
                    $show = isset( $_GET['show'] ) ? (int) $_GET['show'] : 1;

                    $results  = $wpdb->get_results( 'SELECT *, COUNT(post_id) AS counts FROM ' . $wpdb->prefix . 'vote5_votes GROUP BY post_id', ARRAY_A );
                    $pages    = $wpdb->num_rows;
                    $numpages = $pages;
                    $pages    = ceil( $pages / $pr );

                    $querystring = '';
                    foreach ( $_GET as $key => $value ) {
                        if ( $key != 'show' ) {
                            $querystring .= "$key=$value&amp;";
                        }
                    }
                    // END PAGINATION HEAD

                    $results = $wpdb->get_results( 'SELECT *, COUNT(post_id) AS counts FROM ' . $wpdb->prefix . 'vote5_votes GROUP BY post_id ORDER BY counts DESC LIMIT ' . ( ( $show - 1 ) * $pr ) . ', ' . $pr, ARRAY_A );
                    foreach ( $results as $row ) {
                        echo '<tr>';
                            echo '<td><small>' . $row['post_id'] . '</small></td>';
                            echo '<td>' . get_the_title( $row['post_id'] ) . '</td>';
                            echo '<td>
                                <form method="post">
                                    <input type="submit" name="gb_votesubmit" value="Update" class="button button-secondary"> 
                                    <input type="hidden" name="gb_postid" value="' . $row['post_id'] . '">
                                    <input type="number" min="0" max="9999999" name="gb_votecount" value="' . $row['counts'] . '"> user votes out of <b>' . get_post_meta( $row['post_id'], '_liked', true ) . '</b> administrator votes
                                </form>
                            </td>';
                            echo '<td>';
                        if ( ( get_post_meta( $row['post_id'], '_liked', true ) ) != $row['counts'] ) {
                            echo '<span style="color: #CC0000">Manually modified</span>';
                        }
                            echo '<td>';
                        echo '</tr>';
                    }
                    ?>
                </tbody>
            </table>
            <?php
            // BEGIN PAGINATION DISPLAY
            echo '<div class="tablenav">
                <div class="tablenav-pages">
                    <span class="displaying-num">' . $numpages . ' items</span>
                    <span class="pagination-links">';
            for ( $i = 1; $i <= $pages; $i++ ) {
                echo '<a ' . ( $i == $show ? 'class="disabled" ' : ' ' ) . 'href="?' . $querystring . 'show=' . $i . '">' . $i . '</a> ';
            }
                    echo '</span>
                </div>
            </div>';
            // END PAGINATION DISPLAY
            ?>
            <p class="description">* <b>Organic votes</b> are votes cast via the front-end button only. <b>Administrator votes</b> are meta votes artificially cast by an administrator user.</p>
        <?php } elseif ( $active_tab === 'gb_log' ) { ?>
            <h2><?php _e( 'Log', 'vote5' ); ?></h2>
            <table class="wp-list-table widefat posts" cellpadding="0">
                <thead>
                    <tr>
                        <th scope="col" class="manage-column">Post Title</th>
                        <th scope="col" class="manage-column">IP</th>
                        <th scope="col" class="manage-column">Hostname</th>
                        <th scope="col" class="manage-column">Options</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // BEGIN PAGINATION HEAD
                    $pr   = get_option( 'gbva_ppp' );
                    $show = isset( $_GET['show'] ) ? (int) $_GET['show'] : 1;

                    $results  = $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'vote5_votes', ARRAY_A );
                    $pages    = $wpdb->num_rows;
                    $numpages = $pages;
                    $pages    = ceil( $pages / $pr );

                    $querystring = '';
                    foreach ( $_GET as $key => $value ) {
                        if ( $key != 'show' ) {
                            $querystring .= "$key=$value&amp;";
                        }
                    }
                    // END PAGINATION HEAD

                    $results = $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'vote5_votes ORDER BY time DESC LIMIT ' . ( ( $show - 1 ) * $pr ) . ', ' . $pr, ARRAY_A );
                    foreach ( $results as $row ) {
                        echo '<tr>
                            <td>' . esc_html( get_the_title( $row['post_id'] ) ) . '<br><small>' . esc_html( $row['time'] ) . '</small></td>';

                            $bancount = $wpdb->get_var(
                                $wpdb->prepare(
                                    "SELECT COUNT(*) FROM {$wpdb->prefix}vote5_bans WHERE banned_ip = %s",
                                    $row['ip']
                                )
                            );

                        if ( (int) $bancount === 0 ) {
                            echo '<td>' . esc_html( $row['ip'] ) . '</td>';
                        } else {
                            echo '<td><span style="color: #CC0000"><b>' . esc_html( $row['ip'] ) . '</b> (banned)</span></td>';
                        }

                            echo '<td><span style="color:#669900;">' . esc_html( @gethostbyaddr( $row['ip'] ) ) . '</span><br><small>' . esc_html( $row['browser'] ) . '</small></td>
                            <td>
                                <form method="post">
                                    <input type="hidden" name="postMe" value="' . esc_attr( $row['post_id'] ) . '">
                                    <input type="hidden" name="idMe" value="' . esc_attr( $row['id'] ) . '">
                                    <input type="hidden" name="ipMe" value="' . esc_attr( $row['ip'] ) . '">
                                    <a class="button-secondary ajax_trash" href="#" data-post="' . esc_attr( $row['post_id'] ) . '" data-vote="' . esc_attr( $row['id'] ) . '"><i class="far fa-trash-alt fa-fw"></i></a> ';

                        if ( (int) $bancount === 0 ) {
                            echo '<a class="button-secondary ajax_ban" href="#" data-ip="' . esc_attr( $row['ip'] ) . '"><i class="fas fa-gavel fa-fw"></i></a>';
                        } elseif ( (int) $bancount !== 0 ) {
                            echo '<a class="button-secondary ajax_unban" href="#" data-ip="' . esc_attr( $row['ip'] ) . '"><i class="far fa-check-square fa-fw"></i></a>';
                        }
                                echo '</form>
                            </td>
                        </tr>';
                    }
                    ?>
                </tbody>
            </table>
            <?php
            // BEGIN PAGINATION DISPLAY
            echo '<div class="tablenav">
                <div class="tablenav-pages">
                    <span class="displaying-num">' . $numpages . ' items</span>
                    <span class="pagination-links">';
            for ( $i = 1; $i <= $pages; $i++ ) {
                echo '<a ' . ( $i == $show ? 'class="disabled" ' : ' ' ) . 'href="?' . $querystring . 'show=' . $i . '">' . $i . '</a> ';
            }
                    echo '</span>
                </div>
            </div>';
            // END PAGINATION DISPLAY
        } elseif ( $active_tab === 'gb_filter' ) {
            ?>
            <h2><?php _e( 'Filter by date interval', 'vote5' ); ?></h2>
            <form method="post">
                <select name="gb_post_id">
                    <option value="">Select an item...</option>
                    <?php
                    global $post;

                    $args  = [ 'numberposts' => -1 ];
                    $posts = get_posts( $args );
                    foreach ( $posts as $post ) :
                        setup_postdata( $post );
                        ?>
                        <option value="<?php echo $post->ID; ?>"><?php the_title(); ?> (<?php echo the_category( ', ' ); ?>)</option>
                    <?php endforeach; ?>
                </select> from <input type="date" name="gb_fromdate" size="20"> to <input type="date" name="gb_todate" size="20">
                <input class="button-secondary" type="submit" name="gb_filterdate" value="Filter"> 
            </form>
            <?php
            if ( isset( $_POST['gb_filterdate'] ) ) {
                ?>
                <table class="wp-list-table widefat posts" cellpadding="0">
                    <thead>
                        <tr>
                            <th scope="col" class="manage-column">Vote ID</th>
                            <th scope="col" class="manage-column">Post Title</th>
                            <th scope="col" class="manage-column">IP</th>
                            <th scope="col" class="manage-column">Hostname</th>
                            <th scope="col" class="manage-column desc">Time</th>
                            <th scope="col" class="manage-column">Options</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $gb_post_id  = absint( $_POST['gb_post_id'] );
                        $gb_fromdate = sanitize_text_field( $_POST['gb_fromdate'] ) . ' 00:00:00';
                        $gb_todate   = sanitize_text_field( $_POST['gb_todate'] ) . ' 00:00:00';

                        $results = $wpdb->get_results(
                            $wpdb->prepare(
                                'SELECT * FROM ' . $wpdb->prefix . 'vote5_votes WHERE post_id = %d AND time BETWEEN %s AND %s',
                                $gb_post_id,
                                $gb_fromdate,
                                $gb_todate
                            ),
                            ARRAY_A
                        );
                        foreach ( $results as $rowP ) {
                            echo '<tr>
                                <td>' . esc_html( $rowP['id'] ) . '</td>
                                <td>' . esc_html( get_the_title( $rowP['post_id'] ) ) . '</td>';

                                $bancount = $wpdb->get_var(
                                    $wpdb->prepare(
                                        'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'vote5_bans WHERE banned_ip = %s',
                                        $rowP['ip']
                                    )
                                );
                            if ( (int) $bancount === 0 ) {
                                echo '<td>' . esc_html( $rowP['ip'] ) . '</td>';
                            } else {
                                echo '<td><span style="color: #CC0000"><b>' . esc_html( $rowP['ip'] ) . '</b> (banned)</span></td>';
                            }

                                echo '<td><span style="color:#669900;">' . esc_html( @gethostbyaddr( $rowP['ip'] ) ) . '</span></td>
                                <td>' . esc_html( $rowP['time'] ) . '</td>
                                <td>
                                    <form method="post">
                                        <input type="hidden" name="postMe" value="' . esc_attr( $rowP['post_id'] ) . '">
                                        <input type="hidden" name="idMe" value="' . esc_attr( $rowP['id'] ) . '">
                                        <input type="hidden" name="ipMe" value="' . esc_attr( $rowP['ip'] ) . '">
                                        <a class="button-secondary ajax_trash" href="#" data-post="' . esc_attr( $rowP['post_id'] ) . '" data-vote="' . esc_attr( $rowP['id'] ) . '"><i class="far fa-trash-alt fa-fw"></i></a> ';

                            if ( (int) $bancount === 0 ) {
                                echo '<a class="button-secondary ajax_ban" href="#" data-ip="' . esc_attr( $rowP['ip'] ) . '"><i class="fas fa-gavel fa-fw"></i></a>';
                            } elseif ( (int) $bancount !== 0 ) {
                                echo '<a class="button-secondary ajax_unban" href="#" data-ip="' . esc_attr( $rowP['ip'] ) . '"><i class="far fa-check-square fa-fw"></i></a>';
                            }
                                    echo '</form>
                                </td>
                            </tr>';
                        }
                        echo '</tbody>
                </table>';
            }
            ?>
        <?php } elseif ( $active_tab === 'gb_help' ) { ?>
            <h2><?php _e( 'Help', 'vote5' ); ?></h2>
            <p>If you uncheck the <b>Show button automatically</b> option, you have to manually add the code <code>&lt;?php if (function_exists('vote5_get')) { vote5_get('get'); } ?&gt;</code> in your post/page template (e.g. <code>single.php</code>, <code>singular.php</code>, <code>page.php</code> or <code>single-cpt.php</code>), right after <code>the_content()</code> function.</p>
            <p>Use <code>&lt;?php if (function_exists('vote5_get')) { echo vote5_get('value'); } ?&gt;</code> to display the number of votes anywhere in the loop.</p>

            <hr>
            <h2><?php _e( 'Button Styling', 'vote5' ); ?></h2>
            <p>Use the following classes to style your button:</p>
            <p><code>.vote5</code> - this is the main button (left side)</p>
            <p><code>.vote5 span</code> - this is the vote counter (right side)</p>
            <p><code>.vote5:hover</code> - this is the main button hover state</p>
            <p><code>.vote5:hover span</code> - this is the vote counter hover state</p>
            <p><code>.vote5-status</code> - this is the vote status</p>
        <?php } ?>
    </div>
    <?php
}
####


#### WIDGET ####
function vote5_most_liked_posts( $numberOf, $before, $after, $show_count ) {
    global $wpdb;

    if ( (int) get_option( 'v5_context' ) === 1 ) {
        $request = $wpdb->prepare(
            "SELECT ID, post_title, meta_value FROM $wpdb->posts, $wpdb->postmeta 
            WHERE $wpdb->posts.ID = $wpdb->postmeta.post_id 
            AND post_status = 'publish' 
            AND post_type = 'post' 
            AND meta_key = '_liked' 
            ORDER BY $wpdb->postmeta.meta_value + 0 DESC 
            LIMIT %d",
            $numberOf
        );
    } elseif ( (int) get_option( 'v5_context' ) === 2 ) {
        $request = $wpdb->prepare(
            "SELECT ID, post_title, meta_value FROM $wpdb->posts, $wpdb->postmeta 
            WHERE $wpdb->posts.ID = $wpdb->postmeta.post_id 
            AND post_status = 'publish' 
            AND post_type = 'page' 
            AND meta_key = '_liked' 
            ORDER BY $wpdb->postmeta.meta_value + 0 DESC 
            LIMIT %d",
            $numberOf
        );
    } elseif ( (int) get_option( 'v5_context' ) === 3 ) {
        $request = $wpdb->prepare(
            "SELECT ID, post_title, meta_value FROM $wpdb->posts, $wpdb->postmeta 
            WHERE $wpdb->posts.ID = $wpdb->postmeta.post_id 
            AND post_status = 'publish' 
            AND meta_key = '_liked' 
            ORDER BY $wpdb->postmeta.meta_value + 0 DESC 
            LIMIT %d",
            $numberOf
        );
    }

    $posts = $wpdb->get_results( $request );

    $display = '';
    foreach ( $posts as $post ) {
        $post_title = esc_html( stripslashes( $post->post_title ) );
        $permalink  = esc_url( get_permalink( $post->ID ) );
        $post_count = esc_html( $post->meta_value );

        $display .= $before . '<a href="' . $permalink . '" title="' . $post_title . '" rel="nofollow">' . $post_title . '</a>';
        $display .= $show_count == '1' ? ' (' . $post_count . ')' : '';
        $display .= $after;
    }

    return $display;
}



function vote5_top( $atts ) {
    extract(
        shortcode_atts(
            [
                'top' => 10,
            ],
            $atts
        )
    );

    $display      = '<ul>';
        $display .= vote5_most_liked_posts( $top, '<li>', '</li>', 1 );
    $display     .= '</ul>';

    return $display;
}
add_shortcode( 'vote5', 'vote5_top' ); // shortcode, function

/*
 * Frontend button
 */
function vote5_get( $arg = 'get', $postId = 0 ) {
    global $wpdb;

    wp_enqueue_style( 'vote5' );
    wp_enqueue_script( 'vote5-frontend' );

    $post_ID = get_the_ID();

    if ( (int) trim( $postId ) > 0 ) {
        $post_ID = (int) trim( $postId );
    }

    $ip = $_SERVER['REMOTE_ADDR'];

    $liked          = get_post_meta( $post_ID, '_liked', true ) != '' ? get_post_meta( $post_ID, '_liked', true ) : '0';
    $voteStatusByIp = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'vote5_votes WHERE post_id = %d AND ip = %s',
            $post_ID,
            $ip
        )
    );

    $counter = $liked;

    $vote5 = '<div class="vote5-button-container" id="vote5-' . esc_attr( $post_ID ) . '">
        <a class="vote5 vote5-button" data-post-id="' . esc_attr( $post_ID ) . '" style="color: ' . esc_attr( get_option( 'v5_text_colour' ) ) . '; background-color: ' . esc_attr( get_option( 'v5_background_colour' ) ) . ';">' . esc_html( get_option( 'v5_text' ) ) . '<span class="counter" title="' . esc_attr( get_option( 'v5_text' ) ) . '">' . esc_html( $counter ) . '</span> <span class="vote5-status"></span></a>
    </div>';

    if ( (string) $arg === 'put' ) {
        return $vote5;
    } elseif ( (string) $arg === 'get' ) {
        if ( get_option( 'v5_cpt' ) != '' ) {
            if ( get_post_type() == get_option( 'v5_cpt' ) ) {
                echo wp_kses_post( $vote5 );
            }
        } elseif ( (int) get_option( 'v5_category' ) !== 0 ) {
            if ( in_category( get_option( 'v5_category' ) ) ) {
                echo wp_kses_post( $vote5 );
            }
        } else {
            if ( (int) get_option( 'v5_context' ) === 1 ) {
                if ( ! is_feed() && ! is_page() && get_post_type() == 'post' ) {
                    echo wp_kses_post( $vote5 );
                }
            } elseif ( (int) get_option( 'v5_context' ) === 2 ) {
                if ( ! is_feed() && ! is_single() ) {
                    echo wp_kses_post( $vote5 );
                }
            } elseif ( (int) get_option( 'v5_context' ) === 3 ) {
                if ( ! is_feed() && ( get_post_type() == 'post' || get_post_type() == 'page' ) ) {
                    echo wp_kses_post( $vote5 );
                }
            }
        }
    } elseif ( (string) $arg === 'value' ) {
        return $counter;
    }
}



function vote5_shortcode() {
    global $wpdb;

    wp_enqueue_style( 'vote5' );
    wp_enqueue_script( 'vote5-frontend' );

    $post_ID = get_the_ID();

    $ip = $_SERVER['REMOTE_ADDR'];

    $liked          = get_post_meta( $post_ID, '_liked', true ) != '' ? get_post_meta( $post_ID, '_liked', true ) : '0';
    $voteStatusByIp = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'vote5_votes WHERE post_id = %d AND ip = %s',
            $post_ID,
            $ip
        )
    );

    $counter = $liked;

    $vote5 = '<div class="vote5-button-container" id="vote5-' . esc_attr( $post_ID ) . '">
        <a class="vote5 vote5-button" data-post-id="' . esc_attr( $post_ID ) . '" style="color: ' . esc_attr( get_option( 'v5_text_colour' ) ) . '; background-color: ' . esc_attr( get_option( 'v5_background_colour' ) ) . ';">' . esc_html( get_option( 'v5_text' ) ) . '<span class="counter" title="' . esc_attr( get_option( 'v5_text' ) ) . '">' . esc_html( $counter ) . '</span> <span class="vote5-status"></span></a>
    </div>';

    return $vote5;
}
add_shortcode( 'vote5-button', 'vote5_shortcode' );



add_shortcode( 'vote5count', 'vote5_get_count' );

function vote5_get_count( $atts ) {
    extract(
        shortcode_atts(
            [
                'id' => 0,
            ],
            $atts
        )
    );

    $post_ID = (int) trim( $id );
    $liked   = get_post_meta( $post_ID, '_liked', true ) != '' ? get_post_meta( $post_ID, '_liked', true ) : '0';

    return $liked;
}


if ( (int) get_option( 'v5_onPage' ) === 1 ) {
    function vote5_put( $content ) {
        if ( get_option( 'v5_cpt' ) != '' ) {
            if ( get_post_type() == get_option( 'v5_cpt' ) ) {
                $content .= vote5_get( 'put' );
            }
        } elseif ( get_option( 'v5_category' ) != 0 ) {
            if ( in_category( get_option( 'v5_category' ) ) ) {
                $content .= vote5_get( 'put' );
            }
        } else {
            if ( get_option( 'v5_context' ) == 1 ) {
                if ( ! is_feed() && ! is_page() && get_post_type() == 'post' ) {
                    $content .= vote5_get( 'put' );
                }
            } elseif ( get_option( 'v5_context' ) == 2 ) {
                if ( ! is_feed() && ! is_single() ) {
                    $content .= vote5_get( 'put' );
                }
            } elseif ( get_option( 'v5_context' ) == 3 ) {
                if ( ! is_feed() && ( get_post_type() == 'post' || get_post_type() == 'page' ) ) {
                    $content .= vote5_get( 'put' );
                }
            }
        }

        return $content;
    }

    add_filter( 'the_content', 'vote5_put' );
}
