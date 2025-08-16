<?php
/**
 * Traccia una spedizione TNT, inviando i campi form come da DevTools e
 * ricevendo in risposta un XML. 
 *
 * @param string $tracking_number  Il codice spedizione TNT, es. "WS71522257".
 * @param int    $order_id         Se > 0, salva i dati estratti nella tabella meta associata all’ordine (simile a SDA).
 *
 * @return mixed  Ritorna ad es. la descrizione dello stato finale, un array di dati,
 *                oppure un messaggio di errore / false in caso di problemi.
 */
 function tnt_track_by_number($tracking_number, $order_id = 0) {
    // Endpoint TNT (lo stesso usato da CMD)
    $url = 'https://www.tnt.it/tracking/getTrackXML.html';
    
    // Costruiamo il payload ESATTAMENTE come nel comando CMD:
    // "wt=1&consigNos=WS71522257&autoSearch=&searchMethod=&pageNo=&numberText=WS71522257&numberTextArea=&codCli=&tpCod=N"
    $post_data = "wt=1"
        . "&consigNos=" . $tracking_number
        . "&autoSearch=&searchMethod=&pageNo="
        . "&numberText=" . $tracking_number
        . "&numberTextArea=&codCli=&tpCod=N";
    
    // Gli header identici a quelli del comando CMD
    $headers = [
        "Content-Type: application/x-www-form-urlencoded; charset=UTF-8",
        "Accept: text/plain, */*; q=0.01",
        "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/135.0.0.0 Safari/537.36",
        "X-Requested-With: XMLHttpRequest"
    ];
    
    // Inizializziamo cURL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    // Se il certificato SSL dovesse generare problemi (test in ambiente locale),
    // decommenta le seguenti due righe:
    // curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    // curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    // Eseguiamo la richiesta
    $response = curl_exec($ch);
    //var_dump($response);die();
    if(curl_errno($ch)){
        echo "cURL error: " . curl_error($ch);
        curl_close($ch);
        return;
    }
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200) {
        echo "HTTP Status Code: " . $http_code;
        return;
    }
     
    
    // 7) Ripulisci l'XML: sostituisci newline nella dichiarazione XML
    $response = preg_replace('/<\?xml\s*[\r\n]+\s*/', '<?xml ', $response);

    // 8) Carica l'XML
    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($response);
    echo '<pre>';
    //var_dump($xml);die();
    echo '</pre>';
    if (!$xml) {
        $errors = libxml_get_errors();
        foreach ($errors as $error) {
            echo "Errore XML: " . trim($error->message)
                 . " (linea: $error->line, colonna: $error->column)\n";
        }
        libxml_clear_errors();
        return "Errore TNT: XML non valido";
    }

    // 9) Verifica la presenza del tag <Consignment>
    if (!isset($xml->Consignment)) {
        return "Errore TNT: Numero tracking non valido";
    }

    parseAndSaveTntData($order_id, $xml);

    // 10) Estrai lo stato (ad esempio, l'ultimo StatusDetails)
        $status_details = $xml->Consignment->xpath('StatusDetails');
        if (is_array($status_details) && count($status_details) > 0) {
            $first_status = $status_details[0];
            $status_description = (string) $first_status->StatusDescription;
            return $status_description;
        }
        
    return "Stato sconosciuto";

}

/**
 * Converte ricorsivamente un oggetto SimpleXMLElement in un array completo,
 * includendo attributi, testi e nodi figli, anche se ripetuti.
 *
 * @param SimpleXMLElement $xml
 * @return array|string
 */
function simplexmlToArray($xml) {
    $array = [];

    // Processa gli attributi
    foreach ($xml->attributes() as $attr => $value) {
        $array['@attributes'][$attr] = (string)$value;
    }
    
    // Processa i nodi figli
    foreach ($xml->children() as $childName => $child) {
        $childArray = simplexmlToArray($child);
        if (isset($array[$childName])) {
            // Se esiste già, assicurati di gestire i casi di nodi multipli
            if (is_array($array[$childName]) && isset($array[$childName][0])) {
                $array[$childName][] = $childArray;
            } else {
                $array[$childName] = [$array[$childName], $childArray];
            }
        } else {
            $array[$childName] = $childArray;
        }
    }
    
    // Se non ci sono figli, prendi il testo (se presente)
    $text = trim((string)$xml);
    if (empty($array) && $text !== '') {
        return $text;
    }
    if ($text !== '') {
        $array['@text'] = $text;
    }

    return $array;
}

/**
 * Funzione ricorsiva per "appiattire" l'array ottenuto dalla conversione dell'XML e
 * salvare ogni valore come meta dato per l'ordine, con il prefisso "tnt_".
 *
 * @param int    $order_id L'ID dell'ordine.
 * @param string $prefix   Il prefisso corrente per la chiave.
 * @param mixed  $data     I dati da salvare (può essere array o scalare).
 */
function flattenTntArray($order_id, $prefix, $data) {
    // Se $data non è un array, lo salviamo convertendolo in stringa
    if (!is_array($data)) {
        add_tracking_order_meta($order_id, "tnt_" . $prefix, (string)$data);
        return;
    }
    
    // Se l'array è associativo, itera sulle chiavi
    if (is_assoc($data)) {
        foreach ($data as $key => $value) {
            $new_prefix = $prefix . '_' . $key;
            flattenTntArray($order_id, $new_prefix, $value);
        }
    } else {
        // Se l'array è numerico, usa l'indice come parte della chiave
        foreach ($data as $index => $value) {
            $new_prefix = $prefix . '_' . $index;
            flattenTntArray($order_id, $new_prefix, $value);
        }
    }
}

/**
 * Parsa la risposta XML TNT e salva tutti i dati nella tabella dei meta dati per l'ordine
 * usando il prefisso "tnt_". Viene usata la funzione simplexmlToArray per convertire l'XML in array,
 * quindi flattenTntArray per salvare ogni elemento in modo ricorsivo.
 *
 * @param int $order_id L'ID dell'ordine.
 * @param SimpleXMLElement $xml L'oggetto XML ottenuto dalla risposta TNT.
 */
function parseAndSaveTntData($order_id, $xml) {
    if (!($xml instanceof SimpleXMLElement)) {
        return;
    }
    
    // Pulisci eventuali meta dati TNT precedenti per questo ordine
    clear_tracking_order_meta($order_id);
    
    // Converte l'XML in un array completo
    $data = simplexmlToArray($xml);
    if (!is_array($data) || empty($data)) {
        return;
    }
    
    // Itera su ogni chiave di primo livello e salva ricorsivamente tutti i dati
    foreach ($data as $key => $value) {
        flattenTntArray($order_id, $key, $value);
    }
}
