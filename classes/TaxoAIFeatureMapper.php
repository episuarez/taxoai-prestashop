<?php
/**
 * TaxoAI Feature Mapper
 *
 * Maps TaxoAI product attributes to PrestaShop features.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAIFeatureMapper
{
    /**
     * Feature name mapping from API attributes to PrestaShop feature names
     */
    const FEATURE_MAP = array(
        'color' => 'Color',
        'material' => 'Material',
        'gender' => 'Gender',
        'style' => 'Style',
    );

    /**
     * Map TaxoAI attributes to PrestaShop product features
     *
     * @param int $productId PrestaShop product ID
     * @param int $langId Language ID
     * @param array $attributes Attributes from TaxoAI API response
     * @return bool True on success
     */
    public function mapFeatures($productId, $langId, array $attributes)
    {
        $productId = (int) $productId;
        $langId = (int) $langId;

        if (!Configuration::get('TAXOAI_AUTO_CREATE_FEATURES')) {
            return false;
        }

        foreach (self::FEATURE_MAP as $apiKey => $featureName) {
            if (!isset($attributes[$apiKey]) || empty($attributes[$apiKey])) {
                continue;
            }

            $values = $attributes[$apiKey];

            // Normalize to array (color returns array, others may be string)
            if (!is_array($values)) {
                $values = array($values);
            }

            // Get or create the feature
            $featureId = $this->getOrCreateFeature($featureName, $langId);

            if (!$featureId) {
                continue;
            }

            // Process each value
            foreach ($values as $value) {
                $value = trim((string) $value);
                if (empty($value)) {
                    continue;
                }

                // Get or create the feature value
                $featureValueId = $this->getOrCreateFeatureValue($featureId, $value, $langId);

                if ($featureValueId) {
                    // Associate feature value with product
                    $this->setProductFeature($productId, $featureId, $featureValueId);
                }
            }
        }

        // Handle extra attributes
        if (isset($attributes['extra']) && is_array($attributes['extra'])) {
            $this->mapExtraAttributes($productId, $langId, $attributes['extra']);
        }

        return true;
    }

    /**
     * Get or create a PrestaShop feature by name
     *
     * @param string $name Feature name
     * @param int $langId Language ID
     * @return int|false Feature ID or false on failure
     */
    protected function getOrCreateFeature($name, $langId)
    {
        // Search for existing feature
        $featureId = $this->findFeatureByName($name, $langId);

        if ($featureId) {
            return $featureId;
        }

        // Create new feature
        $feature = new Feature();

        $languages = Language::getLanguages(false);
        foreach ($languages as $lang) {
            $feature->name[$lang['id_lang']] = $name;
        }

        if ($feature->add()) {
            return (int) $feature->id;
        }

        return false;
    }

    /**
     * Find a feature by name
     *
     * @param string $name Feature name
     * @param int $langId Language ID
     * @return int|false Feature ID or false if not found
     */
    protected function findFeatureByName($name, $langId)
    {
        $result = Db::getInstance()->getValue(
            'SELECT fl.`id_feature`
             FROM `' . _DB_PREFIX_ . 'feature_lang` fl
             WHERE fl.`name` = \'' . pSQL($name) . '\'
             AND fl.`id_lang` = ' . (int) $langId . '
             LIMIT 1'
        );

        return $result ? (int) $result : false;
    }

    /**
     * Get or create a feature value
     *
     * @param int $featureId Feature ID
     * @param string $value Feature value text
     * @param int $langId Language ID
     * @return int|false Feature value ID or false on failure
     */
    protected function getOrCreateFeatureValue($featureId, $value, $langId)
    {
        // Search for existing feature value
        $featureValueId = $this->findFeatureValue($featureId, $value, $langId);

        if ($featureValueId) {
            return $featureValueId;
        }

        // Create new feature value
        $featureValue = new FeatureValue();
        $featureValue->id_feature = (int) $featureId;
        $featureValue->custom = 0;

        $languages = Language::getLanguages(false);
        foreach ($languages as $lang) {
            $featureValue->value[$lang['id_lang']] = $value;
        }

        if ($featureValue->add()) {
            return (int) $featureValue->id;
        }

        return false;
    }

    /**
     * Find an existing feature value
     *
     * @param int $featureId Feature ID
     * @param string $value Value text
     * @param int $langId Language ID
     * @return int|false Feature value ID or false if not found
     */
    protected function findFeatureValue($featureId, $value, $langId)
    {
        $result = Db::getInstance()->getValue(
            'SELECT fv.`id_feature_value`
             FROM `' . _DB_PREFIX_ . 'feature_value` fv
             INNER JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl
                ON fv.`id_feature_value` = fvl.`id_feature_value`
             WHERE fv.`id_feature` = ' . (int) $featureId . '
             AND fvl.`value` = \'' . pSQL($value) . '\'
             AND fvl.`id_lang` = ' . (int) $langId . '
             LIMIT 1'
        );

        return $result ? (int) $result : false;
    }

    /**
     * Set a feature value on a product
     *
     * @param int $productId Product ID
     * @param int $featureId Feature ID
     * @param int $featureValueId Feature value ID
     */
    protected function setProductFeature($productId, $featureId, $featureValueId)
    {
        // Check if this exact feature+value already exists for the product
        $exists = Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'feature_product`
             WHERE `id_product` = ' . (int) $productId . '
             AND `id_feature` = ' . (int) $featureId . '
             AND `id_feature_value` = ' . (int) $featureValueId
        );

        if ((int) $exists > 0) {
            return;
        }

        // Remove existing values for this feature on this product (replace)
        Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'feature_product`
             WHERE `id_product` = ' . (int) $productId . '
             AND `id_feature` = ' . (int) $featureId
        );

        // Insert new feature value
        Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'feature_product`
             (`id_feature`, `id_product`, `id_feature_value`)
             VALUES (' . (int) $featureId . ', ' . (int) $productId . ', ' . (int) $featureValueId . ')'
        );
    }

    /**
     * Map extra attributes as custom features
     *
     * @param int $productId Product ID
     * @param int $langId Language ID
     * @param array $extras Extra attribute key-value pairs
     */
    protected function mapExtraAttributes($productId, $langId, array $extras)
    {
        foreach ($extras as $key => $value) {
            if (empty($value)) {
                continue;
            }

            $featureName = ucfirst(str_replace('_', ' ', $key));
            $featureId = $this->getOrCreateFeature($featureName, $langId);

            if (!$featureId) {
                continue;
            }

            $values = is_array($value) ? $value : array($value);

            foreach ($values as $val) {
                $val = trim((string) $val);
                if (empty($val)) {
                    continue;
                }

                $featureValueId = $this->getOrCreateFeatureValue($featureId, $val, $langId);
                if ($featureValueId) {
                    $this->setProductFeature($productId, $featureId, $featureValueId);
                }
            }
        }
    }
}
