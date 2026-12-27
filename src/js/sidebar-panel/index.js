/**
 * Sidebar Panel entry point.
 *
 * @package
 */

import { registerPlugin } from '@wordpress/plugins';
import SocialImageSidebar from './SocialImageSidebar';

registerPlugin( 'pwsocimg-sidebar', {
	render: SocialImageSidebar,
	icon: 'format-image',
} );
