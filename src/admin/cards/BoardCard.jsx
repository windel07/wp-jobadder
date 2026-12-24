/**
 * Job board: which board's ads the shortcode shows.
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	SelectControl,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { getBoards } from '../api';

export default function BoardCard( { settings, onSave, onError } ) {
	const [ boards, setBoards ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const { connected } = settings;

	const load = useCallback( () => {
		if ( ! connected ) {
			setBoards( [] );
			return;
		}
		setLoading( true );
		getBoards()
			.then( setBoards )
			.catch( ( error ) => onError?.( error.message ) )
			.finally( () => setLoading( false ) );
	}, [ connected, onError ] );

	useEffect( load, [ connected ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const options = [
		{ label: __( 'Select a job board', 'wp-jobadder' ), value: '0' },
		...boards.map( ( board ) => ( {
			label: board.name,
			value: String( board.id ),
		} ) ),
	];

	return (
		<Card className="wpja-card">
			<CardHeader>
				<h2 className="wpja-card__title">
					{ __( 'Job board', 'wp-jobadder' ) }
				</h2>
				<Button
					variant="tertiary"
					size="compact"
					onClick={ load }
					disabled={ ! connected || loading }
					isBusy={ loading }
				>
					{ __( 'Refresh', 'wp-jobadder' ) }
				</Button>
			</CardHeader>
			<CardBody className="wpja-card__body">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Job board', 'wp-jobadder' ) }
					value={ String( settings.board_id ) }
					options={ options }
					disabled={ ! connected || loading }
					onChange={ ( value ) =>
						onSave(
							{ board_id: Number( value ) },
							__( 'Job board saved.', 'wp-jobadder' )
						)
					}
					help={
						connected
							? __(
									'Add the [jobadder_jobs] shortcode to a page to list the ads on this board.',
									'wp-jobadder'
								)
							: __(
									'Connect to JobAdder to choose a job board.',
									'wp-jobadder'
								)
					}
				/>
			</CardBody>
		</Card>
	);
}
