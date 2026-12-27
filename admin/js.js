// marker for progress timeout.
let efml_progress_timeout = false;
let efml_import_token = '';

jQuery(document).ready(function($) {
    /**
     * Add rating hint.
     */
    $('body:not(.multisite).settings_page_eml_settings:not(.efml-hide-review-hint) h1.wp-heading-inline, body:not(.multisite).settings_page_eml_settings:not(.efml-hide-review-hint) h1.components-text, body:not(.multisite).taxonomy-edlfw_archive:not(.efml-hide-review-hint) h1.wp-heading-inline, body:not(.multisite).media_page_efml_local_directories:not(.efml-hide-review-hint) h1.wp-heading-inline').each(function() {
      let review_button = document.createElement( 'a' );
      review_button.className = 'review-hint-button page-title-action';
      review_button.href = efmlJsVars.review_url;
      review_button.innerHTML = efmlJsVars.title_rate_us;
      review_button.target = '_blank';

      // show it behind the main actions, if the page has its own header for them.
      let header = this.closest( '.efml-page-header' );
      if ( header ) {
        header.append( review_button );
        return;
      }
      this.after( review_button );
    });

    /**
     * Filter the services by their features.
     */
    $('#efml-directory-listing-services-filter').on('change', function() {
      let feature = $(this).val();
      $('#efml-directory-listing-services > li[data-efml-features]').each(function() {
        let features = String( $(this).attr('data-efml-features') ).split(' ');
        this.hidden = '' !== feature && ! features.includes( feature );
      });
    });

    /**
     * Add file action.
     */
    $('body.settings_page_eml_settings h1.wp-heading-inline, body.taxonomy-edlfw_archive h1.wp-heading-inline').each(function() {
      let add_file_button = document.createElement('a');
      add_file_button.className = 'page-title-action';
      add_file_button.href = efmlJsVars.directory_listing_url;
      add_file_button.innerHTML = efmlJsVars.title_add_file;
      this.after(add_file_button);
    });

    /**
     * Add external source action.
     */
    $('body.taxonomy-edlfw_archive h1.wp-heading-inline').each(function() {
      let add_file_button = document.createElement('a');
      add_file_button.className = 'page-title-action easy-dialog-for-wordpress';
      add_file_button.href = '#';
      add_file_button.innerHTML = efmlJsVars.title_add_external_source;
      add_file_button.onclick = function(e) {
        e.preventDefault();
        efml_create_dialog( efmlJsVars.add_external_source_dialog );
      }
      this.after(add_file_button);
    });

    /**
     * Get and show the import dialog.
     */
    $('.efml-import-dialog').on( 'click', function(e) {
      e.preventDefault();

      // define the settings.
      let settings = $(this).data('settings');

      // get the dialog with the settings.
      efml_get_import_dialog( settings );
    });

    /**
     * Open the import dialog directly, if this is requested by the URL (e.g. at the end of the quickstart).
     */
    let page_url = new URL( window.location.href );
    if( page_url.searchParams.has( 'efml_add_urls' ) ) {
      // remove the parameter, so the dialog is not opened again after a reload.
      page_url.searchParams.delete( 'efml_add_urls' );
      window.history.replaceState( null, '', page_url.toString() );
      $('a.efml-import-dialog').first().trigger( 'click' );
    }

    /**
     * Switch the hosting of an external file.
     */
    $('.button.eml-change-host').on( 'click', function(e) {
        e.preventDefault();

        // secure object where the text should be changed.
        let obj = $(this).parent().find('span.eml-hosting-state');

        // get the ID of the file
        let id = $("#post_ID").val();

        // send request
        $.ajax({
          url: efmlJsVars.ajax_url,
          type: 'post',
          data: {
            id: id,
            action: 'eml_switch_hosting',
            nonce: efmlJsVars.switch_hosting_nonce
          },
          error: function( jqXHR, textStatus, errorThrown ) {
            efml_ajax_error_dialog( errorThrown )
          },
          beforeSend: function() {
            // show progress.
            let dialog_config = {
              detail: {
                className: 'eml',
                title: efmlJsVars.title_hosting_change_wait,
                texts: [
                  '<p>' + efmlJsVars.text_hosting_change_wait + '</p>'
                ],
              }
            }
            efml_create_dialog( dialog_config );
          },
          success: function (response) {
            if ( response.state === 'success' ) {
              let dialog_config = {
                detail: {
                  className: 'eml',
                  title: efmlJsVars.title_hosting_changed,
                  texts: [
                    '<p>' + efmlJsVars.text_hosting_has_been_changed + '</p>'
                  ],
                  buttons: [
                    {
                      'action': 'location.reload();',
                      'variant': 'primary',
                      'text': efmlJsVars.lbl_ok
                    },
                  ]
                }
              }
              efml_create_dialog( dialog_config );
              obj.html(response.message);
            }
            else {
              efml_ajax_error_dialog( response.message );
            }
          }
        });
    })

    /**
     * Save to hide transient-messages via AJAX-request.
     */
    $('div.eml-transient[data-dismissible] button.notice-dismiss').on('click',
        function (event) {
            event.preventDefault();
            let $this = $(this);
            let attr_value, option_name, dismissible_length, data;
            attr_value = $this.closest('div.eml-transient[data-dismissible]').attr('data-dismissible').split('-');

            // Remove the dismissible length from the attribute value and rejoin the array.
            dismissible_length = attr_value.pop();
            option_name = attr_value.join('-');
            data = {
                'action': 'dismiss_admin_notice',
                'option_name': option_name,
                'dismissible_length': dismissible_length,
                'nonce': efmlJsVars.dismiss_nonce
            };

            // run ajax request to save this setting
            $.post(efmlJsVars.ajax_url, data);
            $this.closest('div.eml-transient[data-dismissible]').hide('slow');
        }
    );

    /**
     * Add observer to check if easy dialog has been opened.
     *
     * If it is opened:
     * - Add event to enable/disable credential fields in import-dialog.
     * - Check if automatic processing has been set and run it.
     *
     * @type {MutationObserver}
     */
    let observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
          if (mutation.attributeName === "class") {
            if ($(mutation.target).hasClass('easy-dialog-for-wordpress')){
              /**
               * Add click event for credentials
               */
              $('.efml-import-dialog #use_credentials').off().on('click', function() {
                // get fields.
                let login = $('#login');
                let password = $('#password');
                if( $(this).is(':checked') ) {
                  login.removeAttr('readonly');
                  password.removeAttr('readonly');
                }
                else {
                  login.attr('readonly', 'readonly');
                  password.attr('readonly', 'readonly');
                }
              });

              /**
               * Trigger automatic submit if class "efml-import-dialog-process-now" is set.
               */
              if( $('.efml-import-dialog.efml-import-dialog-process-now').length === 1 ) {
                efml_process_import_dialog();
              }
            }
          }
        });
      });

    observer.observe(document.body, {
      attributes: true
    });

    /**
     * Copy strings in clipboard.
     *
     * The handler is delegated to the document, as the DataView of the settings adds its content
     * (e.g. the table of the logs) after this script has been loaded.
     */
    $(document).on("click", ".settings_page_eml_settings .copy-text-attr", function( e ) {
      e.preventDefault();
      $(this).removeClass("copied");
      if( efml_copy_to_clipboard($(this).data( 'text' ).trim()) ) {
        $(this).addClass("copied");
      }
    });

    /**
     * Copy the text of the help for the setup of a service.
     *
     * The handler is delegated to the document, as the forms of the services and the quickstart add the help
     * after this script has been loaded.
     */
    $(document).on("click", ".efml-setup-guide-copy", function( e ) {
      e.preventDefault();
      $(this).removeClass("copied");
      if( efml_copy_to_clipboard( $(this).siblings( 'textarea' ).val() ) ) {
        $(this).addClass("copied");
      }
    });

    /**
     * Prevent editing of our own archive terms.
     */
    $('body.taxonomy-edlfw_archive #edittag input').each( function() {
        $(this).attr('readonly', true);
    });

    /**
     * Play sound after import has been finished.
     */
    if( $('body').hasClass( 'efml-play-found') ) {
      document.addEventListener( "efml-import-finished", function () {
        let audioElement = document.createElement( 'audio' );
        audioElement.setAttribute( 'src', efmlJsVars.success_sound_file );
        audioElement.play();
      } );
    }

    /**
     * Get and show the import dialog for lists with URLs (CSV or XML) in the media library.
     *
     * The links are also added dynamically (e.g., in the details of a file in the grid view).
     */
    $(document).on( 'click', '.efml-url-list-import', function(e) {
      e.preventDefault();

      // close the details of the file in the grid view of the media library, which would cover the dialog.
      $(this).closest('.media-modal').find('.media-modal-close').trigger('click');

      // get the dialog with the settings.
      efml_get_import_dialog( $(this).data('settings') );
    });

    /**
     * Update the count of URLs to import if the mapping of a list is changed in the import dialog.
     */
    $(document).on( 'change', '.efml-url-list-mapping select', function() {
      let mapping = $(this).closest('.efml-url-list-mapping');
      let count_obj = mapping.find('.efml-url-list-count[data-text]');

      // bail if no count is shown.
      if( ! count_obj.length ) {
        return;
      }

      // sum the URLs of all fields used for URLs.
      let count = 0;
      mapping.find('select').each(function() {
        if( 'url' === $(this).val() ) {
          count += parseInt( $(this).data('urls'), 10 ) || 0;
        }
      });

      // show the new count.
      count_obj.text( count_obj.data('text').replace( '%1$s', count.toLocaleString() ) );
    });
});

