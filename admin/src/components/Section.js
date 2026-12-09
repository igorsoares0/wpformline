/**
 * Collapsible panel section with a summary on the right while closed.
 */
import { useState } from '@wordpress/element';
import { useInstanceId } from '@wordpress/compose';
import { Icon, chevronDown, chevronRight } from '@wordpress/icons';

import { SeePlans } from './Pro';

/**
 * @param {Object}  props
 * @param {string}  props.title       Heading.
 * @param {string}  props.summary     Short summary shown while closed.
 * @param {boolean} props.initialOpen Open on first render.
 * @param {boolean} props.pro         Show the PRO label and a "See plans" action.
 * @param {string}  props.proText     What the Pro feature does (for the upgrade dialog).
 * @param {Object}  props.children    Content.
 */
export default function Section( {
	title,
	summary = '',
	initialOpen = false,
	pro = false,
	proText = '',
	children,
} ) {
	const [ open, setOpen ] = useState( initialOpen );
	const id = useInstanceId( Section, 'formline-section' );

	return (
		<div className={ 'formline-section' + ( open ? ' is-open' : '' ) }>
			<button
				type="button"
				className="formline-section__toggle"
				aria-expanded={ open }
				aria-controls={ id }
				onClick={ () => setOpen( ! open ) }
			>
				<span className="formline-section__title">{ title }</span>
				{ pro && <span className="formline-pro">Pro</span> }
				{ ! open && summary && (
					<span className="formline-section__summary">
						{ summary }
					</span>
				) }
				<Icon icon={ open ? chevronDown : chevronRight } size={ 18 } />
			</button>
			{ open && (
				<div className="formline-section__body" id={ id }>
					{ children }
					{ pro && <SeePlans feature={ title } text={ proText } /> }
				</div>
			) }
		</div>
	);
}
