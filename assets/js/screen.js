/* The LLMs.txt screen: sends the actions to the REST routes and reloads. No build step. */
( function () {
	const apiFetch = window.wp.apiFetch;
	const NS = '/performant-llms/v1/';

	function show( el, message ) {
		const box = el.closest( 'p' ).querySelector( '.perfllms-error' );
		if ( box ) {
			box.textContent = message || '';
		}
	}

	function send( el, data ) {
		el.disabled = true;
		show( el, '' );
		const args = {
			path: NS + el.dataset.perfllmsRoute,
			method: el.dataset.perfllmsMethod,
		};
		if ( data ) {
			args.data = data;
		}
		return apiFetch( args ).then(
			function () {
				window.location.reload();
			},
			function ( error ) {
				el.disabled = false;
				if ( el.type === 'checkbox' ) {
					el.checked = ! el.checked;
				}
				show( el, ( error && error.message ) || '' );
			}
		);
	}

	document.addEventListener( 'click', function ( event ) {
		const el = event.target.closest( 'button[data-perfllms-route]' );
		if ( el ) {
			send( el );
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		const el = event.target;
		if (
			el.matches &&
			el.matches( 'input[type="checkbox"][data-perfllms-route]' )
		) {
			const data = {};
			data[ el.dataset.perfllmsField ] = el.checked;
			send( el, data );
		}
	} );

	const running = document.querySelector( '[data-perfllms-running]' );
	if ( running ) {
		const line = running.querySelector( '[data-perfllms-progress]' );
		const { __, sprintf } = window.wp.i18n;
		const poll = function () {
			apiFetch( { path: NS + 'status' } ).then(
				function ( status ) {
					if ( ! status.build.running ) {
						window.location.reload();
						return;
					}
					line.textContent = sprintf(
						/* translators: %s: number of posts read so far. */
						__(
							'Building llms.txt: %s posts read.',
							'performant-llms-txt'
						),
						String( status.build.progress.done || 0 )
					);
					window.setTimeout( poll, 2000 );
				},
				function () {
					window.setTimeout( poll, 2000 );
				}
			);
		};
		window.setTimeout( poll, 2000 );
	}
} )();
