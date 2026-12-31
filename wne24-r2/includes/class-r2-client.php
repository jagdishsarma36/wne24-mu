<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_R2_Client {

    private static $region = 'auto';

    private static $service = 's3';

    /**
     * Verify R2 configuration.
     */
    public static function is_configured() {

        $required = [
            'WNE_R2_ACCOUNT_ID',
            'WNE_R2_ACCESS_KEY',
            'WNE_R2_SECRET_KEY',
            'WNE_R2_BUCKET',
            'WNE_R2_ENDPOINT',
            'WNE_R2_PUBLIC_URL',
        ];

        foreach ($required as $constant) {

            if (
                !defined($constant) ||
                constant($constant) === ''
            ) {
                return false;
            }
        }

        return function_exists('curl_init');
    }

    /**
     * Upload JSON to R2.
     */
    public static function put($key, $body) {

        return self::request('PUT', $key, $body);
    }

    /**
     * Delete object from R2.
     */
    public static function delete($key) {

        return self::request('DELETE', $key, '');
    }

    private static function request(
        $method,
        $key,
        $body = '',
        $config = []
    ) {
    
        if (!function_exists('curl_init')) {
            return new WP_Error(
                'wne_r2_curl_missing',
                'PHP cURL extension is not enabled.'
            );
        }
    
        /**
         * Default configuration: primary R2 account.
         */
        $default_config = [
            'account_id' => defined('WNE_R2_ACCOUNT_ID')
                ? WNE_R2_ACCOUNT_ID : '',
    
            'access_key' => defined('WNE_R2_ACCESS_KEY')
                ? WNE_R2_ACCESS_KEY : '',
    
            'secret_key' => defined('WNE_R2_SECRET_KEY')
                ? WNE_R2_SECRET_KEY : '',
    
            'bucket' => defined('WNE_R2_BUCKET')
                ? WNE_R2_BUCKET : '',
    
            'endpoint' => defined('WNE_R2_ENDPOINT')
                ? WNE_R2_ENDPOINT : '',
    
            'content_type' => 'application/json',
        ];
    
        /**
         * Merge selected account configuration.
         */
        $config = wp_parse_args(
            is_array($config) ? $config : [],
            $default_config
        );
    
        /**
         * Validate configuration.
         */
        $required = [
            'account_id',
            'access_key',
            'secret_key',
            'bucket',
            'endpoint',
        ];
    
        foreach ($required as $field) {
    
            if (
                !isset($config[$field]) ||
                trim((string) $config[$field]) === ''
            ) {
    
                return new WP_Error(
                    'wne_r2_config_missing',
                    'Missing R2 configuration: ' . $field
                );
            }
        }
    
        $endpoint = rtrim($config['endpoint'], '/');
    
        $endpoint_data = parse_url($endpoint);
    
        $host = $endpoint_data['host'] ?? '';
    
        if (!$host) {
    
            return new WP_Error(
                'wne_r2_invalid_endpoint',
                'Invalid R2 endpoint.'
            );
        }
    
        /**
         * Normalize request values.
         */
        $method = strtoupper($method);
    
        $key = ltrim($key, '/');
    
        $content_type = !empty($config['content_type'])
            ? trim($config['content_type'])
            : 'application/json';
    
        /**
         * Encode bucket and object key.
         */
        $encoded_bucket = rawurlencode($config['bucket']);
    
        $encoded_key = implode(
            '/',
            array_map('rawurlencode', explode('/', $key))
        );
    
        $uri = '/' . $encoded_bucket . '/' . $encoded_key;
    
        $url = $endpoint . $uri;
    
        /**
         * AWS Signature V4 date and payload.
         */
        $date = gmdate('Ymd');
    
        $timestamp = gmdate('Ymd\THis\Z');
    
        $payload_hash = hash('sha256', $body);
    
        /**
         * Canonical headers.
         */
        $headers = [
            'content-type' => $content_type,
            'host' => $host,
            'x-amz-content-sha256' => $payload_hash,
            'x-amz-date' => $timestamp,
        ];
    
        ksort($headers);
    
        $canonical_headers = '';
    
        foreach ($headers as $name => $value) {
    
            $canonical_headers .=
                $name . ':' . trim($value) . "\n";
        }
    
        $signed_headers = implode(
            ';',
            array_keys($headers)
        );
    
        /**
         * Canonical request.
         *
         * Keep the extra newline after canonical headers.
         */
        $canonical_request =
            $method . "\n" .
            $uri . "\n" .
            "\n" .
            $canonical_headers .
            "\n" .
            $signed_headers . "\n" .
            $payload_hash;
    
        /**
         * Credential scope.
         */
        $scope =
            $date . '/' .
            self::$region . '/' .
            self::$service .
            '/aws4_request';
    
        /**
         * String to sign.
         */
        $string_to_sign =
            "AWS4-HMAC-SHA256\n" .
            $timestamp . "\n" .
            $scope . "\n" .
            hash('sha256', $canonical_request);
    
        /**
         * Generate AWS Signature V4 signing key.
         */
        $k_date = hash_hmac(
            'sha256',
            $date,
            'AWS4' . $config['secret_key'],
            true
        );
    
        $k_region = hash_hmac(
            'sha256',
            self::$region,
            $k_date,
            true
        );
    
        $k_service = hash_hmac(
            'sha256',
            self::$service,
            $k_region,
            true
        );
    
        $k_signing = hash_hmac(
            'sha256',
            'aws4_request',
            $k_service,
            true
        );
    
        $signature = hash_hmac(
            'sha256',
            $string_to_sign,
            $k_signing
        );
    
        /**
         * Authorization header.
         */
        $authorization =
            'AWS4-HMAC-SHA256 ' .
            'Credential=' . $config['access_key'] . '/' . $scope . ', ' .
            'SignedHeaders=' . $signed_headers . ', ' .
            'Signature=' . $signature;
    
        /**
         * HTTP headers.
         */
        $http_headers = [
            'Host: ' . $host,
            'Content-Type: ' . $content_type,
            'x-amz-date: ' . $timestamp,
            'x-amz-content-sha256: ' . $payload_hash,
            'Authorization: ' . $authorization,
            'Expect:',
        ];
    
        /**
         * Execute request.
         */
        $curl = curl_init($url);
    
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $http_headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ]);
    
        if ($method === 'PUT') {
    
            curl_setopt(
                $curl,
                CURLOPT_POSTFIELDS,
                $body
            );
        }
    
        $response = curl_exec($curl);
    
        $http_code = curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );
    
        $curl_error = curl_error($curl);
    
        curl_close($curl);
    
        /**
         * Handle cURL errors.
         */
        if ($response === false) {
    
            error_log(
                'WNE24 R2 cURL error: ' . $curl_error
            );
    
            return new WP_Error(
                'wne_r2_curl_error',
                'R2 connection failed: ' . $curl_error
            );
        }
    
        /**
         * Handle R2 HTTP errors.
         */
        if ($http_code < 200 || $http_code >= 300) {
    
            $error_body = trim((string) $response);
    
            error_log(
                'WNE24 R2 HTTP Error: ' . $http_code
            );
    
            error_log(
                'WNE24 R2 Response Body: ' . $error_body
            );
    
            return new WP_Error(
                'r2_http_error',
                'R2 returned HTTP ' . $http_code . ': ' . $error_body
            );
        }
    
        return true;
    }

    /**
     * Get public URL for an object.
     */
    public static function get_public_url($key) {

        $key = ltrim($key, '/');

        $encoded_key = implode(
            '/',
            array_map('rawurlencode', explode('/', $key))
        );

        return rtrim(WNE_R2_PUBLIC_URL, '/') .
            '/' .
            $encoded_key;
    }
    
    /**
     * Upload using a selected R2 account configuration.
    */
    public static function put_with_config($key, $body, $config) {
    
        return self::request('PUT', $key, $body, $config);
    }
    
    /**
     * Delete using a selected R2 account configuration.
     */
    public static function delete_with_config($key, $config) {
    
        return self::request('DELETE', $key, '', $config);
    }
}