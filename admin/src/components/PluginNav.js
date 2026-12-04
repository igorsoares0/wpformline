/**
 * Plugin navigation shown at the top of the wp-admin screens (not in the builder).
 */
import { config } from '../config';

const ITEMS = [
	{ key: 'forms', label: 'All forms', url: () => config.formsUrl },
	{ key: 'entries', label: 'Entries', url: () => config.entriesUrl },
	{ key: 'settings', label: 'Settings', url: () => config.settingsUrl },
];

/**
 * @param {Object} props
 * @param {string} props.current Current screen key.
 */
export default function PluginNav( { current } ) {
	return (
		<nav className="formline-nav" aria-label="Formline">
			<span className="formline-nav__brand">
				<span className="formline-nav__mark" aria-hidden="true" />
				Formline
			</span>
			{ ITEMS.map( ( item ) => (
				<a
					key={ item.key }
					href={ item.url() }
					className={
						'formline-nav__item' +
						( current === item.key ? ' is-active' : '' )
					}
					aria-current={ current === item.key ? 'page' : undefined }
				>
					{ item.label }
				</a>
			) ) }
		</nav>
	);
}
