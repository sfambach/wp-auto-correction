/**
 * Block editor sidebar for WP Auto Correction (stages 1–5 UI).
 */
( function ( wp ) {
	const { registerPlugin } = wp.plugins;
	const PluginDocumentSettingPanel =
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel ) ||
		( wp.editor && wp.editor.PluginDocumentSettingPanel );
	const { createElement: el, Fragment, useState, useEffect, useRef } = wp.element;
	const { Button, Spinner, SelectControl, Notice, CheckboxControl } = wp.components;
	const { useSelect, useDispatch, select, dispatch, subscribe } = wp.data;
	const apiFetch = wp.apiFetch;

	if ( ! window.wpacEditor || ! PluginDocumentSettingPanel ) {
		return;
	}

	const i18n = window.wpacEditor.i18n;
	const config = window.wpacEditor;
	const settings = config.settings || {};

	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );

	function speak( text, lang ) {
		if ( ! window.speechSynthesis || ! text ) {
			return;
		}
		window.speechSynthesis.cancel();
		const utter = new SpeechSynthesisUtterance( text );
		utter.lang = ( lang || 'de-DE' ).replace( '_', '-' );
		window.speechSynthesis.speak( utter );
	}

	function stopSpeak() {
		if ( window.speechSynthesis ) {
			window.speechSynthesis.cancel();
		}
	}

	function plainFromEditor() {
		const title = select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '';
		const content = select( 'core/editor' ).getEditedPostContent() || '';
		const tmp = document.createElement( 'div' );
		tmp.innerHTML = content.replace( /<!--[\s\S]*?-->/g, ' ' );
		return ( title + '. ' + ( tmp.textContent || '' ) ).replace( /\s+/g, ' ' ).trim();
	}

	function ReviewItem( props ) {
		const { item, decision, onChange } = props;
		const suggestions = Array.isArray( item.suggestions ) ? item.suggestions : [];
		const options = suggestions.map( ( value ) => ( { label: value, value: value } ) );
		if ( ! options.length ) {
			options.push( { label: item.original || '—', value: item.original || '' } );
		}

		const typeLabel =
			item.type === 'semantic' ? i18n.typeSemantic : i18n.typeSpelling;
		const badgeClass =
			item.type === 'semantic' ? 'wpac-badge wpac-badge-semantic' : 'wpac-badge wpac-badge-spelling';

		return el(
			'div',
			{ className: 'wpac-review-item' },
			el( 'span', { className: badgeClass }, typeLabel ),
			item.severity
				? el( 'span', { className: 'wpac-badge wpac-badge-soft' }, item.severity )
				: null,
			el( 'p', { className: 'wpac-review-context' }, item.message || item.context || '' ),
			el(
				'p',
				{ className: 'wpac-review-original' },
				el( 'strong', null, item.original ),
				' → '
			),
			el( SelectControl, {
				label: i18n.suggestion,
				value: decision.chosen || options[ 0 ].value,
				options: options,
				onChange: ( value ) =>
					onChange( {
						...decision,
						chosen: value,
					} ),
			} ),
			item.type === 'semantic'
				? el( CheckboxControl, {
						label: i18n.applySimilar,
						checked: !! decision.apply_similar,
						onChange: ( value ) =>
							onChange( {
								...decision,
								apply_similar: value,
							} ),
				  } )
				: null,
			item.type === 'semantic' && item.pattern_key
				? el( CheckboxControl, {
						label: i18n.ignorePattern,
						checked: !! decision.ignore_pattern,
						onChange: ( value ) =>
							onChange( {
								...decision,
								ignore_pattern: value,
								action: value ? 'skip' : decision.action,
							} ),
				  } )
				: null,
			el(
				'div',
				{ className: 'wpac-review-actions' },
				el(
					Button,
					{
						variant: decision.action === 'accept' ? 'primary' : 'secondary',
						isSmall: true,
						onClick: () =>
							onChange( {
								...decision,
								action: 'accept',
								chosen: decision.chosen || options[ 0 ].value,
							} ),
					},
					i18n.accept
				),
				el(
					Button,
					{
						variant: decision.action === 'skip' ? 'primary' : 'secondary',
						isSmall: true,
						onClick: () =>
							onChange( {
								...decision,
								action: 'skip',
							} ),
					},
					i18n.skip
				)
			)
		);
	}

	function Panel() {
		const postId = useSelect( ( selectStore ) => selectStore( 'core/editor' ).getCurrentPostId(), [] );
		const isSaving = useSelect( ( selectStore ) => selectStore( 'core/editor' ).isSavingPost(), [] );
		const { editPost } = useDispatch( 'core/editor' );

		const [ busy, setBusy ] = useState( false );
		const [ message, setMessage ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const [ reviews, setReviews ] = useState( Array.isArray( config.reviews ) ? config.reviews : [] );
		const [ decisions, setDecisions ] = useState( {} );
		const [ stats, setStats ] = useState( null );
		const [ hints, setHints ] = useState( [] );
		const [ includeSemantic, setIncludeSemantic ] = useState(
			settings.semanticEnabled !== false
		);
		const liveTimer = useRef( null );
		const lastHintText = useRef( '' );

		useEffect( () => {
			const initial = {};
			reviews.forEach( ( item ) => {
				initial[ item.id ] = {
					id: item.id,
					action: 'pending',
					chosen: item.suggestions && item.suggestions[ 0 ] ? item.suggestions[ 0 ] : item.original,
					apply_similar: false,
					ignore_pattern: false,
				};
			} );
			setDecisions( initial );
		}, [ reviews ] );

		useEffect( () => {
			if ( ! settings.liveAssistEnabled ) {
				return undefined;
			}

			const delay = settings.liveAssistDelay || 1800;
			const unsubscribe = subscribe( () => {
				if ( liveTimer.current ) {
					clearTimeout( liveTimer.current );
				}
				liveTimer.current = setTimeout( () => {
					const text = plainFromEditor();
					if ( ! text || text === lastHintText.current ) {
						return;
					}
					lastHintText.current = text;
					apiFetch( {
						path: '/wpac/v1/live-hint',
						method: 'POST',
						data: {
							text: text,
							language: settings.language || 'de-DE',
						},
					} )
						.then( ( response ) => {
							if ( response && response.enabled === false ) {
								setHints( [] );
								return;
							}
							setHints( Array.isArray( response.hints ) ? response.hints : [] );
						} )
						.catch( () => {
							/* ignore live errors */
						} );
				}, delay );
			} );

			return () => {
				unsubscribe();
				if ( liveTimer.current ) {
					clearTimeout( liveTimer.current );
				}
			};
		}, [] );

		function updateEditorContent( title, content ) {
			const blocks = wp.blocks.parse( content );
			editPost( { title: title, content: content } );
			if ( blocks && blocks.length ) {
				dispatch( 'core/block-editor' ).resetBlocks( blocks );
			}
		}

		function runCorrection() {
			if ( ! postId ) {
				setError( i18n.saveFirst );
				return;
			}

			setBusy( true );
			setError( '' );
			setMessage( '' );

			const title = select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '';
			const content = select( 'core/editor' ).getEditedPostContent() || '';

			apiFetch( {
				path: '/wpac/v1/correct/' + postId,
				method: 'POST',
				data: {
					title: title,
					content: content,
					persist: true,
					include_semantic: includeSemantic,
				},
			} )
				.then( ( response ) => {
					setStats( {
						auto: response.auto_applied || 0,
						spelling: response.spelling_auto_applied || 0,
						semantic: response.semantic_auto_applied || 0,
						review: response.review_count || 0,
					} );
					setReviews( Array.isArray( response.reviews ) ? response.reviews : [] );
					if ( response.semantic_error ) {
						setError( response.semantic_error );
					}
					if ( response.changed ) {
						updateEditorContent( response.title, response.content );
						setMessage( i18n.reloadHint );
					} else if ( ! response.review_count ) {
						setMessage( i18n.noIssues );
					}
				} )
				.catch( ( err ) => {
					setError( ( err && err.message ) || i18n.error );
				} )
				.finally( () => setBusy( false ) );
		}

		function applyReviews() {
			if ( ! postId ) {
				return;
			}
			setBusy( true );
			setError( '' );

			const payload = Object.keys( decisions ).map( ( id ) => decisions[ id ] );

			apiFetch( {
				path: '/wpac/v1/reviews/' + postId,
				method: 'POST',
				data: { decisions: payload },
			} )
				.then( ( response ) => {
					setReviews( Array.isArray( response.reviews ) ? response.reviews : [] );
					if ( response.title || response.content ) {
						updateEditorContent( response.title, response.content );
					}
					setMessage( i18n.done + ': ' + ( response.applied || 0 ) );
					setStats( null );
				} )
				.catch( ( err ) => {
					setError( ( err && err.message ) || i18n.error );
				} )
				.finally( () => setBusy( false ) );
		}

		function readReviews() {
			const parts = reviews.map( ( item, index ) => {
				const suggestion =
					( decisions[ item.id ] && decisions[ item.id ].chosen ) ||
					( item.suggestions && item.suggestions[ 0 ] ) ||
					'';
				return (
					( index + 1 ) +
					'. ' +
					( item.message || '' ) +
					'. Original: ' +
					( item.original || '' ) +
					'. Vorschlag: ' +
					suggestion
				);
			} );
			speak( parts.join( '. ' ), settings.language );
		}

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'wpac-correction-panel',
				title: i18n.title,
				className: 'wpac-panel',
			},
			el(
				Fragment,
				null,
				el( CheckboxControl, {
					label: i18n.includeSemantic,
					checked: includeSemantic,
					onChange: setIncludeSemantic,
				} ),
				el(
					Button,
					{
						variant: 'primary',
						onClick: runCorrection,
						disabled: busy || isSaving,
					},
					busy ? i18n.correcting : i18n.correct
				),
				busy ? el( Spinner ) : null,
				settings.readAloudEnabled
					? el(
							'div',
							{ className: 'wpac-read-aloud' },
							el(
								Button,
								{
									variant: 'secondary',
									isSmall: true,
									onClick: () => speak( plainFromEditor(), settings.language ),
								},
								i18n.readAloud
							),
							reviews.length
								? el(
										Button,
										{
											variant: 'secondary',
											isSmall: true,
											onClick: readReviews,
										},
										i18n.readReviews
								  )
								: null,
							el(
								Button,
								{
									variant: 'tertiary',
									isSmall: true,
									onClick: stopSpeak,
								},
								i18n.stopReading
							)
					  )
					: null,
				stats
					? el(
							'p',
							{ className: 'wpac-stats' },
							i18n.autoApplied +
								': ' +
								stats.auto +
								' (' +
								i18n.typeSpelling +
								' ' +
								stats.spelling +
								', ' +
								i18n.typeSemantic +
								' ' +
								stats.semantic +
								') · ' +
								i18n.reviewNeeded +
								': ' +
								stats.review
					  )
					: null,
				message ? el( Notice, { status: 'success', isDismissible: false }, message ) : null,
				error ? el( Notice, { status: 'error', isDismissible: false }, error ) : null,
				settings.liveAssistEnabled && hints.length
					? el(
							'div',
							{ className: 'wpac-live-hints' },
							el( 'h3', null, i18n.liveHints ),
							hints.map( ( hint, index ) =>
								el(
									'p',
									{ key: 'hint-' + index, className: 'wpac-live-hint' },
									hint.message || hint.original
								)
							)
					  )
					: null,
				reviews.length
					? el(
							'div',
							{ className: 'wpac-reviews' },
							el( 'h3', null, i18n.reviewNeeded + ' (' + reviews.length + ')' ),
							reviews.map( ( item ) =>
								el( ReviewItem, {
									key: item.id,
									item: item,
									decision: decisions[ item.id ] || {
										id: item.id,
										action: 'pending',
										chosen: item.suggestions && item.suggestions[ 0 ],
										apply_similar: false,
										ignore_pattern: false,
									},
									onChange: ( next ) =>
										setDecisions( ( prev ) => ( {
											...prev,
											[ item.id ]: next,
										} ) ),
								} )
							),
							el(
								Button,
								{
									variant: 'secondary',
									onClick: applyReviews,
									disabled: busy,
									className: 'wpac-apply-reviews',
								},
								i18n.applySelected
							)
					  )
					: null
			)
		);
	}

	registerPlugin( 'wp-auto-correction', {
		render: Panel,
		icon: 'editor-spellcheck',
	} );
} )( window.wp );
