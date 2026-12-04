<?php
/**
 * Settings tab markup, rendered by ICA_Admin::page().
 *
 * The controller supplies the authorised $tab and WordPress's $wpdb.
 *
 * @package ImageColorAnalysis
 */

defined( 'ABSPATH' ) || exit;
?>
    <?php if ( 'general' === $tab ) : ?>
      <?php $options = get_option( ICA_Extractor::OPTIONS, array() ); ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="ica_save_settings"><?php wp_nonce_field( 'ica_save_settings' ); ?>
            <h2><?php esc_html_e( 'General', 'image-color-analysis' ); ?></h2>
            <div class="ica-setting">
                <label><?php esc_html_e( 'Number of colours (1-10)', 'image-color-analysis' ); ?> <input class="ica-batch-size" type="number" name="color_count" min="1" max="10" step="1" required value="<?php echo esc_attr( is_array( $options ) && isset( $options['count'] ) && is_scalar( $options['count'] ) ? $options['count'] : ICA_Extractor::DEFAULT_COUNT ); ?>"></label>
                <details class="ica-short-help">
                    <summary class="ica-help-button" aria-label="<?php echo esc_attr( sprintf( __( '%s: More info', 'image-color-analysis' ), __( 'Number of colours (1-10)', 'image-color-analysis' ) ) ); ?>">?</summary>
                    <p class="description"><?php esc_html_e( 'Extract and match up to this many colours per image. Fewer may be found if the image or palette has too few distinct colours. Changing this requires re-analysis.', 'image-color-analysis' ); ?></p>
                </details>
            </div>
      <?php
      $exclusions = array(
        'black' => array( __( 'Ignore black', 'image-color-analysis' ), __( 'Ignore black and near-black areas so they do not dominate the results and other colours can stand out. Turn this off to include them.', 'image-color-analysis' ) ),
        'white' => array( __( 'Ignore white', 'image-color-analysis' ), __( 'Ignore white and near-white areas, such as a white background, so other colours can stand out. Turn this off to include them.', 'image-color-analysis' ) ),
      );
      foreach ( $exclusions as $color => $exclusion ) :
        ?>
                <div class="ica-setting">
                    <label><input type="checkbox" name="ignore_<?php echo esc_attr( $color ); ?>" value="1" <?php checked( ! isset( $options[ $color ] ) || 'yes' === $options[ $color ] ); ?>> <?php echo esc_html( $exclusion[0] ); ?></label>
                    <details class="ica-short-help">
                        <summary class="ica-help-button" aria-label="<?php echo esc_attr( sprintf( __( '%s: More info', 'image-color-analysis' ), $exclusion[0] ) ); ?>">?</summary>
                        <p class="description"><?php echo esc_html( $exclusion[1] ); ?></p>
                    </details>
                </div>
            <?php endforeach; ?>
            <details class="ica-long-help">
                <summary class="button button-small"><?php esc_html_e( 'More info', 'image-color-analysis' ); ?></summary>
                <div class="ica-settings-help">
                    <p><?php esc_html_e( 'Other greys are included. Transparent pixels are always excluded.', 'image-color-analysis' ); ?></p>
                    <p><?php esc_html_e( 'Each image can override these defaults. Save its choices by re-analysing it; changed settings require a new analysis.', 'image-color-analysis' ); ?></p>
                </div>
            </details>
            <div class="ica-setting">
                <label><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( get_option( 'ica_delete_on_uninstall' ), 'yes' ); ?>> <?php esc_html_e( 'Delete plugin settings and attachment data on uninstall', 'image-color-analysis' ); ?></label>
                <details class="ica-short-help">
                    <summary class="ica-help-button" aria-label="<?php echo esc_attr( sprintf( __( '%s: More info', 'image-color-analysis' ), __( 'Delete plugin settings and attachment data on uninstall', 'image-color-analysis' ) ) ); ?>">?</summary>
                    <p class="description"><?php esc_html_e( 'Uninstalling deletes plugin settings, permissions and analysis data when enabled. Deactivating alone does not delete them.', 'image-color-analysis' ); ?></p>
                </details>
            </div>
      <?php submit_button(); ?>
        </form>
        <?php elseif ( 'palette' === $tab ) : ?>
          <?php $palette = get_option( 'ica_palette', ICA_Palette::defaults() ); ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="ica_save_palette"><?php wp_nonce_field( 'ica_save_palette' ); ?>
        <h2><?php esc_html_e( 'Palette', 'image-color-analysis' ); ?></h2>
        <details class="ica-long-help">
            <summary class="button button-small"><?php esc_html_e( 'More info', 'image-color-analysis' ); ?></summary>
            <div class="ica-settings-help">
                <p><?php esc_html_e( 'Extracted colours are matched to this palette. Each colour needs a unique six-digit HEX code and a name.', 'image-color-analysis' ); ?></p>
                <p><?php esc_html_e( 'Changing a HEX code or picker suggests a new name, which you can edit. Save changes to apply them; restoring defaults replaces the saved palette immediately.', 'image-color-analysis' ); ?></p>
            </div>
        </details>
        <table class="widefat ica-palette-table"><thead><tr>
            <th scope="col"><?php esc_html_e( 'Recognisable name', 'image-color-analysis' ); ?></th>
            <th scope="col"><?php esc_html_e( 'Colour HEX code', 'image-color-analysis' ); ?></th>
            <th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'image-color-analysis' ); ?></span></th>
        </tr></thead><tbody id="ica-palette">
          <?php foreach ( $palette as $index => $entry ) : ?>
                <tr class="ica-palette-row"><td><input class="ica-name" required aria-label="<?php esc_attr_e( 'Colour name', 'image-color-analysis' ); ?>" name="palette[<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $entry['name'] ); ?>"></td>
                <td><input class="ica-hex" required aria-label="<?php esc_attr_e( 'HEX colour', 'image-color-analysis' ); ?>" name="palette[<?php echo esc_attr( $index ); ?>][hex]" value="<?php echo esc_attr( $entry['hex'] ); ?>" pattern="#[0-9a-fA-F]{6}">
                <input class="ica-picker" type="color" aria-label="<?php esc_attr_e( 'Choose a colour', 'image-color-analysis' ); ?>" value="<?php echo esc_attr( $entry['hex'] ); ?>"></td>
                <td><button type="button" class="button ica-remove"><?php esc_html_e( 'Remove', 'image-color-analysis' ); ?></button></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <p><button type="button" class="button" id="ica-add"><?php esc_html_e( 'Add colour', 'image-color-analysis' ); ?></button>
        <button type="submit" class="button" name="restore" value="1" formnovalidate><?php esc_html_e( 'Restore defaults', 'image-color-analysis' ); ?></button></p>
          <?php submit_button(); ?></form>
        <?php elseif ( 'batch' === $tab ) : ?>
          <?php
          $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ('image/jpeg','image/png','image/webp')" );
          $analysed = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id AND m.meta_key = '_ica_extracted_colors' WHERE p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type IN ('image/jpeg','image/png','image/webp')" );
          ?>
        <h2><?php esc_html_e( 'Batch processing', 'image-color-analysis' ); ?></h2>
        <details class="ica-long-help">
        <summary class="button button-small"><?php esc_html_e( 'More info', 'image-color-analysis' ); ?></summary>
        <div class="ica-settings-help">
            <p><?php esc_html_e( 'A batch processes existing JPEG, PNG and WebP attachments in the background. New uploads after the batch starts are not included.', 'image-color-analysis' ); ?></p>
            <ul>
                <li><?php esc_html_e( 'Analyse existing images extracts colours when needed and updates matches; current extractions are reused. Use this after changing extraction settings.', 'image-color-analysis' ); ?></li>
                <li><?php esc_html_e( 'Re-match images updates palette matches without extracting colours again. Images with missing or outdated analysis fail and must be analysed first.', 'image-color-analysis' ); ?></li>
            </ul>
            <p><?php esc_html_e( 'Processing starts immediately in the background. You can close this page, then return to check progress. You can pause, resume or cancel; completed work is kept. Failed images can be retried after the batch finishes.', 'image-color-analysis' ); ?></p>
        </div>
        </details>
        <p><?php echo esc_html( sprintf( __( 'Analysed: %1$d. Awaiting analysis: %2$d.', 'image-color-analysis' ), $analysed, max( 0, $total - $analysed ) ) ); ?></p>
        <p><label><?php esc_html_e( 'Operation', 'image-color-analysis' ); ?>
            <select id="ica-batch-type">
                <option value="extract"><?php esc_html_e( 'Analyse existing images', 'image-color-analysis' ); ?></option>
                <option value="match"><?php esc_html_e( 'Re-match images', 'image-color-analysis' ); ?></option>
            </select>
        </label>
        <button type="button" class="button button-primary ica-batch" data-command="start" hidden><?php esc_html_e( 'Start', 'image-color-analysis' ); ?></button></p>
        <details><summary><?php esc_html_e( 'Batch size', 'image-color-analysis' ); ?></summary>
            <div class="ica-setting">
                <label><?php esc_html_e( 'Batch size', 'image-color-analysis' ); ?> <input id="ica-size" class="ica-batch-size" type="number" min="1" max="20" value="5"></label>
                <details class="ica-short-help">
                    <summary class="ica-help-button" aria-label="<?php echo esc_attr( sprintf( __( '%s: More info', 'image-color-analysis' ), __( 'Batch size', 'image-color-analysis' ) ) ); ?>">?</summary>
                    <p class="description"><?php esc_html_e( 'Maximum images processed per background request. A smaller size reduces work per request but may take longer overall.', 'image-color-analysis' ); ?></p>
                </details>
            </div>
        </details>
        <p>
          <?php foreach ( array( 'pause' => __( 'Pause', 'image-color-analysis' ), 'resume' => __( 'Resume', 'image-color-analysis' ), 'retry' => __( 'Retry failed', 'image-color-analysis' ), 'cancel' => __( 'Cancel', 'image-color-analysis' ) ) as $action => $label ) : ?>
            <button type="button" class="button ica-batch" data-command="<?php echo esc_attr( $action ); ?>" hidden><?php echo esc_html( $label ); ?></button>
        <?php endforeach; ?></p>
        <p id="ica-batch-status" aria-live="polite"></p>
        <?php elseif ( 'permissions' === $tab ) : ?>
        <h2><?php esc_html_e( 'Permissions', 'image-color-analysis' ); ?></h2>
        <details class="ica-long-help">
        <summary class="button button-small"><?php esc_html_e( 'More info', 'image-color-analysis' ); ?></summary>
        <div class="ica-settings-help">
            <p><?php esc_html_e( 'Select which plugin actions each WordPress role can use. Changes apply to all users with that role.', 'image-color-analysis' ); ?></p>
            <p><?php esc_html_e( 'Users who manage WordPress settings always have all plugin permissions. Image access also requires permission to edit the attachment.', 'image-color-analysis' ); ?></p>
            <p><?php esc_html_e( 'Analysing images also allows viewing their analysis; suggestions require the separate view permission. Automatic upload analysis and background batches do not depend on these role permissions.', 'image-color-analysis' ); ?></p>
        </div>
        </details>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="ica_save_permissions"><?php wp_nonce_field( 'ica_save_permissions' ); ?>
            <table class="widefat ica-permissions"><thead><tr>
                <th scope="col"><?php esc_html_e( 'Role', 'image-color-analysis' ); ?></th>
          <?php foreach ( ICA_Permissions::capabilities() as $label ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?>
            </tr></thead><tbody>
          <?php foreach ( get_editable_roles() as $name => $details ) : ?>
            <?php $fixed = 'administrator' === $name || ! empty( $details['capabilities']['manage_options'] ); ?>
                    <tr><th scope="row"><?php echo esc_html( translate_user_role( $details['name'] ) ); ?><?php if ( ! $fixed ) : ?><input type="hidden" name="roles_present[<?php echo esc_attr( $name ); ?>]" value="1"><?php endif; ?></th>
            <?php foreach ( ICA_Permissions::capabilities() as $capability => $label ) : ?>
                            <td><input type="checkbox" name="role_caps[<?php echo esc_attr( $name ); ?>][<?php echo esc_attr( $capability ); ?>]" value="1" aria-label="<?php echo esc_attr( translate_user_role( $details['name'] ) . ': ' . $label ); ?>" <?php checked( $fixed || ! empty( $details['capabilities'][ $capability ] ) ); ?> <?php disabled( $fixed ); ?>></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody></table>
          <?php submit_button(); ?>
        </form>
        <?php endif; ?>
