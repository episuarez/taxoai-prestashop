<?php
/**
 * TaxoAI Category Mapper Tests
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

use PHPUnit\Framework\TestCase;

class TaxoAICategoryMapperTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::reset();
        Db::reset();

        Configuration::updateValue('TAXOAI_AUTO_MAP_CATEGORIES', 1);
        Configuration::updateValue('PS_LANG_DEFAULT', 1);
        Configuration::updateValue('PS_ROOT_CATEGORY', 2);
    }

    protected function tearDown(): void
    {
        Configuration::reset();
        Db::reset();
    }

    public function test_stores_google_category_id()
    {
        $mapper = new TaxoAICategoryMapper();
        $result = $mapper->mapCategory(1, 'Apparel & Accessories > Clothing > Shirts', 5388);

        // Verify an UPDATE query was executed for the analysis table
        $db = Db::getInstance();
        $found = false;
        foreach ($db->queries as $query) {
            if (strpos($query, 'google_category_id') !== false && strpos($query, '5388') !== false) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Should store google_category_id in analysis table');
    }

    public function test_finds_existing_category()
    {
        $mapper = new TaxoAICategoryMapper();

        // The mapper should attempt to search for the leaf category name
        $result = $mapper->mapCategory(1, 'Apparel & Accessories > Clothing > Shirts', 5388);

        // Verify a SELECT query was made to search for the category
        $db = Db::getInstance();
        $found = false;
        foreach ($db->queries as $query) {
            if (strpos($query, 'category_lang') !== false && strpos($query, 'Shirts') !== false) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Should search for existing PrestaShop category by name');
    }

    public function test_creates_category_when_auto_create()
    {
        Configuration::updateValue('TAXOAI_AUTO_MAP_CATEGORIES', 1);

        $mapper = new TaxoAICategoryMapper();

        // With our stubs, the category won't be found, so it should attempt to create one
        $result = $mapper->mapCategory(1, 'Electronics > Computers > Laptops', 328);

        // The mapper should have tried to find or create "Google Shopping" parent
        $db = Db::getInstance();
        $searchedForParent = false;
        foreach ($db->queries as $query) {
            if (strpos($query, 'Google Shopping') !== false) {
                $searchedForParent = true;
                break;
            }
        }
        $this->assertTrue($searchedForParent, 'Should search for Google Shopping parent category');
    }

    public function test_does_not_map_when_disabled()
    {
        Configuration::updateValue('TAXOAI_AUTO_MAP_CATEGORIES', 0);

        $mapper = new TaxoAICategoryMapper();
        $result = $mapper->mapCategory(1, 'Test > Category', 123);

        // Should return true (stored google_category_id) but not search for categories
        $this->assertTrue($result);

        // Verify no category search was made
        $db = Db::getInstance();
        $searchedCategory = false;
        foreach ($db->queries as $query) {
            if (strpos($query, 'category_lang') !== false && strpos($query, 'Category') !== false) {
                $searchedCategory = true;
                break;
            }
        }
        $this->assertFalse($searchedCategory, 'Should not search for categories when auto-map is disabled');
    }

    public function test_handles_empty_google_category()
    {
        $mapper = new TaxoAICategoryMapper();
        $result = $mapper->mapCategory(1, '', 0);

        // Should return false for empty category with auto-map enabled
        $this->assertFalse($result);
    }

    public function test_extracts_leaf_category_name()
    {
        $mapper = new TaxoAICategoryMapper();

        // Test with deep category path
        $result = $mapper->mapCategory(1, 'Animals & Pet Supplies > Pet Supplies > Dog Supplies > Dog Beds', 6239);

        $db = Db::getInstance();
        $searchedForLeaf = false;
        foreach ($db->queries as $query) {
            if (strpos($query, 'Dog Beds') !== false) {
                $searchedForLeaf = true;
                break;
            }
        }
        $this->assertTrue($searchedForLeaf, 'Should extract and search for the leaf category name');
    }

    public function test_stores_zero_category_id_gracefully()
    {
        $mapper = new TaxoAICategoryMapper();
        $result = $mapper->mapCategory(1, 'Some > Category', 0);

        // Should not fail on zero category ID
        $db = Db::getInstance();
        $updatedZero = false;
        foreach ($db->queries as $query) {
            if (strpos($query, 'google_category_id') !== false && strpos($query, '= 0') !== false) {
                $updatedZero = true;
                break;
            }
        }
        // Zero ID should be skipped in storeGoogleCategoryId
        $this->assertFalse($updatedZero);
    }
}
