/**
 * REST calls (`/formline/v1`). api-fetch adds the `wp_rest` nonce for us.
 */
import apiFetch from '@wordpress/api-fetch';

const BASE = '/formline/v1/forms';

export const listForms = ( { status, search } = {} ) => {
	const params = new URLSearchParams( { per_page: '100' } );
	if ( status ) {
		params.set( 'status', status );
	}
	if ( search ) {
		params.set( 'search', search );
	}
	return apiFetch( { path: `${ BASE }?${ params }` } );
};

export const getForm = ( id ) => apiFetch( { path: `${ BASE }/${ id }` } );

export const createForm = ( data ) =>
	apiFetch( { path: BASE, method: 'POST', data } );

export const saveForm = ( id, data ) =>
	apiFetch( { path: `${ BASE }/${ id }`, method: 'PUT', data } );

export const duplicateForm = ( id ) =>
	apiFetch( { path: `${ BASE }/${ id }/duplicate`, method: 'POST' } );

export const deleteForm = ( id ) =>
	apiFetch( { path: `${ BASE }/${ id }`, method: 'DELETE' } );

// ---- Entries ------------------------------------------------------------------------------

export const listEntries = ( {
	formId,
	view = 'all',
	search = '',
	page = 1,
	perPage = 25,
} ) => {
	const params = new URLSearchParams( {
		form_id: String( formId ),
		view,
		search,
		page: String( page ),
		per_page: String( perPage ),
	} );
	return apiFetch( { path: `/formline/v1/entries?${ params }` } );
};

export const updateEntry = ( id, data ) =>
	apiFetch( { path: `/formline/v1/entries/${ id }`, method: 'PATCH', data } );

export const deleteEntry = ( id ) =>
	apiFetch( { path: `/formline/v1/entries/${ id }`, method: 'DELETE' } );

export const bulkEntries = ( ids, action ) =>
	apiFetch( {
		path: '/formline/v1/entries/bulk',
		method: 'POST',
		data: { ids, action },
	} );

// ---- Settings, templates, presets ---------------------------------------------------------

export const getSettings = () => apiFetch( { path: '/formline/v1/settings' } );

export const saveSettings = ( data ) =>
	apiFetch( { path: '/formline/v1/settings', method: 'PUT', data } );

export const sendTestEmail = ( data ) =>
	apiFetch( {
		path: '/formline/v1/notifications/test',
		method: 'POST',
		data,
	} );

export const getTemplates = () =>
	apiFetch( { path: '/formline/v1/templates' } );

export const getPresets = () => apiFetch( { path: '/formline/v1/presets' } );

/**
 * Plain-language summary plus a technical line for support, from an api-fetch error.
 *
 * @param {Object} error  Error thrown by api-fetch.
 * @param {string} method HTTP method.
 * @param {string} path   Route.
 * @return {{message: string, technical: string, errors: Array}} Details.
 */
export function describeError( error, method, path ) {
	const code = ( error && error.code ) || 'unknown_error';
	const status = error && error.data && error.data.status;
	let message = ( error && error.message ) || '';

	if ( code === 'fetch_error' || code === 'offline_error' ) {
		message =
			'Couldn’t reach your site. Check your connection and try again.';
	} else if (
		code === 'rest_forbidden' ||
		code === 'rest_cookie_invalid_nonce' ||
		status === 403
	) {
		message =
			'Your session expired or you no longer have access. Reload the page and sign in again.';
	} else if ( code === 'formline_invalid_schema' ) {
		message = 'Some fields need attention before this form can be saved.';
	} else if ( ! message ) {
		message = 'Something went wrong on the server.';
	}

	return {
		message,
		technical: `${ method } /wp-json${ path } → ${ status || '?' } ${ code }`,
		errors: ( error && error.data && error.data.errors ) || [],
	};
}
