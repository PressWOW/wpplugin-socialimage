/**
 * Template Editor entry point.
 *
 * @package
 */

import { createRoot } from '@wordpress/element';
import TemplateEditor from './TemplateEditor';

const container = document.getElementById( 'pwsocimg-template-editor' );
if ( container ) {
	const templateId = parseInt( container.dataset.templateId || '0', 10 );
	const root = createRoot( container );
	root.render( <TemplateEditor templateId={ templateId } /> );
}
