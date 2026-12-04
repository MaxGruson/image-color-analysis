=== Image Color Analysis ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.3.4
License: GPL-2.0-or-later

== Authors ==

Max Gruson & Copilot

== Installation ==

Place the image-color-analysis directory in wp-content/plugins and activate it,
or upload an archive containing that directory through Plugins > Add Plugin.
Imagick or GD is required for analysis. No other WordPress plugin is required.

== Configuration ==

In Settings > Image Color Analysis, the General, Palette, Batch processing and
Permissions tabs separate the plugin settings. Roles granted access to a tab
without WordPress settings access see Image Color Analysis in the main menu.
Existing JPEG, PNG and WebP attachments can be analysed or re-matched in batches.
Each palette row has a HEX input and an optional native colour picker.
Adding a colour, or changing the HEX value of an existing colour, suggests a
colour name in the current WordPress language, using the closest of a range of
named shades such as lavender, terracotta and emerald. The name can then be edited
manually. Changing the suggestions
does not change saved palette names. Built-in palette names are translated for the active language;
saved custom palette names are user data and are not translated.
The interface includes UK and US English, Dutch, German, French and Spanish.
Batches start immediately using background loopback requests and continue when
the settings page is closed. The server must allow loopback requests to its
WordPress admin URL. Pausing, resuming, cancelling and retrying failed work are
available on the settings page. A stopped worker can be resumed from that page.
If a request terminates without reporting an error, the page marks the batch
as stopped after ten minutes without progress so it can be resumed.

The attachment details offer a button to re-extract and re-match the image.
Users with batch-management permission can regenerate selected images from the
Media Library (using Bulk actions in list view or the grid-view button), or all
supported images when nothing is selected. This forces fresh extraction and
matching. Select only JPEG, PNG or WebP images; a selection containing unsupported
or unavailable items is rejected without starting a batch. Batch progress and
controls are available on the settings page.
The general colour-count setting controls both extraction and matching, from
1 to 10 (default 3). Images or palettes with too few distinct colours can
produce fewer results. Changing the count requires re-analysis.
Ignore black and Ignore white default to on. Each image can inherit or override
either setting; its choices are saved when the re-extract button is pressed.
Changing an effective setting makes old results outdated until the image is
re-analysed. Batch analysis reprocesses images whose settings have changed.
Re-matching alone cannot update outdated extraction results.
The results table pairs extracted HEX colours with their distinct palette
matches; extracted colours without an available match have an empty match cell.
Palette colour values or matching-algorithm changes invalidate matches without modifying
extracted data. Use Re-extract and match on an attachment, or the batch
re-match action, to update older results.
On uninstall, data is retained unless the administrator explicitly selects the
delete-on-uninstall option before uninstalling.

== Permissions ==

Administrators can grant each editable WordPress role separate permissions to
view analysis and suggestions, analyse images and change image overrides,
manage the palette, manage general settings (including the colour count), and
manage batches. Managing role permissions remains restricted to users with manage_options. Those users always
have all plugin permissions. Analysis permission also allows viewing attachment
analysis; suggestions require the separate view permission. Both actions still
require WordPress permission to edit the relevant attachment. Automatic analysis
on upload and background batches do not depend on the uploader's plugin role.
On first installation or upgrade, roles with upload_files receive view and analyse
permissions; administrators receive all permissions.

== Developer API ==

ICA_Extractor::extract( $attachment_id, $force = true ) returns extraction data
or WP_Error. Setting $force to false uses cached results when the original file
hash, effective image settings and algorithm version match.

ICA_Extractor::get_colors( $attachment_id ) and
ICA_Matcher::get_matches( $attachment_id ) return stored meta, or an empty string
when no data is stored. ICA_Matcher::match( $attachment_id ) returns match data
or WP_Error without re-extracting. ICA_Matcher::is_current( $matches ) checks the
palette hash and configured colour count. ICA_Palette::get_palette() returns the active palette or WP_Error.
The ica_palette filter receives an array of name/hex pairs and must return the
same structure with unique six-digit HEX colours.

The ica_extraction_completed, ica_matching_completed,
ica_extraction_failed, ica_matching_failed and ica_attachment_colors_updated
actions receive an attachment ID and data or WP_Error. The ica_palette_changed
action receives the new and previous saved palettes. Selected colours are not
stored by this plugin; integrations can store a chosen HEX value in their own
post fields.

== Optional Carbon Fields integration ==

No Carbon Fields code is loaded when it is not installed. When it is available,
call ICA_Carbon_Fields::color_field( $name, $label, $source ) inside
carbon_fields_register_fields at priority 10 or later. $source is an existing
Carbon Fields image field that stores an attachment ID, or a fixed attachment
ID. The method returns a Carbon Fields color field or WP_Error; check the
result before adding it to a container. See examples/carbon-fields-integration.php.

Put a linked image and colour field in the same container, or in the same
complex-field group. The adapter does not create an image field. Suggestions are
independent of the saved colour; selecting a suggestion or palette colour updates
the Carbon Fields colour field and the post is saved normally by Carbon Fields.
Refresh suggestions after changing the palette to load the latest palette and
re-match the selected image without re-extraction. Users need permission to edit
the attachment. Carbon Fields is optional and is not included in this plugin.

== Analysis ==

The original is decoded with the WordPress image editor, reduced to at most
150 pixels per dimension, and analysed with GD or Imagick. Transparent pixels
are excluded. When enabled, Ignore black excludes pixels whose red, green and
blue channels are all at most 20; Ignore white excludes pixels whose channels
are all at least 235. Other grey pixels are included. Ratios are
relative to all remaining eligible pixels; no eligible pixels yields an empty
colour list. Deterministic weighted K-means in OKLab generates up to the configured number of
clusters. Results are ordered by a combination of cluster size and chroma.
Matching assigns each extracted colour to its nearest palette colour using
Euclidean OKLab distance. It combines the proportions assigned to each palette
colour and ranks the distinct closest matches by combined coverage. When several
extracted colours share a closest match, remaining sources are assigned the
nearest unused palette colours where available. Fewer matches are returned if
there are fewer distinct extracted colours or palette colours than requested.

GD must decode the source image before resizing; large images are rejected when
the estimated memory use is unsafe. WordPress or its image editor may also
reject formats unsupported by the server.

== Known limitations ==

The Imagick-only and no-image-extension configurations, along with the full
requested test matrix, have not been verified on a running site.
