<?php
/**
 * Plugin Name: WNE24 R2 Static Publisher
 * Description: Modular WordPress to Cloudflare R2 JSON publishing system.
 * Version: 2.0.0
 * Author: WNE24
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WNE24_R2_VERSION', '2.0.0');

define(
    'WNE24_R2_PLUGIN_DIR',
    __DIR__ . '/wne24-r2/'
);

/**
 * Load application classes.
 */
$wne24_files = [
    'class-r2-client.php',
    'class-seo-metabox.php',
    'class-static-publisher.php',
    'class-bulk-sync.php',
    'class-r2-settings.php',
    'class-media-storage.php',
    'class-media-library.php',
    'class-taxonomy-publisher.php',
];

foreach ($wne24_files as $file) {

    $path = WNE24_R2_PLUGIN_DIR . 'includes/' . $file;

    if (file_exists($path)) {
        require_once $path;
    } else {
        error_log('WNE24 R2: Missing file: ' . $path);
    }
}

/**
 * Initialize SEO metabox independently.
 */
if (class_exists('WNE24_SEO_Metabox')) {
    WNE24_SEO_Metabox::init();
}

/**
 * Initialize R2-dependent functionality.
 */
if (
    class_exists('WNE24_R2_Client') &&
    WNE24_R2_Client::is_configured()
) {

    WNE24_Static_Publisher::init();

    WNE24_Bulk_Sync::init();
    
    WNE24_R2_Settings::init();
    
    //WNE24_Media_Storage::init();
    
    WNE24_Media_Library::init();
    
    WNE24_Taxonomy_Publisher::init();


} else {

    add_action('admin_notices', function () {

        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo '<strong>WNE24 R2:</strong> ';
        echo 'R2 configuration is missing or PHP cURL is unavailable. ';
        echo 'SEO metabox remains available.';
        echo '</p></div>';

    });

}