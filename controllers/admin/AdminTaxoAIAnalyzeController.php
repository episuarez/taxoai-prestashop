<?php
/**
 * TaxoAI Admin Analyze Controller
 *
 * Handles AJAX requests for product analysis, taxonomy search,
 * batch submission, and job polling.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../../classes/TaxoAIApiClient.php';
require_once dirname(__FILE__) . '/../../classes/TaxoAIUsageTracker.php';
require_once dirname(__FILE__) . '/../../classes/TaxoAIProductAnalyzer.php';
require_once dirname(__FILE__) . '/../../classes/TaxoAISEOApplier.php';
require_once dirname(__FILE__) . '/../../classes/TaxoAICategoryMapper.php';
require_once dirname(__FILE__) . '/../../classes/TaxoAIFeatureMapper.php';
require_once dirname(__FILE__) . '/../../classes/TaxoAIBulkAnalyzer.php';

class AdminTaxoAIAnalyzeController extends ModuleAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
        $this->ajax = true;
    }

    /**
     * Initialize page content for non-AJAX requests (bulk analyzer page)
     */
    public function initContent()
    {
        parent::initContent();

        $action = Tools::getValue('action');

        if ($action === 'bulk') {
            $this->renderBulkPage();
            return;
        }

        // Default: show bulk analyzer
        $this->renderBulkPage();
    }

    /**
     * Render the bulk analyzer page
     */
    protected function renderBulkPage()
    {
        $bulkAnalyzer = new TaxoAIBulkAnalyzer();

        $page = (int) Tools::getValue('page', 1);
        $perPage = (int) Tools::getValue('per_page', 20);
        $filter = Tools::getValue('filter', 'all');

        $productsList = $bulkAnalyzer->getProductsList($page, $perPage, $filter);
        $usageData = TaxoAIUsageTracker::getUsage();

        $this->context->smarty->assign(array(
            'products_list' => $productsList,
            'usage_data' => $usageData,
            'current_filter' => $filter,
            'current_page' => $page,
            'analyze_url' => $this->context->link->getAdminLink('AdminTaxoAIAnalyze'),
            'module_dir' => _MODULE_DIR_ . 'taxoai/',
            'taxoai_token' => Tools::getAdminTokenLite('AdminTaxoAIAnalyze'),
        ));

        $templatePath = _PS_MODULE_DIR_ . 'taxoai/views/templates/admin/bulk_analyzer.tpl';

        $this->context->smarty->assign('content', $this->context->smarty->fetch($templatePath));
    }

    /**
     * Process AJAX requests
     */
    public function postProcess()
    {
        $action = Tools::getValue('action');

        if (!$action) {
            return;
        }

        // Validate token for AJAX requests
        if (Tools::getValue('ajax') && !$this->isTokenValid()) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Invalid security token.',
            ));
            return;
        }

        switch ($action) {
            case 'analyze':
                $this->processAnalyze();
                break;
            case 'search_taxonomy':
                $this->processSearchTaxonomy();
                break;
            case 'bulk_submit':
                $this->processBulkSubmit();
                break;
            case 'poll_job':
                $this->processPollJob();
                break;
            case 'get_products':
                $this->processGetProducts();
                break;
            default:
                $this->ajaxResponse(array(
                    'success' => false,
                    'error' => 'Unknown action: ' . $action,
                ));
        }
    }

    /**
     * Check if the provided token is valid
     *
     * @return bool
     */
    protected function isTokenValid()
    {
        $token = Tools::getValue('token');
        $expectedToken = Tools::getAdminTokenLite('AdminTaxoAIAnalyze');

        return $token === $expectedToken;
    }

    /**
     * Process single product analysis
     */
    protected function processAnalyze()
    {
        $productId = (int) Tools::getValue('id_product');
        $langId = (int) Tools::getValue('id_lang', Configuration::get('PS_LANG_DEFAULT'));
        $force = (bool) Tools::getValue('force', false);

        if (!$productId) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Product ID is required.',
            ));
            return;
        }

        // Check API key
        if (empty(Configuration::get('TAXOAI_API_KEY'))) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'API key not configured. Please configure it in module settings.',
            ));
            return;
        }

        // Check usage
        if (!TaxoAIUsageTracker::canAnalyze()) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Monthly usage limit reached. Please upgrade your plan.',
            ));
            return;
        }

        try {
            $analyzer = new TaxoAIProductAnalyzer();
            $result = $analyzer->analyze($productId, $langId, $force);

            if ($result === false) {
                $this->ajaxResponse(array(
                    'success' => false,
                    'error' => 'Analysis failed. Please try again.',
                ));
                return;
            }

            // Get updated usage
            $usageData = TaxoAIUsageTracker::getUsage();

            $this->ajaxResponse(array(
                'success' => true,
                'data' => $result,
                'usage' => $usageData,
            ));
        } catch (Exception $e) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => $e->getMessage(),
            ));
        }
    }

    /**
     * Process taxonomy search
     */
    protected function processSearchTaxonomy()
    {
        $query = Tools::getValue('query');
        $limit = (int) Tools::getValue('limit', 10);

        if (empty($query)) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Search query is required.',
            ));
            return;
        }

        $result = TaxoAIApiClient::searchTaxonomies($query, $limit);

        if ($result === false) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Taxonomy search failed.',
            ));
            return;
        }

        $this->ajaxResponse(array(
            'success' => true,
            'data' => $result,
        ));
    }

    /**
     * Process bulk batch submission
     */
    protected function processBulkSubmit()
    {
        $productIdsRaw = Tools::getValue('product_ids');
        $langId = (int) Tools::getValue('id_lang', Configuration::get('PS_LANG_DEFAULT'));

        if (empty($productIdsRaw)) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'No products selected.',
            ));
            return;
        }

        $productIds = is_array($productIdsRaw)
            ? array_map('intval', $productIdsRaw)
            : array_map('intval', explode(',', $productIdsRaw));

        $productIds = array_filter($productIds);

        if (empty($productIds)) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'No valid product IDs provided.',
            ));
            return;
        }

        $bulkAnalyzer = new TaxoAIBulkAnalyzer();
        $result = $bulkAnalyzer->submitBatch($productIds, $langId);

        if ($result === false) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Failed to submit batch. Please check your API key and try again.',
            ));
            return;
        }

        $this->ajaxResponse(array(
            'success' => true,
            'data' => $result,
        ));
    }

    /**
     * Process job polling
     */
    protected function processPollJob()
    {
        $jobId = Tools::getValue('job_id');

        if (empty($jobId)) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Job ID is required.',
            ));
            return;
        }

        $bulkAnalyzer = new TaxoAIBulkAnalyzer();
        $result = $bulkAnalyzer->pollJob($jobId);

        if ($result === false) {
            $this->ajaxResponse(array(
                'success' => false,
                'error' => 'Failed to poll job status.',
            ));
            return;
        }

        // If job is complete, process results
        if (isset($result['status']) && $result['status'] === 'completed' && !empty($result['result'])) {
            $langId = (int) Tools::getValue('id_lang', Configuration::get('PS_LANG_DEFAULT'));
            $summary = $bulkAnalyzer->processBatchResults($result['result'], $langId);
            $result['processing_summary'] = $summary;
        }

        $this->ajaxResponse(array(
            'success' => true,
            'data' => $result,
        ));
    }

    /**
     * Process get products list (for AJAX pagination)
     */
    protected function processGetProducts()
    {
        $page = (int) Tools::getValue('page', 1);
        $perPage = (int) Tools::getValue('per_page', 20);
        $filter = Tools::getValue('filter', 'all');

        $bulkAnalyzer = new TaxoAIBulkAnalyzer();
        $productsList = $bulkAnalyzer->getProductsList($page, $perPage, $filter);

        $this->ajaxResponse(array(
            'success' => true,
            'data' => $productsList,
        ));
    }

    /**
     * Send a JSON AJAX response and terminate
     *
     * @param array $data Response data
     */
    protected function ajaxResponse(array $data)
    {
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode($data));
    }
}
