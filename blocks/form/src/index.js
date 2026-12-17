/**
 * Editor side of the `formline/form` block: pick a form, see it rendered by the server.
 */
import apiFetch from '@wordpress/api-fetch';
import { registerBlockType } from '@wordpress/blocks';
import {
	BlockControls,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	Placeholder,
	SelectControl,
	Spinner,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';
import './editor.scss';

const settings = window.formlineBlock || { formsUrl: '', canManage: false };

// The Formline "F": form lines and a typing cursor (same drawing as the plugin icon).
const formlineIcon = (
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
		<rect x="3.5" y="3" width="3.2" height="14" rx="1.6" />
		<rect x="3.5" y="3" width="12.5" height="3.2" rx="1.6" />
		<rect x="3.5" y="8.6" width="8.3" height="3.2" rx="1.6" />
		<rect x="13.4" y="8" width="1.8" height="4.4" rx="0.9" />
	</svg>
);
function useForms() {
	const [ forms, setForms ] = useState( null );
	useEffect( () => {
		apiFetch( { path: '/formline/v1/forms?per_page=100' } )
			.then( setForms )
			.catch( () => setForms( [] ) );
	}, [] );
	return forms;
}

function FormSelect( { forms, value, onChange } ) {
	return (
		<SelectControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label="Form"
			value={ String( value || '' ) }
			options={ [
				{ label: 'Choose a form…', value: '' },
				...forms.map( ( form ) => ( {
					label:
						form.status === 'publish'
							? form.title
							: `${ form.title } (inactive)`,
					value: String( form.id ),
				} ) ),
			] }
			onChange={ ( id ) => onChange( Number( id ) || 0 ) }
		/>
	);
}

function Edit( { attributes, setAttributes } ) {
	const { formId } = attributes;
	const forms = useForms();
	const blockProps = useBlockProps();
	const form = forms && forms.find( ( item ) => item.id === formId );
	const editUrl = formId
		? `${ settings.formsUrl }&form=${ formId }`
		: settings.formsUrl;
	const setForm = ( id ) => setAttributes( { formId: id } );

	if ( ! forms ) {
		return (
			<div { ...blockProps }>
				<Spinner />
			</div>
		);
	}

	if ( ! formId || ! form ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ formlineIcon }
					label="Form"
					instructions={
						forms.length
							? 'Choose one of your forms.'
							: 'You don’t have any forms yet.'
					}
				>
					{ forms.length > 0 ? (
						<FormSelect
							forms={ forms }
							value={ formId }
							onChange={ setForm }
						/>
					) : (
						settings.canManage && (
							<Button
								variant="primary"
								href={ settings.formsUrl }
								target="_blank"
							>
								Create a form
							</Button>
						)
					) }
				</Placeholder>
			</div>
		);
	}

	return (
		<div { ...blockProps }>
			<BlockControls>
				<ToolbarGroup>
					{ settings.canManage && (
						<ToolbarButton
							href={ editUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							Edit form ↗
						</ToolbarButton>
					) }
				</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody title="Form">
					<FormSelect
						forms={ forms }
						value={ formId }
						onChange={ setForm }
					/>
					{ form.status !== 'publish' && (
						<p>
							This form is inactive, so visitors won’t see it
							until you activate it in the builder.
						</p>
					) }
				</PanelBody>
			</InspectorControls>
			<div className="formline-block-preview">
				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
				/>
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	icon: formlineIcon,
	edit: Edit,
	save: () => null,
} );
