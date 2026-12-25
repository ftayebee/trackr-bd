<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tracking by code.
 */
class Trackr_BD_Tracking_Code {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if (
			! Trackr_BD_Helpers::is_enable_placement_code() &&
			! Trackr_BD_Helpers::is_enable_placement_gtm_consent()
		) {
			return;
		}

		// phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.InlineComment.InvalidEndChar
		// add_action( 'login_head', array( $this, 'wp_head' ) );
		// After GTM4WP's own snippet, so ours can see that the container is already loading.
		add_action( 'wp_head', array( $this, 'wp_head' ), Trackr_BD_Helpers::is_plugin_gtm4wp_enabled() ? 99 : 10 );
	}

	/**
	 * Add GTM Head.
	 *
	 * @return void
	 */
	public function wp_head() {
		if ( Trackr_BD_Helpers::is_current_user_gtm_excluded() ) {
			return;
		}

		$this->print_login_state( is_user_logged_in() );

		if ( Trackr_BD_Helpers::is_enable_placement_gtm_consent() ) {
			$this->print_gtm_consent_loader();
		}

		$this->print_default_gtm_code();
	}

	/**
	 * Print the login state into the dataLayer.
	 *
	 * Pushed without an event, so no trigger fires and GTM only stores the key,
	 * for every later event to read. Plain script, so the consent gate does not
	 * hold it back.
	 *
	 * @param  bool $is_logged_in Whether the visitor is logged in.
	 * @return void
	 */
	private function print_login_state( $is_logged_in ) {
		$data_layer = array( 'login_state' => $is_logged_in ? 'logged-in' : 'logged-out' );
		?>
		<script>
			window.dataLayer = window.dataLayer || [];
			window.dataLayer.push(<?php echo Trackr_BD_Helpers::array_to_json( $data_layer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>);
		</script>
		<?php
	}

	/**
	 * Print the standard GTM snippet, loading from the Trackr container URL (or Google when none is set).
	 *
	 * With a Tag serving path the URL is Google's path-mode one: <server URL><path>/, no gtm.js and no id. Does nothing
	 * when a snippet above it (the theme's, another plugin's) already loads the same container: twice would send every
	 * event twice.
	 *
	 * @return void
	 */
	private function print_default_gtm_code() {
		$has_path = '' !== Trackr_BD_Gtm_Loader::serving_path();

		// phpcs:ignore Squiz.Strings.DoubleQuoteUsage.NotRequired
		echo "\n
		<!-- Google Tag Manager -->
		<script" . $this->print_tag_script_attrs() /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ . ">(function(w,d,s,l,i){var g=w.google_tag_manager,a=d.scripts,n=0,o;if(g&&g[i])return;
		        for(;n<a.length;n++){o=a[n];if(o!==d.currentScript&&(!o.type||/javascript/.test(o.type))&&
		        (o.src?o.src.indexOf('id='+i)>-1:o.text.indexOf('gtm.start')>-1&&o.text.indexOf(i)>-1))return;}
		        w[l]=w[l]||[];w[l].push({'gtm.start': 
		            new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
		        j=d.createElement(s),dl=l!='dataLayer'?'" . ( $has_path ? '?' : '&' ) . "l='+l:'';j.async=true;j.src=
		        '" . esc_js( Trackr_BD_Gtm_Loader::base_url() ) . "'" . ( $has_path ? '' : '+i' ) . "+dl;f.parentNode.insertBefore(j,f);
		    })(window,document,'script','dataLayer','" . esc_js( Trackr_BD_Helpers::get_gtm_container_id() ) . "');</script>
		<!-- End Google Tag Manager -->
		";
	}

	/**
	 * Print GTM Consent Loader Code.
	 *
	 * Releases the `#custom-loader` element printed after it once the latest
	 * consent state grants `ad_storage` or `analytics_storage`, the way Google
	 * merges `consent default|update` commands: per key, the last value wins.
	 * A consent tool that restores a stored grant in `wp_head` before this
	 * script (CookieYes) is found by the start-up scan, while the element
	 * isn't parsed yet, so the release then waits for DOMContentLoaded.
	 *
	 * @return void
	 */
	private function print_gtm_consent_loader() {
		echo '<script>!function(){"use strict";var t={window:window,gtmVariable:"dataLayer",onConsentGranted:function(){var t,e,n;t="custom-loader",(t=document.getElementById(t))&&"text/plain"===t.type&&(t.type="text/javascript",n=t.cloneNode(!0),null!=(e=t.parentNode))&&e.replaceChild(n,t)}},e=t.window,n=t.gtmVariable,a=t.onConsentGranted,o=e[n]=e[n]||[],s={},r=!1,d=!1,u=o.push;function c(t){var e=t&&"consent"===t[0]&&("default"===t[1]||"update"===t[1])&&t[2];e&&"object"==typeof e&&(e.ad_storage&&(s.ad_storage=e.ad_storage),e.analytics_storage&&(s.analytics_storage=e.analytics_storage))}function i(){r||"granted"!==s.ad_storage&&"granted"!==s.analytics_storage||(document.getElementById("custom-loader")?(r=!0,a()):"loading"!==document.readyState||d||(d=!0,document.addEventListener("DOMContentLoaded",i)))}for(var l=0;l<o.length;l++)c(o[l]);o.push=function(){for(var t=u.apply(o,arguments),e=0;e<arguments.length;e++)c(arguments[e]);return i(),t},i()}();</script>';
	}

	/**
	 * Print tag script attrs.
	 *
	 * @return string
	 */
	private function print_tag_script_attrs() {
		if ( Trackr_BD_Helpers::is_enable_placement_gtm_consent() ) {
			return ' type="text/plain" id="custom-loader"';
		}
		return '';
	}
}
