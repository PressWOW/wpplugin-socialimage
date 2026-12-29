/**
 * Sidebar Panel entry point.
 *
 * @package
 */

import { registerPlugin } from '@wordpress/plugins';
import { iconImage } from '../shared/icons';
import SocialImageSidebar from './SocialImageSidebar';

registerPlugin( 'pwsocimg-sidebar', {
	render: SocialImageSidebar,
	icon: iconImage,
} );
