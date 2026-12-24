/**
 * Connection: credentials, connect/disconnect and the redirect URI.
 */
import {
	BaseControl,
	Button,
	Card,
	CardBody,
	CardFooter,
	CardHeader,
	TextControl,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

function CopyButton( { text } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( text, () => setCopied( true ) );

	useEffect( () => {
		if ( ! copied ) {
			return;
		}
		const timer = setTimeout( () => setCopied( false ), 2000 );
		return () => clearTimeout( timer );
	}, [ copied ] );

	return (
		<Button variant="secondary" size="compact" ref={ ref }>
			{ copied
				? __( 'Copied', 'wp-jobadder' )
				: __( 'Copy', 'wp-jobadder' ) }
		</Button>
	);
}

export default function ConnectionCard( { settings, onSave, onDisconnect } ) {
	const [ clientId, setClientId ] = useState( settings.client_id );
	const [ clientSecret, setClientSecret ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const dirty = clientId !== settings.client_id || clientSecret !== '';
	const canConnect =
		! dirty && settings.client_id !== '' && settings.has_client_secret;

	const save = async () => {
		setBusy( true );
		const ok = await onSave(
			{ client_id: clientId, client_secret: clientSecret },
			__( 'Credentials saved.', 'wp-jobadder' )
		);
		setBusy( false );
		if ( ok ) {
			setClientSecret( '' );
		}
	};

	const disconnect = async () => {
		setBusy( true );
		await onDisconnect();
		setBusy( false );
	};

	return (
		<Card className="wpja-card">
			<CardHeader>
				<h2 className="wpja-card__title">
					{ __( 'Connection', 'wp-jobadder' ) }
				</h2>
				<span
					className={ `wpja-status ${
						settings.connected ? 'is-connected' : ''
					}` }
				>
					{ settings.connected
						? __( 'Connected', 'wp-jobadder' )
						: __( 'Not connected', 'wp-jobadder' ) }
				</span>
			</CardHeader>
			<CardBody className="wpja-card__body">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Client ID', 'wp-jobadder' ) }
					value={ clientId }
					onChange={ setClientId }
					autoComplete="off"
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="password"
					label={ __( 'Client Secret', 'wp-jobadder' ) }
					value={ clientSecret }
					onChange={ setClientSecret }
					autoComplete="new-password"
					placeholder={
						settings.has_client_secret
							? __( 'Saved — leave blank to keep', 'wp-jobadder' )
							: ''
					}
				/>
				<BaseControl
					__nextHasNoMarginBottom
					id="wpja-redirect-uri"
					label={ __( 'Redirect URI', 'wp-jobadder' ) }
					help={ __(
						'Add this URL to the redirect URIs of your JobAdder app.',
						'wp-jobadder'
					) }
				>
					<div className="wpja-copy">
						<code id="wpja-redirect-uri">
							{ settings.redirect_uri }
						</code>
						<CopyButton text={ settings.redirect_uri } />
					</div>
				</BaseControl>
			</CardBody>
			<CardFooter justify="flex-start">
				<Button
					variant="secondary"
					onClick={ save }
					disabled={ ! dirty || busy }
					isBusy={ busy && dirty }
					__next40pxDefaultSize
				>
					{ __( 'Save credentials', 'wp-jobadder' ) }
				</Button>
				{ settings.connected ? (
					<Button
						variant="tertiary"
						isDestructive
						onClick={ disconnect }
						disabled={ busy }
						__next40pxDefaultSize
					>
						{ __( 'Disconnect', 'wp-jobadder' ) }
					</Button>
				) : (
					<Button
						variant="primary"
						href={ canConnect ? settings.connect_url : undefined }
						disabled={ ! canConnect }
						__next40pxDefaultSize
					>
						{ __( 'Connect to JobAdder', 'wp-jobadder' ) }
					</Button>
				) }
			</CardFooter>
		</Card>
	);
}
