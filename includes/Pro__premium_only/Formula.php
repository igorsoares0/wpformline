<?php
/**
 * Safe formula evaluator for calculation fields (no eval).
 *
 * Grammar: numbers, {field_name} references, + - * / %, parentheses, unary minus and the functions
 * min(), max(), round(x[, decimals]), ceil(), floor(), abs(). Mirrored in form-pro__premium_only.js.
 *
 * @package Formline
 */

namespace Formline\Pro;

defined( 'ABSPATH' ) || exit;

// Exception messages here are caught by the callers and shown as escaped text, never echoed.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Recursive-descent parser that evaluates as it parses.
 */
final class Formula {

	const FUNCTIONS = array( 'min', 'max', 'round', 'ceil', 'floor', 'abs' );

	/**
	 * Tokens.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private $tokens = array();

	/**
	 * Cursor.
	 *
	 * @var int
	 */
	private $pos = 0;

	/**
	 * Variables (field name => number).
	 *
	 * @var array<string, float>
	 */
	private $vars = array();

	/**
	 * Evaluates a formula. Unknown references count as 0; division by zero gives 0.
	 *
	 * @param string               $formula Formula.
	 * @param array<string, float> $vars    Values by field name.
	 * @return float
	 * @throws \InvalidArgumentException On a syntax error.
	 */
	public static function evaluate( $formula, array $vars ) {
		$parser         = new self();
		$parser->tokens = self::tokenize( (string) $formula );
		$parser->vars   = $vars;
		if ( ! $parser->tokens ) {
			return 0.0;
		}
		$value = $parser->expression();
		if ( $parser->pos < count( $parser->tokens ) ) {
			throw new \InvalidArgumentException( 'Unexpected "' . $parser->tokens[ $parser->pos ][1] . '".' );
		}
		return is_finite( $value ) ? $value : 0.0;
	}

	/**
	 * Syntax check for the builder: null when valid, otherwise a message.
	 *
	 * @param string   $formula Formula.
	 * @param string[] $names   Field names that exist.
	 * @return string|null
	 */
	public static function error( $formula, array $names ) {
		try {
			$tokens = self::tokenize( (string) $formula );
			foreach ( $tokens as $token ) {
				if ( 'ref' === $token[0] && ! in_array( $token[1], $names, true ) ) {
					/* translators: %s: field key. */
					return sprintf( __( 'There is no field with the key {%s}.', 'formline' ), $token[1] );
				}
			}
			self::evaluate( $formula, array_fill_keys( $names, 1 ) );
			return null;
		} catch ( \InvalidArgumentException $e ) {
			return $e->getMessage();
		}
	}

