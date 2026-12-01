( function () {
	'use strict';

	const cfg = window.wpCronDoctor;
	if ( ! cfg ) {
		return;
	}

	function speak( message, politeness ) {
		if ( window.wp && window.wp.a11y && window.wp.a11y.speak ) {
			window.wp.a11y.speak( message, politeness || 'polite' );
		}
	}

	function showError( message ) {
		const error = document.getElementById( 'wp-cron-doctor-refresh-error' );
		if ( error ) {
			error.textContent = message;
			error.hidden = false;
		}
		speak( message, 'assertive' );
	}

	// Re-run the diagnosis, then swap only the app region so the page does not reload.
	async function refresh( button ) {
		const label = button.querySelector( '.wp-cron-doctor-refresh__label' );
		const original = label ? label.textContent : '';
		button.disabled = true;
		button.classList.add( 'is-busy' );
		if ( label ) {
			label.textContent = cfg.refreshing;
		}
		try {
			const response = await fetch( cfg.restUrl + 'record', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce }
			} );
			if ( 429 === response.status ) {
				throw new Error( cfg.rateLimited );
			}
			if ( ! response.ok ) {
				throw new Error( cfg.errorMessage );
			}
			const page = await fetch( window.location.href, { credentials: 'same-origin' } );
			const html = await page.text();
			const doc = new DOMParser().parseFromString( html, 'text/html' );
			const next = doc.getElementById( 'wp-cron-doctor-app' );
			const current = document.getElementById( 'wp-cron-doctor-app' );
			if ( ! next || ! current ) {
				throw new Error( cfg.errorMessage );
			}
			current.innerHTML = next.innerHTML;
			speak( cfg.refreshed );
		} catch ( e ) {
			button.disabled = false;
			button.classList.remove( 'is-busy' );
			if ( label ) {
				label.textContent = original;
			}
			showError( e && e.message ? e.message : cfg.errorMessage );
		}
	}

	// Event delegation keeps working after the region is replaced.
	document.addEventListener( 'click', function ( event ) {
		const refreshButton = event.target.closest( '#wp-cron-doctor-refresh' );
		if ( refreshButton ) {
			if ( ! refreshButton.disabled ) {
				refresh( refreshButton );
			}
			return;
		}

		const copyButton = event.target.closest( '[data-copy]' );
		if ( copyButton ) {
			const source = document.querySelector( copyButton.getAttribute( 'data-copy' ) );
			if ( source && navigator.clipboard ) {
				navigator.clipboard.writeText( source.textContent ).then( function () {
					const text = copyButton.textContent;
					copyButton.textContent = cfg.copied;
					speak( cfg.copied );
					setTimeout( function () {
						copyButton.textContent = text;
					}, 1500 );
				} );
			}
			return;
		}

		const confirmButton = event.target.closest( '[data-confirm]' );
		if ( confirmButton && ! window.confirm( confirmButton.getAttribute( 'data-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
