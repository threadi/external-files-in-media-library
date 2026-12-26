/**
 * Run the complete connection test of a service and show its results.
 *
 * @param {string} type    The name of the service.
 * @param {object} fields  The fields of the connection.
 * @param {number} term_id The ID of the used external source.
 * @param {string} directory The actual directory.
 */
function efml_connection_test( type, fields, term_id, directory ) {
  // show a dialog while the test is running.
  efml_create_dialog( {
    detail: {
      className: 'efml',
      title: efmlConnectionTestVars.title,
      texts: [ '<p class="efml-connection-test-running"><span class="spinner is-active"></span> <span role="status">' + efmlConnectionTestVars.text + '</span></p>' ],
      buttons: []
    }
  } );

  // run the test.
  efml_connection_test_run( type, fields, term_id, directory );
}

/**
 * Run the connection test of an external source, as soon as its dialog is shown.
 */
function efml_connection_test_load() {
  let element = jQuery( '#efml-connection-test' );

  // bail if the dialog is not visible or the test is already running.
  if ( ! element.length || element.data( 'running' ) ) {
    return;
  }
  element.data( 'running', true );
  efml_connection_test_run( element.data( 'type' ), {}, element.data( 'term' ), '' );
}

/**
 * Send the request for the connection test and show its report.
 *
 * @param {string} type    The name of the service.
 * @param {object} fields  The fields of the connection.
 * @param {number} term_id The ID of the used external source.
 * @param {string} directory The actual directory.
 */
function efml_connection_test_run( type, fields, term_id, directory ) {
  jQuery.ajax( {
    url: efmlConnectionTestVars.ajax_url,
    type: 'POST',
    data: {
      action: 'efml_connection_test',
      type: type,
      fields: fields,
      term_id: term_id,
      directory: directory,
      nonce: efmlConnectionTestVars.nonce,
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown );
    },
    success: function( dialog_config ) {
      efml_create_dialog( dialog_config );
    }
  } );
}

/**
 * Copy the technical details of a report.
 */
jQuery( document ).on( 'click', '.efml-connection-test-copy', function() {
  let button = jQuery( this );
  let text = button.siblings( 'pre' ).text();
  let copied = function() {
    button.text( efmlConnectionTestVars.copied );
  };

  let copy = function() {
    if ( efml_copy_to_clipboard( text ) ) {
      copied();
    }
  };

  // use the clipboard of the browser, which is only available via HTTPS and could be denied.
  if ( navigator.clipboard ) {
    navigator.clipboard.writeText( text ).then( copied, copy );
  } else {
    copy();
  }
} );

/**
 * Start the test, which has been requested via URL (e.g. from the widget in the dashboard).
 */
jQuery( window ).on( 'load', function() {
  let source = efmlConnectionTestVars.source;
  if ( source && source.term ) {
    // remove the request from the URL, so a reload does not start it again.
    let url = new URL( window.location.href );
    url.searchParams.delete( 'efml_connection_test' );
    url.searchParams.delete( 'efml_ct_nonce' );
    window.history.replaceState( null, '', url );
    efml_connection_test( source.type, {}, source.term, '' );
  }
} );
