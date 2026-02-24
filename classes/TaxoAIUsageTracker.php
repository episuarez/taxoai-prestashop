<?php
/**
 * TaxoAI Usage Tracker
 *
 * Tracks API usage with server-side verification, local caching, and fallback counting.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAIUsageTracker
{
    /**
     * Cache TTL in seconds (5 minutes)
     */
    const CACHE_TTL = 300;

    /**
     * Free tier product limit
     */
    const FREE_TIER_LIMIT = 25;

    /**
     * Check if the user can perform an analysis
     *
     * @return bool True if analysis is allowed
     */
    public static function canAnalyze()
    {
        $usage = self::getUsage();

        if ($usage === false) {
            // Fallback to local counter when API is unreachable
            return self::canAnalyzeFallback();
        }

        $tier = isset($usage['tier']) ? $usage['tier'] : 'free';
        $used = isset($usage['products_used_this_month']) ? (int) $usage['products_used_this_month'] : 0;
        $limit = isset($usage['products_limit']) ? (int) $usage['products_limit'] : self::FREE_TIER_LIMIT;

        // Non-free tiers always allowed
        if ($tier !== 'free') {
            return true;
        }

        return $used < $limit;
    }

    /**
     * Get current usage data (cached or fresh from API)
     *
     * @return array|false Usage data array or false on failure
     */
    public static function getUsage()
    {
        // Check cache first
        $cachedAt = Configuration::get('TAXOAI_CACHED_AT');

        if ($cachedAt && (time() - (int) $cachedAt) < self::CACHE_TTL) {
            $cachedUsage = Configuration::get('TAXOAI_CACHED_USAGE');
            $cachedTier = Configuration::get('TAXOAI_CACHED_TIER');

            if ($cachedUsage !== false) {
                $decoded = json_decode($cachedUsage, true);
                if ($decoded !== null) {
                    return $decoded;
                }
            }
        }

        // Fetch fresh data from API
        $usage = TaxoAIApiClient::getUsage();

        if ($usage !== false) {
            // Update cache
            Configuration::updateValue('TAXOAI_CACHED_USAGE', json_encode($usage));
            Configuration::updateValue('TAXOAI_CACHED_TIER', isset($usage['tier']) ? $usage['tier'] : 'free');
            Configuration::updateValue('TAXOAI_CACHED_AT', (string) time());

            // Sync local counter with server data
            if (isset($usage['products_used_this_month'])) {
                Configuration::updateValue('TAXOAI_USAGE_COUNT', (int) $usage['products_used_this_month']);
                Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));
            }

            return $usage;
        }

        // API failed - return cached data if available (even if expired)
        $cachedUsage = Configuration::get('TAXOAI_CACHED_USAGE');
        if ($cachedUsage !== false) {
            $decoded = json_decode($cachedUsage, true);
            if ($decoded !== null) {
                return $decoded;
            }
        }

        // No cache available, construct from local data
        return self::getLocalUsageData();
    }

    /**
     * Increment the local usage counter
     */
    public static function increment()
    {
        self::checkMonthRollover();

        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');
        Configuration::updateValue('TAXOAI_USAGE_COUNT', $count + 1);

        // Invalidate cache to force fresh fetch on next getUsage()
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
    }

    /**
     * Check and handle month rollover for local counter
     */
    protected static function checkMonthRollover()
    {
        $storedMonth = Configuration::get('TAXOAI_USAGE_MONTH');
        $currentMonth = date('Y-m');

        if ($storedMonth !== $currentMonth) {
            Configuration::updateValue('TAXOAI_USAGE_COUNT', 0);
            Configuration::updateValue('TAXOAI_USAGE_MONTH', $currentMonth);
            // Invalidate cache
            Configuration::updateValue('TAXOAI_CACHED_AT', '0');
        }
    }

    /**
     * Fallback: check if analysis is allowed using local counter
     *
     * @return bool
     */
    protected static function canAnalyzeFallback()
    {
        self::checkMonthRollover();

        $cachedTier = Configuration::get('TAXOAI_CACHED_TIER');

        // If we previously knew the tier is not free, allow
        if ($cachedTier && $cachedTier !== 'free') {
            return true;
        }

        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');

        return $count < self::FREE_TIER_LIMIT;
    }

    /**
     * Build usage data from local counter
     *
     * @return array
     */
    protected static function getLocalUsageData()
    {
        self::checkMonthRollover();

        $count = (int) Configuration::get('TAXOAI_USAGE_COUNT');
        $tier = Configuration::get('TAXOAI_CACHED_TIER');

        if (empty($tier)) {
            $tier = 'free';
        }

        $limit = ($tier === 'free') ? self::FREE_TIER_LIMIT : 9999;

        return array(
            'tier' => $tier,
            'products_used_this_month' => $count,
            'products_limit' => $limit,
            'percentage_used' => $limit > 0 ? round(($count / $limit) * 100, 1) : 0,
        );
    }

    /**
     * Invalidate the usage cache
     */
    public static function invalidateCache()
    {
        Configuration::updateValue('TAXOAI_CACHED_AT', '0');
    }
}
