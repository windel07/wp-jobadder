/**
 * Settings: job board card tests.
 */
import { render, screen, waitFor } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';

import BoardCard from '../../src/admin/cards/BoardCard';
import { getBoards } from '../../src/admin/api';

vi.mock( '../../src/admin/api', () => ( {
	getBoards: vi.fn(),
} ) );

const settings = ( overrides = {} ) => ( {
	connected: false,
	board_id: 0,
	...overrides,
} );

afterEach( () => vi.clearAllMocks() );

test( 'board select is disabled and boards are not loaded until connected', () => {
	render( <BoardCard settings={ settings() } onSave={ vi.fn() } /> );

	expect( screen.getByRole( 'combobox' ) ).toBeDisabled();
	expect( getBoards ).not.toHaveBeenCalled();
	expect(
		screen.getByText( 'Connect to JobAdder to choose a job board.' )
	).toBeInTheDocument();
} );

test( 'loads boards when connected and saves the selection', async () => {
	getBoards.mockResolvedValue( [ { id: 3, name: 'Careers' } ] );
	const onSave = vi.fn();

	render(
		<BoardCard
			settings={ settings( { connected: true } ) }
			onSave={ onSave }
		/>
	);

	const select = await screen.findByRole( 'combobox' );
	await waitFor( () => expect( select ).not.toBeDisabled() );
	expect( screen.getByRole( 'option', { name: 'Careers' } ) ).toBeTruthy();

	select.value = '3';
	select.dispatchEvent( new Event( 'change', { bubbles: true } ) );

	expect( onSave ).toHaveBeenCalledWith(
		{ board_id: 3 },
		expect.any( String )
	);
} );
