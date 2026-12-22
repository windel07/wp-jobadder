/**
 * Applications: the page the Apply button links to and its Gravity Forms form.
 */
import {
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const toOptions = ( items, placeholder ) => [
	{ label: placeholder, value: '0' },
	...items.map( ( item ) => ( {
		label: item.title,
		value: String( item.id ),
	} ) ),
];

export default function ApplicationsCard( { settings, onSave } ) {
	return (
		<Card className="wpja-card">
			<CardHeader>
				<h2 className="wpja-card__title">
					{ __( 'Applications', 'wp-jobadder' ) }
				</h2>
			</CardHeader>
			<CardBody className="wpja-card__body">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Application page', 'wp-jobadder' ) }
					value={ String( settings.apply_page_id ) }
					options={ toOptions(
						settings.pages,
						__( 'No Apply button', 'wp-jobadder' )
					) }
					onChange={ ( value ) =>
						onSave(
							{ apply_page_id: Number( value ) },
							__( 'Application page saved.', 'wp-jobadder' )
						)
					}
					help={ __(
						'The Apply button links here with ?job_id= added. Put the application form on this page.',
						'wp-jobadder'
					) }
				/>
				{ settings.gravity_forms_active ? (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Application form', 'wp-jobadder' ) }
						value={ String( settings.form_id ) }
						options={ toOptions(
							settings.forms,
							__( 'Select a form', 'wp-jobadder' )
						) }
						onChange={ ( value ) =>
							onSave(
								{ form_id: Number( value ) },
								__( 'Application form saved.', 'wp-jobadder' )
							)
						}
						help={ __(
							'Submissions of this form get the job attached and are blocked if the job is no longer available.',
							'wp-jobadder'
						) }
					/>
				) : (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Activate Gravity Forms to choose an application form.',
							'wp-jobadder'
						) }
					</Notice>
				) }
			</CardBody>
		</Card>
	);
}
