<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WNE24_Bulk_Sync {

    /**
     * Initialize admin functionality.
     */
    public static function init() {

        add_action(
            'admin_menu',
            [__CLASS__, 'register_admin_page']
        );

        add_action(
            'admin_post_wne_r2_bulk_sync',
            [__CLASS__, 'handle_bulk_sync']
        );
    }

    /**
     * Register Tools page.
     */
    public static function register_admin_page() {

        add_management_page(
            'WNE24 R2 Publisher',
            'WNE24 R2 Publisher',
            'manage_options',
            'wne-r2-publisher',
            [__CLASS__, 'render_admin_page']
        );
    }

    /**
     * Render bulk sync interface.
     */
    public static function render_admin_page() {

        if (!current_user_can('manage_options')) {
            return;
        }

        $offset = isset($_GET['offset'])
            ? absint($_GET['offset'])
            : 0;

        $synced = isset($_GET['synced'])
            ? absint($_GET['synced'])
            : null;

        $failed = isset($_GET['failed'])
            ? absint($_GET['failed'])
            : null;

        $complete = isset($_GET['complete'])
            && $_GET['complete'] === '1';

        ?>
        <div class="wrap">

            <h1>WNE24 R2 Static Publisher</h1>

            <p>
                Synchronize your published WordPress posts
                with Cloudflare R2.
            </p>

            <?php if ($synced !== null) : ?>

                <div class="notice notice-success">
                    <p>
                        Successfully uploaded:
                        <strong>
                            <?php echo esc_html($synced); ?>
                        </strong>
                        posts.
                    </p>
                </div>

            <?php endif; ?>

            <?php if ($failed !== null && $failed > 0) : ?>

                <div class="notice notice-error">
                    <p>
                        Failed uploads:
                        <strong>
                            <?php echo esc_html($failed); ?>
                        </strong>
                        posts. Check your PHP error log.
                    </p>
                </div>

            <?php endif; ?>

            <?php if ($complete) : ?>

                <div class="notice notice-success">
                    <p>
                        Bulk synchronization completed.
                    </p>
                </div>

            <?php endif; ?>

            <div class="card" style="max-width:650px;">

                <h2>Bulk Sync All Posts to R2</h2>

                <p>
                    Current offset:
                    <strong>
                        <?php echo esc_html($offset); ?>
                    </strong>
                </p>

                <p>
                    Batch size: 50 posts per request.
                </p>

                <form
                    method="post"
                    action="<?php echo esc_url(
                        admin_url('admin-post.php')
                    ); ?>"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="wne_r2_bulk_sync"
                    />

                    <input
                        type="hidden"
                        name="offset"
                        value="<?php echo esc_attr(
                            $complete ? 0 : $offset
                        ); ?>"
                    />

                    <?php
                    wp_nonce_field(
                        'wne_r2_bulk_sync'
                    );
                    ?>

                    <?php
                    submit_button(
                        $complete
                            ? 'Start New Synchronization'
                            : 'Sync Next 50 Posts',
                        'primary',
                        'submit',
                        false
                    );
                    ?>

                </form>

            </div>

        </div>
        <?php
    }

    /**
     * Process next batch.
     */
    public static function handle_bulk_sync() {

        if (!current_user_can('manage_options')) {
            wp_die('Permission denied.');
        }

        check_admin_referer('wne_r2_bulk_sync');

        $offset = isset($_POST['offset'])
            ? absint($_POST['offset'])
            : 0;

        $query = new WP_Query([

            'post_type' => 'post',

            'post_status' => 'publish',

            'posts_per_page' => 50,

            'offset' => $offset,

            'orderby' => 'ID',

            'order' => 'ASC',

            'no_found_rows' => true,

        ]);

        $synced = 0;

        $failed = 0;

        $batch_count = count($query->posts);

        foreach ($query->posts as $post) {

            $result =
                WNE24_Static_Publisher::publish_post_to_r2(
                    $post
                );

            if (is_wp_error($result)) {

                $failed++;

                error_log(
                    'WNE24 bulk sync failed for post ' .
                    $post->ID . ': ' .
                    $result->get_error_message()
                );

            } else {

                $synced++;

            }
        }

        wp_reset_postdata();

        $feed_result =
            WNE24_Static_Publisher::sync_latest_feed();

        if (is_wp_error($feed_result)) {

            error_log(
                'WNE24 bulk feed sync failed: ' .
                $feed_result->get_error_message()
            );
        }

        $complete = $batch_count < 50;

        $next_offset = $offset + $batch_count;

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'wne-r2-publisher',
                    'offset' => $complete ? 0 : $next_offset,
                    'synced' => $synced,
                    'failed' => $failed,
                    'complete' => $complete ? 1 : 0,
                ],
                admin_url('tools.php')
            )
        );

        exit;
    }
}