/**
 * Get and show info about running import of URLs.
 */
function efml_upload_files_get_info() {
  jQuery.ajax( {
    type: "POST",
    url: efmlJsVars.ajax_url,
    data: {
      'action': 'eml_get_external_urls_import_info',
      'nonce': efmlJsVars.get_import_info_nonce,
      'import_token': efml_import_token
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
        efml_progress_timeout = setTimeout( function () {
          efml_upload_files_get_info()
        }, efmlJsVars.info_timeout );
      }
      else {
        efml_create_dialog( dialog_config );
      }
    }
  } )
}

/**
 * Helper to create a new dialog with given config.
 *
 * @param config
 */
function efml_create_dialog( config ) {
  document.body.dispatchEvent(new CustomEvent("easy-dialog-for-wordpress", config));
}

/**
 * Copy given text to clipboard.
 *
 * @param text The text to copy.
 */
function efml_copy_to_clipboard( text ) {
  let helper = document.createElement("textarea");
  document.body.appendChild(helper);
  helper.value = text.replace(/(<([^>]+)>)/gi, "");
  helper.select();
  if( document.execCommand("copy") ) {
    document.body.removeChild(helper);
    return true;
  }
  document.body.removeChild(helper);
  return false;
}

/**
 * Define dialog for AJAX-errors.
 */
