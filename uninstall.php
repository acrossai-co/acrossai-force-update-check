<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$afuc_option_like  = $wpdb->esc_like( '_transient_afuc_info_' ) . '%';
$afuc_timeout_like = $wpdb->esc_like( '_transient_timeout_afuc_info_' ) . '%';

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$afuc_option_like,
		$afuc_timeout_like
	)
);
