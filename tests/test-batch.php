<?php
/**
 * Isolated batch fixtures provide WordPress stand-ins in one CLI file.
 *
 * @package ImageColorAnalysis
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound
if ( 'cli' !== PHP_SAPI ) {
  http_response_code( 403 );
  exit;
}
define( 'ABSPATH', __DIR__ );
define( 'ICA_FILE', __FILE__ );
define( 'ICA_VERSION', 'test' );
$options = array();
$requests = array();
$fail_request = false;
$matches = array();
$extractions = array();
$failed_extraction = 0;
$can_manage = true;
$localized = array();

/** Minimal error response for simulated network failures. */
class WP_Error {
  /** @var string Error message. */
  private $message;
  public function __construct( $code, $message ) {
    $this->message = $message;
  }
  public function get_error_message() {
    return $this->message;
  }
  public function get_error_code() {
    return 'test_error';
  }
}

function __( $message, $domain ) {
 return $message; }
function is_wp_error( $value ) {
 return $value instanceof WP_Error; }
function absint( $value ) {
 return abs( (int) $value ); }
function wp_generate_uuid4() {
 return uniqid( '', true ); }
function wp_generate_password( $length, $special, $extra ) {
 return str_repeat( uniqid(), 5 ); }
function maybe_serialize( $value ) {
 return serialize( $value ); }
