<?php
/**
 * Example only: add this code to your own plugin or theme.
 * The existing image field and the colour field must be in the same container
 * or the same complex-field group.
 *
 * @package ImageColorAnalysis
 */

use Carbon_Fields\Container;
use Carbon_Fields\Field;

add_action( 'carbon_fields_register_fields', static function () {
    $image = Field::make( 'image', 'example_image', __( 'Image', 'image-color-analysis' ) );
    $fields = array( $image );

  if ( class_exists( 'ICA_Carbon_Fields' ) ) {
    $color = ICA_Carbon_Fields::color_field( 'example_color', __( 'Colour', 'image-color-analysis' ), $image );
    if ( ! is_wp_error( $color ) ) {
        $fields[] = $color;
    }
  }

    Container::make( 'post_meta', __( 'Example', 'image-color-analysis' ) )
        ->where( 'post_type', '=', 'post' )
        ->add_fields( $fields );
} );
