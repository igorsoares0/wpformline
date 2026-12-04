/**
 * Top bar: back to forms, editable name, save status, tabs, Update and overflow menu.
 */
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { Icon, arrowLeft, moreHorizontal, seen } from '@wordpress/icons';

import { config } from '../config';

const STATUS_TEXT = {
	saved: 'Saved',
	savedNow: 'Saved just now',
	dirty: 'Unsaved changes',
	saving: 'Saving…',
	error: 'Not saved',
};

/**
 * @param {Object}   props
 * @param {Object}   props.form       Draft form.
 * @param {string}   props.saveState  saved | savedNow | dirty | saving | error.
 * @param {boolean}  props.canSave    Update enabled.
 * @param {string}   props.tab        fields | settings.
 * @param {Function} props.onTab      ( tab ) => void.
 * @param {Function} props.onTitle    ( title ) => void.
 * @param {Function} props.onSave     () => void.
 * @param {Object}   props.actions    { copyShortcode, exportJson, duplicate, remove }.
 * @param {string}   props.previewUrl Admin preview URL.
 * @param {string}   props.pageUrl    Public page URL, if any.
 */
export default function BuilderToolbar( {
	form,
	saveState,
	canSave,
	tab,
	onTab,
	onTitle,
	onSave,
	actions,
	previewUrl,
	pageUrl,
} ) {
	return (
		<header className="formline-toolbar">
			<div className="formline-toolbar__left">
				<a className="formline-back" href={ config.formsUrl }>
					<Icon icon={ arrowLeft } size={ 20 } /> Forms
				</a>
				<span className="formline-toolbar__divider" />
				<input
					className="formline-title-input"
					aria-label="Form name"
					value={ form.title }
					placeholder="Untitled form"
					onChange={ ( e ) => onTitle( e.target.value ) }
				/>
				<span
					className={ `formline-save-status is-${ saveState }` }
					role="status"
				>
					<span className="formline-dot" aria-hidden="true" />
					{ STATUS_TEXT[ saveState ] }
				</span>
				{ form.status !== 'publish' && (
					<button
						type="button"
						className="formline-badge"
						onClick={ () => onTab( 'settings' ) }
						title="Turn on “Accept submissions” in Settings"
					>
						Inactive
					</button>
				) }
			</div>

			<div className="formline-toolbar__center">
				<ToggleGroupControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize={ false }
					hideLabelFromVision
					label="Builder section"
					value={ tab }
					onChange={ ( value ) => value && onTab( value ) }
				>
					<ToggleGroupControlOption value="fields" label="Fields" />
					<ToggleGroupControlOption value="style" label="Style" />
					<ToggleGroupControlOption
						value="settings"
						label="Settings"
					/>
				</ToggleGroupControl>
			</div>

			<div className="formline-toolbar__right">
				{ previewUrl && (
					<Button
						variant="secondary"
						icon={ seen }
						href={ previewUrl }
						target="_blank"
						rel="noopener noreferrer"
						label="Preview the saved version in a new tab"
						showTooltip
					>
						Preview
					</Button>
				) }
				<Button
					variant="primary"
					className="formline-update"
					disabled={ ! canSave }
					onClick={ onSave }
					accessibleWhenDisabled
				>
					{ saveState === 'saving' ? 'Updating…' : 'Update' }
				</Button>
				<DropdownMenu
					icon={ moreHorizontal }
					label="More actions"
					popoverProps={ { placement: 'bottom-end' } }
				>
					{ ( { onClose } ) => (
						<>
							<MenuGroup>
								<MenuItem
									onClick={ () => {
										actions.copyShortcode();
										onClose();
									} }
								>
									Copy shortcode
								</MenuItem>
								{ pageUrl && (
									<MenuItem
										onClick={ () => {
											actions.copyPageLink();
											onClose();
										} }
									>
										Copy page link
									</MenuItem>
								) }
								<MenuItem href={ actions.entriesHref }>
									View entries
								</MenuItem>
								<MenuItem
									onClick={ () => {
										actions.exportJson();
										onClose();
									} }
								>
									Export JSON
								</MenuItem>
								<MenuItem
									onClick={ () => {
										actions.duplicate();
										onClose();
									} }
								>
									Duplicate
								</MenuItem>
							</MenuGroup>
							<MenuGroup>
								<MenuItem
									isDestructive
									onClick={ () => {
										actions.remove();
										onClose();
									} }
								>
									Move to trash
								</MenuItem>
							</MenuGroup>
						</>
					) }
				</DropdownMenu>
			</div>
		</header>
	);
}
