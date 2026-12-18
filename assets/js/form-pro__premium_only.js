/**
 * Formline Pro, front end: conditional logic, multi-step forms and upload checks.
 * Builds on the core script's API (window.formline). No dependencies.
 */
( function () {
	'use strict';

	const core = window.formline;
	const i18n = ( window.formlinePro && window.formlinePro.i18n ) || {};
	if ( ! core ) {
		return;
	}

	function format( text ) {
		const args = Array.prototype.slice.call( arguments, 1 );
		let n = 0;
		return String( text || '' ).replace(
			/%(\d\$)?[ds]/g,
			function ( match, pos ) {
				return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ n++ ];
			}
		);
	}

	// ---- Values -------------------------------------------------------------------------

	function fieldId( wrap ) {
		return wrap.getAttribute( 'data-formline-field' );
	}

	/**
	 * Current answer of a field: string, or array for checkboxes. Disabled (hidden) fields are empty.
	 * @param wrap
	 */
	function valueOf( wrap ) {
		const inputs = wrap.querySelectorAll( 'input, select, textarea' );
		const values = [];
		let isGroup = false;
		for ( let i = 0; i < inputs.length; i++ ) {
			const el = inputs[ i ];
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
		const list = Array.isArray( value )
			? value.map( String )
			: value === ''
				? []
				: [ String( value ) ];
		const target = String( rule.value );
		switch ( rule.op ) {
			case 'is':
				return list.indexOf( target ) !== -1;
			case 'is_not':
				return list.indexOf( target ) === -1;
			case 'contains':
				return (
					target !== '' &&
					list.some( function ( item ) {
						return (
							item
								.toLowerCase()
								.indexOf( target.toLowerCase() ) !== -1
						);
					} )
				);
			case 'gt':
			case 'lt':
				if (
					! list.length ||
					isNaN( parseFloat( list[ 0 ] ) ) ||
					isNaN( parseFloat( target ) )
				) {
					return false;
				}
				return rule.op === 'gt'
					? parseFloat( list[ 0 ] ) > parseFloat( target )
					: parseFloat( list[ 0 ] ) < parseFloat( target );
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
		const results = conditions.rules.map( function ( rule ) {
			return ruleMatches(
				rule,
				values[ rule.field ] !== undefined ? values[ rule.field ] : ''
			);
		} );
		const matched =
			conditions.match === 'any'
				? results.indexOf( true ) !== -1
				: results.indexOf( false ) === -1;
		return conditions.action === 'hide' ? ! matched : matched;
	}

	// ---- Visibility (conditions × steps) --------------------------------------------------

	function applyVisibility( wrap ) {
		const off =
			wrap.hasAttribute( 'data-formline-off' ) ||
			wrap.hasAttribute( 'data-formline-step-off' );
		wrap.hidden = off;
		// Disabled inputs are neither validated by the browser nor sent; the server ignores them too.
		const conditionOff = wrap.hasAttribute( 'data-formline-off' );
		const inputs = wrap.querySelectorAll( 'input, select, textarea' );
		for ( let i = 0; i < inputs.length; i++ ) {
			inputs[ i ].disabled = conditionOff;
		}
	}

	function evaluateConditions( form ) {
		const wraps = form.querySelectorAll( '[data-formline-field]' );
		const values = {};
		for ( let i = 0; i < wraps.length; i++ ) {
			const wrap = wraps[ i ];
			const raw = wrap.getAttribute( 'data-formline-conditions' );
			if ( raw ) {
				let visible = true;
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
		const breaks = form.querySelectorAll( '[data-formline-break]' );
		if ( ! breaks.length ) {
			return null;
		}
		const container = form.querySelector( '.formline-fields' );
		const steps = [ { title: '', next: '', prev: '', items: [] } ];
		Array.prototype.forEach.call( container.children, function ( child ) {
			if ( child.hasAttribute( 'data-formline-break' ) ) {
				steps[ steps.length - 1 ].next =
					child.getAttribute( 'data-next' );
				steps.push( {
					title: child.getAttribute( 'data-step-title' ) || '',
					next: '',
					prev: child.getAttribute( 'data-prev' ),
					items: [],
				} );
				child.hidden = true;
			} else {
				steps[ steps.length - 1 ].items.push( child );
			}
		} );

		const style = form.getAttribute( 'data-formline-progress' ) || 'bar';
		const progress = document.createElement( 'div' );
		progress.className = 'formline-progress formline-progress--' + style;
		progress.setAttribute( 'aria-live', 'polite' );
		container.parentNode.insertBefore( progress, container );

		const actions = form.querySelector( '.formline-actions' );
		const submit = actions.querySelector( '.formline-submit' );
		const submitLabel = submit.textContent;
		const back = document.createElement( 'button' );
		back.type = 'button';
		back.className = 'formline-back';
		actions.insertBefore( back, submit );

		const state = {
			form,
			steps,
			current: 0,
			progress,
			back,
			submit,
			submitLabel,
			style,
		};
		back.addEventListener( 'click', function () {
			goTo( state, state.current - 1 );
		} );
		goTo( state, 0, true );
		return state;
	}

	function renderProgress( state ) {
		const total = state.steps.length;
		const n = state.current + 1;
		const label = format( i18n.stepOf || 'Step %1$d of %2$d', n, total );
		const title = state.steps[ state.current ].title;
		let html = '';
		if ( state.style === 'bar' ) {
			html =
				'<div class="formline-progress__track"><span style="width:' +
				Math.round( ( n / total ) * 100 ) +
				'%"></span></div>';
		} else if ( state.style === 'steps' || state.style === 'dots' ) {
			html = '<ol class="formline-progress__list">';
			for ( let i = 0; i < total; i++ ) {
				html +=
					'<li class="' +
					( i < state.current
						? 'is-done'
						: i === state.current
							? 'is-current'
							: '' ) +
					'">' +
					( state.style === 'steps'
						? '<span>' + ( i + 1 ) + '</span>'
						: '' ) +
					'</li>';
			}
			html += '</ol>';
		}
		state.progress.innerHTML = state.style === 'none' ? '' : html;
		const text = document.createElement( 'p' );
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
		const last = index === state.steps.length - 1;
		state.back.hidden = index === 0;
		state.back.textContent =
			state.steps[ index ].prev || i18n.back || 'Back';
		state.submit.textContent = last
			? state.submitLabel
			: state.steps[ index ].next || i18n.next || 'Next';
		renderProgress( state );
		if ( ! initial ) {
			core.emit( state.form, 'formline:step', {
				step: index + 1,
				total: state.steps.length,
			} );
			const first = state.form.querySelector(
				'[data-formline-field]:not([hidden]) input, [data-formline-field]:not([hidden]) select, [data-formline-field]:not([hidden]) textarea'
			);
			if ( first ) {
				first.focus();
			}
		}
	}

	function stepOf( state, fieldIdValue ) {
		for ( let i = 0; i < state.steps.length; i++ ) {
			for ( let j = 0; j < state.steps[ i ].items.length; j++ ) {
				if (
					state.steps[ i ].items[ j ].getAttribute(
						'data-formline-field'
					) === fieldIdValue
				) {
					return i;
				}
			}
		}
		return -1;
	}

	// ---- Calculations (mirrors Formline\Pro\Formula; the server recomputes on submit) ---------

	function tokenize( src ) {
		const tokens = [];
		const re =
			/\s*(?:(\d*\.?\d+(?:[eE][-+]?\d+)?|\d+\.?)|\{([a-z][a-z0-9_]*)\}|([a-zA-Z]+)|([-+*/%(),]))/y;
		let m;
		re.lastIndex = 0;
		while ( re.lastIndex < src.length ) {
			if ( /^\s*$/.test( src.slice( re.lastIndex ) ) ) {
				break;
			}
			m = re.exec( src );
			if ( ! m ) {
				throw new Error( 'syntax' );
			}
			if ( m[ 1 ] !== undefined ) {
				tokens.push( [ 'num', parseFloat( m[ 1 ] ) ] );
			} else if ( m[ 2 ] !== undefined ) {
				tokens.push( [ 'ref', m[ 2 ] ] );
			} else if ( m[ 3 ] !== undefined ) {
				tokens.push( [ 'fn', m[ 3 ].toLowerCase() ] );
			} else {
				tokens.push( [ 'op', m[ 4 ] ] );
			}
		}
		return tokens;
	}

	function evaluateFormula( src, vars ) {
		const tokens = tokenize( String( src || '' ) );
		let pos = 0;
		if ( ! tokens.length ) {
			return 0;
		}
		function accept( op ) {
			if (
				tokens[ pos ] &&
				tokens[ pos ][ 0 ] === 'op' &&
				tokens[ pos ][ 1 ] === op
			) {
				pos++;
				return true;
			}
			return false;
		}
		function expression() {
			let v = term();
			for (;;) {
				if ( accept( '+' ) ) {
					v += term();
				} else if ( accept( '-' ) ) {
					v -= term();
				} else {
					return v;
				}
			}
		}
		function term() {
			let v = factor();
			let d;
			for (;;) {
				if ( accept( '*' ) ) {
					v *= factor();
				} else if ( accept( '/' ) ) {
					d = factor();
					v = d === 0 ? 0 : v / d;
				} else if ( accept( '%' ) ) {
					d = factor();
					v = d === 0 ? 0 : v % d;
				} else {
					return v;
				}
			}
		}
		function factor() {
			const t = tokens[ pos ];
			let args;
			if ( accept( '-' ) ) {
				return -factor();
			}
			if ( accept( '+' ) ) {
				return factor();
			}
			if ( ! t ) {
				throw new Error( 'syntax' );
			}
			if ( t[ 0 ] === 'num' ) {
				pos++;
				return t[ 1 ];
			}
			if ( t[ 0 ] === 'ref' ) {
				pos++;
				return vars[ t[ 1 ] ] || 0;
			}
			if ( t[ 0 ] === 'fn' ) {
				pos++;
				if ( ! accept( '(' ) ) {
					throw new Error( 'syntax' );
				}
				args = [ expression() ];
				while ( accept( ',' ) ) {
					args.push( expression() );
				}
				if ( ! accept( ')' ) ) {
					throw new Error( 'syntax' );
				}
				switch ( t[ 1 ] ) {
					case 'min':
						return Math.min.apply( null, args );
					case 'max':
						return Math.max.apply( null, args );
					case 'round':
						var p = Math.pow(
							10,
							Math.max( 0, Math.min( 6, args[ 1 ] || 0 ) )
						);
						return Math.round( args[ 0 ] * p ) / p;
					case 'ceil':
						return Math.ceil( args[ 0 ] );
					case 'floor':
						return Math.floor( args[ 0 ] );
					case 'abs':
						return Math.abs( args[ 0 ] );
				}
				throw new Error( 'syntax' );
			}
			if ( accept( '(' ) ) {
				const v = expression();
				if ( ! accept( ')' ) ) {
					throw new Error( 'syntax' );
				}
				return v;
			}
			throw new Error( 'syntax' );
		}
		const result = expression();
		return pos < tokens.length || ! isFinite( result ) ? 0 : result;
	}

	function numberOf( ref, value ) {
		const amounts = ref.amounts || {};
		if (
			ref.type === 'select' ||
			ref.type === 'radio' ||
			ref.type === 'checkbox'
		) {
			return (
				Array.isArray( value ) ? value : value === '' ? [] : [ value ]
			).reduce( function ( sum, item ) {
				return (
					sum +
					( amounts[ item ] !== undefined ? amounts[ item ] : 0 )
				);
			}, 0 );
		}
		const n = parseFloat( value );
		return isNaN( n ) ? 0 : n;
	}

	function formatNumber( value, config ) {
		const opts = {
			minimumFractionDigits: config.decimals,
			maximumFractionDigits: config.decimals,
		};
		let text;
		try {
			text = Math.abs( value ).toLocaleString(
				config.locale || undefined,
				opts
			);
		} catch ( e ) {
			text = Math.abs( value ).toFixed( config.decimals );
		}
		const sign = value < 0 ? '-' : '';
		return config.format === 'currency'
			? sign + config.symbol + ' ' + text
			: sign + text;
	}

	function updateCalculations( form ) {
		const outputs = form.querySelectorAll( '[data-formline-calc]' );
		const results = {};
		for ( let i = 0; i < outputs.length; i++ ) {
			const output = outputs[ i ];
			var config;
			try {
				config = JSON.parse(
					output.getAttribute( 'data-formline-calc' )
				);
			} catch ( e ) {
				continue;
			}
			var vars = {};
			Object.keys( config.refs || {} ).forEach( function ( name ) {
				const ref = config.refs[ name ];
				if ( ref.type === 'calculation' ) {
					vars[ name ] = results[ ref.id ] || 0;
					return;
				}
				const wrap = form.querySelector(
					'[data-formline-field="' + ref.id + '"]'
				);
				vars[ name ] =
					wrap && ! wrap.hasAttribute( 'data-formline-off' )
						? numberOf( ref, valueOf( wrap ) )
						: 0;
			} );
			const wrapEl = output.closest( '[data-formline-field]' );
			let value = 0;
			// A hidden calculation counts as 0, as on the server.
			if ( ! wrapEl || ! wrapEl.hasAttribute( 'data-formline-off' ) ) {
				try {
					value = evaluateFormula( config.formula, vars );
				} catch ( e ) {
					value = 0;
				}
			}
			const p = Math.pow( 10, config.decimals || 0 );
			value = Math.round( value * p ) / p;
			if ( wrapEl ) {
				results[ wrapEl.getAttribute( 'data-formline-field' ) ] = value;
			}
			output.textContent = formatNumber( value, config );
		}
		// The payment summary shows the live total of the field it charges.
		const payments = form.querySelectorAll( '[data-formline-pay-from]' );
		for ( let j = 0; j < payments.length; j++ ) {
			const source = form.querySelector(
				'[data-formline-field="' +
					payments[ j ].getAttribute( 'data-formline-pay-from' ) +
					'"] [data-formline-calc]'
			);
			const target = payments[ j ].querySelector(
				'.formline-payment__amount'
			);
			if ( source && target ) {
				target.textContent = source.textContent;
			}
		}
	}

	// ---- Uploads ----------------------------------------------------------------------------

	function checkFiles( input ) {
		const wrap = input.closest( '[data-formline-field]' );
		const maxSize =
			parseInt( input.getAttribute( 'data-max-size' ), 10 ) || 0;
		const maxFiles =
			parseInt( input.getAttribute( 'data-max-files' ), 10 ) || 1;
		const accept = ( input.getAttribute( 'accept' ) || '' )
			.toLowerCase()
			.split( ',' );
		let message = '';
		if ( input.files.length > maxFiles ) {
			message = format( i18n.fileCount, maxFiles );
		}
		Array.prototype.forEach.call( input.files, function ( file ) {
			const ext = '.' + file.name.split( '.' ).pop().toLowerCase();
			if ( ! message && accept.indexOf( ext ) === -1 ) {
				message = i18n.fileType;
			}
			if ( ! message && maxSize && file.size > maxSize ) {
				message = format(
					i18n.fileSize,
					Math.round( maxSize / 1048576 ) + ' MB'
				);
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

		const steps = setupSteps( form );
		evaluateConditions( form );
		updateCalculations( form );

		form.addEventListener( 'input', function () {
			evaluateConditions( form );
			updateCalculations( form );
		} );
		form.addEventListener( 'change', function ( event ) {
			if ( event.target.type === 'file' ) {
				checkFiles( event.target );
			}
			evaluateConditions( form );
			updateCalculations( form );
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
				const errors =
					event.detail &&
					event.detail.response &&
					event.detail.response.errors;
				if ( ! errors ) {
					return;
				}
				const ids = Object.keys( errors ).filter( function ( id ) {
					return id !== '_form';
				} );
				if ( ids.length ) {
					const target = stepOf( steps, ids[ 0 ] );
					if ( target !== -1 && target !== steps.current ) {
						goTo( steps, target );
						const wrap = form.querySelector(
							'[data-formline-field="' + ids[ 0 ] + '"]'
						);
						core.setError( wrap, errors[ ids[ 0 ] ] );
					}
				}
			} );
		}
	}

	function boot() {
		const forms = document.querySelectorAll( 'form.formline-form' );
		for ( let i = 0; i < forms.length; i++ ) {
			init( forms[ i ] );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
