/**
 * Bulk correction runner (stage 6).
 */
( function () {
	if ( ! window.wpacBulk || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	const config = window.wpacBulk;
	const i18n = config.i18n;
	const apiFetch = wp.apiFetch;
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );

	const body = document.getElementById( 'wpac-bulk-body' );
	const status = document.getElementById( 'wpac-bulk-status' );

	function setStatus( text, isError ) {
		if ( ! status ) {
			return;
		}
		if ( ! text ) {
			status.hidden = true;
			status.textContent = '';
			return;
		}
		status.hidden = false;
		status.classList.toggle( 'wpac-status-error', !! isError );
		status.textContent = text;
	}

	function renderRows() {
		if ( ! body ) {
			return;
		}
		body.innerHTML = '';
		( config.items || [] ).forEach( ( item ) => {
			const tr = document.createElement( 'tr' );
			tr.dataset.id = String( item.id );
			tr.innerHTML =
				'<th class="check-column"><input type="checkbox" class="wpac-bulk-item" value="' +
				item.id +
				'" /></th>' +
				'<td><a href="' +
				( item.link || '#' ) +
				'">' +
				( item.title || '#' + item.id ) +
				'</a></td>' +
				'<td>' +
				( item.type || '' ) +
				'</td>' +
				'<td class="wpac-bulk-result">—</td>';
			body.appendChild( tr );
		} );
	}

	function selectedIds() {
		return Array.from( document.querySelectorAll( '.wpac-bulk-item:checked' ) ).map( ( el ) =>
			parseInt( el.value, 10 )
		);
	}

	function setAll( checked ) {
		document.querySelectorAll( '.wpac-bulk-item' ).forEach( ( el ) => {
			el.checked = checked;
		} );
		const master = document.getElementById( 'wpac-bulk-check-all' );
		if ( master ) {
			master.checked = checked;
		}
	}

	async function run( dryRun ) {
		const ids = selectedIds();
		if ( ! ids.length ) {
			setStatus( i18n.none, true );
			return;
		}

		const semantic = document.getElementById( 'wpac-bulk-semantic' );
		const includeSemantic = semantic ? semantic.checked : !! config.semanticEnabled;

		setStatus( i18n.running, false );
		let done = 0;

		for ( const id of ids ) {
			const row = body.querySelector( 'tr[data-id="' + id + '"] .wpac-bulk-result' );
			try {
				const response = await apiFetch( {
					path: '/wpac/v1/bulk/correct',
					method: 'POST',
					data: {
						post_id: id,
						include_semantic: includeSemantic,
						dry_run: dryRun,
					},
				} );
				++done;
				if ( row ) {
					row.textContent =
						( response.changed ? i18n.changed : 'ok' ) +
						' · ' +
						i18n.reviews +
						': ' +
						( response.review_count || 0 ) +
						( response.dry_run ? ' (dry)' : '' );
				}
			} catch ( err ) {
				if ( row ) {
					row.textContent = i18n.error + ': ' + ( ( err && err.message ) || '' );
				}
			}
			// Be gentle to free APIs.
			await new Promise( ( resolve ) => setTimeout( resolve, 400 ) );
		}

		setStatus( i18n.done + ': ' + done + '/' + ids.length, false );
	}

	document.addEventListener( 'DOMContentLoaded', () => {
		renderRows();
		document.getElementById( 'wpac-bulk-all' )?.addEventListener( 'click', () => setAll( true ) );
		document.getElementById( 'wpac-bulk-none' )?.addEventListener( 'click', () => setAll( false ) );
		document.getElementById( 'wpac-bulk-check-all' )?.addEventListener( 'change', ( e ) => {
			setAll( !! e.target.checked );
		} );
		document.getElementById( 'wpac-bulk-run' )?.addEventListener( 'click', () => run( false ) );
		document.getElementById( 'wpac-bulk-dry' )?.addEventListener( 'click', () => run( true ) );
	} );
} )();
