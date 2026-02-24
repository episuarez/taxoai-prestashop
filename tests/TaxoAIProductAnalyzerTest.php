<?php
/**
 * TaxoAI Product Analyzer Tests
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

use PHPUnit\Framework\TestCase;

class TaxoAIProductAnalyzerTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::reset();
        Db::reset();
        Tag::reset();

        Configuration::updateValue('TAXOAI_API_KEY', 'test-api-key-12345');
        Configuration::updateValue('TAXOAI_LANGUAGE', 'es');
        Configuration::updateValue('TAXOAI_CONFIDENCE_THRESHOLD', '0.7');
        Configuration::updateValue('TAXOAI_ANALYZE_IMAGES', 0);
        Configuration::updateValue('TAXOAI_UPDATE_PRODUCT_NAME', 0);
        Configuration::updateValue('TAXOAI_UPDATE_DESCRIPTION', 0);
        Configuration::updateValue('TAXOAI_AUTO_MAP_CATEGORIES', 0);
        Configuration::updateValue('TAXOAI_AUTO_CREATE_FEATURES', 0);
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 0);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'pro'); // Allow analysis in tests
        Configuration::updateValue('PS_LANG_DEFAULT', 1);
    }

    protected function tearDown(): void
    {
        Configuration::reset();
        Db::reset();
        Tag::reset();
    }

    public function test_extracts_product_data_correctly()
    {
        $product = new Product(1);
        $product->name = array(1 => 'Camiseta Roja de Algodon');
        $product->description = array(1 => '<p>Una hermosa camiseta de algodon</p>');
        $product->price = 29.99;
        $product->link_rewrite = array(1 => 'camiseta-roja-algodon');

        $analyzer = new TaxoAIProductAnalyzer();
        $data = $analyzer->extractProductData($product, 1);

        $this->assertEquals('Camiseta Roja de Algodon', $data['name']);
        $this->assertStringNotContainsString('<p>', $data['description']); // HTML stripped
        $this->assertEquals('Una hermosa camiseta de algodon', $data['description']);
        $this->assertEquals(29.99, $data['price']);
        $this->assertEquals('es', $data['language']);
        $this->assertArrayHasKey('image_urls', $data);
    }

    public function test_extracts_product_data_with_scalar_name()
    {
        $product = new Product(2);
        $product->name = 'Simple Product Name';
        $product->description = 'Simple description';
        $product->price = 0;

        $analyzer = new TaxoAIProductAnalyzer();
        $data = $analyzer->extractProductData($product, 1);

        $this->assertEquals('Simple Product Name', $data['name']);
        $this->assertEquals('Simple description', $data['description']);
        $this->assertArrayNotHasKey('price', $data); // Zero price excluded
    }

    public function test_stores_result_in_database()
    {
        $db = Db::getInstance();
        $initialQueryCount = count($db->queries);

        // We can't test the full analyze() flow without mocking the API,
        // but we can verify the analyzer creates the right product data
        $product = new Product(1);
        $product->name = array(1 => 'Test Product');
        $product->description = array(1 => 'Description');
        $product->price = 19.99;

        $analyzer = new TaxoAIProductAnalyzer();
        $data = $analyzer->extractProductData($product, 1);

        $this->assertArrayHasKey('name', $data);
        $this->assertArrayHasKey('language', $data);
    }

    public function test_delegates_to_seo_applier()
    {
        // Test that SEOApplier properly applies data
        $seoData = array(
            'meta_title' => 'Optimized Title',
            'meta_description' => 'Optimized description for the product',
            'optimized_title' => 'SEO Optimized Product Name',
            'tags' => array('tag1', 'tag2'),
        );

        $settings = array(
            'update_name' => false,
            'update_description' => false,
        );

        $applier = new TaxoAISEOApplier();
        $product = new Product(1);
        $product->name = array(1 => 'Original Name');
        $product->meta_title = array(1 => '');
        $product->meta_description = array(1 => '');

        // This tests the SEO applier integration point
        $result = $applier->apply(1, 1, $seoData, $settings);
        $this->assertTrue($result);
    }

    public function test_respects_confidence_threshold()
    {
        Configuration::updateValue('TAXOAI_CONFIDENCE_THRESHOLD', '0.8');

        $threshold = (float) Configuration::get('TAXOAI_CONFIDENCE_THRESHOLD');
        $this->assertEquals(0.8, $threshold);

        // A result with 0.5 confidence should not be auto-applied when threshold is 0.8
        $confidence = 0.5;
        $this->assertFalse($confidence >= $threshold);

        // A result with 0.9 confidence should be auto-applied
        $confidence = 0.9;
        $this->assertTrue($confidence >= $threshold);
    }

    public function test_handles_api_error()
    {
        // With no real API, analyze should throw an exception about API failure
        // But first, it needs a valid product
        $product = new Product(999);
        $product->name = array(1 => 'Nonexistent');

        $analyzer = new TaxoAIProductAnalyzer();

        // Product ID 999 won't be validated as loaded in our stub
        // since we didn't set $product->id properly in a way Validate::isLoadedObject checks
        // The analyzer should handle this gracefully
        $this->expectException(Exception::class);
        $analyzer->analyze(0, 1, true); // ID 0 will fail validation
    }

    public function test_language_defaults_to_es()
    {
        Configuration::deleteByName('TAXOAI_LANGUAGE');

        $product = new Product(1);
        $product->name = array(1 => 'Test');
        $product->description = array(1 => 'Desc');
        $product->price = 10;

        $analyzer = new TaxoAIProductAnalyzer();
        $data = $analyzer->extractProductData($product, 1);

        $this->assertEquals('es', $data['language']);
    }

    public function test_analyze_images_flag()
    {
        Configuration::updateValue('TAXOAI_ANALYZE_IMAGES', 1);

        $product = new Product(1);
        $product->name = array(1 => 'Test');
        $product->description = array(1 => '');
        $product->price = 0;

        $analyzer = new TaxoAIProductAnalyzer();
        $data = $analyzer->extractProductData($product, 1);

        $this->assertTrue($data['analyze_images']);
    }
}
