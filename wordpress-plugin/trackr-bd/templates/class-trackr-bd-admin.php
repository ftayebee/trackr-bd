<?php
/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://trackr.bd
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/admin/partials
 */

defined( 'ABSPATH' ) || exit;

$tab = Trackr_BD_Admin_Settings::get_settings_tab(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
?>

<div id="trackr-bd-admin-settings" class="wrap">
	<h2><?php esc_html_e( 'Trackr BD – Server-side Tracking', 'trackr-bd' ); ?></h2>

	<div class="tabinfo">
		<strong>
			<?php esc_html_e( 'New to server-side tracking? Follow the', 'trackr-bd' ); ?>
			<a href="https://trackr.bd/docs" target="_blank">
				<?php esc_html_e( 'Trackr BD setup guide', 'trackr-bd' ); ?>
			</a>.
		</strong>
	</div>

	<div class="nav-tab-wrapper wp-clearfix">
		<a href="<?php echo esc_url( remove_query_arg( 'tab' ) ); ?>" class="nav-tab<?php echo 'general' === $tab ? ' nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'General', 'trackr-bd' ); ?>
		</a>

		<?php if ( Trackr_BD_Helpers::is_plugin_wc_enabled() ) : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'tab' => 'data-layer' ) ) ); ?>" class="nav-tab<?php echo 'data-layer' === $tab ? ' nav-tab-active' : ''; ?>">
				<?php esc_html_e( 'Data Layer', 'trackr-bd' ); ?>
			</a>
		<?php else : ?>
			<div class="nav-tab tab-disabled" title="<?php esc_html_e( 'Activate WooCommerce plugin', 'trackr-bd' ); ?>">
				<?php esc_html_e( 'Data Layer', 'trackr-bd' ); ?>
			</div>
		<?php endif; ?>

		<?php if ( Trackr_BD_Helpers::is_plugin_wc_enabled() ) : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'tab' => 'webhooks' ) ) ); ?>" class="nav-tab<?php echo 'webhooks' === $tab ? ' nav-tab-active' : ''; ?>">
				<?php esc_html_e( 'Webhooks', 'trackr-bd' ); ?>
			</a>
		<?php else : ?>
			<div class="nav-tab tab-disabled" title="<?php esc_html_e( 'Activate WooCommerce plugin', 'trackr-bd' ); ?>">
				<?php esc_html_e( 'Webhooks', 'trackr-bd' ); ?>
			</div>
		<?php endif; ?>
	</div>

	<form action="options.php" method="post" class="js-form-trackr-bd">
		<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" ?>

		<?php settings_fields( TRACKR_BD_ADMIN_GROUP ); ?>
		<?php do_settings_sections( TRACKR_BD_ADMIN_SLUG ); ?>

		<?php if ( 'data-layer' === $tab ) : ?>
			<?php wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce' ); ?>
			<?php wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce' ); ?>
			<div class="metabox-holder">
				<?php do_meta_boxes( 'settings_page_' . TRACKR_BD_ADMIN_SLUG, 'normal', null ); ?>
			</div>
		<?php endif; ?>

		<?php if ( Trackr_BD_Admin_Settings_Webhooks::TAB === $tab ) : ?>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th style="font-weight: normal;">
							<button type="button" class="button | js-send-test-webhooks">
								<?php esc_html_e( 'Send test webhook', 'trackr-bd' ); ?>
							</button>
							<p>
								<?php esc_html_e( 'If you have made changes to the settings, first save them before sending the test.', 'trackr-bd' ); ?>
							</p>
						</th>
						<td class="js-ajax-message" data-message-loading="<?php esc_html_e( 'Sending...', 'trackr-bd' ); ?>"></td>
					</tr>
				</tbody>
			</table>
		<?php endif; ?>

		<?php submit_button( '', 'primary', 'submit', true, array( 'id' => 'trackr-bd-btn-submit' ) ); ?>
	</form>
</div>
