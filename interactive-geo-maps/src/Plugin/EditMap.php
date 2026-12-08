<?php

namespace Saltus\WP\Plugin\Saltus\InteractiveMaps\Plugin;

use Saltus\WP\Plugin\Saltus\InteractiveMaps\Core;

/**
 * Manage available click actions
 */
class EditMap {
    public $core;

    /**
     * Define Actions
     *
     * @param Core $core This plugin's instance.
     */
    public function __construct( Core $core ) {
        add_action( 'wp_ajax_map_form_data', [ $this, 'process_form_data' ] );
        $this->core = $core;
    }

    public function sanitize_meta( $meta ) {
        if ( ! is_array( $meta ) ) {
            return $meta;
        }

        foreach ( $meta as $key => $value ) {
            $meta[ $key ] = sanitize_meta( $key, $value, 'post' );
        }

        return $meta;
    }

    public function process_form_data() {
        check_ajax_referer( 'igmaps_edit', 'security' );
        $post_id = isset( $_POST['post_ID'] ) && is_string( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : 0;
        if ( ! $post_id || get_post_type( $post_id ) !== 'igmap' || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( null, 403 );
        }

        $form_data = array_map( [ $this, 'sanitize_meta' ], $_POST );
        if ( ! isset( $form_data['map_info'] ) || ! is_array( $form_data['map_info'] ) ) {
            wp_send_json_error( null, 400 );
        }

        $form_data['map_info']              = SheetsKeys::restore_saved( $form_data['map_info'], $post_id );
        $form_data['map_info']['id']        = $post_id;
        $form_data['map_info']['container'] = 'map_' . $form_data['map_info']['id'];
        $form_data['map_info']['admin']     = '1';
        // we need this here so that the map manager knows which field to populate
        $form_data['map_info']['regionLabelCustomCoordinates'] = 'regionLabelCustomCoordinates';

        // sanitize data
        // new map to process meta
        $map  = new Map( $this->core );
        $meta = $map->prepare_meta( $form_data['map_info'], $form_data['map_info']['id'] );

        wp_send_json( $meta );
    }
}
