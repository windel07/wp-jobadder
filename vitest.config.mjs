import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

export default defineConfig( {
	plugins: [ react() ],
	test: {
		environment: 'jsdom',
		globals: false,
		restoreMocks: true,
		include: [ 'tests/js/**/*.test.{js,jsx}' ],
		setupFiles: [ './tests/js/setup.mjs' ],
	},
} );
