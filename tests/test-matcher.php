<?php
/**
 * CLI fixtures intentionally provide several WordPress stand-ins in one file.
 *
 * @package ImageColorAnalysis
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( 'cli' !== PHP_SAPI ) {
  http_response_code( 403 );
  exit;
}

define( 'ABSPATH', __DIR__ );

$test_meta = array();
$test_options = array();

function get_post_meta( $id, $key, $single ) {
  global $test_meta;
  return $test_meta[ $key ] ?? '';
}

function update_post_meta( $id, $key, $value ) {
  global $test_meta;
  $test_meta[ $key ] = $value;
}

function get_option( $key, $default = false ) {
  global $test_options;
  return $test_options[ $key ] ?? $default;
}

function absint( $value ) {
  return abs( (int) $value );
}

function wp_attachment_is_image( $id ) {
  return 1 === $id;
}

function is_wp_error( $value ) {
  return $value instanceof WP_Error;
}

function __( $message, $domain ) {
  return $message;
}

function do_action( ...$args ) {}

/** Minimal WordPress error stand-in for isolated matcher tests. */
class WP_Error {
  /** @var string Error code asserted by the tests. */
  public $code;

  public function __construct( $code, $message ) {
    $this->code = $code;
  }
}

/** Stub the attachment lock without invoking WordPress. */
class ICA_Batch {
  public static function lock( $name ) {
    return true;
  }

  public static function unlock( $name, $lock ) {}
}

/** Supply a configurable palette to the isolated matcher. */
class ICA_Palette {
  /** @var array Palette entries used by each test. */
  public static $palette = array();

  public static function get_palette() {
    return self::$palette;
  }

  public static function hash( $palette ) {
    return hash( 'sha256', json_encode( $palette ) );
  }
}

require dirname( __DIR__ ) . '/includes/class-ica-extractor.php';
require dirname( __DIR__ ) . '/includes/class-ica-matcher.php';

function check_matcher( $condition, $message ) {
  if ( ! $condition ) {
    throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI exception, not HTML.
  }
}

function source_color( $hex, $ratio ) {
  $rgb = sscanf( $hex, '#%02x%02x%02x' );
  return array( 'hex' => $hex, 'ratio' => $ratio, 'oklab' => ICA_Extractor::oklab( $rgb[0], $rgb[1], $rgb[2] ) );
}

function match_colors( $colors ) {
  global $test_meta;
  $test_meta[ ICA_Extractor::META ] = array( 'version' => ICA_Extractor::VERSION, 'options' => ICA_Extractor::options( 1 ), 'colors' => $colors );
  return ICA_Matcher::match( 1 );
}

ICA_Palette::$palette = array_map(
  static function ( $hex ) {
    return array( 'name' => $hex, 'hex' => $hex ); },
  array( '#FF9103', '#FF5733', '#FF3D83', '#786BFF', '#B34BFF', '#168CFF', '#00D27E' )
);

$result = match_colors( array(
    source_color( '#23094E', 0.385 ),
    source_color( '#6239BE', 0.234 ),
    source_color( '#591E6A', 0.211 ),
    source_color( '#B93586', 0.132 ),
    source_color( '#F98C66', 0.038 ),
) );
check_matcher( array_column( $result['matches'], 'color' ) === array( '#786BFF', '#FF3D83', '#FF9103' ), 'Distinct example colours should be ranked by combined coverage.' );
check_matcher( '#6239BE' === $result['matches'][0]['source'], 'A combined match should retain its nearest source.' );
check_matcher( array_keys( $result['matches'][0] ) === array( 'source', 'color', 'distance' ), 'Match metadata shape changed.' );
check_matcher( ICA_Matcher::is_current( $result ), 'New matches should be current.' );
$test_meta[ ICA_Extractor::META ]['version'] = 1;
$stale = ICA_Matcher::match( 1 );
check_matcher( is_wp_error( $stale ) && 'ica_outdated_colors' === $stale->code, 'Outdated extraction must not be re-matched.' );

$old = $result;
$old['version'] = 1;
$old['algorithm'] = 'oklab-euclidean';
check_matcher( ! ICA_Matcher::is_current( $old ), 'Old algorithm matches must be outdated.' );
$old = $result;
$old['algorithm'] = 'oklab-euclidean';
check_matcher( ! ICA_Matcher::is_current( $old ), 'A different algorithm must be outdated.' );
$old = $result;
unset( $old['count'] );
check_matcher( ! ICA_Matcher::is_current( $old ), 'Matches without a count must be outdated.' );

$one = match_colors( array( source_color( '#F98C66', 1 ) ) );
check_matcher( array_column( $one['matches'], 'color' ) === array( '#FF9103' ), 'One source must not produce several similar suggestions.' );
check_matcher( array() === match_colors( array() )['matches'], 'No extracted colours should produce no matches.' );

$four = match_colors( array(
    source_color( '#FF9103', 0.1 ),
    source_color( '#FF3D83', 0.2 ),
    source_color( '#786BFF', 0.3 ),
    source_color( '#00D27E', 0.4 ),
) );
check_matcher( array_column( $four['matches'], 'color' ) === array( '#00D27E', '#786BFF', '#FF3D83' ), 'Only the three highest-coverage matches should be returned.' );

ICA_Palette::$palette = array_reverse( ICA_Palette::$palette );
check_matcher( ! ICA_Matcher::is_current( $four ), 'Palette changes must invalidate matches.' );
check_matcher( array_column( match_colors( array(
    source_color( '#FF9103', 0.1 ),
    source_color( '#FF3D83', 0.2 ),
    source_color( '#786BFF', 0.3 ),
    source_color( '#00D27E', 0.4 ),
) )['matches'], 'color' ) === array( '#00D27E', '#786BFF', '#FF3D83' ), 'Matching should not depend on palette order.' );

