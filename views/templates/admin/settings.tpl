{*
 * TaxoAI - Settings page header template
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 *}

<div class="panel taxoai-settings-header">
    <div class="panel-heading">
        <i class="icon-cogs"></i> {l s='TaxoAI - AI Product Categorization & SEO' mod='taxoai'}
        <span class="badge badge-info">{$module_version|escape:'html':'UTF-8'}</span>
    </div>
    <div class="panel-body">
        <div class="row">
            <div class="col-md-8">
                <p class="lead">
                    {l s='Automatically categorize products and generate SEO content using artificial intelligence.' mod='taxoai'}
                </p>
                <p>
                    {l s='TaxoAI analyzes your product data and images to suggest Google taxonomy categories, generate optimized SEO content, and extract product attributes.' mod='taxoai'}
                </p>
            </div>
            <div class="col-md-4">
                {* Connection Status *}
                <div class="taxoai-connection-status">
                    {if $api_key_configured}
                        <div class="alert alert-success">
                            <i class="icon-check-circle"></i>
                            {l s='API Key configured' mod='taxoai'}
                        </div>
                    {else}
                        <div class="alert alert-warning">
                            <i class="icon-exclamation-triangle"></i>
                            {l s='API Key not configured' mod='taxoai'}
                        </div>
                    {/if}
                </div>
            </div>
        </div>

        {* Usage Statistics *}
        {if $usage_data}
        <div class="row taxoai-usage-section">
            <div class="col-md-12">
                <h4><i class="icon-bar-chart"></i> {l s='Usage This Month' mod='taxoai'}</h4>
                <div class="row">
                    <div class="col-md-3">
                        <div class="taxoai-stat-card">
                            <div class="taxoai-stat-label">{l s='Plan' mod='taxoai'}</div>
                            <div class="taxoai-stat-value">
                                <span class="taxoai-tier-badge taxoai-tier-{$usage_data.tier|escape:'html':'UTF-8'}">
                                    {$usage_data.tier|upper|escape:'html':'UTF-8'}
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="taxoai-stat-card">
                            <div class="taxoai-stat-label">{l s='Products Analyzed' mod='taxoai'}</div>
                            <div class="taxoai-stat-value">
                                {$usage_data.products_used_this_month|intval} / {$usage_data.products_limit|intval}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="taxoai-stat-card">
                            <div class="taxoai-stat-label">{l s='Usage' mod='taxoai'}</div>
                            <div class="progress taxoai-usage-bar">
                                {assign var="percentage" value=$usage_data.percentage_used|default:0}
                                <div class="progress-bar {if $percentage > 80}progress-bar-danger{elseif $percentage > 50}progress-bar-warning{else}progress-bar-success{/if}"
                                     role="progressbar"
                                     style="width: {$percentage|escape:'html':'UTF-8'}%"
                                     aria-valuenow="{$percentage|escape:'html':'UTF-8'}"
                                     aria-valuemin="0"
                                     aria-valuemax="100">
                                    {$percentage|escape:'html':'UTF-8'}%
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {/if}

        {* Quick Actions *}
        <div class="row taxoai-quick-actions">
            <div class="col-md-12">
                <hr>
                <a href="{$bulk_analyze_link|escape:'html':'UTF-8'}" class="btn btn-primary">
                    <i class="icon-magic"></i> {l s='Bulk Analyze Products' mod='taxoai'}
                </a>
                <a href="https://taxoai.dev" target="_blank" class="btn btn-default">
                    <i class="icon-external-link"></i> {l s='TaxoAI Dashboard' mod='taxoai'}
                </a>
            </div>
        </div>
    </div>
</div>
