<?php
/**
 * TaxoAI Free Tier Security Tests
 *
 * Verifies that free tier usage limits cannot be bypassed
 * through local counter manipulation.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

use PHPUnit\Framework\TestCase;

class TaxoAIFreeTierSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::reset();
        Configuration::updateValue('TAXOAI_API_KEY', 'test-api-key');
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
    }

    protected function tearDown(): void
    {
        Configuration::reset();
    }

    public function test_server_usage_check_before_analysis()
    {
        // When API is reachable, server-side check should be primary
        $cachedData = array(
            'tier' => 'free',
            'products_used_this_month' => 24,
            'products_limit' => 25,
            'percentage_used' => 96.0,
        );

        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) time());

        // At 24/25, should still allow
        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertTrue($canAnalyze);

        // At 25/25, should block
        $cachedData['products_used_this_month'] = 25;
        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));

        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertFalse($canAnalyze);
    }

    public function test_local_reset_does_not_bypass()
    {
        // Even if someone resets local counter, cached server data should be used
        $cachedData = array(
            'tier' => 'free',
            'products_used_this_month' => 25,
            'products_limit' => 25,
            'percentage_used' => 100.0,
        );

        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) time());

        // Reset local counter (simulating bypass attempt)
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 0);

        // Should still be blocked because cached server data says 25/25
        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertFalse($canAnalyze);
    }

    public function test_cache_expiration()
    {
        // Expired cache should trigger fresh API call
        $cachedData = array(
            'tier' => 'free',
            'products_used_this_month' => 10,
            'products_limit' => 25,
            'percentage_used' => 40.0,
        );

        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');
        // Set cache time to 6 minutes ago (beyond 5-min TTL)
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) (time() - 360));

        // Should still return data (either fresh or expired cache as fallback)
        $usage = TaxoAIUsageTracker::getUsage();
        $this->assertIsArray($usage);
    }

    public function test_paid_tier_bypass()
    {
        // Paid tiers should always be allowed regardless of count
        $cachedData = array(
            'tier' => 'pro',
            'products_used_this_month' => 500,
            'products_limit' => 1000,
            'percentage_used' => 50.0,
        );

        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'pro');
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) time());

        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertTrue($canAnalyze);
    }

    public function test_enterprise_tier_always_allowed()
    {
        $cachedData = array(
            'tier' => 'enterprise',
            'products_used_this_month' => 9999,
            'products_limit' => 99999,
            'percentage_used' => 10.0,
        );

        Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($cachedData));
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'enterprise');
        Configuration::updateValue('TAXOAI_CACHED_AT', (string) time());

        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertTrue($canAnalyze);
    }

    public function test_fallback_blocks_free_at_limit()
    {
        // No cached data, API unreachable - should use local counter
        Configuration::deleteByName('TAXOAI_CACHED_USAGE');
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'free');
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 25);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));

        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertFalse($canAnalyze);
    }

    public function test_fallback_allows_paid_tier_cached()
    {
        // No cached usage, but tier was previously cached as 'pro'
        Configuration::deleteByName('TAXOAI_CACHED_USAGE');
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
        Configuration::updateValue('TAXOAI_CACHED_TIER', 'pro');
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 500);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));

        $canAnalyze = TaxoAIUsageTracker::canAnalyze();
        $this->assertTrue($canAnalyze);
    }

    public function test_fresh_install_defaults_to_free()
    {
        // No configuration at all - should default to free tier behavior
        Configuration::reset();
        Configuration::updateValue('TAXOAI_API_KEY', 'test-key');

        $usage = TaxoAIUsageTracker::getUsage();

        $this->assertIsArray($usage);
        $this->assertEquals('free', $usage['tier']);
        $this->assertEquals(0, $usage['products_used_this_month']);
    }

    public function test_concurrent_increment_safety()
    {
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 23);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));

        // Simulate multiple increments
        TaxoAIUsageTracker::increment();
        TaxoAIUsageTracker::increment();

        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');
        $this->assertEquals(25, $count);

        // One more should still increment (enforcement is in canAnalyze, not increment)
        TaxoAIUsageTracker::increment();
        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');
        $this->assertEquals(26, $count);
    }
}
