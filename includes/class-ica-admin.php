<?php
defined( 'ABSPATH' ) || exit;

/**
 * Renders administration screens and checks permissions on every write action.
 */
class ICA_Admin {
  public static function init() {
    add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
    add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
    add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
    add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'attachment_fields' ), 10, 2 );
    add_action( 'wp_ajax_ica_attachment', array( __CLASS__, 'attachment_ajax' ) );
    add_action( 'wp_ajax_ica_suggestions', array( __CLASS__, 'suggestions_ajax' ) );
    add_action( 'wp_ajax_ica_batch', array( __CLASS__, 'batch_ajax' ) );
    add_action( 'admin_post_ica_save_palette', array( __CLASS__, 'save_palette' ) );
    add_action( 'admin_post_ica_save_settings', array( __CLASS__, 'save_settings' ) );
    add_action( 'admin_post_ica_save_permissions', array( __CLASS__, 'save_permissions' ) );
  }

  public static function notice() {
    if ( current_user_can( 'manage_options' ) && ! extension_loaded( 'gd' ) && ! extension_loaded( 'imagick' ) ) {
      echo '<div class="notice notice-warning"><p>' . esc_html__( 'Image Color Analysis requires the Imagick or GD PHP extension to analyse images.', 'image-color-analysis' ) . '</p></div>';
    }
  }

  public static function menu() {
    if ( current_user_can( 'manage_options' ) ) {
      add_options_page( __( 'Image Color Analysis', 'image-color-analysis' ), __( 'Image Color Analysis', 'image-color-analysis' ), 'ica_access_settings', 'image-color-analysis', array( __CLASS__, 'page' ) );
    } else {
      add_menu_page( __( 'Image Color Analysis', 'image-color-analysis' ), __( 'Image Color Analysis', 'image-color-analysis' ), 'ica_access_settings', 'image-color-analysis', array( __CLASS__, 'page' ), 'dashicons-art' );
    }
  }

  public static function assets( $hook ) {
    if ( ! in_array( $hook, array( 'settings_page_image-color-analysis', 'toplevel_page_image-color-analysis', 'upload.php', 'post.php', 'post-new.php' ), true ) ) {
      return;
    }
    wp_enqueue_style( 'ica-admin', plugins_url( 'assets/css/admin.css', ICA_FILE ), array(), ICA_VERSION );
    wp_enqueue_script( 'ica-admin', plugins_url( 'assets/js/admin.js', ICA_FILE ), array(), ICA_VERSION, true );
    wp_localize_script( 'ica-admin', 'icaAdmin', array(
          'ajax' => admin_url( 'admin-ajax.php' ),
          'nonce' => wp_create_nonce( 'ica_admin' ),
          'error' => __( 'The request failed. Please try again.', 'image-color-analysis' ),
          'remove' => __( 'Remove', 'image-color-analysis' ),
          'name' => __( 'Colour name', 'image-color-analysis' ),
          'hex' => __( 'HEX colour', 'image-color-analysis' ),
          'picker' => __( 'Choose a colour', 'image-color-analysis' ),
          'mediaBatch' => 'upload.php' === $hook && current_user_can( 'ica_manage_batches' ) ? array(
              'label' => __( 'Regenerate image colours', 'image-color-analysis' ),
              'help' => __( 'Regenerate selected images, or all supported images if none are selected.', 'image-color-analysis' ),
              'started' => __( 'Batch started. Manage its progress in Image Color Analysis settings.', 'image-color-analysis' ),
          ) : false,
          'colorNames' => require __DIR__ . '/ica-color-names.php',
          'batchStatus' => __( 'Status: %1$s. Processed: %2$d. Remaining: %3$d. Failed: %4$d.', 'image-color-analysis' ),
          'noBatch' => __( 'No batch is active.', 'image-color-analysis' ),
          'statuses' => array(
              'running' => __( 'Running', 'image-color-analysis' ),
              'paused' => __( 'Paused', 'image-color-analysis' ),
              'complete' => __( 'Complete', 'image-color-analysis' ),
          ),
    ) );
  }

  public static function attachment_fields( $fields, $post ) {
    if ( ! wp_attachment_is_image( $post->ID ) || ! current_user_can( 'edit_post', $post->ID )
          || ( ! current_user_can( 'ica_view_colors' ) && ! current_user_can( 'ica_analyze_images' ) ) ) {
      return $fields;
    }
    $fields['ica_colors'] = array( 'label' => __( 'Image Color Analysis', 'image-color-analysis' ), 'input' => 'html', 'html' => self::attachment_html( $post->ID ) );
    return $fields;
  }

  private static function attachment_html( $id ) {
    $colors = ICA_Extractor::get_colors( $id );
    $matches = ICA_Matcher::get_matches( $id );
    $palette = ICA_Palette::get_palette();
    $extraction_error = get_post_meta( $id, '_ica_extraction_error', true );
    $limit = ICA_Extractor::color_count();
    $count_error = is_wp_error( $limit ) ? $limit : null;
    $current = ICA_Extractor::is_current( $id, $colors ) && ICA_Matcher::is_current( $matches );
    $overrides = get_post_meta( $id, ICA_Extractor::OVERRIDES, true );
    $rows = array();
    if ( ! $count_error && $current && ! empty( $matches['matches'] ) ) {
      foreach ( array_slice( $matches['matches'], 0, $limit ) as $match ) {
        $rows[] = array( 'source' => $match['source'], 'color' => $match['color'] );
      }
    }
    if ( ! $count_error && ! empty( $colors['colors'] ) ) {
      $shown = array_column( $rows, 'source' );
      foreach ( array_slice( $colors['colors'], 0, $limit ) as $color ) {
        if ( ! in_array( $color['hex'], $shown, true ) ) {
          $rows[] = array( 'source' => $color['hex'], 'color' => '' );
        }
      }
    }
    ob_start();
    ?>
        <div class="ica-attachment" data-id="<?php echo esc_attr( $id ); ?>">
    <?php if ( $count_error ) : ?><p class="notice notice-error"><?php echo esc_html( $count_error->get_error_message() ); ?></p><?php endif; ?>
    <?php if ( $extraction_error ) : ?>
                <p class="notice notice-error"><?php esc_html_e( 'The last extraction failed. Re-extract the image after checking its format and server image support.', 'image-color-analysis' ); ?></p>
            <?php endif; ?>
            <table class="ica-results">
                <thead><tr>
                    <th scope="col"><?php esc_html_e( 'Extracted colours', 'image-color-analysis' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Palette matches', 'image-color-analysis' ); ?> <span class="ica-match-status">— <?php echo $current ? esc_html__( 'current', 'image-color-analysis' ) : esc_html__( 'missing or outdated', 'image-color-analysis' ); ?></span></th>
                </tr></thead>
                <tbody>
    <?php foreach ( $rows as $row ) : ?>
                        <tr>
                            <td><span class="ica-swatch" style="background-color:<?php echo esc_attr( $row['source'] ); ?>"></span> <?php echo esc_html( $row['source'] ); ?></td>
                            <td><?php if ( $row['color'] ) : ?><span class="ica-swatch" style="background-color:<?php echo esc_attr( $row['color'] ); ?>"></span> <?php echo esc_html( ICA_Palette::name_for( $row['color'], $palette ) ); ?><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
    <?php if ( empty( $colors['colors'] ) ) : ?>
                        <tr><td colspan="2"><?php esc_html_e( 'No eligible colours have been extracted.', 'image-color-analysis' ); ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
    <?php if ( current_user_can( 'ica_analyze_images' ) ) : ?>
      <?php foreach ( array( 'black' => __( 'Ignore black', 'image-color-analysis' ), 'white' => __( 'Ignore white', 'image-color-analysis' ) ) as $color => $label ) : ?>
                    <p><label><?php echo esc_html( $label ); ?>
                        <select class="ica-override" data-color="<?php echo esc_attr( $color ); ?>">
        <?php $value = is_array( $overrides ) && isset( $overrides[ $color ] ) ? $overrides[ $color ] : 'inherit'; ?>
                            <option value="inherit" <?php selected( $value, 'inherit' ); ?>><?php esc_html_e( 'Use general setting', 'image-color-analysis' ); ?></option>
                            <option value="ignore" <?php selected( $value, 'ignore' ); ?>><?php esc_html_e( 'Ignore', 'image-color-analysis' ); ?></option>
                            <option value="include" <?php selected( $value, 'include' ); ?>><?php esc_html_e( 'Include', 'image-color-analysis' ); ?></option>
                        </select>
                    </label></p>
                <?php endforeach; ?>
                <p><button type="button" class="button ica-action" data-operation="both"><?php esc_html_e( 'Re-extract and match', 'image-color-analysis' ); ?></button></p>
            <?php endif; ?>
            <p class="ica-result" aria-live="polite"></p>
        </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Validate image overrides and run the requested attachment operation.
   *
   * @return void Sends a JSON response and terminates the request.
   */
  public static function attachment_ajax() {
    check_ajax_referer( 'ica_admin', 'nonce' );
    $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
    if ( ! current_user_can( 'ica_analyze_images' ) || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) ) {
      wp_send_json_error( array( 'message' => __( 'You cannot edit this attachment.', 'image-color-analysis' ) ), 403 );
    }

    $operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
    if ( ! in_array( $operation, array( 'extract', 'match', 'both' ), true ) ) {
      wp_send_json_error( array( 'message' => __( 'Invalid operation.', 'image-color-analysis' ) ), 400 );
    }
    if ( 'match' !== $operation && ( isset( $_POST['black'] ) || isset( $_POST['white'] ) ) ) {
      $overrides = array();
      foreach ( array( 'black', 'white' ) as $color ) {
        $value = isset( $_POST[ $color ] ) ? sanitize_key( wp_unslash( $_POST[ $color ] ) ) : '';
        if ( ! in_array( $value, array( 'inherit', 'ignore', 'include' ), true ) ) {
          wp_send_json_error( array( 'message' => __( 'Invalid image colour settings.', 'image-color-analysis' ) ), 400 );
        }
        $overrides[ $color ] = $value;
      }
      if ( 'inherit' === $overrides['black'] && 'inherit' === $overrides['white'] ) {
        delete_post_meta( $id, ICA_Extractor::OVERRIDES );
      } else {
        update_post_meta( $id, ICA_Extractor::OVERRIDES, $overrides );
      }
    }
    $result = 'match' === $operation ? true : ICA_Extractor::extract( $id );
    if ( ! is_wp_error( $result ) && 'extract' !== $operation ) {
      $result = ICA_Matcher::match( $id );
    }
    if ( is_wp_error( $result ) ) {
      wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
    }
    wp_send_json_success( array( 'html' => self::attachment_html( $id ), 'message' => __( 'Image colours updated.', 'image-color-analysis' ) ) );
  }

  /**
   * Return current palette suggestions for an accessible attachment.
   *
   * @return void Sends a JSON response and terminates the request.
   */
  public static function suggestions_ajax() {
    check_ajax_referer( 'ica_admin', 'nonce' );
    $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
    if ( ! current_user_can( 'ica_view_colors' ) || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) ) {
      wp_send_json_error( array( 'message' => __( 'You cannot edit this attachment.', 'image-color-analysis' ) ), 403 );
    }
    if ( ! ICA_Extractor::is_current( $id, ICA_Extractor::get_colors( $id ) ) ) {
      wp_send_json_error( array( 'message' => __( 'Image analysis is outdated. Re-analyse the image first.', 'image-color-analysis' ) ), 400 );
    }
    $matches = ICA_Matcher::get_matches( $id );
    if ( ! ICA_Matcher::is_current( $matches ) ) {
      $matches = ICA_Matcher::match( $id );
    }
    if ( is_wp_error( $matches ) ) {
      wp_send_json_error( array( 'message' => $matches->get_error_message() ), 400 );
    }
    $palette = ICA_Palette::get_palette();
    if ( is_wp_error( $palette ) ) {
      wp_send_json_error( array( 'message' => $palette->get_error_message() ), 400 );
    }
    foreach ( $matches['matches'] as &$match ) {
      $match['name'] = ICA_Palette::name_for( $match['color'], $palette );
    }
    unset( $match );
    $matches['palette'] = $palette;
    wp_send_json_success( $matches );
  }

  public static function save_palette() {
    if ( ! current_user_can( 'ica_manage_palette' ) ) {
      wp_die( esc_html__( 'You cannot manage this setting.', 'image-color-analysis' ) );
    }
    check_admin_referer( 'ica_save_palette' );
    // normalise() validates the nested structure and sanitizes each name.
    $raw = isset( $_POST['palette'] ) ? wp_unslash( $_POST['palette'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $restore = isset( $_POST['restore'] );
    $palette = $restore ? ICA_Palette::defaults() : ICA_Palette::normalise( $raw );
    if ( is_wp_error( $palette ) ) {
      wp_safe_redirect( add_query_arg( 'ica_message', 'invalid', self::page_url( 'palette' ) ) );
      exit;
    }
    $old = get_option( 'ica_palette', ICA_Palette::defaults() );
    if ( $restore ) {
      delete_option( 'ica_palette' );
    } else {
      update_option( 'ica_palette', $palette, false );
    }
    if ( $old !== $palette ) {
      do_action( 'ica_palette_changed', $palette, $old );
    }
    wp_safe_redirect( add_query_arg( 'ica_message', 'saved', self::page_url( 'palette' ) ) );
    exit;
  }

  public static function batch_ajax() {
    check_ajax_referer( 'ica_admin', 'nonce' );
    if ( ! current_user_can( 'ica_manage_batches' ) ) {
      wp_send_json_error( array( 'message' => __( 'Permission denied.', 'image-color-analysis' ) ), 403 );
    }
    $command = isset( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';
    if ( 'status' === $command ) {
      wp_send_json_success( ICA_Batch::status() );
    }
    $type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
    $size = isset( $_POST['size'] ) ? absint( $_POST['size'] ) : 5;
    $selected = array();
    if ( 'start' === $command && isset( $_POST['selected'] ) ) {
      $selected = is_string( $_POST['selected'] ) ? json_decode( wp_unslash( $_POST['selected'] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by ICA_Batch::command().
    }
    $result = ICA_Batch::command( $command, $type, $size, $selected );
    if ( is_wp_error( $result ) ) {
      wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
    }
    wp_send_json_success( $result );
  }

  private static function page_url( $tab ) {
    $base = current_user_can( 'manage_options' ) ? 'options-general.php' : 'admin.php';
    return add_query_arg( array( 'page' => 'image-color-analysis', 'tab' => $tab ), admin_url( $base ) );
  }

  public static function save_settings() {
    if ( ! current_user_can( 'ica_manage_settings' ) ) {
      wp_die( esc_html__( 'You cannot manage this setting.', 'image-color-analysis' ) );
    }
    check_admin_referer( 'ica_save_settings' );
    $count = isset( $_POST['color_count'] ) && is_string( $_POST['color_count'] ) ? wp_unslash( $_POST['color_count'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated strictly below.
    if ( ! preg_match( '/^(?:[1-9]|10)$/', $count ) ) {
      wp_die( esc_html__( 'Choose a whole number of colours from 1 to 10.', 'image-color-analysis' ) );
    }
    update_option( ICA_Extractor::OPTIONS, array(
          'black' => isset( $_POST['ignore_black'] ) ? 'yes' : 'no',
          'white' => isset( $_POST['ignore_white'] ) ? 'yes' : 'no',
          'count' => (int) $count,
    ), false );
    update_option( 'ica_delete_on_uninstall', isset( $_POST['delete_on_uninstall'] ) ? 'yes' : 'no', false );
    wp_safe_redirect( add_query_arg( 'ica_message', 'saved', self::page_url( 'general' ) ) );
    exit;
  }

  /**
   * Update editable roles after validating the submitted permission matrix.
   *
   * @return void Redirects after saving or terminates on invalid input.
   */
  public static function save_permissions() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You cannot manage this setting.', 'image-color-analysis' ) );
    }
    check_admin_referer( 'ica_save_permissions' );
    if ( ! isset( $_POST['roles_present'] ) || ! is_array( $_POST['roles_present'] )
          || ( isset( $_POST['role_caps'] ) && ! is_array( $_POST['role_caps'] ) ) ) {
      wp_die( esc_html__( 'Invalid role permissions.', 'image-color-analysis' ) );
    }
    // Keys are matched against WordPress roles and capabilities; values must be exactly '1'.
    $present = wp_unslash( $_POST['roles_present'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $submitted = isset( $_POST['role_caps'] ) ? wp_unslash( $_POST['role_caps'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    foreach ( $submitted as $capabilities ) {
      if ( ! is_array( $capabilities ) ) {
        wp_die( esc_html__( 'Invalid role permissions.', 'image-color-analysis' ) );
      }
    }
    foreach ( get_editable_roles() as $name => $details ) {
      if ( 'administrator' === $name || ! empty( $details['capabilities']['manage_options'] ) || ! isset( $present[ $name ] ) || '1' !== $present[ $name ] ) {
        continue;
      }
      $role = get_role( $name );
      if ( ! $role ) {
        continue;
      }
      foreach ( array_keys( ICA_Permissions::capabilities() ) as $capability ) {
        if ( isset( $submitted[ $name ][ $capability ] ) && '1' === $submitted[ $name ][ $capability ] ) {
          $role->add_cap( $capability );
        } else {
          $role->remove_cap( $capability );
        }
      }
    }
    wp_safe_redirect( add_query_arg( 'ica_message', 'saved', self::page_url( 'permissions' ) ) );
    exit;
  }

  public static function page() {
    global $wpdb;
    if ( ! current_user_can( 'ica_access_settings' ) ) {
      return;
    }
    $tabs = array();
    if ( current_user_can( 'ica_manage_settings' ) ) {
      $tabs['general'] = __( 'General', 'image-color-analysis' );
    }
    if ( current_user_can( 'ica_manage_palette' ) ) {
      $tabs['palette'] = __( 'Palette', 'image-color-analysis' );
    }
    if ( current_user_can( 'ica_manage_batches' ) ) {
      $tabs['batch'] = __( 'Batch processing', 'image-color-analysis' );
    }
    if ( current_user_can( 'manage_options' ) ) {
      $tabs['permissions'] = __( 'Permissions', 'image-color-analysis' );
    }
    $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
    if ( ! isset( $tabs[ $tab ] ) ) {
      $tab = key( $tabs );
    }
    $message = isset( $_GET['ica_message'] ) ? sanitize_key( wp_unslash( $_GET['ica_message'] ) ) : '';
    ?>
        <div class="wrap"><h1><?php esc_html_e( 'Image Color Analysis', 'image-color-analysis' ); ?></h1>
    <?php if ( 'saved' === $message ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Settings saved.', 'image-color-analysis' ); ?></p></div><?php endif; ?>
    <?php if ( 'invalid' === $message ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'Palette was not saved. Each colour needs a name and a unique six-digit HEX value.', 'image-color-analysis' ); ?></p></div><?php endif; ?>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Image Color Analysis', 'image-color-analysis' ); ?>">
    <?php foreach ( $tabs as $name => $label ) : ?>
                <a class="nav-tab <?php echo $tab === $name ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::page_url( $name ) ); ?>" <?php echo $tab === $name ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
<?php require __DIR__ . '/admin/ica-settings-tabs.php'; ?>
        </div>
    <?php
  }
}
