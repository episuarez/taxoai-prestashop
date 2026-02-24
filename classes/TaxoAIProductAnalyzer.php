<?php
/**
 * TaxoAI Product Analyzer
 *
 * Orchestrates product analysis: extracts data, calls API, stores results, and delegates
 * to SEO, category, and feature mappers.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAIProductAnalyzer
{
    /**
     * Analyze a single product
     *
     * @param int $productId PrestaShop product ID
     * @param int $langId Language ID
     * @param bool $force Force re-analysis even if already analyzed
     * @return array|false Analysis result or false on failure
     */
    public function analyze($productId, $langId, $force = false)
    {
        $productId = (int) $productId;
        $langId = (int) $langId;

        // Check if already analyzed (unless forced)
        if (!$force) {
            $existing = Db::getInstance()->getRow(
                'SELECT `id`, `analyzed_at` FROM `' . _DB_PREFIX_ . 'taxoai_product_analysis`
                 WHERE `id_product` = ' . $productId . ' AND `id_lang` = ' . $langId
            );

            if ($existing) {
                // Return existing analysis if analyzed within the last 24 hours
                $analyzedAt = strtotime($existing['analyzed_at']);
                if ($analyzedAt && (time() - $analyzedAt) < 86400) {
                    return $this->getStoredAnalysis($productId, $langId);
                }
            }
        }

        // Check usage limits
        if (!TaxoAIUsageTracker::canAnalyze()) {
            throw new Exception('TaxoAI usage limit reached for this month.');
        }

        // Load product data
        $product = new Product($productId, false, $langId);

        if (!Validate::isLoadedObject($product)) {
            throw new Exception('Product not found: ' . $productId);
        }

        // Extract product data for API
        $productData = $this->extractProductData($product, $langId);

        // Call TaxoAI API
        $result = TaxoAIApiClient::analyzeProduct($productData);

        if ($result === false) {
            throw new Exception('TaxoAI API request failed for product ' . $productId);
        }

        // Increment usage counter
        TaxoAIUsageTracker::increment();

        // Store the result
        $this->storeResult($productId, $langId, $result);

        // Get settings
        $settings = array(
            'update_name' => (bool) Configuration::get('TAXOAI_UPDATE_PRODUCT_NAME'),
            'update_description' => (bool) Configuration::get('TAXOAI_UPDATE_DESCRIPTION'),
            'auto_map_categories' => (bool) Configuration::get('TAXOAI_AUTO_MAP_CATEGORIES'),
            'auto_create_features' => (bool) Configuration::get('TAXOAI_AUTO_CREATE_FEATURES'),
        );

        $confidence = isset($result['classification']['confidence'])
            ? (float) $result['classification']['confidence']
            : 0;

        $threshold = (float) Configuration::get('TAXOAI_CONFIDENCE_THRESHOLD');

        // Only auto-apply if confidence meets threshold
        if ($confidence >= $threshold) {
            // Apply SEO data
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

        return $result;
    }

    /**
     * Extract product data for the API request
     *
     * @param Product $product PrestaShop Product object
     * @param int $langId Language ID
     * @return array Product data formatted for the API
     */
    public function extractProductData($product, $langId)
    {
        $name = '';
        if (is_array($product->name)) {
            $name = isset($product->name[$langId]) ? $product->name[$langId] : reset($product->name);
        } else {
            $name = $product->name;
        }

        $description = '';
        if (is_array($product->description)) {
            $description = isset($product->description[$langId])
                ? $product->description[$langId]
                : reset($product->description);
        } else {
            $description = $product->description;
        }

        // Strip HTML from description
        $description = strip_tags($description);

        $price = (float) $product->price;

        // Get product images
        $imageUrls = array();
        $images = Image::getImages($langId, (int) $product->id);

        if (is_array($images)) {
            $link = Context::getContext()->link;
            foreach ($images as $image) {
                $imageUrl = $link->getImageLink(
                    isset($product->link_rewrite[$langId]) ? $product->link_rewrite[$langId] : 'product',
                    $product->id . '-' . $image['id_image'],
                    'large_default'
                );
                if ($imageUrl) {
                    // Ensure full URL
                    if (strpos($imageUrl, 'http') !== 0) {
                        $imageUrl = 'https://' . $imageUrl;
                    }
                    $imageUrls[] = $imageUrl;
                }
            }
        }

        // Determine language ISO code
        $language = Configuration::get('TAXOAI_LANGUAGE');
        if (empty($language)) {
            $language = 'es';
        }

        $data = array(
            'name' => $name,
            'language' => $language,
            'product_id' => (string) $product->id,
        );

        if (!empty($description)) {
            $data['description'] = $description;
        }

        if ($price > 0) {
            $data['price'] = $price;
        }

        if (!empty($imageUrls)) {
            $data['image_urls'] = $imageUrls;
        }

        if (Configuration::get('TAXOAI_ANALYZE_IMAGES')) {
            $data['analyze_images'] = true;
        }

        return $data;
    }

    /**
     * Store analysis result in the database
     *
     * @param int $productId Product ID
     * @param int $langId Language ID
     * @param array $result API response
     */
    protected function storeResult($productId, $langId, array $result)
    {
        $classification = isset($result['classification']) ? $result['classification'] : array();
        $seo = isset($result['seo']) ? $result['seo'] : array();
        $attributes = isset($result['attributes']) ? $result['attributes'] : array();
        $imageAnalysis = isset($result['image_analysis']) ? $result['image_analysis'] : null;

        $data = array(
            'id_product' => (int) $productId,
            'id_lang' => (int) $langId,
            'google_category' => pSQL(isset($classification['google_category']) ? $classification['google_category'] : ''),
            'google_category_id' => (int) (isset($classification['google_category_id']) ? $classification['google_category_id'] : 0),
            'confidence' => (float) (isset($classification['confidence']) ? $classification['confidence'] : 0),
            'seo_title' => pSQL(isset($seo['optimized_title']) ? $seo['optimized_title'] : ''),
            'meta_title' => pSQL(isset($seo['meta_title']) ? $seo['meta_title'] : ''),
            'meta_description' => pSQL(isset($seo['meta_description']) ? $seo['meta_description'] : ''),
            'optimized_description' => pSQL(isset($seo['optimized_description']) ? $seo['optimized_description'] : '', true),
            'keywords' => pSQL(isset($seo['keywords']) ? json_encode($seo['keywords']) : '[]'),
            'tags' => pSQL(isset($seo['tags']) ? json_encode($seo['tags']) : '[]'),
            'attributes' => pSQL(json_encode($attributes)),
            'image_analysis' => $imageAnalysis !== null ? pSQL(json_encode($imageAnalysis)) : null,
            'raw_response' => pSQL(json_encode($result), true),
            'analyzed_at' => date('Y-m-d H:i:s'),
        );

        $sql = 'INSERT INTO `' . _DB_PREFIX_ . 'taxoai_product_analysis` '
            . '(`id_product`, `id_lang`, `google_category`, `google_category_id`, `confidence`, '
            . '`seo_title`, `meta_title`, `meta_description`, `optimized_description`, '
            . '`keywords`, `tags`, `attributes`, `image_analysis`, `raw_response`, `analyzed_at`) '
            . 'VALUES ('
            . (int) $data['id_product'] . ', '
            . (int) $data['id_lang'] . ', '
            . "'" . $data['google_category'] . "', "
            . (int) $data['google_category_id'] . ', '
            . (float) $data['confidence'] . ', '
            . "'" . $data['seo_title'] . "', "
            . "'" . $data['meta_title'] . "', "
            . "'" . $data['meta_description'] . "', "
            . "'" . $data['optimized_description'] . "', "
            . "'" . $data['keywords'] . "', "
            . "'" . $data['tags'] . "', "
            . "'" . $data['attributes'] . "', "
            . ($data['image_analysis'] !== null ? "'" . $data['image_analysis'] . "'" : 'NULL') . ', '
            . "'" . $data['raw_response'] . "', "
            . "'" . $data['analyzed_at'] . "'"
            . ') ON DUPLICATE KEY UPDATE '
            . "`google_category` = '" . $data['google_category'] . "', "
            . '`google_category_id` = ' . (int) $data['google_category_id'] . ', '
            . '`confidence` = ' . (float) $data['confidence'] . ', '
            . "`seo_title` = '" . $data['seo_title'] . "', "
            . "`meta_title` = '" . $data['meta_title'] . "', "
            . "`meta_description` = '" . $data['meta_description'] . "', "
            . "`optimized_description` = '" . $data['optimized_description'] . "', "
            . "`keywords` = '" . $data['keywords'] . "', "
            . "`tags` = '" . $data['tags'] . "', "
            . "`attributes` = '" . $data['attributes'] . "', "
            . '`image_analysis` = ' . ($data['image_analysis'] !== null ? "'" . $data['image_analysis'] . "'" : 'NULL') . ', '
            . "`raw_response` = '" . $data['raw_response'] . "', "
            . "`analyzed_at` = '" . $data['analyzed_at'] . "'";

        Db::getInstance()->execute($sql);
    }

    /**
     * Get stored analysis for a product
     *
     * @param int $productId Product ID
     * @param int $langId Language ID
     * @return array|false Stored analysis data or false
     */
    public function getStoredAnalysis($productId, $langId)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'taxoai_product_analysis`
             WHERE `id_product` = ' . (int) $productId . '
             AND `id_lang` = ' . (int) $langId
        );

        if (!$row) {
            return false;
        }

        // Reconstruct API-like response from stored data
        $rawResponse = !empty($row['raw_response']) ? json_decode($row['raw_response'], true) : null;

        if ($rawResponse) {
            return $rawResponse;
        }

        // Reconstruct from individual fields
        return array(
            'classification' => array(
                'google_category' => $row['google_category'],
                'google_category_id' => (int) $row['google_category_id'],
                'confidence' => (float) $row['confidence'],
            ),
            'seo' => array(
                'optimized_title' => $row['seo_title'],
                'meta_title' => $row['meta_title'],
                'meta_description' => $row['meta_description'],
                'optimized_description' => $row['optimized_description'],
                'keywords' => json_decode($row['keywords'], true),
                'tags' => json_decode($row['tags'], true),
            ),
            'attributes' => json_decode($row['attributes'], true),
            'image_analysis' => !empty($row['image_analysis'])
                ? json_decode($row['image_analysis'], true)
                : null,
        );
    }
}
