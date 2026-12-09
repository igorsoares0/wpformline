/**
 * Extension points of the admin app (@wordpress/hooks). The Pro bundle, or any add-on,
 * registers filters on these before the app renders. Free defaults are passed as the value.
 *
 * - formline.fieldPreview            ( null, field, { mobile } ) → element to preview a field type.
 * - formline.fieldPanel.basic        ( null, field, { update, schema } ) → extra controls under the basics.
 * - formline.fieldPanel.conditions   ( element, field, { update, schema } ) → the conditional logic section.
 * - formline.settings.notifications  ( Component ) → component for Settings › Notifications.
 * - formline.style.sections          ( element, { style, resolved, update, dispatch, presets } ) → full style editor.
 * - formline.canvas.badges           ( [], field ) → small labels on a canvas item (e.g. "Conditional").
 */
export { applyFilters, addFilter } from '@wordpress/hooks';
