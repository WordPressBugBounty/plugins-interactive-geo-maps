<?php

namespace Saltus\WP\Plugin\Saltus\InteractiveMaps\Plugin\Blocks;

use Saltus\WP\Plugin\Saltus\InteractiveMaps\Core;

class MapBlock {
    public $arguments;

    public $core;

    /** Sets up the widgets name etc */
    public function __construct( $core ) {
        $this->core = $core;

        // enqueue assets
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_assets' ] );
        add_filter( 'wp_insert_post_data', [ $this, 'remove_saved_previews' ] );
    }

    /**
     * A title-only update can reuse the original block markup. Remove legacy
     * preview data on save without reserializing other blocks or changing IDs.
     */
    public function remove_saved_previews( $data ) {
        if ( 'revision' === $data['post_type'] || false === strpos( $data['post_content'], 'wp:interactive-geo-maps/display-map' ) ) {
            return $data;
        }

        // WordPress escapes ">" in serialized block attributes.
        $content = preg_replace_callback(
            '~(<!--\s+wp:interactive-geo-maps/display-map\s+)(\{[^>]*\})(\s*/?-->)~',
            static function ( $matches ) {
                $attrs = json_decode( wp_unslash( $matches[2] ) );
                if ( ! is_object( $attrs ) ) {
                    return $matches[0];
                }
                $clean = array_diff_key( (array) $attrs, array_flip( [ 'label', 'image', 'imagePreview' ] ) );
                if ( $clean === (array) $attrs ) {
                    return $matches[0];
                }
                if ( ! $clean ) {
                    $json = '{}';
                } elseif ( function_exists( 'serialize_block_attributes' ) ) {
                    $json = serialize_block_attributes( $clean );
                } else {
                    // WordPress before 5.3.1.
                    $json = wp_json_encode( $clean, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT );
                    $json = str_replace( '--', '\u002d\u002d', $json );
                }
                return $matches[1] . wp_slash( $json ) . $matches[3];
            },
            $data['post_content']
        );
        if ( null !== $content ) {
            $data['post_content'] = $content;
        }
        return $data;
    }

    public function enqueue_block_assets() {
        // styles
        wp_register_style(
            $this->core->name . '_blocks',
            plugins_url( 'assets/block-styles.css', __FILE__ ),
            false,
            $this->core->version
        );

        wp_enqueue_style( $this->core->name . '_blocks' );

        // map block javascript
        wp_enqueue_script(
            $this->core->name . '_map_block',
            plugins_url( 'assets/mapBlock.js', __FILE__ ),
            [ 'wp-blocks', 'wp-i18n', 'wp-element' ],
            $this->core->version,
            false
        );

        $args = [
            'posts_per_page' => -1,
            'post_type'      => 'igmap',
        ];

        $maps = get_posts( $args );

        $object = (object) [ 'property' => 'Here we go' ];

        $map_options = [
            (object) [
                'value'      => '',
                /* translators: used in block editor when no map is selected. */
                'label'      => __( 'Please select a map', 'interactive-geo-maps' ),
                'paddingTop' => '56',
                'maxWidth'   => '',
                'image'      => ''
            ],
        ];

        foreach ( $maps as $map ) {
            if ( ! Core::can_display_map( $map->ID, false ) ) {
                continue;
            }

            $meta       = get_post_meta( $map->ID, 'map_info', true );
            $height     = isset( $meta['visual']['paddingTop'] ) ? $meta['visual']['paddingTop'] : '56.25';
            $height     = strpos( $height, '%' ) !== false ? str_replace( '%', '', $height ) : $height;
            $max_width  = isset( $meta['visual']['maxWidth'] ) && $meta['visual']['maxWidth'] !== '0' && $meta['visual']['maxWidth'] !== '' ? $meta['visual']['maxWidth'] : '2200';
            $image_meta = get_post_meta( $map->ID, 'map_image', true );
            $image      = isset( $image_meta['mapImage'] ) && $image_meta['mapImage'] !== '' ? $image_meta['mapImage'] : '';

            array_push(
                $map_options,
                (object) [
                    'value'      => $map->ID,
                    'label'      => $map->post_title,
                    'paddingTop' => $height,
                    'maxWidth'   => $max_width,
                    'image'      => $image,
                ]
            );
        }

        wp_localize_script( $this->core->name . '_map_block', 'igmMapBlockOptions', $map_options );
    }
}
