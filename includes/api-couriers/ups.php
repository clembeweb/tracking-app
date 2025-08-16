<?php
/**
 * File: ups.php
 * Percorso: includes/api-couriers/ups.php
 *
 * Gestisce il flusso client_credentials per UPS (senza redirect OAuth interattivo)
 * e fornisce anche una pagina di callback per generare/rigenerare il token UPS.
 */

/**
 * Richiede un nuovo token da UPS utilizzando il flusso client_credentials.
 *
 * @param string $client_id
 * @param string $client_secret
 * @return mixed L'access token in caso di successo, false altrimenti.
 */
function ups_get_access_token($client_id, $client_secret) {
    // Controlla se usiamo sandbox o produzione
    $use_production = get_option('ups_use_production', 0);

    if ($use_production) {
        $url = 'https://onlinetools.ups.com/security/v1/oauth/token';
    } else {
        $url = 'https://wwwcie.ups.com/security/v1/oauth/token';
    }

    // Parametri per il grant_type client_credentials
    $params = [
        'grant_type' => 'client_credentials'
    ];

    // UPS richiede Basic Auth: "Authorization: Basic base64(client_id:client_secret)"
    $headers = [
        'Content-Type: application/x-www-form-urlencoded',
        'Authorization: Basic ' . base64_encode($client_id . ':' . $client_secret)
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        curl_close($ch);
        return false;
    }
    curl_close($ch);

    $json = json_decode($response, true);

    if (isset($json['access_token'])) {
        return $json['access_token'];
    }
    return false;
}

/**
 * Usa un transient di WordPress per memorizzare il token UPS,
 * evitando richieste ripetute.
 *
 * @param string $client_id
 * @param string $client_secret
 * @return mixed L'access token, o false se non ottenuto.
 */
function ups_get_access_token_cached($client_id, $client_secret) {
    $cached_token = get_transient('ups_access_token');
    if ($cached_token) {
        return $cached_token;
    }

    $new_token = ups_get_access_token($client_id, $client_secret);
    if ($new_token) {
        // Impostiamo il transient per circa 55 minuti (3300 secondi)
        set_transient('ups_access_token', $new_token, 3300);
        return $new_token;
    }
    return false;
}

/**
 * Esegue la chiamata di tracking alle API UPS.
 *
 * @param string $tracking_number Il codice di tracciamento UPS.
 * @param int    $order_id        L'ID dell'ordine (per salvare i meta dati, se desiderato).
 * @return mixed Lo stato della spedizione, oppure un messaggio d'errore.
 */
function ups_track_by_number($tracking_number, $order_id) {
    $client_id     = get_option('ups_client_id', '');
    $client_secret = get_option('ups_client_secret', '');
    $use_production = get_option('ups_use_production', 0);

    // Recupera o genera il token
    $token = ups_get_access_token_cached($client_id, $client_secret);
    if (!$token) {
        return "Impossibile ottenere il token UPS.";
    }

    // Parametri di query per la richiesta
    $query = [
        "locale"           => "it_IT",
        "returnSignature"  => "false",
        "returnMilestones" => "false",
        "returnPOD"        => "false"
    ];

    // Seleziona l'endpoint in base all'ambiente
    if ($use_production) {
        $endpoint = "https://onlinetools.ups.com/api/track/v1/details/$tracking_number";
    } else {
        $endpoint = "https://wwwcie.ups.com/api/track/v1/details/$tracking_number";
    }
    $url = $endpoint . "?" . http_build_query($query);
    //var_dump($tracking_number);
    // Genera un transId univoco e imposta transactionSrc
    $transId = uniqid("UPS_", true);
    $transactionSrc = "production";
    $headers = [
        "Content-Type: application/json",
        "Authorization: Bearer " . $token,
        "transId: " . $transId,
        "transactionSrc: " . $transactionSrc
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER   => $headers,
        CURLOPT_URL          => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => "GET"
    ]);
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        $error_msg = curl_error($ch);
        curl_close($ch);
        return "cURL Error #: " . $error_msg;
    }
    curl_close($ch);

    $json = json_decode($response, true);
    echo '<pre>';
    //var_dump($json);die();
    echo '</pre>';
    // Controlla eventuali errori nella chiamata UPS
    if (isset($json['response']['errors'])) {
        $error = $json['response']['errors'][0]['message'] ?? 'Errore sconosciuto';
        return "Errore nella chiamata: ".$error;
    }
    // Controlla eventuali errori nella risposta, quindi stato 200 ma problema con numero di tracciamento
    if (isset($json['trackResponse']['shipment'][0]['warnings'][0]['message'])) {
        return $json['trackResponse']['shipment'][0]['warnings'][0]['message'];
    }

     // Se esistono dettagli sull'ordine, stato 200
    if (isset($json['trackResponse']['shipment'][0]['package'][0]['activity'][0]['status']['description'])) {
        // Salva i dati ottenuti come meta (funzione simile a quella per FedEx)
        parseAndSaveUpsData($order_id, $json);
        return $json['trackResponse']['shipment'][0]['package'][0]['activity'][0]['status']['description'];
    }

    return "Stato sconosciuto";
}

/**
 * Funzione per salvare i dati della risposta UPS come meta.
 * Utilizza flattenFedexArray() (già definita per FedEx) con il prefisso "ups".
 *
 * @param int   $order_id L'ID dell'ordine.
 * @param array $json     La risposta UPS decodificata.
 */
