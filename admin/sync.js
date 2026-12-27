jQuery(document).ready(function($) {
  /**
   * Add AJAX-functionality to show config settings for sync.
   */
  $( "span.efml-sync" ).on( 'click', function (e) {
    e.preventDefault();

    // send request
    $.ajax({
      url: efmlJsSyncVars.ajax_url,
      type: 'post',
      data: {
        term_id: $(this).data('term-id'),
        action: 'efml_get_sync_config_dialog',
        nonce: efmlJsSyncVars.sync_config_nonce
      },
      beforeSend: function() {
        // show loading dialog.
        let dialog_config = {
          detail: {
            className: 'is-loading',
            title: efmlJsSyncVars.title_loading,
            texts: [
              '<p>' + efmlJsSyncVars.text_loading + '</p>'
            ],
          }
        }
        efml_create_dialog( dialog_config );
      },
      error: function( jqXHR, textStatus, errorThrown ) {
        efml_ajax_error_dialog( errorThrown )
      },
      success: function (response) {
        efml_create_dialog( response );
      }
    });
  });

  /**
   * Save sync changes via toggle.
   */
  $('.synchronization .eml-switch-toggle input:not([readonly])').on("change", function() {
    // get the wrapping object.
    let wrapper_obj = $(this).parents('.eml-switch-toggle');

    // send request.
    jQuery.ajax( {
      url: efmlJsSyncVars.ajax_url,
      type: 'post',
      data: {
        term_id: $( this ).data( 'term-id' ),
        state: $( this ).val(),
        action: 'efml_change_sync_state',
        nonce: efmlJsSyncVars.sync_state_nonce
      },
      beforeSend: function() {
        wrapper_obj.find('input').attr('readonly', true );
      },
      error: function (jqXHR, textStatus, errorThrown) {
        efml_ajax_error_dialog( errorThrown )
      },
      success: function() {
        wrapper_obj.find('input').attr('readonly', false );
      }
    });
  });
});

/**
 * State of the request, which starts a synchronization: whether it has been finished or has failed, and the
 * dialog with its result, if it returned one (e.g. if the synchronization continues in the background).
 */
let efml_sync_request = { done: false, failed: false, dialog: null };

/**
 * Start sync of entries from given directory.
 *
 * @param method
 * @param term_id
 * @param changes The changes chosen in the preview (optional, all are made without it).
 */
function efml_sync_from_directory( method, term_id, changes ) {
  // reset the state of the request.
  efml_sync_request = { done: false, failed: false, dialog: null };

  // collect the data.
  let data = {
    action: 'efml_sync_from_directory',
    method: method,
    term: term_id,
    nonce: efmlJsSyncVars.sync_nonce,
    in_parts: 1,
  };
  if ( changes ) {
    data.changes = changes;
  }

  // send request.
  jQuery.ajax({
    url: efmlJsSyncVars.ajax_url,
    type: 'post',
    data: data,
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_sync_request.done = true;
      efml_sync_request.failed = true;
      efml_ajax_error_dialog( errorThrown )
    },
    success: function( response ) {
      efml_sync_handle_response( response, data );
    },
    beforeSend: function() {
      // show progress.
      let dialog_config = {
        detail: {
          className: 'eml',
          title: efmlJsSyncVars.title_sync_progress,
          progressbar: {
            active: true,
            progress: 0,
            id: 'progress',
            label_id: 'progress_status'
          },
        }
      }
      efml_create_dialog( dialog_config );

      // get info about progress.
      setTimeout(function() { efml_sync_get_info() }, efmlJsSyncVars.info_timeout);
    }
  });
}

/**
 * Handle the answer to a request of a synchronization: continue it with the next request, until it is finished.
 *
 * @param response The answer.
 * @param data The data of the request.
 */
function efml_sync_handle_response( response, data ) {
  // continue the synchronization, so no request runs into a timeout.
  if ( response && response.data && response.data.continue ) {
    setTimeout( function() {
      jQuery.ajax( {
        url: efmlJsSyncVars.ajax_url,
        type: 'post',
        data: {
          action: data.action,
          method: data.method,
          term: data.term,
          nonce: data.nonce,
          continue: 1,
        },
        error: function( jqXHR, textStatus, errorThrown ) {
          efml_sync_request.done = true;
          efml_sync_request.failed = true;
          efml_ajax_error_dialog( errorThrown )
        },
        success: function( response ) {
          efml_sync_handle_response( response, data );
        }
      } );
    }, efmlJsSyncVars.info_timeout );
    return;
  }

  // show an error, if the synchronization could not be started or continued and the answer does not explain it.
  if ( ! response || ( ! response.success && ! ( response.data && response.data.dialog ) ) ) {
    efml_sync_request.done = true;
    efml_sync_request.failed = true;
    efml_ajax_error_dialog( efmlJsSyncVars.text_invalid_response );
    return;
  }

  // remember the end of the request and its dialog: it is shown, when the progress is not running anymore.
  efml_sync_request.done = true;
  if ( response && response.data && response.data.dialog ) {
    efml_sync_request.dialog = response.data.dialog;
  }
}

