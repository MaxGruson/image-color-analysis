<?php
if ( 'cli' !== PHP_SAPI ) {
  http_response_code( 403 );
  exit;
}
define( 'ABSPATH', __DIR__ );
$options = array();
$language = 'en';

function __( $message, $domain ) {
  global $language;
  return 'nl' === $language ? array( 'Pink' => 'Roze', 'Raspberry' => 'Framboos' )[ $message ] ?? $message : $message;
}

function get_option( $key, $default = false ) {
  global $options;
  return $options[ $key ] ?? $default;
}

function update_option( $key, $value, $autoload = null ) {
  global $options;
  $options[ $key ] = $value;
}

function delete_option( $key ) {
  global $options;
  unset( $options[ $key ] );
}

function wp_json_encode( $value ) {
  return json_encode( $value );
}

require dirname( __DIR__ ) . '/includes/class-ica-palette.php';

function check_palette( $condition, $message ) {
  if ( ! $condition ) {
    throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI exception, not HTML.
  }
}

$english = ICA_Palette::defaults();
$language = 'nl';
$dutch = ICA_Palette::defaults();
check_palette( 'Pink' === $english[0]['name'] && 'Roze' === $dutch[0]['name'], 'Built-in names must follow the active language.' );
check_palette( ICA_Palette::hash( $english ) === ICA_Palette::hash( $dutch ), 'Translation must not invalidate palette matches.' );

echo "Default palette translation tests passed.\n";
