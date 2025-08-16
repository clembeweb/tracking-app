<?php
function fedex_get_access_token($client_id, $client_secret) {
    // Legge l'opzione
    $use_production = get_option('fedex_use_production', 0);

    // Se la checkbox è spuntata, usiamo l’endpoint di produzione, altrimenti sandbox
    if ($use_production) {
        $url = 'https://apis.fedex.com/oauth/token';
    } else {
        $url = 'https://apis-sandbox.fedex.com/oauth/token';
    }

    $data = [
        'grant_type'    => 'client_credentials',
        'client_id'     => $client_id,
        'client_secret' => $client_secret
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data)); // x-www-form-urlencoded
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        // Errore cURL
        curl_close($ch);
        return false;
    }
    curl_close($ch);
    
    $json = json_decode($response, true);

    // Se presente, ritorna il token
    if (isset($json['access_token'])) {
        return $json['access_token'];
    }

    return false;
}



/**
 * Usa un transient di WordPress per memorizzare il token,
 * così da evitare richieste ripetute al server FedEx.
 */
function fedex_get_access_token_cached($client_id, $client_secret) {
    $cached_token = get_transient('fedex_access_token');
    if ($cached_token) {
        return $cached_token;
    }
    
    $new_token = fedex_get_access_token($client_id, $client_secret);
    if ($new_token) {
        // Mettiamo 3300 secondi (~55 minuti) come esempio
        set_transient('fedex_access_token', $new_token, 3300);
        return $new_token;
    }

    return false;
}

/**
 * Esegue la chiamata "Track by Tracking Number" alle API FedEx.
 * Restituisce lo stato della spedizione (campo "latestStatus") o false in caso di errore.
 *
 * Se preferisci restituire l'intero JSON, sostituisci la parte finale con "return $json;".
 */
function fedex_track_by_number($tracking_number, $order_id) {
    $client_id     = get_option('fedex_client_id', '');
    $client_secret = get_option('fedex_client_secret', '');
    $use_production = get_option('fedex_use_production', 0);

    // Endpoint per tracking
    if ($use_production) {
        $url = 'https://apis.fedex.com/track/v1/trackingnumbers';
    } else {
        $url = 'https://apis-sandbox.fedex.com/track/v1/trackingnumbers';
    }

    // Token
    $token = fedex_get_access_token_cached($client_id, $client_secret);
    if (!$token) {
        return false;
    }

    // Payload
    $payload = [
        "trackingInfo" => [
            [
                "trackingNumberInfo" => [
                    "trackingNumber" => $tracking_number
                ]
            ]
        ],
        "includeDetailedScans" => true
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept-Encoding: gzip, deflate',
        'Content-Type: application/json',
        'Authorization: Bearer ' . $token
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        curl_close($ch);
        return false;
    }
    curl_close($ch);

    $json = json_decode($response, true);
    

    
    // 1) Controllo eventuali errori
    if (isset($json['output']['completeTrackResults'][0]['trackResults'][0]['error']['code'])) {
        $error_code = $json['output']['completeTrackResults'][0]['trackResults'][0]['error']['code'];
        // Esempio: "TRACKING.TRACKINGNUMBER.NOTFOUND"
        return "Errore: ".$error_code; 
    }

    // 2) Ricavo i campi derivati
    $latestStatusDetail = $json['output']['completeTrackResults'][0]['trackResults'][0]['latestStatusDetail'] ?? [];
    $scanEvents         = $json['output']['completeTrackResults'][0]['trackResults'][0]['scanEvents'] ?? [];
    // derivedStatus (es. "In transito")
    $derivedStatus = '';
    if (!empty($scanEvents)) {
        // Se l’evento più recente è in indice 0
        $derivedStatus = $scanEvents[0]['derivedStatus'] ?? '';
    }

    // statusByLocale (es. "Ready for pickup")
    $statusByLocale = $latestStatusDetail['statusByLocale'] ?? '';

    // Combina i due valori, ad esempio: "In transito (Ready for pickup)"
    // Se uno dei due è vuoto, potresti mostrare solo l'altro
    // Per semplicità, uniamo con parentesi se entrambi sono non vuoti
    $combined = $derivedStatus;
    if ($derivedStatus && $statusByLocale) {
        $combined .= ' (' . $statusByLocale . ')';
    } elseif ($statusByLocale) {
        // Se derivedStatus è vuoto, ma statusByLocale c'è
        $combined = $statusByLocale;
    }

    // Se non abbiamo trovato nulla, potremmo restituire false o un fallback
    if (!$combined) {
        $combined = 'Stato sconosciuto';
    }
    parseAndSaveFedexData($order_id, $json);
    return $combined;
}

function flattenFedexArray($order_id, $prefix, $data) {
    // Se non è array, salviamo il valore come stringa
    if (!is_array($data)) {
        add_tracking_order_meta($order_id, $prefix, (string)$data);
        return;
    }

    // Se è array
    if (is_assoc($data)) {
        // Array associativo
        foreach ($data as $key => $value) {
            // Esempio: "trackingNumberInfo_trackingNumber"
            $new_prefix = $prefix . '_' . $key;

            if (is_array($value)) {
                flattenFedexArray($order_id, $new_prefix, $value);
            } else {
                add_tracking_order_meta($order_id, $new_prefix, $value);
            }
        }
    } else {
        // Array numerico
        foreach ($data as $value) {
            if (is_array($value)) {
                flattenFedexArray($order_id, $prefix, $value);
            } else {
                add_tracking_order_meta($order_id, $prefix, (string)$value);
            }
        }
    }
}

function parseAndSaveFedexData($order_id, $json) {
    $trackData = $json['output']['completeTrackResults'][0]['trackResults'][0] ?? null;
    if (!$trackData) return;
    clear_tracking_order_meta($order_id);
    foreach ($trackData as $key => $value) {
        // Esempio: $key = "trackingNumberInfo", $value = array("trackingNumber"=>"128...", etc.)
        // Chiamata ricorsiva
        flattenFedexArray($order_id, 'fedex_'.$key, $value);
    }
}

//da inserire in file a parte perchè utilizzate da tutti i corrieri
function clear_tracking_order_meta($order_id) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_order_meta';
    $wpdb->query($wpdb->prepare("
        DELETE FROM $table_name
        WHERE order_id = %d
    ", $order_id));
}

// ====================
// ESTRAZIONE DATI JSON
// ====================
function add_tracking_order_meta($order_id, $meta_key, $meta_value) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_order_meta';

    $wpdb->insert($table_name, [
        'order_id'   => $order_id,
        'meta_key'   => $meta_key,
        'meta_value' => maybe_serialize($meta_value)
    ]);
    return $wpdb->insert_id;
}

function get_tracking_order_meta($order_id, $meta_key, $single = false) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_order_meta';

    $results = $wpdb->get_results(
        $wpdb->prepare("
            SELECT meta_value
            FROM $table_name
            WHERE order_id = %d
              AND meta_key = %s
        ", $order_id, $meta_key)
    );

    if (empty($results)) {
        return $single ? '' : [];
    }
    if ($single) {
        return maybe_unserialize($results[0]->meta_value);
    }
    $values = [];
    foreach ($results as $row) {
        $values[] = maybe_unserialize($row->meta_value);
    }
    return $values;
}

function is_assoc($arr) {
    if (!is_array($arr)) return false;
    return array_keys($arr) !== range(0, count($arr) - 1);
}