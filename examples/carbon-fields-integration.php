<?php
/**
 * Example only: add this code to your own plugin or theme.
 * The image field and the colour field must be in the same container
 * or the same complex-field group.
 *
 * @package ImageColorAnalysis
 */

use Carbon_Fields\Container;
use Carbon_Fields\Field;

add_action(
  'carbon_fields_register_fields',
  static function () {
    $fields = array(
      Field::make( 'image', 'example_image', __( 'Image', 'image-color-analysis' ) ),
    );

    if ( class_exists( 'ICA_Color_Field' ) ) {
      /** @var ICA_Color_Field $color */
      $color = Field::make( 'ica_color', 'example_color', __( 'Colour', 'image-color-analysis' ) );
      $fields[] = $color
        ->set_image_field( 'example_image' )
        ->set_custom_colors( true )
        ->set_help_text( __( 'Pick one of the colours matched to the image.', 'image-color-analysis' ) );
    }

    Container::make( 'post_meta', __( 'Example', 'image-color-analysis' ) )
      ->where( 'post_type', '=', 'post' )
      ->add_fields( $fields );
  }
);
