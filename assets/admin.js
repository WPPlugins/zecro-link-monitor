( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest( 'a.ldoc-edit, a.ldoc-unlink' );
		if ( ! a || ! window.ldocAdmin ) {
			return;
		}
		e.preventDefault();
		if ( a.classList.contains( 'ldoc-unlink' ) ) {
			if ( window.confirm( window.ldocAdmin.unlinkConfirm ) ) {
				window.location.href = a.href;
			}
			return;
		}
		var next = window.prompt( window.ldocAdmin.editPrompt, a.getAttribute( 'data-url' ) || '' );
		if ( next && next !== a.getAttribute( 'data-url' ) ) {
			window.location.href = a.href + '&new_url=' + encodeURIComponent( next );
		}
	} );
} )();
