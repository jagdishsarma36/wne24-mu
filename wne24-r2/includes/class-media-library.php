<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_Media_Library {

    /**
     * Initialize Media Library integration.
     */
    public static function init() {

        add_filter(
            'wp_generate_attachment_metadata',
            [__CLASS__, 'upload_attachment_to_r2'],
            20,
            2
        );

        // Replace original attachment URLs.
        add_filter(
            'wp_get_attachment_url',
            [__CLASS__, 'filter_attachment_url'],
            20,
            2
        );

        // Replace URLs returned by WordPress image functions.
        add_filter(
            'image_downsize',
            [__CLASS__, 'filter_image_downsize'],
            20,
            3
        );

        // Replace responsive image srcset URLs.
        add_filter(
            'wp_calculate_image_srcset',
            [__CLASS__, 'filter_srcset'],
            20,
            5
        );

        // Replace URLs in images embedded in post content.
        add_filter(
            'wp_content_img_tag',
            [__CLASS__, 'filter_content_image'],
            20,
            3
        );
        
        add_action(
            'delete_attachment',
            [__CLASS__, 'delete_attachment_from_r2'],
            10,
            2
        );
    }

    /**
     * Upload only the original image to R2.
     * WordPress-generated thumbnail sizes remain local.
     */
    public static function upload_attachment_to_r2(
        $metadata,
        $attachment_id
    ) {

        if (!wp_attachment_is_image($attachment_id)) {
            return $metadata;
        }

        if (!is_array($metadata)) {
            return $metadata;
        }

        $config = WNE24_Media_Storage::get_config();

        if (is_wp_error($config)) {

            self::update_status(
                $attachment_id,
                'failed',
                $config->get_error_message()
            );

            return $metadata;
        }

        if ($config['mode'] === 'wordpress') {

            self::update_status(
                $attachment_id,
                'local',
                'Image stored on WordPress hosting.'
            );

            delete_post_meta(
                $attachment_id,
                '_wne_r2_media_objects'
            );

            return $metadata;
        }

        $original_path = get_attached_file($attachment_id);

        if (!$original_path || !is_file($original_path)) {

            self::update_status(
                $attachment_id,
                'failed',
                'Original image file was not found.'
            );

            return $metadata;
        }

        $relative_file = get_post_meta(
            $attachment_id,
            '_wp_attached_file',
            true
        );

        if (empty($relative_file)) {
            $relative_file = wp_basename($original_path);
        }

        $relative_file = ltrim(
            str_replace('\\', '/', $relative_file),
            '/'
        );

        if (
            strpos($relative_file, '../') !== false ||
            strpos($relative_file, "\0") !== false
        ) {

            self::update_status(
                $attachment_id,
                'failed',
                'Invalid attachment file path.'
            );

            return $metadata;
        }

        // Upload only the original image. Do not upload metadata sizes.
        $object_key = 'media/' . $relative_file;

        $result = WNE24_Media_Storage::upload_file(
            $original_path,
            $object_key
        );

        if (is_wp_error($result)) {

            self::update_status(
                $attachment_id,
                'failed',
                $result->get_error_message()
            );

            return $metadata;
        }

        $public_url = WNE24_Media_Storage::get_public_url(
            $object_key
        );

        if (is_wp_error($public_url) || empty($public_url)) {

            self::update_status(
                $attachment_id,
                'failed',
                'Could not generate original image URL.'
            );

            return $metadata;
        }

        // Keep exactly one R2 object mapping: the original image.
        $uploaded_objects = array(
            $relative_file => array(
                'key'  => $object_key,
                'url'  => $public_url,
                'type' => 'original',
            ),
        );

        update_post_meta(
            $attachment_id,
            '_wne_r2_media_objects',
            $uploaded_objects
        );

        update_post_meta(
            $attachment_id,
            '_wne_r2_media_synced_at',
            current_time('mysql', true)
        );

        self::update_status(
            $attachment_id,
            'success',
            'Original image successfully uploaded to R2.'
        );

        return $metadata;
    }

    /**
     * Get uploaded object mapping for an attachment.
     */
    private static function get_objects($attachment_id) {

        if (
            get_post_meta(
                $attachment_id,
                '_wne_r2_media_status',
                true
            ) !== 'success'
        ) {
            return [];
        }

        $objects = get_post_meta(
            $attachment_id,
            '_wne_r2_media_objects',
            true
        );

        return is_array($objects) ? $objects : [];
    }

    /**
     * Find CDN URL using relative attachment file path.
     */
    private static function get_cdn_url($attachment_id, $relative_file) {

        $objects = self::get_objects($attachment_id);

        if (empty($objects[$relative_file]['url'])) {
            return '';
        }

        return esc_url($objects[$relative_file]['url']);
    }

    /**
     * Get original image's relative path.
     */
    private static function get_original_relative_file($attachment_id) {

        $metadata = wp_get_attachment_metadata($attachment_id);

        if (empty($metadata['file'])) {
            return '';
        }

        return ltrim(
            str_replace('\\', '/', $metadata['file']),
            '/'
        );
    }

    /**
     * Filter original attachment URL.
     */
    public static function filter_attachment_url(
        $url,
        $attachment_id
    ) {

        $relative_file = self::get_original_relative_file(
            $attachment_id
        );

        if (!$relative_file) {
            return $url;
        }

        $cdn_url = self::get_cdn_url(
            $attachment_id,
            $relative_file
        );

        return $cdn_url ?: $url;
    }

    /**
     * Use the CDN URL for the original image only.
     * Generated thumbnail sizes remain served from WordPress hosting.
     */
    public static function filter_image_downsize(
        $downsize,
        $attachment_id,
        $size
    ) {

        if (!wp_attachment_is_image($attachment_id)) {
            return $downsize;
        }

        // Only the original/full image exists in R2.
        if ($size !== 'full') {
            return $downsize;
        }

        $relative_file = self::get_original_relative_file(
            $attachment_id
        );

        if (!$relative_file) {
            return $downsize;
        }

        $cdn_url = self::get_cdn_url(
            $attachment_id,
            $relative_file
        );

        if (!$cdn_url) {
            return $downsize;
        }

        $metadata = wp_get_attachment_metadata($attachment_id);

        if (!is_array($metadata)) {
            return $downsize;
        }

        $width = isset($metadata['width'])
            ? (int) $metadata['width'] : 0;

        $height = isset($metadata['height'])
            ? (int) $metadata['height'] : 0;

        return array(
            $cdn_url,
            $width,
            $height,
            false,
        );
    }

    /**
     * Keep responsive thumbnail srcset URLs on WordPress hosting.
     * Only the original image is stored in R2.
     */
    public static function filter_srcset(
        $sources,
        $size_array,
        $image_src,
        $image_meta,
        $attachment_id
    ) {

        return $sources;
    }

    /**
     * Rewrite images embedded in post content.
     */
    public static function filter_content_image(
        $image,
        $context,
        $attachment_id
    ) {

        if (empty($attachment_id)) {
            return $image;
        }

        if (!wp_attachment_is_image($attachment_id)) {
            return $image;
        }

        $objects = self::get_objects($attachment_id);

        if (empty($objects)) {
            return $image;
        }

        $metadata = wp_get_attachment_metadata($attachment_id);

        if (!is_array($metadata)) {
            return $image;
        }

        $relative_file = self::get_original_relative_file(
            $attachment_id
        );

        $relative_directory = dirname($relative_file);

        foreach ($objects as $relative => $object) {

            if (empty($object['url'])) {
                continue;
            }

            $filename = wp_basename($relative);

            // Replace matching image URL in the image tag.
            $image = preg_replace_callback(
                '/\s(src|srcset)=("|\')(.*?)\2/i',
                function ($matches) use ($filename, $object) {

                    $attribute = strtolower($matches[1]);
                    $value = $matches[3];

                    if ($attribute === 'src') {

                        $current_filename = wp_basename(
                            wp_parse_url($value, PHP_URL_PATH)
                        );

                        if ($current_filename === $filename) {
                            return ' src=' . $matches[2] .
                                esc_url($object['url']) .
                                $matches[2];
                        }

                        return $matches[0];
                    }

                    // Update matching entries in srcset.
                    $parts = explode(',', $value);

                    foreach ($parts as &$part) {

                        $segments = preg_split(
                            '/\s+/',
                            trim($part),
                            2
                        );

                        if (empty($segments[0])) {
                            continue;
                        }

                        $current_filename = wp_basename(
                            wp_parse_url(
                                $segments[0],
                                PHP_URL_PATH
                            )
                        );

                        if ($current_filename === $filename) {

                            $segments[0] = esc_url($object['url']);

                            $part = implode(' ', $segments);
                        }
                    }

                    unset($part);

                    return ' srcset=' . $matches[2] .
                        implode(', ', $parts) .
                        $matches[2];
                },
                $image
            );
        }

        return $image;
    }

    /**
     * Update attachment upload status.
     */
    private static function update_status(
        $attachment_id,
        $status,
        $message
    ) {

        update_post_meta(
            $attachment_id,
            '_wne_r2_media_status',
            sanitize_key($status)
        );

        update_post_meta(
            $attachment_id,
            '_wne_r2_media_message',
            sanitize_text_field($message)
        );
    }
    
    /**
     * Delete the original attachment object from R2 when permanently deleted.
     */
    public static function delete_attachment_from_r2(
        $attachment_id,
        $attachment = null
    ) {
    
        // Only process images.
        if (!wp_attachment_is_image($attachment_id)) {
            return;
        }
    
        // Retrieve uploaded R2 objects.
        $objects = get_post_meta(
            $attachment_id,
            '_wne_r2_media_objects',
            true
        );
    
        if (empty($objects) || !is_array($objects)) {
            return;
        }
    
        // Resolve the currently configured R2 destination.
        $config = WNE24_Media_Storage::get_config();
    
        if (is_wp_error($config)) {
    
            error_log(
                'WNE24 R2 deletion failed for attachment ' .
                $attachment_id . ': ' .
                $config->get_error_message()
            );
    
            return;
        }
    
        if ($config['mode'] === 'wordpress') {
            return;
        }
    
        $failed = [];
    
        foreach ($objects as $relative_file => $object) {
    
            if (empty($object['key'])) {
                continue;
            }
    
            $result = WNE24_R2_Client::delete_with_config(
                $object['key'],
                $config
            );
    
            if (is_wp_error($result)) {
    
                $failed[] = $object['key'];
    
                error_log(
                    'WNE24 R2 delete failed: ' .
                    $object['key'] . ' - ' .
                    $result->get_error_message()
                );
            }
        }
    
        if (!empty($failed)) {
    
            error_log(
                'WNE24 R2 deletion incomplete for attachment ' .
                $attachment_id . '. Failed objects: ' .
                implode(', ', $failed)
            );
    
            return;
        }
    
        error_log(
            'WNE24 R2 media deleted successfully for attachment ' .
            $attachment_id
        );
    }
}