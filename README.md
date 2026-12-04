# Image Color Analysis

A WordPress plugin that extracts prominent image colours and matches them to a
configurable palette.

## Features

- Analyse JPEG, PNG and WebP images and extract and match up to 10 colours.
- Configure the palette, suggested colour names, and whether to ignore black
  and white, with per-image overrides.
- Regenerate selected images or the whole library in background batches.
- Manage access by WordPress role and optionally integrate with Carbon Fields.
- Use the interface in Dutch, German, French, Spanish, UK English or US English.

## Requirements

- WordPress 6.2 or later.
- PHP 7.4 or later with Imagick or GD.
- Working loopback requests for background batches.

## Installation

Download the plugin ZIP from the [latest release](https://github.com/MaxGruson/image-color-analysis/releases/latest),
then upload it under **Plugins > Add Plugin** and activate it. Alternatively,
place the `image-color-analysis` directory in `wp-content/plugins` and activate
the plugin.

Configure the plugin under **Settings > Image Color Analysis**. Batch managers
can also regenerate colours from the Media Library: the action uses selected
images, or all supported images when none are selected.

## Documentation

See [readme.txt](readme.txt) for configuration, permissions, the developer API,
analysis details and known limitations. For Carbon Fields, see the
[integration example](examples/carbon-fields-integration.php).

## Authors and license

Max Gruson & Copilot. Licensed under GPL-2.0-or-later.
