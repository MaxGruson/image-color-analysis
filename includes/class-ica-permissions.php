<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers role capabilities and grants settings access from those capabilities.
 */
class ICA_Permissions {
  const OPTION = 'ica_permissions_initialized';
  const CAPABILITIES = array( 'ica_view_colors', 'ica_analyze_images', 'ica_manage_palette', 'ica_manage_settings', 'ica_manage_batches' );

  public static function capabilities() {
    return array(
    'ica_view_colors' => __( 'View colour analysis and suggestions', 'image-color-analysis' ),
    'ica_analyze_images' => __( 'Analyse images and change image overrides', 'image-color-analysis' ),
    'ica_manage_palette' => __( 'Manage the palette', 'image-color-analysis' ),
    'ica_manage_settings' => __( 'Manage general settings and colour count', 'image-color-analysis' ),
    'ica_manage_batches' => __( 'Manage batches', 'image-color-analysis' ),
    );
  }

  public static function init() {
    add_filter( 'user_has_cap', array( __CLASS__, 'access' ), 10, 3 );
    if ( ! get_option( self::OPTION ) ) {
      self::install();
    }
  }

  /**
   * Initialise plugin capabilities once without modifying unrelated rights.
   *
   * @return void
   */
  public static function install() {
    $roles = wp_roles();
    foreach ( $roles->roles as $name => $details ) {
      $role = get_role( $name );
      if ( ! $role ) {
        continue;
      }
      if ( 'administrator' === $name ) {
        foreach ( self::CAPABILITIES as $capability ) {
          $role->add_cap( $capability );
        }
      } elseif ( ! empty( $details['capabilities']['upload_files'] ) ) {
        $role->add_cap( 'ica_view_colors' );
        $role->add_cap( 'ica_analyze_images' );
      }
    }
    update_option( self::OPTION, 'yes', false );
  }

  /**
   * Preserve administrator access and derive access to the settings menu.
   *
   * @param array $allcaps User capabilities.
   * @param array $caps Primitive capabilities requested by WordPress.
   * @param array $args Original capability request and user context.
   * @return array Effective capabilities for this request.
   */
  public static function access( $allcaps, $caps, $args ) {
    if ( empty( $args[0] ) ) {
      return $allcaps;
    }
    $requested = $args[0];
    if ( in_array( $requested, self::CAPABILITIES, true ) && ! empty( $allcaps['manage_options'] ) ) {
      $allcaps[ $requested ] = true;
    }
    // The menu capability is derived; it is not an independently grantable right.
    if ( 'ica_access_settings' === $requested ) {
      $allcaps[ $requested ] = ! empty( $allcaps['manage_options'] ) || ! empty( $allcaps['ica_manage_palette'] )
      || ! empty( $allcaps['ica_manage_settings'] ) || ! empty( $allcaps['ica_manage_batches'] );
    }
    return $allcaps;
  }
}
