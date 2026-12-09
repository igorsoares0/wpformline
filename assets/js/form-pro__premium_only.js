/**
 * Formline Pro, front end: conditional logic, multi-step forms and upload checks.
 * Builds on the core script's API (window.formline). No dependencies.
 */
( function () {
	'use strict';

	var core = window.formline;
	var i18n = ( window.formlinePro && window.formlinePro.i18n ) || {};
	if ( ! core ) {
		return;
	}

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var n = 0;
		return String( text || '' ).replace( /%(\d\$)?[ds]/g, function ( match, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ n++ ];
		} );
	}

	// ---- Values -------------------------------------------------------------------------

	function fieldId( wrap ) {
		return wrap.getAttribute( 'data-formline-field' );
	}

	/**
	 * Current answer of a field: string, or array for checkboxes. Disabled (hidden) fields are empty.
	 */
	function valueOf( wrap ) {
		var inputs = wrap.querySelectorAll( 'input, select, textarea' );
		var values = [];
		var isGroup = false;
		for ( var i = 0; i < inputs.length; i++ ) {
			var el = inputs[ i ];
			if ( el.disabled || el.type === 'file' ) {
				continue;
			}
			if ( el.type === 'checkbox' ) {
				isGroup = true;
				if ( el.checked ) {
					values.push( el.value );
				}
			} else if ( el.type === 'radio' ) {
				if ( el.checked ) {
					return el.value;
				}
			} else {
				return el.value;
			}
		}
		return isGroup ? values : '';
	}

	// Mirrors Formline\Pro\Conditions::rule_matches().
	function ruleMatches( rule, value ) {
		var list = Array.isArray( value ) ? value.map( String ) : value === '' ? [] : [ String( value ) ];
		var target = String( rule.value );
		switch ( rule.op ) {
			case 'is':
				return list.indexOf( target ) !== -1;
			case 'is_not':
				return list.indexOf( target ) === -1;
			case 'contains':
				return target !== '' && list.some( function ( item ) {
					return item.toLowerCase().indexOf( target.toLowerCase() ) !== -1;
				} );
			case 'gt':
			case 'lt':
				if ( ! list.length || isNaN( parseFloat( list[ 0 ] ) ) || isNaN( parseFloat( target ) ) ) {
					return false;
				}
				return rule.op === 'gt' ? parseFloat( list[ 0 ] ) > parseFloat( target ) : parseFloat( list[ 0 ] ) < parseFloat( target );
			case 'empty':
				return ! list.length;
			case 'not_empty':
				return !! list.length;
		}
		return false;
	}

	function passes( conditions, values ) {
		if ( ! conditions || ! conditions.rules || ! conditions.rules.length ) {
			return true;
		}
		var results = conditions.rules.map( function ( rule ) {
			return ruleMatches( rule, values[ rule.field ] !== undefined ? values[ rule.field ] : '' );
		} );
		var matched = conditions.match === 'any' ? results.indexOf( true ) !== -1 : results.indexOf( false ) === -1;
		return conditions.action === 'hide' ? ! matched : matched;
	}

	// ---- Visibility (conditions × steps) --------------------------------------------------

	function applyVisibility( wrap ) {
		var off = wrap.hasAttribute( 'data-formline-off' ) || wrap.hasAttribute( 'data-formline-step-off' );
		wrap.hidden = off;
		// Disabled inputs are neither validated by the browser nor sent; the server ignores them too.
		var conditionOff = wrap.hasAttribute( 'data-formline-off' );
		var inputs = wrap.querySelectorAll( 'input, select, textarea' );
		for ( var i = 0; i < inputs.length; i++ ) {
			inputs[ i ].disabled = conditionOff;
		}
	}

	function evaluateConditions( form ) {
		var wraps = form.querySelectorAll( '[data-formline-field]' );
		var values = {};
		for ( var i = 0; i < wraps.length; i++ ) {
			var wrap = wraps[ i ];
			var raw = wrap.getAttribute( 'data-formline-conditions' );
			if ( raw ) {
				var visible = true;
				try {
					visible = passes( JSON.parse( raw ), values );
				} catch ( e ) {}
				if ( visible ) {
					wrap.removeAttribute( 'data-formline-off' );
				} else {
					wrap.setAttribute( 'data-formline-off', '' );
					core.setError( wrap, '' );
				}
				applyVisibility( wrap );
			}
			if ( ! wrap.hasAttribute( 'data-formline-off' ) ) {
				values[ fieldId( wrap ) ] = valueOf( wrap );
			}
		}
	}

	// ---- Steps ------------------------------------------------------------------------------

	function setupSteps( form ) {
		var breaks = form.querySelectorAll( '[data-formline-break]' );
		if ( ! breaks.length ) {
			return null;
		}
		var container = form.querySelector( '.formline-fields' );
		var steps = [ { title: '', next: '', prev: '', items: [] } ];
		Array.prototype.forEach.call( container.children, function ( child ) {
			if ( child.hasAttribute( 'data-formline-break' ) ) {
				steps[ steps.length - 1 ].next = child.getAttribute( 'data-next' );
				steps.push( { title: child.getAttribute( 'data-step-title' ) || '', next: '', prev: child.getAttribute( 'data-prev' ), items: [] } );
				child.hidden = true;
			} else {
				steps[ steps.length - 1 ].items.push( child );
			}
		} );

		var style = form.getAttribute( 'data-formline-progress' ) || 'bar';
		var progress = document.createElement( 'div' );
		progress.className = 'formline-progress formline-progress--' + style;
		progress.setAttribute( 'aria-live', 'polite' );
		container.parentNode.insertBefore( progress, container );

		var actions = form.querySelector( '.formline-actions' );
		var submit = actions.querySelector( '.formline-submit' );
		var submitLabel = submit.textContent;
		var back = document.createElement( 'button' );
		back.type = 'button';
		back.className = 'formline-back';
		actions.insertBefore( back, submit );

		var state = { form: form, steps: steps, current: 0, progress: progress, back: back, submit: submit, submitLabel: submitLabel, style: style };
		back.addEventListener( 'click', function () {
			goTo( state, state.current - 1 );
		} );
		goTo( state, 0, true );
		return state;
	}

	function renderProgress( state ) {
		var total = state.steps.length;
		var n = state.current + 1;
		var label = format( i18n.stepOf || 'Step %1$d of %2$d', n, total );
		var title = state.steps[ state.current ].title;
		var html = '';
		if ( state.style === 'bar' ) {
			html = '<div class="formline-progress__track"><span style="width:' + Math.round( ( n / total ) * 100 ) + '%"></span></div>';
		} else if ( state.style === 'steps' || state.style === 'dots' ) {
			html = '<ol class="formline-progress__list">';
			for ( var i = 0; i < total; i++ ) {
				html += '<li class="' + ( i < state.current ? 'is-done' : i === state.current ? 'is-current' : '' ) + '">' + ( state.style === 'steps' ? '<span>' + ( i + 1 ) + '</span>' : '' ) + '</li>';
			}
			html += '</ol>';
		}
		state.progress.innerHTML = state.style === 'none' ? '' : html;
		var text = document.createElement( 'p' );
		text.className = 'formline-progress__text';
		text.textContent = label + ( title ? ' · ' + title : '' );
		state.progress.appendChild( text );
	}

	function goTo( state, index, initial ) {
		index = Math.max( 0, Math.min( state.steps.length - 1, index ) );
		state.current = index;
		state.steps.forEach( function ( step, i ) {
			step.items.forEach( function ( wrap ) {
				if ( i === index ) {
					wrap.removeAttribute( 'data-formline-step-off' );
				} else {
					wrap.setAttribute( 'data-formline-step-off', '' );
				}
				if ( wrap.hasAttribute( 'data-formline-field' ) ) {
					applyVisibility( wrap );
				} else {
					wrap.hidden = i !== index;
				}
			} );
		} );
		var last = index === state.steps.length - 1;
		state.back.hidden = index === 0;
		state.back.textContent = state.steps[ index ].prev || i18n.back || 'Back';
		state.submit.textContent = last ? state.submitLabel : state.steps[ index ].next || i18n.next || 'Next';
		renderProgress( state );
		if ( ! initial ) {
			core.emit( state.form, 'formline:step', { step: index + 1, total: state.steps.length } );
			var first = state.form.querySelector( '[data-formline-field]:not([hidden]) input, [data-formline-field]:not([hidden]) select, [data-formline-field]:not([hidden]) textarea' );
			if ( first ) {
				first.focus();
			}
		}
	}

	function stepOf( state, fieldIdValue ) {
		for ( var i = 0; i < state.steps.length; i++ ) {
			for ( var j = 0; j < state.steps[ i ].items.length; j++ ) {
				if ( state.steps[ i ].items[ j ].getAttribute( 'data-formline-field' ) === fieldIdValue ) {
					return i;
				}
			}
		}
		return -1;
	}

	// ---- Uploads ----------------------------------------------------------------------------

	function checkFiles( input ) {
		var wrap = input.closest( '[data-formline-field]' );
		var maxSize = parseInt( input.getAttribute( 'data-max-size' ), 10 ) || 0;
		var maxFiles = parseInt( input.getAttribute( 'data-max-files' ), 10 ) || 1;
		var accept = ( input.getAttribute( 'accept' ) || '' ).toLowerCase().split( ',' );
		var message = '';
		if ( input.files.length > maxFiles ) {
			message = format( i18n.fileCount, maxFiles );
		}
		Array.prototype.forEach.call( input.files, function ( file ) {
			var ext = '.' + file.name.split( '.' ).pop().toLowerCase();
			if ( ! message && accept.indexOf( ext ) === -1 ) {
				message = i18n.fileType;
			}
			if ( ! message && maxSize && file.size > maxSize ) {
				message = format( i18n.fileSize, Math.round( maxSize / 1048576 ) + ' MB' );
			}
		} );
		input.setCustomValidity( message );
		core.setError( wrap, message );
	}

	// ---- Boot ---------------------------------------------------------------------------------

	function init( form ) {
		if ( form.dataset.formlineProReady ) {
			return;
		}
		form.dataset.formlineProReady = '1';

		var steps = setupSteps( form );
		evaluateConditions( form );

		form.addEventListener( 'input', function () {
			evaluateConditions( form );
		} );
		form.addEventListener( 'change', function ( event ) {
			if ( event.target.type === 'file' ) {
				checkFiles( event.target );
			}
			evaluateConditions( form );
		} );

		if ( steps ) {
			// The core validated the visible (current) step; until the last step, "submit" means "next".
			form.addEventListener( 'formline:submit', function ( event ) {
				if ( steps.current < steps.steps.length - 1 ) {
					event.preventDefault();
					goTo( steps, steps.current + 1 );
				}
			} );
			// Server errors may belong to an earlier step: jump there.
			form.addEventListener( 'formline:error', function ( event ) {
				var errors = event.detail && event.detail.response && event.detail.response.errors;
				if ( ! errors ) {
					return;
				}
				var ids = Object.keys( errors ).filter( function ( id ) {
					return id !== '_form';
				} );
				if ( ids.length ) {
					var target = stepOf( steps, ids[ 0 ] );
					if ( target !== -1 && target !== steps.current ) {
						goTo( steps, target );
						var wrap = form.querySelector( '[data-formline-field="' + ids[ 0 ] + '"]' );
						core.setError( wrap, errors[ ids[ 0 ] ] );
					}
				}
			} );
		}
	}

	function boot() {
		var forms = document.querySelectorAll( 'form.formline-form' );
		for ( var i = 0; i < forms.length; i++ ) {
			init( forms[ i ] );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
