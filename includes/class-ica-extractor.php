<?php
defined( 'ABSPATH' ) || exit;

/**
 * Extracts reproducible colour clusters from the original attachment.
 */
class ICA_Extractor {
  const META = '_ica_extracted_colors';
  const OPTIONS = 'ica_extraction_options';
  const OVERRIDES = '_ica_extraction_overrides';
  const VERSION = 2;
  const DEFAULT_COUNT = 3;

  public static function get_colors( $attachment_id ) {
    return get_post_meta( $attachment_id, self::META, true );
  }

  /**
   * Combine the global colour count and exclusions with image overrides.
   *
   * @param int $id Attachment ID.
   * @return array|WP_Error Effective settings or an invalid count error.
   */
  public static function options( $id ) {
    $global = get_option( self::OPTIONS, array() );
    $count = self::color_count();
    if ( is_wp_error( $count ) ) {
      return $count;
    }
    $overrides = get_post_meta( $id, self::OVERRIDES, true );
    $result = array();
    foreach ( array( 'black', 'white' ) as $color ) {
      $setting = is_array( $overrides ) && isset( $overrides[ $color ] ) ? $overrides[ $color ] : 'inherit';
      $result[ $color ] = 'ignore' === $setting || ( 'inherit' === $setting && ( ! is_array( $global ) || ! isset( $global[ $color ] ) || 'yes' === $global[ $color ] ) );
    }
    $result['count'] = $count;
    return $result;
  }

  /**
   * Return the configured shared extraction and matching limit.
   *
   * @return int|WP_Error A count from 1 to 10, or an invalid setting error.
   */
  public static function color_count() {
    $global = get_option( self::OPTIONS, array() );
    $count = is_array( $global ) && array_key_exists( 'count', $global ) ? $global['count'] : self::DEFAULT_COUNT;
    if ( ( ! is_string( $count ) && ! is_int( $count ) ) || ! preg_match( '/^(?:[1-9]|10)$/', (string) $count ) ) {
      return new WP_Error( 'ica_invalid_count', __( 'Choose a whole number of colours from 1 to 10.', 'image-color-analysis' ) );
    }
    return (int) $count;
  }

  /**
   * Check extraction version and effective settings, without hashing the file.
   *
   * @param int   $id Attachment ID.
   * @param mixed $data Stored extraction.
   * @return bool Whether the extraction settings are current.
   */
  public static function is_current( $id, $data ) {
    // Inherited defaults affect freshness only when no image override is set.
    return is_array( $data ) && isset( $data['version'], $data['options'] )
    && self::VERSION === $data['version'] && self::options( $id ) === $data['options'];
  }

  /**
   * Convert 8-bit sRGB channels into perceptual OKLab coordinates.
   *
   * @param int $r Red channel.
   * @param int $g Green channel.
   * @param int $b Blue channel.
   * @return array OKLab L, a and b components.
   */
  public static function oklab( $r, $g, $b ) {
    $rgb = array( $r / 255, $g / 255, $b / 255 );
    foreach ( $rgb as &$v ) {
      $v = $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
    }
    unset( $v );
    list( $r, $g, $b ) = $rgb;
    $l = pow( 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b, 1 / 3 );
    $m = pow( 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b, 1 / 3 );
    $s = pow( 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b, 1 / 3 );
    return array(
    'L' => 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
    'a' => 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
    'b' => 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
    );
  }

  public static function distance( $a, $b ) {
    return sqrt( ( $a['L'] - $b['L'] ) ** 2 + ( $a['a'] - $b['a'] ) ** 2 + ( $a['b'] - $b['b'] ) ** 2 );
  }

  private static function fail( $id, $code, $message ) {
    $error = new WP_Error( $code, $message );
    do_action( 'ica_extraction_failed', $id, $error );
    return $error;
  }

