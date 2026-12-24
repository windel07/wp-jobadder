/**
 * Settings → JobAdder app entry.
 */
import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';

import App from './App';
import './admin.scss';

domReady( () => {
	const root = document.getElementById( 'wpja-settings-root' );

	if ( root ) {
		createRoot( root ).render( <App /> );
	}
} );
