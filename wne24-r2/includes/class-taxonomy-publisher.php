<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WNE24_Taxonomy_Publisher {

    private static $taxonomies = array(
        'category',
        'post_tag',
    );

    public static function init() {

        // Category and tag creation / updates.
        add_action( 'created_term', array( __CLASS__, 'term_updated' ), 10, 3 );
        add_action( 'edited_term', array( __CLASS__, 'term_updated' ), 10, 3 );

        // Category and tag deletion.
        add_action( 'delete_term', array( __CLASS__, 'term_deleted' ), 10, 4 );

        // Author creation / updates / deletion.
        add_action( 'user_register', array( __CLASS__, 'author_updated' ), 10, 1 );
        add_action( 'profile_update', array( __CLASS__, 'author_updated' ), 10, 1 );
        add_action( 'deleted_user', array( __CLASS__, 'author_deleted' ), 10, 1 );
    }

    /**
     * Publish a category or tag when created or updated.
     */
    public static function term_updated( $term_id, $tt_id, $taxonomy ) {

        if ( ! in_array( $taxonomy, self::$taxonomies, true ) ) {
            return;
        }

        self::publish_term( $term_id, $taxonomy );
        self::publish_term_index( $taxonomy );
    }

    /**
     * Delete category or tag JSON and refresh its index.
     */
    public static function term_deleted( $term_id, $tt_id, $taxonomy, $deleted_term ) {

        if ( ! in_array( $taxonomy, self::$taxonomies, true ) ) {
            return;
        }

        $key = self::get_term_key( $taxonomy, $term_id );

        if ( $key ) {
            WNE24_R2_Client::delete( $key );
        }

        self::publish_term_index( $taxonomy );
    }

    /**
     * Publish individual category or tag JSON.
     */
    public static function publish_term( $term_id, $taxonomy ) {

        $term = get_term( $term_id, $taxonomy );

        if ( ! $term || is_wp_error( $term ) ) {
            return false;
        }

        $url = get_term_link( $term );

        if ( is_wp_error( $url ) ) {
            return false;
        }

        $data = array(
            'id'          => (int) $term->term_id,
            'name'        => $term->name,
            'slug'        => $term->slug,
            'description' => $term->description,
            'url'         => $url,
            'seo'         => self::get_seo_data( 'term', $term->term_id, $url ),
        );

        return self::upload_json(
            self::get_term_key( $taxonomy, $term_id ),
            $data
        );
    }

    /**
     * Publish category or tag index.
     */
    public static function publish_term_index( $taxonomy ) {

        $terms = get_terms( array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
        ) );

        if ( is_wp_error( $terms ) ) {
            return false;
        }

        $items = array();

        foreach ( $terms as $term ) {

            $url = get_term_link( $term );

            if ( is_wp_error( $url ) ) {
                continue;
            }

            $items[] = array(
                'id'   => (int) $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
                'url'  => $url,
            );
        }

        $index_key = ( 'category' === $taxonomy )
            ? 'index/categories.json'
            : 'index/tags.json';

        return self::upload_json( $index_key, $items );
    }

    /**
     * Publish author JSON and refresh author index.
     */
    public static function author_updated( $user_id ) {

        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return false;
        }

        $url = get_author_posts_url( $user_id );

        $data = array(
            'id'          => (int) $user->ID,
            'name'        => $user->display_name,
            'slug'        => $user->user_nicename,
            'description' => $user->description,
            'avatar'      => get_avatar_url( $user_id ),
            'url'         => $url,
            'seo'         => self::get_seo_data( 'user', $user_id, $url ),
        );

        self::upload_json(
            'authors/' . absint( $user_id ) . '.json',
            $data
        );

        self::publish_author_index();

        return true;
    }

    /**
     * Delete author JSON and refresh author index.
     */
    public static function author_deleted( $user_id ) {

        WNE24_R2_Client::delete(
            'authors/' . absint( $user_id ) . '.json'
        );

        self::publish_author_index();
    }

    /**
     * Publish lightweight author index.
     */
    public static function publish_author_index() {

        $users = get_users( array(
            'who'    => 'authors',
            'fields' => 'all',
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ) );

        $items = array();

        foreach ( $users as $user ) {

            $items[] = array(
                'id'   => (int) $user->ID,
                'name' => $user->display_name,
                'slug' => $user->user_nicename,
                'url'  => get_author_posts_url( $user->ID ),
            );
        }

        return self::upload_json( 'index/authors.json', $items );
    }

    /**
     * Get custom SEO metadata.
     */
    private static function get_seo_data( $type, $id, $url ) {

        $get_meta = function( $key ) use ( $type, $id ) {

            if ( 'term' === $type ) {
                return get_term_meta( $id, $key, true );
            }

            if ( 'user' === $type ) {
                return get_user_meta( $id, $key, true );
            }

            return '';
        };

        return array(
            'title'             => $get_meta( '_wne_seo_title' ),
            'description'       => $get_meta( '_wne_seo_description' ),
            'canonical'         => $get_meta( '_wne_seo_canonical' ) ?: $url,
            'robots'            => $get_meta( '_wne_seo_robots' ) ?: 'index,follow',
            'og_title'          => $get_meta( '_wne_og_title' ),
            'og_description'    => $get_meta( '_wne_og_description' ),
            'og_image'          => $get_meta( '_wne_og_image' ),
            'twitter_title'     => $get_meta( '_wne_twitter_title' ),
            'twitter_description' => $get_meta( '_wne_twitter_description' ),
            'twitter_image'     => $get_meta( '_wne_twitter_image' ),
            'schema_type'       => $get_meta( '_wne_schema_type' ),
        );
    }

    /**
     * Generate individual taxonomy object key.
     */
    private static function get_term_key( $taxonomy, $term_id ) {

        if ( ! in_array( $taxonomy, self::$taxonomies, true ) ) {
            return false;
        }

        $folder = ( 'category' === $taxonomy )
            ? 'categories'
            : 'tags';

        return $folder . '/' . absint( $term_id ) . '.json';
    }

    /**
     * Upload JSON to R2 using the existing R2 client.
     */
    private static function upload_json( $key, $data ) {

        $json = wp_json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ( false === $json ) {
            return false;
        }

        $result = WNE24_R2_Client::put( $key, $json );

        if ( is_wp_error( $result ) ) {
            error_log(
                'WNE24 taxonomy publisher error: ' . $result->get_error_message()
            );

            return false;
        }

        return $result;
    }
}