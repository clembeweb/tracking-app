<?php
/**
 * File: sda-order-details.php
 * Descrizione: Visualizza i dettagli dell’ordine per SDA in un layout a due colonne:
 *   - Colonna 1: Shipping Overview e dettagli del collo
 *   - Colonna 2: Timeline dei movimenti SDA
 */

/**
 * Visualizza la pagina di dettaglio ordine per SDA.
 */
function tracking_order_details_page_sda() {
    // Assicuriamoci che le funzioni pluggable siano disponibili
    if ( ! function_exists('wp_get_current_user') ) {
        require_once(ABSPATH . WPINC . '/pluggable.php');
    }

    // Controllo permessi
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Recupera l'ID ordine dalla query string
    $order_id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
    if ( ! $order_id ) {
        echo "<div class='wrap'><h1>Dettagli Ordine SDA</h1><p>Nessun ID ordine specificato.</p></div>";
        return;
    }

    // Esempio di meta dati per SDA (adattare le meta key in base alla vostra implementazione)
    $trackingNumber = get_tracking_order_meta( $order_id, 'sda_idTracciatura', true );
    $deliveredTo    = get_tracking_order_meta( $order_id, 'sda_deliveredTo', true );
    $sda_tipoProdotto = get_tracking_order_meta( $order_id, 'sda_tipoProdotto', true );
    $sdaShippingDetails = extractSdaShippingDetails($order_id);
    

    // (Opzionale) Stato dell'ordine, ad esempio memorizzato in 'sda_status'
    $status = get_tracking_order_meta( $order_id, 'sda_stato', true );

    switch ($status) {
        case '3':
            $status = "la spedizione è in transito";
            break;
        case '4':
            $status = "la spedizione è in consegna";
            break;
        case '5':
            $status = "Consegnato";
            break;
        default:
            $status = "Stato sconosciuto";
            break;
    }


    // Inizio output della pagina
    echo "<div class='wrap'>";
    echo "<h1>Dettagli Ordine SDA #$trackingNumber</h1>";
    echo "<p><a href='javascript:history.back()' class='button'>Torna Indietro</a></p>";
    
    // Contenitore in due colonne
    echo "<div class='order-container'>";
    
    // Colonna 1: Shipping Overview e dettagli del collo
    echo "<div class='order-details'>";
    echo "<h2>&#x1F4E6; Shipping Overview</h2>";
    echo "<table class='wp-list-table widefat fixed striped'><tbody>";

    echo "<tr>";
    echo "<td><strong>Tracking Number</strong></td>";
    echo "<td>" . esc_html( $trackingNumber ) . "</td>";
    echo "</tr>";

    echo "<tr>";
    echo "<td><strong>Da</strong></td>";
    echo "<td>" . esc_html( $sdaShippingDetails['shipping_origin'] ) . "</td>";
    echo "</tr>";

    echo "<tr>";
    echo "<td><strong>A</strong></td>";
    echo "<td>" . esc_html( $sdaShippingDetails['shipping_destination'] ) . "</td>";
    echo "</tr>";

    echo "<tr>";
    echo "<td><strong>Spedito il</strong></td>";
    echo "<td>" . esc_html( $sdaShippingDetails['shipping_date'] ) . "</td>";
    echo "</tr>";

    echo "<tr>";
    echo "<td><strong>Consegnato il</strong></td>";
    echo "<td>" . esc_html( $sdaShippingDetails['delivery_date'] ) . "</td>";
    echo "</tr>";

    echo "<tr>";
    echo "<td><strong>Stato</strong></td>";
    echo "<td>".$status."</td>";
    echo "</tr>";

    echo "</tbody></table>";
    echo "</div>"; // .order-details

    // Colonna 2: Timeline SDA
    echo "<div class='order-timeline'>";
    printSdaTimeline( $order_id );
    echo "</div>"; // .order-timeline

    echo "</div>"; // .order-container

    echo "<style>
            .order-container {
                display: flex;
                flex-wrap: wrap;
                gap: 20px;
            }
            .order-details, .order-timeline {
                flex: 1;
                min-width: 400px;
            }
          </style>";

    echo "</div>"; // .wrap
}
/**
 * Stampa la timeline dei movimenti SDA raggruppata per giorno,
 * basandosi su meta_key come:
 *   - sda_listaMovimenti_0_dataOra
 *   - sda_listaMovimenti_0_statoLavorazione
 *   - sda_listaMovimenti_0_luogo
 *   - ...
 *
 * Non includiamo la colonna "box".
 *
 * @param int $order_id ID dell'ordine
 */
