<?php
/**
 * Removes Arc settings when the plugin is deleted. Shows are kept as posts so no artist data is lost by accident.
 *
 * @package ArcTourDates
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'arctd_settings' );
delete_option( 'arctd_notice_dismissed' );
