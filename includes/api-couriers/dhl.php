<?php
/**
 * File: dhl.php
 * Percorso: includes/api-couriers/dhl.php
 *
 * Questo file gestisce le funzioni per interagire con le API di DHL per il tracking delle spedizioni.
 */

/**
 * Esegue una richiesta di tracking a DHL usando la API Key.
 *
 * @param string $tracking_number Il codice di tracciamento.
 * @param int    $order_id        L'ID dell'ordine (per salvare i meta dati correlati).
 * @return mixed Restituisce una stringa con lo stato della spedizione oppure un messaggio di errore.
 */
function dhl_track_by_number($tracking_number, $order_id) {
    // Recupera le credenziali e l'ambiente dalle opzioni
    $dhl_api_key      = get_option('dhl_api_key', '');
    $dhl_use_production = get_option('dhl_use_production', 0);

    // Se usiamo la produzione, usa l'endpoint di produzione; altrimenti usa il Sandbox
    if ($dhl_use_production) {
        $endpoint = 'https://api-eu.dhl.com/track/shipments';
    } else {
        $endpoint = 'https://api-sandbox.dhl.com/track/shipments';
    }

    // Costruisci l'URL con il parametro di query trackingNumber
    $url = $endpoint . '?trackingNumber=' . urlencode($tracking_number);

    // Imposta gli header richiesti
    $headers = [
        'Content-Type: application/json',
        'DHL-API-Key: ' . $dhl_api_key
    ];

    // Inizializza cURL
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING       => '',
        CURLOPT_MAXREDIRS      => 10,
        CURLOPT_TIMEOUT        => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST  => 'GET',
        CURLOPT_HTTPHEADER     => $headers,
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
        // Gestione errori base (ad es. Unauthorized)
        if (isset($json['status']) && $json['status'] == 401) {
            return "Errore DHL: Unauthorized for given resource.";
        }
        // Gestione errori base (ad es. Unauthorized)
        if (isset($json['status']) && $json['status'] == 404) {
            return "Errore DHL: Nessuna spedizione trovata con il numero di tracciamento fornito.";
        }
        if (isset($json['response']['errors']) && is_array($json['response']['errors'])) {
            $error = $json['response']['errors'][0]['message'] ?? 'Errore sconosciuto';
            return "Errore DHL: " . $error;
        }

        // Salva i dati della risposta nel database (memorizzandoli con meta key prefissate da "dhl_")
        parseAndSaveDhlData($order_id, $json);

        // Esempio di estrazione: ritorna la descrizione dello status corrente
        if (isset($json['shipments'][0]['status']['description'])) {
            return $json['shipments'][0]['status']['description'];
        }

        return "Stato sconosciuto";
    }



/**
 * Salva i dati della risposta DHL nella tabella dei meta (tracking_order_meta).
 * Per ogni campo presente in $json['trackResponse']['shipment'][0] (che è il nodo principale della risposta),
 * viene eseguita una "flatten" dell'array, aggiungendo come prefisso "dhl_".
 *
 * @param int   $order_id L'ID dell'ordine.
 * @param array $json     La risposta JSON decodificata.
 */
function parseAndSaveDhlData($order_id, $json) {
    // Controlliamo se esiste il nodo principale (la struttura può variare in base al servizio DHL)
    $shipment = $json['shipments'][0] ?? null;
    if (!$shipment) {
        return;
    }

    // Rimuoviamo eventuali meta dati esistenti per l'ordine
    clear_tracking_order_meta($order_id);

    // Appiattiamo l'array DHL e salviamo ciascun valore con il prefisso "dhl_"
    foreach ($shipment as $key => $value) {
        flattenDhlArray($order_id, 'dhl_' . $key, $value);
    }
}


/**
 * Funzione ricorsiva per "appiattire" un array e salvare ogni coppia chiave/valore
 * come meta dato, aggiungendo il prefisso "dhl_" davanti a ciascun nome.
 *
 * @param int    $order_id L'ID dell'ordine.
 * @param string $prefix   Il prefisso corrente (inizialmente la chiave principale).
 * @param mixed  $data     Il dato da appiattire.
 */
function flattenDhlArray($order_id, $prefix, $data) {
    // Se $data non è un array, salva il valore come stringa
    if (!is_array($data)) {
        add_tracking_order_meta($order_id, $prefix, $data);
        return;
    }

    // Se è un array associativo
    if (is_assoc($data)) {
        foreach ($data as $key => $value) {
            $new_prefix = $prefix . '_' . $key;
            if (is_array($value)) {
                flattenDhlArray($order_id, $new_prefix, $value);
            } else {
                add_tracking_order_meta($order_id, $new_prefix, $value);
            }
        }
    } else {
        // Se è un array numerico
        foreach ($data as $value) {
            if (is_array($value)) {
                flattenDhlArray($order_id, $prefix, $value);
            } else {
                add_tracking_order_meta($order_id, $prefix, $value);
            }
        }
    }
}



