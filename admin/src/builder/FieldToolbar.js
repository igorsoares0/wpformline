/**
 * Dark contextual toolbar floating above the selected field.
 */
import { Tooltip } from '@wordpress/components';
import {
	Icon,
	arrowDown,
	arrowUp,
	copy,
	dragHandle,
	plus,
	trash,
} from '@wordpress/icons';

import { WIDTHS, WIDTH_LABELS } from '../schema';

const stop = ( event ) => event.stopPropagation();

function ToolButton( {
	label,
	onClick,
	disabled = false,
	pressed,
	children,
	className = '',
} ) {
	return (
		<Tooltip text={ label }>
			<button
				type="button"
				className={ 'formline-ftb__btn ' + className }
				aria-label={ label }
				aria-pressed={ pressed }
				disabled={ disabled }
				onClick={ ( event ) => {
					event.stopPropagation();
					onClick();
				} }
			>
				{ children }
			</button>
		</Tooltip>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.field       Selected field.
 * @param {Object}   props.meta        Type metadata.
 * @param {Object}   props.dragHandle  dnd-kit listeners/attributes for the grip.
 * @param {boolean}  props.isFirst     First field.
 * @param {boolean}  props.isLast      Last field.
 * @param {Function} props.onWidth     ( width ) => void.
 * @param {Function} props.onMove      ( delta ) => void.
 * @param {Function} props.onDuplicate () => void.
 * @param {Function} props.onInsert    () => void.
 * @param {Function} props.onDelete    () => void.
 */
export default function FieldToolbar( {
	field,
	meta,
	dragHandle: handleProps,
	isFirst,
	isLast,
	onWidth,
	onMove,
	onDuplicate,
	onInsert,
	onDelete,
} ) {
	return (
		// Pointer events stop here so toolbar clicks never start a drag (the grip is the exception).
		<div
			className="formline-ftb"
			role="toolbar"
			aria-label="Field actions"
			onMouseDown={ stop }
			onTouchStart={ stop }
		>
			<span
				className="formline-ftb__grip"
				{ ...handleProps }
				aria-label="Drag to move"
				title="Drag to move"
			>
				<Icon icon={ dragHandle } size={ 18 } />
			</span>
			<span className="formline-ftb__type">
				{ meta ? meta.title : field.type }
			</span>
			{ field.type !== 'hidden' && (
				<>
					<span className="formline-ftb__sep" />
					{ WIDTHS.map( ( width ) => (
						<ToolButton
							key={ width }
							label={ `Width ${ WIDTH_LABELS[ width ] }` }
							pressed={ ( field.width || '1/1' ) === width }
							className={
								'formline-ftb__width' +
								( ( field.width || '1/1' ) === width
									? ' is-active'
									: '' )
							}
							onClick={ () => onWidth( width ) }
						>
							{ width === '1/1' ? '1/1' : WIDTH_LABELS[ width ] }
						</ToolButton>
					) ) }
				</>
			) }
			<span className="formline-ftb__sep" />
			<ToolButton
				label="Move up"
				disabled={ isFirst }
				onClick={ () => onMove( -1 ) }
			>
				<Icon icon={ arrowUp } size={ 18 } />
			</ToolButton>
			<ToolButton
				label="Move down"
				disabled={ isLast }
				onClick={ () => onMove( 1 ) }
			>
				<Icon icon={ arrowDown } size={ 18 } />
			</ToolButton>
			<ToolButton label="Duplicate" onClick={ onDuplicate }>
				<Icon icon={ copy } size={ 18 } />
			</ToolButton>
			<ToolButton label="Add field below" onClick={ onInsert }>
				<Icon icon={ plus } size={ 18 } />
			</ToolButton>
			<ToolButton
				label="Delete"
				className="formline-ftb__danger"
				onClick={ onDelete }
			>
				<Icon icon={ trash } size={ 18 } />
			</ToolButton>
		</div>
	);
}
