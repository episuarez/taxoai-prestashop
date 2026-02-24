<?php
/**
 * TaxoAI Bulk Analyzer
 *
 * Handles bulk product analysis: listing products, submitting batch jobs,
 * polling results, and applying them.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAIBulkAnalyzer
{
    /**
     * Get a paginated list of products with their analysis status
     *
     * @param int $page Page number (1-based)
     * @param int $perPage Products per page
     * @param string $filter Filter: 'all', 'unanalyzed', 'low_confidence'
     * @return array Array with 'products' and 'total' keys
     */
    public function getProductsList($page = 1, $perPage = 20, $filter = 'all')
    {
        $page = max(1, (int) $page);
        $perPage = max(1, min(100, (int) $perPage));
        $offset = ($page - 1) * $perPage;

        $langId = (int) Configuration::get('PS_LANG_DEFAULT');
        $shopId = (int) Context::getContext()->shop->id;

        $where = '';
        $join = '';

        switch ($filter) {
            case 'unanalyzed':
                $join = ' LEFT JOIN `' . _DB_PREFIX_ . 'taxoai_product_analysis` ta
                          ON ta.`id_product` = p.`id_product` AND ta.`id_lang` = ' . $langId;
                $where = ' AND ta.`id` IS NULL';
                break;

            case 'low_confidence':
                $join = ' INNER JOIN `' . _DB_PREFIX_ . 'taxoai_product_analysis` ta
                          ON ta.`id_product` = p.`id_product` AND ta.`id_lang` = ' . $langId;
                $threshold = (float) Configuration::get('TAXOAI_CONFIDENCE_THRESHOLD');
                $where = ' AND ta.`confidence` < ' . $threshold;
                break;

            default:
                $join = ' LEFT JOIN `' . _DB_PREFIX_ . 'taxoai_product_analysis` ta
                          ON ta.`id_product` = p.`id_product` AND ta.`id_lang` = ' . $langId;
                break;
        }

        // Count total
        $countSql = 'SELECT COUNT(DISTINCT p.`id_product`)
                     FROM `' . _DB_PREFIX_ . 'product` p
                     INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                        ON ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $shopId
                     . $join
                     . ' WHERE p.`active` = 1'
                     . $where;

        $total = (int) Db::getInstance()->getValue($countSql);

        // Get products
        $sql = 'SELECT p.`id_product`, pl.`name`, p.`reference`, p.`price`,
                       ta.`google_category`, ta.`confidence`, ta.`analyzed_at`,
                       ta.`meta_title` as `taxoai_meta_title`
                FROM `' . _DB_PREFIX_ . 'product` p
                INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                    ON ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $shopId . '
                INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $langId . '
                    AND pl.`id_shop` = ' . $shopId
                . $join
                . ' WHERE p.`active` = 1'
                . $where
                . ' GROUP BY p.`id_product`'
                . ' ORDER BY p.`id_product` DESC'
                . ' LIMIT ' . (int) $offset . ', ' . (int) $perPage;

        $products = Db::getInstance()->executeS($sql);

        if (!is_array($products)) {
            $products = array();
        }

        return array(
            'products' => $products,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => ceil($total / $perPage),
        );
    }

    /**
     * Submit a batch of products for analysis
     *
     * @param array $productIds Array of product IDs to analyze
     * @param int $langId Language ID
     * @return array|false Batch job info or false on failure
     */
    public function submitBatch(array $productIds, $langId)
    {
        $langId = (int) $langId;
        $language = Configuration::get('TAXOAI_LANGUAGE');

        if (empty($language)) {
            $language = 'es';
        }

        $analyzer = new TaxoAIProductAnalyzer();
        $products = array();

        foreach ($productIds as $productId) {
            $productId = (int) $productId;
            $product = new Product($productId, false, $langId);

            if (!Validate::isLoadedObject($product)) {
                continue;
            }

            $productData = $analyzer->extractProductData($product, $langId);
            $productData['_id'] = $productId; // Internal reference
            $products[] = $productData;
        }

        if (empty($products)) {
            return false;
        }

        $result = TaxoAIApiClient::submitBatch($products);

        if ($result === false) {
            return false;
        }

        return $result;
    }

    /**
     * Poll a batch job for status
     *
     * @param string $jobId Job ID to poll
     * @return array|false Job status data or false on failure
     */
    public function pollJob($jobId)
    {
        return TaxoAIApiClient::getJob($jobId);
    }

    /**
     * Process and apply batch analysis results
     *
     * @param array $results Array of analysis results from batch job
     * @param int $langId Language ID
     * @return array Summary of processed results
     */
    public function processBatchResults(array $results, $langId)
    {
        $langId = (int) $langId;
        $summary = array(
            'total' => count($results),
            'success' => 0,
            'failed' => 0,
            'skipped' => 0,
            'errors' => array(),
        );

        $settings = array(
            'update_name' => (bool) Configuration::get('TAXOAI_UPDATE_PRODUCT_NAME'),
            'update_description' => (bool) Configuration::get('TAXOAI_UPDATE_DESCRIPTION'),
            'auto_map_categories' => (bool) Configuration::get('TAXOAI_AUTO_MAP_CATEGORIES'),
            'auto_create_features' => (bool) Configuration::get('TAXOAI_AUTO_CREATE_FEATURES'),
        );

        $threshold = (float) Configuration::get('TAXOAI_CONFIDENCE_THRESHOLD');

        foreach ($results as $result) {
            $productId = isset($result['_id']) ? (int) $result['_id'] : 0;

            if (!$productId) {
                $summary['skipped']++;
                continue;
            }

            try {
                // Check if result contains an error
                if (isset($result['error'])) {
                    $summary['failed']++;
                    $summary['errors'][] = 'Product ' . $productId . ': ' . $result['error'];
                    continue;
                }

                // Store the result
                $analyzerReflection = new TaxoAIProductAnalyzer();
                $this->storeResultForBatch($productId, $langId, $result);

                // Increment usage counter
                TaxoAIUsageTracker::increment();

                $confidence = isset($result['classification']['confidence'])
                    ? (float) $result['classification']['confidence']
                    : 0;

                // Apply if confidence meets threshold
                if ($confidence >= $threshold) {
                    // Apply SEO
                    if (isset($result['seo'])) {
                        $seoApplier = new TaxoAISEOApplier();
                        $seoApplier->apply($productId, $langId, $result['seo'], $settings);
                    }

                    // Map category
                    if ($settings['auto_map_categories'] && isset($result['classification'])) {
                        $categoryMapper = new TaxoAICategoryMapper();
                        $categoryMapper->mapCategory(
                            $productId,
                            isset($result['classification']['google_category']) ? $result['classification']['google_category'] : '',
                            isset($result['classification']['google_category_id']) ? (int) $result['classification']['google_category_id'] : 0
                        );
                    }

                    // Map features
                    if ($settings['auto_create_features'] && isset($result['attributes'])) {
                        $featureMapper = new TaxoAIFeatureMapper();
                        $featureMapper->mapFeatures($productId, $langId, $result['attributes']);
                    }
                }

                $summary['success']++;
            } catch (Exception $e) {
                $summary['failed']++;
                $summary['errors'][] = 'Product ' . $productId . ': ' . $e->getMessage();
            }
        }

        return $summary;
    }

    /**
     * Store a batch result in the database
     *
     * @param int $productId Product ID
     * @param int $langId Language ID
     * @param array $result Analysis result
     */
    protected function storeResultForBatch($productId, $langId, array $result)
    {
        $classification = isset($result['classification']) ? $result['classification'] : array();
        $seo = isset($result['seo']) ? $result['seo'] : array();
        $attributes = isset($result['attributes']) ? $result['attributes'] : array();
        $imageAnalysis = isset($result['image_analysis']) ? $result['image_analysis'] : null;

        $sql = 'INSERT INTO `' . _DB_PREFIX_ . 'taxoai_product_analysis`
                (`id_product`, `id_lang`, `google_category`, `google_category_id`, `confidence`,
                 `seo_title`, `meta_title`, `meta_description`, `optimized_description`,
                 `keywords`, `tags`, `attributes`, `image_analysis`, `raw_response`, `analyzed_at`)
                VALUES ('
                . (int) $productId . ', '
                . (int) $langId . ', '
                . "'" . pSQL(isset($classification['google_category']) ? $classification['google_category'] : '') . "', "
                . (int) (isset($classification['google_category_id']) ? $classification['google_category_id'] : 0) . ', '
                . (float) (isset($classification['confidence']) ? $classification['confidence'] : 0) . ', '
                . "'" . pSQL(isset($seo['optimized_title']) ? $seo['optimized_title'] : '') . "', "
                . "'" . pSQL(isset($seo['meta_title']) ? $seo['meta_title'] : '') . "', "
                . "'" . pSQL(isset($seo['meta_description']) ? $seo['meta_description'] : '') . "', "
                . "'" . pSQL(isset($seo['optimized_description']) ? $seo['optimized_description'] : '', true) . "', "
                . "'" . pSQL(isset($seo['keywords']) ? json_encode($seo['keywords']) : '[]') . "', "
                . "'" . pSQL(isset($seo['tags']) ? json_encode($seo['tags']) : '[]') . "', "
                . "'" . pSQL(json_encode($attributes)) . "', "
                . ($imageAnalysis !== null ? "'" . pSQL(json_encode($imageAnalysis)) . "'" : 'NULL') . ', '
                . "'" . pSQL(json_encode($result), true) . "', "
                . "'" . date('Y-m-d H:i:s') . "'"
                . ') ON DUPLICATE KEY UPDATE '
                . "`google_category` = VALUES(`google_category`), "
                . '`google_category_id` = VALUES(`google_category_id`), '
                . '`confidence` = VALUES(`confidence`), '
                . '`seo_title` = VALUES(`seo_title`), '
                . '`meta_title` = VALUES(`meta_title`), '
                . '`meta_description` = VALUES(`meta_description`), '
                . '`optimized_description` = VALUES(`optimized_description`), '
                . '`keywords` = VALUES(`keywords`), '
                . '`tags` = VALUES(`tags`), '
                . '`attributes` = VALUES(`attributes`), '
                . '`image_analysis` = VALUES(`image_analysis`), '
                . '`raw_response` = VALUES(`raw_response`), '
                . "`analyzed_at` = VALUES(`analyzed_at`)";

        Db::getInstance()->execute($sql);
    }
}
