/**
 * Tools: clear the job cache.
 */
import { Button, Card, CardBody, CardHeader } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export default function ToolsCard( { onClearCache } ) {
	const [ busy, setBusy ] = useState( false );

	const clear = async () => {
		setBusy( true );
		await onClearCache();
		setBusy( false );
	};

	return (
		<Card className="wpja-card">
			<CardHeader>
				<h2 className="wpja-card__title">
					{ __( 'Tools', 'wp-jobadder' ) }
				</h2>
			</CardHeader>
			<CardBody className="wpja-card__body">
				<p className="wpja-card__text">
					{ __(
						'Jobs are cached for 15 minutes. Clear the cache to load changes from JobAdder now.',
						'wp-jobadder'
					) }
				</p>
				<div>
					<Button
						variant="secondary"
						onClick={ clear }
						disabled={ busy }
						isBusy={ busy }
						__next40pxDefaultSize
					>
						{ __( 'Clear cache', 'wp-jobadder' ) }
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}
