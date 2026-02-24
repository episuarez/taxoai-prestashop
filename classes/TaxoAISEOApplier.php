<?php
/**
 * TaxoAI SEO Applier
 *
 * Applies SEO data from TaxoAI analysis to PrestaShop products.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAISEOApplier
{
    /**
     * Apply SEO data to a product
     *
     * @param int $productId PrestaShop product ID
     * @param int $langId Language ID
     * @param array $seoData SEO data from TaxoAI API response
     * @param array $settings Module settings array
     * @return bool True on success
     */
    public function apply($productId, $langId, array $seoData, array $settings)
    {
        $productId = (int) $productId;
        $langId = (int) $langId;

        $product = new Product($productId, false, $langId);

        if (!Validate::isLoadedObject($product)) {
            return false;
        }

        $updated = false;

        // Update meta title
        if (!empty($seoData['meta_title'])) {
            $metaTitle = $this->sanitizeMetaTitle($seoData['meta_title']);
            if (is_array($product->meta_title)) {
                $product->meta_title[$langId] = $metaTitle;
            } else {
                $product->meta_title = array($langId => $metaTitle);
            }
            $updated = true;
        }

        // Update meta description
        if (!empty($seoData['meta_description'])) {
            $metaDescription = $this->sanitizeMetaDescription($seoData['meta_description']);
            if (is_array($product->meta_description)) {
                $product->meta_description[$langId] = $metaDescription;
            } else {
                $product->meta_description = array($langId => $metaDescription);
            }
            $updated = true;
        }

        // Update product name if enabled
        if (!empty($settings['update_name']) && !empty($seoData['optimized_title'])) {
            $optimizedTitle = $this->sanitizeProductName($seoData['optimized_title']);
            if (is_array($product->name)) {
                $product->name[$langId] = $optimizedTitle;
            } else {
                $product->name = array($langId => $optimizedTitle);
            }

            // Update link_rewrite based on new name
            $linkRewrite = Tools::str2url($optimizedTitle);
            if (!empty($linkRewrite)) {
                if (is_array($product->link_rewrite)) {
                    $product->link_rewrite[$langId] = $linkRewrite;
                } else {
                    $product->link_rewrite = array($langId => $linkRewrite);
                }
            }

            $updated = true;
        }

        // Update product description if enabled
        if (!empty($settings['update_description']) && !empty($seoData['optimized_description'])) {
            $optimizedDescription = $seoData['optimized_description'];
            if (is_array($product->description)) {
                $product->description[$langId] = $optimizedDescription;
            } else {
                $product->description = array($langId => $optimizedDescription);
            }
            $updated = true;
        }

        // Optimize link_rewrite from keywords if not already updated
        if (empty($settings['update_name']) && !empty($seoData['keywords'])) {
            $linkRewrite = $this->buildLinkRewriteFromKeywords($seoData['keywords'], $product, $langId);
            if ($linkRewrite) {
                if (is_array($product->link_rewrite)) {
                    $product->link_rewrite[$langId] = $linkRewrite;
                } else {
                    $product->link_rewrite = array($langId => $linkRewrite);
                }
                $updated = true;
            }
        }

        // Save product
        if ($updated) {
            $product->save();
        }

        // Add tags
        if (!empty($seoData['tags'])) {
            $this->addTags($productId, $langId, $seoData['tags']);
        }

        return true;
    }

    /**
     * Add tags to a product
     *
     * @param int $productId Product ID
     * @param int $langId Language ID
     * @param array $tags Array of tag strings
     */
    protected function addTags($productId, $langId, array $tags)
    {
        if (empty($tags)) {
            return;
        }

        // Convert array to comma-separated string for Tag::addTags
        $tagString = implode(',', array_map('trim', $tags));

        Tag::addTags($langId, $productId, $tagString);
    }

    /**
     * Sanitize meta title (max 128 chars for PrestaShop)
     *
     * @param string $title Meta title
     * @return string Sanitized title
     */
    protected function sanitizeMetaTitle($title)
    {
        $title = strip_tags($title);
        $title = trim($title);

        if (Tools::strlen($title) > 128) {
            $title = Tools::substr($title, 0, 125) . '...';
        }

        return $title;
    }

    /**
     * Sanitize meta description (max 512 chars for PrestaShop)
     *
     * @param string $description Meta description
     * @return string Sanitized description
     */
    protected function sanitizeMetaDescription($description)
    {
        $description = strip_tags($description);
        $description = trim($description);

        if (Tools::strlen($description) > 512) {
            $description = Tools::substr($description, 0, 509) . '...';
        }

        return $description;
    }

    /**
     * Sanitize product name (max 128 chars)
     *
     * @param string $name Product name
     * @return string Sanitized name
     */
    protected function sanitizeProductName($name)
    {
        $name = strip_tags($name);
        $name = trim($name);

        if (Tools::strlen($name) > 128) {
            $name = Tools::substr($name, 0, 128);
        }

        return $name;
    }

    /**
     * Build optimized link_rewrite from top keywords
     *
     * @param array $keywords Keywords from API (array of {keyword, volume} objects)
     * @param Product $product Product object
     * @param int $langId Language ID
     * @return string|false Optimized link_rewrite or false if not applicable
     */
    protected function buildLinkRewriteFromKeywords(array $keywords, $product, $langId)
    {
        if (empty($keywords)) {
            return false;
        }

        // Sort by volume (highest first)
        usort($keywords, function ($a, $b) {
            $volA = isset($a['volume']) ? (int) $a['volume'] : 0;
            $volB = isset($b['volume']) ? (int) $b['volume'] : 0;
            return $volB - $volA;
        });

        // Use top keyword to build link_rewrite
        $topKeyword = isset($keywords[0]['keyword']) ? $keywords[0]['keyword'] : '';

        if (empty($topKeyword)) {
            return false;
        }

        $linkRewrite = Tools::str2url($topKeyword);

        // Ensure it's not empty and not too long
        if (empty($linkRewrite) || Tools::strlen($linkRewrite) > 128) {
            return false;
        }

        // Ensure uniqueness by checking existing link_rewrites
        $existing = Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_lang`
             WHERE `link_rewrite` = \'' . pSQL($linkRewrite) . '\'
             AND `id_lang` = ' . (int) $langId . '
             AND `id_product` != ' . (int) $product->id
        );

        if ((int) $existing > 0) {
            $linkRewrite .= '-' . (int) $product->id;
        }

        return $linkRewrite;
    }
}
