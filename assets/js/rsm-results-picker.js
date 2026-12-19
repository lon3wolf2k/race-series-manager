/**
 * Results year picker: the button beside the year dropdown follows the chosen
 * year, opening its results page or its results PDF.
 */
( function () {
	'use strict';

	function bind( picker ) {
		var select = picker.querySelector( '.rsm-results-picker__select' );
		var button = picker.querySelector( '.rsm-results-picker__btn' );

		if ( ! select || ! button || 'SELECT' !== select.tagName ) {
			return;
		}

		function update() {
			var option = select.options[ select.selectedIndex ];
			if ( ! option ) {
				return;
			}

			var oldKind = button.getAttribute( 'data-kind' );
			var kind    = option.getAttribute( 'data-kind' ) || '';

			button.setAttribute( 'href', option.value );
			button.textContent = option.getAttribute( 'data-label' ) || button.textContent;
			button.setAttribute( 'data-kind', kind );
			button.classList.remove( 'rsm-results-picker__btn--' + oldKind );
			button.classList.add( 'rsm-results-picker__btn--' + kind );

			if ( '1' === option.getAttribute( 'data-new-tab' ) ) {
				button.setAttribute( 'target', '_blank' );
				button.setAttribute( 'rel', 'noopener' );
			} else {
				button.removeAttribute( 'target' );
				button.removeAttribute( 'rel' );
			}
		}

		select.addEventListener( 'change', update );
		update(); // Browsers may restore a previous choice on Back.
	}

	function init() {
		var pickers = document.querySelectorAll( '[data-rsm-results-picker]' );
		for ( var i = 0; i < pickers.length; i++ ) {
			bind( pickers[ i ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
