jQuery( document ).ready( function( $ ) {
	const i18n = wsAltTextGenerator.i18n || {};

	function speakMessage( message, politeness ) {
		if ( window.wp && wp.a11y && typeof wp.a11y.speak === 'function' ) {
			wp.a11y.speak( message, politeness || 'assertive' );
			return;
		}
		// Fallback only. wp-a11y is a declared script dependency.
		// eslint-disable-next-line no-alert
		window.alert( message );
	}

	function getAjaxErrorPayload( data ) {
		if ( ! data ) {
			return { code: '', message: '' };
		}
		if ( typeof data === 'object' ) {
			return {
				code: data.code || '',
				message: data.message || '',
			};
		}
		return { code: '', message: String( data ) };
	}

	function formatGenerateErrorMessage( payload ) {
		if ( payload.code === 'insufficient_credits' ) {
			return i18n.insufficientCredits || 'Not enough credits available to generate alt text. Please add credits or try again later.';
		}
		if ( payload.code === 'invalid_api_key' ) {
			return i18n.invalidApiKey || 'Invalid API key. Please check your API key and try again.';
		}
		if ( payload.message ) {
			return ( i18n.errorPrefix || 'Error: ' ) + payload.message;
		}
		return i18n.generateError || 'Failed to generate alt text. Please try again.';
	}

	const bulkProgressLabel = i18n.bulkProgressLabel || 'Bulk alt text generation progress';
	// Build the panel with text and attribute setters, so translated strings never become markup.
	const $bulkPanel = $( '<div class="ws-bulk-progress-container" role="region"></div>' ).attr( 'aria-label', bulkProgressLabel );
	const $bulkStatus = $( '<div class="ws-bulk-progress-status"></div>' );
	$bulkStatus.append( $( '<span class="ws-bulk-progress-text" role="status" aria-live="polite" aria-atomic="true"></span>' ) );
	$bulkStatus.append( $( '<button type="button" class="ws-bulk-stop-button"></button>' ).text( i18n.stop || 'Stop Processing' ) );
	$bulkPanel.append( $bulkStatus );
	$bulkPanel.append(
		$( '<div class="ws-bulk-progress-bar"></div>' ).append(
			$( '<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>' ).attr( 'aria-label', bulkProgressLabel ),
		),
	);
	$( 'body' ).append( $bulkPanel );

	let stopProcessing = false;
	const progressContainer = $( '.ws-bulk-progress-container' );
	const progressBar = progressContainer.find( '.progress' );
	const progressText = progressContainer.find( '.ws-bulk-progress-text' );
	const stopButton = progressContainer.find( '.ws-bulk-stop-button' );

	function isGenerateBulkAction( action ) {
		return action === 'generate_alt_text';
	}

	function getSelectedBulkAction( $trigger ) {
		const $select = $trigger.prev( 'select' );
		if ( $select.length ) {
			return $select.val();
		}
		const $form = $trigger.closest( 'form' );
		let $actionSelect = $form.find( 'select[name="action"], select[name="action2"]' ).filter( function() {
			return $( this ).attr( 'name' ) === 'action' || $( this ).closest( '.tablenav' ).find( $trigger ).length;
		} ).first();
		if ( ! $actionSelect.length ) {
			$actionSelect = $form.find( '#bulk-action-selector-top, #bulk-action-selector-bottom' ).first();
		}
		return $actionSelect.val();
	}

	function getSelectedImageIds() {
		return $( 'input[name="media[]"]:checked' ).map( function() {
			return $( this ).val();
		} ).get();
	}

	function handleBulkActionEvent( e, $trigger ) {
		const selectedAction = getSelectedBulkAction( $trigger );
		if ( ! isGenerateBulkAction( selectedAction ) ) {
			return false;
		}

		e.preventDefault();
		sessionStorage.setItem( 'wsimgaltgen_bulk_js_active', '1' );

		const selectedImages = getSelectedImageIds();
		if ( selectedImages.length === 0 ) {
			speakMessage( i18n.selectOneImage || 'Please select at least one image.' );
			sessionStorage.removeItem( 'wsimgaltgen_bulk_js_active' );
			return true;
		}

		processBulkImages( selectedImages );
		return true;
	}

	$( document ).on( 'click', '#doaction, #doaction2', function( e ) {
		handleBulkActionEvent( e, $( this ) );
	} );

	$( document ).on( 'submit', 'form#posts-filter', function( e ) {
		const $form = $( this );
		const action = $form.find( '#bulk-action-selector-top' ).val() || $form.find( 'select[name="action"]' ).val();
		if ( ! isGenerateBulkAction( action ) ) {
			return;
		}
		e.preventDefault();
		sessionStorage.setItem( 'wsimgaltgen_bulk_js_active', '1' );
		const selectedImages = getSelectedImageIds();
		if ( selectedImages.length === 0 ) {
			speakMessage( i18n.selectOneImage || 'Please select at least one image.' );
			sessionStorage.removeItem( 'wsimgaltgen_bulk_js_active' );
			return;
		}
		processBulkImages( selectedImages );
	} );

	if ( wsAltTextGenerator.isUploadPage ) {
		wsAltTextGenerator.bulkJsReady = true;
	}

	if ( wsAltTextGenerator.bulkResume && wsAltTextGenerator.bulkQueue && wsAltTextGenerator.bulkQueue.length ) {
		processBulkImages( wsAltTextGenerator.bulkQueue.map( String ) );
	}

	stopButton.on( 'click', function() {
		stopProcessing = true;
		progressText.text( i18n.stopped || 'Processing stopped' );
		$( this ).prop( 'disabled', true );
	} );

	async function processBulkImages( images ) {
		stopProcessing = false;
		const total = images.length;
		let completed = 0;
		let succeeded = 0;
		let failed = 0;
		let lastError = '';
		let stoppedForCredits = false;

		let maxConcurrent = 2;
		if ( total > 25 ) {
			maxConcurrent = 10;
		} else if ( total > 10 ) {
			maxConcurrent = 5;
		}

		progressContainer.show();
		progressBar.css( 'width', '0%' ).attr( 'aria-valuenow', 0 );
		stopButton.prop( 'disabled', false );
		progressText.text( i18n.bulkGenerating || 'Generating images... please wait' );

		let nextIndex = 0;

		function updateProgressUI() {
			const progress = total ? ( completed / total ) * 100 : 0;
			const progressRounded = Math.round( progress );
			progressBar.css( 'width', progress + '%' ).attr( 'aria-valuenow', progressRounded );
			progressText.text(
				( i18n.completed || 'Completed: ' ) + completed + ' / ' + total +
                ' (' + ( i18n.remaining || 'Remaining: ' ) + ( total - completed ) + ')',
			);
		}

		function recordBulkFailure( payload ) {
			failed++;
			lastError = formatGenerateErrorMessage( payload );
			if ( payload.code === 'insufficient_credits' ) {
				stoppedForCredits = true;
				stopProcessing = true;
			}
		}

		async function runNext() {
			if ( stopProcessing ) {
				return;
			}
			const current = nextIndex++;
			if ( current >= images.length ) {
				return;
			}
			const attachmentId = images[ current ];
			try {
				const response = await $.ajax( {
					url: wsAltTextGenerator.ajaxurl,
					type: 'POST',
					data: {
						action: 'wsimgaltgen_generate_bulk_alt_text',
						attachment_id: attachmentId,
						nonce: wsAltTextGenerator.nonce,
					},
					timeout: wsAltTextGenerator.timeout || 30000,
				} );
				if ( response && response.success ) {
					succeeded++;
				} else {
					recordBulkFailure( getAjaxErrorPayload( response ? response.data : null ) );
				}
			} catch ( error ) {
				const payload = ( error.responseJSON && error.responseJSON.data )
					? getAjaxErrorPayload( error.responseJSON.data )
					: { code: '', message: i18n.generateError || '' };
				recordBulkFailure( payload );
			} finally {
				completed++;
				updateProgressUI();
				if ( ! stopProcessing ) {
					await runNext();
				}
			}
		}

		const poolSize = Math.min( maxConcurrent, images.length );
		const starters = [];
		for ( let s = 0; s < poolSize; s++ ) {
			starters.push( runNext() );
		}
		await Promise.all( starters );

		sessionStorage.removeItem( 'wsimgaltgen_bulk_js_active' );

		if ( stopProcessing && ! stoppedForCredits && completed < total ) {
			progressText.text( i18n.stopped || 'Processing stopped' );
			speakMessage( i18n.stopped || 'Processing stopped', 'polite' );
		} else if ( stoppedForCredits ) {
			const creditsMessage = i18n.bulkStoppedCredits || i18n.insufficientCredits || lastError;
			progressText.text( creditsMessage );
			speakMessage( creditsMessage, 'assertive' );
		} else if ( failed === 0 && succeeded > 0 ) {
			progressText.text( i18n.finished || 'All images processed successfully!' );
			speakMessage( i18n.finished || 'All images processed successfully!', 'polite' );
		} else if ( succeeded > 0 && failed > 0 ) {
			const partialMessage = ( i18n.bulkPartialSuccess || '%1$s of %2$s images succeeded; %3$s failed.' )
				.replace( '%1$s', String( succeeded ) )
				.replace( '%2$s', String( total ) )
				.replace( '%3$s', String( failed ) );
			progressText.text( partialMessage + ( lastError ? ' ' + lastError : '' ) );
			speakMessage( partialMessage, 'assertive' );
		} else if ( failed > 0 ) {
			progressText.text( lastError || i18n.generateError || 'Failed to generate alt text.' );
			speakMessage( lastError || i18n.generateError || 'Failed to generate alt text.', 'assertive' );
		} else {
			progressText.text( i18n.finished || 'All images processed successfully!' );
			speakMessage( i18n.finished || 'All images processed successfully!', 'polite' );
		}

		setTimeout( function() {
			progressContainer.fadeOut();
			if ( succeeded > 0 ) {
				window.location.reload();
			}
		}, 3000 );
	}

	$( document ).on( 'click', '.ws-generate-alt-text', function( e ) {
		e.preventDefault();

		const button = $( this );
		const container = button.closest( '.ws-alt-text-container' );
		const statusMessage = container.find( '.ws-status-message' );
		const keywordsInfo = container.find( '.ws-keywords-info' );
		const attachmentId = button.data( 'attachment-id' );

		button.addClass( 'loading' ).attr( 'aria-busy', 'true' );
		button.find( '.button-text' ).text( i18n.generatingButton || 'Generating...' );
		statusMessage.removeClass( 'error success is-hidden' ).addClass( 'loading' )
			.text( i18n.generatingSingle || 'Please do not close this page while generating...' )
			.show()
			.attr( 'aria-hidden', 'false' );

		$.ajax( {
			url: wsAltTextGenerator.ajaxurl,
			type: 'POST',
			data: {
				action: 'wsimgaltgen_generate_alt_text',
				attachment_id: attachmentId,
				nonce: wsAltTextGenerator.nonce,
			},
			timeout: wsAltTextGenerator.timeout || 30000,
			success( response ) {
				if ( response.success ) {
					const fields = {
						'input[name="post_title"]': response.data.title,
						'input[name="image_alt"]': response.data.alt_text,
						'textarea[name="excerpt"]': response.data.alt_text,
						'textarea[name="content"]': response.data.description,
					};

					Object.entries( fields ).forEach( function( entry ) {
						const selector = entry[ 0 ];
						const value = entry[ 1 ];
						const field = $( selector );
						if ( field.length && typeof value !== 'undefined' ) {
							field.val( value );
							field.trigger( 'change' );
						}
					} );

					statusMessage.removeClass( 'loading error' ).addClass( 'success' )
						.html( i18n.generateSuccess || 'Successfully generated and updated alt text and title!<br>PLEASE RELOAD THE PAGE' );

					if ( response.data.keywords_used ) {
						const keywordsText = response.data.keywords_used;
						const noKeywordsLabel = i18n.keywordsMissingLabel || 'No keywords found';
						const hasKeywords = keywordsText !== noKeywordsLabel && keywordsText !== 'No keywords found';

						keywordsInfo.removeClass( 'has-keywords no-keywords' )
							.addClass( hasKeywords ? 'has-keywords' : 'no-keywords' );

						keywordsInfo.find( '.ws-keywords-text' ).text( keywordsText );

						if ( hasKeywords ) {
							statusMessage.append(
								'<br><small><span aria-hidden="true">' + ( i18n.keywordsUsed || '' ) + '</span>' +
                                '<span class="screen-reader-text">' + ( i18n.keywordsUsedSr || i18n.keywordsUsed || '' ) + '</span></small>',
							);
						} else {
							statusMessage.append(
								'<br><small><span aria-hidden="true">' + ( i18n.keywordsNotFound || '' ) + '</span>' +
                                '<span class="screen-reader-text">' + ( i18n.keywordsNotFoundSr || i18n.keywordsNotFound || '' ) + '</span></small>',
							);
						}
					}

					speakMessage( i18n.generateSuccess ? i18n.generateSuccess.replace( /<[^>]+>/g, '' ) : 'Successfully generated.', 'polite' );
				} else {
					const errorText = formatGenerateErrorMessage( getAjaxErrorPayload( response.data ) );
					statusMessage.removeClass( 'loading success' ).addClass( 'error' ).text( errorText );
					speakMessage( errorText, 'assertive' );
				}
			},
			error( xhr ) {
				const payload = ( xhr.responseJSON && xhr.responseJSON.data )
					? getAjaxErrorPayload( xhr.responseJSON.data )
					: { code: '', message: '' };
				const errorText = formatGenerateErrorMessage( payload );
				statusMessage.removeClass( 'loading success' ).addClass( 'error' ).text( errorText );
				speakMessage( errorText, 'assertive' );
			},
			complete() {
				button.removeClass( 'loading' ).attr( 'aria-busy', 'false' );
				button.find( '.button-text' ).text( i18n.generateButton || 'Generate Alt Text' );
			},
		} );
	} );

	function setApiKeyActionVisibility( $button, visible ) {
		if ( visible ) {
			$button.removeClass( 'ws-is-hidden' ).addClass( 'ws-is-visible' );
		} else {
			$button.removeClass( 'ws-is-visible' ).addClass( 'ws-is-hidden' );
		}
	}

	const apiKeyInput = $( '#wsimgaltgen_api_key' );
	if ( apiKeyInput.length ) {
		const saveButton = $( '.ws-save-api-key-button' );
		const deactivateButton = $( '.ws-deactivate-api-key' );
		const hasSavedApiKey = Boolean( wsAltTextGenerator.hasSavedApiKey );
		const originalApiKey = apiKeyInput.val();
		const saveApiKeyLabel = i18n.saveApiKey || 'Save API key';
		const savingApiKeyLabel = i18n.savingApiKey || 'Saving API key...';

		if ( ! hasSavedApiKey ) {
			function toggleSaveButton() {
				const currentValue = apiKeyInput.val().trim();
				const hasChanged = currentValue !== originalApiKey.trim();
				setApiKeyActionVisibility( saveButton, Boolean( currentValue && hasChanged ) );
			}

			toggleSaveButton();
			apiKeyInput.on( 'input', toggleSaveButton );
		} else {
			setApiKeyActionVisibility( saveButton, false );
			setApiKeyActionVisibility( deactivateButton, true );
		}

		saveButton.on( 'click', function( e ) {
			e.preventDefault();

			const $button = $( this );

			$button.text( savingApiKeyLabel ).prop( 'disabled', true );

			const form = $button.closest( 'form' );
			const submitButton = form.find( 'button[type="submit"], input[type="submit"]' );

			if ( submitButton.length ) {
				submitButton.first().trigger( 'click' );
			} else {
				form.get( 0 ).submit();
			}

			setTimeout( function() {
				$button.text( saveApiKeyLabel ).prop( 'disabled', false );
			}, 5000 );
		} );
	}

	if ( wsAltTextGenerator.isSettingsPage && $( '.ws-credits-info' ).length ) {
		const creditsPollInterval = wsAltTextGenerator.creditsPollInterval || 20000;

		function updateCreditsDisplay( credits ) {
			const $count = $( '.ws-credits-count' );
			if ( ! $count.length ) {
				return;
			}
			if ( credits === null || typeof credits === 'undefined' ) {
				$count.text( wsAltTextGenerator.creditsUnavailable || '—' );
				return;
			}
			$count.text( String( credits ) );
		}

		// The server caches the value for 60 s and shares it between tabs and users.
		// See WSIMGALTGEN_API::get_credits(). A hidden tab does not poll.
		function pollCredits() {
			$.ajax( {
				url: wsAltTextGenerator.ajaxurl,
				type: 'POST',
				data: {
					action: 'wsimgaltgen_refresh_credits',
					nonce: wsAltTextGenerator.nonce,
				},
				timeout: wsAltTextGenerator.timeout || 30000,
			} ).done( function( response ) {
				if ( response && response.success ) {
					updateCreditsDisplay( response.data.credits );
				}
			} );
		}

		setInterval( function() {
			if ( ! document.hidden ) {
				pollCredits();
			}
		}, creditsPollInterval );

		document.addEventListener( 'visibilitychange', function() {
			if ( ! document.hidden ) {
				pollCredits();
			}
		} );
	}

	$( '.ws-deactivate-api-key' ).on( 'click', function( e ) {
		e.preventDefault();

		// A native confirm dialog is keyboard and screen reader accessible.
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( i18n.confirmDeactivate || 'Are you sure you want to deactivate this API key?' ) ) {
			return;
		}

		const $button = $( this );
		const originalText = $button.text();
		const deactivatingLabel = i18n.deactivating || 'Deactivating...';

		$button.text( deactivatingLabel ).prop( 'disabled', true );

		$.ajax( {
			url: wsAltTextGenerator.ajaxurl,
			type: 'POST',
			data: {
				action: 'wsimgaltgen_deactivate_api_key',
				nonce: wsAltTextGenerator.nonce,
			},
			timeout: wsAltTextGenerator.timeout || 30000,
			success( response ) {
				if ( response.success ) {
					window.location.reload();
				} else {
					speakMessage( i18n.deactivateError || 'Error deactivating API key', 'assertive' );
					$button.text( originalText ).prop( 'disabled', false );
				}
			},
			error() {
				speakMessage( i18n.deactivateError || 'Error deactivating API key', 'assertive' );
				$button.text( originalText ).prop( 'disabled', false );
			},
		} );
	} );
} );
