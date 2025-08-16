<?php
/**
 * Mostra la pagina dettagli ordine per TNT.
 */
function tracking_order_details_page_tnt() {
    // 1) Controllo permessi
    if (!current_user_can('manage_options')) {
        return;
    }

    // 2) Recupera l'ID ordine da GET
    $order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if (!$order_id) {
        echo "<div class='wrap'><h1>Dettagli Ordine TNT</h1><p>Nessun ID ordine specificato.</p></div>";
        return;
    }

    // 3) Recupera i dati principali dai meta TNT
    $trackingNumber = get_tracking_order_meta($order_id, 'tnt_Consignment_ConNo', true);
    $senderTown     = get_tracking_order_meta($order_id, 'tnt_Consignment_SenderDetails_SendTown', true);
    $receiverTown   = get_tracking_order_meta($order_id, 'tnt_Consignment_ReceiverDetails_RcvTown', true);
    $deliveredTo    = get_tracking_order_meta($order_id, 'tnt_Consignment_ReceiverDetails_DestinationDepot_@text', true);
    
    // 4) Per le date usiamo gli eventi TNT (StatusDetails):
// Estrazione dinamica degli eventi TNT tramite while
    $events = array();
    $i = 0;
    while (($date = get_tracking_order_meta($order_id, "tnt_Consignment_StatusDetails_{$i}_StatusDate", true)) !== false && $date !== '') {
        $time = get_tracking_order_meta($order_id, "tnt_Consignment_StatusDetails_{$i}_StatusTime", true);
        $dt = DateTime::createFromFormat('d/m/Y H:i', $date . ' ' . $time);
        if ($dt) {
            $events[] = array(
                'date'     => $date,
                'time'     => $time,
                'datetime' => $dt
            );
        }
        $i++;
    }

    if (!empty($events)) {
        // Ordina gli eventi in ordine cronologico crescente
        usort($events, function($a, $b) {
            return $a['datetime'] <=> $b['datetime'];
        });

        // Il primo evento corrisponde alla data "spedito"
        $shippedData = $events[0];
        // L'ultimo evento corrisponde alla data "consegnato"
        $deliveredData = end($events);

        $formattedShipped = esc_html($shippedData['date'] . ' ' . $shippedData['time']);
        $formattedDelivered = esc_html($deliveredData['date'] . ' ' . $deliveredData['time']);
    } else {
        $formattedShipped = 'Non disponibile';
        $formattedDelivered = 'Non disponibile';
    }

    //$formattedShipped = formatItalianDate($formattedShipped);
    //$formattedDelivered = formatItalianDate($formattedDelivered);

    // 5) Output della pagina TNT (layout a due colonne: Overview e Timeline)
    echo "<h1>Dettagli Ordine TNT #$trackingNumber</h1>";
    echo "<p><a href='javascript:history.back()' class='button'>Torna Indietro</a></p>";
    echo '<div class="order-container">';

        // Colonna 1: Shipping Overview TNT
        echo "<div class='order-details'>";
            echo "<h2>&#x1F4E6; Shipping Overview</h2>";
            echo "<table class='wp-list-table widefat fixed striped'>";
            echo "<tbody>";

                echo "<tr>";
                    echo "<td><strong>Tracking Number</strong></td>";
                    echo "<td>" . esc_html($trackingNumber) . "</td>";
                echo "</tr>";

                echo "<tr>";
                    echo "<td><strong>Da</strong></td>";
                    echo "<td>" . esc_html($senderTown) . "</td>";
                echo "</tr>";

                echo "<tr>";
                    echo "<td><strong>A</strong></td>";
                    echo "<td>" . esc_html($receiverTown) . "</td>";
                echo "</tr>";

                echo "<tr>";
                    echo "<td><strong>Delivered To</strong></td>";
                    echo "<td>" . esc_html($deliveredTo) . "</td>";
                echo "</tr>";

                echo "<tr>";
                    echo "<td><strong>Spedito il</strong></td>";
                    echo "<td>" . $formattedShipped . "</td>";
                echo "</tr>";

                echo "<tr>";
                    echo "<td><strong>Consegnato il</strong></td>";
                    echo "<td>" . $formattedDelivered . "</td>";
                echo "</tr>";

            echo "</tbody>";
            echo "</table>";

            // Dati aggiuntivi TNT (Nick Details)
            //display_tnt_nick_details($order_id);
        echo "</div>"; // .order-details

        // Colonna 2: Timeline eventi TNT
        echo "<div class='order-timeline'>";
            printScanEventsTimelineTNT($order_id);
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
}


/**
 * Visualizza i dettagli extra specifici per TNT,
 * ad es. Origin Depot, Consignment Date, Scheduled, ServiceType, CollectionName, etc.
 */
