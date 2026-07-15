/* global ajaxurl, drgfNotice, drgfAudit */
jQuery( document ).ready( function( $ ) {

	// Dismiss notice handler (unchanged).
	$( document ).on(
		'click',
		'.notice-dismiss-drgf .notice-dismiss',
		function() {
			var type = $( this ).closest( '.notice-dismiss-drgf' ).data( 'notice' );
			$.ajax( ajaxurl, {
				type: 'POST',
				data: {
					action: 'drgf_dismiss_notice',
					type: type,
					nonce: typeof drgfNotice !== 'undefined' ? drgfNotice.nonce : '',
				},
			} );
		}
	);

	// Font Audit — Re-scan button.
	$( '#drgf-rescan' ).on( 'click', function() {
		var $btn      = $( this );
		var $audit    = $( '#drgf-audit' );
		var $results  = $( '#drgf-audit-results' );
		var $icon     = $btn.find( '.drgf-audit__rescan-icon' );
		var scanUrl   = $audit.data( 'scan-url' ) || drgfAudit.homeUrl;

		$btn.prop( 'disabled', true );
		$icon.addClass( 'drgf-spin' );

		$results.html(
			'<div class="drgf-audit__loading">' +
				'<span class="spinner is-active"></span>' +
				'<span>' + escHtml( drgfAudit.i18n.scanning ) + '</span>' +
			'</div>'
		);

		function sendAuditRequest( htmlContent ) {
			var postData = {
				action: 'drgf_run_audit',
				nonce: drgfAudit.nonce,
				scan_url: scanUrl
			};
			if ( htmlContent ) {
				postData.html = htmlContent;
			}

			$.ajax( {
				url: drgfAudit.ajaxurl,
				type: 'POST',
				data: postData,
				timeout: 30000,
			} )
			.done( function( response ) {
				if ( ! response.success ) {
					$results.html( buildError() );
					return;
				}

				var data  = response.data;
				var fonts = data.fonts || [];

				if ( data.scanned_url ) {
					$audit.data( 'scan-url', data.scanned_url );
				}

				// Update the meta line.
				if ( data.scanned_at ) {
					var metaText = '';
					var d = new Date( data.scanned_at.replace( ' ', 'T' ) );
					if ( ! isNaN( d ) ) {
						metaText = d.toLocaleDateString() + ' \u00b7 ' + fonts.length + ' ' + drgfAudit.i18n.fontFamilies;
						
						var displayUrl = data.scanned_url || drgfAudit.homeUrl;
						var truncatedUrl = displayUrl.replace(/^https?:\/\//, '').replace(/\/$/, '');
						if (truncatedUrl.length > 50) {
							truncatedUrl = truncatedUrl.substring(0, 47) + '...';
						}
						
						metaText += ' \u00b7 <a href="' + escHtml(displayUrl) + '" target="_blank">' + escHtml(truncatedUrl) + '</a>';
					}
					var $meta = $( '.drgf-audit__meta' );
					if ( $meta.length ) {
						$meta.html( escHtml( drgfAudit.i18n.lastScanned ) + ' ' + metaText );
					} else {
						$( '.drgf-audit__header-left' ).append(
							'<span class="drgf-audit__meta">' + escHtml( drgfAudit.i18n.lastScanned ) + ' ' + metaText + '</span>'
						);
					}
				}

				if ( data.error && data.error.indexOf( 'loopback_failed' ) === 0 ) {
					$results.html( buildError( data.error ) );
					return;
				}

				if ( fonts.length === 0 ) {
					$results.html( buildEmpty() );
					return;
				}

				$results.html( buildFontCards( fonts ) );
				loadPreviewFonts( fonts );
			} )
			.fail( function() {
				$results.html( buildError() );
			} )
			.always( function() {
				$btn.prop( 'disabled', false );
				$icon.removeClass( 'drgf-spin' );
			} );
		}

		// First, try client-side fetch (extremely reliable on local environments and avoids loopback deadlocks)
		var fetchUrl = scanUrl;
		if ( drgfAudit.scanToken ) {
			fetchUrl = fetchUrl + ( fetchUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'drgf_scan=' + encodeURIComponent( drgfAudit.scanToken );
		}

		fetch( fetchUrl )
			.then( function( r ) {
				if ( ! r.ok ) {
					throw new Error( 'HTTP Status ' + r.status );
				}
				return r.text();
			} )
			.then( function( html ) {
				sendAuditRequest( html );
			} )
			.catch( function( err ) {
				console.log( 'Client-side fetch failed, falling back to loopback request:', err );
				sendAuditRequest( '' );
			} );
	} );

	function buildFontCards( fonts ) {
		var html = '';

		fonts.forEach( function( font ) {
			var familyCss = escAttr( font.name );
			html += '<div class="drgf-audit__card">';
			html += '<div class="drgf-audit__card-left">';
			html += '<p class="drgf-audit__font-name" style="font-family:\'' + familyCss + '\',sans-serif;">' + escHtml( font.name ) + '</p>';
			html += '<div class="drgf-audit__weights">';
			( font.weights || [] ).forEach( function( w ) {
				html += '<span class="drgf-audit__weight">' + escHtml( w ) + '</span>';
			} );
			html += '</div></div>';

			if ( font.handle ) {
				html += '<div class="drgf-audit__card-right">';
				html += '<span class="drgf-audit__source-label">' + escHtml( drgfAudit.i18n.source ) + '</span>';
				html += '<code class="drgf-audit__source-handle">' + escHtml( font.handle ) + '</code>';
				html += '</div>';
			}

			html += '</div>';
		} );

		// Pro CTA.
		html += '<div class="drgf-audit__pro-cta">';
		html += '<span class="dashicons dashicons-lightbulb drgf-audit__pro-icon"></span>';
		html += '<p>' + drgfAudit.i18n.proCta + '</p>';
		html += '</div>';

		return html;
	}

	function buildEmpty() {
		return '<div class="drgf-audit__status drgf-audit__status--success">' +
			'<span class="dashicons dashicons-yes-alt"></span>' +
			'<div>' +
			'<p class="drgf-audit__status-title">' + escHtml( drgfAudit.i18n.noFontsTitle ) + '</p>' +
			'<p class="drgf-audit__status-desc">' + escHtml( drgfAudit.i18n.noFontsDesc ) + '</p>' +
			'</div></div>';
	}

	function buildError( errorMsg ) {
		var errorHtml = '';
		if ( errorMsg && errorMsg.indexOf( 'loopback_failed: ' ) === 0 ) {
			var details = errorMsg.substring( 17 );
			errorHtml = '<p class="drgf-audit__error-details" style="margin-top: 10px; font-size: 11px; opacity: 0.8; font-family: monospace;">' + escHtml( details ) + '</p>';
		}
		return '<div class="drgf-audit__status drgf-audit__status--warning">' +
			'<span class="dashicons dashicons-warning"></span>' +
			'<div>' +
			'<p class="drgf-audit__status-title">' + escHtml( drgfAudit.i18n.errorTitle ) + '</p>' +
			'<p class="drgf-audit__status-desc">' + drgfAudit.i18n.errorDesc + '</p>' +
			errorHtml +
			'</div></div>';
	}

	function loadPreviewFonts( fonts ) {
		var families = [];
		fonts.forEach( function( font ) {
			var name = font.name.replace( / /g, '+' );
			var weights = ( font.weights || [ '400' ] ).join( ';' );
			families.push( 'family=' + name + ':wght@' + weights );
		} );

		if ( families.length ) {
			var link = document.createElement( 'link' );
			link.rel = 'stylesheet';
			link.href = 'https://fonts.googleapis.com/css2?' + families.join( '&' ) + '&display=swap';
			document.head.appendChild( link );
		}
	}

	function escHtml( str ) {
		var div = document.createElement( 'div' );
		div.appendChild( document.createTextNode( str ) );
		return div.innerHTML;
	}

	function escAttr( str ) {
		return escHtml( str ).replace( /'/g, '&#039;' );
	}

} );
