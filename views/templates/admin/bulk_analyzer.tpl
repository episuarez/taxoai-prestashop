{*
 * TaxoAI - Bulk Analyzer template
 *
 * Displays a list of products for bulk analysis.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 *}

<div id="taxoai-bulk-analyzer" class="taxoai-bulk-analyzer">
    <div class="panel">
        <div class="panel-heading">
            <i class="icon-magic"></i> {l s='TaxoAI Bulk Analyzer' mod='taxoai'}
            {if $usage_data}
                <span class="taxoai-usage-inline pull-right">
                    {l s='Usage:' mod='taxoai'} {$usage_data.products_used_this_month|intval} / {$usage_data.products_limit|intval}
                    <span class="taxoai-tier-badge taxoai-tier-{$usage_data.tier|escape:'html':'UTF-8'}">
                        {$usage_data.tier|upper|escape:'html':'UTF-8'}
                    </span>
                </span>
            {/if}
        </div>
        <div class="panel-body">

            {* Filter Controls *}
            <div class="taxoai-bulk-controls">
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>{l s='Filter Products' mod='taxoai'}</label>
                            <select id="taxoai-bulk-filter" class="form-control"
                                    data-url="{$analyze_url|escape:'html':'UTF-8'}"
                                    data-token="{$taxoai_token|escape:'html':'UTF-8'}">
                                <option value="all" {if $current_filter == 'all'}selected{/if}>
                                    {l s='All Products' mod='taxoai'}
                                </option>
                                <option value="unanalyzed" {if $current_filter == 'unanalyzed'}selected{/if}>
                                    {l s='Not Analyzed' mod='taxoai'}
                                </option>
                                <option value="low_confidence" {if $current_filter == 'low_confidence'}selected{/if}>
                                    {l s='Low Confidence' mod='taxoai'}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-8 text-right">
                        <button type="button" id="taxoai-bulk-analyze-btn" class="btn btn-primary" disabled>
                            <i class="icon-magic"></i>
                            {l s='Analyze Selected' mod='taxoai'}
                            (<span id="taxoai-selected-count">0</span>)
                        </button>
                    </div>
                </div>
            </div>

            {* Progress Bar (hidden by default) *}
            <div id="taxoai-bulk-progress" class="taxoai-bulk-progress" style="display: none;">
                <h4 id="taxoai-progress-title">{l s='Analyzing products...' mod='taxoai'}</h4>
                <div class="progress">
                    <div id="taxoai-progress-bar" class="progress-bar progress-bar-striped active"
                         role="progressbar" style="width: 0%"
                         aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        0%
                    </div>
                </div>
                <p id="taxoai-progress-status" class="text-muted">
                    {l s='Submitting batch...' mod='taxoai'}
                </p>
            </div>

            {* Results Summary (hidden by default) *}
            <div id="taxoai-bulk-summary" class="taxoai-bulk-summary" style="display: none;">
                <div class="alert alert-info">
                    <h4><i class="icon-check-circle"></i> {l s='Analysis Complete' mod='taxoai'}</h4>
                    <p>
                        <strong>{l s='Success:' mod='taxoai'}</strong> <span id="taxoai-summary-success">0</span> |
                        <strong>{l s='Failed:' mod='taxoai'}</strong> <span id="taxoai-summary-failed">0</span> |
                        <strong>{l s='Skipped:' mod='taxoai'}</strong> <span id="taxoai-summary-skipped">0</span>
                    </p>
                    <div id="taxoai-summary-errors"></div>
                </div>
            </div>

            {* Products Table *}
            <div class="table-responsive">
                <table class="table table-striped taxoai-products-table" id="taxoai-products-table">
                    <thead>
                        <tr>
                            <th class="taxoai-checkbox-col">
                                <input type="checkbox" id="taxoai-select-all">
                            </th>
                            <th>{l s='ID' mod='taxoai'}</th>
                            <th>{l s='Product Name' mod='taxoai'}</th>
                            <th>{l s='Reference' mod='taxoai'}</th>
                            <th>{l s='Price' mod='taxoai'}</th>
                            <th>{l s='Google Category' mod='taxoai'}</th>
                            <th>{l s='Confidence' mod='taxoai'}</th>
                            <th>{l s='Last Analyzed' mod='taxoai'}</th>
                            <th>{l s='Status' mod='taxoai'}</th>
                        </tr>
                    </thead>
                    <tbody id="taxoai-products-tbody">
                        {if $products_list.products}
                            {foreach $products_list.products as $product}
                                <tr data-product-id="{$product.id_product|intval}">
                                    <td>
                                        <input type="checkbox" class="taxoai-product-checkbox"
                                               value="{$product.id_product|intval}">
                                    </td>
                                    <td>{$product.id_product|intval}</td>
                                    <td>{$product.name|escape:'html':'UTF-8'}</td>
                                    <td>{$product.reference|escape:'html':'UTF-8'}</td>
                                    <td>{$product.price|string_format:"%.2f"}</td>
                                    <td>
                                        {if $product.google_category}
                                            <span class="taxoai-category-truncated"
                                                  title="{$product.google_category|escape:'html':'UTF-8'}">
                                                {$product.google_category|truncate:40:'...'|escape:'html':'UTF-8'}
                                            </span>
                                        {else}
                                            <span class="text-muted">-</span>
                                        {/if}
                                    </td>
                                    <td>
                                        {if $product.confidence !== null}
                                            <span class="taxoai-confidence-badge taxoai-confidence-{if $product.confidence >= 0.8}high{elseif $product.confidence >= 0.5}medium{else}low{/if}">
                                                {($product.confidence * 100)|string_format:"%.0f"}%
                                            </span>
                                        {else}
                                            <span class="text-muted">-</span>
                                        {/if}
                                    </td>
                                    <td>
                                        {if $product.analyzed_at}
                                            <small>{$product.analyzed_at|escape:'html':'UTF-8'}</small>
                                        {else}
                                            <span class="text-muted">-</span>
                                        {/if}
                                    </td>
                                    <td>
                                        {if $product.analyzed_at}
                                            <span class="taxoai-status-badge taxoai-status-analyzed">
                                                {l s='Analyzed' mod='taxoai'}
                                            </span>
                                        {else}
                                            <span class="taxoai-status-badge taxoai-status-pending">
                                                {l s='Pending' mod='taxoai'}
                                            </span>
                                        {/if}
                                    </td>
                                </tr>
                            {/foreach}
                        {else}
                            <tr>
                                <td colspan="9" class="text-center text-muted">
                                    {l s='No products found.' mod='taxoai'}
                                </td>
                            </tr>
                        {/if}
                    </tbody>
                </table>
            </div>

            {* Pagination *}
            {if $products_list.total_pages > 1}
                <div class="taxoai-pagination text-center">
                    <ul class="pagination">
                        {if $current_page > 1}
                            <li>
                                <a href="#" class="taxoai-page-link" data-page="{$current_page - 1}">
                                    &laquo; {l s='Previous' mod='taxoai'}
                                </a>
                            </li>
                        {/if}

                        {for $p=1 to $products_list.total_pages}
                            <li class="{if $p == $current_page}active{/if}">
                                <a href="#" class="taxoai-page-link" data-page="{$p}">{$p}</a>
                            </li>
                        {/for}

                        {if $current_page < $products_list.total_pages}
                            <li>
                                <a href="#" class="taxoai-page-link" data-page="{$current_page + 1}">
                                    {l s='Next' mod='taxoai'} &raquo;
                                </a>
                            </li>
                        {/if}
                    </ul>
                    <p class="text-muted">
                        {l s='Showing' mod='taxoai'} {$products_list.products|count}
                        {l s='of' mod='taxoai'} {$products_list.total|intval} {l s='products' mod='taxoai'}
                    </p>
                </div>
            {/if}

        </div>
    </div>
</div>

{* Hidden data for JavaScript *}
<input type="hidden" id="taxoai-analyze-url" value="{$analyze_url|escape:'html':'UTF-8'}">
<input type="hidden" id="taxoai-token" value="{$taxoai_token|escape:'html':'UTF-8'}">
