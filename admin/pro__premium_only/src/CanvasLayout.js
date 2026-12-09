/**
 * Split and background-image layouts in the builder canvas. Same markup and classes as
 * Formline\Pro\Styling::wrap(), so the canvas looks like the site.
 */

/**
 * @param {Element} form          The form element.
 * @param {Object}  context
 * @param {Object}  context.style Resolved style.
 * @return {Element} The form, wrapped when the style asks for a layout.
 */
export default function canvasLayout( form, { style } ) {
	const container = ( style && style.container ) || {};
	const image = container.image || null;
	if (
		! [ 'split', 'background' ].includes( container.type ) ||
		! image ||
		! image.url
	) {
		return form;
	}
	const focal = image.focalPoint || [ 0.5, 0.5 ];
	const img = (
		<img
			className="formline-layout__img"
			src={ image.url }
			alt=""
			style={ {
				objectPosition: `${ focal[ 0 ] * 100 }% ${ focal[ 1 ] * 100 }%`,
			} }
		/>
	);

	if ( container.type === 'split' ) {
		const surface = style.colors && style.colors.background;
		const classes = [
			'formline-split',
			`formline-split--${ container.side === 'right' ? 'right' : 'left' }`,
			container.inset && 'formline-split--inset',
			surface && 'formline-split--surface',
		]
			.filter( Boolean )
			.join( ' ' );
		return (
			<div
				className={ classes }
				style={
					surface
						? {
								'--formline-surface': surface,
								'--formline-radius': `${ style.radius }px`,
							}
						: undefined
				}
			>
				<div className="formline-split__media">{ img }</div>
				<div className="formline-split__form">{ form }</div>
			</div>
		);
	}
	return (
		<div className="formline-bg">
			<div className="formline-bg__media" aria-hidden="true">
				{ img }
				<span
					className="formline-bg__overlay"
					style={ { opacity: container.overlay ?? 0.4 } }
				/>
			</div>
			<div className="formline-bg__form">{ form }</div>
		</div>
	);
}
