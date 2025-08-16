<?php
/**
 * File: setting.php
 * Gestisce la pagina "Setting" (Impostazioni) sotto "Tracking Ordini".
 */

function tracking_plugin_settings_page() {
    // Controllo permessi
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Se l'utente ha inviato il form
    if ( isset( $_POST['tracking_plugin_save_settings'] ) ) {

        // --- FedEx ---
        $old_fedex_use_production = get_option( 'fedex_use_production', 0 );
        if ( isset( $_POST['fedex_client_id'] ) ) {
            update_option( 'fedex_client_id', sanitize_text_field( $_POST['fedex_client_id'] ) );
        }
        if ( isset( $_POST['fedex_client_secret'] ) ) {
            update_option( 'fedex_client_secret', sanitize_text_field( $_POST['fedex_client_secret'] ) );
        }
        $fedex_use_production = isset( $_POST['fedex_use_production'] ) ? 1 : 0;
        update_option( 'fedex_use_production', $fedex_use_production );
        if ( $fedex_use_production != $old_fedex_use_production ) {
            delete_transient( 'fedex_access_token' );
        }

        // --- UPS ---
        $old_ups_use_production = get_option( 'ups_use_production', 0 );
        if ( isset( $_POST['ups_merchant_id'] ) ) {
            update_option( 'ups_merchant_id', sanitize_text_field( $_POST['ups_merchant_id'] ) );
        }
        if ( isset( $_POST['ups_client_id'] ) ) {
            update_option( 'ups_client_id', sanitize_text_field( $_POST['ups_client_id'] ) );
        }
        if ( isset( $_POST['ups_client_secret'] ) ) {
            update_option( 'ups_client_secret', sanitize_text_field( $_POST['ups_client_secret'] ) );
        }
        $ups_use_production = isset( $_POST['ups_use_production'] ) ? 1 : 0;
        update_option( 'ups_use_production', $ups_use_production );
        if ( $ups_use_production != $old_ups_use_production ) {
            delete_transient( 'ups_access_token' );
        }

        // --- DHL ---
        if ( isset( $_POST['dhl_api_key'] ) ) {
            update_option( 'dhl_api_key', sanitize_text_field( $_POST['dhl_api_key'] ) );
        }
        if ( isset( $_POST['dhl_api_secret'] ) ) {
            update_option( 'dhl_api_secret', sanitize_text_field( $_POST['dhl_api_secret'] ) );
        }
        $dhl_use_production = isset( $_POST['dhl_use_production'] ) ? 1 : 0;
        update_option( 'dhl_use_production', $dhl_use_production );
        // Se il valore per DHL cambia, potresti cancellare il token in cache se lo gestisci in modo simile agli altri.
        // Esempio:
        // if ( $dhl_use_production != $old_dhl_use_production ) {
        //     delete_transient( 'dhl_access_token' );
        // }

        echo '<div class="updated notice"><p>Impostazioni salvate correttamente.</p></div>';
    }

    // Recupera i valori salvati per FedEx
    $fedex_client_id      = get_option( 'fedex_client_id', '' );
    $fedex_client_secret  = get_option( 'fedex_client_secret', '' );
    $fedex_use_production = get_option( 'fedex_use_production', 0 );

    // Recupera i valori salvati per UPS
    $ups_merchant_id      = get_option( 'ups_merchant_id', '' );
    $ups_client_id        = get_option( 'ups_client_id', '' );
    $ups_client_secret    = get_option( 'ups_client_secret', '' );
    $ups_use_production   = get_option( 'ups_use_production', 0 );

    // Recupera i valori salvati per DHL
    $dhl_api_key      = get_option( 'dhl_api_key', '' );
    $dhl_api_secret   = get_option( 'dhl_api_secret', '' );
    $dhl_use_production = get_option( 'dhl_use_production', 0 );
    ?>
    <div class="wrap">
        <h1>Impostazioni Tracking Ordini</h1>
        <form method="post">
            <!-- Sezione FedEx -->
            <h2>FedEx</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="fedex_client_id">FedEx Client ID</label></th>
                    <td>
                        <input type="text" name="fedex_client_id" id="fedex_client_id"
                               value="<?php echo esc_attr( $fedex_client_id ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="fedex_client_secret">FedEx Client Secret</label></th>
                    <td>
                        <input type="text" name="fedex_client_secret" id="fedex_client_secret"
                               value="<?php echo esc_attr( $fedex_client_secret ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="fedex_use_production">Usa Endpoint Produzione per FedEx?</label></th>
                    <td>
                        <input type="checkbox" name="fedex_use_production" id="fedex_use_production" value="1"
                            <?php checked( $fedex_use_production, 1 ); ?>>
                        <p class="description">
                            Se spuntato, useremo <code>https://apis.fedex.com/oauth/token</code><br>
                            Altrimenti <code>https://apis-sandbox.fedex.com/oauth/token</code>
                        </p>
                    </td>
                </tr>
            </table>

            <!-- Sezione UPS -->
            <h2>UPS</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ups_merchant_id">UPS Account Number</label></th>
                    <td>
                        <input type="text" name="ups_merchant_id" id="ups_merchant_id"
                               value="<?php echo esc_attr( $ups_merchant_id ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ups_client_id">UPS Client ID</label></th>
                    <td>
                        <input type="text" name="ups_client_id" id="ups_client_id"
                               value="<?php echo esc_attr( $ups_client_id ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ups_client_secret">UPS Client Secret</label></th>
                    <td>
                        <input type="text" name="ups_client_secret" id="ups_client_secret"
                               value="<?php echo esc_attr( $ups_client_secret ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ups_use_production">Usa Endpoint Produzione per UPS?</label></th>
                    <td>
                        <input type="checkbox" name="ups_use_production" id="ups_use_production" value="1"
                            <?php checked( $ups_use_production, 1 ); ?>>
                        <p class="description">
                            Se spuntato, useremo <code>https://onlinetools.ups.com/oauth/token</code><br>
                            Altrimenti <code>https://wwwcie.ups.com/oauth/token</code>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ups_oauth_link">Avvio OAuth per UPS</label></th>
                    <td>
                        <p>
                            <a href="<?php echo admin_url('admin.php?page=ups-auth-callback&action=start'); ?>" class="button button-secondary">
                                Collega UPS
                            </a>
                        </p>
                    </td>
                </tr>
            </table>

            <!-- Sezione DHL -->
            <h2>DHL</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="dhl_api_key">DHL API Key</label></th>
                    <td>
                        <input type="text" name="dhl_api_key" id="dhl_api_key"
                               value="<?php echo esc_attr( $dhl_api_key ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="dhl_api_secret">DHL API Secret</label></th>
                    <td>
                        <input type="text" name="dhl_api_secret" id="dhl_api_secret"
                               value="<?php echo esc_attr( $dhl_api_secret ); ?>" style="width: 300px;">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="dhl_use_production">Usa Endpoint Produzione per DHL?</label></th>
                    <td>
                        <input type="checkbox" name="dhl_use_production" id="dhl_use_production" value="1"
                            <?php checked( $dhl_use_production, 1 ); ?>>
                        <p class="description">
                            Se spuntato, useremo l'endpoint di produzione (ad esempio <code>https://api.dhl.com/...</code>),<br>
                            altrimenti l'endpoint Sandbox (da definire in base alla documentazione DHL).
                        </p>
                    </td>
                </tr>
            </table>
        
            <p>
                <input type="submit" name="tracking_plugin_save_settings" class="button button-primary"
                       value="Salva Impostazioni">
            </p>
        </form>
    </div>
    <?php
}