/**
 * Load the preview of a synchronization, as soon as its dialog is shown.
 *
 * Large external sources are compared in several requests. It ends, if the dialog has been closed.
 *
 * @param is_continued Whether this continues a preview (optional).
 */
function efml_sync_load_preview( is_continued ) {
  // bail if the dialog is not visible (anymore).
  let element = document.getElementById( 'efml-sync-preview' );
  if ( ! element ) {
    return;
  }

  efml_sync_preview_request(
    {
      action: 'efml_get_sync_preview',
      term: element.dataset.term,
      continue: true === is_continued ? 1 : 0,
    },
    function( data ) {
      // bail if the dialog has been closed or opened again for another request.
      if ( ! element.isConnected ) {
        return;
      }

      // show the preview.
      if ( data.dialog ) {
        efml_create_dialog( data.dialog );
        return;
      }

      // show the progress and continue.
      element.querySelector( '[role="status"]' ).textContent = data.status;
      efml_sync_load_preview( true );
    },
    function() {
      return element.isConnected;
    }
  );
}

/**
 * Send a request for the preview of a synchronization.
 *
 * @param data The data to send.
 * @param success The function to call with the answer.
 * @param is_needed Function, which returns whether an error should be shown (optional).
 */
function efml_sync_preview_request( data, success, is_needed ) {
  data.nonce = efmlJsSyncVars.sync_nonce;
  jQuery.ajax( {
    url: efmlJsSyncVars.ajax_url,
    type: 'post',
    data: data,
    error: function( jqXHR, textStatus, errorThrown ) {
      if ( ! is_needed || is_needed() ) {
        efml_ajax_error_dialog( errorThrown );
      }
    },
    success: function( response ) {
      if ( response && response.success && response.data ) {
        success( response.data );
      } else if ( ! is_needed || is_needed() ) {
        efml_ajax_error_dialog( efmlJsSyncVars.text_invalid_response );
      }
    }
  } );
}

/**
 * Enable the button to start the synchronization only, if any change is chosen in the preview.
 */
function efml_sync_update_button() {
  let is_chosen = jQuery( '.efml-sync-change:checked' ).length > 0;
  jQuery( '.efml-sync-start' ).prop( 'disabled', ! is_chosen ).toggleClass( 'is-primary', is_chosen ).toggleClass( 'is-secondary', ! is_chosen );
}
jQuery( document ).on( 'change', '.efml-sync-change', efml_sync_update_button );

/**
 * Start the synchronization with the changes, which are chosen in the preview.
 *
 * @param method
 * @param term_id
 */
function efml_sync_changes( method, term_id ) {
  let changes = jQuery( '.efml-sync-change:checked' ).map( function() {
    return this.value;
  } ).get();

  // bail if nothing has been chosen.
  if ( 0 === changes.length ) {
    return;
  }

  efml_sync_from_directory( method, term_id, changes );
}

/**
 * Show or hide the preview of synchronizations for the actual user and show the next dialog.
 *
 * @param method
 * @param term_id
 * @param hide 1 to hide it.
 */
function efml_sync_set_preview( method, term_id, hide ) {
  efml_sync_preview_request(
    {
      action: 'efml_set_sync_preview',
      method: method,
      term: term_id,
      hide: hide,
    },
    function( data ) {
      efml_create_dialog( data.dialog );
    }
  );
}

/**
 * Get info about running sync of files.
 */
