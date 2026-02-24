/**
 * TaxoAI - Bulk Analysis JavaScript
 *
 * Handles bulk product selection, batch submission, progress polling,
 * and results display on the bulk analyzer page.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

(function () {
    'use strict';

    var pollInterval = null;
    var POLL_DELAY = 3000; // 3 seconds between polls

    /**
     * Initialize when DOM is ready
     */
    document.addEventListener('DOMContentLoaded', function () {
        initSelectAll();
        initCheckboxes();
        initBulkAnalyzeButton();
        initFilterSelect();
        initPagination();
    });

    /**
     * Initialize "Select All" checkbox
     */
    function initSelectAll() {
        var selectAll = document.getElementById('taxoai-select-all');
        if (!selectAll) {
            return;
        }

        selectAll.addEventListener('change', function () {
            var checkboxes = document.querySelectorAll('.taxoai-product-checkbox');
            checkboxes.forEach(function (cb) {
                cb.checked = selectAll.checked;
            });
            updateSelectedCount();
        });
    }

    /**
     * Initialize individual product checkboxes
     */
    function initCheckboxes() {
        var tbody = document.getElementById('taxoai-products-tbody');
        if (!tbody) {
            return;
        }

        tbody.addEventListener('change', function (e) {
            if (e.target.classList.contains('taxoai-product-checkbox')) {
                updateSelectedCount();

                // Update "Select All" state
                var allCheckboxes = document.querySelectorAll('.taxoai-product-checkbox');
                var allChecked = true;
                allCheckboxes.forEach(function (cb) {
                    if (!cb.checked) {
                        allChecked = false;
                    }
                });
                var selectAll = document.getElementById('taxoai-select-all');
                if (selectAll) {
                    selectAll.checked = allChecked;
                }
            }
        });
    }

    /**
     * Update the selected count display and button state
     */
    function updateSelectedCount() {
        var checked = document.querySelectorAll('.taxoai-product-checkbox:checked');
        var countSpan = document.getElementById('taxoai-selected-count');
        var btn = document.getElementById('taxoai-bulk-analyze-btn');

        if (countSpan) {
            countSpan.textContent = checked.length;
        }

        if (btn) {
            btn.disabled = checked.length === 0;
        }
    }

    /**
     * Initialize the "Analyze Selected" button
     */
    function initBulkAnalyzeButton() {
        var btn = document.getElementById('taxoai-bulk-analyze-btn');
        if (!btn) {
            return;
        }

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            submitBulkAnalysis();
        });
    }

    /**
     * Submit selected products for bulk analysis
     */
    function submitBulkAnalysis() {
        var checked = document.querySelectorAll('.taxoai-product-checkbox:checked');
        if (checked.length === 0) {
            return;
        }

        var productIds = [];
        checked.forEach(function (cb) {
            productIds.push(cb.value);
        });

        var analyzeUrl = document.getElementById('taxoai-analyze-url');
        var tokenInput = document.getElementById('taxoai-token');

        if (!analyzeUrl || !tokenInput) {
            return;
        }

        var url = analyzeUrl.value;
        var token = tokenInput.value;

        // Show progress
        showProgress(true);
        updateProgress(0, 'Submitting batch of ' + productIds.length + ' products...');

        // Disable controls
        var btn = document.getElementById('taxoai-bulk-analyze-btn');
        if (btn) {
            btn.disabled = true;
        }

        var params = new URLSearchParams();
        params.append('ajax', '1');
        params.append('action', 'bulk_submit');
        params.append('product_ids', productIds.join(','));
        params.append('token', token);

        fetch(url + '&' + params.toString(), {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (data.success && data.data && data.data.job_id) {
                    updateProgress(10, 'Batch submitted. Job ID: ' + data.data.job_id);
                    startPolling(data.data.job_id, url, token, productIds.length);
                } else {
                    showProgress(false);
                    alert('Failed to submit batch: ' + (data.error || 'Unknown error'));
                    if (btn) {
                        btn.disabled = false;
                    }
                }
            })
            .catch(function (error) {
                showProgress(false);
                alert('Network error: ' + error.message);
                if (btn) {
                    btn.disabled = false;
                }
            });
    }

    /**
     * Start polling for job completion
     *
     * @param {string} jobId The batch job ID
     * @param {string} url The API URL
     * @param {string} token Security token
     * @param {number} totalProducts Total products in batch
     */
    function startPolling(jobId, url, token, totalProducts) {
        if (pollInterval) {
            clearInterval(pollInterval);
        }

        pollInterval = setInterval(function () {
            pollJobStatus(jobId, url, token, totalProducts);
        }, POLL_DELAY);
    }

    /**
     * Poll job status
     *
     * @param {string} jobId Job ID
     * @param {string} url API URL
     * @param {string} token Security token
     * @param {number} totalProducts Total products
     */
    function pollJobStatus(jobId, url, token, totalProducts) {
        var params = new URLSearchParams();
        params.append('ajax', '1');
        params.append('action', 'poll_job');
        params.append('job_id', jobId);
        params.append('token', token);

        fetch(url + '&' + params.toString(), {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (!data.success) {
                    stopPolling();
                    updateProgress(0, 'Error: ' + (data.error || 'Failed to poll job'));
                    return;
                }

                var jobData = data.data;
                var processed = jobData.processed_products || 0;
                var total = jobData.total_products || totalProducts;
                var percentage = total > 0 ? Math.round((processed / total) * 100) : 0;

                updateProgress(percentage, 'Processing: ' + processed + ' / ' + total + ' products');

                if (jobData.status === 'completed') {
                    stopPolling();
                    updateProgress(100, 'Analysis complete!');

                    // Show summary
                    if (jobData.processing_summary) {
                        showSummary(jobData.processing_summary);
                    }

                    // Re-enable controls
                    var btn = document.getElementById('taxoai-bulk-analyze-btn');
                    if (btn) {
                        btn.disabled = false;
                    }

                    // Reload the page after a short delay to show updated data
                    setTimeout(function () {
                        window.location.reload();
                    }, 5000);
                } else if (jobData.status === 'failed') {
                    stopPolling();
                    updateProgress(percentage, 'Job failed. Some products may not have been processed.');

                    var btn = document.getElementById('taxoai-bulk-analyze-btn');
                    if (btn) {
                        btn.disabled = false;
                    }
                }
            })
            .catch(function (error) {
                console.error('TaxoAI poll error:', error);
                // Don't stop polling on network errors - retry
            });
    }

    /**
     * Stop the polling interval
     */
    function stopPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    /**
     * Show/hide progress section
     *
     * @param {boolean} show Whether to show progress
     */
    function showProgress(show) {
        var progressDiv = document.getElementById('taxoai-bulk-progress');
        if (progressDiv) {
            progressDiv.style.display = show ? 'block' : 'none';
        }
    }

    /**
     * Update progress bar and status text
     *
     * @param {number} percentage Progress percentage (0-100)
     * @param {string} statusText Status message
     */
    function updateProgress(percentage, statusText) {
        var bar = document.getElementById('taxoai-progress-bar');
        var status = document.getElementById('taxoai-progress-status');

        if (bar) {
            bar.style.width = percentage + '%';
            bar.setAttribute('aria-valuenow', percentage);
            bar.textContent = percentage + '%';

            if (percentage >= 100) {
                bar.classList.remove('active');
                bar.classList.add('progress-bar-success');
            }
        }

        if (status) {
            status.textContent = statusText;
        }
    }

    /**
     * Show analysis summary
     *
     * @param {Object} summary Summary data
     */
    function showSummary(summary) {
        var summaryDiv = document.getElementById('taxoai-bulk-summary');
        if (!summaryDiv) {
            return;
        }

        summaryDiv.style.display = 'block';

        var successSpan = document.getElementById('taxoai-summary-success');
        var failedSpan = document.getElementById('taxoai-summary-failed');
        var skippedSpan = document.getElementById('taxoai-summary-skipped');
        var errorsDiv = document.getElementById('taxoai-summary-errors');

        if (successSpan) {
            successSpan.textContent = summary.success || 0;
        }
        if (failedSpan) {
            failedSpan.textContent = summary.failed || 0;
        }
        if (skippedSpan) {
            skippedSpan.textContent = summary.skipped || 0;
        }

        if (errorsDiv && summary.errors && summary.errors.length > 0) {
            var html = '<ul class="text-danger" style="margin-top: 10px;">';
            summary.errors.forEach(function (err) {
                html += '<li>' + escapeHtml(err) + '</li>';
            });
            html += '</ul>';
            errorsDiv.innerHTML = html;
        }
    }

    /**
     * Initialize filter select handler
     */
    function initFilterSelect() {
        var filterSelect = document.getElementById('taxoai-bulk-filter');
        if (!filterSelect) {
            return;
        }

        filterSelect.addEventListener('change', function () {
            var filter = filterSelect.value;
            var url = filterSelect.getAttribute('data-url');
            var currentUrl = window.location.href;

            // Update URL with new filter
            var newUrl = updateQueryParam(currentUrl, 'filter', filter);
            newUrl = updateQueryParam(newUrl, 'page', '1');
            window.location.href = newUrl;
        });
    }

    /**
     * Initialize pagination links
     */
    function initPagination() {
        document.addEventListener('click', function (e) {
            var link = e.target.closest('.taxoai-page-link');
            if (!link) {
                return;
            }

            e.preventDefault();
            var page = link.getAttribute('data-page');
            var currentUrl = window.location.href;
            var newUrl = updateQueryParam(currentUrl, 'page', page);
            window.location.href = newUrl;
        });
    }

    /**
     * Update a query parameter in a URL
     *
     * @param {string} url The URL to modify
     * @param {string} key Parameter key
     * @param {string} value Parameter value
     * @returns {string} Updated URL
     */
    function updateQueryParam(url, key, value) {
        var re = new RegExp('([?&])' + key + '=.*?(&|$)', 'i');
        var separator = url.indexOf('?') !== -1 ? '&' : '?';

        if (url.match(re)) {
            return url.replace(re, '$1' + key + '=' + value + '$2');
        }

        return url + separator + key + '=' + value;
    }

    /**
     * Escape HTML to prevent XSS
     *
     * @param {string} text Raw text
     * @returns {string} Escaped HTML
     */
    function escapeHtml(text) {
        if (!text) {
            return '';
        }
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, function (m) {
            return map[m];
        });
    }

})();
