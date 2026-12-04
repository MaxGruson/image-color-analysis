<?php
defined( 'ABSPATH' ) || exit;

/**
 * Maps extracted colours onto the configured palette.
 */
class ICA_Matcher {
  const META = '_ica_palette_matches';
  const VERSION = 3;
  const ALGORITHM = 'oklab-nearest-source';

  public static function get_matches( $id ) {
    return get_post_meta( $id, self::META, true );
  }

  /**
   * Check the matching algorithm, colour count and palette, not extraction age.
   *
   * @param mixed $data Stored matching result.
   * @return bool Whether the matching configuration is current.
   */
  public static function is_current( $data ) {
    $palette = ICA_Palette::get_palette();
    $count = ICA_Extractor::color_count();
    return ! is_wp_error( $palette ) && ! is_wp_error( $count ) && is_array( $data ) && isset( $data['version'], $data['algorithm'], $data['palette_hash'], $data['count'] )
    && self::VERSION === $data['version'] && self::ALGORITHM === $data['algorithm']
    && $count === $data['count']
    && hash_equals( ICA_Palette::hash( $palette ), $data['palette_hash'] );
  }

  /**
   * Match a current extraction under the attachment processing lock.
   *
   * @param int $id Attachment ID.
   * @return array|WP_Error Stored matches or a matching error.
   */
  public static function match( $id ) {
    $id = absint( $id );
    if ( ! wp_attachment_is_image( $id ) ) {
      $error = new WP_Error( 'ica_not_image', __( 'This attachment is not a supported image.', 'image-color-analysis' ) );
      do_action( 'ica_matching_failed', $id, $error );
      return $error;
    }
    $lock = ICA_Batch::lock( 'attachment_' . $id );
    if ( ! $lock ) {
      $error = new WP_Error( 'ica_locked', __( 'This image is already being processed.', 'image-color-analysis' ) );
      do_action( 'ica_matching_failed', $id, $error );
      return $error;
    }
    try {
      return self::match_locked( $id );
    } finally {
      ICA_Batch::unlock( 'attachment_' . $id, $lock );
    }
  }

  private static function match_locked( $id ) {
    $palette = ICA_Palette::get_palette();
    $source = ICA_Extractor::get_colors( $id );
    if ( is_wp_error( $palette ) || ! is_array( $source ) || ! isset( $source['colors'] ) || ! is_array( $source['colors'] ) ) {
      $error = is_wp_error( $palette ) ? $palette : new WP_Error( 'ica_no_colors', __( 'Extract colours before matching.', 'image-color-analysis' ) );
      do_action( 'ica_matching_failed', $id, $error );
      return $error;
    }
    if ( ! ICA_Extractor::is_current( $id, $source ) ) {
      $error = new WP_Error( 'ica_outdated_colors', __( 'Image analysis is outdated. Re-analyse the image first.', 'image-color-analysis' ) );
      do_action( 'ica_matching_failed', $id, $error );
      return $error;
    }
    $palette_labs = array();
    foreach ( $palette as $entry ) {
      $rgb = sscanf( $entry['hex'], '#%02x%02x%02x' );
      $palette_labs[ $entry['hex'] ] = ICA_Extractor::oklab( $rgb[0], $rgb[1], $rgb[2] );
    }
    // Assign each source once, then combine coverage when sources share a match.
    $candidates = array();
    foreach ( $source['colors'] as $color ) {
      $closest = null;
      foreach ( $palette_labs as $hex => $lab ) {
        $distance = ICA_Extractor::distance( $lab, $color['oklab'] );
        if ( null === $closest || $distance < $closest['distance'] || ( $distance === $closest['distance'] && strcmp( $hex, $closest['color'] ) < 0 ) ) {
          $closest = array( 'source' => $color['hex'], 'color' => $hex, 'distance' => $distance );
        }
      }
      $hex = $closest['color'];
      if ( ! isset( $candidates[ $hex ] ) ) {
        $candidates[ $hex ] = $closest + array( 'coverage' => 0 );
      } elseif ( $closest['distance'] < $candidates[ $hex ]['distance'] || ( $closest['distance'] === $candidates[ $hex ]['distance'] && strcmp( $closest['source'], $candidates[ $hex ]['source'] ) < 0 ) ) {
        $candidates[ $hex ] = $closest + array( 'coverage' => $candidates[ $hex ]['coverage'] );
      }
      $candidates[ $hex ]['coverage'] += $color['ratio'];
    }
    usort( $candidates, static function ( $a, $b ) {
        $coverage = $b['coverage'] <=> $a['coverage'];
        if ( 0 !== $coverage ) {
          return $coverage;
        }
        $distance = $a['distance'] <=> $b['distance'];
        return 0 !== $distance ? $distance : strcmp( $a['color'], $b['color'] );
    } );
    $count = $source['options']['count'];
    $matches = array_slice( $candidates, 0, $count );
    // When several sources share their nearest palette colour, use the closest
    // remaining palette colours for the remaining sources where possible.
    $used_colors = array_column( $matches, 'color' );
    $used_sources = array_column( $matches, 'source' );
    foreach ( $source['colors'] as $color ) {
      if ( count( $matches ) >= $count ) {
        break;
      }
      if ( in_array( $color['hex'], $used_sources, true ) ) {
        continue;
      }
      $closest = null;
      foreach ( $palette_labs as $hex => $lab ) {
        if ( in_array( $hex, $used_colors, true ) ) {
          continue;
        }
        $distance = ICA_Extractor::distance( $lab, $color['oklab'] );
        if ( null === $closest || $distance < $closest['distance'] || ( $distance === $closest['distance'] && strcmp( $hex, $closest['color'] ) < 0 ) ) {
          $closest = array( 'source' => $color['hex'], 'color' => $hex, 'distance' => $distance );
        }
      }
      if ( null !== $closest ) {
        $matches[] = $closest;
        $used_colors[] = $closest['color'];
        $used_sources[] = $closest['source'];
      }
    }
    foreach ( $matches as &$match ) {
      unset( $match['coverage'] );
    }
    unset( $match );
    $data = array( 'version' => self::VERSION, 'palette_hash' => ICA_Palette::hash( $palette ), 'algorithm' => self::ALGORITHM, 'count' => $count, 'matches' => $matches );
    update_post_meta( $id, self::META, $data );
    do_action( 'ica_matching_completed', $id, $data );
    return $data;
  }
}
