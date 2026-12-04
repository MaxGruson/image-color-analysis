<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'ica_delete_on_uninstall' ) ) {
  return;
}

global $wpdb;
foreach ( array( '_ica_extracted_colors', '_ica_palette_matches', '_ica_source_hash', '_ica_extraction_error', '_ica_extraction_overrides' ) as $meta_key ) {
  delete_post_meta_by_key( $meta_key );
}
wp_clear_scheduled_hook( 'ica_batch_tick' );
$lock_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_ica_lock_' ) . '%' ) );
foreach ( $lock_names as $lock_name ) {
  delete_option( $lock_name );
}
foreach ( wp_roles()->roles as $name => $details ) {
  $role = get_role( $name );
  if ( $role ) {
    foreach ( array( 'ica_view_colors', 'ica_analyze_images', 'ica_manage_palette', 'ica_manage_settings', 'ica_manage_batches' ) as $capability ) {
      $role->remove_cap( $capability );
    }
  }
}
foreach ( array( 'ica_palette', 'ica_version', 'ica_batch', 'ica_delete_on_uninstall', 'ica_extraction_options', 'ica_permissions_initialized' ) as $option ) {
  delete_option( $option );
}
