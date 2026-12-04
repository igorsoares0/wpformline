/**
 * Admin app entry. The PHP side tells us which screen to show (window.formlineAdmin.screen).
 */
import { createRoot } from '@wordpress/element';
import '@fontsource-variable/geist';
import '@fontsource-variable/geist-mono';

import { config } from './config';
import FormsList from './list/FormsList';
import Builder from './builder/Builder';
import EntriesScreen from './entries/EntriesScreen';
import SettingsScreen from './settings/SettingsScreen';
import './admin.scss';

const root = document.getElementById( 'formline-admin-root' );

function App() {
	const params = new URLSearchParams( window.location.search );
	switch ( config.screen ) {
		case 'builder':
			return <Builder formId={ Number( params.get( 'form' ) ) } />;
		case 'entries':
			return (
				<EntriesScreen
					initialFormId={ Number( params.get( 'form' ) ) || 0 }
					initialView={ params.get( 'view' ) || 'all' }
				/>
			);
		case 'settings':
			return <SettingsScreen />;
		default:
			return <FormsList />;
	}
}

if ( root ) {
	createRoot( root ).render( <App /> );
}
