<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_R2_Settings {

    const OPTION_NAME = 'wne24_r2_settings';

    public static function init() {

        add_action('admin_menu', [__CLASS__, 'add_settings_page']);

        add_action('admin_init', [__CLASS__, 'register_settings']);
    }

    /**
     * Add settings page.
     */
    public static function add_settings_page() {

        add_options_page(
            'WNE24 R2 Settings',
            'WNE24 R2 Settings',
            'manage_options',
            'wne24-r2-settings',
            [__CLASS__, 'render_settings_page']
        );
    }

    /**
     * Register settings.
     */
    public static function register_settings() {

        register_setting(
            'wne24_r2_settings_group',
            self::OPTION_NAME,
            [
                'type'              => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
                'default'           => [],
            ]
        );
    }

    /**
     * Sanitize settings.
     */
    public static function sanitize_settings($input) {

        $input = is_array($input) ? $input : [];

        $mode = isset($input['storage_mode'])
            ? sanitize_key($input['storage_mode'])
            : 'wordpress';

        $allowed_modes = [
            'wordpress',
            'same_bucket',
            'separate_bucket',
        ];

        if (!in_array($mode, $allowed_modes, true)) {
            $mode = 'wordpress';
        }

        return [
            'storage_mode' => $mode,

            'use_dedicated_account' =>
                !empty($input['use_dedicated_account']) ? 1 : 0,

            'media_bucket' => isset($input['media_bucket'])
                ? sanitize_text_field($input['media_bucket'])
                : '',

            'media_public_url' => isset($input['media_public_url'])
                ? esc_url_raw(trim($input['media_public_url']))
                : '',
        ];
    }

    /**
     * Get saved settings.
     */
    public static function get_settings() {

        $settings = get_option(self::OPTION_NAME, []);

        return wp_parse_args(
            is_array($settings) ? $settings : [],
            [
                'storage_mode'          => 'wordpress',
                'use_dedicated_account' => 0,
                'media_bucket'          => '',
                'media_public_url'      => '',
            ]
        );
    }

    /**
     * Check dedicated account configuration.
     */
    private static function dedicated_account_configured() {

        $required = [
            'WNE_MEDIA_R2_ACCOUNT_ID',
            'WNE_MEDIA_R2_ACCESS_KEY',
            'WNE_MEDIA_R2_SECRET_KEY',
            'WNE_MEDIA_R2_BUCKET',
            'WNE_MEDIA_R2_ENDPOINT',
            'WNE_MEDIA_R2_PUBLIC_URL',
        ];

        foreach ($required as $constant) {

            if (!defined($constant) || trim((string) constant($constant)) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Render settings page.
     */
    public static function render_settings_page() {

        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = self::get_settings();

        $dedicated_configured = self::dedicated_account_configured();

        ?>

        <div class="wrap">

            <h1>WNE24 R2 Media Settings</h1>

            <p>
                Configure the storage destination for WNE24 media uploads.
                WordPress hosting remains the default.
            </p>

            <form method="post" action="options.php">

                <?php settings_fields('wne24_r2_settings_group'); ?>

                <table class="form-table" role="presentation">

                    <tr>
                        <th scope="row">Media Storage Mode</th>

                        <td>

                            <select
                                name="<?php echo esc_attr(self::OPTION_NAME); ?>[storage_mode]"
                                style="min-width:300px;"
                            >

                                <option
                                    value="wordpress"
                                    <?php selected($settings['storage_mode'], 'wordpress'); ?>
                                >
                                    WordPress Hosting (Default)
                                </option>

                                <option
                                    value="same_bucket"
                                    <?php selected($settings['storage_mode'], 'same_bucket'); ?>
                                >
                                    Existing R2 Bucket
                                </option>

                                <option
                                    value="separate_bucket"
                                    <?php selected($settings['storage_mode'], 'separate_bucket'); ?>
                                >
                                    Separate R2 Bucket
                                </option>

                            </select>

                            <p class="description">
                                Choose where newly uploaded media should be stored.
                            </p>

                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Dedicated R2 Account</th>

                        <td>

                            <label>
                                <input
                                    type="checkbox"
                                    name="<?php echo esc_attr(self::OPTION_NAME); ?>[use_dedicated_account]"
                                    value="1"
                                    <?php checked($settings['use_dedicated_account'], 1); ?>
                                />

                                Use a separate Cloudflare R2 account for media
                            </label>

                            <?php if ($dedicated_configured) : ?>

                                <p class="description" style="color:green;">
                                    Dedicated R2 account credentials detected in wp-config.php.
                                </p>

                            <?php else : ?>

                                <p class="description" style="color:#b32d2e;">
                                    Dedicated account credentials are not configured.
                                    Add the WNE_MEDIA_R2_* constants to wp-config.php first.
                                </p>

                            <?php endif; ?>

                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Separate Bucket Name</th>

                        <td>

                            <input
                                type="text"
                                class="regular-text"
                                name="<?php echo esc_attr(self::OPTION_NAME); ?>[media_bucket]"
                                value="<?php echo esc_attr($settings['media_bucket']); ?>"
                                placeholder="wne-media"
                            />

                            <p class="description">
                                Used when selecting a separate bucket in the primary R2 account.
                                A dedicated account uses WNE_MEDIA_R2_BUCKET from wp-config.php.
                            </p>

                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Media Public URL</th>

                        <td>

                            <input
                                type="url"
                                class="regular-text"
                                name="<?php echo esc_attr(self::OPTION_NAME); ?>[media_public_url]"
                                value="<?php echo esc_attr($settings['media_public_url']); ?>"
                                placeholder="https://media.wne24.com"
                            />

                            <p class="description">
                                Optional media CDN domain. Leave blank to use the selected
                                account's configured public URL.
                            </p>

                        </td>
                    </tr>

                </table>

                <?php submit_button('Save Media Settings'); ?>

            </form>

            <hr>

            <h2>Configuration Overview</h2>

            <table class="widefat striped" style="max-width:750px;">

                <tbody>

                    <tr>
                        <td><strong>Storage mode</strong></td>
                        <td><?php echo esc_html($settings['storage_mode']); ?></td>
                    </tr>

                    <tr>
                        <td><strong>Dedicated account selected</strong></td>
                        <td>
                            <?php echo !empty($settings['use_dedicated_account']) ? 'Yes' : 'No'; ?>
                        </td>
                    </tr>

                    <tr>
                        <td><strong>Dedicated account credentials</strong></td>
                        <td>
                            <?php echo $dedicated_configured ? 'Configured' : 'Not configured'; ?>
                        </td>
                    </tr>

                    <tr>
                        <td><strong>Local WordPress originals</strong></td>
                        <td>Always retained</td>
                    </tr>

                    <tr>
                        <td><strong>Automatic R2 image uploads</strong></td>
                        <td>Not enabled yet</td>
                    </tr>

                </tbody>

            </table>

        </div>

        <?php
    }
}