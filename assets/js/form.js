/**
 * Front-end form behaviour: client validation, fetch submission, server errors and confirmation.
 * No dependencies. Emits `formline:submit`, `formline:success` and `formline:error` DOM events on the <form>.
 */
( function () {
	'use strict';

	var config = window.formlineForms || {};
	var i18n = config.i18n || {};

	function emit( form, name, detail ) {
		var event;
		try {
			event = new CustomEvent( name, { bubbles: true, cancelable: true, detail: detail } );
		} catch ( e ) {
			event = document.createEvent( 'CustomEvent' );
			event.initCustomEvent( name, true, true, detail );
		}
		return form.dispatchEvent( event );
	}

	function fieldWrap( form, fieldId ) {
		return form.querySelector( '[data-formline-field="' + fieldId + '"]' );
	}

	function setError( wrap, message ) {
		var slot = wrap.querySelector( '.formline-error' );
		var inputs = wrap.querySelectorAll( 'input, select, textarea' );
		wrap.classList.toggle( 'is-invalid', !! message );
		if ( slot ) {
			slot.textContent = message || '';
			slot.hidden = ! message;
		}
		for ( var i = 0; i < inputs.length; i++ ) {
			if ( message ) {
				inputs[ i ].setAttribute( 'aria-invalid', 'true' );
			} else {
				inputs[ i ].removeAttribute( 'aria-invalid' );
			}
		}
	}

	function clearErrors( form ) {
		var wraps = form.querySelectorAll( '[data-formline-field]' );
		for ( var i = 0; i < wraps.length; i++ ) {
			setError( wraps[ i ], '' );
		}
		setNotice( form, '' );
	}

	function setNotice( form, message ) {
		var notice = form.querySelector( '.formline-notice' );
		if ( ! notice ) {
			return;
		}
		notice.textContent = message || '';
		notice.classList.toggle( 'formline-notice--error', !! message );
	}

	/**
	 * Message for the first native constraint violation in a field, or ''.
	 */
	function validateWrap( wrap ) {
		var inputs = wrap.querySelectorAll( 'input, select, textarea' );
		if ( ! inputs.length ) {
			return '';
		}

		// Required checkbox group: at least one must be checked.
		var boxes = wrap.querySelectorAll( 'input[type="checkbox"]' );
		if ( boxes.length && wrap.querySelector( '.formline-required' ) ) {
			var checked = wrap.querySelector( 'input[type="checkbox"]:checked' );
			if ( ! checked ) {
				return i18n.required || 'Required';
			}
		}

		for ( var i = 0; i < inputs.length; i++ ) {
			var input = inputs[ i ];
			if ( ! input.validity || input.validity.valid ) {
				continue;
			}
			if ( input.validity.valueMissing ) {
				return i18n.required || 'Required';
			}
			if ( input.validity.typeMismatch && 'email' === input.type ) {
				return i18n.email || input.validationMessage;
			}
			if ( input.validity.badInput && 'number' === input.type ) {
				return i18n.number || input.validationMessage;
			}
			return input.validationMessage || i18n.invalid || 'Invalid';
		}
		return '';
	}

	// Fields hidden by conditional logic or on another step are not validated here.
	function isActive( wrap ) {
		return ! wrap.closest( '[hidden]' );
	}

	function validateForm( form, scope ) {
		var wraps = ( scope || form ).querySelectorAll( '[data-formline-field]' );
		var first = null;
		for ( var i = 0; i < wraps.length; i++ ) {
			if ( ! isActive( wraps[ i ] ) ) {
				setError( wraps[ i ], '' );
				continue;
			}
			var message = validateWrap( wraps[ i ] );
			setError( wraps[ i ], message );
			if ( message && ! first ) {
				first = wraps[ i ];
			}
		}
		return first;
	}

	function focusField( wrap ) {
		var input = wrap && wrap.querySelector( 'input, select, textarea' );
		if ( input ) {
			input.focus();
		}
	}

	function showServerErrors( form, errors ) {
		var first = null;
		Object.keys( errors ).forEach( function ( fieldId ) {
			var wrap = fieldWrap( form, fieldId );
			if ( wrap ) {
				setError( wrap, errors[ fieldId ] );
				first = first || wrap;
			}
		} );
		// `_form` carries errors that belong to no field (e.g. a failed challenge).
		setNotice( form, errors._form || i18n.errors || '' );
		resetChallenge( form );
		focusField( first );
	}

	function resetChallenge( form ) {
		var widget = form.querySelector( '.cf-turnstile' );
		if ( widget && window.turnstile ) {
			window.turnstile.reset( widget );
		}
	}

	/**
	 * Resolves with the reCAPTCHA v3 token when the form uses it, or '' otherwise.
	 */
	function challengeToken( form ) {
		var key = form.dataset.formlineRecaptcha;
		if ( ! key || ! window.grecaptcha ) {
			return Promise.resolve( '' );
		}
		return new Promise( function ( resolve ) {
			window.grecaptcha.ready( function () {
				window.grecaptcha
					.execute( key, { action: 'submit' } )
					.then( resolve, function () {
						resolve( '' );
					} );
			} );
		} );
	}

	function showConfirmation( form, data ) {
		if ( data.type === 'redirect' && data.url ) {
			window.location.assign( data.url );
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'formline-confirmation';
		box.setAttribute( 'role', 'status' );
		box.setAttribute( 'tabindex', '-1' );
		// The HTML was built server-side from the admin's message and passed through wp_kses_post.
		box.innerHTML = data.html || '';
		form.parentNode.replaceChild( box, form );
		box.focus();
	}

	function setBusy( form, busy ) {
		var button = form.querySelector( '.formline-submit' );
		form.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		if ( ! button ) {
			return;
		}
		if ( busy ) {
			button.dataset.label = button.textContent;
			button.textContent = i18n.sending || button.textContent;
			button.disabled = true;
		} else {
			button.textContent = button.dataset.label || button.textContent;
			button.disabled = false;
		}
	}

	function onSubmit( event ) {
		var form = event.currentTarget;
		event.preventDefault();

		if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}

		clearErrors( form );
		var invalid = validateForm( form );
		if ( invalid ) {
			setNotice( form, i18n.errors || '' );
			focusField( invalid );
			return;
		}

		if ( ! emit( form, 'formline:submit', { formId: form.dataset.formlineId } ) ) {
			return; // A listener cancelled the submission.
		}

		setBusy( form, true );

		challengeToken( form )
			.then( function ( token ) {
				var data = new FormData( form );
				data.set( '_formline_nojs', '0' );
				if ( token ) {
					data.set( 'g-recaptcha-response', token );
				}
				return fetch( form.action, {
					method: 'POST',
					body: data,
					credentials: 'same-origin',
					headers: { Accept: 'application/json' },
				} );
			} )
			.then( function ( response ) {
				return response
					.json()
					.catch( function () {
						return {};
					} )
					.then( function ( body ) {
						return { status: response.status, body: body };
					} );
			} )
			.then( function ( result ) {
				setBusy( form, false );
				if ( result.status === 200 ) {
					emit( form, 'formline:success', { formId: form.dataset.formlineId, response: result.body } );
					showConfirmation( form, result.body );
					return;
				}
				if ( result.status === 422 && result.body.errors ) {
					showServerErrors( form, result.body.errors );
				} else {
					setNotice( form, ( result.body && result.body.message ) || i18n.failed || '' );
					resetChallenge( form );
				}
				emit( form, 'formline:error', { formId: form.dataset.formlineId, status: result.status, response: result.body } );
			} )
			.catch( function ( error ) {
				setBusy( form, false );
				setNotice( form, i18n.failed || '' );
				emit( form, 'formline:error', { formId: form.dataset.formlineId, status: 0, error: error } );
			} );
	}

	// Small API for extensions (Formline Pro): conditional logic, steps, uploads.
	window.formline = {
		validateForm: validateForm,
		validateWrap: validateWrap,
		setError: setError,
		setNotice: setNotice,
		focusField: focusField,
		emit: emit,
	};

	function onFieldChange( event ) {
		var wrap = event.target.closest && event.target.closest( '[data-formline-field]' );
		// Re-validate only fields that are already flagged, so errors clear as the user fixes them.
		if ( wrap && wrap.classList.contains( 'is-invalid' ) ) {
			setError( wrap, validateWrap( wrap ) );
		}
	}

	function init( form ) {
		if ( form.dataset.formlineReady ) {
			return;
		}
		form.dataset.formlineReady = '1';
		form.noValidate = true; // We show our own messages; without JS the browser validates natively.
		form.addEventListener( 'submit', onSubmit );
		form.addEventListener( 'input', onFieldChange );
		form.addEventListener( 'change', onFieldChange );
	}

	function boot() {
		var forms = document.querySelectorAll( 'form.formline-form' );
		for ( var i = 0; i < forms.length; i++ ) {
			init( forms[ i ] );
		}
		var done = document.querySelector( '.formline-confirmation' );
		if ( done && /[?&]formline_status=success/.test( window.location.search ) ) {
			done.focus();
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