function efml_ajax_error_dialog( errortext, texts ) {
  if( errortext === undefined || errortext.length === 0 ) {
    errortext = 'Request Timeout';
  }
  let message = '<p>' + efmlJsVars.txt_error + '</p>';
  message = message + '<ul>';
  if( texts && texts[errortext] ) {
    message = message + '<li>' + texts[errortext] + '</li>';
  }
  else {
    message = message + '<li>' + errortext + '</li>';
  }
  message = message + '</ul>';

  // show dialog.
  let dialog_config = {
    detail: {
      title: efmlJsVars.title_error,
      texts: [
        message
      ],
      buttons: [
        {
          'action': 'location.reload();',
          'variant': 'primary',
          'text': efmlJsVars.lbl_ok
        }
      ]
    }
  }
  efml_create_dialog( dialog_config );
}

/**
 * Reset proxy via request.
 */
function efml_reset_proxy() {
  jQuery.ajax( {
    type: "POST",
    url: efmlJsVars.ajax_url,
    data: {
      'action': 'eml_reset_proxy',
      'nonce': efmlJsVars.reset_proxy_nonce
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function (dialog_config) {
      efml_create_dialog( dialog_config );
    }
  } )
}

/**
 * Save a directory as directory archive.
 *
 * @param type The used type.
 * @param url The URL of the directory.
 * @param fields The fields used for this service.
 * @param term_id The used term (optional).
 */
function efml_save_as_directory( type, url, fields, term_id ) {
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: {
      action: 'efml_add_archive',
      type: type,
      url: url,
      fields: fields,
      term_id: term_id,
      nonce: efmlJsVars.add_archive_nonce,
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function ( dialog_config ) {
      efml_create_dialog( dialog_config );
    }
  });
}

