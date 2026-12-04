<?php
defined( 'ABSPATH' ) || exit;

/**
 * Optional Carbon Fields adapter. Register fields on carbon_fields_register_fields.
 */
class ICA_Carbon_Fields {
  /** @var bool Whether an integration field was registered on this request. */
  private static $used = false;

  public static function init() {
    add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
  }

  /**
   * Create a Carbon Fields colour field linked to an existing image field or ID.
   *
   * @param string                               $name Carbon Fields field name.
   * @param string                               $label Field label.
   * @param \Carbon_Fields\Field\Image_Field|int $source Image field or fixed attachment ID.
   * @return \Carbon_Fields\Field\Color_Field|WP_Error Field or configuration error.
   */
  public static function color_field( $name, $label, $source ) {
    if ( $source instanceof \Carbon_Fields\Field\Image_Field && 'id' === $source->value_type ) {
      $token = 'ica-source-' . substr( hash( 'sha256', $source->get_base_name() . ':' . $name ), 0, 16 );
      $source->set_classes( array_merge( $source->get_classes(), array( $token ) ) );
    } elseif ( is_numeric( $source ) && (int) $source > 0 ) {
      $token = 'ica-attachment-' . (int) $source;
    } else {
      return new WP_Error( 'ica_invalid_source', __( 'Choose an image field storing an attachment ID, or provide an attachment ID.', 'image-color-analysis' ) );
    }
    $palette = ICA_Palette::get_palette();
    if ( is_wp_error( $palette ) ) {
      return $palette;
    }
    $field = \Carbon_Fields\Field::make( 'color', $name, $label );
    if ( ! $field ) {
      return new WP_Error( 'ica_invalid_field', __( 'The colour field could not be created.', 'image-color-analysis' ) );
    }
    $field->set_classes( array( 'ica-color-field', $token ) );
    $field->set_palette( array_column( $palette, 'hex' ) );
    self::$used = true;
    return $field;
  }

  public static function enqueue() {
    if ( ! self::$used ) {
      return;
    }
    $palette = ICA_Palette::get_palette();
    wp_enqueue_style( 'ica-admin', plugins_url( 'assets/css/admin.css', ICA_FILE ), array(), ICA_VERSION );
    wp_enqueue_script( 'ica-carbon-fields', plugins_url( 'assets/js/carbon-fields.js', ICA_FILE ), array( 'wp-element', 'wp-hooks' ), ICA_VERSION, true );
    wp_localize_script( 'ica-carbon-fields', 'icaCarbon', array(
          'ajax' => admin_url( 'admin-ajax.php' ),
          'nonce' => wp_create_nonce( 'ica_admin' ),
          'palette' => is_wp_error( $palette ) ? array() : $palette,
          'paletteError' => is_wp_error( $palette ) ? $palette->get_error_message() : '',
          'selectImage' => __( 'Select an image to see suggestions.', 'image-color-analysis' ),
          'suggestions' => __( 'Suggested colours', 'image-color-analysis' ),
          'paletteLabel' => __( 'Choose from the palette', 'image-color-analysis' ),
          'refresh' => __( 'Refresh suggestions', 'image-color-analysis' ),
          'selected' => __( 'Selected colour', 'image-color-analysis' ),
          'none' => __( 'No colour selected', 'image-color-analysis' ),
          'unknown' => __( 'Unknown colour', 'image-color-analysis' ),
          'clear' => __( 'Clear selection', 'image-color-analysis' ),
          'empty' => __( 'No suggestions are available for this image.', 'image-color-analysis' ),
          'error' => __( 'Could not load colour suggestions.', 'image-color-analysis' ),
    ) );
  }
}
