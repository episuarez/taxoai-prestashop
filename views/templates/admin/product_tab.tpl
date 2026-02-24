{*
 * TaxoAI - Product edit tab template
 *
 * Displays analysis results and analyze button on the product edit page.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 *}

<div id="taxoai-product-tab" class="panel product-tab taxoai-product-panel">
    <h3 class="tab">
        <i class="icon-magic"></i> {l s='TaxoAI Analysis' mod='taxoai'}
    </h3>

    {if !$api_key_configured}
        <div class="alert alert-warning">
            <i class="icon-exclamation-triangle"></i>
            {l s='TaxoAI API key is not configured. Please go to module settings to set it up.' mod='taxoai'}
        </div>
    {else}
        {* Analyze Button *}
        <div class="taxoai-actions">
            <button type="button"
                    id="taxoai-analyze-btn"
                    class="btn btn-primary"
                    data-product-id="{$id_product|intval}"
                    data-lang-id="{$id_lang|intval}"
                    data-analyze-url="{$analyze_url|escape:'html':'UTF-8'}"
                    data-token="{$taxoai_token|escape:'html':'UTF-8'}">
                <i class="icon-magic"></i>
                {if $analysis}
                    {l s='Re-analyze Product' mod='taxoai'}
                {else}
                    {l s='Analyze Product' mod='taxoai'}
                {/if}
            </button>

            {if $usage_data}
                <span class="taxoai-usage-inline">
                    {l s='Usage:' mod='taxoai'} {$usage_data.products_used_this_month|intval} / {$usage_data.products_limit|intval}
                    <span class="taxoai-tier-badge taxoai-tier-{$usage_data.tier|escape:'html':'UTF-8'}">
                        {$usage_data.tier|upper|escape:'html':'UTF-8'}
                    </span>
                </span>
            {/if}

            <div id="taxoai-loading" class="taxoai-loading" style="display: none;">
                <i class="icon-spinner icon-spin"></i> {l s='Analyzing product...' mod='taxoai'}
            </div>
        </div>

        {* Results Container *}
        <div id="taxoai-results" class="taxoai-results {if !$analysis}taxoai-no-results{/if}">

            {if $analysis}
                {* Classification Section *}
                <div class="taxoai-section">
                    <h4><i class="icon-tags"></i> {l s='Google Category' mod='taxoai'}</h4>
                    <div class="taxoai-category-result">
                        <span class="taxoai-category-path">
                            {$analysis.google_category|escape:'html':'UTF-8'}
                        </span>
                        {if $analysis.google_category_id}
                            <span class="taxoai-category-id">
                                (ID: {$analysis.google_category_id|intval})
                            </span>
                        {/if}
                        <span class="taxoai-confidence-badge taxoai-confidence-{if $analysis.confidence >= 0.8}high{elseif $analysis.confidence >= 0.5}medium{else}low{/if}">
                            {($analysis.confidence * 100)|string_format:"%.0f"}% {l s='confidence' mod='taxoai'}
                        </span>
                    </div>
                </div>

                {* SEO Preview Section *}
                <div class="taxoai-section">
                    <h4><i class="icon-search"></i> {l s='SEO Preview' mod='taxoai'}</h4>
                    <div class="taxoai-seo-preview">
                        <div class="taxoai-seo-title">
                            {if $analysis.seo_title}
                                {$analysis.seo_title|escape:'html':'UTF-8'}
                            {else}
                                {$analysis.meta_title|escape:'html':'UTF-8'}
                            {/if}
                        </div>
                        <div class="taxoai-seo-url">
                            {l s='example.com/product/' mod='taxoai'}{$analysis.seo_title|lower|replace:' ':'-'|escape:'html':'UTF-8'}
                        </div>
                        <div class="taxoai-seo-description">
                            {$analysis.meta_description|escape:'html':'UTF-8'}
                        </div>
                    </div>
                </div>

                {* Keywords Section *}
                {if $analysis.keywords_array && count($analysis.keywords_array) > 0}
                <div class="taxoai-section">
                    <h4><i class="icon-key"></i> {l s='Keywords' mod='taxoai'}</h4>
                    <div class="taxoai-keywords">
                        {foreach $analysis.keywords_array as $keyword}
                            <span class="taxoai-keyword-pill">
                                {if isset($keyword.keyword)}
                                    {$keyword.keyword|escape:'html':'UTF-8'}
                                    {if isset($keyword.volume) && $keyword.volume}
                                        <span class="taxoai-keyword-volume taxoai-volume-{$keyword.volume|escape:'html':'UTF-8'}" title="{l s='Search volume' mod='taxoai'}">
                                            {$keyword.volume|escape:'html':'UTF-8'}
                                        </span>
                                    {/if}
                                {else}
                                    {$keyword|escape:'html':'UTF-8'}
                                {/if}
                            </span>
                        {/foreach}
                    </div>
                </div>
                {/if}

                {* Tags Section *}
                {if $analysis.tags_array && count($analysis.tags_array) > 0}
                <div class="taxoai-section">
                    <h4><i class="icon-bookmark"></i> {l s='Tags' mod='taxoai'}</h4>
                    <div class="taxoai-tags">
                        {foreach $analysis.tags_array as $tag}
                            <span class="taxoai-tag-pill">{$tag|escape:'html':'UTF-8'}</span>
                        {/foreach}
                    </div>
                </div>
                {/if}

                {* Attributes Section *}
                {if $analysis.attributes_array}
                <div class="taxoai-section">
                    <h4><i class="icon-list-alt"></i> {l s='Product Attributes' mod='taxoai'}</h4>
                    <div class="taxoai-attributes">
                        {if isset($analysis.attributes_array.color) && $analysis.attributes_array.color}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Color:' mod='taxoai'}</strong>
                                {foreach $analysis.attributes_array.color as $color}
                                    <span class="taxoai-attribute-pill taxoai-attribute-color">{$color|escape:'html':'UTF-8'}</span>
                                {/foreach}
                            </div>
                        {/if}
                        {if isset($analysis.attributes_array.material) && $analysis.attributes_array.material}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Material:' mod='taxoai'}</strong>
                                <span class="taxoai-attribute-pill">{$analysis.attributes_array.material|escape:'html':'UTF-8'}</span>
                            </div>
                        {/if}
                        {if isset($analysis.attributes_array.gender) && $analysis.attributes_array.gender}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Gender:' mod='taxoai'}</strong>
                                <span class="taxoai-attribute-pill">{$analysis.attributes_array.gender|escape:'html':'UTF-8'}</span>
                            </div>
                        {/if}
                        {if isset($analysis.attributes_array.style) && $analysis.attributes_array.style}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Style:' mod='taxoai'}</strong>
                                <span class="taxoai-attribute-pill">{$analysis.attributes_array.style|escape:'html':'UTF-8'}</span>
                            </div>
                        {/if}
                    </div>
                </div>
                {/if}

                {* Image Analysis Section *}
                {if $analysis.image_analysis_array}
                <div class="taxoai-section">
                    <h4><i class="icon-picture-o"></i> {l s='Image Analysis' mod='taxoai'}</h4>
                    <div class="taxoai-image-analysis">
                        {if isset($analysis.image_analysis_array.detected_colors) && $analysis.image_analysis_array.detected_colors}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Detected Colors:' mod='taxoai'}</strong>
                                {foreach $analysis.image_analysis_array.detected_colors as $color}
                                    <span class="taxoai-attribute-pill taxoai-attribute-color">{$color|escape:'html':'UTF-8'}</span>
                                {/foreach}
                            </div>
                        {/if}
                        {if isset($analysis.image_analysis_array.detected_material) && $analysis.image_analysis_array.detected_material}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Detected Material:' mod='taxoai'}</strong>
                                <span class="taxoai-attribute-pill">{$analysis.image_analysis_array.detected_material|escape:'html':'UTF-8'}</span>
                            </div>
                        {/if}
                        {if isset($analysis.image_analysis_array.detected_style) && $analysis.image_analysis_array.detected_style}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Detected Style:' mod='taxoai'}</strong>
                                <span class="taxoai-attribute-pill">{$analysis.image_analysis_array.detected_style|escape:'html':'UTF-8'}</span>
                            </div>
                        {/if}
                        {if isset($analysis.image_analysis_array.background_quality) && $analysis.image_analysis_array.background_quality}
                            <div class="taxoai-attribute-row">
                                <strong>{l s='Background Quality:' mod='taxoai'}</strong>
                                <span class="taxoai-attribute-pill">{$analysis.image_analysis_array.background_quality|escape:'html':'UTF-8'}</span>
                            </div>
                        {/if}
                    </div>
                </div>
                {/if}

                {* Analyzed timestamp *}
                <div class="taxoai-footer">
                    <small class="text-muted">
                        <i class="icon-clock-o"></i>
                        {l s='Last analyzed:' mod='taxoai'} {$analysis.analyzed_at|escape:'html':'UTF-8'}
                        {if isset($analysis.processing_time_ms) && $analysis.processing_time_ms}
                            &mdash; {$analysis.processing_time_ms|intval}ms
                        {/if}
                        {if isset($analysis.cached) && $analysis.cached}
                            <span class="label label-info">{l s='Cached' mod='taxoai'}</span>
                        {/if}
                    </small>
                </div>

            {else}
                {* No analysis state *}
                <div class="taxoai-empty-state">
                    <div class="taxoai-empty-icon">
                        <i class="icon-magic"></i>
                    </div>
                    <h4>{l s='Product Not Analyzed' mod='taxoai'}</h4>
                    <p>{l s='Click "Analyze Product" to automatically categorize this product and generate SEO content.' mod='taxoai'}</p>
                </div>
            {/if}
        </div>

        {* Taxonomy Search Widget *}
        <div class="taxoai-section taxoai-taxonomy-search">
            <h4><i class="icon-search"></i> {l s='Search Google Taxonomy' mod='taxoai'}</h4>
            <div class="input-group">
                <input type="text"
                       id="taxoai-taxonomy-query"
                       class="form-control"
                       placeholder="{l s='Search categories (e.g., clothing, electronics)...' mod='taxoai'}"
                       data-url="{$analyze_url|escape:'html':'UTF-8'}"
                       data-token="{$taxoai_token|escape:'html':'UTF-8'}">
                <span class="input-group-btn">
                    <button type="button" id="taxoai-taxonomy-search-btn" class="btn btn-default">
                        <i class="icon-search"></i>
                    </button>
                </span>
            </div>
            <div id="taxoai-taxonomy-results" class="taxoai-taxonomy-results" style="display: none;"></div>
        </div>
    {/if}

    {* Error display container *}
    <div id="taxoai-error" class="alert alert-danger taxoai-error" style="display: none;"></div>
</div>