function printSdaTimeline($order_id) {
    global $wpdb;
    $events = [];
    $index = 0;

    // 1) Recuperiamo i meta finché esistono chiavi del tipo sda_listaMovimenti_X_dataOra
    while (true) {
        $dataOraKey   = "sda_listaMovimenti_{$index}_dataOra";
        $descKey      = "sda_listaMovimenti_{$index}_statoLavorazione";
        $luogoKey     = "sda_listaMovimenti_{$index}_luogo";

        // Leggiamo il valore di dataOra
        $dataOraValue = get_tracking_order_meta($order_id, $dataOraKey, true);
        if (!$dataOraValue) {
            // Se non esiste più la meta_key, interrompiamo il loop
            break;
        }

        // Leggiamo descrizione ed eventuale località
        $descValue  = get_tracking_order_meta($order_id, $descKey, true);
        $luogoValue = get_tracking_order_meta($order_id, $luogoKey, true);

        // 2) Convertiamo dataOraValue in oggetto DateTime (i timestamp SDA sono in millisecondi)
        //    Se è un numero, interpretiamo come millisecondi; se è una stringa, tentiamo a parse.
        $dt = null;
        if (is_numeric($dataOraValue)) {
            $seconds = $dataOraValue / 1000;
            try {
                $dt = new DateTime("@$seconds");
                // Impostiamo il fuso orario su Europe/Rome
                $dt->setTimezone(new DateTimeZone("Europe/Rome"));
            } catch (Exception $e) {
                // In caso di errore, dt rimane null
            }
        } else {
            // Se non è numerico, tentiamo il parse di una stringa tipo "2025-01-07T15:30:00+01:00"
            try {
                $dt = new DateTime($dataOraValue, new DateTimeZone("Europe/Rome"));
            } catch (Exception $e) {
                // Errore parse => dt rimane null
            }
        }

        $events[] = [
            'datetime' => $dt,
            'desc'     => $descValue ?: '',
            'luogo'    => $luogoValue ?: ''
        ];

        $index++;
    }

    // 3) Ordiniamo gli eventi in ordine cronologico ascendente
    usort($events, function($a, $b) {
        if (!$a['datetime'] && !$b['datetime']) return 0;
        if (!$a['datetime']) return 1;
        if (!$b['datetime']) return -1;
        return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
    });

    // 4) Raggruppiamo per giorno
    $groups = [];
    foreach ($events as $ev) {
        $dt = $ev['datetime'];
        if ($dt) {
            $dayKey = $dt->format('Y-m-d');
            // Data in italiano (ad es. "lunedì, 07/01/25")
            $formatter = new IntlDateFormatter(
                'it_IT',
                IntlDateFormatter::NONE,
                IntlDateFormatter::NONE,
                'Europe/Rome',
                IntlDateFormatter::GREGORIAN,
                "EEEE, dd/MM/yy"
            );
            $dayLabel = ucfirst($formatter->format($dt));
        } else {
            $dayKey   = 'unknown';
            $dayLabel = 'Data sconosciuta';
        }

        if (!isset($groups[$dayKey])) {
            $groups[$dayKey] = [
                'label'  => $dayLabel,
                'events' => []
            ];
        }
        $groups[$dayKey]['events'][] = $ev;
    }

    // 5) Stampiamo la tabella
    echo '<h2>Storico movimenti SDA</h2>';
    echo '<table class="wp-list-table widefat fixed striped">';
    echo '  <thead>';
    echo '    <tr>';
    echo '      <th style="width:20%;">Data</th>';
    echo '      <th style="width:20%;">Ora</th>';
    echo '      <th style="width:40%;">Evento</th>';
    echo '      <th style="width:20%;">Località</th>';
    echo '    </tr>';
    echo '  </thead>';
    echo '  <tbody>';

    if (empty($groups)) {
        // Se non ci sono eventi
        echo '<tr><td colspan="4">Nessun evento di tracking.</td></tr>';
        echo '</tbody></table>';
        return;
    }

    foreach ($groups as $group) {
        $firstRow = true;

        // Ordiniamo gli eventi del gruppo per orario
        usort($group['events'], function($a, $b) {
            if (!$a['datetime'] && !$b['datetime']) return 0;
            if (!$a['datetime']) return 1;
            if (!$b['datetime']) return -1;
            return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
        });

        // Stampa riga per ogni evento
        foreach ($group['events'] as $ev) {
            $dt = $ev['datetime'];
            $timeStr = $dt ? $dt->format('H:i') : '';
            $desc    = esc_html($ev['desc']);
            $luogo   = esc_html($ev['luogo']);

            echo '<tr>';
            if ($firstRow) {
                // Mostra la data (label) solo nella prima riga del gruppo
                echo '<td style="vertical-align: top;"><strong>' . esc_html($group['label']) . '</strong></td>';
                $firstRow = false;
            } else {
                echo '<td></td>';
            }
            echo '<td>' . esc_html($timeStr) . '</td>';
            echo '<td>' . $desc . '</td>';
            echo '<td>' . $luogo . '</td>';
            echo '</tr>';
        }
    }

    echo '  </tbody>';
    echo '</table>';
}
/**
 * Estrae i dati di spedizione e consegna dallo storico movimenti (SDA)
 * prendendo il primo e l'ultimo evento.
 *
 * @param int $order_id L'ID dell'ordine.
 * @return array Un array associativo con 'shipping_date', 'delivery_date', 'shipping_origin', 'shipping_destination'.
 */