function efml_sync_get_info() {
  jQuery.ajax( {
    type: "POST",
    url: efmlJsSyncVars.ajax_url,
    data: {
      'action': 'efml_get_sync_info',
      'nonce': efmlJsSyncVars.get_info_sync_nonce
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function (data) {
      let count = parseInt( data[0] );
      let max = parseInt( data[1] );
      let running = parseInt( data[2] );
      let status = data[3];
      let dialog_config = data[4];

      // show progress.
      jQuery( '#progress' ).attr( 'value', (count / max) * 100 );
      jQuery( '#progress_status' ).html( status );

      /**
       * If import is still running, get next info in xy ms.
       * If import is not running and error occurred, show the error.
       * If import is not running and no error occurred, show ok-message.
       */
      // bail if the request to start the synchronization has failed: its error is shown.
      if ( efml_sync_request.failed ) {
        return;
      }

      // check again, while the synchronization is running or its request has not been finished.
      if ( running >= 1 || ! efml_sync_request.done ) {
        setTimeout( function () {
          efml_sync_get_info()
        }, efmlJsSyncVars.info_timeout );
      }
      else {
        // show the result: the one of the request (e.g. "continues in the background") or the one of the progress.
        efml_create_dialog( efml_sync_request.dialog ? efml_sync_request.dialog : dialog_config );
      }
    }
  });
}

/**
 * Update the synchronization config for single external directory.
 */
function efml_sync_save_config() {
  // bail if any required field is not checked.
  let required_fields = jQuery( '.efml-sync-config :input[required]:visible' );
  if( required_fields.length > 0 && ! required_fields.is(":checked") ) {
    required_fields.parent().addClass( 'error' )
    return;
  }
  required_fields.parent().removeClass( 'error' );

  // get fields from the form.
  let fields = {};
  jQuery('.efml-sync-config select, .efml-sync-config input[type="date"], .efml-sync-config input[type="email"], .efml-sync-config input[type="number"]').each(function(){
    fields[jQuery(this).attr('id')] = jQuery(this).val();
  });
  jQuery('.efml-sync-config input[type="checkbox"]').each(function(){
    if( jQuery(this).is(':checked') ) {
      if( jQuery( this ).attr( 'name' ).indexOf('[') >= 0 ) {
        if (!fields[jQuery( this ).attr( 'name' ).replace( '[', '' ).replace( ']', '' )]) {
          fields[jQuery( this ).attr( 'name' ).replace( '[', '' ).replace( ']', '' )] = {};
        }
        fields[jQuery( this ).attr( 'name' ).replace( '[', '' ).replace( ']', '' )][jQuery( this ).val()] = 1;
      }
      else {
        fields[jQuery( this ).attr( 'name' )] = 1;
      }
    }
  });
  fields['term_id'] = jQuery('#term_id').val();

  // send also, if the automatic synchronization should be disabled.
  fields['sync'] = jQuery( '.efml-sync-config #sync' ).is( ':checked' ) ? 1 : 0;

  // send request.
  jQuery.ajax({
    url: efmlJsSyncVars.ajax_url,
    type: 'post',
    data: {
      action: 'efml_sync_save_config',
      fields: fields,
      nonce: efmlJsSyncVars.sync_save_config_nonce,
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function (response) {
      efml_create_dialog( response );
    }
  });
}

/**
* Start deletion of synced entries from given directory.
*
* @param method
* @param term_id
*/
function efml_delete_synced_from_directory( method, term_id ) {
  // send request.
  jQuery.ajax({
    url: efmlJsSyncVars.ajax_url,
    type: 'post',
    data: {
      action: 'efml_delete_synced_from_directory',
      method: method,
      term: term_id,
      nonce: efmlJsSyncVars.delete_sync_nonce,
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    beforeSend: function() {
      // show progress.
      let dialog_config = {
        detail: {
          className: 'eml',
          title: efmlJsSyncVars.title_sync_progress,
          progressbar: {
            active: true,
            progress: 0,
            id: 'progress',
            label_id: 'progress_status'
          },
        }
      }
      efml_create_dialog( dialog_config );

      // get info about progress.
      setTimeout(function() { efml_delete_synced_get_info() }, efmlJsSyncVars.info_timeout);
    }
  });
}

/**
 * Get info about running deletion of synced files.
 */
function efml_delete_synced_get_info() {
  jQuery.ajax( {
    type: "POST",
    url: efmlJsSyncVars.ajax_url,
    data: {
      'action': 'efml_get_delete_synced_info',
      'nonce': efmlJsSyncVars.get_delete_sync_info_nonce
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function (data) {
      let count = parseInt( data[0] );
      let max = parseInt( data[1] );
      let running = parseInt( data[2] );
      let status = data[3];
      let dialog_config = data[4];

      // show progress.
      jQuery( '#progress' ).attr( 'value', (count / max) * 100 );
      jQuery( '#progress_status' ).html( status );

      /**
       * If import is still running, get next info in xy ms.
       * If import is not running and error occurred, show the error.
       * If import is not running and no error occurred, show ok-message.
       */
      if ( running >= 1 ) {
        setTimeout( function () {
          efml_delete_synced_get_info()
        }, efmlJsSyncVars.info_timeout );
      }
      else {
        efml_create_dialog( dialog_config );
      }
    }
  });
}
