/**
 * Admin js file.
 *
 * @package Trackr_BD
 */

jQuery( document ).ready(
	function () {
		// Validate.
		const formTrackrBd = jQuery( '.js-form-trackr-bd' ).validate(
			{
				rules: {
					trackr_bd_web_container_id: {
						webContainerId: true
					},
					trackr_bd_web_container_url: {
						webContainerUrl: true
					},
					trackr_bd_webhooks_container_url: {
						url: true,
						webhooksContainerUrl: true,
					},
					trackr_bd_gtm_exclude_roles: {
						gtmExcludeRoles: true
					},
				},
				errorPlacement: function(error, element) {
					if ( element.attr( 'name' ) === 'trackr_bd_gtm_exclude_roles' ) {
						jQuery( '.js-trackr-bd-gtm-exclude-roles-message' ).empty().append( error );
					} else {
						error.insertAfter( element );
					}
				}
			}
		);

		// Add validate rules.
		jQuery.validator.addMethod(
			'webContainerId',
			function( value, element ) {
				if ( ! value ) {
					return true;
				}
				return value && /^GTM-.+$/.test( value );
			},
			'Container id must be in GTM-XXXXXX format'
		);
		jQuery.validator.addMethod(
			'webContainerUrl',
			function( value, element ) {
				if ( ! value ) {
					return true;
				}
				return /^https:\/\/[\w\-\.]+(\/[\w\-\.]+)*$/.test( value );
			},
			'URL must be entered with https:// and without slashes at the end'
		);
		jQuery.validator.addMethod(
			'webhooksContainerUrl',
			function( value, element ) {
				if ( ! value ) {
					return true;
				}

				const isPurchaseChecked   = jQuery( '#trackr_bd_webhooks_purchase' ).is( ':checked' );
				const isProcessingChecked = jQuery( '#trackr_bd_webhooks_processing' ).is( ':checked' );
				const isCompletedChecked  = jQuery( '#trackr_bd_webhooks_completed' ).is( ':checked' );
				const isRefundChecked     = jQuery( '#trackr_bd_webhooks_refund' ).is( ':checked' );

				return isPurchaseChecked || isProcessingChecked || isCompletedChecked || isRefundChecked;
			},
			'Select one or more webhooks'
		);
		jQuery.validator.addMethod(
			'gtmExcludeRoles',
			function( value, element ) {
				if ( value !== 'yes' ) {
					return true;
				}

				return jQuery( '.js-trackr_bd_gtm_exclude_list_roles:checked' ).length > 0;
			},
			'Select at least one role'
		);

		// Tab "General".
		pluginTrackrBd.changeContainerId();
		pluginTrackrBd.validateContainerIdByPlacementPlugin(); // tmp.
		jQuery( '.js-trackr_bd_placement' ).on(
			'click',
			function() {
				pluginTrackrBd.changeFieldPlacement(); // tmp.
				pluginTrackrBd.changeContainerId();
			}
		);

		pluginTrackrBd.changeExcludeGtmUserRoles();
		jQuery( '.js-trackr_bd_gtm_exclude_roles' ).on(
			'click',
			pluginTrackrBd.changeExcludeGtmUserRoles
		);
		// ----------

		// Tab "Data Layer".
		pluginTrackrBd.initTabDataLayer();
		jQuery( '#trackr_bd_data_layer_ecommerce, #trackr_bd_data_layer_leads' ).click(
			function() {
				pluginTrackrBd.initTabDataLayer();
			}
		);

		// Advanced parameters — activate native WP postbox toggle.
		const $advParams = jQuery( '#gtm-adv-params' );
		if ( $advParams.length ) {
			if ( typeof postboxes !== 'undefined' ) {
				postboxes.add_postbox_toggles( pagenow );
				const $sortable = jQuery( '#normal-sortables' );
				if ( $sortable.sortable( 'instance' ) ) {
					$sortable.sortable(
						'option',
						'cancel',
						$sortable.sortable( 'option', 'cancel' ) + ', #gtm-adv-params'
					);
				}

				// Collapse by default once, then keep user-driven state.
				if ( typeof getUserSetting === 'function' && typeof setUserSetting === 'function' ) {
					const wasDefaultApplied = getUserSetting( 'gtm_adv_params_default_closed' );
					if ( ! wasDefaultApplied ) {
						$advParams.addClass( 'closed' );
						postboxes.save_state( pagenow );
						setUserSetting( 'gtm_adv_params_default_closed', '1' );
					}
				} else {
					$advParams.addClass( 'closed' );
				}
			}

			// Meta key reveal on type change.
			$advParams.on( 'change', '.gtm-point-type-select', function () {
				const $row = jQuery( this ).closest( '.gtm-data-point-row' );
				$row.find( '.gtm-meta-key' ).toggleClass( 'is-visible', 'custom' === jQuery( this ).val() );
				pluginTrackrBd.updateAdvPreview( jQuery( this ).closest( '.gtm-adv-section' ) );
			} );

			// Add data point.
			$advParams.on( 'click', '.gtm-add-data-point', function () {
				const $section   = jQuery( this ).closest( '.gtm-adv-section' );
				const $container = $section.find( '.gtm-data-points-container' );
				const $rows      = $container.find( '.gtm-data-point-row' );
				const limit      = $section.data( 'points-limit' );
				const newIndex   = $rows.length;
				const $addBtn    = $container.find( '.gtm-add-data-point' ).detach();
				const $clone     = $rows.last().clone();

				$clone.find( '[name]' ).each( function () {
					jQuery( this ).attr( 'name', jQuery( this ).attr( 'name' ).replace(
						/\[points\]\[\d+\]/,
						'[points][' + newIndex + ']'
					) );
				} );
				$clone.find( 'select' ).prop( 'selectedIndex', 0 );
				$clone.find( 'input[type=text]' ).val( '' );
				$clone.find( '.gtm-meta-key' ).removeClass( 'is-visible' );
				$container.append( $clone ).append( $addBtn );

				$section.find( '.gtm-add-data-point' ).prop( 'disabled', $container.find( '.gtm-data-point-row' ).length >= limit );
				$container.find( '.gtm-remove-point' ).removeClass( 'is-hidden' );
				$section.find( '.gtm-separator-row' ).removeClass( 'is-hidden' );
				pluginTrackrBd.updateAdvPreview( $section );
			} );

			// Remove data point.
			$advParams.on( 'click', '.gtm-remove-point', function () {
				const $section   = jQuery( this ).closest( '.gtm-adv-section' );
				const $container = $section.find( '.gtm-data-points-container' );
				if ( $container.find( '.gtm-data-point-row' ).length <= 1 ) {
					return;
				}
				jQuery( this ).closest( '.gtm-data-point-row' ).remove();
				$container.find( '.gtm-data-point-row' ).each( function ( i ) {
					jQuery( this ).find( '[name]' ).each( function () {
						jQuery( this ).attr( 'name', jQuery( this ).attr( 'name' ).replace(
							/\[points\]\[\d+\]/,
							'[points][' + i + ']'
						) );
					} );
				} );
				$section.find( '.gtm-add-data-point' ).prop( 'disabled', false );
				if ( $container.find( '.gtm-data-point-row' ).length === 1 ) {
					$container.find( '.gtm-remove-point' ).addClass( 'is-hidden' );
					$section.find( '.gtm-separator-row' ).addClass( 'is-hidden' );
				}
				pluginTrackrBd.updateAdvPreview( $section );
			} );

			// Live preview on prefix / separator change.
			$advParams.on( 'input', '.gtm-prefix-input, .gtm-separator-input', function () {
				pluginTrackrBd.updateAdvPreview( jQuery( this ).closest( '.gtm-adv-section' ) );
			} );

			// Reset to defaults.
			$advParams.on( 'click', '.gtm-reset-to-defaults', function () {
				$advParams.find( '.gtm-adv-section' ).each( function () {
					const $section    = jQuery( this );
					const $container  = $section.find( '.gtm-data-points-container' );
					const defaultType = $section.data( 'default-point' );

					$container.find( '.gtm-data-point-row' ).not( ':first' ).remove();
					const $firstRow = $container.find( '.gtm-data-point-row' );
					$firstRow.find( '.gtm-point-type-select' ).val( defaultType );
					$firstRow.find( '.gtm-meta-key' ).val( '' ).removeClass( 'is-visible' );
					$firstRow.find( '.gtm-remove-point' ).addClass( 'is-hidden' );

					$section.find( '.gtm-prefix-input' ).val( '' );
					$section.find( '.gtm-separator-input' ).val( '' );
					$section.find( '.gtm-separator-row' ).addClass( 'is-hidden' );
					$section.find( '.gtm-add-data-point' ).prop( 'disabled', false );

					pluginTrackrBd.updateAdvPreview( $section );
				} );
			} );

			// Initial state.
			$advParams.find( '.gtm-adv-section' ).each( function () {
				const $section   = jQuery( this );
				const $container = $section.find( '.gtm-data-points-container' );
				const limit      = $section.data( 'points-limit' );
				$section.find( '.gtm-add-data-point' ).prop( 'disabled', $container.find( '.gtm-data-point-row' ).length >= limit );
				pluginTrackrBd.updateAdvPreview( $section );
			} );
		}
		// ----------

		// Tab "Webhooks".
		pluginTrackrBd.initTabWebhooks();
		jQuery( '#trackr_bd_webhooks_enable' ).click(
			function() {
				pluginTrackrBd.initTabWebhooks();
			}
		);

		jQuery( '.js-trackr-bd-connect' ).on(
			'click',
			function( e ) {
				e.preventDefault();

				const $button    = jQuery( this );
				const $key       = jQuery( '#trackr_bd_api_key' );
				const $elMessage = jQuery( '.js-trackr-bd-connect-message' );
				$elMessage.html( '<i>' + $elMessage.data( 'message-loading' ) + '</i>' );
				$button.prop( 'disabled', true );

				jQuery.post(
					varTrackrBd.ajax,
					{
						action: 'trackr_bd_connect',
						security: varTrackrBd.security,
						api_key: $key.val(),
					},
					function ( response ) {
						if ( ! response.success ) {
							$elMessage.empty().append( jQuery( '<span class="error">' ).text( response.data.message ) );
							return;
						}
						jQuery( '#trackr_bd_web_container_url' ).val( response.data.server_url );
						$key.val( '' ).attr( 'placeholder', response.data.masked_key );
						$elMessage.empty().append( jQuery( '<span class="success">' ).text( response.data.message ) );
					}
				).fail(
					function () {
						$elMessage.empty().append( jQuery( '<span class="error">' ).text( 'Request failed. Reload the page and try again.' ) );
					}
				).always(
					function () {
						$button.prop( 'disabled', false );
					}
				);
			}
		);

		jQuery( '.js-send-test-webhooks' ).on(
			'click',
			function( e ){
				e.preventDefault();

				formTrackrBd.element( "#trackr_bd_webhooks_container_url" );
				const $elMessage = jQuery( '.js-ajax-message' );
				$elMessage.html( '<i>' + $elMessage.data( 'message-loading' ) + '</i>' );

				jQuery.post(
					varTrackrBd.ajax,
					{
						action: 'trackr_bd_webhook_test',
						security: varTrackrBd.security,
					},
					function ( response ) {
						if ( ! response.success ) {
							$elMessage.html( '<span class="error">' + response.data.message + '</span>' );
							return false;
						}
						$elMessage.html( '<span class="success">' + response.data.message + '</span>' );
					}
				);
			}
		);
		// ----------
	}
);

