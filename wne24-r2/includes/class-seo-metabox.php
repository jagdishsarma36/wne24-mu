<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_SEO_Metabox {

    /**
     * Initialize SEO functionality.
     */
    public static function init() {

        add_action(
            'add_meta_boxes',
            [__CLASS__, 'register_metabox']
        );

        add_action(
            'save_post',
            [__CLASS__, 'save_metabox'],
            10,
            3
        );
    }

    /**
     * SEO field definitions.
     */
    private static function fields() {

        return [

            '_wne_seo_title' => [
                'label' => 'SEO Title',
                'type' => 'text',
                'maxlength' => 255,
            ],

            '_wne_seo_description' => [
                'label' => 'Meta Description',
                'type' => 'textarea',
                'maxlength' => 320,
            ],

            '_wne_seo_canonical' => [
                'label' => 'Canonical URL',
                'type' => 'url',
            ],

            '_wne_seo_robots' => [
                'label' => 'Robots',
                'type' => 'robots',
                'default' => 'index,follow',
            ],

            '_wne_og_title' => [
                'label' => 'OG Title',
                'type' => 'text',
            ],

            '_wne_og_description' => [
                'label' => 'OG Description',
                'type' => 'textarea',
            ],

            '_wne_og_image' => [
                'label' => 'OG Image URL',
                'type' => 'url',
            ],

            '_wne_twitter_title' => [
                'label' => 'Twitter Title',
                'type' => 'text',
            ],

            '_wne_twitter_description' => [
                'label' => 'Twitter Description',
                'type' => 'textarea',
            ],

            '_wne_twitter_image' => [
                'label' => 'Twitter Image URL',
                'type' => 'url',
            ],

            '_wne_schema_type' => [
                'label' => 'Schema Type',
                'type' => 'schema',
                'default' => 'NewsArticle',
            ],
        ];
    }

    /**
     * Register SEO metabox.
     */
    public static function register_metabox() {

        add_meta_box(
            'wne24_seo_settings',
            'WNE24 SEO Settings',
            [__CLASS__, 'render_metabox'],
            'post',
            'normal',
            'high'
        );
    }

    /**
     * Render SEO metabox.
     */
    public static function render_metabox($post) {

        wp_nonce_field(
            'wne24_save_seo',
            'wne24_seo_nonce'
        );

        $fields = self::fields();

        ?>
        <div class="wne24-seo-wrapper">
            <?php

            $sync_status = get_post_meta(
                $post->ID,
                '_wne_r2_sync_status',
                true
            );
            
            $sync_message = get_post_meta(
                $post->ID,
                '_wne_r2_sync_message',
                true
            );
            
            $sync_time = get_post_meta(
                $post->ID,
                '_wne_r2_synced_at',
                true
            );
            
            $sync_colors = [
                'success' => [
                    'color' => '#008a20',
                    'label' => 'Published to R2',
                ],
                'failed' => [
                    'color' => '#d63638',
                    'label' => 'R2 Publishing Failed',
                ],
                'not_published' => [
                    'color' => '#996800',
                    'label' => 'Not Published',
                ],
            ];
            
            $status_info = $sync_colors[$sync_status] ?? [
                'color' => '#646970',
                'label' => 'Not Synced Yet',
            ];
            
            ?>
            
            <div style="
                background:#f6f7f7;
                border:1px solid #dcdcde;
                padding:15px;
                margin-bottom:20px;
                border-radius:4px;
            ">
            
                <h3 style="margin-top:0;">
                    WNE24 R2 Publishing Status
                </h3>
            
                <p>
                    <strong>Status:</strong>
            
                    <span style="
                        color:<?php echo esc_attr(
                            $status_info['color']
                        ); ?>;
                        font-weight:600;
                    ">
                        <?php echo esc_html(
                            $status_info['label']
                        ); ?>
                    </span>
                </p>
            
                <?php if ($sync_message) : ?>
            
                    <p>
                        <strong>Message:</strong>
                        <?php echo esc_html($sync_message); ?>
                    </p>
            
                <?php endif; ?>
            
                <?php if ($sync_time) : ?>
            
                    <p>
                        <strong>Last successful sync:</strong>
                        <?php echo esc_html($sync_time); ?> UTC
                    </p>
            
                <?php endif; ?>
            
                <p>
                    <strong>JSON URL:</strong><br>
            
                    <a
                        href="<?php echo esc_url(
                            WNE24_R2_Client::get_public_url(
                                'posts/' . $post->ID . '.json'
                            )
                        ); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <?php echo esc_html(
                            WNE24_R2_Client::get_public_url(
                                'posts/' . $post->ID . '.json'
                            )
                        ); ?>
                    </a>
                </p>
            
            </div>
            <style>
                .wne24-seo-wrapper {
                    max-width: 900px;
                }

                .wne24-seo-section {
                    padding: 15px 0;
                    border-bottom: 1px solid #ddd;
                }

                .wne24-seo-section h3 {
                    margin-top: 0;
                }

                .wne24-seo-field {
                    margin-bottom: 18px;
                }

                .wne24-seo-field label {
                    display: block;
                    font-weight: 600;
                    margin-bottom: 6px;
                }

                .wne24-seo-field input,
                .wne24-seo-field textarea,
                .wne24-seo-field select {
                    width: 100%;
                    max-width: 100%;
                }

                .wne24-seo-field textarea {
                    min-height: 75px;
                }

                .wne24-seo-help {
                    color: #646970;
                    font-size: 12px;
                }
            </style>

            <div class="wne24-seo-section">

                <h3>Basic SEO</h3>

                <?php
                self::render_field(
                    $post->ID,
                    '_wne_seo_title',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_seo_description',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_seo_canonical',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_seo_robots',
                    $fields
                );
                ?>

            </div>

            <div class="wne24-seo-section">

                <h3>Open Graph</h3>

                <?php
                self::render_field(
                    $post->ID,
                    '_wne_og_title',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_og_description',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_og_image',
                    $fields
                );
                ?>

            </div>

            <div class="wne24-seo-section">

                <h3>Twitter / X</h3>

                <?php
                self::render_field(
                    $post->ID,
                    '_wne_twitter_title',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_twitter_description',
                    $fields
                );

                self::render_field(
                    $post->ID,
                    '_wne_twitter_image',
                    $fields
                );
                ?>

            </div>

            <div class="wne24-seo-section">

                <h3>Schema Settings</h3>

                <?php
                self::render_field(
                    $post->ID,
                    '_wne_schema_type',
                    $fields
                );
                ?>

            </div>

        </div>
        <?php
    }

    /**
     * Render individual field.
     */
    private static function render_field(
        $post_id,
        $key,
        $fields
    ) {

        $field = $fields[$key];

        $value = get_post_meta(
            $post_id,
            $key,
            true
        );

        if ($value === '' && isset($field['default'])) {
            $value = $field['default'];
        }

        $id = 'wne24_field_' . $key;

        ?>
        <div class="wne24-seo-field">

            <label for="<?php echo esc_attr($id); ?>">
                <?php echo esc_html($field['label']); ?>
            </label>

            <?php if ($field['type'] === 'textarea') : ?>

                <textarea
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($key); ?>"
                    <?php
                    if (isset($field['maxlength'])) {
                        echo 'maxlength="' .
                            absint($field['maxlength']) .
                            '"';
                    }
                    ?>
                ><?php echo esc_textarea($value); ?></textarea>

            <?php elseif ($field['type'] === 'robots') : ?>

                <select
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($key); ?>"
                >

                    <?php
                    $options = [
                        'index,follow' => 'Index, Follow',
                        'noindex,follow' => 'Noindex, Follow',
                        'noindex,nofollow' => 'Noindex, Nofollow',
                    ];

                    foreach ($options as $option => $label) :
                    ?>

                        <option
                            value="<?php echo esc_attr($option); ?>"
                            <?php selected($value, $option); ?>
                        >
                            <?php echo esc_html($label); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            <?php elseif ($field['type'] === 'schema') : ?>

                <select
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($key); ?>"
                >

                    <?php
                    $options = [
                        'NewsArticle',
                        'Article',
                        'BlogPosting',
                    ];

                    foreach ($options as $option) :
                    ?>

                        <option
                            value="<?php echo esc_attr($option); ?>"
                            <?php selected($value, $option); ?>
                        >
                            <?php echo esc_html($option); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            <?php else : ?>

                <input
                    type="<?php echo esc_attr($field['type']); ?>"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($key); ?>"
                    value="<?php echo esc_attr($value); ?>"
                    <?php
                    if (isset($field['maxlength'])) {
                        echo 'maxlength="' .
                            absint($field['maxlength']) .
                            '"';
                    }
                    ?>
                />

            <?php endif; ?>

        </div>
        <?php
    }

    /**
     * Save SEO metadata.
     */
    public static function save_metabox(
        $post_id,
        $post,
        $update
    ) {

        if (
            !isset($_POST['wne24_seo_nonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash($_POST['wne24_seo_nonce'])
                ),
                'wne24_save_seo'
            )
        ) {
            return;
        }

        if (
            wp_is_post_autosave($post_id) ||
            wp_is_post_revision($post_id)
        ) {
            return;
        }

        if (
            !$post ||
            $post->post_type !== 'post' ||
            !current_user_can('edit_post', $post_id)
        ) {
            return;
        }

        $fields = self::fields();

        $allowed_robots = [
            'index,follow',
            'noindex,follow',
            'noindex,nofollow',
        ];

        $allowed_schemas = [
            'NewsArticle',
            'Article',
            'BlogPosting',
        ];

        foreach ($fields as $key => $field) {

            if (!isset($_POST[$key])) {
                continue;
            }

            $value = wp_unslash($_POST[$key]);

            switch ($field['type']) {

                case 'text':

                    $value = sanitize_text_field($value);

                    break;

                case 'textarea':

                    $value = sanitize_textarea_field($value);

                    break;

                case 'url':

                    $value = esc_url_raw($value);

                    break;

                case 'robots':

                    $value = sanitize_text_field($value);

                    if (!in_array($value, $allowed_robots, true)) {
                        continue 2;
                    }

                    break;

                case 'schema':

                    $value = sanitize_text_field($value);

                    if (!in_array($value, $allowed_schemas, true)) {
                        continue 2;
                    }

                    break;
            }

            update_post_meta(
                $post_id,
                $key,
                $value
            );
        }
    }
}