/**
 * Delete an archive.
 *
 * @param term_id
 */
function efml_delete_directory( term_id ) {
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: {
      action: 'efml_delete_archive',
      term_id: term_id,
      nonce: efmlJsVars.delete_archive_nonce,
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function ( dialog_config ) {
      efml_create_dialog( dialog_config );
    }
  });
}

/**
 * Get the import dialog via AJAX and show it.
 *
 * This is the main function to start the import dialog, also via links.
 */
function efml_get_import_dialog( settings ) {
  if( typeof settings === "undefined" ) {
    settings = {};
  }

  // send request to get the actual dialog.
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: {
      action: 'efml_get_import_dialog',
      nonce: efmlJsVars.import_dialog_nonce,
      settings: settings
    },
    beforeSend: function() {
      // show loading dialog.
      let dialog_config = {
        detail: {
          className: 'is-loading',
          title: efmlJsVars.title_loading,
          texts: [
            '<p>' + efmlJsVars.text_loading + '</p>'
          ],
        }
      }
      efml_create_dialog( dialog_config );
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function (response) {
      if( response.detail ) {
        efml_create_dialog( response );
      }
    }
  });
}

/**
 * Check the required fields in the import dialog.
 *
 * Shows a message below each field, which is not filled, and sets the focus on the first of them.
 *
 * @returns {boolean} True if all required fields are filled.
 */
function efml_validate_import_dialog() {
  let first_invalid_field = null;

  jQuery( '.efml-import-dialog :input[required]:visible' ).each( function() {
    let field = jQuery( this );

    // remove the message of a former check.
    efml_remove_field_error( field );

    // bail if the field is filled (spaces and line breaks alone are not a value).
    let is_choice = field.is( ':checkbox, :radio' );
    if( this.checkValidity() && ( is_choice || String( field.val() ).trim().length > 0 ) ) {
      return;
    }

    // get the matching message.
    let message = efmlJsVars.text_required_field;
    if( 'urls' === this.id ) {
      message = efmlJsVars.text_no_urls;
    }
    else if( 'privacy_hint' === this.id ) {
      message = efmlJsVars.text_required_privacy_hint;
    }

    // show the message below the field and connect both for screen readers.
    let error_id = 'efml-error-' + ( this.id || this.name );
    let error = jQuery( '<p class="efml-field-error" role="alert"></p>' ).attr( 'id', error_id ).text( message );
    let label = field.closest( 'label' );
    ( label.length > 0 ? label : field ).after( error );
    field.attr( { 'aria-invalid': 'true', 'aria-describedby': error_id } );

    // mark the label.
    jQuery( this.labels ).addClass( 'error' );

    // remove the message as soon as the user changes the field.
    field.off( '.efml-validation' ).one( 'input.efml-validation change.efml-validation', function() {
      efml_remove_field_error( field );
    });

    // remember the first field.
    if( null === first_invalid_field ) {
      first_invalid_field = field;
    }
  });

  // bail if all fields are filled.
  if( null === first_invalid_field ) {
    return true;
  }

  // set the focus on the first field, which must be filled.
  first_invalid_field.trigger( 'focus' );
  return false;
}