	/**
	 * Field names referenced by a formula.
	 *
	 * @param string $formula Formula.
	 * @return string[]
	 */
	public static function references( $formula ) {
		preg_match_all( '/\{([a-z][a-z0-9_]*)\}/', (string) $formula, $m );
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * Splits a formula into tokens.
	 *
	 * @param string $formula Formula.
	 * @return array<int, array{0: string, 1: string}>
	 * @throws \InvalidArgumentException On an unknown character.
	 */
	private static function tokenize( $formula ) {
		$tokens = array();
		$len    = strlen( $formula );
		$i      = 0;
		while ( $i < $len ) {
			$c = $formula[ $i ];
			if ( ctype_space( $c ) ) {
				++$i;
			} elseif ( ctype_digit( $c ) || '.' === $c ) {
				preg_match( '/\d*\.?\d+(?:[eE][-+]?\d+)?|\d+\.?/', $formula, $m, 0, $i );
				$tokens[] = array( 'num', $m[0] );
				$i       += strlen( $m[0] );
			} elseif ( '{' === $c ) {
				if ( ! preg_match( '/\{([a-z][a-z0-9_]*)\}/A', $formula, $m, 0, $i ) ) {
					throw new \InvalidArgumentException( __( 'Field references look like {field_key}.', 'formline' ) );
				}
				$tokens[] = array( 'ref', $m[1] );
				$i       += strlen( $m[0] );
			} elseif ( ctype_alpha( $c ) ) {
				preg_match( '/[a-z]+/iA', $formula, $m, 0, $i );
				$name = strtolower( $m[0] );
				if ( ! in_array( $name, self::FUNCTIONS, true ) ) {
					/* translators: %s: function name. */
					throw new \InvalidArgumentException( sprintf( __( 'Unknown function "%s". Use min, max, round, ceil, floor or abs.', 'formline' ), $m[0] ) );
				}
				$tokens[] = array( 'fn', $name );
				$i       += strlen( $m[0] );
			} elseif ( false !== strpos( '+-*/%(),', $c ) ) {
				$tokens[] = array( 'op', $c );
				++$i;
			} else {
				/* translators: %s: character. */
				throw new \InvalidArgumentException( sprintf( __( 'Unexpected "%s".', 'formline' ), $c ) );
			}
		}
		return $tokens;
	}

	/**
	 * Next token if it is the given operator.
	 *
	 * @param string $op Operator.
	 * @return bool
	 */
	private function accept( $op ) {
		if ( isset( $this->tokens[ $this->pos ] ) && 'op' === $this->tokens[ $this->pos ][0] && $op === $this->tokens[ $this->pos ][1] ) {
			++$this->pos;
			return true;
		}
		return false;
	}

	/**
	 * Expression := term (('+'|'-') term)*.
	 *
	 * @return float
	 */
	private function expression() {
		$value = $this->term();
		while ( true ) {
			if ( $this->accept( '+' ) ) {
				$value += $this->term();
			} elseif ( $this->accept( '-' ) ) {
				$value -= $this->term();
			} else {
				return $value;
			}
		}
	}

	/**
	 * Term := factor (('*'|'/'|'%') factor)*.
	 *
	 * @return float
	 */
	private function term() {
		$value = $this->factor();
		while ( true ) {
			if ( $this->accept( '*' ) ) {
				$value *= $this->factor();
			} elseif ( $this->accept( '/' ) ) {
				$divisor = $this->factor();
				$value   = 0.0 === $divisor ? 0.0 : $value / $divisor;
			} elseif ( $this->accept( '%' ) ) {
				$divisor = $this->factor();
				$value   = 0.0 === $divisor ? 0.0 : fmod( $value, $divisor );
			} else {
				return $value;
			}
		}
	}

	/**
	 * Factor := '-' factor | number | ref | fn '(' args ')' | '(' expression ')'.
	 *
	 * @return float
	 * @throws \InvalidArgumentException On a syntax error.
	 */
	private function factor() {
		if ( $this->accept( '-' ) ) {
			return -$this->factor();
		}
		if ( $this->accept( '+' ) ) {
			return $this->factor();
		}
		$token = isset( $this->tokens[ $this->pos ] ) ? $this->tokens[ $this->pos ] : null;
		if ( ! $token ) {
			throw new \InvalidArgumentException( __( 'The formula ends too early.', 'formline' ) );
		}
		if ( 'num' === $token[0] ) {
			++$this->pos;
			return (float) $token[1];
		}
		if ( 'ref' === $token[0] ) {
			++$this->pos;
			return isset( $this->vars[ $token[1] ] ) ? (float) $this->vars[ $token[1] ] : 0.0;
		}
		if ( 'fn' === $token[0] ) {
			++$this->pos;
			if ( ! $this->accept( '(' ) ) {
				throw new \InvalidArgumentException( __( 'A function needs parentheses, e.g. round({total}, 2).', 'formline' ) );
			}
			$args = array( $this->expression() );
			while ( $this->accept( ',' ) ) {
				$args[] = $this->expression();
			}
			if ( ! $this->accept( ')' ) ) {
				throw new \InvalidArgumentException( __( 'A closing parenthesis is missing.', 'formline' ) );
			}
			return self::call( $token[1], $args );
		}
		if ( $this->accept( '(' ) ) {
			$value = $this->expression();
			if ( ! $this->accept( ')' ) ) {
				throw new \InvalidArgumentException( __( 'A closing parenthesis is missing.', 'formline' ) );
			}
			return $value;
		}
		/* translators: %s: token. */
		throw new \InvalidArgumentException( sprintf( __( 'Unexpected "%s".', 'formline' ), $token[1] ) );
	}

	/**
	 * Calls a built-in function.
	 *
	 * @param string  $name Function.
	 * @param float[] $args Arguments.
	 * @return float
	 */
	private static function call( $name, array $args ) {
		switch ( $name ) {
			case 'min':
				return (float) min( $args );
			case 'max':
				return (float) max( $args );
			case 'round':
				return round( $args[0], isset( $args[1] ) ? max( 0, min( 6, (int) $args[1] ) ) : 0 );
			case 'ceil':
				return ceil( $args[0] );
			case 'floor':
				return floor( $args[0] );
			default:
				return abs( $args[0] );
		}
	}
}
