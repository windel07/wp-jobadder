/**
 * Job details modal tests.
 */
import { afterEach, beforeAll, expect, test, vi } from 'vitest';

import { clearJobCache, initJobs } from '../../src/frontend/modal';

const config = {
	restUrl: '/wp-json/wp-jobadder/v1/jobs/',
	i18n: { loading: 'Loading', error: 'Failed', apply: 'Apply' },
};

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

// jsdom has no showModal()/close().
beforeAll( () => {
	window.HTMLDialogElement.prototype.showModal = function () {
		this.setAttribute( 'open', '' );
	};
	window.HTMLDialogElement.prototype.close = function () {
		this.removeAttribute( 'open' );
		this.dispatchEvent( new Event( 'close' ) );
	};
} );

function setup() {
	document.body.innerHTML = `
		<div class="wpja-jobs">
			<ul><li><button type="button" data-wpja-job="5">View details</button></li></ul>
			<dialog class="wpja-modal" aria-labelledby="m-title">
				<div class="wpja-modal__inner">
					<button type="button" data-wpja-close>Close</button>
					<div class="wpja-modal__body"></div>
				</div>
			</dialog>
		</div>`;

	const root = document.querySelector( '.wpja-jobs' );
	initJobs( root, config );

	return {
		trigger: root.querySelector( '[data-wpja-job]' ),
		dialog: root.querySelector( 'dialog' ),
		body: root.querySelector( '.wpja-modal__body' ),
	};
}

const respond = ( ok, data ) =>
	vi.fn( () =>
		Promise.resolve( {
			ok,
			status: ok ? 200 : 404,
			json: () => Promise.resolve( data ),
		} )
	);

afterEach( () => {
	clearJobCache();
	delete window.fetch;
} );

test( 'opens, shows loading, then renders the job', async () => {
	window.fetch = respond( true, {
		title: 'Developer',
		location: 'Sydney',
		bullet_points: [ 'Remote' ],
		description: '<p>Great job</p>',
		apply_url: 'https://example.test/apply/?job_id=5',
	} );
	const { trigger, dialog, body } = setup();

	trigger.click();

	expect( dialog.open ).toBe( true );
	expect( body.textContent ).toContain( 'Loading' );
	expect( window.fetch ).toHaveBeenCalledWith(
		'/wp-json/wp-jobadder/v1/jobs/5',
		expect.any( Object )
	);

	await flush();

	expect( body.querySelector( 'h2' ).textContent ).toBe( 'Developer' );
	expect( body.querySelector( 'h2' ).id ).toBe( 'm-title' );
	expect( body.textContent ).toContain( 'Sydney' );
	expect( body.textContent ).toContain( 'Remote' );
	expect( body.querySelector( '.wpja-modal__description p' ) ).not.toBeNull();
	expect( body.querySelector( '.wpja-modal__apply' ).href ).toBe(
		'https://example.test/apply/?job_id=5'
	);
	expect( dialog.hasAttribute( 'aria-busy' ) ).toBe( false );
} );

test( 'fetches each job only once', async () => {
	window.fetch = respond( true, { title: 'Developer' } );
	const { trigger, dialog } = setup();

	trigger.click();
	await flush();
	dialog.close();
	trigger.click();
	await flush();

	expect( window.fetch ).toHaveBeenCalledTimes( 1 );
} );

test( 'Escape closes the modal and returns focus to the trigger', async () => {
	window.fetch = respond( true, { title: 'Developer' } );
	const { trigger, dialog, body } = setup();

	trigger.focus();
	trigger.click();
	await flush();

	dialog.dispatchEvent(
		new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } )
	);

	expect( dialog.open ).toBe( false );
	expect( body.childElementCount ).toBe( 0 );
	expect( document.activeElement ).toBe( trigger );
} );

test( 'the close button and backdrop close the modal', async () => {
	window.fetch = respond( true, { title: 'Developer' } );
	const { trigger, dialog } = setup();

	trigger.click();
	dialog.querySelector( '[data-wpja-close]' ).click();
	expect( dialog.open ).toBe( false );

	trigger.click();
	dialog.click();
	expect( dialog.open ).toBe( false );
} );

test( 'shows an error when the job cannot be loaded', async () => {
	window.fetch = respond( false, {} );
	const { trigger, body } = setup();

	trigger.click();
	await flush();

	expect( body.textContent ).toBe( 'Failed' );
} );
