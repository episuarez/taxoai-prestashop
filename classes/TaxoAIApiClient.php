<?php
/**
 * TaxoAI API Client
 *
 * Handles all HTTP communication with the TaxoAI API.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TaxoAIApiClient
{
    /**
     * TaxoAI API base URL
     */
    const API_BASE_URL = 'https://api.taxoai.dev';

    /**
     * Request timeout in seconds
     */
    const TIMEOUT = 15;

    /**
     * Analyze a product via the TaxoAI API
     *
     * @param array $data Product data: name, description, price, image_urls, language, analyze_images
     * @return array|false API response data or false on failure
     */
    public static function analyzeProduct(array $data)
    {
        $payload = array(
            'name' => isset($data['name']) ? $data['name'] : '',
            'language' => isset($data['language']) ? $data['language'] : 'es',
        );

        if (!empty($data['description'])) {
            $payload['description'] = $data['description'];
        }
        if (isset($data['price']) && $data['price'] > 0) {
            $payload['price'] = (float) $data['price'];
        }
        if (!empty($data['image_urls'])) {
            $payload['image_urls'] = $data['image_urls'];
        }
        if (isset($data['analyze_images'])) {
            $payload['analyze_images'] = (bool) $data['analyze_images'];
        }

        return self::makeRequest('POST', '/v1/products/analyze', $payload);
    }

    /**
     * Get current API usage statistics
     *
     * @return array|false Usage data or false on failure
     */
    public static function getUsage()
    {
        return self::makeRequest('GET', '/v1/usage');
    }

    /**
     * Search Google product taxonomies
     *
     * @param string $query Search term
     * @param int $limit Maximum results to return
     * @return array|false Search results or false on failure
     */
    public static function searchTaxonomies($query, $limit = 10)
    {
        $params = array(
            'q' => $query,
            'limit' => (int) $limit,
        );

        return self::makeRequest('GET', '/v1/taxonomies/search?' . http_build_query($params));
    }

    /**
     * Submit a batch of products for analysis
     *
     * @param array $products Array of product data objects
     * @return array|false Batch job info or false on failure
     */
    public static function submitBatch(array $products)
    {
        $payload = array(
            'products' => $products,
        );

        return self::makeRequest('POST', '/v1/products/batch', $payload);
    }

    /**
     * Poll a batch job for status and results
     *
     * @param string $jobId The job ID to poll
     * @return array|false Job status data or false on failure
     */
    public static function getJob($jobId)
    {
        return self::makeRequest('GET', '/v1/jobs/' . urlencode($jobId));
    }

    /**
     * Make an HTTP request to the TaxoAI API with exponential backoff retry.
     *
     * Retries on 429 (rate limit), 5xx (server errors), and cURL errors up to
     * $maxTries times. Delays: 1s → 2s → 4s between attempts.
     *
     * @param string $method    HTTP method (GET, POST)
     * @param string $endpoint  API endpoint path
     * @param array|null $body  Request body for POST requests
     * @param int $maxTries     Maximum number of attempts (default 3)
     * @return array|false Decoded response or false on failure
     */
    protected static function makeRequest($method, $endpoint, $body = null, $maxTries = 3)
    {
        $apiKey = Configuration::get('TAXOAI_API_KEY');

        if (empty($apiKey)) {
            self::logError('API key not configured');
            return false;
        }

        $url = self::API_BASE_URL . $endpoint;

        $headers = array(
            'X-API-Key: ' . $apiKey,
            'Accept: application/json',
            'User-Agent: TaxoAI-PrestaShop/1.0.0',
        );

        $jsonBody = null;
        if ($method === 'POST' && $body !== null) {
            $jsonBody = json_encode($body);
        }

        $attempt = 0;
        $delay   = 1; // seconds

        while ($attempt < $maxTries) {
            $attempt++;

            $ch = curl_init();

            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

            $requestHeaders = $headers;
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                if ($jsonBody !== null) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
                    $requestHeaders[] = 'Content-Type: application/json';
                    $requestHeaders[] = 'Content-Length: ' . strlen($jsonBody);
                }
            }

            curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);

            $response  = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            $curlErrno = curl_errno($ch);

            curl_close($ch);

            // Retry on cURL transient errors
            if ($curlErrno !== 0) {
                if ($attempt < $maxTries) {
                    sleep($delay);
                    $delay *= 2;
                    continue;
                }
                if ($curlErrno === CURLE_OPERATION_TIMEDOUT || $curlErrno === CURLE_OPERATION_TIMEOUTED) {
                    self::logError('API request timed out after ' . $attempt . ' attempts: ' . $curlError);
                } else {
                    self::logError('cURL error (' . $curlErrno . ') after ' . $attempt . ' attempts: ' . $curlError);
                }
                return false;
            }

            // Retry on 429 or 5xx
            if (($httpCode === 429 || $httpCode >= 500) && $attempt < $maxTries) {
                sleep(min($delay, 10)); // cap at 10s for UX
                $delay *= 2;
                continue;
            }

            // Handle HTTP error codes
            if ($httpCode < 200 || $httpCode >= 300) {
                $errorMessage = 'API returned HTTP ' . $httpCode;

                $decoded = json_decode($response, true);
                if ($decoded && isset($decoded['error'])) {
                    $errorMessage .= ': ' . $decoded['error'];
                } elseif ($decoded && isset($decoded['message'])) {
                    $errorMessage .= ': ' . $decoded['message'];
                }

                switch ($httpCode) {
                    case 401:
                        $errorMessage = 'Invalid API key (HTTP 401)';
                        break;
                    case 403:
                        $errorMessage = 'API access forbidden (HTTP 403)';
                        break;
                    case 429:
                        $errorMessage = 'API rate limit exceeded (HTTP 429). Please try again later.';
                        break;
                    case 500:
                        $errorMessage = 'TaxoAI server error (HTTP 500). Please try again later.';
                        break;
                    case 502:
                    case 503:
                    case 504:
                        $errorMessage = 'TaxoAI service temporarily unavailable (HTTP ' . $httpCode . ')';
                        break;
                }

                self::logError($errorMessage);
                return false;
            }

            // Decode JSON response
            $decoded = json_decode($response, true);

            if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                self::logError('Failed to decode API response: ' . json_last_error_msg());
                return false;
            }

            return $decoded;
        }

        return false;
    }

    /**
     * Log an error message
     *
     * @param string $message Error message
     */
    protected static function logError($message)
    {
        if (class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog(
                'TaxoAI API: ' . $message,
                3,
                null,
                'TaxoAIApiClient',
                0,
                true
            );
        }
    }
}
