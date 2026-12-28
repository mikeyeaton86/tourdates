<?php
/**
 * Removes Laminate settings when the plugin is deleted. Shows are kept as posts so no artist data is lost by accident.
 *
 * @package LaminateTourDates
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lamtd_settings' );
delete_option( 'lamtd_notice_dismissed' );
delete_option( 'lamtd_sample' );
delete_option( 'lamtd_local_fonts' );
delete_option( 'lamtd_styles' );
delete_option( 'lamtd_earlier_looks' );
delete_option( 'lamtd_layout' );
delete_option( 'lamtd_elements_off' );
