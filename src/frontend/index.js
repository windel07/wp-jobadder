/**
 * Frontend entry: job list modal and minimal styles.
 */
import './frontend.scss';
import { initJobs } from './modal';

const boot = () => {
	document
		.querySelectorAll( '.wpja-jobs' )
		.forEach( ( root ) => initJobs( root, window.wpjaFrontend || {} ) );
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}
