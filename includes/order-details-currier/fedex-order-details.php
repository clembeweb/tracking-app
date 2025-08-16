<?php 

function tracking_order_details_page_fedex() {
    // 1) Controllo permessi
    if (!current_user_can('manage_options')) {
        return;
    }

    // 2) Recupera l'ID ordine da GET
    $order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if (!$order_id) {
        echo "<div class='wrap'><h1>Dettagli Ordine</h1><p>Nessun ID ordine specificato.</p></div>";
        return;
    }

    // 3) Esempio di come recuperare i valori meta (placeholder):
    $trackingNumber = get_tracking_order_meta($order_id, 'fedex_trackingNumberInfo_trackingNumber', true);
    $deliveredTo    = get_tracking_order_meta($order_id, 'fedex_deliveryDetails_locationDescription', true);
    $firma          = get_tracking_order_meta($order_id, 'fedex_deliveryDetails_receivedByName', true);
    $standardTransit= get_tracking_order_meta($order_id, 'fedex_some_key_for_standard_transit', true);
    $delivered      = get_tracking_order_meta($order_id, 'fedex_latestStatusDetail_statusByLocale', true);
    $from      = get_tracking_order_meta($order_id, 'fedex_shipperInformation_address_city', true);
    $to      = get_tracking_order_meta($order_id, 'fedex_recipientInformation_address_city', true);


    $dates = extractDateAndTimes($order_id);
    $actual_delivery = formatItalianDate($dates['actual_delivery']);
    $actual_pickup   = formatItalianDate($dates['actual_pickup']);
    $ship            = $dates['ship'];
    
    // 4) Ricaviamo earliest e latest date dagli eventi
    list($earliest, $latest) = getEarliestAndLatestDates($order_id);

    // 5) Se esistono, formattiamo
    $shippingDate = $earliest ? $earliest->format('d/m/Y H:i') : '';
    

 
    echo "<h1>Dettagli Ordine #$trackingNumber</h1>";
    echo "<p><a href='javascript:history.back()' class='button'>Torna Indietro</a></p>";
    // Racchiudi i due div in un container (ad esempio "order-container")
    echo '<div class="order-container">';
        // Colonna 1: Dettagli ordine
        echo "<div class='order-details'>";
        // SEZIONE: Shipping Overview
        echo "<h2>&#x1F4E6; Shipping Overview</h2>";
        echo "<table class='wp-list-table widefat fixed striped'>";
        echo "<tbody>";

        echo "<tr>";
        echo "<td><strong>Tracking Number</strong></td>";
        echo "<td>" . esc_html($trackingNumber) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>Da</strong></td>";
        echo "<td>" . esc_html($from) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>A</strong></td>";
        echo "<td>" . esc_html($to) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>Delivered To</strong></td>";
        echo "<td>" . esc_html($deliveredTo) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>Spedito il</strong></td>";
        echo "<td>" . esc_html($actual_pickup) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>Consegnato</strong></td>";
        echo "<td>";
            if ($delivered === 'TRACKING.TRACKINGNUMBER.NOTFOUND') {
                echo '<span style="color: red; font-weight: bold;">&#9679;</span> Numero tracking non valido';
            } else if ($delivered === 'Delivered') {
                echo '<span style="color: green; font-weight: bold;">&#x2705;</span> Consegnato il ' . esc_html($actual_delivery);
            } else if ($delivered === 'In transit') {
                echo '<span style="color: green; font-weight: bold;">&#x1F69A;</span> In transito';
            }
        echo "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>Firmata da</strong></td>";
        echo "<td>" . esc_html($firma) . "</td>";
        echo "</tr>";

        echo "</tbody>";
        echo "</table>";

        // SEZIONE: Neck Details
        display_nick_details($order_id);

        echo "</div>"; // .order-details

        // Colonna 2: Timeline
        echo "<div class='order-timeline'>";
        printScanEventsTimeline($order_id);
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
            min-width: 400px; /* Puoi regolare questa larghezza a seconda delle tue esigenze */
        }
        </style>
    ";
    
}

    function display_nick_details ($order_id){

        // PESI
        $weightValues = get_tracking_order_meta($order_id, 'fedex_packageDetails_weightAndDimensions_weight_value', false);
        $weightUnits  = get_tracking_order_meta($order_id, 'fedex_packageDetails_weightAndDimensions_weight_unit', false);

        // COSTRUIAMO UNA STRINGA "8,6 lb / 3,9 kg"
        // (usando la virgola per decimali, se vuoi)
        $weightDisplay = '';
        $countWeightValues = count($weightValues);
        for ($i=0; $i < $countWeightValues; $i++) {
            $val  = isset($weightValues[$i]) ? $weightValues[$i] : '';
            $unit = isset($weightUnits[$i])  ? $weightUnits[$i]  : '';
            // Se vuoi sostituire il punto decimale con la virgola, puoi fare:
            $val = str_replace('.', ',', $val);
            if ($i > 0) {
                $weightDisplay .= ' / ';
            }
            $weightDisplay .= $val . ' ' . $unit;
        }
        // Esempio: "8,6 LB / 3,9 KG"

        // DIMENSIONI
        // Supponiamo di avere dimensioni in pollici e in cm.  
        // meta_key:
        // packageDetails_weightAndDimensions_dimensions_length
        // packageDetails_weightAndDimensions_dimensions_width
        // packageDetails_weightAndDimensions_dimensions_height
        // packageDetails_weightAndDimensions_dimensions_units
        // Potrebbero esserci due set di record (uno in IN, uno in CM).

        $dimLength = get_tracking_order_meta($order_id, 'fedex_packageDetails_weightAndDimensions_dimensions_length', false);
        $dimWidth  = get_tracking_order_meta($order_id, 'fedex_packageDetails_weightAndDimensions_dimensions_width', false);
        $dimHeight = get_tracking_order_meta($order_id, 'fedex_packageDetails_weightAndDimensions_dimensions_height', false);
        $dimUnits  = get_tracking_order_meta($order_id, 'fedex_packageDetails_weightAndDimensions_dimensions_units', false);

        // Esempio: $dimLength = [28, 52], $dimWidth = [23, 78], $dimHeight = [5, 10], $dimUnits = ["IN", "CM"]

        // Costruiamo un'unica stringa, es. "28x23x5 pollici / 52x78x10 cm"
        $dimDisplay = '';
        $countDims = count($dimLength);
        for ($i=0; $i < $countDims; $i++) {
            $l = isset($dimLength[$i]) ? $dimLength[$i] : '';
            $w = isset($dimWidth[$i])  ? $dimWidth[$i]  : '';
            $h = isset($dimHeight[$i]) ? $dimHeight[$i] : '';
            $u = isset($dimUnits[$i])  ? $dimUnits[$i]  : '';

            if ($i > 0) {
                $dimDisplay .= ' / ';
            }
            // Se l'unità è "IN", potresti stamparlo come "pollici" (italiano).
            if ($u === 'IN') {
                $u = 'pollici';
            }
            $dimDisplay .= "{$l}x{$w}x{$h} {$u}";
        }
        // Esempio: "28x23x5 pollici / 52x78x10 cm"

        // TOTALE COLLI
        $totalPackages = get_tracking_order_meta($order_id, 'fedex_packageDetails_count', true);
        // PESO COMPLESSIVO (potresti riusare lo stesso $weightDisplay, se è identico)
        $weightTotalDisplay = $weightDisplay;

        // IMBALLAGGIO
        $packaging = get_tracking_order_meta($order_id, 'fedex_packageDetails_packagingDescription_description', true);
        if (!$packaging) {
            $packaging = 'N/D';
        }

        // Ora stampiamo la tabella "Neck Details"
        echo "<h2>Dettagli del collo</h2>";
        echo "<table class='wp-list-table widefat fixed striped'>";
        echo "<tbody>";

        echo "<tr>";
        echo "<td><strong>PESO</strong></td>";
        echo "<td>" . esc_html($weightDisplay) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>DIMENSIONI</strong></td>";
        echo "<td>" . esc_html($dimDisplay) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>TOTALE COLLI</strong></td>";
        echo "<td>" . esc_html($totalPackages) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>PESO COMPLESSIVO DELLA SPEDIZIONE</strong></td>";
        echo "<td>" . esc_html($weightTotalDisplay) . "</td>";
        echo "</tr>";

        echo "<tr>";
        echo "<td><strong>IMBALLAGGIO</strong></td>";
        echo "<td>" . esc_html($packaging) . "</td>";
        echo "</tr>";

        echo "</tbody>";
        echo "</table>";

    }


