const path = require( 'path' );

/* global jest */

function loadPluginScript( relativePath ) {
	const fullPath = path.resolve( __dirname, '../..', relativePath );
	jest.resetModules();
	require( fullPath );
}

function flushPromises() {
	return Promise.resolve().then( () => Promise.resolve() );
}

module.exports = {
	flushPromises,
	loadPluginScript,
};