function parseAndSaveUpsData($order_id, $json) {
    $shipment = $json['trackResponse']['shipment'][0] ?? null;
    if (!$shipment) {
        return;
    }
    
    // Cancella eventuali meta esistenti per questo ordine
    clear_tracking_order_meta($order_id);
    
    // Appiattisci e salva tutti i dati con il prefisso "ups"
    foreach ($shipment as $key => $value) {
        flattenUpsArray($order_id, 'ups_' . $key, $value);
    }
}

function flattenUpsArray($order_id, $prefix, $data) {
    // Se $data non è un array, salva il valore come stringa
    if (!is_array($data)) {
        add_tracking_order_meta($order_id, $prefix, (string)$data);
        return;
    }

    // Se è un array associativo
    if (is_assoc($data)) {
        foreach ($data as $key => $value) {
            // Esempio: "trackingNumberInfo_trackingNumber"
            $new_prefix = $prefix . '_' . $key;
            if (is_array($value)) {
                flattenUpsArray($order_id, $new_prefix, $value);
            } else {
                add_tracking_order_meta($order_id, $new_prefix, $value);
            }
        }
    } else {
        // Se è un array numerico
        foreach ($data as $value) {
            if (is_array($value)) {
                flattenUpsArray($order_id, $prefix, $value);
            } else {
                add_tracking_order_meta($order_id, $prefix, (string)$value);
            }
        }
    }
}

/**
 * Cancella tutte le meta per un determinato ordine dalla tabella tracking_order_meta.
 *
 * @param int $order_id
 */

/**
 * Funzione ricorsiva per "appiattire" un array e salvare ogni chiave/valore
 * come meta dato, aggiungendo il prefisso fornito.
 *
 * @param int    $order_id L'ID dell'ordine.
 * @param string $prefix   Il prefisso da usare (es. "ups_currentStatus").
 * @param mixed  $data     L'array o valore da salvare.
 */


/**
 * Aggiunge un meta dato per l'ordine nella tabella tracking_order_meta.
 *
 * @param int    $order_id
 * @param string $meta_key
 * @param mixed  $meta_value
 * @return int L'ID inserito.
 
function add_tracking_order_meta($order_id, $meta_key, $meta_value) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_order_meta';
    $wpdb->insert($table_name, [
        'order_id'   => $order_id,
        'meta_key'   => $meta_key,
        'meta_value' => maybe_serialize($meta_value)
    ]);
    return $wpdb->insert_id;
}*/

/**
 * Controlla se un array è associativo.
 *
 * @param array $arr
 * @return bool

function is_assoc($arr) {
    if (!is_array($arr)) return false;
    return array_keys($arr) !== range(0, count($arr) - 1);
} */

/**
 * (Opzionale) Se il flusso OAuth con client_credentials non viene rinnovato automaticamente,
 * puoi implementare una funzione di refresh token.
 * Per UPS, verifica la documentazione per il flusso di refresh.
 */
function ups_refresh_token() {
    $client_id     = get_option('ups_client_id', '');
    $client_secret = get_option('ups_client_secret', '');
    $refresh_token = get_option('ups_refresh_token', '');

    $use_production = get_option('ups_use_production', 0);
    if ($use_production) {
        $url = 'https://onlinetools.ups.com/oauth/token';
    } else {
        $url = 'https://wwwcie.ups.com/oauth/token';
    }

    $params = [
        'grant_type'    => 'refresh_token',
        'refresh_token' => $refresh_token,
        'client_id'     => $client_id
    ];

    $headers = [
        'Content-Type: application/x-www-form-urlencoded',
        'Authorization: Basic ' . base64_encode($client_id . ':' . $client_secret)
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        curl_close($ch);
        return false;
    }
    curl_close($ch);

    $json = json_decode($response, true);
    if (isset($json['access_token'])) {
        update_option('ups_access_token', $json['access_token']);
        if (isset($json['refresh_token'])) {
            update_option('ups_refresh_token', $json['refresh_token']);
        }
        return $json['access_token'];
    }
    return false;
}

/**
 * Se il parametro generate_token è passato, cancella il transient e reindirizza.
 */
if ( isset($_GET['page']) && $_GET['page'] === 'ups-auth-callback' && isset($_GET['generate_token']) && $_GET['generate_token'] == '1' ) {
    delete_transient('ups_access_token');
    if ( function_exists('wp_redirect') ) {
        wp_redirect(admin_url('admin.php?page=ups-auth-callback'));
    } else {
        header('Location: ' . admin_url('admin.php?page=ups-auth-callback'));
    }
    exit;
}

/**
 * Funzione per mostrare la pagina di callback UPS (per generare/rigenerare il token).
 */
function ups_auth_callback_page() {
    if ( ! current_user_can('manage_options') ) {
        return;
    }

    echo '<div class="wrap">';
    echo '<h1>UPS Auth Callback</h1>';

    $client_id = get_option('ups_client_id', '');
    $client_secret = get_option('ups_client_secret', '');
    $token = ups_get_access_token_cached($client_id, $client_secret);

    if ($token) {
        echo '<p><strong>Token UPS generato:</strong> ' . esc_html($token) . '</p>';
    } else {
        echo '<p>Impossibile generare il token UPS.</p>';
    }

    echo '<p><a href="' . admin_url('admin.php?page=ups-auth-callback&generate_token=1') . '" class="button">Genera/Rigenera Token UPS</a></p>';
    echo '<p><a href="' . admin_url('admin.php?page=tracking-ordini') . '" class="button">Torna a Tracking Ordini</a></p>';
    echo '</div>';
}
