<?php
/**
 * File: ups-order-details.php
 * Percorso: /wp-content/plugins/tracking-app/includes/ups-order-details.php
 *
 * Gestisce la pagina di dettaglio ordine per UPS.
 * Questa pagina mostra una sezione "UPS Shipping Overview" e una timeline degli eventi UPS.
 */

function tracking_order_details_page_ups() {
    // Controllo permessi
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    
    // Recupera l'ID ordine dalla query string
    $order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ( ! $order_id ) {
        echo "<div class='wrap'><h1>Dettagli Ordine UPS</h1><p>Nessun ID ordine specificato.</p></div>";
        return;
    }
    
    // Recupera i valori meta UPS
    $trackingNumber = get_tracking_order_meta( $order_id, 'ups_package_trackingNumber', true );
    
    $deliveredTo    = get_tracking_order_meta( $order_id, 'ups_package_currentStatus_description', true );
    // Ad esempio, per "Firmata da" potresti usare un meta specifico se presente (modifica secondo necessità)
    $firma          = get_tracking_order_meta( $order_id, 'ups_package_deliveryInformation_receivedBy', true );
    
    // Per origine e destinazione, ipotizziamo che le città siano salvate nell'array (il primo elemento = origine, il secondo = destinazione)
    $addressCities = get_tracking_order_meta( $order_id, 'ups_package_packageAddress_address_city', false );
    $from = isset( $addressCities[0] ) ? $addressCities[0] : '';
    $to   = isset( $addressCities[1] ) ? $addressCities[1] : '';
    
    // Per le date, utilizziamo la timeline UPS per estrarre l'evento più antico e quello più recente.
    // In questo esempio, consideriamo l'evento più antico come "Spedito il" e quello più recente come "Consegnato"
    $activityDates = get_tracking_order_meta( $order_id, 'ups_package_activity_date', false );
    $activityTimes = get_tracking_order_meta( $order_id, 'ups_package_activity_time', false );
    $upsEvents = [];
    $n = count( $activityDates );
    for ( $i = 0; $i < $n; $i++ ) {
        $d = isset( $activityDates[$i] ) ? $activityDates[$i] : '';
        $t = isset( $activityTimes[$i] ) ? $activityTimes[$i] : '';
        if ( strlen( $d ) >= 8 && strlen( $t ) >= 6 ) {
            // Convertiamo ad esempio "20240320" e "190838" in "2024-03-20 19:08:38"
            $dateStr = substr( $d, 0, 4 ) . '-' . substr( $d, 4, 2 ) . '-' . substr( $d, 6, 2 ) . ' ' .
                       substr( $t, 0, 2 ) . ':' . substr( $t, 2, 2 ) . ':' . substr( $t, 4, 2 );
            try {
                $dtObj = new DateTime( $dateStr, new DateTimeZone("UTC") );
                // Impostiamo il fuso "Europe/Rome" se necessario
                $dtObj->setTimezone(new DateTimeZone("Europe/Rome"));
                $upsEvents[] = $dtObj;
            } catch ( Exception $e ) {
                // Ignora se non valido
            }
        }
    }
    if ( ! empty( $upsEvents ) ) {
        usort( $upsEvents, function($a, $b) {
            return $a->getTimestamp() - $b->getTimestamp();
        } );
        $actual_pickup   = formatItalianDate( $upsEvents[0]->format('Y-m-d H:i:s') );
        $actual_delivery = formatItalianDate( end( $upsEvents )->format('Y-m-d H:i:s') );
    } else {
        $actual_pickup = $actual_delivery = '';
    }
    
    // Stampa la pagina di dettaglio ordine UPS
    echo "<div class='wrap'>";
    echo "<h1>Dettagli Ordine UPS #$trackingNumber</h1>";
    echo "<p><a href='javascript:history.back()' class='button'>Torna Indietro</a></p>";
    
    echo '<div class="order-container">';
        // Colonna 1: UPS Shipping Overview
        echo "<div class='order-details'>";
            echo "<h2>&#x1F4E6; UPS Shipping Overview</h2>";
            echo "<table class='wp-list-table widefat fixed striped'>";
            echo "<tbody>";
            
            echo "<tr><td><strong>Tracking Number</strong></td><td>" . esc_html( $trackingNumber ) . "</td></tr>";
            echo "<tr><td><strong>Da</strong></td><td>" . esc_html( $from ) . "</td></tr>";
            echo "<tr><td><strong>A</strong></td><td>" . esc_html( $to ) . "</td></tr>";
            echo "<tr><td><strong>Delivered To</strong></td><td>" . esc_html( $deliveredTo ) . "</td></tr>";
            echo "<tr><td><strong>Spedito il</strong></td><td>" . esc_html( $actual_pickup ) . "</td></tr>";
            echo "<tr><td><strong>Consegnato il</strong></td><td>" . esc_html( $actual_delivery ) . "</td></tr>";
            echo "<tr><td><strong>Firmata da</strong></td><td>" . esc_html( $firma ) . "</td></tr>";
            
            echo "</tbody>";
            echo "</table>";
            
            // Qui puoi aggiungere ulteriori sezioni specifiche per UPS, ad esempio "Package Details"
            // (eventualmente una funzione display_ups_details($order_id))
            
        echo "</div>"; // .order-details
        
        // Colonna 2: Timeline degli eventi UPS
        echo "<div class='order-timeline'>";
            printUpsScanEventsTimeline($order_id);
        echo "</div>"; // .order-timeline
        
    echo "</div>"; // .order-container
    
    echo "
    <style>
        .order-container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        .order-details,
        .order-timeline {
            flex: 1;
            min-width: 400px;
        }
    </style>";
    
    echo "</div>"; // .wrap
}