/**
 * Stampa una timeline raggruppata per giorno, con data/ora, descrizione, località.
 * Layout simile al secondo screenshot, invece della semplice tabella.
 */
function printScanEventsTimeline($order_id) {
    // 1) Recupera i meta in forma di array
    $dates        = get_tracking_order_meta($order_id, 'fedex_scanEvents_date', false);
    $descriptions = get_tracking_order_meta($order_id, 'fedex_scanEvents_eventDescription', false);
    $cities       = get_tracking_order_meta($order_id, 'fedex_scanEvents_scanLocation_city', false);
    $states       = get_tracking_order_meta($order_id, 'fedex_scanEvents_scanLocation_stateOrProvinceCode', false);

    // 2) Costruiamo un array di eventi
    $events = [];
    $count = count($dates);
    for ($i = 0; $i < $count; $i++) {
        $dateStr = isset($dates[$i]) ? $dates[$i] : '';
        $desc    = isset($descriptions[$i]) ? $descriptions[$i] : '';
        $city    = isset($cities[$i]) ? $cities[$i] : '';
        $state   = isset($states[$i]) ? $states[$i] : '';

        try {
            $dt = new DateTime($dateStr);
        } catch (Exception $e) {
            $dt = null;
        }

        $events[] = [
            'rawDate'  => $dateStr,
            'desc'     => $desc,
            'city'     => $city,
            'state'    => $state,
            'datetime' => $dt
        ];
    }

    // 3) Ordiniamo gli eventi in ordine ascendente
    usort($events, function($a, $b) {
        if (!$a['datetime'] && !$b['datetime']) return 0;
        if (!$a['datetime']) return 1;
        if (!$b['datetime']) return -1;
        return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
    });

    // 4) Raggruppiamo per giorno (es. "lunedì, 23/12/24")
    $groups = [];
    foreach ($events as $ev) {
        $dt = $ev['datetime'];
        if ($dt) {
            $dayKey = $dt->format('Y-m-d');
            // Utilizziamo IntlDateFormatter per formattare la data in italiano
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

    // 5) Stampa la tabella con 4 colonne: Data | Ora | Evento | Località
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
        // Ordiniamo gli eventi del gruppo per orario ascendente
        usort($group['events'], function($a, $b) {
            if (!$a['datetime'] && !$b['datetime']) return 0;
            if (!$a['datetime']) return 1;
            if (!$b['datetime']) return -1;
            return $a['datetime']->getTimestamp() - $b['datetime']->getTimestamp();
        });
        foreach ($group['events'] as $ev) {
            $dt = $ev['datetime'];
            $timeStr = $dt ? $dt->format('H:i') : $ev['rawDate'];
            $desc = esc_html($ev['desc']);
            $loc  = esc_html(trim($ev['city'] . ' ' . $ev['state']));
            
            echo '<tr>';
            if ($firstRow) {
                echo '<td style="vertical-align: top;"><strong>' . esc_html($group['label']) . '</strong></td>';
                $firstRow = false;
            } else {
                echo '<td></td>';
            }
            echo '<td>' . esc_html($timeStr) . '</td>';
            echo '<td>' . $desc . '</td>';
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
 * Converte la data FedEx (es. "2024-12-27T11:20:00-06:00") in un formato leggibile.
 */
function parseFedexDate($str) {
    // Esempio: "2024-12-27T11:20:00-06:00"
    try {
        $dt = new DateTime($str);
        // Se vuoi un formato come "mercoledì, 25/12/24 01:19", puoi usare setlocale e strftime
        // ma dipende dalla locale del server. In alternativa, un formato semplice:
        return $dt->format('d/m/Y H:i');
    } catch (Exception $e) {
        // Se la data è invalida, restituiamo la stringa originale
        return $str;
    }
}

function getEarliestAndLatestDates($order_id) {
    // Recuperiamo TUTTI i date/time (array) di scanEvents_date
    $dates = get_tracking_order_meta($order_id, 'fedex_scanEvents_date', false);

    // Convertiamo in oggetti DateTime validi
    $dateTimes = [];
    foreach ($dates as $dateStr) {
        try {
            $dt = new DateTime($dateStr);
            $dateTimes[] = $dt;
        } catch (Exception $e) {
            // se la data non è valida, la ignoriamo
        }
    }

    // Se non abbiamo date valide, restituiamo [null, null]
    if (empty($dateTimes)) {
        return [null, null];
    }

    // Ordiniamo cronologicamente (asc)
    usort($dateTimes, function($a, $b) {
        return $a->getTimestamp() - $b->getTimestamp();
    });

    // earliest = primo elemento, latest = ultimo
    $earliest = $dateTimes[0];
    $latest   = $dateTimes[count($dateTimes) - 1];

    return [$earliest, $latest];
}

function extractDateAndTimes($order_id) {
    // 1) Recuperiamo i meta in forma di array multiplo
    $types     = get_tracking_order_meta($order_id, 'fedex_dateAndTimes_type', false);
    $dateTimes = get_tracking_order_meta($order_id, 'fedex_dateAndTimes_dateTime', false);

    // 2) Definiamo variabili inizialmente vuote
    $actual_delivery = '';
    $actual_pickup   = '';
    $ship            = '';
    // Se hai altri possibili type (es. ACTUAL_TENDER, SHIP, ecc.), aggiungi qui

    // 3) Iteriamo sugli indici
    $count = count($types); // assumiamo che "dateAndTimes_type" e "dateAndTimes_dateTime" abbiano la stessa lunghezza
    for ($i = 0; $i < $count; $i++) {
        $type = isset($types[$i]) ? $types[$i] : '';
        $dt   = isset($dateTimes[$i]) ? $dateTimes[$i] : '';

        // 4) In base al valore di $type, popola la variabile corrispondente
        switch ($type) {
            case 'ACTUAL_DELIVERY':
                $actual_delivery = $dt; 
                break;
            case 'ACTUAL_PICKUP':
                $actual_pickup   = $dt;
                break;
            case 'SHIP':
                $ship = $dt;
                break;
            // Se hai altri type come "ACTUAL_TENDER", ecc. li gestisci qui
        }
    }

    // 5) Ritorniamo i valori in un array (o come preferisci)
    return [
        'actual_delivery' => $actual_delivery,
        'actual_pickup'   => $actual_pickup,
        'ship'            => $ship
    ];
}


