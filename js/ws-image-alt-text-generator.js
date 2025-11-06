jQuery(document).ready(function($) {
    // Add progress bar HTML to the page
    $('body').append(`
        <div class="ws-bulk-progress-container">
            <div class="ws-bulk-progress-status">
                <span class="ws-bulk-progress-text"></span>
                <button class="ws-bulk-stop-button">${wsAltTextGenerator.i18n.stop}</button>
            </div>
            <div class="ws-bulk-progress-bar">
                <div class="progress"></div>
            </div>
        </div>
    `);

    let stopProcessing = false;
    const progressContainer = $('.ws-bulk-progress-container');
    const progressBar = progressContainer.find('.progress');
    const progressText = progressContainer.find('.ws-bulk-progress-text');
    const stopButton = progressContainer.find('.ws-bulk-stop-button');

    // Handle bulk action selection
    $(document).on('click', '#doaction, #doaction2', function(e) {
        const selectedAction = $(this).prev('select').val();
        if (selectedAction === 'generate_alt_text') {
            e.preventDefault();
            const selectedImages = $('input[name="media[]"]:checked').map(function() {
                return $(this).val();
            }).get();

            if (selectedImages.length === 0) {
                alert(wsAltTextGenerator.i18n.selectOneImage);
                return;
            }

            processBulkImages(selectedImages);
        }
    });

    // Stop button handler
    stopButton.on('click', function() {
        stopProcessing = true;
        progressText.html(wsAltTextGenerator.i18n.stopped);
        $(this).prop('disabled', true);
    });

    async function processBulkImages(images) {
        stopProcessing = false;
        const total = images.length;
        let completed = 0;
        
        // Dynamic parallel processing based on image count
        let maxConcurrent = 2; // Default: 2 images simultaneously
        if (total > 25) {
            maxConcurrent = 10; // More than 25 images: 10 parallel
        } else if (total > 10) {
            maxConcurrent = 5; // More than 10 images: 5 parallel
        }

        // Show progress bar with initial message
        progressContainer.show();
        progressBar.css('width', '0%');
        stopButton.prop('disabled', false);
        progressText.html(wsAltTextGenerator.i18n.bulkGenerating);

        // Steady concurrency pool: keep up to maxConcurrent requests in flight
        let inFlight = 0;
        let nextIndex = 0;

        function updateProgressUI() {
            const progress = (completed / total) * 100;
            progressBar.css('width', progress + '%');
            progressText.html(
                wsAltTextGenerator.i18n.completed + completed + ' / ' + total +
                ' (' + wsAltTextGenerator.i18n.remaining + (total - completed) + ')'
            );
        }

        async function runNext() {
            if (stopProcessing) return;
            const current = nextIndex++;
            if (current >= images.length) return;
            const attachmentId = images[current];
            inFlight++;
            try {
                await $.ajax({
                    url: wsAltTextGenerator.ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'wsimgaltgen_generate_bulk_alt_text',
                        attachment_id: attachmentId,
                        nonce: wsAltTextGenerator.nonce
                    },
                    timeout: wsAltTextGenerator.timeout || 30000
                });
            } catch (error) {
                console.error('Error processing image:', attachmentId, error);
            } finally {
                inFlight--;
                completed++;
                updateProgressUI();
                // Immediately start the next item to maintain steady concurrency
                await runNext();
            }
        }

        // Prime the pool
        const starters = [];
        const poolSize = Math.min(maxConcurrent, images.length);
        for (let s = 0; s < poolSize; s++) {
            starters.push(runNext());
        }
        await Promise.all(starters);

        if (!stopProcessing) {
            progressText.html(wsAltTextGenerator.i18n.finished);
        }

        // Hide progress bar after 3 seconds
        setTimeout(() => {
            progressContainer.fadeOut();
            // Reload the page to show updated values
            window.location.reload();
        }, 3000);
    }

    // Single image processing
    $(document).on('click', '.ws-generate-alt-text', function(e) {
        e.preventDefault();
        
        const button = $(this);
        const container = button.closest('.ws-alt-text-container');
        const statusMessage = container.find('.ws-status-message');
        const keywordsInfo = container.find('.ws-keywords-info');
        const attachmentId = button.data('attachment-id');
        
        // Reset and show loading state
        button.addClass('loading');
        button.find('.button-text').text(wsAltTextGenerator.i18n.generatingButton);
        statusMessage.removeClass('error success').addClass('loading')
            .html(wsAltTextGenerator.i18n.generatingSingle)
            .show();

        $.ajax({
            url: wsAltTextGenerator.ajaxurl,
            type: 'POST',
            data: {
                action: 'wsimgaltgen_generate_alt_text',
                attachment_id: attachmentId,
                nonce: wsAltTextGenerator.nonce
            },
            timeout: wsAltTextGenerator.timeout || 30000,
            success: function(response) {
                if (response.success) {
                    // Update the fields
                    const fields = {
                        'input[name="post_title"]': response.data.title,
                        'input[name="image_alt"]': response.data.alt_text,
                        'textarea[name="excerpt"]': response.data.alt_text,
                        'textarea[name="content"]': response.data.description
                    };

                    Object.entries(fields).forEach(([selector, value]) => {
                        const field = $(selector);
                        if (field.length) {
                            field.val(value);
                            // Trigger change event for any listeners
                            field.trigger('change');
                        }
                    });

                    // Show success message
                    statusMessage.removeClass('loading error').addClass('success')
                        .html(wsAltTextGenerator.i18n.generateSuccess);
                    
                    // Refresh keywords display
                    if (response.data.keywords_used) {
                        const keywordsText = response.data.keywords_used;
                        const hasKeywords = keywordsText !== 'No keywords found';
                        
                        keywordsInfo.removeClass('has-keywords no-keywords')
                            .addClass(hasKeywords ? 'has-keywords' : 'no-keywords');
                        
                        keywordsInfo.find('.ws-keywords-text').text(keywordsText);
                        
                        // Add a small note about keywords being used
                        if (hasKeywords) {
                            statusMessage.append('<br><small>' + wsAltTextGenerator.i18n.keywordsUsed + '</small>');
                        } else {
                            statusMessage.append('<br><small>' + wsAltTextGenerator.i18n.keywordsNotFound + '</small>');
                        }
                    }
                } else {
                    statusMessage.removeClass('loading success').addClass('error')
                        .html(wsAltTextGenerator.i18n.errorPrefix + response.data);
                }
            },
            error: function(xhr, status, error) {
                statusMessage.removeClass('loading success').addClass('error')
                    .html(wsAltTextGenerator.i18n.generateError);
            },
            complete: function() {
                button.removeClass('loading');
                button.find('.button-text').text(wsAltTextGenerator.i18n.generateButton);
            }
        });
    });

    // API Key Save Button Functionality
    const apiKeyInput = $('#wsimgaltgen_api_key');
    if (apiKeyInput.length) {
        const saveButton = $('.ws-save-api-key-button');
        const originalApiKey = apiKeyInput.val();

        // Show/hide save button based on input content
        function toggleSaveButton() {
            const currentValue = apiKeyInput.val().trim();
            const hasChanged = currentValue !== originalApiKey;

            console.log('Toggle save button - Current value:', currentValue, 'Original:', originalApiKey, 'Has changed:', hasChanged);

            if (currentValue && hasChanged) {
                console.log('Showing save button');
                saveButton.show();
            } else {
                console.log('Hiding save button');
                saveButton.hide();
            }
        }

        // Check on page load
        toggleSaveButton();

        // Check on input change
        apiKeyInput.on('input', toggleSaveButton);

        // Handle save button click
        saveButton.on('click', function(e) {
            e.preventDefault();

            const $button = $(this);
            const originalText = $button.text();

            $button.text('Saving Settings...').prop('disabled', true);

            // Submit the form using WordPress's built-in form submission
            const form = $button.closest('form');
            
            // Find the main submit button (WordPress uses button, not input)
            const submitButton = form.find('button[type="submit"], input[type="submit"]');
            console.log('Found submit button:', submitButton.length > 0 ? 'Yes' : 'No');
            
            if (submitButton.length) {
                console.log('Clicking submit button');
                submitButton.click();
            } else {
                console.log('No submit button found, submitting form directly');
                // Fallback: submit the form directly
                form.submit();
            }
            
            // Reset button state after a timeout in case form submission doesn't complete
            setTimeout(function() {
                $button.text(originalText).prop('disabled', false);
            }, 5000);
        });
    }

    // API Key Deactivation
    $('.ws-deactivate-api-key').on('click', function(e) {
        e.preventDefault();
        
        if (!confirm(wsAltTextGenerator.i18n.confirmDeactivate)) {
            return;
        }

        const $button = $(this);
        const originalText = $button.text();
        
        $button.text(wsAltTextGenerator.i18n.deactivating).prop('disabled', true);

        $.ajax({
            url: wsAltTextGenerator.ajaxurl,
            type: 'POST',
            data: {
                action: 'wsimgaltgen_deactivate_api_key',
                nonce: wsAltTextGenerator.nonce
            },
            timeout: wsAltTextGenerator.timeout || 30000,
            success: function(response) {
                if (response.success) {
                    // Reload the page to show updated state
                    window.location.reload();
                } else {
                    alert(wsAltTextGenerator.i18n.deactivateError);
                    $button.text(originalText).prop('disabled', false);
                }
            },
            error: function() {
                alert(wsAltTextGenerator.i18n.deactivateError);
                $button.text(originalText).prop('disabled', false);
            }
        });
    });

});