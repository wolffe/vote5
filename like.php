<?php
function vote5_ip_check() {
    // Check for Cloudflare's forwarded IP
    if ( getenv( 'HTTP_CF_CONNECTING_IP' ) ) {
        $ip = getenv( 'HTTP_CF_CONNECTING_IP' );
    } elseif ( getenv( 'HTTP_CLIENT_IP' ) ) {
        $ip = getenv( 'HTTP_CLIENT_IP' );
    } elseif ( getenv( 'HTTP_X_FORWARDED_FOR' ) ) {
        $ip = getenv( 'HTTP_X_FORWARDED_FOR' );
    } elseif ( getenv( 'HTTP_X_FORWARDED' ) ) {
        $ip = getenv( 'HTTP_X_FORWARDED' );
    } elseif ( getenv( 'HTTP_FORWARDED_FOR' ) ) {
        $ip = getenv( 'HTTP_FORWARDED_FOR' );
    } elseif ( getenv( 'HTTP_FORWARDED' ) ) {
        $ip = getenv( 'HTTP_FORWARDED' );
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }

    // Handle cases where HTTP_X_FORWARDED_FOR may contain multiple IPs
    if ( strpos( $ip, ',' ) !== false ) {
        $ip = trim( explode( ',', $ip )[0] );
    }

    return $ip;
}

function vote5_ajax_action() {
    global $wpdb;

    $post_id = (int) sanitize_text_field( $_POST['postId'] );
    $ip      = vote5_ip_check();
    $like    = get_post_meta( $post_id, '_liked', true );

    /*
     * Browser detection (classic, user agent)
     */
    if ( ! function_exists( 'wp_check_browser_version' ) ) {
        include_once ABSPATH . 'wp-admin/includes/dashboard.php';
    }

    $browser       = wp_check_browser_version();
    $odvm_platform = $browser['name'] . ' ' . $browser['version'] . ' | ' . $browser['platform'];
    $v5_days       = get_option( 'v5_days' );

    if ( (int) $post_id > 0 ) {
        $vote_status_by_ip     = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}vote5_votes WHERE post_id = %d AND ip = %s", $post_id, $ip ) );
        $ban_status_by_ip      = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}vote5_bans WHERE banned_ip = %s", $ip ) );
        $time_status_by_ip     = $wpdb->get_var( $wpdb->prepare( "SELECT UNIX_TIMESTAMP(CURRENT_TIMESTAMP) - UNIX_TIMESTAMP(time) AS vtime FROM {$wpdb->prefix}vote5_votes WHERE post_id = %d AND ip = %s ORDER BY time DESC LIMIT 1", $post_id, $ip ) );
        $cooldown_status_by_ip = $wpdb->get_var( $wpdb->prepare( "SELECT UNIX_TIMESTAMP(CURRENT_TIMESTAMP) - UNIX_TIMESTAMP(time) AS vtime FROM {$wpdb->prefix}vote5_votes WHERE ip = %s ORDER BY time DESC LIMIT 1", $ip ) );

        if ( ! isset( $_COOKIE[ 'v5-' . $post_id ] ) && intval( $ban_status_by_ip ) === 0 && ( $time_status_by_ip > ( $v5_days * 86400 ) || ! is_numeric( $time_status_by_ip ) ) && ( $cooldown_status_by_ip > 15 || ! is_numeric( $cooldown_status_by_ip ) ) ) {
            $like_new = (int) $like + 1;
            update_post_meta( $post_id, '_liked', $like_new );

            setcookie( 'v5-' . $post_id, time(), time() + ( $v5_days * 86400 ), '/' );

            $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}vote5_votes (time, post_id, ip, browser) VALUES (NOW(), %d, %s, %s)", $post_id, $ip, $odvm_platform ) );

            echo '0|' . esc_attr( $like_new );
        } else {
            echo '1|' . esc_attr( $like );
        }
    }

    wp_die();
}
