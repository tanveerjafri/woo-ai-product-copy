/* AI Product Copy: write suggestions one product at a time, then approve, discard or undo. */
( function () {
	var T = wapcData.text;

	function post( data ) {
		data.action = 'wapc';
		data.nonce = wapcData.nonce;
		return fetch( wapcData.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( data ) } )
			.then( function ( r ) { return r.json(); } );
	}

	function rowStatus( id, text ) {
		var cell = document.querySelector( 'tr[data-product="' + id + '"]:not(.wapc-review) .wapc-status' );
		if ( cell ) { cell.textContent = text; }
	}

	var all = document.querySelector( '.wapc-all' );
	if ( all ) {
		all.addEventListener( 'change', function () {
			document.querySelectorAll( '.wapc-pick' ).forEach( function ( box ) { box.checked = all.checked; } );
		} );
	}

	var bulk = document.querySelector( '.wapc-write-selected' );
	if ( bulk ) {
		bulk.addEventListener( 'click', function () {
			var ids = Array.prototype.map.call( document.querySelectorAll( '.wapc-pick:checked' ), function ( b ) { return b.value; } );
			var progress = document.querySelector( '.wapc-progress' );
			if ( ! ids.length ) { progress.textContent = T.none; return; }
			bulk.disabled = true;
			var i = 0;
			( function next() {
				if ( i >= ids.length ) { progress.textContent = T.finished; bulk.disabled = false; return; }
				var id = ids[ i ];
				progress.textContent = T.progress.replace( '%1$d', i + 1 ).replace( '%2$d', ids.length );
				rowStatus( id, T.writing );
				post( { do: 'write', product: id } ).then( function ( res ) {
					rowStatus( id, res.success ? T.done : T.failed + ': ' + ( ( res.data && res.data.message ) || '' ) );
				} ).catch( function () { rowStatus( id, T.failed ); } ).finally( function () { i++; next(); } );
			} )();
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '.wapc-approve, .wapc-discard, .wapc-rewrite, .wapc-undo' );
		if ( ! button ) { return; }
		var row = button.closest( 'tr' );
		var id = row.dataset.product;
		var msg = row.querySelector( '.wapc-msg' );
		var data = { product: id };
		if ( button.classList.contains( 'wapc-approve' ) ) {
			data.do = 'approve';
			[ 'description', 'short', 'alt' ].forEach( function ( field ) {
				var input = row.querySelector( '.wapc-' + field );
				if ( input ) { data[ field ] = input.value; }
			} );
		} else if ( button.classList.contains( 'wapc-discard' ) ) {
			data.do = 'discard';
		} else if ( button.classList.contains( 'wapc-rewrite' ) ) {
			data.do = 'write';
		} else {
			data.do = 'undo';
		}
		button.disabled = true;
		if ( msg ) { msg.textContent = 'write' === data.do ? T.writing : ''; }
		post( data ).then( function ( res ) {
			if ( ! res.success ) {
				var text = T.failed + ': ' + ( ( res.data && res.data.message ) || '' );
				if ( msg ) { msg.textContent = text; } else { rowStatus( id, text ); }
				return;
			}
			if ( 'write' === data.do ) { window.location.reload(); return; }
			if ( 'approve' === data.do ) { rowStatus( id, T.approved ); }
			if ( 'undo' === data.do ) { rowStatus( id, T.undone ); }
			if ( row.classList.contains( 'wapc-review' ) ) { row.remove(); }
		} ).finally( function () { button.disabled = false; } );
	} );
} )();
