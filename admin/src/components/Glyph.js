/**
 * Monospace glyph tile used instead of icons for field types (`@`, `Aa`, `31`…).
 *
 * @param {Object}  props
 * @param {string}  props.children Glyph.
 * @param {boolean} props.dark     Inverted tile (selected item in the picker).
 */
export default function Glyph( { children, dark = false } ) {
	return (
		<span
			className={ 'formline-glyph' + ( dark ? ' is-dark' : '' ) }
			aria-hidden="true"
		>
			{ children }
		</span>
	);
}
