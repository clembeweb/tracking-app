<?php
/**
 * Traccia una spedizione Poste/SDA (PromoPacco, Raccomandata, etc.) 
 * replicando la chiamata POST individuata con DevTools.
 *
 * @param string $tracking_number  Il codice spedizione, es. "F237D36871048".
 * @param int    $order_id         Se > 0, salva i dati estratti nella tabella meta associata all’ordine.
 *
 * @return array|false  Ritorna l'array JSON decodificato se la chiamata ha successo, 
 *                      altrimenti false (errore).
 */
function sda_track_by_number($tracking_number, $order_id = 0) 
{
    // 1) Endpoint “segreto” scoperto con DevTools
    $url = 'https://www.poste.it/online/dovequando/DQ-REST/ricercasemplice';

    // 2) Corpo JSON della richiesta (Payload) 
    //    basato su quanto visto negli strumenti di sviluppo del browser.
    $payload = [
        "tipoRichiedente"   => "WEB",            // da DevTools
        "codiceSpedizione"  => $tracking_number, // param. dinamico
        "periodoRicerca"    => 1                // da DevTools, se fissi
    ];

    // 3) Header HTTP da replicare (quelli minimi essenziali, 
    //    o tutti quelli che hai visto nelle DevTools e che non sono dinamici):
    $headers = [
        'Content-Type: application/json;charset=UTF-8',
        'Accept: application/json, text/plain, */*',
        'Origin: https://www.poste.it',
        'Referer: https://www.poste.it/cerca/',
        // user agent identico a quello del browser
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) '
            . 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/113.0.0.0 Safari/537.36',
        // Se serve anche l'Accept-Encoding (gestito da cURL):
        // 'Accept-Encoding: gzip, deflate, br',
        // ...
        // Aggiungi altre intestazioni personalizzate (Cookie, etc.) se le DevTools 
        // indicano che sono indispensabili
    ];

    // 4) Avvia la richiesta cURL
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    // Inviamo il corpo JSON
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    // Impostiamo gli header
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    // Vogliamo la risposta come stringa
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    // (Opzionale) Se l’endpoint fosse su HTTPS con un certificato “incerto”
    // e stai facendo test, puoi disabilitare la verifica SSL:
    // curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    // curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    // 5) Esegui la richiesta
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        // cURL error (connessione, DNS, etc.)
        $error_msg = curl_error($ch);
        curl_close($ch);
        // Puoi loggare l’errore, restituire false o lanciare eccezione
        return false;
    }
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // 6) Se l’HTTP status code non è 200, potresti trattarlo come errore
    if ($httpcode !== 200) {
        // Gestisci come preferisci
        return false;
    }

    // 7) Decodifica la risposta JSON in array associativo
    $json = json_decode($response, true);
    echo '<pre>';
    //var_dump($json['stato']);die();
    echo '</pre>';
    if (!is_array($json)) {
        // Non è JSON valido
        return "Errore SDA JSON non valido";
    }
    if (!isset($json['tipoSpedizione'])) {
       // $error = $json['response']['errors'][0]['message'] ?? 'Errore sconosciuto';
        return "Errore SDA: Numero tracking non valido";
    }

    // Salva i dati ottenuti come meta (funzione simile a quella per FedEx)
    parseAndSaveSdaData($order_id, $json);

    // Esempio: estrai lo stato dalla risposta
    if (isset($json['stato'])) {
        return $json['stato'];
    }

    return "Errore Stato sconosciuto";

}

/**
 * Funzione ricorsiva per "appiattire" l'array SDA e salvare ogni valore come meta dato.
 *
 * I meta key saranno salvati con il prefisso "sda_" seguito dalla gerarchia delle chiavi separate da un underscore.
 *
 * @param int $order_id L'ID dell'ordine.
 * @param string $prefix Il prefisso corrente (inizialmente la chiave principale).
 * @param mixed $data Il valore (scalar o array) da salvare.
 */
function flattenSdaArray($order_id, $prefix, $data) {
    // Se $data non è un array, lo salviamo (convertendolo in stringa)
    if (!is_array($data)) {
        add_tracking_order_meta($order_id, "sda_" . $prefix, (string)$data);
        return;
    }

    // Se l'array è associativo:
    if (is_assoc($data)) {
        foreach ($data as $key => $value) {
            // Costruiamo la nuova chiave concatenando il prefisso corrente e la nuova chiave
            $new_prefix = $prefix . '_' . $key;
            // Chiamata ricorsiva
            flattenSdaArray($order_id, $new_prefix, $value);
        }
    } else {
        // Se l'array è numerico, per ogni elemento possiamo usare l'indice come parte della chiave
        foreach ($data as $index => $value) {
            $new_prefix = $prefix . '_' . $index;
            flattenSdaArray($order_id, $new_prefix, $value);
        }
    }
}

/**
 * Parsa la risposta JSON SDA, estrae i dati e li salva nella tabella dei meta dati per l'ordine.
 * I meta key saranno salvati con il prefisso "sda_".
 *
 * @param int $order_id L'ID dell'ordine.
 * @param array $json Il contenuto decodificato della risposta JSON SDA.
 * @return void
 */
function parseAndSaveSdaData($order_id, $json) {
    // Se il JSON è vuoto o non è un array, non fare nulla
    if (!is_array($json) || empty($json)) {
        return;
    }
    
    // (Opzionale) Cancella i meta dati precedentemente salvati per SDA per questo ordine.
    // Se preferisci cancellare soltanto quelli che hanno il prefisso "sda_"
    // puoi usare una query SQL personalizzata.
    clear_tracking_order_meta($order_id);
    
    // Itera su ogni chiave di primo livello nell'array JSON
    foreach ($json as $key => $value) {
        flattenSdaArray($order_id, $key, $value);
    }
}