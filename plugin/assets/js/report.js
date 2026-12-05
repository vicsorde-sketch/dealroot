/**
 * The report: saved as a PDF from the print dialog of the browser.
 */
( function () {
	var button = document.querySelector( '[data-report-print]' );

	if ( button ) {
		button.addEventListener( 'click', function () {
			window.print();
		} );
	}
} )();
