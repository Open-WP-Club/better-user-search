<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Exit if we don't see the uninstall flag
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Keep everything when the site owner chose to keep the data.
if ( 'yes' === get_option( 'bu_search_keep_data' ) ) {
	return;
}

// Global DB object
global $wpdb;

// Clean up our options
delete_option( 'bu_search_meta_keys' );

// Clean up our MySQL table
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}better_user_search_meta_keys" );delete_option( 'bu_search_dropped_table' );

delete_option( 'bu_search_keep_data' );