function extractSdaShippingDetails($order_id) {
    // Recupera i meta key relativi agli eventi SDA
    $timestamps = get_tracking_order_meta($order_id, 'sda_events_timestamp', false);
    $locations  = get_tracking_order_meta($order_id, 'sda_events_location_address_addressLocality', false);
    var_dump($timestamps);die();
    $events = [];
    $numEvents = count($timestamps);
    for ($i = 0; $i < $numEvents; $i++) {
        $ts = isset($timestamps[$i]) ? $timestamps[$i] : '';
        $loc = isset($locations[$i]) ? $locations[$i] : '';
        try {
            $dt = new DateTime($ts);
        } catch (Exception $e) {
            $dt = null;
        }
        $events[] = array(
            'datetime' => $dt,
            'location' => $loc
        );
    }
    
    // Ordina gli eventi in ordine ascendente (dal più vecchio al più recente)
    usort($events, function($a, $b) {
        if (!$a['datetime'] && !$b['datetime']) return 0;
        if (!$a['datetime']) return 1;
        if (!$b['datetime']) return -1;
        return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
    });
    
    // Inizializziamo le variabili di ritorno
    $shipping_date = '';
    $delivery_date = '';
    $shipping_origin = '';
    $shipping_destination = '';
    
    if (!empty($events)) {
        // Il primo evento (spedizione in partenza)
        $firstEvent = $events[0];
        // L'ultimo evento (consegna)
        $lastEvent = end($events);
        
        if ($firstEvent['datetime']) {
            // Formattiamo la data come "dd/mm/yyyy HH:mm"
            $shipping_date = $firstEvent['datetime']->format('d/m/Y H:i');
        }
        if ($lastEvent['datetime']) {
            $delivery_date = $lastEvent['datetime']->format('d/m/Y H:i');
        }
        $shipping_origin = $firstEvent['location'];
        $shipping_destination = $lastEvent['location'];
    }
    
    return array(
        'shipping_date'       => $shipping_date,
        'delivery_date'       => $delivery_date,
        'shipping_origin'     => $shipping_origin,
        'shipping_destination'=> $shipping_destination
    );
}
