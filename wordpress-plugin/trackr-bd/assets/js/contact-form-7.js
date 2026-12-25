/**
 * Pushes a lead to the dataLayer when Contact Form 7 has sent a message.
 *
 * wpcf7mailsent fires only on success: never for a validation error, spam or a failed email.
 *
 * @package Trackr_BD
 */

document.addEventListener(
	'wpcf7mailsent',
	function ( e ) {
		var detail = e.detail || {};
		// Added to the form's response by Trackr_BD_Event_Lead::feedback_response().
		var lead  = ( detail.apiResponse && detail.apiResponse.trackr_bd ) || {};
		var event = {
			event: varTrackrBdLead.event,
			form_id: String( detail.contactFormId || '' ),
			form_name: lead.form_name || '',
			form_plugin: 'contact-form-7',
		};

		if ( lead.event_id ) {
			event.event_id = lead.event_id;
		} else {
			event.event_id = 'generate_lead_' + Date.now().toString( 16 ) + Math.random().toString( 16 ).slice( 2, 10 );
		}

		if ( lead.user_data ) {
			event.user_data = lead.user_data;
		}

		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push( { ecommerce: null } );
		window.dataLayer.push( event );
	}
);
