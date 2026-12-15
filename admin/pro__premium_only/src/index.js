/**
 * Formline Pro, admin: plugs Pro UI into the builder's extension points.
 * Loaded before the core admin app (it is a dependency of `formline-admin`).
 */
import { addFilter } from '@wordpress/hooks';

import Section from '../../src/components/Section';
import ConditionsEditor, { ruleSources, summarize } from './ConditionsEditor';
import NotificationsPro from './NotificationsPro';
import IntegrationsSection from './IntegrationsSection';
import ProSettingsSection from './ProSettingsSection';
import Deliveries from './Deliveries';
import {
	ConversationalFieldSections,
	ConversationalSettings,
	ScreenPanel,
	isConversational,
} from './ConversationalUI';
import ConversationalCanvas from './ConversationalCanvas';
import StyleEditor from './StyleEditor';
import { FONTS } from './fonts';
import canvasLayout from './CanvasLayout';
import { fieldControls, fieldPreview } from './fields';
import './pro.scss';

const NS = 'formline/pro';

addFilter( 'formline.canvas.layout', NS, canvasLayout );

// Conversational forms: a screens column and a stage instead of the long list.
addFilter( 'formline.builder.canvas', NS, ( canvas, props ) =>
	isConversational( props.schema ) ? (
		<ConversationalCanvas classic={ canvas } { ...props } />
	) : (
		canvas
	)
);

addFilter(
	'formline.builder.panel',
	NS,
	( panel, props ) =>
		panel ||
		( isConversational( props.schema ) ? (
			<ScreenPanel { ...props } />
		) : null )
);

// Serif fonts fall back to a serif while loading (mirrors Fonts::stack()).
addFilter( 'formline.fontStack', NS, ( stack, family ) =>
	FONTS.some( ( f ) => f.family === family && f.kind === 'Serif' )
		? `"${ family }", Georgia, serif`
		: stack
);

addFilter(
	'formline.fieldPreview',
	NS,
	( element, field, { mobile } ) => element || fieldPreview( field, mobile )
);

addFilter(
	'formline.fieldPanel.basic',
	NS,
	( element, field, { update } ) => element || fieldControls( field, update )
);

addFilter(
	'formline.fieldPanel.conditions',
	NS,
	( element, field, { update, schema } ) => (
		<>
			<Section
				title="Conditional logic"
				summary={ summarize( field.conditions ) }
				initialOpen={ !! field.conditions }
			>
				<ConditionsEditor
					value={ field.conditions }
					sources={ ruleSources(
						schema ? schema.fields : [],
						field.id
					) }
					onChange={ ( conditions ) => update( { conditions } ) }
				/>
			</Section>
			{ isConversational( schema ) && (
				<ConversationalFieldSections
					field={ field }
					schema={ schema }
					update={ update }
				/>
			) }
		</>
	)
);

addFilter( 'formline.settings.notifications', NS, () => NotificationsPro );

addFilter( 'formline.style.sections', NS, ( element, props ) => (
	<StyleEditor { ...props } />
) );

const PAYMENT_LABELS = {
	pending: 'Waiting for payment',
	paid: 'Paid',
	failed: 'Payment failed',
	expired: 'Checkout expired',
	error: 'Couldn’t start checkout',
};

const paymentTone = ( status ) => {
	if ( status === 'paid' ) {
		return 'sent';
	}
	return status === 'pending' ? 'skipped' : 'failed';
};

addFilter( 'formline.entries.answer', NS, ( element, field, value, entry ) => {
	if ( ! element && field.type === 'payment' && entry.payment ) {
		const p = entry.payment;
		return (
			<span>
				{ p.currency } { Number( p.amount ).toFixed( 2 ) }{ ' ' }
				<span
					className={ `formline-delivery formline-delivery--${ paymentTone( p.status ) }` }
				>
					{ PAYMENT_LABELS[ p.status ] || p.status }
				</span>
			</span>
		);
	}
	if (
		element ||
		field.type !== 'file' ||
		! Array.isArray( value ) ||
		! value.length
	) {
		return element;
	}
	const { restUrl, restNonce } = window.formlineAdmin || {};
	return (
		<ul className="formline-file-list">
			{ value.map( ( file, index ) => (
				<li key={ index }>
					<a
						href={ `${ restUrl }formline/v1/files/${ entry.id }/${ field.id }?index=${ index }&_wpnonce=${ restNonce }` }
					>
						{ file.name }
					</a>{ ' ' }
					<span className="formline-muted">
						{ Math.max(
							1,
							Math.round( ( file.size || 0 ) / 1024 )
						) }{ ' ' }
						KB
					</span>
				</li>
			) ) }
		</ul>
	);
} );

addFilter( 'formline.settings.sections', NS, ( sections, props ) => [
	...sections.filter(
		( s ) => s.key !== 'integrations' && s.key !== 'conversational'
	),
	{
		key: 'conversational',
		label: 'Conversational',
		render: () => <ConversationalSettings { ...props } />,
	},
	{
		key: 'integrations',
		label: 'Integrations',
		render: () => <IntegrationsSection { ...props } />,
	},
] );

addFilter( 'formline.globalSettings.sections', NS, ( sections, props ) => [
	...sections,
	{
		key: 'integrations',
		label: 'Integrations & payments',
		render: () => <ProSettingsSection { ...props } />,
	},
] );

addFilter(
	'formline.entries.detail',
	NS,
	( element, entry ) => element || <Deliveries entry={ entry } />
);
