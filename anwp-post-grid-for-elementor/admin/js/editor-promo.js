/**
 * Locked Premium tiles in the Elementor panel (loaded only while Premium is inactive).
 *
 * Elementor builds the same card for every locked tile, and its button leads to Elementor Pro. A capture-phase
 * listener answers the click on our own tiles first, with our text and links. Other tiles are left alone.
 *
 * @since 1.7.0
 */
( function( l10n ) {
	'use strict';

	if ( ! l10n || ! l10n.tiles ) {
		return;
	}

	var openDialog = null;

	/**
	 * Registry data of one of our tiles, found by its anwp-pg-promo--{slug} icon class.
	 *
	 * @param {Element} tile Panel tile.
	 * @return {?Object} Tile data or null.
	 */
	function getTileData( tile ) {
		var icon = tile.querySelector( '.anwp-pg-pro-promotion-icon' );
		var match = icon && icon.className.match( /anwp-pg-promo--([a-z0-9-]+)/ );

		return match && l10n.tiles[ match[ 1 ] ] ? l10n.tiles[ match[ 1 ] ] : null;
	}

	/**
	 * Card content: product name, widget description, demo link.
	 *
	 * @param {Object} data Tile data.
	 * @return {Element} Content element.
	 */
	function getContent( data ) {
		var content = document.createElement( 'div' );
		var product = document.createElement( 'strong' );
		var desc = document.createElement( 'p' );
		var demo = document.createElement( 'a' );

		product.textContent = l10n.product;

		desc.textContent = data.desc;
		desc.style.margin = '8px 0';

		demo.textContent = l10n.demo_text;
		demo.href = data.demo_url;
		demo.target = '_blank';
		demo.rel = 'noopener';
		demo.style.color = 'inherit'; // the default blue is hard to read on the dark card
		demo.style.textDecoration = 'underline';

		content.appendChild( product );
		content.appendChild( desc );
		content.appendChild( demo );

		return content;
	}

	/**
	 * Close the card Elementor 4.4+ draws for its own tiles: it ignores outside clicks and would stay beside ours.
	 */
	function closeElementorCard() {
		var anchor = document.querySelector( '[class$="-promotion-wrapper"] > [aria-labelledby]' );
		var card = anchor && document.getElementById( anchor.getAttribute( 'aria-labelledby' ) );
		var button = card && card.querySelector( '.MuiCloseButton-root' );

		if ( button ) {
			button.click();
		}
	}

	document.addEventListener( 'mousedown', function( event ) {
		var tile = event.target.closest ? event.target.closest( '.elementor-element--promotion' ) : null;
		var data = tile ? getTileData( tile ) : null;
		var promotion = window.elementor && window.elementor.promotion;

		// Elementor closes this dialog on most clicks, but not on a click on one of its own locked tiles.
		if ( openDialog && ! openDialog.getElements( 'widget' )[ 0 ].contains( event.target ) ) {
			openDialog.hide();
			openDialog = null;
		}

		if ( ! data ) {
			return;
		}

		event.stopPropagation();
		closeElementorCard();

		// Early Elementor 3.x has a showDialog() with other options and its own button text.
		if ( ! promotion || 'function' !== typeof promotion.parseOptions ) {
			window.open( l10n.premium_url, '_blank', 'noopener' );
			return;
		}

		promotion.showDialog( {
			title: data.title,
			content: getContent( data ),
			targetElement: tile,
			position: {
				blockStart: '-7'
			},
			actionButton: {
				url: l10n.premium_url,
				text: l10n.button_text,
				classes: [ 'elementor-button', 'go-pro' ]
			}
		} );

		openDialog = promotion.dialog;
	}, true );
}( window.anwpPgPromo ) );
