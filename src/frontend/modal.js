/**
 * Job details modal.
 *
 * Each `.wpja-jobs` list has one `<dialog class="wpja-modal">`. Clicking a
 * `[data-wpja-job]` button opens it and loads the job from the REST API.
 */

const cache = new Map();

/**
 * Fetch one job, caching the request per ID.
 *
 * @param {number} id     JobAdder ad ID.
 * @param {Object} config Frontend config with restUrl.
 * @return {Promise<Object>} Job data.
 */
export function fetchJob( id, config ) {
	if ( ! cache.has( id ) ) {
		const request = window
			.fetch( `${ config.restUrl }${ id }`, {
				headers: { Accept: 'application/json' },
			} )
			.then( ( response ) => {
				if ( ! response.ok ) {
					throw new Error( `HTTP ${ response.status }` );
				}
				return response.json();
			} )
			.catch( ( error ) => {
				cache.delete( id );
				throw error;
			} );

		cache.set( id, request );
	}

	return cache.get( id );
}

/**
 * Forget cached jobs (used by tests).
 */
export function clearJobCache() {
	cache.clear();
}

/**
 * Create an element with a class and optional text.
 *
 * @param {string} tag       Tag name.
 * @param {string} className Class name.
 * @param {string} text      Text content.
 * @return {HTMLElement} Element.
 */
function el( tag, className, text = '' ) {
	const node = document.createElement( tag );
	node.className = className;
	if ( text ) {
		node.textContent = text;
	}
	return node;
}

/**
 * Render a job into the modal body.
 *
 * @param {HTMLElement} body    Modal body.
 * @param {Object}      job     Job from the REST API.
 * @param {string}      titleId ID for the heading (the dialog's aria-labelledby).
 * @param {Object}      i18n    Strings.
 */
export function renderJob( body, job, titleId, i18n = {} ) {
	const nodes = [];

	const title = el( 'h2', 'wpja-modal__title', job.title );
	title.id = titleId;
	nodes.push( title );

	const meta = [
		[ i18n.location, job.location ],
		[ i18n.workType, job.work_type ],
		[ i18n.salary, job.salary ],
		[ i18n.reference, job.reference ],
	].filter( ( [ , value ] ) => value );

	if ( meta.length ) {
		const list = el( 'ul', 'wpja-modal__meta' );
		meta.forEach( ( [ label, value ] ) => {
			const item = el( 'li', 'wpja-modal__meta-item' );
			if ( label ) {
				item.append( el( 'strong', '', `${ label }:` ), ' ' );
			}
			item.append( value );
			list.append( item );
		} );
		nodes.push( list );
	}

	if ( Array.isArray( job.bullet_points ) && job.bullet_points.length ) {
		const bullets = el( 'ul', 'wpja-modal__bullets' );
		job.bullet_points.forEach( ( point ) =>
			bullets.append( el( 'li', '', point ) )
		);
		nodes.push( bullets );
	}

	if ( job.description ) {
		const description = el( 'div', 'wpja-modal__description' );
		// Sanitized on the server with wp_kses_post().
		description.innerHTML = job.description;
		nodes.push( description );
	}

	if ( job.apply_url ) {
		const actions = el( 'div', 'wpja-modal__actions' );
		const apply = el(
			'a',
			'wpja-modal__apply wp-element-button',
			i18n.apply || 'Apply'
		);
		apply.href = job.apply_url;
		actions.append( apply );
		nodes.push( actions );
	}

	body.replaceChildren( ...nodes );
}

/**
 * Wire up one job list.
 *
 * @param {HTMLElement} root   `.wpja-jobs` element.
 * @param {Object}      config Frontend config.
 */
export function initJobs( root, config = {} ) {
	const dialog = root.querySelector( '.wpja-modal' );
	const body = dialog?.querySelector( '.wpja-modal__body' );

	if ( ! dialog || ! body ) {
		return;
	}

	const i18n = config.i18n || {};
	const titleId = dialog.getAttribute( 'aria-labelledby' ) || '';
	let trigger = null;
	let currentId = 0;

	const setStatus = ( text ) => {
		const status = el( 'p', 'wpja-modal__status', text );
		status.id = titleId;
		body.replaceChildren( status );
	};

	const show = () => {
		if ( dialog.open ) {
			return;
		}
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
	};

	const close = () => {
		if ( ! dialog.open ) {
			return;
		}
		if ( typeof dialog.close === 'function' ) {
			dialog.close();
		} else {
			dialog.removeAttribute( 'open' );
			dialog.dispatchEvent( new Event( 'close' ) );
		}
	};

	const open = ( id, button ) => {
		trigger = button;
		currentId = id;
		dialog.setAttribute( 'aria-busy', 'true' );
		setStatus( i18n.loading || 'Loading…' );
		show();

		fetchJob( id, config )
			.then( ( job ) => {
				if ( currentId === id ) {
					renderJob( body, job, titleId, i18n );
				}
			} )
			.catch( () => {
				if ( currentId === id ) {
					setStatus( i18n.error || 'This job could not be loaded.' );
				}
			} )
			.finally( () => {
				if ( currentId === id ) {
					dialog.removeAttribute( 'aria-busy' );
				}
			} );
	};

	root.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-wpja-job]' );
		if ( ! button || ! root.contains( button ) ) {
			return;
		}
		event.preventDefault();
		open( Number( button.dataset.wpjaJob ), button );
	} );

	dialog.addEventListener( 'click', ( event ) => {
		// A click on the dialog element itself is a click on the backdrop.
		if (
			event.target === dialog ||
			event.target.closest( '[data-wpja-close]' )
		) {
			close();
		}
	} );

	dialog.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			close();
		}
	} );

	dialog.addEventListener( 'close', () => {
		currentId = 0;
		body.replaceChildren();
		trigger?.focus();
		trigger = null;
	} );
}
