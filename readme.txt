=== Image Color Analysis ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPL-2.0-or-later

Extract prominent image colours and match them to a configurable palette.

== Description ==

Image Color Analysis identifies prominent colours in JPEG, PNG and WebP
images and matches them to your palette. View the results in the Media Library,
adjust settings for individual images, and process existing images in batches.

The interface is available in Dutch, German, French, Spanish, UK English and
US English. The plugin works without Carbon Fields, but can integrate with it.

== Installation ==

Upload the plugin ZIP through Plugins > Add Plugin and activate it, or place
the image-color-analysis directory in wp-content/plugins and activate it.
Imagick or GD is required for analysis.

== Settings ==

Open Settings > Image Color Analysis to configure general settings, the palette,
batch processing and permissions. Roles granted access without WordPress
settings access see Image Color Analysis in the main menu.

Choose a number of colours from 1 to 10 (default 3). The same limit applies to
extraction and matching. An image or palette with too few distinct colours may
produce fewer results. Changing the number requires re-analysis.

Ignore black and Ignore white are enabled by default to help other colours
stand out. Each image can inherit or override either setting; save its choices
with Re-extract and match. Changing an effective setting makes old results
outdated until the image is re-analysed.

Palette colours can be entered as HEX values or chosen with a colour picker.
Adding a colour or changing its HEX value suggests an editable name in the
current WordPress language. Custom palette names are not translated.

== Processing images ==

An image's attachment details include a Re-extract and match button. Users
allowed to manage batches can also regenerate selected images from the Media
Library using Bulk actions in list view or the grid-view button. If nothing is
selected, all supported images are processed. Select only existing JPEG, PNG
or WebP images; a selection containing unsupported or unavailable items is
rejected without starting a batch.

Batches start immediately and continue in the background when the page is
closed. Progress, pause, resume, cancel and retry controls are on the Batch
processing settings tab. Background processing requires the server to allow
loopback requests to its WordPress admin URL. If a worker stops without
reporting an error, the batch becomes resumable after ten minutes.

Re-matching alone uses existing analysis and cannot update outdated extraction
results. Re-analyse images after changing extraction settings; re-match them
after changing the palette.

== Permissions ==

Administrators can grant roles separate permissions to view results, analyse
images, manage the palette, manage general settings and manage batches.
Managing permissions is restricted to WordPress administrators with settings
access. Viewing or analysing an individual attachment also requires permission
to edit it. Administrators have all plugin permissions.

== Choosing a colour with Carbon Fields ==

When a theme or plugin adds an Image Color Analysis colour field with Carbon
Fields, editors choose a colour next to the linked image field. The field shows
the selected colour, with a Clear selection link, followed by up to three
options. Only one option is open at a time:

* Suggested colours: palette colours matched to the selected image, shown as
  swatches with their names.
* Colour palette: every colour in the active palette.
* Custom colour: a colour picker and HEX input, if the developer enabled it.

When the edit screen opens, the option containing the saved colour is shown.
Switching options does not change the saved colour; picking a colour or
clearing the selection does. After changing the palette, use Refresh
suggestions to re-match the selected image. Suggestions are only shown to users
who can edit the selected image.

== Frequently Asked Questions ==

= Will uninstalling delete my data? =

Data is retained unless an administrator selects the delete-on-uninstall option
before uninstalling.

= Where can developers find integration documentation? =

See the GitHub repository at https://github.com/MaxGruson/image-color-analysis
for the developer API and Carbon Fields example.

== Authors ==

Max Gruson & Copilot

== Changelog ==

= 1.4.0 =

* New Carbon Fields colour field with suggested colours, the colour palette and an
  optional custom colour.

= 1.3.4 =

* Initial public release.
