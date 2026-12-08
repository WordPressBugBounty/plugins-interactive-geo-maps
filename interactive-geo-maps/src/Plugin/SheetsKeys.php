<?php
namespace Saltus\WP\Plugin\Saltus\InteractiveMaps\Plugin;

/**
 * Keep saved Google Sheets credentials out of browser-bound map data.
 */
class SheetsKeys {
    /**
     * The editor leaves the key blank unless the user is replacing it.
     * Restore saved keys for the submitted data sources before save or preview.
     */
    public static function restore_saved( array $meta, int $map_id ): array {
        $saved = get_post_meta( $map_id, 'map_info', true );

        foreach ( [ 'regionsDataSource', 'markersDataSource', 'iconMarkersDataSource', 'imageMarkersDataSource' ] as $source ) {
            if ( ! isset( $meta[$source] ) || ! is_array( $meta[$source] ) ) {
                continue;
            }

            $clear = in_array( $meta[$source]['clear_google_api_key'] ?? '', [ '1', 1, true ], true );
            unset( $meta[$source]['clear_google_api_key'] );

            $key = $meta[$source]['google_api_key'] ?? '';
            if ( is_string( $key ) && trim( $key ) !== '' ) {
                continue;
            }

            unset( $meta[$source]['google_api_key'] );
            if ( $clear ) {
                continue;
            }

            $key = $saved[$source]['google_api_key'] ?? '';
            if ( is_string( $key ) && $key !== '' ) {
                $meta[$source]['google_api_key'] = $key;
            }
        }

        return $meta;
    }

    /**
     * Redact the export row without changing the stored map. Cached feed
     * metadata in older installs can contain a URL with credentials.
     */
    public static function filter_export( bool $skip, string $name, $row = null ): bool {
        if ( $skip || ! is_object( $row ) ) {
            return $skip;
        }

        $is_cache = (bool) preg_match( '/\A_map_(regions|roundMarkers|imageMarkers|iconMarkers)_(json_url|raw_json|feed_cache)\z/', $name );
        if ( ( $name !== 'map_info' && ! $is_cache ) || get_post_type( (int) $row->post_id ) !== 'igmap' ) {
            return $skip;
        }

        if ( $is_cache ) {
            return true;
        }

        $meta = maybe_unserialize( $row->meta_value );
        if ( is_array( $meta ) ) {
            $row->meta_value = maybe_serialize( self::redact( $meta ) );
        }

        return $skip;
    }

    /**
     * Strip credentials from the root map and any nested overlay configuration.
     */
    public static function redact( array $meta ): array {
        unset( $meta['google_api_key'] );

        foreach ( $meta as $name => $value ) {
            if ( is_array( $value ) ) {
                $meta[$name] = self::redact( $value );
            }
        }

        return $meta;
    }
}