/**
 * Remove the message about a missing value from a field in the import dialog.
 *
 * @param {jQuery} field The field.
 */
function efml_remove_field_error( field ) {
  let error_id = 'efml-error-' + ( field.attr( 'id' ) || field.attr( 'name' ) );
  field.closest( '.efml-import-dialog' ).find( '.efml-field-error' ).filter( function() {
    return this.id === error_id;
  }).remove();
  field.off( '.efml-validation' ).removeAttr( 'aria-invalid aria-describedby' );
  jQuery( field.prop( 'labels' ) ).removeClass( 'error' );
}

/**
 * Start the process of a URL import from a dialog.
 *
 * Send the complete form from the dialog via AJAX to process it.
 */
function efml_process_import_dialog() {
  // bail if any required field is not filled.
  if( ! efml_validate_import_dialog() ) {
    return;
  }

  // get all form data.
  let formData = jQuery('.efml-import-dialog :input').serializeArray();

  // add data to process this request.
  formData.push({ 'name': 'action', 'value': 'eml_add_external_urls'});
  formData.push({ 'name': 'nonce', 'value': efmlJsVars.urls_nonce});

  // mark this import, so the info about its progress does not show the result of a former import, if it is requested
  // before this import has been started on the server.
  efml_import_token = Date.now().toString( 36 ) + Math.random().toString( 36 ).substring( 2, 10 );
  formData.push({ 'name': 'import_token', 'value': efml_import_token});

  // initiale the initial AJAX-request.
  efml_process_import_dialog_ajax( formData );
}

/**
 * Run the AJAX-process to import files, depending on settings.
 *
 * @param formData
 */
function efml_process_import_dialog_ajax( formData ) {
  // send request.
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: formData,
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    beforeSend: function() {
      // show progress.
      let dialog_config = {
        detail: {
          className: 'eml',
          title: efmlJsVars.title_import_progress,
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
      efml_progress_timeout = setTimeout(function() { efml_upload_files_get_info() }, efmlJsVars.info_timeout);
    },
    success: function( data ) {
      if( data.load_more ) {
        clearInterval(efml_progress_timeout);
        efml_process_import_dialog_ajax( formData );
      }
    }
  });
}

/**
 * Change the name of a directory listing term via dialog.
 */
function efml_change_term_name() {
  // get all form data.
  let formData = jQuery('.efml-term-change-name :input').serializeArray();

  // add data to process this request.
  formData.push({ 'name': 'action', 'value': 'eml_change_term_name'});
  formData.push({ 'name': 'nonce', 'value': efmlJsVars.change_term_name_nonce});

  // send request.
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: formData,
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function( response ) {
      efml_create_dialog( response );
    }
  });
}

/**
 * Load the dialog to share an external source (only in the table before WordPress 7.0).
 */
jQuery( document ).on( 'click', 'a.efml-share-source', function( e ) {
  e.preventDefault();
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: {
      action: 'efml_get_sharing_dialog',
      nonce: jQuery( this ).data( 'nonce' ),
      term_id: jQuery( this ).data( 'term-id' )
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function( response ) {
      efml_create_dialog( response );
    }
  });
});

/**
 * Save the sharing of an external source via dialog.
 */
function efml_save_sharing() {
  // get all form data incl. the nonce.
  let formData = jQuery( '.efml-sharing :input' ).serializeArray();
  formData.push({ 'name': 'action', 'value': 'efml_save_sharing' });

  // send request.
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: formData,
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function( response ) {
      efml_create_dialog( response );
    }
  });
}

/**
 * Load the dialog to set the access to the files of an external source or to single files.
 */
