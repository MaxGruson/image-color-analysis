<?php
defined( 'ABSPATH' ) || exit;

/**
 * Coordinates resumable background batches and attachment processing locks.
 */
class ICA_Batch {
  const OPTION = 'ica_batch';

  public static function init() {
    add_action( 'wp_ajax_nopriv_ica_batch_worker', array( __CLASS__, 'worker' ) );
    add_action( 'wp_ajax_ica_batch_worker', array( __CLASS__, 'worker' ) );
  }

  /**
   * Acquire an expiring option-backed lock using an ownership token.
   *
   * @param string $name Lock identifier.
   * @return string|false Owner token, or false if already locked.
   */
  public static function lock( $name ) {
    global $wpdb;
    $key = '_ica_lock_' . $name;
    $token = wp_generate_uuid4();
    $value = array( 'token' => $token, 'expires' => time() + 600 );
    if ( add_option( $key, $value, '', false ) ) {
      return $token;
    }
    $old = get_option( $key );
    if ( is_array( $old ) && isset( $old['expires'] ) && $old['expires'] < time() ) {
      // Delete only the observed expired value so a newer lock is never removed.
      $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, maybe_serialize( $old ) ) );
      wp_cache_delete( $key, 'options' );
      if ( add_option( $key, $value, '', false ) ) {
        return $token;
      }
    }
    return false;
  }

  /**
   * Release a lock only when its current ownership token matches.
   *
   * @param string $name Lock identifier.
   * @param string $token Owner token returned by lock().
   * @return void
   */
  public static function unlock( $name, $token ) {
    global $wpdb;
    $key = '_ica_lock_' . $name;
    $old = get_option( $key );
    if ( is_array( $old ) && isset( $old['token'] ) && hash_equals( $old['token'], $token ) ) {
      $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, maybe_serialize( $old ) ) );
      wp_cache_delete( $key, 'options' );
    }
  }

  /**
   * Return batch state without exposing the private worker credential.
   *
   * @return array Public batch state.
   */
  public static function status() {
    $batch = get_option( self::OPTION, array() );
    if ( ! is_array( $batch ) || empty( $batch ) ) {
      return array();
    }
    if ( 'running' === $batch['status'] && ( ! isset( $batch['worker_sent'] ) || $batch['worker_sent'] < time() - 600 ) ) {
      self::pause_failed_worker( isset( $batch['worker_token'] ) ? $batch['worker_token'] : '', time() - 600 );
      $batch = get_option( self::OPTION, array() );
    }
    unset( $batch['worker_token'], $batch['selected'] );
    if ( ! empty( $batch['worker_error'] ) ) {
      $batch['worker_error'] = __( 'The background worker stopped. Check the site loopback and resume the batch.', 'image-color-analysis' );
    }
    return $batch;
  }

  /**
   * Start a non-blocking worker request for the current batch.
   *
   * @param string $token Private batch worker credential.
   * @return true|WP_Error Whether the worker request was sent.
   */
  private static function dispatch( $token ) {
    $result = wp_remote_post( admin_url( 'admin-ajax.php' ), array(
        'timeout' => 1,
        'blocking' => false,
        'body' => array( 'action' => 'ica_batch_worker', 'token' => $token ),
    ) );
    if ( is_wp_error( $result ) ) {
      error_log( 'ICA background worker request failed: ' . $result->get_error_message() );
      return new WP_Error( 'ica_worker_failed', __( 'The background worker could not be started. Check the site loopback and resume the batch.', 'image-color-analysis' ) );
    }
    return true;
  }

  /**
   * Handle an authenticated worker request independently of a browser session.
   *
   * @return void
   */
  public static function worker() {
    $token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? wp_unslash( $_POST['token'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Private worker credential, verified in tick().
    if ( ! self::tick( $token ) ) {
      wp_die( esc_html__( 'Permission denied.', 'image-color-analysis' ), '', array( 'response' => 403 ) );
    }
    wp_die();
  }

  /**
   * Apply a batch state transition while excluding concurrent workers.
   *
   * @param string $command Requested transition.
   * @param string $type Extraction, forced regeneration or matching mode.
   * @param int    $size Maximum number of attachments per tick.
   * @param array  $selected Selected attachment IDs, or an empty array for the whole library.
   * @return array|WP_Error Updated state or a transition error.
   */
  public static function command( $command, $type = '', $size = 5, $selected = array() ) {
    global $wpdb;
    $lock = self::lock( 'batch' );
    if ( ! $lock ) {
      return new WP_Error( 'ica_busy', __( 'A batch is currently processing. Try again shortly.', 'image-color-analysis' ) );
    }
    $token = '';
    try {
      $batch = get_option( self::OPTION );
      if ( 'start' === $command ) {
        if ( is_array( $batch ) && in_array( $batch['status'], array( 'running', 'paused' ), true ) ) {
          return new WP_Error( 'ica_batch_exists', __( 'Cancel the current batch before starting another.', 'image-color-analysis' ) );
        }
        if ( ! in_array( $type, array( 'extract', 'regenerate', 'match' ), true ) ) {
          return new WP_Error( 'ica_batch_type', __( 'Invalid batch type.', 'image-color-analysis' ) );
        }
        if ( ! is_array( $selected ) || ( $selected && 'regenerate' !== $type ) ) {
          return new WP_Error( 'ica_batch_selection', __( 'Select only existing JPEG, PNG or WebP images to regenerate.', 'image-color-analysis' ) );
        }
        $ids = array();
        foreach ( $selected as $id ) {
          if ( ( ! is_int( $id ) && ( ! is_string( $id ) || ! ctype_digit( $id ) ) ) || (int) $id < 1 ) {
            return new WP_Error( 'ica_batch_selection', __( 'Select only existing JPEG, PNG or WebP images to regenerate.', 'image-color-analysis' ) );
          }
          $post = get_post( (int) $id );
          if ( ! $post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status || ! in_array( $post->post_mime_type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
            return new WP_Error( 'ica_batch_selection', __( 'Select only existing JPEG, PNG or WebP images to regenerate.', 'image-color-analysis' ) );
          }
          $ids[] = (int) $id;
        }
        $ids = array_values( array_unique( $ids ) );
        sort( $ids, SORT_NUMERIC );
        // A fixed upper bound prevents new uploads from extending a running batch.
        $max = $ids ? max( $ids ) : (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ('image/jpeg','image/png','image/webp')" );
        $total = $ids ? count( $ids ) : (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ('image/jpeg','image/png','image/webp') AND ID <= %d", $max ) );
        $batch = array( 'type' => $type, 'status' => 'running', 'size' => max( 1, min( 20, absint( $size ) ) ), 'cursor' => 0, 'max' => $max, 'total' => $total, 'processed' => 0, 'failed' => array(), 'retry' => array() );
        if ( $ids ) {
          $batch['selected'] = $ids;
        }
      } elseif ( ! is_array( $batch ) ) {
        return new WP_Error( 'ica_no_batch', __( 'There is no batch to control.', 'image-color-analysis' ) );
      } elseif ( 'pause' === $command && 'running' === $batch['status'] ) {
        $batch['status'] = 'paused';
      } elseif ( 'resume' === $command && 'paused' === $batch['status'] ) {
        $batch['status'] = 'running';
      } elseif ( 'retry' === $command && 'complete' === $batch['status'] && ! empty( $batch['failed'] ) ) {
        $batch['retry'] = array_values( $batch['failed'] );
        $batch['failed'] = array();
        $batch['total'] = count( $batch['retry'] );
        $batch['processed'] = 0;
        $batch['status'] = 'running';
      } elseif ( 'cancel' === $command ) {
        wp_clear_scheduled_hook( 'ica_batch_tick' );
        delete_option( self::OPTION );
        return array();
      } else {
        return new WP_Error( 'ica_invalid_command', __( 'The batch cannot perform that action.', 'image-color-analysis' ) );
      }
      if ( 'running' === $batch['status'] ) {
        $token = wp_generate_password( 64, false, false );
        $batch['worker_token'] = $token;
        $batch['worker_sent'] = time();
        unset( $batch['worker_error'] );
      }
      update_option( self::OPTION, $batch, false );
      wp_clear_scheduled_hook( 'ica_batch_tick' );
    } finally {
      self::unlock( 'batch', $lock );
    }
    if ( $token ) {
      $result = self::dispatch( $token );
      if ( is_wp_error( $result ) ) {
        self::pause_failed_worker( $token );
        return $result;
      }
    }
    return self::status();
  }

  private static function pause_failed_worker( $token, $stale_before = null ) {
    $lock = self::lock( 'batch' );
    if ( ! $lock ) {
      if ( null === $stale_before ) {
        error_log( 'ICA could not pause a batch after a worker request failed.' );
      }
      return;
    }
    try {
      $batch = get_option( self::OPTION );
      if ( is_array( $batch ) && 'running' === $batch['status']
            && ( ! isset( $batch['worker_token'] ) || ( is_string( $batch['worker_token'] ) && hash_equals( $batch['worker_token'], $token ) ) )
            && ( null === $stale_before || ! isset( $batch['worker_sent'] ) || $batch['worker_sent'] < $stale_before ) ) {
        $batch['status'] = 'paused';
        $batch['worker_error'] = 'worker_failed';
        update_option( self::OPTION, $batch, false );
      }
    } finally {
      self::unlock( 'batch', $lock );
    }
  }

  /**
   * Process one bounded batch and persist progress after every attachment.
   *
   * @param string $token Private batch worker credential.
   * @return bool Whether the worker was authorised.
   */
  public static function tick( $token ) {
    global $wpdb;
    $lock = self::lock( 'batch' );
    if ( ! $lock ) {
      $batch = get_option( self::OPTION );
      if ( is_array( $batch ) && 'running' === $batch['status'] && isset( $batch['worker_token'] )
            && is_string( $batch['worker_token'] ) && '' !== $token && hash_equals( $batch['worker_token'], $token ) ) {
        sleep( 1 );
        $result = self::dispatch( $token );
        if ( is_wp_error( $result ) ) {
          self::pause_failed_worker( $token );
        }
        return true;
      }
      return false;
    }
    $continue = false;
    try {
      $batch = get_option( self::OPTION );
      if ( ! is_array( $batch ) || 'running' !== $batch['status'] || ! isset( $batch['worker_token'] )
            || ! is_string( $batch['worker_token'] ) || '' === $token || ! hash_equals( $batch['worker_token'], $token ) ) {
        return false;
      }
      $retrying = ! empty( $batch['retry'] );
      if ( $retrying ) {
        $ids = array_slice( $batch['retry'], 0, $batch['size'] );
      } elseif ( ! empty( $batch['selected'] ) ) {
        $remaining = array_filter( $batch['selected'], static function ( $id ) use ( $batch ) {
          return $id > $batch['cursor'];
        } );
        $ids = array_slice( $remaining, 0, $batch['size'] );
      } else {
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ('image/jpeg','image/png','image/webp') AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT %d", $batch['cursor'], $batch['max'], $batch['size'] ) );
      }
      foreach ( $ids as $id ) {
        $id = (int) $id;
        $result = in_array( $batch['type'], array( 'extract', 'regenerate' ), true ) ? ICA_Extractor::extract( $id, 'regenerate' === $batch['type'] ) : true;
        if ( ! is_wp_error( $result ) ) {
          $result = ICA_Matcher::match( $id );
        }
        if ( is_wp_error( $result ) ) {
          $batch['failed'][] = $id;
          error_log( 'ICA batch attachment ' . $id . ': ' . $result->get_error_code() );
        }
        ++$batch['processed'];
        $batch['cursor'] = max( $batch['cursor'], $id );
        if ( $retrying ) {
          array_shift( $batch['retry'] );
        }
        // Persist each item so a timeout does not repeat completed work.
        update_option( self::OPTION, $batch, false );
      }
      if ( empty( $batch['retry'] ) && ( empty( $ids ) || $batch['processed'] >= $batch['total'] ) ) {
        $batch['status'] = 'complete';
      }
      $batch['worker_sent'] = time();
      update_option( self::OPTION, $batch, false );
      $continue = 'running' === $batch['status'];
    } finally {
      self::unlock( 'batch', $lock );
    }
    if ( $continue ) {
      $result = self::dispatch( $token );
      if ( is_wp_error( $result ) ) {
        self::pause_failed_worker( $token );
      }
    }
    return true;
  }
}
