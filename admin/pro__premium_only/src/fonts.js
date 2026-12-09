/**
 * Fonts bundled with Pro (SIL OFL 1.1). Mirrors Formline\Pro\Fonts::LIBRARY.
 */
export const FONTS = [
	{ family: 'Inter', kind: 'Sans serif' },
	{ family: 'DM Sans', kind: 'Sans serif' },
	{ family: 'Space Grotesk', kind: 'Sans serif' },
	{ family: 'Josefin Sans', kind: 'Sans serif' },
	{ family: 'Oswald', kind: 'Condensed' },
	{ family: 'Fraunces', kind: 'Serif' },
	{ family: 'Playfair Display', kind: 'Serif' },
	{ family: 'Cormorant Garamond', kind: 'Serif' },
];

export const isBundled = ( family ) =>
	FONTS.some( ( font ) => font.family === family );
