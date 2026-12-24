/**
 * Settings: connection card tests.
 */
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { expect, test, vi } from 'vitest';

import ConnectionCard from '../../src/admin/cards/ConnectionCard';

const renderCard = ( overrides = {}, props = {} ) =>
	render(
		<ConnectionCard
			settings={ {
				client_id: '',
				has_client_secret: false,
				credentials_source: '',
				connected: false,
				redirect_uri: 'https://example.test/callback',
				connect_url: 'https://example.test/start',
				...overrides,
			} }
			onSave={ vi.fn() }
			onDisconnect={ vi.fn() }
			{ ...props }
		/>
	);

const saved = {
	client_id: 'abc',
	has_client_secret: true,
	credentials_source: 'settings',
};

test( 'shows setup help and disables Connect without credentials', () => {
	renderCard();

	expect(
		screen.getByRole( 'button', { name: 'Connect to JobAdder' } )
	).toBeDisabled();
	expect( screen.getByText( /WPJA_CLIENT_SECRET/ ) ).toBeInTheDocument();
	expect(
		screen.getAllByText( 'https://example.test/callback' )
	).toHaveLength( 1 );
} );

test( 'constants enable Connect and hide the credential fields', () => {
	renderCard( { credentials_source: 'constant' } );

	expect(
		screen.getByRole( 'link', { name: 'Connect to JobAdder' } )
	).toHaveAttribute( 'href', 'https://example.test/start' );
	expect( screen.queryByLabelText( 'Client ID' ) ).toBeNull();
	expect( screen.queryByLabelText( 'Client Secret' ) ).toBeNull();
	expect(
		screen.getByText( 'Credentials are set in wp-config.php.' )
	).toBeInTheDocument();
} );

test( 'saved credentials enable Connect until they have unsaved edits', async () => {
	const onSave = vi.fn().mockResolvedValue( true );
	renderCard( saved, { onSave } );

	expect( screen.getByText( 'Advanced' ).closest( 'details' ).open ).toBe(
		false
	);
	expect(
		screen.getByRole( 'link', { name: 'Connect to JobAdder' } )
	).toBeInTheDocument();

	const secret = screen.getByLabelText( 'Client Secret' );
	fireEvent.change( secret, { target: { value: 'new-secret' } } );

	expect(
		screen.getByRole( 'button', { name: 'Connect to JobAdder' } )
	).toBeDisabled();

	fireEvent.click( screen.getByText( 'Save credentials' ) );

	expect( onSave ).toHaveBeenCalledWith(
		{ client_id: 'abc', client_secret: 'new-secret' },
		expect.any( String )
	);
	await waitFor( () => expect( secret ).toHaveValue( '' ) );
} );

test( 'offers Disconnect when connected', async () => {
	const onDisconnect = vi.fn().mockResolvedValue( true );
	renderCard( { ...saved, connected: true }, { onDisconnect } );

	expect( screen.queryByText( 'Connect to JobAdder' ) ).toBeNull();

	const button = screen.getByRole( 'button', { name: 'Disconnect' } );
	fireEvent.click( button );

	expect( onDisconnect ).toHaveBeenCalledOnce();
	await waitFor( () => expect( button ).not.toBeDisabled() );
} );