$add_pixel = new ReflectionMethod( ICA_Extractor::class, 'add_pixel' );
$add_pixel->setAccessible( true );
$points = array();
$options = ICA_Extractor::options( 1 );
foreach ( array( array( 20, 20, 20 ), array( 235, 235, 235 ), array( 128, 128, 128 ), array( 20, 20, 21 ), array( 234, 235, 235 ) ) as $rgb ) {
  $add_pixel->invokeArgs( null, array( &$points, $rgb[0], $rgb[1], $rgb[2], $options ) );
}
check_matcher( array_map( 'strval', array_keys( $points ) ) === array( '808080', '141415', 'EAEBEB' ), 'Default thresholds should exclude only near-black and near-white.' );
$test_options[ ICA_Extractor::OPTIONS ] = array( 'black' => 'no', 'white' => 'yes' );
$test_meta[ ICA_Extractor::OVERRIDES ] = array( 'black' => 'inherit', 'white' => 'include' );
$options = ICA_Extractor::options( 1 );
check_matcher( array( 'black' => false, 'white' => false, 'count' => 3 ) === $options, 'Image overrides should combine with global defaults.' );
$add_pixel->invokeArgs( null, array( &$points, 0, 0, 0, $options ) );
$add_pixel->invokeArgs( null, array( &$points, 255, 255, 255, $options ) );
check_matcher( isset( $points['000000'], $points['FFFFFF'] ), 'Disabled exclusions should admit black and white.' );
$data = array( 'version' => ICA_Extractor::VERSION, 'options' => $options );
check_matcher( ICA_Extractor::is_current( 1, $data ), 'Effective options should be current.' );
$test_options[ ICA_Extractor::OPTIONS ]['black'] = 'yes';
check_matcher( ! ICA_Extractor::is_current( 1, $data ), 'An inherited global change should invalidate extraction.' );
$test_meta[ ICA_Extractor::OVERRIDES ]['black'] = 'include';
check_matcher( ICA_Extractor::is_current( 1, $data ), 'An explicit override should ignore changes to its global setting.' );

$test_options[ ICA_Extractor::OPTIONS ]['count'] = 1;
check_matcher( ! ICA_Extractor::is_current( 1, $data ), 'Changing the count must invalidate extraction.' );
check_matcher( ! ICA_Matcher::is_current( $result ), 'Changing the count must invalidate matches.' );
$single = match_colors( array( source_color( '#FF9103', 0.6 ), source_color( '#168CFF', 0.4 ) ) );
check_matcher( 1 === count( $single['matches'] ), 'Count one must limit matches to one.' );

$test_options[ ICA_Extractor::OPTIONS ]['count'] = 10;
$hexes = array( '#FF0000', '#00FF00', '#0000FF', '#FFFF00', '#FF00FF', '#00FFFF', '#FF8000', '#8000FF', '#008080', '#808080' );
ICA_Palette::$palette = array_map(
  static function ( $hex ) {
    return array( 'name' => $hex, 'hex' => $hex );
  },
  $hexes
);
$sources = array_map(
  static function ( $hex ) {
    return source_color( $hex, 0.1 );
  },
  $hexes
);
$ten = match_colors( $sources );
check_matcher( 10 === count( $ten['matches'] ) && 10 === count( array_unique( array_column( $ten['matches'], 'color' ) ) ), 'Count ten must allow ten distinct matches.' );
$points = array();
foreach ( $hexes as $hex ) {
  $rgb = sscanf( $hex, '#%02x%02x%02x' );
  $add_pixel->invokeArgs( null, array( &$points, $rgb[0], $rgb[1], $rgb[2], ICA_Extractor::options( 1 ) ) );
}
$cluster = new ReflectionMethod( ICA_Extractor::class, 'cluster' );
$cluster->setAccessible( true );
check_matcher( 1 === count( $cluster->invoke( null, $points, 1 ) ), 'Count one must extract one cluster.' );
check_matcher( 10 === count( $cluster->invoke( null, $points, 10 ) ), 'Count ten must extract ten distinct clusters when available.' );

$test_options[ ICA_Extractor::OPTIONS ]['count'] = 3;
ICA_Palette::$palette = array_slice( ICA_Palette::$palette, 0, 3 );
$duplicates = match_colors( array( source_color( '#FF0000', 0.5 ), source_color( '#FF1000', 0.3 ), source_color( '#FE0000', 0.2 ) ) );
check_matcher( 3 === count( $duplicates['matches'] ) && 3 === count( array_unique( array_column( $duplicates['matches'], 'color' ) ) ), 'Shared nearest matches must use unused palette colours where available.' );
ICA_Palette::$palette = array_slice( ICA_Palette::$palette, 0, 2 );
check_matcher( 2 === count( match_colors( $sources )['matches'] ), 'Matches cannot exceed the number of palette colours.' );
check_matcher( 1 === count( $cluster->invoke( null, array_slice( $points, 0, 1 ), 10 ) ), 'Extraction cannot invent distinct colours.' );

foreach ( array( 0, 11, '-1', '1.5', 'abc', array( 3 ) ) as $invalid ) {
  $test_options[ ICA_Extractor::OPTIONS ]['count'] = $invalid;
  check_matcher( is_wp_error( ICA_Extractor::options( 1 ) ), 'Invalid stored counts must produce an error.' );
}

echo "Matcher and extraction-option tests passed.\n";