/**
 * Stampa la timeline degli eventi UPS in formato tabellare.
 * Utilizza i meta key UPS per data, ora, descrizione e località.
 */
function printUpsScanEventsTimeline($order_id) {
    // Recupera gli array di meta per gli eventi UPS
    $dates        = get_tracking_order_meta($order_id, 'ups_package_activity_date', false);
    $times        = get_tracking_order_meta($order_id, 'ups_package_activity_time', false);
    $descs        = get_tracking_order_meta($order_id, 'ups_package_activity_status_description', false);
    $cities       = get_tracking_order_meta($order_id, 'ups_package_activity_location_address_city', false);
    $countries    = get_tracking_order_meta($order_id, 'ups_package_activity_location_address_country', false);
    
    $events = [];
    $count = count($dates);
    for ($i = 0; $i < $count; $i++) {
        $d = isset($dates[$i]) ? $dates[$i] : '';
        $t = isset($times[$i]) ? $times[$i] : '';
        $desc = isset($descs[$i]) ? $descs[$i] : '';
        $city = isset($cities[$i]) ? $cities[$i] : '';
        $country = isset($countries[$i]) ? $countries[$i] : '';
        
        // Verifica che la data e l'orario abbiano la lunghezza attesa
        if (strlen($d) >= 8 && strlen($t) >= 6) {
            $datetimeStr = substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2) . ' ' .
                           substr($t, 0, 2) . ':' . substr($t, 2, 2) . ':' . substr($t, 4, 2);
            try {
                $dt = new DateTime($datetimeStr, new DateTimeZone("UTC"));
                // Imposta il fuso orario in base alle esigenze (ad esempio Europe/Rome)
                $dt->setTimezone(new DateTimeZone("Europe/Rome"));
            } catch (Exception $e) {
                $dt = null;
            }
        } else {
            $dt = null;
        }
        
        $events[] = [
            'rawDate'  => $d,
            'desc'     => $desc,
            'city'     => $city,
            'country'  => $country,
            'datetime' => $dt
        ];
    }
    
    // Ordina gli eventi in ordine ascendente
    usort($events, function($a, $b) {
        if (!$a['datetime'] && !$b['datetime']) return 0;
        if (!$a['datetime']) return 1;
        if (!$b['datetime']) return -1;
        return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
    });
    
    // Raggruppa per giorno
    $groups = [];
    foreach ($events as $ev) {
        $dt = $ev['datetime'];
        if ($dt) {
            $dayKey = $dt->format('Y-m-d');
            $formatter = new IntlDateFormatter('it_IT', IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'Europe/Rome', IntlDateFormatter::GREGORIAN, "EEEE, dd/MM/yy");
            $dayLabel = ucfirst($formatter->format($dt));
        } else {
            $dayKey = 'unknown';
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
    
    // Stampa la timeline in una tabella con 4 colonne: Data | Ora | Evento | Località
    echo '<h2>Storico movimenti</h2>';
    echo '<table class="wp-list-table widefat fixed striped">';
    echo '<thead>';
    echo '<tr>';
    echo '<th style="width:20%;">Data</th>';
    echo '<th style="width:20%;">Ora</th>';
    echo '<th style="width:40%;">Evento</th>';
    echo '<th style="width:20%;">Località</th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';
    
    foreach ($groups as $group) {
        $firstRow = true;
        // Ordina gli eventi del gruppo per orario
        usort($group['events'], function($a, $b) {
            if (!$a['datetime'] && !$b['datetime']) return 0;
            if (!$a['datetime']) return 1;
            if (!$b['datetime']) return -1;
            return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
        });
        foreach ($group['events'] as $ev) {
            $dt = $ev['datetime'];
            $timeStr = $dt ? $dt->format('H:i') : $ev['rawDate'];
            $eventText = esc_html($ev['desc']);
            $loc = esc_html(trim($ev['city'] . ' ' . $ev['country']));
            
            echo '<tr>';
            if ($firstRow) {
                echo '<td style="vertical-align: top;"><strong>' . esc_html($group['label']) . '</strong></td>';
                $firstRow = false;
            } else {
                echo '<td></td>';
            }
            echo '<td>' . esc_html($timeStr) . '</td>';
            echo '<td>' . $eventText . '</td>';
            echo '<td>' . $loc . '</td>';
            echo '</tr>';
        }
    }
    
    if (empty($groups)) {
        echo '<tr><td colspan="4">Nessun evento di tracking.</td></tr>';
    }
    echo '</tbody>';
    echo '</table>';
}

/**
 * Funzione di supporto per formattare una data ISO in italiano.
 * Attende una stringa in formato "Y-m-d H:i:s" e restituisce "dd MMMM yyyy" (es. "23 Dicembre 2024").
 */
