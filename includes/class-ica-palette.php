<?php
defined( 'ABSPATH' ) || exit;

/**
 * Normalises palette data and resolves localised built-in colour names.
 */
class ICA_Palette {
  /**
   * Return the built-in palette using the active WordPress language.
   *
   * @return array Palette entries containing name and hex keys.
   */
  public static function defaults() {
    return array(
    array( 'name' => __( 'Pink', 'image-color-analysis' ), 'hex' => '#FF38DE' ),
    array( 'name' => __( 'Raspberry', 'image-color-analysis' ), 'hex' => '#FF3D83' ),
    array( 'name' => __( 'Coral', 'image-color-analysis' ), 'hex' => '#FF5733' ),
    array( 'name' => __( 'Orange', 'image-color-analysis' ), 'hex' => '#FF9103' ),
    array( 'name' => __( 'Gold', 'image-color-analysis' ), 'hex' => '#FFD000' ),
    array( 'name' => __( 'Lime', 'image-color-analysis' ), 'hex' => '#92C500' ),
    array( 'name' => __( 'Green', 'image-color-analysis' ), 'hex' => '#00D27E' ),
    array( 'name' => __( 'Mint', 'image-color-analysis' ), 'hex' => '#00CCBE' ),
    array( 'name' => __( 'Turquoise', 'image-color-analysis' ), 'hex' => '#00C5E8' ),
    array( 'name' => __( 'Blue', 'image-color-analysis' ), 'hex' => '#168CFF' ),
    array( 'name' => __( 'Lavender', 'image-color-analysis' ), 'hex' => '#786BFF' ),
    array( 'name' => __( 'Purple', 'image-color-analysis' ), 'hex' => '#B34BFF' ),
    array( 'name' => __( 'Light grey', 'image-color-analysis' ), 'hex' => '#D9D5DC' ),
    );
  }

  /**
   * Validate names and unique six-digit colours supplied by a user or filter.
   *
   * @param mixed $palette Candidate palette.
   * @return array|WP_Error Normalised entries or a validation error.
   */
  public static function normalise( $palette ) {
    if ( ! is_array( $palette ) ) {
      return new WP_Error( 'ica_invalid_palette', __( 'The palette is invalid.', 'image-color-analysis' ) );
    }
    $result = array();
    $seen   = array();
    foreach ( $palette as $entry ) {
      $name = isset( $entry['name'] ) && is_string( $entry['name'] ) ? sanitize_text_field( $entry['name'] ) : '';
      $hex  = isset( $entry['hex'] ) && is_string( $entry['hex'] ) ? strtoupper( trim( $entry['hex'] ) ) : '';
      if ( '' === $name || ! preg_match( '/^#[0-9A-F]{6}$/', $hex ) || isset( $seen[ $hex ] ) ) {
        return new WP_Error( 'ica_invalid_palette', __( 'Every colour needs a name and a unique six-digit HEX value.', 'image-color-analysis' ) );
      }
      $seen[ $hex ] = true;
      $result[]      = array( 'name' => $name, 'hex' => $hex );
    }
    if ( empty( $result ) ) {
      return new WP_Error( 'ica_invalid_palette', __( 'The palette cannot be empty.', 'image-color-analysis' ) );
    }
    return $result;
  }

  /**
   * Retrieve the active palette and apply the optional ica_palette filter.
   *
   * @return array|WP_Error Active palette or a validation error.
   */
  public static function get_palette() {
    return self::normalise( apply_filters( 'ica_palette', get_option( 'ica_palette', self::defaults() ) ) );
  }

  /**
   * Fingerprint colour values independently of their display names.
   *
   * @param array $palette Valid palette entries.
   * @return string Stable SHA-256 fingerprint.
   */
  public static function hash( $palette ) {
    // Names may vary by locale but do not change the matching calculation.
    return hash( 'sha256', wp_json_encode( array_column( $palette, 'hex' ) ) );
  }

  /**
   * Resolve a palette name, using the nearest entry for non-palette colours.
   *
   * @param string         $hex Colour to identify.
   * @param array|WP_Error $palette Active palette or its validation error.
   * @return string Display name in the active palette.
   */
  public static function name_for( $hex, $palette ) {
    if ( is_wp_error( $palette ) || ! preg_match( '/^#[0-9A-Fa-f]{6}$/', $hex ) ) {
      return __( 'Unknown colour', 'image-color-analysis' );
    }
    $rgb = sscanf( $hex, '#%02x%02x%02x' );
    $lab = ICA_Extractor::oklab( $rgb[0], $rgb[1], $rgb[2] );
    $closest = '';
    $distance = INF;
    foreach ( $palette as $entry ) {
      if ( 0 === strcasecmp( $hex, $entry['hex'] ) ) {
        return $entry['name'];
      }
      $rgb = sscanf( $entry['hex'], '#%02x%02x%02x' );
      $d = ICA_Extractor::distance( $lab, ICA_Extractor::oklab( $rgb[0], $rgb[1], $rgb[2] ) );
      if ( $d < $distance ) {
        $distance = $d;
        $closest = $entry['name'];
      }
    }
    return $closest ? $closest : __( 'Unknown colour', 'image-color-analysis' );
  }
}
