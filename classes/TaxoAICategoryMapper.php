<?php
/**
 * TaxoAI Category Mapper
 *
 * Maps Google Product Taxonomy categories to PrestaShop categories.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAICategoryMapper
{
    /**
     * Map a Google taxonomy category to a PrestaShop category
     *
     * @param int $productId PrestaShop product ID
     * @param string $googleCategory Full Google category path
     * @param int $googleCategoryId Google category ID
     * @return bool True on success
     */
    public function mapCategory($productId, $googleCategory, $googleCategoryId)
    {
        $productId = (int) $productId;
        $googleCategoryId = (int) $googleCategoryId;

        // Always store the Google category ID in the analysis table (for feed export)
        $this->storeGoogleCategoryId($productId, $googleCategoryId);

        // Only auto-map if setting is enabled
        if (!Configuration::get('TAXOAI_AUTO_MAP_CATEGORIES')) {
            return true;
        }

        if (empty($googleCategory)) {
            return false;
        }

        $langId = (int) Configuration::get('PS_LANG_DEFAULT');

        // Extract the leaf category name from the full path
        // Example: "Apparel & Accessories > Clothing > Dresses" -> "Dresses"
        $categoryParts = explode('>', $googleCategory);
        $leafName = trim(end($categoryParts));

        if (empty($leafName)) {
            return false;
        }

        // Search for matching PrestaShop category by name
        $psCategoryId = $this->findCategoryByName($leafName, $langId);

        if ($psCategoryId) {
            // Associate product with the found category
            $this->associateProductWithCategory($productId, $psCategoryId);
            return true;
        }

        // If auto-create is enabled, create the category
        if (Configuration::get('TAXOAI_AUTO_MAP_CATEGORIES')) {
            $parentId = $this->getOrCreateGoogleShoppingParent($langId);

            if ($parentId) {
                $newCategoryId = $this->createCategory($leafName, $parentId, $langId);

                if ($newCategoryId) {
                    $this->associateProductWithCategory($productId, $newCategoryId);
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Store the Google category ID in the analysis table
     *
     * @param int $productId Product ID
     * @param int $googleCategoryId Google category ID
     */
    protected function storeGoogleCategoryId($productId, $googleCategoryId)
    {
        if ($googleCategoryId <= 0) {
            return;
        }

        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'taxoai_product_analysis`
             SET `google_category_id` = ' . (int) $googleCategoryId . '
             WHERE `id_product` = ' . (int) $productId
        );
    }

    /**
     * Find a PrestaShop category by name
     *
     * @param string $name Category name to search
     * @param int $langId Language ID
     * @return int|false Category ID or false if not found
     */
    protected function findCategoryByName($name, $langId)
    {
        $result = Db::getInstance()->getValue(
            'SELECT cl.`id_category`
             FROM `' . _DB_PREFIX_ . 'category_lang` cl
             INNER JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = cl.`id_category`
             WHERE cl.`name` = \'' . pSQL($name) . '\'
             AND cl.`id_lang` = ' . (int) $langId . '
             AND c.`active` = 1
             ORDER BY c.`level_depth` DESC
             LIMIT 1'
        );

        return $result ? (int) $result : false;
    }

    /**
     * Get or create the "Google Shopping" parent category
     *
     * @param int $langId Language ID
     * @return int|false Parent category ID or false on failure
     */
    protected function getOrCreateGoogleShoppingParent($langId)
    {
        $parentName = 'Google Shopping';

        // Check if it already exists
        $existingId = $this->findCategoryByName($parentName, $langId);

        if ($existingId) {
            return $existingId;
        }

        // Create it under the root category
        $rootCategoryId = (int) Configuration::get('PS_ROOT_CATEGORY');

        if (!$rootCategoryId) {
            $rootCategoryId = 2; // Default Home category
        }

        return $this->createCategory($parentName, $rootCategoryId, $langId);
    }

    /**
     * Create a new PrestaShop category
     *
     * @param string $name Category name
     * @param int $parentId Parent category ID
     * @param int $langId Language ID
     * @return int|false New category ID or false on failure
     */
    protected function createCategory($name, $parentId, $langId)
    {
        $category = new Category();

        $languages = Language::getLanguages(false);
        foreach ($languages as $lang) {
            $category->name[$lang['id_lang']] = $name;
            $category->link_rewrite[$lang['id_lang']] = Tools::str2url($name);
            $category->description[$lang['id_lang']] = '';
        }

        $category->id_parent = (int) $parentId;
        $category->active = 1;
        $category->id_shop_default = (int) Context::getContext()->shop->id;

        if ($category->add()) {
            // Associate with current shop
            $category->associateTo(array((int) Context::getContext()->shop->id));
            return (int) $category->id;
        }

        return false;
    }

    /**
     * Associate a product with a category
     *
     * @param int $productId Product ID
     * @param int $categoryId Category ID
     */
    protected function associateProductWithCategory($productId, $categoryId)
    {
        $product = new Product($productId);

        if (!Validate::isLoadedObject($product)) {
            return;
        }

        // Get current categories
        $currentCategories = $product->getCategories();

        if (!is_array($currentCategories)) {
            $currentCategories = array();
        }

        // Add new category if not already associated
        if (!in_array($categoryId, $currentCategories)) {
            $currentCategories[] = (int) $categoryId;
            $product->updateCategories($currentCategories);
        }
    }
}
