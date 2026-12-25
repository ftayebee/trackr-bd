<?php

use PHPUnit\Framework\TestCase;

/** A site can keep the event names its GTM triggers already listen for. */
class EventNamesTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options'] = array();
	}

	public function test_names_are_the_plugins_own_by_default(): void {
		$this->assertSame( 'view_item', Trackr_BD_Helpers::get_data_layer_event_name( 'view_item' ) );
	}

	public function test_a_changed_name_is_pushed_and_maps_back(): void {
		update_option( 'trackr_bd_data_layer_event_names', array( 'generate_lead' => 'Lead' ) );

		$this->assertSame( 'Lead', Trackr_BD_Helpers::get_data_layer_event_name( 'generate_lead' ) );
		$this->assertSame( 'generate_lead', Trackr_BD_Helpers::get_raw_event_name( 'Lead' ) );
		$this->assertSame( 'view_item', Trackr_BD_Helpers::get_data_layer_event_name( 'view_item' ) );
	}

	public function test_sanitize_keeps_known_events_and_safe_characters(): void {
		$this->assertSame(
			array( 'view_item' => 'ViewContent' ),
			Trackr_BD_Helpers::sanitize_event_names(
				array(
					'view_item'   => ' View<Content>" ',
					'add_to_cart' => 'add_to_cart',
					'purchase'    => '',
					'sign_up'     => array( 'x' ),
					'made_up'     => 'Nope',
				)
			)
		);
		$this->assertSame( array(), Trackr_BD_Helpers::sanitize_event_names( 'x' ) );
	}
}
