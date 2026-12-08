<?php
defined( 'ABSPATH' ) || exit;

use Carbon_Fields\Carbon_Fields;
use Carbon_Fields\Exception\Incorrect_Syntax_Exception;
use Carbon_Fields\Field\Field;
use Carbon_Fields\Field\Image_Field;

/**
 * Carbon Fields "ica_color" field: pick a palette colour matched to a linked image.
 *
 * The saved value is a HEX string such as "#FF9103", or an empty string.
 */
class ICA_Color_Field extends Field {
  /**
   * Base name of a sibling image field storing an attachment ID.
   *
   * @var string
   */
  protected $image_field = '';

  /**
   * Fixed attachment ID used when no image field is linked.
   *
   * @var int
   */
  protected $attachment_id = 0;

  /**
   * Whether editors may override the suggestions with a custom colour.
   *
   * @var bool
   */
  protected $custom_colors = false;

  /**
   * Register the field type with Carbon Fields.
   *
   * @return void
   */
  public static function register() {
    Carbon_Fields::extend(
      self::class,
      static function ( $container ) {
        $args = $container['arguments'];
        return new self( $args['type'], $args['name'], $args['label'] );
      }
    );
  }

  /**
   * Link an image field in the same container or complex-field group.
   *
   * @param Image_Field|string $field Image field or its name.
   * @return $this
   */
  public function set_image_field( $field ) {
    if ( $field instanceof Image_Field ) {
      if ( 'id' !== $field->value_type ) {
        Incorrect_Syntax_Exception::raise( __( 'The linked image field must store an attachment ID.', 'image-color-analysis' ) );
        return $this;
      }
      $field = $field->get_base_name();
    }
    $this->image_field = is_string( $field ) ? sanitize_key( $field ) : '';
    return $this;
  }

  /**
   * @return string
   */
  public function get_image_field() {
    return $this->image_field;
  }

  /**
   * Use a fixed attachment instead of a linked image field.
   *
   * @param int $attachment_id Attachment ID.
   * @return $this
   */
  public function set_attachment_id( $attachment_id ) {
    $this->attachment_id = absint( $attachment_id );
    return $this;
  }

  /**
   * @return int
   */
  public function get_attachment_id() {
    return $this->attachment_id;
  }

  /**
   * Allow editors to switch to a custom colour picker.
   *
   * @param bool $enabled Whether custom colours are allowed.
   * @return $this
   */
  public function set_custom_colors( $enabled = true ) {
    $this->custom_colors = (bool) $enabled;
    return $this;
  }

  /**
   * @return bool
   */
  public function get_custom_colors() {
    return $this->custom_colors;
  }

  /**
   * @param array $input Submitted values.
   * @return $this
   */
  public function set_value_from_input( $input ) {
    parent::set_value_from_input( $input );
    $this->set_value( self::sanitize_hex( $this->get_value() ) );
    return $this;
  }

  /**
   * Normalise a colour to an uppercase six-digit HEX string.
   *
   * @param mixed $value Raw value.
   * @return string HEX colour or an empty string.
   */
  public static function sanitize_hex( $value ) {
    return is_string( $value ) && preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? strtoupper( $value ) : '';
  }

  /**
   * @param bool $load Whether to load the value from the datastore.
   * @return array
   */
  public function to_json( $load ) {
    return array_merge(
      parent::to_json( $load ),
      array(
        'value' => self::sanitize_hex( $this->get_value() ),
        'imageField' => $this->get_image_field(),
        'attachmentId' => $this->get_attachment_id(),
        'customColors' => $this->get_custom_colors(),
      )
    );
  }

  /**
   * @return void
   */
  public static function admin_enqueue_scripts() {
    $palette = ICA_Palette::get_palette();
    wp_enqueue_style( 'ica-admin', plugins_url( 'assets/css/admin.css', ICA_FILE ), array(), ICA_VERSION );
    wp_enqueue_script( 'ica-carbon-fields', plugins_url( 'assets/js/carbon-fields.js', ICA_FILE ), array( 'carbon-fields-core' ), ICA_VERSION, true );
    wp_localize_script(
      'ica-carbon-fields',
      'icaCarbon',
      array(
        'ajax' => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'ica_admin' ),
        'palette' => is_wp_error( $palette ) ? array() : $palette,
        'paletteError' => is_wp_error( $palette ) ? $palette->get_error_message() : '',
        'noSource' => __( 'No image is linked to this field.', 'image-color-analysis' ),
        'selectImage' => __( 'Select an image to see suggestions.', 'image-color-analysis' ),
        'loading' => __( 'Loading colour suggestions…', 'image-color-analysis' ),
        'suggestions' => __( 'Suggested colours', 'image-color-analysis' ),
        'paletteLabel' => __( 'Colour palette', 'image-color-analysis' ),
        'refresh' => __( 'Refresh suggestions', 'image-color-analysis' ),
        'selected' => __( 'Selected colour', 'image-color-analysis' ),
        'none' => __( 'No colour selected', 'image-color-analysis' ),
        'custom' => __( 'Custom colour', 'image-color-analysis' ),
        'customHex' => __( 'HEX value', 'image-color-analysis' ),
        'clear' => __( 'Clear selection', 'image-color-analysis' ),
        'empty' => __( 'No suggestions are available for this image.', 'image-color-analysis' ),
        'error' => __( 'Could not load colour suggestions.', 'image-color-analysis' ),
      )
    );
  }
}