  /**
   * Analyse an attachment, or reuse its cached analysis when explicitly allowed.
   *
   * @param int  $id Attachment ID.
   * @param bool $force Whether to bypass the cached extraction.
   * @return array|WP_Error Extracted data or an analysis error.
   */
  public static function extract( $id, $force = true ) {
    $id = absint( $id );
    if ( ! wp_attachment_is_image( $id ) ) {
      return self::fail( $id, 'ica_not_image', __( 'This attachment is not a supported image.', 'image-color-analysis' ) );
    }
    $path = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $id ) : get_attached_file( $id );
    if ( ! $path || ! is_readable( $path ) ) {
      return self::fail( $id, 'ica_missing_file', __( 'The original image is unavailable.', 'image-color-analysis' ) );
    }
    $signature = hash_file( 'sha256', $path );
    if ( false === $signature ) {
      return self::fail( $id, 'ica_read_failed', __( 'The original image could not be read.', 'image-color-analysis' ) );
    }
    $existing = self::get_colors( $id );
    $options = self::options( $id );
    if ( is_wp_error( $options ) ) {
      do_action( 'ica_extraction_failed', $id, $options );
      return $options;
    }
    if ( ! $force && self::is_current( $id, $existing ) && get_post_meta( $id, '_ica_source_hash', true ) === $signature ) {
      return $existing;
    }
    $lock = ICA_Batch::lock( 'attachment_' . $id );
    if ( ! $lock ) {
      return self::fail( $id, 'ica_locked', __( 'This image is already being processed.', 'image-color-analysis' ) );
    }
    try {
      $colors = self::analyse( $path, $options );
      if ( is_wp_error( $colors ) ) {
        do_action( 'ica_extraction_failed', $id, $colors );
        return $colors;
      }
      $data = array( 'version' => self::VERSION, 'algorithm' => 'oklab-kmeans', 'options' => $options, 'colors' => $colors );
      update_post_meta( $id, self::META, $data );
      update_post_meta( $id, '_ica_source_hash', $signature );
      delete_post_meta( $id, '_ica_palette_matches' );
      do_action( 'ica_extraction_completed', $id, $data );
      do_action( 'ica_attachment_colors_updated', $id, $data );
      return $data;
    } finally {
      ICA_Batch::unlock( 'attachment_' . $id, $lock );
    }
  }

  private static function analyse( $path, $options ) {
    $info = @getimagesize( $path );
    if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) ) {
      return new WP_Error( 'ica_unsupported', __( 'The image format is unsupported or the file is corrupt.', 'image-color-analysis' ) );
    }
    if ( ! extension_loaded( 'gd' ) && ! extension_loaded( 'imagick' ) ) {
      return new WP_Error( 'ica_no_extension', __( 'Image analysis requires Imagick or GD.', 'image-color-analysis' ) );
    }
    if ( ! extension_loaded( 'imagick' ) ) {
      $limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
      $estimate = $info[0] * $info[1] * 8 + 16 * MB_IN_BYTES;
      if ( $info[0] * $info[1] > 40000000 || ( $limit > 0 && memory_get_usage( true ) + $estimate > $limit ) ) {
        return new WP_Error( 'ica_image_too_large', __( 'The image is too large to analyse safely with GD.', 'image-color-analysis' ) );
      }
    }
    $editor = wp_get_image_editor( $path );
    if ( is_wp_error( $editor ) ) {
      return new WP_Error( 'ica_image_error', __( 'The image could not be opened.', 'image-color-analysis' ) );
    }
    if ( $info[0] > 150 || $info[1] > 150 ) {
      $result = $editor->resize( 150, 150, false );
      if ( is_wp_error( $result ) ) {
        return new WP_Error( 'ica_image_error', __( 'The image could not be resized.', 'image-color-analysis' ) );
      }
    }
    // WordPress image editors do not expose pixels; serialize the resized image to
    // a temporary PNG, then read pixels with an available extension.
    if ( ! function_exists( 'wp_tempnam' ) ) {
      require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $tmp = wp_tempnam( 'ica.png' );
    if ( ! $tmp ) {
      return new WP_Error( 'ica_temp_error', __( 'A temporary image could not be created.', 'image-color-analysis' ) );
    }
    $directory = $tmp . '.dir';
    if ( ! @mkdir( $directory, 0700 ) ) {
      wp_delete_file( $tmp );
      return new WP_Error( 'ica_temp_error', __( 'A temporary image could not be created.', 'image-color-analysis' ) );
    }
    try {
      $saved = $editor->save( $directory . DIRECTORY_SEPARATOR . 'image.png', 'image/png' );
      if ( is_wp_error( $saved ) || 'image/png' !== $saved['mime-type'] ) {
        return new WP_Error( 'ica_image_error', __( 'The resized image could not be read.', 'image-color-analysis' ) );
      }
      $points = array();
      if ( extension_loaded( 'gd' ) ) {
        $image = @imagecreatefrompng( $saved['path'] );
        if ( ! $image ) {
          return new WP_Error( 'ica_image_error', __( 'The resized image could not be read.', 'image-color-analysis' ) );
        }
        for ( $y = 0; $y < imagesy( $image ); $y++ ) {
          for ( $x = 0; $x < imagesx( $image ); $x++ ) {
            $c = imagecolorsforindex( $image, imagecolorat( $image, $x, $y ) );
            if ( 0 === $c['alpha'] ) {
              self::add_pixel( $points, $c['red'], $c['green'], $c['blue'], $options );
            }
          }
        }
        imagedestroy( $image );
      } else {
        try {
          $image = new Imagick( $saved['path'] );
          foreach ( $image->getPixelIterator() as $row ) {
            foreach ( $row as $pixel ) {
              $c = $pixel->getColor( true );
              if ( $c['a'] >= 1.0 ) {
                self::add_pixel( $points, (int) round( $c['r'] * 255 ), (int) round( $c['g'] * 255 ), (int) round( $c['b'] * 255 ), $options );
              }
            }
          }
          $image->clear();
        } catch ( ImagickException $e ) {
          error_log( 'ICA image processing failed: ' . $e->getMessage() );
          return new WP_Error( 'ica_image_error', __( 'The resized image could not be read.', 'image-color-analysis' ) );
        }
      }
      return self::cluster( $points, $options['count'] );
    } finally {
      if ( is_array( $saved ) && isset( $saved['path'] ) && dirname( $saved['path'] ) === $directory && is_file( $saved['path'] ) ) {
        wp_delete_file( $saved['path'] );
      }
      $png = $directory . DIRECTORY_SEPARATOR . 'image.png';
      if ( is_file( $png ) ) {
        wp_delete_file( $png );
      }
      if ( ! @rmdir( $directory ) ) {
        error_log( 'ICA could not remove its temporary image directory.' );
      }
      wp_delete_file( $tmp );
    }
  }

  private static function add_pixel( &$points, $r, $g, $b, $options ) {
    if ( ( $options['black'] && max( $r, $g, $b ) <= 20 ) || ( $options['white'] && min( $r, $g, $b ) >= 235 ) ) {
      return;
    }
    $key = sprintf( '%02X%02X%02X', $r, $g, $b );
    if ( isset( $points[ $key ] ) ) {
      ++$points[ $key ]['count'];
      return;
    }
    $lab = self::oklab( $r, $g, $b );
    $points[ $key ] = array( 'lab' => $lab, 'count' => 1, 'rgb' => array( $r, $g, $b ) );
  }

  /**
   * Build weighted clusters and rank them by coverage and chroma.
   *
   * @param array $points Eligible RGB values and their frequencies.
   * @param int   $count Maximum number of clusters.
   * @return array Ranked clusters with HEX, ratio and OKLab coordinates.
   */
  private static function cluster( $points, $count ) {
    if ( ! $points ) {
      return array();
    }
    // Stable ordering and deterministic seeds make repeated analyses reproducible.
    ksort( $points, SORT_STRING );
    $points = array_values( $points );
    $centers = array();
    for ( $i = 0; $i < $count; $i++ ) {
      $best = null;
      $score = 0;
      foreach ( $points as $p ) {
        $d = 1;
        foreach ( $centers as $center ) {
          $d = min( $d, self::distance( $p['lab'], $center ) );
        }
        $s = $d * sqrt( $p['count'] ) * ( 0.1 + sqrt( $p['lab']['a'] ** 2 + $p['lab']['b'] ** 2 ) );
        if ( $s > $score && ( ! $centers || $d >= 0.035 ) ) {
          $score = $s;
          $best = $p['lab'];
        }
      }
      if ( null === $best ) {
        break;
      }
      $centers[] = $best;
    }
    for ( $iteration = 0; $iteration < 12; $iteration++ ) {
      $groups = array_fill( 0, count( $centers ), array( 'count' => 0, 'L' => 0, 'a' => 0, 'b' => 0, 'r' => 0, 'g' => 0, 'blue' => 0 ) );
      foreach ( $points as $p ) {
        $closest = 0;
        $distance = INF;
        foreach ( $centers as $index => $center ) {
          $d = self::distance( $p['lab'], $center );
          if ( $d < $distance ) {
            $distance = $d;
            $closest = $index;
          }
        }
        $n = $p['count'];
        $groups[ $closest ]['count'] += $n;
        foreach ( array( 'L', 'a', 'b' ) as $key ) {
          $groups[ $closest ][ $key ] += $p['lab'][ $key ] * $n;
        }
        foreach ( array( 'r', 'g', 'blue' ) as $i => $key ) {
          $groups[ $closest ][ $key ] += $p['rgb'][ $i ] * $n;
        }
      }
      foreach ( $groups as $index => $group ) {
        if ( $group['count'] ) {
          foreach ( array( 'L', 'a', 'b' ) as $key ) {
            $centers[ $index ][ $key ] = $group[ $key ] / $group['count'];
          }
        }
      }
    }
    // Merge nearly identical centers while retaining their weighted RGB and Lab sums.
    foreach ( $groups as $i => $group ) {
      if ( ! $group['count'] ) {
        continue;
      }
      foreach ( $groups as $j => $other ) {
        if ( $j <= $i || ! $other['count'] ) {
          continue;
        }
        $first = array();
        $second = array();
        foreach ( array( 'L', 'a', 'b' ) as $key ) {
          $first[ $key ] = $groups[ $i ][ $key ] / $groups[ $i ]['count'];
          $second[ $key ] = $other[ $key ] / $other['count'];
        }
        if ( self::distance( $first, $second ) < 0.035 ) {
          foreach ( array( 'count', 'L', 'a', 'b', 'r', 'g', 'blue' ) as $key ) {
            $groups[ $i ][ $key ] += $other[ $key ];
          }
          $groups[ $j ]['count'] = 0;
        }
      }
    }
    $total = array_sum( array_column( $groups, 'count' ) );
    $result = array();
    foreach ( $groups as $g ) {
      if ( ! $g['count'] ) {
        continue;
      }
      $lab = array();
      foreach ( array( 'L', 'a', 'b' ) as $key ) {
        $lab[ $key ] = round( $g[ $key ] / $g['count'], 8 );
      }
      $result[] = array(
            'hex' => sprintf( '#%02X%02X%02X', round( $g['r'] / $g['count'] ), round( $g['g'] / $g['count'] ), round( $g['blue'] / $g['count'] ) ),
            'ratio' => $g['count'] / $total,
            'oklab' => $lab,
        );
    }
    // Balance coverage with chroma so small but colourful clusters can stand out.
    usort( $result, static function ( $a, $b ) {
        $score_a = $a['ratio'] * ( 0.1 + hypot( $a['oklab']['a'], $a['oklab']['b'] ) );
        $score_b = $b['ratio'] * ( 0.1 + hypot( $b['oklab']['a'], $b['oklab']['b'] ) );
        $comparison = $score_b <=> $score_a;
        return 0 !== $comparison ? $comparison : strcmp( $a['hex'], $b['hex'] );
    } );
    return $result;
  }
}
