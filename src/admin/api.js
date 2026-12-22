/**
 * REST helpers for the settings app.
 */
import apiFetch from '@wordpress/api-fetch';

const BASE = '/wp-jobadder/v1';

export const getSettings = () => apiFetch( { path: `${ BASE }/settings` } );

export const saveSettings = ( data ) =>
	apiFetch( { path: `${ BASE }/settings`, method: 'POST', data } );

export const getBoards = () => apiFetch( { path: `${ BASE }/boards` } );

export const clearCache = () =>
	apiFetch( { path: `${ BASE }/cache`, method: 'DELETE' } );

export const disconnect = () =>
	apiFetch( { path: `${ BASE }/disconnect`, method: 'POST' } );
