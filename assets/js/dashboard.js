( function () {
	'use strict';
	if ( ! window.MMESeoCharts ) {
		return;
	}
	document.querySelectorAll( '.mme-seo [data-mme-chart]' ).forEach( function ( node ) {
		var cfg;
		try {
			cfg = JSON.parse( node.getAttribute( 'data-mme-chart' ) );
		} catch ( e ) {
			return;
		}
		window.MMESeoCharts.line( node, cfg.points || [], cfg.options || {} );
	} );
} )();
