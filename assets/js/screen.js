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

	// Bounds of the wait after a switch-on (SPEC §6.8). Past either limit the wait ends with no check,
	// and the reloaded header shows the real state, so the button is never left disabled.
	const POLL_MS = 2000;
	const MAX_FAILED_POLLS = 3;
	const MAX_RUNNING_POLLS = 150;

	function checkAfterBuild() {
		return new Promise( function ( resolve ) {
			let failures = 0;
			let running = 0;
			const wait = function () {
				apiFetch( { path: NS + 'status' } ).then(
					function ( status ) {
						failures = 0;
						if ( status.build.running ) {
							running++;
							if ( running >= MAX_RUNNING_POLLS ) {
								resolve();
								return;
							}
							window.setTimeout( wait, POLL_MS );
							return;
						}
						apiFetch( { path: NS + 'check', method: 'POST' } ).then(
							resolve,
							resolve
						);
					},
					function () {
						failures++;
						if ( failures >= MAX_FAILED_POLLS ) {
							resolve();
							return;
						}
						window.setTimeout( wait, POLL_MS );
					}
				);
			};
			wait();
		} );
	}

	function send( el, data ) {
		const btn = el.matches( 'form' )
			? el.querySelector( '[type="submit"]' )
			: el;
		const label = btn.textContent;
		btn.disabled = true;
		if ( btn.dataset.perfllmsBusy ) {
			btn.textContent = btn.dataset.perfllmsBusy;
		}
		show( btn, '' );
		const args = {
			path: NS + el.dataset.perfllmsRoute,
			method: el.dataset.perfllmsMethod,
		};
		if ( data ) {
			args.data = data;
		}
		return apiFetch( args )
			.then( function () {
				// llms.txt or copies switched on: wait for any build to end, then check once.
				if (
					data &&
					data.on === true &&
					[ 'llms', 'markdown' ].includes( el.dataset.perfllmsRoute )
				) {
					return checkAfterBuild();
				}
			} )
			.then(
				function () {
					window.location.reload();
				},
				function ( error ) {
					btn.disabled = false;
					btn.textContent = label;
					if ( el.type === 'checkbox' ) {
						el.checked = ! el.checked;
					}
					show( btn, ( error && error.message ) || '' );
				}
			);
	}

	function saveBots( btn ) {
		const label = btn.textContent;
		const box = btn.parentNode.querySelector( '.perfllms-error' );
		const ticked = Array.from(
			document.querySelectorAll( 'input[data-perfllms-bot]:checked' )
		).map( ( input ) => input.value );
		const before = btn.dataset.perfllmsTicked || '';
		btn.disabled = true;
		box.textContent = '';
		apiFetch( {
			path: NS + 'bots',
			method: 'POST',
			data: { blocked: ticked },
		} )
			.then( function () {
				// The ticks changed: check robots.txt once (SPEC F6).
				if ( before !== ticked.join( ',' ) ) {
					return apiFetch( {
						path: NS + 'check',
						method: 'POST',
					} ).catch( function () {} );
				}
			} )
			.then(
				function () {
					window.location.reload();
				},
				function ( error ) {
					btn.disabled = false;
					btn.textContent = label;
					box.textContent = ( error && error.message ) || '';
				}
			);
	}

	function copyBlock( btn ) {
		const pre = document.getElementById( btn.dataset.perfllmsCopy );
		const note = btn.parentNode.querySelector( '.perfllms-copied' );
		const { __ } = window.wp.i18n;
		const select = function () {
			const range = document.createRange();
			range.selectNodeContents( pre );
			const selection = pre.ownerDocument.defaultView.getSelection();
			selection.removeAllRanges();
			selection.addRange( range );
			note.textContent = __(
				'Selected. Press Ctrl+C (⌘C on a Mac) to copy.',
				'performant-llms-txt'
			);
		};
		if ( ! window.navigator.clipboard || ! window.isSecureContext ) {
			select();
			return;
		}
		window.navigator.clipboard
			.writeText( pre.textContent )
			.then( function () {
				note.textContent = __( 'Copied.', 'performant-llms-txt' );
			}, select );
	}

	// The "Extra sections" editor (SPEC F11): rows are cloned from <template>s; nothing is stored until Save.
	function addRow( btn ) {
		const form = btn.closest( 'form' );
		const kind = btn.dataset.perfllmsAdd;
		const template = form.querySelector(
			'template[data-perfllms-template="' + kind + '"]'
		);
		const target =
			kind === 'section'
				? form.querySelector( '[data-perfllms-sections]' )
				: btn
						.closest( '[data-perfllms-section]' )
						.querySelector( '[data-perfllms-links]' );
		target.appendChild( template.content.cloneNode( true ) );
		syncSections( form );
	}

	function syncSections( form ) {
		const sections = form.querySelectorAll( '[data-perfllms-section]' );
		form.querySelector( '[data-perfllms-empty]' ).hidden =
			sections.length > 0;
		form.querySelector( '[data-perfllms-add="section"]' ).disabled =
			sections.length >= Number( form.dataset.perfllmsMaxSections );
		sections.forEach( function ( section ) {
			section.querySelector( '[data-perfllms-add="link"]' ).disabled =
				section.querySelectorAll( '[data-perfllms-link]' ).length >=
				Number( form.dataset.perfllmsMaxLinks );
		} );
	}

	function readSections( form ) {
		return Array.from(
			form.querySelectorAll( '[data-perfllms-section]' )
		).map( function ( section ) {
			return {
				heading: section.querySelector( '[name="heading"]' ).value,
				links: Array.from(
					section.querySelectorAll( '[data-perfllms-link]' )
				).map( function ( row ) {
					return {
						title: row.querySelector( '[name="link-title"]' ).value,
						url: row.querySelector( '[name="link-url"]' ).value,
						note: row.querySelector( '[name="link-note"]' ).value,
					};
				} ),
			};
		} );
	}

	const sectionsForm = document.querySelector(
		'form[data-perfllms-kind="sections"]'
	);
	if ( sectionsForm ) {
		syncSections( sectionsForm );
	}

	document.addEventListener( 'click', function ( event ) {
		const add = event.target.closest( 'button[data-perfllms-add]' );
		if ( add ) {
			addRow( add );
			return;
		}
		const drop = event.target.closest( 'button[data-perfllms-remove]' );
		if ( drop ) {
			const form = drop.closest( 'form' );
			drop.closest(
				drop.dataset.perfllmsRemove === 'section'
					? '[data-perfllms-section]'
					: '[data-perfllms-link]'
			).remove();
			syncSections( form );
			return;
		}
		const copy = event.target.closest( 'button[data-perfllms-copy]' );
		if ( copy ) {
			copyBlock( copy );
			return;
		}
		const group = event.target.closest( 'button[data-perfllms-group]' );
		if ( group ) {
			document
				.querySelectorAll(
					'input[data-perfllms-bot][data-perfllms-group="' +
						group.dataset.perfllmsGroup +
						'"]'
				)
				.forEach( function ( input ) {
					input.checked = group.dataset.perfllmsTick === '1';
				} );
			return;
		}
		const save = event.target.closest( 'button[data-perfllms-save-bots]' );
		if ( save ) {
			saveBots( save );
			return;
		}
		const el = event.target.closest( 'button[data-perfllms-route]' );
		if ( el ) {
			send(
				el,
				el.dataset.perfllmsMode
					? { mode: el.dataset.perfllmsMode }
					: undefined
			);
		}
	} );

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target;
		if ( ! form.matches || ! form.matches( 'form[data-perfllms-route]' ) ) {
			return;
		}
		event.preventDefault();
		const f = form.elements;
		if ( form.dataset.perfllmsKind === 'left-out' ) {
			send( form, { page: f.page.value } );
			return;
		}
		if ( form.dataset.perfllmsKind === 'sections' ) {
			send( form, { sections: readSections( form ) } );
			return;
		}
		if ( form.dataset.perfllmsKind === 'archives' ) {
			send( form, {
				on: f.on.checked,
				taxonomies: Array.from(
					form.querySelectorAll( 'input[name="taxonomies"]:checked' )
				).map( ( box ) => box.value ),
				per_taxonomy: parseInt( f.per_taxonomy.value, 10 ) || 0,
				posts_page: f.posts_page.checked,
			} );
			return;
		}
		if ( form.dataset.perfllmsKind === 'entries' ) {
			send( form, {
				page: f.page.value,
				title: f.title.value,
				note: f.note.value,
			} );
			return;
		}
		send( form, {
			summary: f.summary.value,
			types: Array.from(
				form.querySelectorAll( 'input[name="types"]:checked' )
			).map( ( box ) => box.value ),
			per_section: parseInt( f.per_section.value, 10 ) || 0,
		} );
	} );

	document.addEventListener( 'change', function ( event ) {
		const el = event.target;
		if (
			el.matches &&
			el.matches( 'input[type="checkbox"][data-perfllms-route]' )
		) {
			const data = {};
			if ( el.dataset.perfllmsRoute === 'full' ) {
				// llms-full.txt: ticking publishes, unticking keeps the preview.
				data.mode = el.checked ? 'on' : 'preview';
			} else {
				data[ el.dataset.perfllmsField ] = el.checked;
			}
			send( el, data );
		}
	} );

	const copy = document.querySelector( '[data-perfllms-copy]' );
	if ( copy ) {
		const { __ } = window.wp.i18n;
		const area = document.getElementById( 'perfllms-diagnostics-text' );
		const said = copy.parentNode.querySelector( '.perfllms-copied' );
		copy.hidden = false;
		copy.addEventListener( 'click', function () {
			const fallback = function () {
				area.select();
				said.textContent = __(
					'Press Ctrl+C (or Cmd+C) to copy.',
					'performant-llms-txt'
				);
			};
			if ( ! navigator.clipboard || ! navigator.clipboard.writeText ) {
				fallback();
				return;
			}
			navigator.clipboard.writeText( area.value ).then( function () {
				said.textContent = __( 'Copied.', 'performant-llms-txt' );
			}, fallback );
		} );
	}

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
