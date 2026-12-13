<?php
/**
 * Runs when the plugin is deleted: removes the container API key and what was cached with it. Tracking settings are
 * kept, so reinstalling picks up where the shop left off.
 *
 * @package Trackr_BD
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'trackr_bd_api_key' );
delete_option( 'trackr_bd_connected_container' );
delete_transient( 'trackr_bd_update_check' );
