<?php
/**
 * Removes Gobo settings when the plugin is deleted. Shows are kept as posts so no artist data is lost by accident.
 *
 * @package GoboTourDates
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'gobotd_settings' );
delete_option( 'gobotd_notice_dismissed' );
delete_option( 'gobotd_sample' );
delete_option( 'gobotd_local_fonts' );
delete_option( 'gobotd_styles' );
