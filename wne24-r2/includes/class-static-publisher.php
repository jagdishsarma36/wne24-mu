<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_Static_Publisher {

    /**
     * Initialize publishing hooks.
     */
    public static function init() {

        add_action(
            'save_post',
            [__CLASS__, 'handle_save'],
            99,
            3
        );

        add_action(
            'transition_post_status',
            [__CLASS__, 'handle_status_change'],
            20,
            3
        );

        add_action(
            'before_delete_post',
            [__CLASS__, 'handle_delete'],
            10,
            2
        );
    }

    /**
     * Publish one post to R2.
    */
    public static function publish_post_to_r2($post) {
    
        if (
            !($post instanceof WP_Post) ||
            $post->post_type !== 'post'
        ) {
            return new WP_Error(
                'invalid_post',
                'Invalid post.'
            );
        }
    
        $post_id = $post->ID;
    
        // Prevent unpublished content from being exported.
        if ($post->post_status !== 'publish') {
    
            self::update_sync_status(
                $post_id,
                'not_published',
                'Post is not published.'
            );
    
            return new WP_Error(
                'post_not_published',
                'Post is not published.'
            );
        }
    
        $data = self::get_post_data($post);
    
        $json = wp_json_encode(
            $data,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_SLASHES |
            JSON_UNESCAPED_UNICODE
        );
    
        if ($json === false) {
    
            $error = 'Unable to generate post JSON.';
    
            self::update_sync_status(
                $post_id,
                'failed',
                $error
            );
    
            return new WP_Error(
                'json_encoding_failed',
                $error
            );
        }
    
        $key = 'posts/' . $post_id . '.json';
    
        $result = WNE24_R2_Client::put(
            $key,
            $json
        );
    
        if (is_wp_error($result)) {
    
            $error = $result->get_error_message();
    
            self::update_sync_status(
                $post_id,
                'failed',
                $error
            );
    
            error_log(
                'WNE24 R2 publishing failed for post ' .
                $post_id . ': ' . $error
            );
    
            return $result;
        }
    
        self::update_sync_status(
            $post_id,
            'success',
            'JSON successfully uploaded to Cloudflare R2.'
        );
    
        return true;
    }

    /**
     * Generate complete post JSON.
     */
    public static function get_post_data($post) {

        $post_id = $post->ID;

        $featured_image_id = get_post_thumbnail_id(
            $post_id
        );

        $featured_image = $featured_image_id
            ? wp_get_attachment_image_url(
                $featured_image_id,
                'full'
            )
            : '';

        $author = get_userdata($post->post_author);

        $categories = wp_get_post_categories(
            $post_id,
            ['fields' => 'all']
        );

        $tags = wp_get_post_tags(
            $post_id,
            ['fields' => 'all']
        );

        /**
         * Content HTML.
         */
        $content = apply_filters(
            'the_content',
            $post->post_content
        );

        /**
         * Custom SEO metadata.
         */
        $seo_title = get_post_meta(
            $post_id,
            '_wne_seo_title',
            true
        );

        $seo_description = get_post_meta(
            $post_id,
            '_wne_seo_description',
            true
        );

        $canonical = get_post_meta(
            $post_id,
            '_wne_seo_canonical',
            true
        );

        $robots = get_post_meta(
            $post_id,
            '_wne_seo_robots',
            true
        );

        $og_title = get_post_meta(
            $post_id,
            '_wne_og_title',
            true
        );

        $og_description = get_post_meta(
            $post_id,
            '_wne_og_description',
            true
        );

        $og_image = get_post_meta(
            $post_id,
            '_wne_og_image',
            true
        );

        $twitter_title = get_post_meta(
            $post_id,
            '_wne_twitter_title',
            true
        );

        $twitter_description = get_post_meta(
            $post_id,
            '_wne_twitter_description',
            true
        );

        $twitter_image = get_post_meta(
            $post_id,
            '_wne_twitter_image',
            true
        );

        $schema_type = get_post_meta(
            $post_id,
            '_wne_schema_type',
            true
        );

        /**
         * SEO fallback values.
         */
        $seo_title = $seo_title
            ?: get_the_title($post_id);

        $seo_description = $seo_description
            ?: wp_trim_words(
                wp_strip_all_tags(
                    get_the_excerpt($post_id)
                ),
                30,
                ''
            );

        $canonical = $canonical
            ?: rtrim(str_replace('cms.', '', get_permalink($post_id)), '/');

        $og_title = $og_title ?: $seo_title;

        $og_description = $og_description
            ?: $seo_description;

        $og_image = $og_image ?: $featured_image;

        $twitter_title = $twitter_title
            ?: $og_title;

        $twitter_description = $twitter_description
            ?: $og_description;

        $twitter_image = $twitter_image
            ?: $og_image;

        $robots = $robots ?: 'index,follow';

        $schema_type = $schema_type ?: 'NewsArticle';

        return [

            'id' => $post_id,

            'type' => $post->post_type,

            'status' => $post->post_status,

            'slug' => $post->post_name.'-'.$post_id,

            'title' => get_the_title($post_id),

            'url' => rtrim(str_replace('cms.', '', get_permalink($post_id)), '/'),

            'weburl_r' => rtrim(str_replace(home_url(), '', get_permalink($post_id)), '/'),

            'date' => get_post_time(
                DATE_ATOM,
                true,
                $post_id
            ),

            'modified' => get_post_modified_time(
                DATE_ATOM,
                true,
                $post_id
            ),

            'author' => [
                'id' => $post->post_author,
                'name' => $author
                    ? $author->display_name
                    : '',
            ],

            'excerpt' => get_the_excerpt($post_id),

            'content' => $content,

            'featured_image' => $featured_image,

            'categories' => array_map(
                function ($term) {

                    return [
                        'id' => $term->term_id,
                        'name' => $term->name,
                        'slug' => $term->slug,
                    ];

                },
                $categories
            ),

            'tags' => array_map(
                function ($term) {

                    return [
                        'id' => $term->term_id,
                        'name' => $term->name,
                        'slug' => $term->slug,
                    ];

                },
                $tags
            ),

            'seo' => [

                'title' => $seo_title,

                'description' => $seo_description,

                'canonical' => $canonical,

                'robots' => $robots,

                'open_graph' => [

                    'title' => $og_title,

                    'description' => $og_description,

                    'image' => $og_image,

                ],

                'twitter' => [

                    'title' => $twitter_title,

                    'description' => $twitter_description,

                    'image' => $twitter_image,

                ],

                'schema_type' => $schema_type,

            ],

        ];
    }

    /**
     * Build lightweight homepage feed item.
     */
    private static function get_feed_item($post) {

        $image_id = get_post_thumbnail_id($post->ID);

        $seo_title = get_post_meta(
            $post->ID,
            '_wne_seo_title',
            true
        );

        $seo_description = get_post_meta(
            $post->ID,
            '_wne_seo_description',
            true
        );

        return [

            'id' => $post->ID,

            'slug' => $post->post_name.'-'.$post->ID,

            'title' => get_the_title($post->ID),

            'seo_title' => $seo_title
                ?: get_the_title($post->ID),

            'url' => rtrim(str_replace('cms.', '', get_permalink($post_id)), '/'),

            'date' => get_post_time(
                DATE_ATOM,
                true,
                $post->ID
            ),

            'excerpt' => get_the_excerpt($post->ID),

            'seo_description' => $seo_description,

            'featured_image' => $image_id
                ? wp_get_attachment_image_url(
                    $image_id,
                    'full'
                )
                : '',

        ];
    }

    /**
     * Synchronize latest 20 posts.
     */
    public static function sync_latest_feed() {

        $query = new WP_Query([

            'post_type' => 'post',

            'post_status' => 'publish',

            'posts_per_page' => 20,

            'orderby' => 'date',

            'order' => 'DESC',

            'no_found_rows' => true,

            'ignore_sticky_posts' => true,

        ]);

        $posts = [];

        foreach ($query->posts as $post) {

            $posts[] = self::get_feed_item($post);
        }

        wp_reset_postdata();

        $data = [

            'updated_at' => gmdate('c'),

            'count' => count($posts),

            'posts' => $posts,

        ];

        $json = wp_json_encode(
            $data,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_SLASHES |
            JSON_UNESCAPED_UNICODE
        );

        if ($json === false) {

            return new WP_Error(
                'feed_json_error',
                'Could not generate latest feed.'
            );
        }

        return WNE24_R2_Client::put(
            'index/latest.json',
            $json
        );
    }

    /**
     * Handle post save.
    */
    public static function handle_save(
        $post_id,
        $post,
        $update
    ) {
    
        if (
            !$post ||
            $post->post_type !== 'post' ||
            wp_is_post_revision($post_id) ||
            wp_is_post_autosave($post_id)
        ) {
            return;
        }
    
        if ($post->post_status !== 'publish') {
    
            self::update_sync_status(
                $post_id,
                'not_published',
                'Post is not published.'
            );
    
            return;
        }
    
        // Publish individual post JSON.
        $result = self::publish_post_to_r2($post);
    
        if (is_wp_error($result)) {
            return;
        }
    
        // Update homepage feed.
        $feed_result = self::sync_latest_feed();
    
        if (is_wp_error($feed_result)) {
    
            error_log(
                'WNE24 latest feed failed: ' .
                $feed_result->get_error_message()
            );
        }
    }

    /**
     * Handle unpublishing.
     */
    public static function handle_status_change(
        $new_status,
        $old_status,
        $post
    ) {

        if (
            !$post ||
            $post->post_type !== 'post' ||
            $old_status !== 'publish' ||
            $new_status === 'publish'
        ) {
            return;
        }

        $result = WNE24_R2_Client::delete(
            'posts/' . $post->ID . '.json'
        );
        
        self::update_sync_status(
            $post->ID,
            'not_published',
            'Post was unpublished and removed from R2.'
        );

        if (is_wp_error($result)) {

            error_log(
                'WNE24 post delete failed: ' .
                $result->get_error_message()
            );
        }

        self::sync_latest_feed();
    }

    /**
     * Handle permanent deletion.
     */
    public static function handle_delete(
        $post_id,
        $post = null
    ) {

        if (
            !$post ||
            $post->post_type !== 'post'
        ) {
            return;
        }

        WNE24_R2_Client::delete(
            'posts/' . $post_id . '.json'
        );

        self::sync_latest_feed();
    }
    
    /**
     * Save R2 publishing status against the WordPress post.
     */
    private static function update_sync_status(
        $post_id,
        $status,
        $message = ''
    ) {
    
        update_post_meta(
            $post_id,
            '_wne_r2_sync_status',
            sanitize_key($status)
        );
    
        update_post_meta(
            $post_id,
            '_wne_r2_sync_message',
            sanitize_text_field($message)
        );
    
        if ($status === 'success') {
    
            update_post_meta(
                $post_id,
                '_wne_r2_synced_at',
                current_time('mysql', true)
            );
        }
    }
}