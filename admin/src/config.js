/**
 * Bootstrap data printed by Formline\Admin\AdminPage (window.formlineAdmin).
 */
const data = window.formlineAdmin || {};

export const config = {
	screen: data.screen || 'forms',
	formsUrl: data.formsUrl || 'admin.php?page=formline-forms',
	entriesUrl: data.entriesUrl || 'admin.php?page=formline-entries',
	settingsUrl: data.settingsUrl || 'admin.php?page=formline-settings',
	restUrl: data.restUrl || '/wp-json/',
	restNonce: data.restNonce || '',
	privacyToolsUrl: data.privacyToolsUrl || 'export-personal-data.php',
	shortcodeTag: data.shortcodeTag || 'formline',
	fieldTypes: Array.isArray( data.fieldTypes ) ? data.fieldTypes : [],
	siteName: data.siteName || '',
	isPro: !! data.isPro,
	upgradeUrl: data.upgradeUrl || '',
	proTeasers: Array.isArray( data.proTeasers ) ? data.proTeasers : [],
	// The theme's base and heading typography (see AdminPage::site_typography).
	siteType:
		data.siteType && typeof data.siteType === 'object' ? data.siteType : {},
};

/**
 * Metadata of a field type, from the server's field registry.
 *
 * @param {string} type Field type.
 * @return {Object|undefined} Metadata.
 */
export function typeMeta( type ) {
	return config.fieldTypes.find( ( meta ) => meta.type === type );
}

/**
 * Builder URL for a form.
 *
 * @param {number} id Form ID.
 * @return {string} URL.
 */
export function builderUrl( id ) {
	return `${ config.formsUrl }&form=${ id }`;
}

/**
 * Shortcode for a form.
 *
 * @param {number} id Form ID.
 * @return {string} Shortcode.
 */
export function shortcode( id ) {
	return `[${ config.shortcodeTag } id="${ id }"]`;
}

/**
 * Entries screen URL for a form.
 *
 * @param {number} id   Form ID.
 * @param {string} view Optional view (unread, spam…).
 * @return {string} URL.
 */
export function entriesUrl( id, view = '' ) {
	return `${ config.entriesUrl }&form=${ id }${ view ? `&view=${ view }` : '' }`;
}
