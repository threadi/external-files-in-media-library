/**
 * The help of this plugin: the dialog to ask questions and the links to single help texts.
 */
( function () {
  'use strict';

  const vars = window.efmlAssistantVars;

  /**
   * Return a new element.
   *
   * @param {string} tag        The tag.
   * @param {Object} attributes The attributes.
   * @param {string} text       The text.
   * @return {HTMLElement} The element.
   */
  function create( tag, attributes, text ) {
    const element = document.createElement( tag );
    Object.entries( attributes || {} ).forEach( ( [ name, value ] ) => element.setAttribute( name, value ) );
    if ( text ) {
      element.textContent = text;
    }
    return element;
  }

  /**
   * Add the form for questions to an element.
   *
   * @param {HTMLElement} target   The element.
   * @param {string}      question The question to answer right away.
   * @param {boolean}     inline   Whether the form is part of another form, whose values must be kept.
   */
  function render( target, question = '', inline = false ) {
    const form = create( 'div', { class: 'efml-assistant', role: 'search' } );
    const field = create( 'input', { type: 'text', id: 'efml-assistant-question', maxlength: vars.max_length, placeholder: vars.placeholder, autocomplete: 'off' } );
    const button = create( 'button', { type: 'button', class: 'button button-primary' }, vars.lbl_send );
    const row = create( 'div', { class: 'efml-assistant-row' } );
    const result = create( 'div', { class: 'efml-assistant-result', 'aria-live': 'polite' } );
    form.append( create( 'label', { for: 'efml-assistant-question' }, vars.lbl_field ), row );
    row.append( field, button );
    if ( vars.hint ) {
      form.append( create( 'p', { class: 'description' }, vars.hint ) );
    }
    form.append( result );

    // send the question.
    const send = () => {
      const value = field.value.trim();
      if ( value.length < 2 || button.disabled ) {
        field.focus();
        return;
      }
      button.disabled = true;
      const wait = create( 'p', { class: 'efml-assistant-wait' } );
      wait.append( create( 'span', { class: 'spinner is-active' } ), create( 'span', {}, vars.wait ) );
      result.replaceChildren( wait );
      window.wp.apiFetch( {
        path: '/external-files-in-media-library/v1/ask',
        method: 'POST',
        data: { question: value }
      } ).then( ( response ) => {
        // the HTML is created and escaped by the server.
        result.innerHTML = response.html;
        if ( inline ) {
          result.querySelectorAll( 'a' ).forEach( ( link ) => {
            link.target = '_blank';
            link.rel = 'noopener';
          } );
          result.scrollIntoView( { block: 'nearest' } );
        }
      } ).catch( () => {
        result.replaceChildren( create( 'p', {}, vars.error ) );
      } ).finally( () => {
        button.disabled = false;
      } );
    };
    button.addEventListener( 'click', send );
    field.addEventListener( 'keydown', ( event ) => {
      // the dialog and the form around it must not react to this key.
      if ( event.key === 'Enter' ) {
        event.preventDefault();
        event.stopPropagation();
        send();
      }
    } );

    target.append( form );
    field.focus();
    if ( question ) {
      field.value = question;
      send();
    }
  }

  /**
   * Run a function, as soon as an element exists.
   *
   * @param {string}   selector The selector.
   * @param {Function} callback The function.
   * @param {number}   attempts The remaining attempts.
   */
  function when( selector, callback, attempts = 50 ) {
    const element = document.querySelector( selector );
    if ( element ) {
      callback( element );
    } else if ( attempts > 0 ) {
      window.setTimeout( () => when( selector, callback, attempts - 1 ), 100 );
    }
  }

  /**
   * Open the dialog to ask questions.
   *
   * @param {string} question The question to answer right away.
   */
  window.efml_help_dialog = function ( question = '' ) {
    const buttons = [ {
      action: 'closeDialog();',
      variant: 'primary',
      text: vars.lbl_close
    }, {
      action: 'window.open( "' + vars.support_url + '", "_blank", "noopener" );',
      variant: 'secondary',
      text: vars.lbl_support
    } ];
    if ( document.querySelector( '.efml-knowledge-base-entry[id]' ) ) {
      buttons.splice( 1, 0, {
        action: 'closeDialog();efml_help_open();',
        variant: 'secondary',
        text: vars.lbl_all
      } );
    }
    document.body.dispatchEvent( new CustomEvent( 'easy-dialog-for-wordpress', {
      detail: {
        className: 'efml efml-assistant-dialog',
        title: vars.title,
        texts: [ '<div id="efml-assistant-target"></div>' ],
        buttons: buttons
      }
    } ) );
    when( '#efml-assistant-target:empty', ( target ) => render( target, typeof question === 'string' ? question : '' ) );
  };

  /**
   * Show the form within the import dialog, so the values entered there are kept.
   */
  window.efml_help_inline = function () {
    const field = document.querySelector( '#efml-assistant-question' );
    if ( field ) {
      field.focus();
      return;
    }
    const dialog = document.querySelector( '.efml-import-dialog .components-modal__content' ) || document.querySelector( '.efml-import-dialog' );
    if ( ! dialog ) {
      window.efml_help_dialog();
      return;
    }
    render( dialog, '', true );
    document.querySelector( '.efml-import-dialog .efml-assistant' ).scrollIntoView( { block: 'nearest' } );
  };

  /**
   * Open the help of WordPress, optionally with a single help text.
   *
   * @param {string} name The name of the help text.
   */
  window.efml_help_open = function ( name = '' ) {
    const entry = name ? document.getElementById( 'efml-help-' + name ) : document.querySelector( '.efml-knowledge-base-entry[id]' );
    const link = document.getElementById( 'contextual-help-link' );
    if ( ! entry || ! link ) {
      return;
    }

    // choose its tab.
    const panel = entry.closest( '.help-tab-content' );
    const tab = panel ? document.querySelector( '#' + panel.id.replace( 'tab-panel-', 'tab-link-' ) + ' a' ) : null;
    if ( tab ) {
      tab.click();
    }

    // open the help and the text.
    if ( link.getAttribute( 'aria-expanded' ) !== 'true' ) {
      link.click();
    }
    if ( name ) {
      entry.open = true;
      window.setTimeout( () => {
        entry.scrollIntoView( { block: 'center' } );
        entry.querySelector( 'summary' ).focus();
      }, 400 );
    }
  };

  // open the dialog with each of its buttons and the help tab in the settings (without this script it links to the forum).
  document.addEventListener( 'click', ( event ) => {
    if ( event.target instanceof Element && event.target.closest( '.efml-help-open, .settings_page_eml_settings .nav-tab-help' ) ) {
      event.preventDefault();
      event.stopPropagation();
      window.efml_help_dialog();
    }
  }, true );

  /**
   * Add the button next to the title and open the requested help.
   */
  function init() {
    if ( vars.button ) {
      when( '.wrap h1', ( title ) => {
        const button = create( 'button', { type: 'button', class: 'page-title-action efml-help-open efml-help-title-button' } );
        button.append( create( 'span', { class: 'dashicons dashicons-editor-help', 'aria-hidden': 'true' } ), document.createTextNode( vars.lbl_help ) );

        // add it behind the other buttons of the title.
        let last = title;
        while ( last.nextElementSibling && last.nextElementSibling.classList.contains( 'page-title-action' ) ) {
          last = last.nextElementSibling;
        }
        if ( title.classList.contains( 'wp-heading-inline' ) ) {
          last.after( button );
        } else {
          title.append( ' ', button );
        }
      } );
    }

    // open the requested help and remove it from the URL, so a reload does not repeat it.
    const url = new URL( window.location.href );
    const requested = url.searchParams.get( 'efml_help' );
    if ( ! requested ) {
      return;
    }
    [ 'efml_help', 'efml_question', 'efml_nonce' ].forEach( ( name ) => url.searchParams.delete( name ) );
    window.history.replaceState( null, '', url );
    if ( requested === 'ask' ) {
      window.setTimeout( () => window.efml_help_dialog( vars.question ), 300 );
    } else {
      window.setTimeout( () => window.efml_help_open( requested ), 300 );
    }
  }
  if ( document.readyState === 'complete' ) {
    init();
  } else {
    window.addEventListener( 'load', init );
  }
} )();