jQuery( document ).on( 'click', 'a.efml-access-link', function( e ) {
  e.preventDefault();
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: {
      action: 'efml_get_access_dialog',
      nonce: jQuery( this ).data( 'nonce' ),
      term_id: jQuery( this ).data( 'term-id' ) || 0,
      ids: String( jQuery( this ).data( 'ids' ) || '' )
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function( response ) {
      efml_create_dialog( response );
    }
  });
});

/**
 * Load the dialog directly for files, which have been chosen via bulk action.
 */
jQuery( function() {
  jQuery( 'a.efml-access-autoload' ).trigger( 'click' );
});

/**
 * Save the access via dialog.
 */
function efml_save_access() {
  // get all form data incl. the nonce.
  let formData = jQuery( '.efml-access :input' ).serializeArray();
  formData.push({ 'name': 'action', 'value': 'efml_save_access' });

  // send request.
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: formData,
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    success: function( response ) {
      efml_create_dialog( response );
    }
  });
}

/**
 * Import a JSON with external source configuration.
 */
function import_external_source_json() {
  let file = jQuery('#import_external_source_json')[0].files[0];
  if( undefined === file ) {
    let dialog_config = {
      detail: {
        title: efmlJsVars.title_settings_import_file_missing,
        texts: [
          '<p>' + efmlJsVars.text_settings_import_file_missing + '</p>'
        ],
        buttons: [
          {
            'action': 'closeDialog();',
            'variant': 'primary',
            'text': efmlJsVars.lbl_ok
          }
        ]
      }
    }
    efml_create_dialog( dialog_config );
    return;
  }

  let request = new FormData();
  request.append( 'file', file);
  request.append( 'action', 'import_external_source_json' );
  request.append( 'nonce', efmlJsVars.import_external_source_nonce );

  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: "POST",
    data: request,
    contentType: false,
    processData: false,
    success: function( dialog_config ){
      efml_create_dialog( dialog_config );
    },
  });
}

/**
 * Start AJAX process to install and activate a service plugin.
 */
function efml_process_install_and_activate_service_plugin( plugin_name ) {
  // send request.
  jQuery.ajax({
    url: efmlJsVars.ajax_url,
    type: 'POST',
    data: {
      'action': 'efml_install_and_activate_plugin',
      'name': plugin_name,
      'nonce': efmlJsVars.install_and_activate_service_plugin
    },
    error: function( jqXHR, textStatus, errorThrown ) {
      efml_ajax_error_dialog( errorThrown )
    },
    beforeSend: function() {
      // show progress.
      let dialog_config = {
        detail: {
          className: 'eml',
          title: efmlJsVars.title_service_plugin_progress,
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
      efml_progress_timeout = setTimeout(function() { efml_get_info_about_install_state( plugin_name ) }, efmlJsVars.info_timeout);
    }
  });
}

/**
 * Get and show info about running installation and activation of a service plugin.
 */
function efml_get_info_about_install_state( plugin_name ) {
  jQuery.ajax( {
    type: "POST",
    url: efmlJsVars.ajax_url,
    data: {
      'action': 'efml_get_info_about_install_and_activate_service_plugin',
      'name': plugin_name,
      'nonce': efmlJsVars.get_install_and_activate_service_plugin_info_nonce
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
        efml_progress_timeout = setTimeout( function () {
          efml_get_info_about_install_state( plugin_name )
        }, efmlJsVars.info_timeout );
      }
      else {
        efml_create_dialog( dialog_config );
      }
    }
  } )
}

/**
 * Fire the event that the import dialog has been loaded.
 *
 * Used as callback of the import dialog: Easy Dialog for WordPress only calls global functions by their name.
 */
function efml_import_dialog_loaded() {
  document.dispatchEvent( new Event( 'efml-import-dialog-loaded' ) );
}

/**
 * Fire the event that the import has been finished.
 *
 * Used as callback of the dialog with the import results: Easy Dialog for WordPress only calls global functions by their name.
 */
function efml_import_finished() {
  document.dispatchEvent( new Event( 'efml-import-finished' ) );
}
