( function () {
	'use strict';

	// Charts.
	if ( window.MMESeoCharts ) {
		document.querySelectorAll( '.mme-seo [data-mme-chart]' ).forEach( function ( node ) {
			var cfg;
			try {
				cfg = JSON.parse( node.getAttribute( 'data-mme-chart' ) );
			} catch ( e ) {
				return;
			}
			var fn = 'bars' === cfg.type ? window.MMESeoCharts.bars : window.MMESeoCharts.line;
			fn( node, cfg.points || [], cfg.options || {} );
		} );
	}

	// Group filters: <select data-mme-filter="table-id"> hides rows whose data-group differs.
	document.querySelectorAll( '.mme-seo select[data-mme-filter]' ).forEach( function ( select ) {
		var table = document.getElementById( select.getAttribute( 'data-mme-filter' ) );
		if ( ! table ) {
			return;
		}
		select.addEventListener( 'change', function () {
			var value = select.value;
			table.querySelectorAll( 'tbody tr' ).forEach( function ( tr ) {
				tr.hidden = '' !== value && tr.getAttribute( 'data-group' ) !== value;
			} );
		} );
	} );

	// Print: open <details> so their content is printed too.
	window.addEventListener( 'beforeprint', function () {
		document.querySelectorAll( '.mme-seo details' ).forEach( function ( d ) {
			d.setAttribute( 'open', '' );
		} );
	} );
} )();
