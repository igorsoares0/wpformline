/**
 * Formula evaluator for the builder (same grammar as Formline\Pro\Formula and the front-end script).
 * Copied from assets/js/form-pro__premium_only.js; keep them in sync.
 */

/* eslint-disable */
function tokenize( src ) {
	var tokens = [];
	var re = /\s*(?:(\d*\.?\d+(?:[eE][-+]?\d+)?|\d+\.?)|\{([a-z][a-z0-9_]*)\}|([a-zA-Z]+)|([-+*/%(),]))/y;
	var m;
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
	var tokens = tokenize( String( src || '' ) );
	var pos = 0;
	if ( ! tokens.length ) {
		return 0;
	}
	function accept( op ) {
		if ( tokens[ pos ] && tokens[ pos ][ 0 ] === 'op' && tokens[ pos ][ 1 ] === op ) {
			pos++;
			return true;
		}
		return false;
	}
	function expression() {
		var v = term();
		for ( ;; ) {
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
		var v = factor();
		var d;
		for ( ;; ) {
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
		var t = tokens[ pos ];
		var args;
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
					var p = Math.pow( 10, Math.max( 0, Math.min( 6, args[ 1 ] || 0 ) ) );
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
			var v = expression();
			if ( ! accept( ')' ) ) {
				throw new Error( 'syntax' );
			}
			return v;
		}
		throw new Error( 'syntax' );
	}
	var result = expression();
	return pos < tokens.length || ! isFinite( result ) ? 0 : result;
}


/* eslint-enable */

export { evaluateFormula };

/**
 * Problem with a formula for the builder, or null when it is fine.
 *
 * @param {string}   formula Formula.
 * @param {string[]} names   Field keys that exist.
 * @return {string|null} Message.
 */
export function formulaError( formula, names ) {
	const refs = ( String( formula || '' ).match( /\{([^}]*)\}/g ) || [] ).map(
		( r ) => r.slice( 1, -1 )
	);
	const missing = refs.find( ( r ) => ! names.includes( r ) );
	if ( missing !== undefined ) {
		return `There is no field with the key {${ missing }}.`;
	}
	try {
		evaluateFormula(
			formula,
			Object.fromEntries( names.map( ( n ) => [ n, 1 ] ) )
		);
		return null;
	} catch {
		return 'Check the formula: something is missing or out of place.';
	}
}
