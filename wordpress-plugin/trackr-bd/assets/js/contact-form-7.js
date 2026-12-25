/**
 * Pushes a lead to the dataLayer when Contact Form 7 has sent a message.
 *
 * wpcf7mailsent fires only on success: never for a validation error, spam or a failed email.
 *
 * It is heard on window, before and after every listener on the document, where GTM tags and other scripts listen. If
 * one of them pushed the same event for this submission, ours is left out: a lead must not be counted twice.
 *
 * @package Trackr_BD
 */

( function () {
	var before = [];
	var sent   = {};

	window.addEventListener(
		'wpcf7mailsent',
		function () {
			before = ( window.dataLayer || [] ).slice();
		},
		true
	);

	window.addEventListener(
		'wpcf7mailsent',
		function ( e ) {
			var detail = e.detail || {};
			// Added to the form's response by Trackr_BD_Event_Lead::feedback_response().
			var lead = ( detail.apiResponse && detail.apiResponse.trackr_bd ) || {};

			// Not one of the forms chosen under Settings, Trackr BD, Data Layer.
			if ( lead.skip ) {
				return;
			}

			var id = lead.event_id || 'generate_lead_' + Date.now().toString( 16 ) + Math.random().toString( 16 ).slice( 2, 10 );
			if ( sent[ id ] ) {
				return;
			}
			sent[ id ] = true;

			window.dataLayer = window.dataLayer || [];

			var alreadyPushed = window.dataLayer.some(
				function ( item ) {
					return item && item.event === varTrackrBdLead.event && -1 === before.indexOf( item );
				}
			);
			if ( alreadyPushed ) {
				if ( window.console && console.warn ) {
					console.warn( 'Trackr BD: another script already pushed "' + varTrackrBdLead.event + '" for this form, so Trackr BD did not. Remove that listener to get the event ID Meta needs to match browser and server leads.' );
				}
				return;
			}

			var event = {
				event: varTrackrBdLead.event,
				event_id: id,
				form_id: String( detail.contactFormId || '' ),
				form_name: lead.form_name || '',
				form_plugin: 'contact-form-7',
			};
			if ( lead.user_data ) {
				event.user_data = lead.user_data;
			}

			window.dataLayer.push( { ecommerce: null } );
			window.dataLayer.push( event );
		}
	);
} )();
