<?php
/**
 * TaxoAI Usage Tracker Tests
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

use PHPUnit\Framework\TestCase;

class TaxoAIUsageTrackerTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::reset();
        Configuration::updateValue('TAXOAI_API_KEY', 'test-api-key-12345');
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 0);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
    }

    protected function tearDown(): void
    {
        Configuration::reset();
    }

    public function test_can_analyze_checks_server()
    {
        // With no cached data and no API, falls back to local
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 5);
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');

        $result = TaxoAIUsageTracker::canAnalyze();
        $this->assertTrue($result);
    }

    public function test_blocks_free_tier_at_25()
    {
        // Set local usage at 25 (the free tier limit)
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 25);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');

        // Clear cache to force fallback
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
        Configuration::deleteByName('TAXOAI_CACHED_USAGE');

        $result = TaxoAIUsageTracker::canAnalyze();
        $this->assertFalse($result);
    }

    public function test_allows_paid_tier()
    {
        // Set tier to 'pro' - should always allow
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 100);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'pro');
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
        Configuration::deleteByName('TAXOAI_CACHED_USAGE');

        $result = TaxoAIUsageTracker::canAnalyze();
        $this->assertTrue($result);
    }

    public function test_uses_cache_within_5_minutes()
    {
        // Set cached data that's still fresh (within 5 minutes)
        $cachedData = array(
            'tier' => 'free',
            'products_used_this_month' => 10,
            'products_limit' => 25,
            'percentage_used' => 40.0,
        );

        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) time()); // Just cached

        $usage = TaxoAIUsageTracker::getUsage();

        $this->assertIsArray($usage);
        $this->assertEquals('free', $usage['tier']);
        $this->assertEquals(10, $usage['products_used_this_month']);
        $this->assertEquals(25, $usage['products_limit']);
    }

    public function test_fallback_on_api_failure()
    {
        // No cached data, API will fail (no real server in tests)
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
        Configuration::deleteByName('TAXOAI_CACHED_USAGE');
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 7);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');

        $usage = TaxoAIUsageTracker::getUsage();

        $this->assertIsArray($usage);
        $this->assertEquals(7, $usage['products_used_this_month']);
        $this->assertEquals('free', $usage['tier']);
    }

    public function test_month_rollover_resets_count()
    {
        // Set usage from last month
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 20);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', '2024-01'); // Old month

        // Trigger month check via increment
        TaxoAIUsageTracker::increment();

        // Usage count should have been reset to 0, then incremented to 1
        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');
        $this->assertEquals(1, $count);

        // Month should be updated
        $month = Configuration::get('TAXOAI_USAGE_MONTH');
        $this->assertEquals(date('Y-m'), $month);
    }

    public function test_increment_increases_count()
    {
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 5);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));

        TaxoAIUsageTracker::increment();

        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');
        $this->assertEquals(6, $count);
    }

    public function test_invalidate_cache()
    {
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) time());

        TaxoAIUsageTracker::invalidateCache();

        $cachedAt = Configuration::get('TAXOAI_CACHED_AT');
        $this->assertEquals('0', $cachedAt);
    }

    public function test_free_tier_limit_constant()
    {
        $reflection = new ReflectionClass('TaxoAIUsageTracker');
        $constant = $reflection->getConstant('FREE_TIER_LIMIT');
        $this->assertEquals(25, $constant);
    }

    public function test_cache_ttl_constant()
    {
        $reflection = new ReflectionClass('TaxoAIUsageTracker');
        $constant = $reflection->getConstant('CACHE_TTL');
        $this->assertEquals(300, $constant); // 5 minutes
    }
}
