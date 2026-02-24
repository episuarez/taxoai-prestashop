/**
 * TaxoAI - Product Analysis JavaScript
 *
 * Handles AJAX analysis, result rendering, and taxonomy search on the product edit page.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

(function () {
    'use strict';

    var taxonomySearchTimeout = null;
    var DEBOUNCE_DELAY = 400;

    /**
     * Initialize when DOM is ready
     */
    document.addEventListener('DOMContentLoaded', function () {
        initAnalyzeButton();
        initTaxonomySearch();
    });

    /**
     * Initialize the "Analyze" button click handler
     */
    function initAnalyzeButton() {
        var btn = document.getElementById('taxoai-analyze-btn');
        if (!btn) {
            return;
        }

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            analyzeProduct(btn);
        });
    }

    /**
     * Analyze a product via AJAX
     *
     * @param {HTMLElement} btn The analyze button element
     */
    function analyzeProduct(btn) {
        var productId = btn.getAttribute('data-product-id');
        var langId = btn.getAttribute('data-lang-id');
        var analyzeUrl = btn.getAttribute('data-analyze-url');
        var token = btn.getAttribute('data-token');

        if (!productId || !analyzeUrl) {
            showError('Missing product ID or URL configuration.');
            return;
        }

        // Set loading state
        btn.disabled = true;
        btn.innerHTML = '<i class="icon-spinner icon-spin"></i> Analyzing...';
        showLoading(true);
        hideError();

        var params = new URLSearchParams();
        params.append('ajax', '1');
        params.append('action', 'analyze');
        params.append('id_product', productId);
        params.append('id_lang', langId);
        params.append('force', '1');
        params.append('token', token);

        fetch(analyzeUrl + '&' + params.toString(), {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                showLoading(false);

                if (data.success) {
                    renderResults(data.data);
                    updateUsage(data.usage);
                    btn.innerHTML = '<i class="icon-magic"></i> Re-analyze Product';
                } else {
                    showError(data.error || 'Analysis failed. Please try again.');
                    btn.innerHTML = '<i class="icon-magic"></i> Analyze Product';
                }

                btn.disabled = false;
            })
            .catch(function (error) {
                showLoading(false);
                showError('Network error: ' + error.message);
                btn.disabled = false;
                btn.innerHTML = '<i class="icon-magic"></i> Analyze Product';
            });
    }

    /**
     * Render analysis results in the product tab
     *
     * @param {Object} data Analysis result data
     */
    function renderResults(data) {
        var container = document.getElementById('taxoai-results');
        if (!container) {
            return;
        }

        container.classList.remove('taxoai-no-results');

        var html = '';

        // Classification
        if (data.classification) {
            var confidence = data.classification.confidence || 0;
            var confidenceClass = confidence >= 0.8 ? 'high' : (confidence >= 0.5 ? 'medium' : 'low');

            html += '<div class="taxoai-section">';
            html += '<h4><i class="icon-tags"></i> Google Category</h4>';
            html += '<div class="taxoai-category-result">';
            html += '<span class="taxoai-category-path">' + escapeHtml(data.classification.google_category || '') + '</span>';
            if (data.classification.google_category_id) {
                html += '<span class="taxoai-category-id">(ID: ' + data.classification.google_category_id + ')</span>';
            }
            html += '<span class="taxoai-confidence-badge taxoai-confidence-' + confidenceClass + '">';
            html += Math.round(confidence * 100) + '% confidence</span>';
            html += '</div></div>';
        }

        // SEO Preview
        if (data.seo) {
            html += '<div class="taxoai-section">';
            html += '<h4><i class="icon-search"></i> SEO Preview</h4>';
            html += '<div class="taxoai-seo-preview">';
            html += '<div class="taxoai-seo-title">' + escapeHtml(data.seo.optimized_title || data.seo.meta_title || '') + '</div>';
            html += '<div class="taxoai-seo-url">example.com/product/' + escapeHtml((data.seo.optimized_title || '').toLowerCase().replace(/\s+/g, '-')) + '</div>';
            html += '<div class="taxoai-seo-description">' + escapeHtml(data.seo.meta_description || '') + '</div>';
            html += '</div></div>';
        }

        // Keywords
        if (data.seo && data.seo.keywords && data.seo.keywords.length > 0) {
            html += '<div class="taxoai-section">';
            html += '<h4><i class="icon-key"></i> Keywords</h4>';
            html += '<div class="taxoai-keywords">';
            data.seo.keywords.forEach(function (kw) {
                var keyword = typeof kw === 'string' ? kw : kw.keyword;
                var volume = typeof kw === 'object' ? kw.volume : 0;
                html += '<span class="taxoai-keyword-pill">' + escapeHtml(keyword);
                if (volume > 0) {
                    html += '<span class="taxoai-keyword-volume">' + volume + '</span>';
                }
                html += '</span>';
            });
            html += '</div></div>';
        }

        // Tags
        if (data.seo && data.seo.tags && data.seo.tags.length > 0) {
            html += '<div class="taxoai-section">';
            html += '<h4><i class="icon-bookmark"></i> Tags</h4>';
            html += '<div class="taxoai-tags">';
            data.seo.tags.forEach(function (tag) {
                html += '<span class="taxoai-tag-pill">' + escapeHtml(tag) + '</span>';
            });
            html += '</div></div>';
        }

        // Attributes
        if (data.attributes) {
            html += '<div class="taxoai-section">';
            html += '<h4><i class="icon-list-alt"></i> Product Attributes</h4>';
            html += '<div class="taxoai-attributes">';

            if (data.attributes.color && data.attributes.color.length > 0) {
                html += '<div class="taxoai-attribute-row"><strong>Color:</strong>';
                data.attributes.color.forEach(function (c) {
                    html += '<span class="taxoai-attribute-pill taxoai-attribute-color">' + escapeHtml(c) + '</span>';
                });
                html += '</div>';
            }
            if (data.attributes.material) {
                html += '<div class="taxoai-attribute-row"><strong>Material:</strong>';
                html += '<span class="taxoai-attribute-pill">' + escapeHtml(data.attributes.material) + '</span></div>';
            }
            if (data.attributes.gender) {
                html += '<div class="taxoai-attribute-row"><strong>Gender:</strong>';
                html += '<span class="taxoai-attribute-pill">' + escapeHtml(data.attributes.gender) + '</span></div>';
            }
            if (data.attributes.style) {
                html += '<div class="taxoai-attribute-row"><strong>Style:</strong>';
                html += '<span class="taxoai-attribute-pill">' + escapeHtml(data.attributes.style) + '</span></div>';
            }

            html += '</div></div>';
        }

        // Image Analysis
        if (data.image_analysis) {
            html += '<div class="taxoai-section">';
            html += '<h4><i class="icon-picture-o"></i> Image Analysis</h4>';
            html += '<div class="taxoai-image-analysis">';

            if (data.image_analysis.detected_colors && data.image_analysis.detected_colors.length > 0) {
                html += '<div class="taxoai-attribute-row"><strong>Colors:</strong>';
                data.image_analysis.detected_colors.forEach(function (c) {
                    html += '<span class="taxoai-attribute-pill taxoai-attribute-color">' + escapeHtml(c) + '</span>';
                });
                html += '</div>';
            }
            if (data.image_analysis.detected_material) {
                html += '<div class="taxoai-attribute-row"><strong>Material:</strong>';
                html += '<span class="taxoai-attribute-pill">' + escapeHtml(data.image_analysis.detected_material) + '</span></div>';
            }
            if (data.image_analysis.detected_style) {
                html += '<div class="taxoai-attribute-row"><strong>Style:</strong>';
                html += '<span class="taxoai-attribute-pill">' + escapeHtml(data.image_analysis.detected_style) + '</span></div>';
            }
            if (data.image_analysis.background_quality) {
                html += '<div class="taxoai-attribute-row"><strong>BG Quality:</strong>';
                html += '<span class="taxoai-attribute-pill">' + escapeHtml(data.image_analysis.background_quality) + '</span></div>';
            }

            html += '</div></div>';
        }

        // Timestamp
        html += '<div class="taxoai-footer">';
        html += '<small class="text-muted"><i class="icon-clock-o"></i> Just analyzed</small>';
        html += '</div>';

        container.innerHTML = html;
    }

    /**
     * Update the usage display
     *
     * @param {Object} usage Usage data
     */
    function updateUsage(usage) {
        if (!usage) {
            return;
        }

        var usageSpan = document.querySelector('.taxoai-usage-inline');
        if (usageSpan) {
            var tierBadge = usageSpan.querySelector('.taxoai-tier-badge');
            var tierClass = 'taxoai-tier-' + usage.tier;

            usageSpan.innerHTML = 'Usage: ' + usage.products_used_this_month + ' / ' + usage.products_limit +
                ' <span class="taxoai-tier-badge ' + tierClass + '">' + usage.tier.toUpperCase() + '</span>';
        }
    }

    /**
     * Initialize taxonomy search functionality
     */
    function initTaxonomySearch() {
        var input = document.getElementById('taxoai-taxonomy-query');
        var btn = document.getElementById('taxoai-taxonomy-search-btn');

        if (!input) {
            return;
        }

        // Search on Enter key
        input.addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                searchTaxonomy(input);
                return;
            }

            // Debounced search
            clearTimeout(taxonomySearchTimeout);
            if (input.value.length >= 2) {
                taxonomySearchTimeout = setTimeout(function () {
                    searchTaxonomy(input);
                }, DEBOUNCE_DELAY);
            }
        });

        // Search on button click
        if (btn) {
            btn.addEventListener('click', function () {
                searchTaxonomy(input);
            });
        }
    }

    /**
     * Search taxonomies via AJAX
     *
     * @param {HTMLInputElement} input The search input element
     */
    function searchTaxonomy(input) {
        var query = input.value.trim();
        var url = input.getAttribute('data-url');
        var token = input.getAttribute('data-token');

        if (!query || query.length < 2) {
            return;
        }

        var params = new URLSearchParams();
        params.append('ajax', '1');
        params.append('action', 'search_taxonomy');
        params.append('query', query);
        params.append('limit', '10');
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
                if (data.success && data.data && data.data.categories) {
                    renderTaxonomyResults(data.data.categories);
                }
            })
            .catch(function (error) {
                console.error('TaxoAI taxonomy search error:', error);
            });
    }

    /**
     * Render taxonomy search results
     *
     * @param {Array} categories Array of category objects
     */
    function renderTaxonomyResults(categories) {
        var container = document.getElementById('taxoai-taxonomy-results');
        if (!container) {
            return;
        }

        if (!categories || categories.length === 0) {
            container.innerHTML = '<div class="taxoai-taxonomy-item text-muted">No categories found.</div>';
            container.style.display = 'block';
            return;
        }

        var html = '';
        categories.forEach(function (cat) {
            html += '<div class="taxoai-taxonomy-item" data-id="' + cat.id + '">';
            html += '<span class="taxoai-taxonomy-path">' + escapeHtml(cat.full_path) + '</span>';
            if (cat.relevance) {
                html += '<span class="taxoai-taxonomy-relevance">' + Math.round(cat.relevance * 100) + '% match</span>';
            }
            html += '</div>';
        });

        container.innerHTML = html;
        container.style.display = 'block';
    }

    /**
     * Show/hide loading indicator
     *
     * @param {boolean} show Whether to show the loading indicator
     */
    function showLoading(show) {
        var loader = document.getElementById('taxoai-loading');
        if (loader) {
            loader.style.display = show ? 'inline-block' : 'none';
        }
    }

    /**
     * Show error message
     *
     * @param {string} message Error message
     */
    function showError(message) {
        var errorDiv = document.getElementById('taxoai-error');
        if (errorDiv) {
            errorDiv.textContent = message;
            errorDiv.style.display = 'block';
        }
    }

    /**
     * Hide error message
     */
    function hideError() {
        var errorDiv = document.getElementById('taxoai-error');
        if (errorDiv) {
            errorDiv.style.display = 'none';
        }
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