function display_tnt_nick_details($order_id) {
    // Recupera alcuni campi extra dalla tabella meta TNT
    $originDepot      = get_tracking_order_meta($order_id, 'tnt_Consignment_OriginDepot', true);
    $consignmentDate  = get_tracking_order_meta($order_id, 'tnt_Consignment_ConsignmentDate', true);
    $scheduled        = get_tracking_order_meta($order_id, 'tnt_Consignment_Scheduled', true);
    $serviceType      = get_tracking_order_meta($order_id, 'tnt_Consignment_ConsignmentDetails_ServiceType', true);
    $collectionName   = get_tracking_order_meta($order_id, 'tnt_Consignment_CollectionName', true);

    echo "<h3>Dettagli Aggiuntivi</h3>";
    echo "<table class='wp-list-table widefat fixed striped'>";
    echo "<tbody>";

    echo "<tr>";
        echo "<td><strong>Origin Depot</strong></td>";
        echo "<td>" . esc_html($originDepot) . "</td>";
    echo "</tr>";

    echo "<tr>";
        echo "<td><strong>Consignment Date</strong></td>";
        echo "<td>" . esc_html($consignmentDate) . "</td>";
    echo "</tr>";

    echo "<tr>";
        echo "<td><strong>Scheduled</strong></td>";
        echo "<td>" . esc_html($scheduled) . "</td>";
    echo "</tr>";

    echo "<tr>";
        echo "<td><strong>Service Type</strong></td>";
        echo "<td>" . esc_html($serviceType) . "</td>";
    echo "</tr>";

    echo "<tr>";
        echo "<td><strong>Collection Name</strong></td>";
        echo "<td>" . esc_html($collectionName) . "</td>";
    echo "</tr>";

    echo "</tbody>";
    echo "</table>";
}


/**
 * Visualizza la timeline degli eventi TNT iterando sui blocchi tnt_Consignment_StatusDetails.
 * La funzione cerca tutti gli indici (ad es. da 0 a 10) in cui esiste un evento e li ordina in ordine cronologico.
 */
function printScanEventsTimelineTNT($order_id) {
    $events = array();
    $i = 0;
    // Itera finché troviamo un evento con StatusDate valido
    while (($date = get_tracking_order_meta($order_id, "tnt_Consignment_StatusDetails_{$i}_StatusDate", true)) !== false && $date !== '') {
        $time        = get_tracking_order_meta($order_id, "tnt_Consignment_StatusDetails_{$i}_StatusTime", true);
        $description = get_tracking_order_meta($order_id, "tnt_Consignment_StatusDetails_{$i}_StatusDescription", true);
        $depot       = get_tracking_order_meta($order_id, "tnt_Consignment_StatusDetails_{$i}_Depot_@text", true);

        $dt = DateTime::createFromFormat('d/m/Y H:i', $date . ' ' . $time);
        if ($dt) {
            $events[] = array(
                'datetime'    => $dt,
                'description' => $description,
                'depot'       => $depot
            );
        }
        $i++;
    }

    // Ordina gli eventi in ordine cronologico crescente
    usort($events, function($a, $b) {
        return $a['datetime'] <=> $b['datetime'];
    });

    echo "<h3>Storico movimenti</h3>";
    echo "<table class='wp-list-table widefat fixed striped'>";
    echo "<thead>
            <tr>
                <th>Data</th>
                <th>Ora</th>
                <th>Evento</th>
                <th>Località</th>
            </tr>
          </thead>";
    echo "<tbody>";

    if (empty($events)) {
        echo "<tr><td colspan='4'>Nessun evento disponibile</td></tr>";
    } else {
        $lastDateLabel = '';
        foreach ($events as $event) {
            $dt = $event['datetime'];
            $dow = getItalianDayName($dt); // Funzione helper per tradurre 'Mon','Tue', ecc.
            // Formattazione: ad es. "Giovedì, 03/04/25"
            $currentDateLabel = $dow . ", " . $dt->format('d/m/y');
            $oraITA  = $dt->format('H:i');

            echo "<tr>";
                // Mostra la data solo se diversa dal gruppo precedente
                if ($currentDateLabel !== $lastDateLabel) {
                    echo "<td>" . esc_html($currentDateLabel) . "</td>";
                    $lastDateLabel = $currentDateLabel;
                } else {
                    echo "<td></td>";
                }
                echo "<td>" . esc_html($oraITA) . "</td>";
                echo "<td>" . esc_html($event['description']) . "</td>";
                echo "<td>" . esc_html($event['depot']) . "</td>";
            echo "</tr>";
        }
    }

    echo "</tbody>";
    echo "</table>";
}

/**
 * Restituisce il nome del giorno in italiano partendo dall'oggetto DateTime.
 */
function getItalianDayName(DateTime $dt) {
    static $map = [
        'Mon' => 'Lunedì',
        'Tue' => 'Martedì',
        'Wed' => 'Mercoledì',
        'Thu' => 'Giovedì',
        'Fri' => 'Venerdì',
        'Sat' => 'Sabato',
        'Sun' => 'Domenica',
    ];
    $engDay = $dt->format('D'); // ad es. 'Mon'
    return isset($map[$engDay]) ? $map[$engDay] : $engDay;
}

