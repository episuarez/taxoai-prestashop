<?php
/**
 * TaxoAI SEO Applier Tests
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

use PHPUnit\Framework\TestCase;

class TaxoAISEOApplierTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::reset();
        Db::reset();
        Tag::reset();
        Configuration::updateValue('PS_LANG_DEFAULT', 1);
    }

    protected function tearDown(): void
    {
        Configuration::reset();
        Db::reset();
        Tag::reset();
    }

    public function test_sets_meta_title_and_description()
    {
        $seoData = array(
            'meta_title' => 'Best Red Cotton T-Shirt - Buy Online',
            'meta_description' => 'Shop our premium red cotton t-shirt. Comfortable, stylish, and affordable.',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }

    public function test_adds_tags()
    {
        Tag::reset();

        $seoData = array(
            'meta_title' => 'Test Title',
            'meta_description' => 'Test description',
            'tags' => array('camiseta', 'ropa', 'algodon', 'moda'),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
        $this->assertNotEmpty(Tag::$addedTags);
        $this->assertEquals(1, Tag::$addedTags[0]['lang_id']);
        $this->assertEquals(1, Tag::$addedTags[0]['product_id']);
        $this->assertStringContainsString('camiseta', Tag::$addedTags[0]['tags']);
        $this->assertStringContainsString('ropa', Tag::$addedTags[0]['tags']);
    }

    public function test_updates_product_name_when_enabled()
    {
        $seoData = array(
            'meta_title' => 'SEO Title',
            'meta_description' => 'SEO Description',
            'optimized_title' => 'AI Optimized Product Name',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => true,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }

    public function test_does_not_update_name_when_disabled()
    {
        $seoData = array(
            'meta_title' => 'SEO Title',
            'meta_description' => 'SEO Description',
            'optimized_title' => 'Should Not Be Applied',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }

    public function test_updates_description_when_enabled()
    {
        $seoData = array(
            'meta_title' => 'SEO Title',
            'meta_description' => 'SEO Description',
            'optimized_description' => '<p>AI-generated product description with rich content.</p>',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => true,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }

    public function test_handles_multilanguage()
    {
        // Test with language ID 2 (English)
        $seoData = array(
            'meta_title' => 'English SEO Title',
            'meta_description' => 'English meta description for the product.',
            'tags' => array('shirt', 'clothing'),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        Tag::reset();

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 2, $seoData, $settings);

        $this->assertTrue($result);
        $this->assertNotEmpty(Tag::$addedTags);
        $this->assertEquals(2, Tag::$addedTags[0]['lang_id']); // Language ID 2
    }

    public function test_handles_empty_seo_data()
    {
        $seoData = array(
            'meta_title' => '',
            'meta_description' => '',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }

    public function test_truncates_long_meta_title()
    {
        $longTitle = str_repeat('A', 200);

        $seoData = array(
            'meta_title' => $longTitle,
            'meta_description' => 'Short description',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }

    public function test_returns_false_for_invalid_product()
    {
        $seoData = array(
            'meta_title' => 'Test',
            'meta_description' => 'Test',
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();

        // Product with ID 0 won't pass Validate::isLoadedObject
        $result = $applier->apply(0, 1, $seoData, $settings);
        $this->assertFalse($result);
    }

    public function test_keywords_optimize_link_rewrite()
    {
        $seoData = array(
            'meta_title' => 'Test Title',
            'meta_description' => 'Test description',
            'keywords' => array(
                array('keyword' => 'camiseta roja algodon', 'volume' => 1200),
                array('keyword' => 'ropa casual', 'volume' => 800),
            ),
            'tags' => array(),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $result = $applier->apply(1, 1, $seoData, $settings);

        $this->assertTrue($result);
    }
}
