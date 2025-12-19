jQuery(document).ready(function($) {
    'use strict';
    
    var ImResizerAdmin = {
        isProcessing: false,
        isStopped: false,
        scanResults: null,
        processedCount: 0,
        failedCount: 0,
        currentOffset: 0,
        batchDelay: 2000,
        requestInProgress: false,
        requestQueue: [],
        
        init: function() {
            this.bindEvents();
            this.loadSettings();
        },
        
        loadSettings: function() {
            // Get batch delay from hidden field or use default
            var delayField = $('#batch_delay');
            if (delayField.length && delayField.val()) {
                this.batchDelay = parseInt(delayField.val());
            }
        },
        
        bindEvents: function() {
            $('#im-resizer-scan').on('click', this.handleScan.bind(this));
            $('#im-resizer-process').on('click', this.handleProcess.bind(this));
            $('#im-resizer-stop').on('click', this.handleStop.bind(this));
            $('#im-resizer-clear-locks').on('click', this.handleClearLocks.bind(this));
            
            // Update delay when settings change
            $('#batch_delay').on('change', function() {
                this.batchDelay = parseInt($(this).val());
            }.bind(this));
        },
        
        handleScan: function(e) {
            e.preventDefault();
            
            if (this.isProcessing || this.requestInProgress) {
                return;
            }
            
            this.resetUI();
            this.addLog('Starting scan...', 'info');
            this.setButtonState('scan', true);
            this.requestInProgress = true;
            
            $.ajax({
                url: imResizerAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'im_resizer_scan',
                    nonce: imResizerAjax.nonce
                },
                timeout: 300000, // 5 minute timeout for scan
                success: function(response) {
                    if (response.success) {
                        this.scanResults = response.data.images;
                        this.updateStats({
                            total: response.data.total,
                            oversized: response.data.oversized,
                            total_size: response.data.total_size
                        });
                        
                        this.addLog('Scan completed: ' + response.data.oversized + ' images need resizing out of ' + response.data.total + ' total images', 'success');
                        
                        if (response.data.oversized > 0) {
                            $('#im-resizer-process').prop('disabled', false);
                        }
                        
                        $('#im-resizer-stats').slideDown();
                    } else {
                        this.addLog('Scan failed: ' + response.data, 'error');
                    }
                }.bind(this),
                error: function(xhr, status, error) {
                    this.addLog('Scan error: ' + error, 'error');
                }.bind(this),
                complete: function() {
                    this.setButtonState('scan', false);
                    this.requestInProgress = false;
                }.bind(this)
            });
        },
        
        handleProcess: function(e) {
            e.preventDefault();
            
            if (this.isProcessing || this.requestInProgress) {
                return;
            }
            
            if (!this.scanResults) {
                alert('Please scan images first');
                return;
            }
            
            if (!confirm('This will permanently resize all oversized images. Continue?')) {
                return;
            }
            
            // Reload settings before processing
            this.loadSettings();
            
            this.isProcessing = true;
            this.isStopped = false;
            this.processedCount = 0;
            this.failedCount = 0;
            this.currentOffset = 0;
            
            this.setButtonState('process', true);
            $('#im-resizer-process').prop('disabled', true);
            $('#im-resizer-stop').prop('disabled', false);
            $('#im-resizer-progress').slideDown();
            
            this.addLog('Starting batch processing with ' + (this.batchDelay / 1000) + ' second delay between batches...', 'info');
            
            // Start processing with initial delay
            this.processBatch();
        },
        
        processBatch: function() {
            if (this.isStopped) {
                this.addLog('Processing stopped by user', 'warning');
                this.finishProcessing();
                return;
            }
            
            // Check if a request is already in progress
            if (this.requestInProgress) {
                this.addLog('Waiting for current batch to complete...', 'info');
                setTimeout(function() {
                    this.processBatch();
                }.bind(this), 500);
                return;
            }
            
            this.requestInProgress = true;
            
            $.ajax({
                url: imResizerAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'im_resizer_get_batch',
                    nonce: imResizerAjax.nonce,
                    offset: this.currentOffset
                },
                timeout: 60000, // 1 minute timeout
                success: function(response) {
                    if (response.success) {
                        var batch = response.data.batch;
                        var hasMore = response.data.has_more;
                        var total = response.data.total;
                        
                        if (batch.length > 0) {
                            this.processImages(batch, hasMore, total);
                        } else {
                            this.addLog('No more images to process', 'info');
                            this.requestInProgress = false;
                            this.finishProcessing();
                        }
                    } else {
                        this.addLog('Error getting batch: ' + response.data, 'error');
                        this.requestInProgress = false;
                        this.finishProcessing();
                    }
                }.bind(this),
                error: function(xhr, status, error) {
                    this.addLog('Batch error: ' + error, 'error');
                    this.requestInProgress = false;
                    this.finishProcessing();
                }.bind(this)
            });
        },
        
        processImages: function(images, hasMore, total) {
            $.ajax({
                url: imResizerAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'im_resizer_process',
                    nonce: imResizerAjax.nonce,
                    images: JSON.stringify(images)
                },
                timeout: 120000, // 2 minute timeout for processing
                success: function(response) {
                    if (response.success) {
                        var results = response.data;
                        
                        results.forEach(function(result) {
                            if (result.success) {
                                this.processedCount++;
                                this.addLog(
                                    '<strong>' + result.filename + '</strong><br>' +
                                    'Original: ' + result.original_dimensions + ' (' + result.original_size + ')<br>' +
                                    'Resized: ' + result.new_dimensions + ' (' + result.new_size + ')',
                                    'success'
                                );
                            } else {
                                this.failedCount++;
                                this.addLog(
                                    '<strong>' + result.filename + '</strong> - Failed: ' + result.message,
                                    'error'
                                );
                            }
                        }.bind(this));
                        
                        this.currentOffset += images.length;
                        
                        // Update progress
                        var progress = Math.round((this.currentOffset / total) * 100);
                        this.updateProgress(progress);
                        
                        // Update counters
                        $('#processed-count').text(this.processedCount);
                        $('#failed-count').text(this.failedCount);
                        
                        // Release the request lock
                        this.requestInProgress = false;
                        
                        // Continue with next batch if there are more
                        if (hasMore && !this.isStopped) {
                            // Add delay between batches to prevent PHP-FPM overload
                            this.addLog('Waiting ' + (this.batchDelay / 1000) + ' seconds before next batch...', 'info');
                            setTimeout(function() {
                                this.processBatch();
                            }.bind(this), this.batchDelay);
                        } else {
                            this.finishProcessing();
                        }
                    } else {
                        this.addLog('Processing error: ' + response.data, 'error');
                        this.requestInProgress = false;
                        
                        // If it's a lock error, don't continue processing
                        if (response.data && response.data.indexOf('Another batch') !== -1) {
                            this.addLog('Processing locked. Click "Clear Locks" button if this persists.', 'warning');
                            this.finishProcessing();
                        } else if (hasMore && !this.isStopped) {
                            // For other errors, try to continue
                            this.addLog('Retrying in ' + (this.batchDelay / 1000) + ' seconds...', 'warning');
                            setTimeout(function() {
                                this.processBatch();
                            }.bind(this), this.batchDelay);
                        } else {
                            this.finishProcessing();
                        }
                    }
                }.bind(this),
                error: function(xhr, status, error) {
                    this.addLog('AJAX error: ' + error + ' (Status: ' + xhr.status + ')', 'error');
                    this.requestInProgress = false;
                    
                    // Check if it's a server error (500, 502, 503, 504)
                    if (xhr.status >= 500) {
                        this.addLog('Server error detected. Stopping to prevent further issues.', 'error');
                        this.addLog('Click "Clear Locks" button before retrying.', 'warning');
                        this.finishProcessing();
                    } else if (hasMore && !this.isStopped) {
                        // For timeout or other errors, try to continue
                        this.addLog('Retrying in ' + (this.batchDelay / 1000) + ' seconds...', 'warning');
                        setTimeout(function() {
                            this.processBatch();
                        }.bind(this), this.batchDelay);
                    } else {
                        this.finishProcessing();
                    }
                }.bind(this)
            });
        },
        
        handleClearLocks: function(e) {
            e.preventDefault();
            
            if (!confirm('Clear all processing locks? Use this if processing appears stuck.')) {
                return;
            }
            
            var $btn = $('#im-resizer-clear-locks');
            $btn.prop('disabled', true);
            
            $.ajax({
                url: imResizerAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'im_resizer_clear_locks',
                    nonce: imResizerAjax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        this.addLog('All locks cleared successfully', 'success');
                        alert('Locks cleared! You can now start processing again.');
                    } else {
                        this.addLog('Failed to clear locks: ' + response.data, 'error');
                    }
                }.bind(this),
                error: function(xhr, status, error) {
                    this.addLog('Error clearing locks: ' + error, 'error');
                }.bind(this),
                complete: function() {
                    $btn.prop('disabled', false);
                }.bind(this)
            });
        },
        
        handleStop: function(e) {
            e.preventDefault();
            
            if (!this.isProcessing) {
                return;
            }
            
            this.isStopped = true;
            this.addLog('Stop requested, finishing current batch...', 'warning');
            $('#im-resizer-stop').prop('disabled', true).text('Stopping...');
        },
        
        finishProcessing: function() {
            this.isProcessing = false;
            this.requestInProgress = false;
            this.setButtonState('process', false);
            $('#im-resizer-stop').prop('disabled', true).text('Stop Processing');
            $('#im-resizer-process').prop('disabled', false);
            
            this.addLog(
                'Processing complete! Processed: ' + this.processedCount + ', Failed: ' + this.failedCount,
                'info'
            );
            
            this.updateProgress(100);
        },
        
        setButtonState: function(button, loading) {
            var $btn = $('#im-resizer-' + button);
            
            if (loading) {
                $btn.prop('disabled', true).addClass('loading');
                $btn.find('.dashicons').addClass('spin');
            } else {
                $btn.prop('disabled', false).removeClass('loading');
                $btn.find('.dashicons').removeClass('spin');
            }
        },
        
        updateStats: function(data) {
            $('#total-images').text(data.total);
            $('#oversized-images').text(data.oversized);
            $('#total-size').text(data.total_size);
            $('#processed-count').text(0);
            $('#failed-count').text(0);
        },
        
        updateProgress: function(percent) {
            $('#progress-fill').css('width', percent + '%');
            $('#progress-text').text(percent + '%');
        },
        
        addLog: function(message, type) {
            var $log = $('#im-resizer-log');
            var $empty = $log.find('.log-empty');
            
            if ($empty.length) {
                $empty.remove();
            }
            
            var timestamp = new Date().toLocaleTimeString();
            var $entry = $('<div class="log-entry log-' + type + '">' +
                '<span class="log-time">[' + timestamp + ']</span> ' +
                '<span class="log-message">' + message + '</span>' +
                '</div>');
            
            $log.prepend($entry);
            
            // Limit log entries to 100
            var $entries = $log.find('.log-entry');
            if ($entries.length > 100) {
                $entries.slice(100).remove();
            }
            
            // Auto-scroll to top
            $log.scrollTop(0);
        },
        
        resetUI: function() {
            $('#im-resizer-log').html('<div class="log-empty">Scanning...</div>');
            $('#im-resizer-stats').hide();
            $('#im-resizer-progress').hide();
            $('#im-resizer-process').prop('disabled', true);
            $('#processed-count').text(0);
            $('#failed-count').text(0);
            this.updateProgress(0);
        }
    };
    
    ImResizerAdmin.init();
});
