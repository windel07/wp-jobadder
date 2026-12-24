/**
 * Connection: connect/disconnect, with the app credentials under "Advanced".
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

const CONSTANTS = `define( 'WPJA_CLIENT_ID', 'your-client-id' );
define( 'WPJA_CLIENT_SECRET', 'your-client-secret' );`;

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

function RedirectUri( { uri } ) {
	return (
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
				<code id="wpja-redirect-uri">{ uri }</code>
				<CopyButton text={ uri } />
			</div>
		</BaseControl>
	);
}

function SetupHelp( { redirectUri } ) {
	return (
		<>
			<p className="wpja-card__text">
				{ __(
					'Before you can connect, add the Client ID and Client Secret of your JobAdder app to wp-config.php, or enter them under Advanced.',
					'wp-jobadder'
				) }
			</p>
			<div className="wpja-copy">
				<pre className="wpja-code">
					<code>{ CONSTANTS }</code>
				</pre>
				<CopyButton text={ CONSTANTS } />
			</div>
			<RedirectUri uri={ redirectUri } />
		</>
	);
}

export default function ConnectionCard( { settings, onSave, onDisconnect } ) {
	const [ clientId, setClientId ] = useState( settings.client_id );
	const [ clientSecret, setClientSecret ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const configured = settings.credentials_source !== '';
	const usesConstants = settings.credentials_source === 'constant';
	const dirty =
		! usesConstants &&
		( clientId !== settings.client_id || clientSecret !== '' );
	const canConnect = configured && ! dirty;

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
				{ configured ? (
					<p className="wpja-card__text">
						{ settings.connected
							? __(
									'This site is connected to JobAdder. The connection renews itself automatically.',
									'wp-jobadder'
								)
							: __(
									'Log in to JobAdder and approve access for this site.',
									'wp-jobadder'
								) }
					</p>
				) : (
					<SetupHelp redirectUri={ settings.redirect_uri } />
				) }
				<details className="wpja-advanced">
					<summary>{ __( 'Advanced', 'wp-jobadder' ) }</summary>
					<div className="wpja-advanced__body">
						{ usesConstants ? (
							<p className="wpja-card__text">
								{ __(
									'Credentials are set in wp-config.php.',
									'wp-jobadder'
								) }
							</p>
						) : (
							<>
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
									label={ __(
										'Client Secret',
										'wp-jobadder'
									) }
									value={ clientSecret }
									onChange={ setClientSecret }
									autoComplete="new-password"
									placeholder={
										settings.has_client_secret
											? __(
													'Saved — leave blank to keep',
													'wp-jobadder'
												)
											: ''
									}
								/>
								<div>
									<Button
										variant="secondary"
										onClick={ save }
										disabled={ ! dirty || busy }
										isBusy={ busy && dirty }
										__next40pxDefaultSize
									>
										{ __(
											'Save credentials',
											'wp-jobadder'
										) }
									</Button>
								</div>
							</>
						) }
						{ configured && (
							<RedirectUri uri={ settings.redirect_uri } />
						) }
					</div>
				</details>
			</CardBody>
			<CardFooter justify="flex-start">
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
