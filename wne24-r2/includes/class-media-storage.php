<?php

// WNE24 Dedicated Media R2 Account not required for this plugin to work. It is optional and can be used to store media files in a separate R2 account.
/*
define('WNE_MEDIA_R2_ACCOUNT_ID', 'MEDIA_ACCOUNT_ID');
define('WNE_MEDIA_R2_ACCESS_KEY', 'MEDIA_ACCESS_KEY');
define('WNE_MEDIA_R2_SECRET_KEY', 'MEDIA_SECRET_KEY');

define('WNE_MEDIA_R2_BUCKET', 'wne-media');

define(
    'WNE_MEDIA_R2_ENDPOINT',
    'https://MEDIA_ACCOUNT_ID.r2.cloudflarestorage.com'
);

define(
    'WNE_MEDIA_R2_PUBLIC_URL',
    'https://media.wne24.com'
);*/

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_Media_Storage {

    /**
     * Resolve selected storage configuration.
     */
    public static function get_config() {

        $settings = WNE24_R2_Settings::get_settings();

        $mode = $settings['storage_mode'] ?? 'wordpress';

        if ($mode === 'wordpress') {
            return [
                'mode' => 'wordpress',
            ];
        }

        $use_dedicated = !empty(
            $settings['use_dedicated_account']
        );

        /**
         * Select dedicated account.
         */
        if ($use_dedicated) {

            $required = [
                'WNE_MEDIA_R2_ACCOUNT_ID',
                'WNE_MEDIA_R2_ACCESS_KEY',
                'WNE_MEDIA_R2_SECRET_KEY',
                'WNE_MEDIA_R2_BUCKET',
                'WNE_MEDIA_R2_ENDPOINT',
                'WNE_MEDIA_R2_PUBLIC_URL',
            ];

            foreach ($required as $constant) {

                if (
                    !defined($constant) ||
                    trim((string) constant($constant)) === ''
                ) {

                    return new WP_Error(
                        'wne_media_account_missing',
                        'Dedicated R2 account configuration is incomplete: ' . $constant
                    );
                }
            }

            $config = [
                'account_id' => WNE_MEDIA_R2_ACCOUNT_ID,
                'access_key' => WNE_MEDIA_R2_ACCESS_KEY,
                'secret_key' => WNE_MEDIA_R2_SECRET_KEY,
                'bucket'     => WNE_MEDIA_R2_BUCKET,
                'endpoint'   => WNE_MEDIA_R2_ENDPOINT,
                'public_url' => WNE_MEDIA_R2_PUBLIC_URL,
                'mode'       => $mode,
            ];

        } else {

            /**
             * Primary account.
             */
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
                    trim((string) constant($constant)) === ''
                ) {

                    return new WP_Error(
                        'wne_media_primary_config_missing',
                        'Primary R2 configuration is incomplete: ' . $constant
                    );
                }
            }

            $bucket = WNE_R2_BUCKET;

            /**
             * Separate bucket in primary account.
             */
            if ($mode === 'separate_bucket') {

                $bucket = sanitize_text_field(
                    $settings['media_bucket'] ?? ''
                );

                if ($bucket === '') {

                    return new WP_Error(
                        'wne_media_bucket_missing',
                        'Please configure the separate media bucket.'
                    );
                }
            }

            if (!in_array(
                $mode,
                ['same_bucket', 'separate_bucket'],
                true
            )) {

                return new WP_Error(
                    'wne_media_invalid_mode',
                    'Invalid media storage mode.'
                );
            }

            $config = [
                'account_id' => WNE_R2_ACCOUNT_ID,
                'access_key' => WNE_R2_ACCESS_KEY,
                'secret_key' => WNE_R2_SECRET_KEY,
                'bucket'     => $bucket,
                'endpoint'   => WNE_R2_ENDPOINT,
                'public_url' => WNE_R2_PUBLIC_URL,
                'mode'       => $mode,
            ];
        }

        /**
         * Optional media CDN domain override.
         */
        if (!empty($settings['media_public_url'])) {

            $public_url = esc_url_raw(
                trim($settings['media_public_url'])
            );

            if (!$public_url || !wp_http_validate_url($public_url)) {

                return new WP_Error(
                    'wne_media_invalid_public_url',
                    'Invalid media public URL.'
                );
            }

            $config['public_url'] = untrailingslashit(
                $public_url
            );
        }

        $endpoint = wp_parse_url($config['endpoint']);

        if (
            empty($endpoint['scheme']) ||
            strtolower($endpoint['scheme']) !== 'https' ||
            empty($endpoint['host'])
        ) {

            return new WP_Error(
                'wne_media_invalid_endpoint',
                'R2 endpoint must be a valid HTTPS URL.'
            );
        }

        if (
            empty($config['public_url']) ||
            !wp_http_validate_url($config['public_url'])
        ) {

            return new WP_Error(
                'wne_media_invalid_public_url',
                'A valid public media URL is required.'
            );
        }

        return $config;
    }

    /**
     * Generate media object key.
     */
    public static function get_object_key($filename) {

        $upload_dir = wp_upload_dir();

        if (!empty($upload_dir['error'])) {
            return new WP_Error(
                'wne_media_upload_dir_error',
                $upload_dir['error']
            );
        }

        $filename = sanitize_file_name($filename);

        if ($filename === '') {
            return new WP_Error(
                'wne_media_invalid_filename',
                'Invalid media filename.'
            );
        }

        $relative_path = '';

        if (!empty($upload_dir['subdir'])) {

            $relative_path = trim(
                $upload_dir['subdir'],
                '/'
            ) . '/';
        }

        return 'media/' . $relative_path . $filename;
    }

    /**
     * Upload an existing local file to R2.
     *
     * Does not delete or modify the local file.
     */
    public static function upload_file($file_path, $key = '') {

        if (!is_file($file_path) || !is_readable($file_path)) {

            return new WP_Error(
                'wne_media_file_missing',
                'Media file does not exist or is not readable.'
            );
        }

        $config = self::get_config();

        if (is_wp_error($config)) {
            return $config;
        }

        if ($config['mode'] === 'wordpress') {

            return new WP_Error(
                'wne_media_local_mode',
                'R2 media uploads are disabled in WordPress hosting mode.'
            );
        }

        if ($key === '') {

            $key = self::get_object_key(
                basename($file_path)
            );

            if (is_wp_error($key)) {
                return $key;
            }
        }

        $body = file_get_contents($file_path);

        if ($body === false) {

            return new WP_Error(
                'wne_media_read_failed',
                'Could not read the media file.'
            );
        }

        $filetype = wp_check_filetype(
            basename($file_path)
        );

        $mime_type = !empty($filetype['type'])
            ? $filetype['type']
            : 'application/octet-stream';

        $config['content_type'] = $mime_type;

        return WNE24_R2_Client::put_with_config(
            $key,
            $body,
            $config
        );
    }

    /**
     * Delete an R2 media object.
     */
    public static function delete($key) {

        $config = self::get_config();

        if (is_wp_error($config)) {
            return $config;
        }

        if ($config['mode'] === 'wordpress') {
            return true;
        }

        return WNE24_R2_Client::delete_with_config(
            $key,
            $config
        );
    }

    /**
     * Generate public media URL.
     */
    public static function get_public_url($key) {

        $config = self::get_config();

        if (is_wp_error($config)) {
            return $config;
        }

        if ($config['mode'] === 'wordpress') {
            return '';
        }

        $encoded_key = implode(
            '/',
            array_map(
                'rawurlencode',
                explode('/', ltrim($key, '/'))
            )
        );

        return untrailingslashit(
            $config['public_url']
        ) . '/' . $encoded_key;
    }
}