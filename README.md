# Image Color Analysis

A WordPress plugin that extracts prominent image colours and matches them to a
configurable palette. For installation, settings and everyday use, see the
[WordPress readme](readme.txt).

## Requirements

- WordPress 6.2 or later.
- PHP 7.4 or later with Imagick or GD.
- Working loopback requests for background batches.
- Node.js and PHP on the command line to run the included tests.

Install the [latest release ZIP](https://github.com/MaxGruson/image-color-analysis/releases/latest)
through WordPress, or place this directory in `wp-content/plugins` and activate
the plugin.

## Developer API

The API operates on WordPress attachment IDs. Extraction and matching return
an array on success or `WP_Error` on failure:

```php
$colors = ICA_Extractor::extract( $attachment_id, false );
if ( is_wp_error( $colors ) ) {
    return $colors;
}

$matches = ICA_Matcher::match( $attachment_id );
if ( is_wp_error( $matches ) ) {
    return $matches;
}
```

`ICA_Extractor::extract()` forces extraction by default. Passing `false` reuses
cached extraction only if the file hash, effective settings and algorithm
version still match. A fresh extraction invalidates previous matches.
`ICA_Matcher::match()` requires a current extraction and does not re-extract.

- `ICA_Extractor::get_colors( $id )` and `ICA_Matcher::get_matches( $id )`
  return stored metadata, or an empty string when absent.
- `ICA_Extractor::is_current( $id, $colors )` checks extraction version and
  effective settings, but does not hash the file.
- `ICA_Matcher::is_current( $matches )` checks the matching version, algorithm,
  palette and colour count; it does not check extraction freshness.
- `ICA_Palette::get_palette()` returns the active palette or `WP_Error`.

The `ica_palette` filter receives an array of name/hex pairs and must return
the same structure with unique six-digit HEX colours. The
`ica_extraction_completed`, `ica_matching_completed`,
`ica_extraction_failed`, `ica_matching_failed` and
`ica_attachment_colors_updated` actions receive an attachment ID and data or
`WP_Error`. The `ica_palette_changed` action receives the new and previous
saved palettes. The core plugin does not store a selected colour; integrations
can save a chosen HEX value in their own fields, as the Carbon Fields field does.

## Carbon Fields

Carbon Fields is optional and is not included with the plugin. When it is
available, the plugin registers an `ica_color` field type. Create it on
`carbon_fields_register_fields` at priority 10 or later:

```php
Field::make( 'ica_color', 'hero_color', __( 'Colour' ) )
    ->set_image_field( 'hero_image' )
    ->set_custom_colors( true )
    ->set_help_text( __( 'Pick a colour that matches the image.' ) );
```

- `set_image_field( $field )` links an image field, by name or as the field
  object, that stores an attachment ID. Passing an image field that stores a URL
  raises a Carbon Fields syntax error.
- `set_attachment_id( $id )` links a fixed attachment instead.
- `set_custom_colors( true )` adds a custom-colour option with a colour picker
  and HEX input. It is off by default.
- Standard Carbon Fields methods such as `set_help_text()`, `set_width()`,
  `set_required()`, `set_default_value()` and `set_conditional_logic()` work as
  usual.

The field type is registered on `carbon_fields_register_fields` at priority 1.
Put linked image and colour fields in the same container or complex-field
group. The value is stored as an uppercase HEX string such as `#FF9103`, or an
empty string, and is read with the usual `carbon_get_*()` functions. Suggestions
are loaded over AJAX and require permission to edit the attachment. The editor
interface is described in the [WordPress readme](readme.txt). See the
[integration example](examples/carbon-fields-integration.php).

## Analysis and matching

The original image is decoded with the WordPress image editor and reduced to
at most 150 pixels per dimension. Transparent pixels are excluded. When
enabled, black excludes pixels whose RGB channels are all at most 20; white
excludes pixels whose channels are all at least 235. Ratios are relative to
the remaining eligible pixels.

Deterministic weighted K-means in OKLab produces up to the configured number of
clusters. Matching uses OKLab distance and combined coverage; where extracted
colours share a nearest palette colour, remaining sources may be assigned the
nearest unused palette colours. Fewer results are possible when an image or
palette lacks enough distinct colours.

GD must decode the source image before resizing, so large images are rejected
when estimated memory use is unsafe. Imagick-only and no-image-extension
configurations have not been verified on a running site.

## Tests

From the repository root, run:

```sh
php tests/test-batch.php
php tests/test-matcher.php
php tests/test-palette.php
node tests/test-color-names.js
node tests/test-batch-selection.js
```

These are isolated CLI tests and do not replace testing against a running
WordPress installation.

PHP files follow the WordPress coding standards with two-space indentation.
Run `phpcs` from the repository root; it picks up the included `phpcs.xml`.

## Authors and license

Max Gruson & Copilot. Licensed under GPL-2.0-or-later.