const pluginTrackrBd = {
	initTabDataLayer: function() {
		const $elUserData = jQuery( '#trackr_bd_data_layer_user_data' );
		// User data goes with ecommerce events and with leads: it needs one of them on.
		if ( ! jQuery( '#trackr_bd_data_layer_ecommerce, #trackr_bd_data_layer_leads' ).is( ':checked' ) ) {
			$elUserData
				.prop( 'checked', false )
				.prop( 'disabled', true );
		} else {
			$elUserData.prop( 'disabled', false );
		}
	},

	initTabWebhooks: function() {
		const $elContainerUrl = jQuery( '#trackr_bd_webhooks_container_url' );
		const $elPurchase     = jQuery( '#trackr_bd_webhooks_purchase' );
		const $elRefund       = jQuery( '#trackr_bd_webhooks_refund' );
		const $btnTest        = jQuery( '.js-send-test-webhooks' );

		if ( false === jQuery( '#trackr_bd_webhooks_enable' ).is( ':checked' ) ) {
			$elContainerUrl.prop( 'disabled', true );
			$elPurchase.prop( 'checked', false )
				.prop( 'disabled', true );
			$elRefund.prop( 'checked', false )
				.prop( 'disabled', true );
			$btnTest.prop( 'disabled', true );
		} else {
			$elContainerUrl.prop( 'disabled', false );
			$elPurchase.prop( 'disabled', false );
			$elRefund.prop( 'disabled', false );
			$btnTest.prop( 'disabled', false );
		}
	},


	changeContainerId: function() {
		const val   = jQuery( '.js-trackr_bd_placement:checked' ).val();
		const $elCI = jQuery( '#trackr_bd_web_container_id' );

		if ( [ 'code', 'plugin', 'gtm_consent' ].includes( val ) ) {
			$elCI.rules(
				'add',
				{
					required: true,
				}
			);
		} else {
			$elCI.rules( 'remove', 'required' );
		}
	},

	changeExcludeGtmUserRoles: function() {
		const excludeRolesValue = jQuery( '.js-trackr_bd_gtm_exclude_roles:checked' ).val();
		const $block            = jQuery( '.js-trackr-bd-gtm-exclude-roles-block' );

		if ( 'yes' === excludeRolesValue ) {
			$block.show();
		} else {
			$block.hide();
		}
	},

	changeFieldPlacement: function() {
		const $placementPlugin = jQuery( 'input[type=hidden]#trackr_bd_placement-plugin' );
		if ( ! $placementPlugin.length ) {
			return;
		}

		const name = 'trackr_bd_placement';
		$placementPlugin.attr( 'name', name + '-tmp' );

		jQuery( '.js-trackr_bd_placement' ).each(
			function() {
				jQuery( this ).attr( 'name', name );
			}
		);
	},

	validateContainerIdByPlacementPlugin: function() {
		const $placementPlugin = jQuery( 'input[type=hidden]#trackr_bd_placement-plugin' );
		if ( ! $placementPlugin.length ) {
			return;
		}

		if ( 'plugin' === $placementPlugin.val() ) {
			jQuery( '#trackr_bd_web_container_id' ).rules(
				'add',
				{
					required: true,
				}
			);
		}
	},

	/**
	 * Recompute and display the Result preview for a builder or source section.
	 *
	 * @param {jQuery} $section The .gtm-adv-section element.
	 */
	updateAdvPreview: function( $section ) {
		const $preview = $section.find( '.gtm-result-preview' );
		if ( ! $preview.length ) {
			return;
		}

		const exampleValues = {
			parent_id:    '1530',
			product_id:   '1602',
			sku:          'C33S020636',
			gtin:         '12345678',
			custom:       'customValue',
		};

		const prefix    = $section.find( '.gtm-prefix-input' ).val() || '';
		const separator = $section.find( '.gtm-separator-input' ).val() || '';
		const parts     = [];

		$section.find( '.gtm-point-type-select' ).each( function() {
			const type  = jQuery( this ).val();
			const value = exampleValues[ type ] || '';
			if ( value !== '' ) {
				parts.push( value );
			}
		} );

		$preview.text( prefix + parts.join( separator ) || '\u2014' );
	},
};