function wp_cache_delete( $key, $group ) {}
function wp_clear_scheduled_hook( $hook ) {}
function get_post( $id ) {
  if ( ! in_array( $id, array( 1, 2, 3 ), true ) ) {
    return null;
  }
  return (object) array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 3 === $id ? 'application/pdf' : 'image/jpeg' );
}
function current_user_can( $capability ) {
  global $can_manage;
  return $can_manage;
}
function plugins_url( $path, $file ) {
  return $path;
}
function wp_enqueue_style( ...$args ) {}
function wp_enqueue_script( ...$args ) {}
function wp_create_nonce( $action ) {
  return 'nonce';
}
function wp_localize_script( $handle, $object, $data ) {
  global $localized;
  $localized = $data;
}
function check_ajax_referer( $action, $field ) {}
function wp_send_json_error( $data, $status ) {
  throw new RuntimeException( $data['message'], $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI fixture.
}
function admin_url( $path ) {
 return 'http://example.test/' . $path; }
function get_option( $key, $default = false ) {
  global $options;
  return $options[ $key ] ?? $default;
}
function add_option( $key, $value, $deprecated = '', $autoload = false ) {
  global $options;
  if ( array_key_exists( $key, $options ) ) {
    return false;
  }
  $options[ $key ] = $value;
  return true;
}
function update_option( $key, $value, $autoload = null ) {
  global $options;
  $options[ $key ] = $value;
}
function delete_option( $key ) {
  global $options;
  unset( $options[ $key ] );
}
function wp_remote_post( $url, $args ) {
  global $requests, $fail_request;
  $requests[] = $args;
  return $fail_request ? new WP_Error( 'http_request_failed', 'Connection failed' ) : array();
}

/** In-memory batch query and lock stand-in. */
class Test_DB {
  /** @var string Posts table name. */
  public $posts = 'posts';
  /** @var string Options table name. */
  public $options = 'options';
  public function prepare( $query, ...$args ) {
 return array( $query, $args ); }
  public function get_var( $query ) {
 return 3; }
  public function get_col( $query ) {
    $cursor = $query[1][0];
    $size = $query[1][2];
    return array_slice( array_values( array_filter( array( 1, 2, 3 ), static function ( $id ) use ( $cursor ) {
    return $id > $cursor; } ) ), 0, $size );
  }
  public function query( $query ) {
    global $options;
    list( $key, $value ) = $query[1];
    if ( isset( $options[ $key ] ) && serialize( $options[ $key ] ) === $value ) {
      unset( $options[ $key ] );
    }
  }
}
/** Extraction stand-in for the worker. */
class ICA_Extractor {
  public static function extract( $id, $force ) {
    global $extractions, $failed_extraction;
    $extractions[] = array( $id, $force );
    return $id === $failed_extraction ? new WP_Error( 'test_error', 'Simulated extraction failure' ) : true;
  }
}
/** Matching stand-in records processed images. */
class ICA_Matcher {
  public static function match( $id ) {
    global $matches;
    $matches[] = $id;
    return true;
  }
}
$wpdb = new Test_DB();
require dirname( __DIR__ ) . '/includes/class-ica-batch.php';
require dirname( __DIR__ ) . '/includes/class-ica-admin.php';

function check_batch( $condition, $message ) {
  if ( ! $condition ) {
    throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI exception.
  }
}

$status = ICA_Batch::command( 'start', 'extract', 2 );
check_batch( 'running' === $status['status'] && ! isset( $status['worker_token'] ), 'Start must dispatch immediately without exposing the worker credential.' );
check_batch( 1 === count( $requests ) && false === $requests[0]['blocking'], 'Start must launch a non-blocking request.' );
$token = $requests[0]['body']['token'];
check_batch( ! ICA_Batch::tick( 'invalid' ) && 0 === count( $matches ), 'An invalid credential must not process images.' );
check_batch( ICA_Batch::tick( $token ) && array( 1, 2 ) === $matches && 2 === count( $requests ), 'A worker must process its chunk and launch the next one.' );
check_batch( ICA_Batch::tick( $token ) && array( 1, 2, 3 ) === $matches && 'complete' === ICA_Batch::status()['status'], 'The final worker must complete without scheduling another request.' );
check_batch( array( array( 1, false ), array( 2, false ), array( 3, false ) ) === $extractions, 'Normal analysis must continue to reuse current extractions.' );
check_batch( 2 === count( $requests ), 'A completed batch must not start another worker.' );

$extractions = array();
$matches = array();
ICA_Batch::command( 'start', 'regenerate', 2 );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
check_batch( ICA_Batch::tick( $token ) && ICA_Batch::tick( $token ), 'Regeneration must process all chunks.' );
check_batch( array( array( 1, true ), array( 2, true ), array( 3, true ) ) === $extractions && array( 1, 2, 3 ) === $matches, 'Regeneration must force extraction and update matches for every image.' );

$extractions = array();
$matches = array();
$status = ICA_Batch::command( 'start', 'regenerate', 1, array( '2', 1, 2 ) );
check_batch( 2 === $status['total'] && ! isset( $status['selected'] ), 'A selection must be deduplicated and excluded from public status.' );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
check_batch( ICA_Batch::tick( $token ) && array( 1 ) === $matches, 'The first selected image must be processed in ID order.' );
ICA_Batch::command( 'pause' );
ICA_Batch::command( 'resume' );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
check_batch( ICA_Batch::tick( $token ) && array( 1, 2 ) === $matches && 'complete' === ICA_Batch::status()['status'], 'A resumed selection must process only the remaining selected images.' );
check_batch( array( array( 1, true ), array( 2, true ) ) === $extractions, 'Selected images must be freshly extracted.' );
$matches = array();
$failed_extraction = 2;
ICA_Batch::command( 'start', 'regenerate', 2, array( 1, 2 ) );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
ICA_Batch::tick( $token );
check_batch( array( 1 ) === $matches && array( 2 ) === ICA_Batch::status()['failed'], 'A failed selected image must be reported without matching it.' );
$failed_extraction = 0;
ICA_Batch::command( 'retry' );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
ICA_Batch::tick( $token );
check_batch( array( 1, 2 ) === $matches && 'complete' === ICA_Batch::status()['status'], 'Retry must process only failed selected images.' );
foreach ( array( array( 1, 3 ), array( 999 ), array( 'bad' ), null ) as $selection ) {
  check_batch( is_wp_error( ICA_Batch::command( 'start', 'regenerate', 1, $selection ) ), 'Invalid or unsupported selections must not fall back to the full library.' );
}
check_batch( is_wp_error( ICA_Batch::command( 'start', 'extract', 1, array( 1 ) ) ), 'Selection must only apply to regeneration.' );

ICA_Admin::assets( 'upload.php' );
check_batch( is_array( $localized['mediaBatch'] ), 'Batch managers must receive the Media Library action.' );
$can_manage = false;
ICA_Admin::assets( 'upload.php' );
check_batch( false === $localized['mediaBatch'], 'Users without batch permission must not receive the action.' );
try {
  ICA_Admin::batch_ajax();
  throw new RuntimeException( 'The batch endpoint must reject users without permission.' );
} catch ( RuntimeException $error ) {
  check_batch( 403 === $error->getCode(), 'The batch endpoint must reject users without permission.' );
}
$can_manage = true;
ICA_Admin::assets( 'post.php' );
check_batch( false === $localized['mediaBatch'], 'The Media Library action must not appear on other screens.' );

$fail_request = true;
$result = ICA_Batch::command( 'start', 'extract', 2 );
check_batch( is_wp_error( $result ) && 'paused' === ICA_Batch::status()['status'] && ! empty( ICA_Batch::status()['worker_error'] ), 'A failed launch must report the error and allow resuming.' );
$fail_request = false;
$status = ICA_Batch::command( 'resume' );
check_batch( 'running' === $status['status'] && empty( $status['worker_error'] ), 'Resuming must launch a new worker and clear the error.' );
$old_token = $requests[ count( $requests ) - 1 ]['body']['token'];
check_batch( 'paused' === ICA_Batch::command( 'pause' )['status'], 'A running batch must be pausable.' );
ICA_Batch::command( 'resume' );
check_batch( ! ICA_Batch::tick( $old_token ), 'A previous worker credential must not work after resuming.' );
$old_token = $requests[ count( $requests ) - 1 ]['body']['token'];
$options['ica_batch']['worker_sent'] = time() - 601;
check_batch( 'paused' === ICA_Batch::status()['status'] && ! empty( ICA_Batch::status()['worker_error'] ), 'An abandoned worker must become resumable.' );
check_batch( ! ICA_Batch::tick( $old_token ), 'A paused batch must not process stale worker requests.' );

ICA_Batch::command( 'cancel' );
$matches = array();
ICA_Batch::command( 'start', 'extract', 2 );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
$fail_request = true;
check_batch( ICA_Batch::tick( $token ) && array( 1, 2 ) === $matches, 'A chunk must retain progress if its next worker cannot start.' );
$status = ICA_Batch::status();
check_batch( 'paused' === $status['status'] && 2 === $status['processed'] && ! empty( $status['worker_error'] ), 'A failed continuation must pause and report the error.' );
$fail_request = false;
ICA_Batch::command( 'resume' );
$token = $requests[ count( $requests ) - 1 ]['body']['token'];
check_batch( ICA_Batch::tick( $token ) && array( 1, 2, 3 ) === $matches && 'complete' === ICA_Batch::status()['status'], 'Resuming must continue from saved progress.' );
echo "Background batch tests passed.\n";
