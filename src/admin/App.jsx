/**
 * Settings screen: one card per group.
 */
import { Notice, SnackbarList, Spinner } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

import * as api from './api';
import ApplicationsCard from './cards/ApplicationsCard';
import BoardCard from './cards/BoardCard';
import ConnectionCard from './cards/ConnectionCard';
import ToolsCard from './cards/ToolsCard';

/**
 * Notices for the ?wpja_notice= codes set by the OAuth redirect.
 */
const OAUTH_NOTICES = {
	connected: [ 'success', __( 'Connected to JobAdder.', 'wp-jobadder' ) ],
	connect_failed: [
		'error',
		__(
			'JobAdder did not accept the connection. Check the Client ID, Client Secret and Redirect URI.',
			'wp-jobadder'
		),
	],
	denied: [
		'error',
		__( 'The JobAdder login was cancelled.', 'wp-jobadder' ),
	],
	invalid_state: [
		'error',
		__(
			'The connection request expired. Please try again.',
			'wp-jobadder'
		),
	],
	missing_credentials: [
		'error',
		__( 'Save the Client ID and Client Secret first.', 'wp-jobadder' ),
	],
};

export default function App() {
	const [ settings, setSettings ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );

	const { createSuccessNotice, createErrorNotice, removeNotice } =
		useDispatch( noticesStore );
	const snackbars = useSelect(
		( select ) =>
			select( noticesStore )
				.getNotices()
				.filter( ( notice ) => notice.type === 'snackbar' ),
		[]
	);

	const notify = useCallback(
		( status, message ) => {
			const create =
				status === 'success' ? createSuccessNotice : createErrorNotice;
			create( message, { type: 'snackbar' } );
		},
		[ createSuccessNotice, createErrorNotice ]
	);

	useEffect( () => {
		api.getSettings()
			.then( setSettings )
			.catch( ( error ) => setLoadError( error.message ) );
	}, [] );

	// Show the OAuth result once, then drop it from the URL.
	useEffect( () => {
		const url = new URL( window.location.href );
		const notice = OAUTH_NOTICES[ url.searchParams.get( 'wpja_notice' ) ];

		if ( notice ) {
			notify( ...notice );
			url.searchParams.delete( 'wpja_notice' );
			window.history.replaceState( null, '', url.toString() );
		}
	}, [ notify ] );

	/**
	 * Run a request that returns the settings payload.
	 *
	 * @param {() => Promise<Object>} request Request returning a promise.
	 * @param {string}                message Success message.
	 * @return {Promise<boolean>} Whether it succeeded.
	 */
	const run = useCallback(
		async ( request, message ) => {
			try {
				const next = await request();
				if ( next && typeof next === 'object' && 'connected' in next ) {
					setSettings( next );
				}
				notify( 'success', message );
				return true;
			} catch ( error ) {
				notify( 'error', error.message );
				return false;
			}
		},
		[ notify ]
	);

	const save = useCallback(
		( values, message = __( 'Settings saved.', 'wp-jobadder' ) ) =>
			run( () => api.saveSettings( values ), message ),
		[ run ]
	);

	if ( loadError ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ loadError }
			</Notice>
		);
	}

	if ( ! settings ) {
		return <Spinner />;
	}

	return (
		<div className="wpja-settings">
			<ConnectionCard
				settings={ settings }
				onSave={ save }
				onDisconnect={ () =>
					run(
						api.disconnect,
						__( 'Disconnected from JobAdder.', 'wp-jobadder' )
					)
				}
			/>
			<BoardCard
				settings={ settings }
				onSave={ save }
				onError={ ( message ) => notify( 'error', message ) }
			/>
			<ApplicationsCard settings={ settings } onSave={ save } />
			<ToolsCard
				onClearCache={ () =>
					run( api.clearCache, __( 'Cache cleared.', 'wp-jobadder' ) )
				}
			/>
			<SnackbarList
				className="wpja-settings__snackbars"
				notices={ snackbars }
				onRemove={ removeNotice }
			/>
		</div>
	);
}
