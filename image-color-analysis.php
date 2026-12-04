<?php
/**
 * Plugin Name: Image Color Analysis
 * Description: Extracts prominent image colours and matches them to a configurable palette.
 * Author: Max Gruson & Copilot
 * Version: 1.3.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: image-color-analysis
 *
 * @package ImageColorAnalysis
 */

defined( 'ABSPATH' ) || exit;

define( 'ICA_FILE', __FILE__ );
define( 'ICA_DIR', plugin_dir_path( __FILE__ ) );
define( 'ICA_VERSION', '1.3.4' );

require_once ICA_DIR . 'includes/class-ica-palette.php';
require_once ICA_DIR . 'includes/class-ica-extractor.php';
require_once ICA_DIR . 'includes/class-ica-matcher.php';
require_once ICA_DIR . 'includes/class-ica-batch.php';
require_once ICA_DIR . 'includes/class-ica-permissions.php';
require_once ICA_DIR . 'includes/class-ica-admin.php';

register_activation_hook(
  __FILE__,
  static function () {
    if ( ! get_option( ICA_Permissions::OPTION ) ) {
      ICA_Permissions::install();
    }
        update_option( 'ica_version', ICA_VERSION, false );
  }
);

register_deactivation_hook(
  __FILE__,
  static function () {
        global $wpdb;
        wp_clear_scheduled_hook( 'ica_batch_tick' );
        $locks = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_ica_lock_' ) . '%' ) );
    foreach ( $locks as $lock ) {
      delete_option( $lock );
    }
  }
);

add_filter(
  'wp_generate_attachment_metadata',
  static function ( $metadata, $attachment_id ) {
    if ( wp_attachment_is_image( $attachment_id ) ) {
      $result = ICA_Extractor::extract( $attachment_id, false );
      if ( ! is_wp_error( $result ) && ! ICA_Matcher::is_current( ICA_Matcher::get_matches( $attachment_id ) ) ) {
            ICA_Matcher::match( $attachment_id );
      }
    }
        return $metadata;
  },
  20,
  2
);

add_action(
  'ica_extraction_failed',
  static function ( $attachment_id, $error ) {
    if ( 'attachment' !== get_post_type( $attachment_id ) || 'ica_locked' === $error->get_error_code() ) {
      return;
    }
        update_post_meta( $attachment_id, '_ica_extraction_error', $error->get_error_code() );
        error_log( 'ICA extraction failed for attachment ' . absint( $attachment_id ) . ': ' . $error->get_error_code() );
  },
  10,
  2
);
add_action(
  'ica_extraction_completed',
  static function ( $attachment_id ) {
        delete_post_meta( $attachment_id, '_ica_extraction_error' );
  }
);

add_action( 'plugins_loaded', array( 'ICA_Permissions', 'init' ), 1 );
add_action( 'plugins_loaded', array( 'ICA_Batch', 'init' ) );
add_action(
  'init',
  static function () {
        load_plugin_textdomain( 'image-color-analysis', false, dirname( plugin_basename( ICA_FILE ) ) . '/languages' );
  },
  0
);
add_action(
  'carbon_fields_register_fields',
  static function () {
    if ( class_exists( 'Carbon_Fields\\Field\\Field' ) && class_exists( 'Carbon_Fields\\Field' ) ) {
      require_once ICA_DIR . 'includes/integrations/class-ica-carbon-fields.php';
      ICA_Carbon_Fields::init();
    }
  },
  1
);
add_action(
  'plugins_loaded',
  static function () {
    if ( is_admin() ) {
      ICA_Admin::init();
    }
  }
);
