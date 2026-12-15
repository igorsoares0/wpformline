/**
 * Formline Pro, conversational mode: turns the server-rendered form into one question per screen.
 *
 * Without JS the classic form stays usable. Submission, validation and errors go through the core
 * script (window.formline); the server replays the jump logic and never trusts this file.
 */
( function () {
	'use strict';

	const core = window.formline;
	if ( ! core ) {
		return;
	}

	const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
	const CHOICE = [ 'radio', 'checkbox' ];

	function format( text ) {
		const args = Array.prototype.slice.call( arguments, 1 );
		return String( text || '' ).replace( /%(\d)\$d/g, function ( m, n ) {
			return args[ n - 1 ];
		} );
	}

	function el( tag, className, text ) {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}

	// ---- Answers ------------------------------------------------------------------------------

	function valueOf( wrap ) {
		const inputs = wrap.querySelectorAll( 'input, select, textarea' );
		const values = [];
		let group = false;
		for ( let i = 0; i < inputs.length; i++ ) {
			const input = inputs[ i ];
			if ( input.disabled || input.type === 'file' ) {
				continue;
			}
			if ( input.type === 'checkbox' ) {
				group = true;
				if ( input.checked ) {
					values.push( input.value );
				}
			} else if ( input.type === 'radio' ) {
				if ( input.checked ) {
					return input.value;
				}
			} else {
				return input.value;
			}
		}
		return group ? values : '';
	}

	/**
	 * Human-readable answer, for recall in titles.
	 * @param wrap
	 */
	function answerText( wrap ) {
		const checked = wrap.querySelectorAll( 'input:checked' );
		if ( checked.length ) {
			return Array.prototype.map
				.call( checked, function ( input ) {
					const label = input.closest( 'label' );
					const span =
						label && label.querySelector( 'span:last-child' );
					return span ? span.textContent.trim() : input.value;
				} )
				.join( ', ' );
		}
		const select = wrap.querySelector( 'select' );
		if ( select && select.value ) {
			return select.options[ select.selectedIndex ].text;
		}
		const value = valueOf( wrap );
		return Array.isArray( value ) ? value.join( ', ' ) : String( value );
	}

	// Same rules as Formline\Pro\Conditions::rule_matches().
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

	function matches( conditions, answers ) {
		const results = ( conditions.rules || [] ).map( function ( rule ) {
			return ruleMatches(
				rule,
				answers[ rule.field ] !== undefined ? answers[ rule.field ] : ''
			);
		} );
		return conditions.match === 'any'
			? results.indexOf( true ) !== -1
			: results.indexOf( false ) === -1;
	}

	// ---- Conversation --------------------------------------------------------------------------

	function Conversation( host, form, config ) {
		this.host = host;
		this.form = form;
		this.config = config;
		this.screens = [];
		this.current = 0;
		this.history = [];
		this.build();
	}

	Conversation.prototype.build = function () {
		const self = this;
		const form = this.form;
		const wrap = form.closest( '.formline-form-wrap' );
		wrap.classList.add( 'formline-conv' );

		this.stage = el( 'div', 'formline-conv__stage' );
		this.bar = el( 'div', 'formline-conv__bar' );
		this.bar.appendChild( el( 'span' ) );
		this.live = el( 'p', 'screen-reader-text formline-conv__live' );
		this.live.setAttribute( 'aria-live', 'polite' );
		form.insertBefore( this.bar, form.firstChild );
		form.insertBefore( this.live, this.bar.nextSibling );
		form.insertBefore( this.stage, this.live.nextSibling );

		if ( this.config.welcome && this.config.welcome.enabled ) {
			this.screens.push( this.welcomeScreen() );
		}

		const fields = form.querySelector( '.formline-fields' );
		let number = 0;
		Array.prototype.slice
			.call( fields.children )
			.forEach( function ( child ) {
				const id = child.getAttribute( 'data-formline-field' );
				const info = id ? self.config.fields[ id ] || {} : null;
				if ( ! id || info.skip ) {
					if ( ! id ) {
						child.hidden = true; // Page breaks mean nothing here.
					}
					return;
				}
				const isQuestion = !! child.querySelector(
					'input:not([type=hidden]), select, textarea'
				);
				if ( isQuestion ) {
					number++;
				}
				self.screens.push(
					self.fieldScreen( child, id, info, isQuestion ? number : 0 )
				);
			} );
		this.total = number;

		// The core submit button stays (requestSubmit uses the form), hidden behind our OK buttons.
		const actions = form.querySelector( '.formline-actions' );
		if ( actions ) {
			actions.classList.add( 'formline-conv__core-actions' );
		}

		const nav = el( 'div', 'formline-conv__nav' );
		this.upButton = this.navButton( this.config.i18n.up, 'up', function () {
			self.back();
		} );
		this.downButton = this.navButton(
			this.config.i18n.down,
			'down',
			function () {
				self.next();
			}
		);
		nav.appendChild( this.upButton );
		nav.appendChild( this.downButton );
		form.appendChild( nav );

		form.addEventListener( 'keydown', function ( event ) {
			self.onKey( event );
		} );
		form.addEventListener( 'change', function ( event ) {
			const screen = self.screens[ self.current ];
			// A single choice moves on by itself, like picking an answer out loud.
			if (
				event.target.type === 'radio' &&
				screen &&
				screen.kind === 'field'
			) {
				setTimeout( function () {
					if ( self.screens[ self.current ] === screen ) {
						self.next();
					}
				}, 350 );
			}
		} );
		form.addEventListener( 'formline:error', function ( event ) {
			self.onError( event );
		} );

		this.show( 0, true );
	};

	Conversation.prototype.navButton = function ( label, direction, onClick ) {
		const button = el(
			'button',
			'formline-conv__nav-btn formline-conv__nav-btn--' + direction
		);
		button.type = 'button';
		button.setAttribute( 'aria-label', label );
		button.innerHTML =
			direction === 'up'
				? '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 15l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2"/></svg>'
				: '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2"/></svg>';
		button.addEventListener( 'click', onClick );
		return button;
	};

	Conversation.prototype.welcomeScreen = function () {
		const self = this;
		const w = this.config.welcome;
		const screen = el(
			'section',
			'formline-conv__screen formline-conv__screen--welcome'
		);
		const body = el( 'div', 'formline-conv__body' );
		const title = el( 'h2', 'formline-conv__title', w.title );
		title.tabIndex = -1;
		body.appendChild( title );
		if ( w.text ) {
			body.appendChild( el( 'p', 'formline-conv__text', w.text ) );
		}
		const start = el(
			'button',
			'formline-submit formline-conv__ok',
			w.button
		);
		start.type = 'button';
		start.addEventListener( 'click', function () {
			self.next();
		} );
		body.appendChild( start );
		screen.appendChild( body );
		this.stage.appendChild( screen );
		return { kind: 'welcome', el: screen, focus: title };
	};

	Conversation.prototype.fieldScreen = function ( wrap, id, info, number ) {
		const self = this;
		const screen = el( 'section', 'formline-conv__screen' );
		const body = el( 'div', 'formline-conv__body' );

		if ( info.media && info.media.html ) {
			const media = el( 'div', 'formline-conv__media' );
			media.innerHTML = info.media.html; // Built on the server (attachment image or oEmbed).
			screen.classList.add(
				'formline-conv__screen--' + info.media.layout
			);
			screen.appendChild( media );
		}

		this.stage.appendChild( screen );
		screen.appendChild( body );
		body.appendChild( wrap );

		const title = wrap.querySelector( '.formline-label, legend' );
		// The help text goes right under the question, before the answers.
		const description = wrap.querySelector( ':scope > .formline-description' );
		if ( title && description ) {
			title.after( description );
		}
		if ( number && title ) {
			const badge = el( 'span', 'formline-conv__number', number + ' →' );
			badge.setAttribute( 'aria-hidden', 'true' );
			title.insertBefore( badge, title.firstChild );
		}
		if ( title ) {
			title.tabIndex = -1;
		}
		this.prepareRecall( wrap );

		// Letter keys on choices.
		if ( CHOICE.indexOf( info.type ) !== -1 ) {
			Array.prototype.forEach.call(
				wrap.querySelectorAll( '.formline-choice' ),
				function ( choice, index ) {
					if ( index < LETTERS.length ) {
						const key = el(
							'span',
							'formline-conv__key',
							LETTERS[ index ]
						);
						key.setAttribute( 'aria-hidden', 'true' );
						choice.insertBefore( key, choice.firstChild );
					}
				}
			);
		}

		if ( number ) {
			const row = el( 'div', 'formline-conv__actions' );
			const ok = el(
				'button',
				'formline-submit formline-conv__ok',
				this.config.i18n.ok + ' ✓'
			);
			ok.type = 'button';
			ok.addEventListener( 'click', function () {
				self.next();
			} );
			row.appendChild( ok );
			if ( info.type !== 'textarea' ) {
				row.appendChild(
					el( 'span', 'formline-conv__hint', this.config.i18n.enter )
				);
			}
			body.appendChild( row );
			self.okButtons = ( self.okButtons || [] ).concat( {
				button: ok,
				id,
			} );
		} else {
			const cont = el(
				'button',
				'formline-submit formline-conv__ok',
				this.config.i18n.continue
			);
			cont.type = 'button';
			cont.addEventListener( 'click', function () {
				self.next();
			} );
			body.appendChild( cont );
		}
		return {
			kind: 'field',
			id,
			el: screen,
			wrap,
			info,
			number,
			focus: title || wrap,
		};
	};

	// ---- Recall ---------------------------------------------------------------------------------

	Conversation.prototype.prepareRecall = function ( wrap ) {
		Array.prototype.forEach.call(
			wrap.querySelectorAll(
				'.formline-label, legend, .formline-description, .formline-heading__title, .formline-heading__subtitle, .formline-html p'
			),
			function ( node ) {
				Array.prototype.forEach.call(
					node.childNodes,
					function ( child ) {
						if (
							child.nodeType === 3 &&
							/\{field:[a-z0-9_]+\}/.test( child.nodeValue )
						) {
							child.formlineTemplate = child.nodeValue;
						}
					}
				);
			}
		);
	};

	Conversation.prototype.applyRecall = function ( screen ) {
		const self = this;
		const walker = document.createTreeWalker(
			screen.el,
			NodeFilter.SHOW_TEXT
		);
		let node;
		while ( ( node = walker.nextNode() ) ) {
			if ( node.formlineTemplate ) {
				// textContent: answers are always inserted as text, never HTML.
				node.nodeValue = node.formlineTemplate.replace(
					/\{field:([a-z0-9_]+)\}/g,
					function ( m, name ) {
						const id = self.config.names[ name ];
						const wrap =
							id &&
							self.form.querySelector(
								'[data-formline-field="' + id + '"]'
							);
						return wrap ? answerText( wrap ) : '';
					}
				);
			}
		}
	};

	// ---- Navigation ----------------------------------------------------------------------------

	Conversation.prototype.isAvailable = function ( screen ) {
		// Fields hidden by conditional logic (form-pro script) are skipped.
		return (
			screen.kind !== 'field' ||
			! screen.wrap.hasAttribute( 'data-formline-off' )
		);
	};

	Conversation.prototype.answers = function () {
		const answers = {};
		Array.prototype.forEach.call(
			this.form.querySelectorAll( '[data-formline-field]' ),
			function ( wrap ) {
				answers[ wrap.getAttribute( 'data-formline-field' ) ] =
					valueOf( wrap );
			}
		);
		return answers;
	};

	Conversation.prototype.indexOfField = function ( id ) {
		for ( let i = 0; i < this.screens.length; i++ ) {
			if ( this.screens[ i ].id === id ) {
				return i;
			}
		}
		return -1;
	};

	Conversation.prototype.show = function ( index, initial ) {
		const self = this;
		const previous = this.current;
		this.current = index;
		this.screens.forEach( function ( screen, i ) {
			screen.el.classList.toggle( 'is-active', i === index );
			screen.el.classList.toggle( 'is-before', i < index );
			screen.el.setAttribute(
				'aria-hidden',
				i === index ? 'false' : 'true'
			);
			screen.el.inert = i !== index;
		} );
		const screen = this.screens[ index ];
		this.applyRecall( screen );

		const done = this.screens.slice( 0, index ).filter( function ( s ) {
			return s.number;
		} ).length;
		this.bar.firstChild.style.width = this.total
			? Math.round( ( done / this.total ) * 100 ) + '%'
			: '0';
		this.upButton.disabled = ! this.history.length;
		if ( screen.number ) {
			this.live.textContent = format(
				this.config.i18n.questionOf,
				screen.number,
				this.total
			);
		}
		if ( ! initial ) {
			// Typing questions take the cursor right away (the label names the field for screen
			// readers, and the live region says which question this is); others focus the title.
			const typing =
				screen.kind === 'field' &&
				screen.wrap.querySelector(
					'input:not([type=hidden]):not([type=radio]):not([type=checkbox]):not([type=file]), textarea, select'
				);
			const target = typing || screen.focus;
			if ( target ) {
				// Right away: the previous screen is inert now, so a fast Enter must land here.
				target.focus( { preventScroll: true } );
			}
		}
		if ( ! initial && previous !== index ) {
			core.emit( this.form, 'formline:step', {
				step: screen.number || 0,
				total: this.total,
			} );
		}
	};

	Conversation.prototype.next = function () {
		const screen = this.screens[ this.current ];
		if ( screen.kind === 'field' && screen.number ) {
			const invalid = core.validateForm( this.form, screen.el );
			if ( invalid ) {
				core.focusField( invalid );
				return;
			}
		}

		// Jump logic: the first matching rule wins; otherwise the next available screen.
		let target = -1;
		const logic = screen.info && screen.info.logic ? screen.info.logic : [];
		if ( logic.length ) {
			const answers = this.answers();
			for ( let r = 0; r < logic.length; r++ ) {
				if ( matches( logic[ r ].if, answers ) ) {
					const goTo = logic[ r ].goTo;
					if ( goTo.indexOf( 'ending_' ) === 0 ) {
						this.history.push( this.current );
						this.submit();
						return;
					}
					target = this.indexOfField( goTo );
					break;
				}
			}
		}
		if ( target <= this.current ) {
			target = this.current + 1;
		}
		while (
			target < this.screens.length &&
			! this.isAvailable( this.screens[ target ] )
		) {
			target++;
		}
		if ( target >= this.screens.length ) {
			this.history.push( this.current );
			this.submit();
			return;
		}
		this.history.push( this.current );
		this.show( target );
	};

	Conversation.prototype.back = function () {
		if ( this.history.length ) {
			this.show( this.history.pop() );
		}
	};

	/**
	 * Sends the form. Questions off the visitor's path are set aside so they aren't validated here;
	 * the server works out the same path on its own.
	 */
	Conversation.prototype.submit = function () {
		const visited = this.history.concat( [ this.current ] );
		const self = this;
		this.screens.forEach( function ( screen, i ) {
			if (
				screen.kind === 'field' &&
				visited.indexOf( i ) === -1 &&
				! screen.wrap.hidden
			) {
				screen.wrap.hidden = true;
				screen.wrap.setAttribute( 'data-formline-conv-off', '' );
			}
		} );
		this.form.requestSubmit
			? this.form.requestSubmit()
			: this.form.dispatchEvent(
					new Event( 'submit', { cancelable: true } )
				);
		// Restore in case the submission is rejected and the visitor goes back.
		setTimeout( function () {
			if ( self.form.isConnected ) {
				Array.prototype.forEach.call(
					self.form.querySelectorAll( '[data-formline-conv-off]' ),
					function ( wrap ) {
						wrap.hidden = false;
						wrap.removeAttribute( 'data-formline-conv-off' );
					}
				);
			}
		}, 0 );
	};

	Conversation.prototype.onError = function ( event ) {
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
		const index = ids.length ? this.indexOfField( ids[ 0 ] ) : -1;
		if ( index !== -1 ) {
			this.show( index );
			core.setError( this.screens[ index ].wrap, errors[ ids[ 0 ] ] );
		}
	};

	Conversation.prototype.onKey = function ( event ) {
		const target = event.target;
		const tag = target.tagName.toLowerCase();
		const typing =
			( tag === 'input' &&
				[
					'text',
					'email',
					'tel',
					'number',
					'date',
					'url',
					'search',
				].indexOf( target.type ) !== -1 ) ||
			tag === 'textarea' ||
			tag === 'select';
		const screen = this.screens[ this.current ];

		if ( event.key === 'Enter' ) {
			if (
				tag === 'button' ||
				( tag === 'textarea' && event.shiftKey )
			) {
				return;
			}
			event.preventDefault();
			this.next();
			return;
		}
		if ( typing || event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		if ( event.key === 'ArrowUp' || event.key === 'PageUp' ) {
			event.preventDefault();
			this.back();
			return;
		}
		if ( event.key === 'ArrowDown' || event.key === 'PageDown' ) {
			event.preventDefault();
			this.next();
			return;
		}
		if ( ! screen || screen.kind !== 'field' ) {
			return;
		}
		// A, B, C… pick options; digits pick ratings and NPS.
		let inputs;
		if (
			CHOICE.indexOf( screen.info.type ) !== -1 &&
			/^[a-z]$/i.test( event.key )
		) {
			inputs = screen.wrap.querySelectorAll( '.formline-choice-input' );
			const input = inputs[ LETTERS.indexOf( event.key.toUpperCase() ) ];
			if ( input ) {
				event.preventDefault();
				input.click();
				input.focus();
			}
		} else if (
			( screen.info.type === 'rating' || screen.info.type === 'nps' ) &&
			/^\d$/.test( event.key )
		) {
			const radio = screen.wrap.querySelector(
				'input[value="' + event.key + '"]'
			);
			if ( radio ) {
				event.preventDefault();
				radio.click();
				radio.focus();
			}
		}
	};

	// ---- Boot -----------------------------------------------------------------------------------

	function boot() {
		Array.prototype.forEach.call(
			document.querySelectorAll( '.formline-conv-host' ),
			function ( host ) {
				const form = host.querySelector(
					'form[data-formline-mode="conversational"]'
				);
				const json = host.querySelector( '.formline-conv-config' );
				if ( ! form || ! json || form.dataset.formlineConvReady ) {
					return;
				}
				form.dataset.formlineConvReady = '1';
				try {
					new Conversation(
						host,
						form,
						JSON.parse( json.textContent )
					);
				} catch ( e ) {
					// Keep the classic form if anything goes wrong.
					form.closest( '.formline-form-wrap' ).classList.remove(
						'formline-conv'
					);
				}
			}
		);
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
