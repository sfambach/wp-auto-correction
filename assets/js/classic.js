/**
 * Classic editor UI for WP Auto Correction.
 */
( function ( $ ) {
	if ( ! window.wpacEditor || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	const config = window.wpacEditor;
	const i18n = config.i18n;
	const apiFetch = wp.apiFetch;
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );

	let reviews = Array.isArray( config.reviews ) ? config.reviews : [];
	const decisions = {};
	let includeSemantic = ! ( config.settings && config.settings.semanticEnabled === false );

	function setStatus( text, isError ) {
		const $status = $( '#wpac-classic-status' );
		if ( ! text ) {
			$status.prop( 'hidden', true ).text( '' );
			return;
		}
		$status
			.prop( 'hidden', false )
			.toggleClass( 'wpac-status-error', !! isError )
			.text( text );
	}

	function renderReviews() {
		const $box = $( '#wpac-classic-reviews' ).empty();
		if ( ! reviews.length ) {
			return;
		}

		$box.append( $( '<h4/>' ).text( i18n.reviewNeeded + ' (' + reviews.length + ')' ) );

		reviews.forEach( ( item ) => {
			if ( ! decisions[ item.id ] ) {
				decisions[ item.id ] = {
					id: item.id,
					action: 'pending',
					chosen: item.suggestions && item.suggestions[ 0 ] ? item.suggestions[ 0 ] : item.original,
					apply_similar: false,
				};
			}

			const $item = $( '<div class="wpac-review-item"/>' );
			const typeLabel = item.type === 'semantic' ? i18n.typeSemantic : i18n.typeSpelling;
			const badgeClass =
				item.type === 'semantic' ? 'wpac-badge wpac-badge-semantic' : 'wpac-badge wpac-badge-spelling';
			$item.append( $( '<span/>' ).addClass( badgeClass ).text( typeLabel ) );
			if ( item.severity ) {
				$item.append( $( '<span class="wpac-badge wpac-badge-soft"/>' ).text( item.severity ) );
			}
			$item.append( $( '<p class="wpac-review-context"/>' ).text( item.message || item.context || '' ) );
			$item.append( $( '<p class="wpac-review-original"/>' ).append( $( '<strong/>' ).text( item.original ) ) );

			const $select = $( '<select class="wpac-suggestion"/>' );
			( item.suggestions || [] ).forEach( ( value ) => {
				$select.append( $( '<option/>' ).val( value ).text( value ) );
			} );
			if ( ! ( item.suggestions || [] ).length ) {
				$select.append( $( '<option/>' ).val( item.original ).text( item.original ) );
			}
			$select.val( decisions[ item.id ].chosen );
			$select.on( 'change', function () {
				decisions[ item.id ].chosen = $( this ).val();
			} );
			$item.append( $select );

			if ( item.type === 'semantic' ) {
				const $similar = $(
					'<label class="wpac-similar"><input type="checkbox" /> ' + i18n.applySimilar + '</label>'
				);
				$similar.find( 'input' ).on( 'change', function () {
					decisions[ item.id ].apply_similar = $( this ).is( ':checked' );
				} );
				$item.append( $similar );
			}

			const $actions = $( '<div class="wpac-review-actions"/>' );
			const $accept = $( '<button type="button" class="button"/>' ).text( i18n.accept );
			const $skip = $( '<button type="button" class="button"/>' ).text( i18n.skip );

			$accept.on( 'click', function () {
				decisions[ item.id ].action = 'accept';
				decisions[ item.id ].chosen = $select.val();
				$accept.addClass( 'button-primary' );
				$skip.removeClass( 'button-primary' );
			} );
			$skip.on( 'click', function () {
				decisions[ item.id ].action = 'skip';
				$skip.addClass( 'button-primary' );
				$accept.removeClass( 'button-primary' );
			} );

			$actions.append( $accept, ' ', $skip );
			$item.append( $actions );
			$box.append( $item );
		} );

		const $apply = $( '<button type="button" class="button button-secondary wpac-apply-reviews"/>' ).text(
			i18n.applySelected
		);
		$apply.on( 'click', applyReviews );
		$box.append( $apply );
	}

	function getClassicContent() {
		if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
			return tinymce.get( 'content' ).getContent();
		}
		return $( '#content' ).val() || '';
	}

	function setClassicContent( content ) {
		if ( window.tinymce && tinymce.get( 'content' ) ) {
			tinymce.get( 'content' ).setContent( content );
		}
		$( '#content' ).val( content );
	}

	function runCorrection() {
		const postId = config.postId;
		if ( ! postId ) {
			setStatus( i18n.saveFirst, true );
			return;
		}

		const $btn = $( '#wpac-correct-btn' ).prop( 'disabled', true );
		setStatus( i18n.correcting, false );
		includeSemantic = $( '#wpac-include-semantic' ).is( ':checked' );

		apiFetch( {
			path: '/wpac/v1/correct/' + postId,
			method: 'POST',
			data: {
				title: $( '#title' ).val() || '',
				content: getClassicContent(),
				persist: true,
				include_semantic: includeSemantic,
			},
		} )
			.then( ( response ) => {
				reviews = Array.isArray( response.reviews ) ? response.reviews : [];
				Object.keys( decisions ).forEach( ( key ) => delete decisions[ key ] );

				if ( response.changed ) {
					if ( response.title ) {
						$( '#title' ).val( response.title );
					}
					if ( typeof response.content === 'string' ) {
						setClassicContent( response.content );
					}
				}

				const summary =
					i18n.autoApplied +
					': ' +
					( response.auto_applied || 0 ) +
					' · ' +
					i18n.reviewNeeded +
					': ' +
					( response.review_count || 0 );
				setStatus(
					response.semantic_error
						? response.semantic_error
						: response.changed || response.review_count
						? summary
						: i18n.noIssues,
					!! response.semantic_error && ! response.changed
				);
				renderReviews();
			} )
			.catch( ( err ) => {
				setStatus( ( err && err.message ) || i18n.error, true );
			} )
			.finally( () => {
				$btn.prop( 'disabled', false );
			} );
	}

	function applyReviews() {
		const postId = config.postId;
		if ( ! postId ) {
			return;
		}

		setStatus( i18n.correcting, false );
		const payload = Object.keys( decisions ).map( ( id ) => decisions[ id ] );

		apiFetch( {
			path: '/wpac/v1/reviews/' + postId,
			method: 'POST',
			data: { decisions: payload },
		} )
			.then( ( response ) => {
				reviews = Array.isArray( response.reviews ) ? response.reviews : [];
				Object.keys( decisions ).forEach( ( key ) => delete decisions[ key ] );
				if ( response.title ) {
					$( '#title' ).val( response.title );
				}
				if ( typeof response.content === 'string' ) {
					setClassicContent( response.content );
				}
				setStatus( i18n.done + ': ' + ( response.applied || 0 ), false );
				renderReviews();
			} )
			.catch( ( err ) => {
				setStatus( ( err && err.message ) || i18n.error, true );
			} );
	}

	$( function () {
		$( '#wpac-correct-btn' ).on( 'click', runCorrection );
		$( '#wpac-include-semantic' ).prop( 'checked', includeSemantic );
		renderReviews();
	} );
} )( window.jQuery );
