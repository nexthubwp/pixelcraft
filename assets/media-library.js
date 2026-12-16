/* PixelCraft: action buttons in the WordPress media library (list, grid and edit screens). */
( function () {
	document.addEventListener( 'click', async function ( e ) {
		const b = e.target.closest( '[data-pixelcraft]' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		if ( b.dataset.confirm && ! window.confirm( b.dataset.confirm ) ) {
			return;
		}
		const cfg = window.pixelcraftMedia;
		const panel = b.closest( '.pixelcraft-panel' );
		const out = panel.querySelector( '.pixelcraft-result' );
		const buttons = panel.querySelectorAll( 'button' );
		buttons.forEach( ( x ) => ( x.disabled = true ) );
		out.className = 'pixelcraft-result';
		out.textContent = cfg.working;
		try {
			await window.wp.apiFetch( { path: b.dataset.pixelcraft, method: 'POST' } );
			const res = await fetch( cfg.ajax, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams( { action: 'pixelcraft_panel', _wpnonce: cfg.nonce, id: panel.dataset.id } ),
			} );
			if ( res.ok ) {
				panel.outerHTML = await res.text();
			}
		} catch ( err ) {
			out.className = 'pixelcraft-result is-error';
			out.textContent = ( err && err.message ) || cfg.error;
			buttons.forEach( ( x ) => ( x.disabled = false ) );
		}
	} );
} )();
