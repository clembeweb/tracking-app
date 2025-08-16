<?php
/**
 * File: dhl-order-details.php
 * Percorso: wp-content/plugins/tracking-app/includes/order-details-currier/dhl-order-details.php
 *
 * Visualizza i dettagli dell'ordine per DHL estraendo i meta dati dalla tabella jfm_tracking_order_meta.
 */

/**
 * Funzione principale per visualizzare i dettagli ordine DHL.
 */
function tracking_order_details_page_dhl() {
    global $wpdb;
    // Assicuriamoci di avere le funzioni pluggable (per es. current_user_can)
    if (!function_exists('wp_get_current_user')) {
        require_once(ABSPATH . WPINC . '/pluggable.php');
    }

    // Controlla i permessi
    if (!current_user_can('manage_options')) {
        return;
    }

    // Recupera l'ID ordine dalla query string
    $order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if (!$order_id) {
        echo "<div class='wrap'><h1>Dettagli Ordine DHL</h1><p>Nessun ID ordine specificato.</p></div>";
        return;
    }
    $table_name = $wpdb->prefix . 'tracking_orders';
    $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $order_id));
    
    // Estrai i meta dati DHL principali
    $dhl_id            = $order->tracking;
    $service           = get_tracking_order_meta($order_id, 'dhl_service', true);
    $origin_country    = get_tracking_order_meta($order_id, 'dhl_origin_address_countryCode', true);
    $origin_locality   = get_tracking_order_meta($order_id, 'dhl_origin_address_addressLocality', true);
    $destination_country = get_tracking_order_meta($order_id, 'dhl_destination_address_countryCode', true);
    $destination_locality = get_tracking_order_meta($order_id, 'dhl_destination_address_addressLocality', true);
    $status_timestamp  = get_tracking_order_meta($order_id, 'dhl_status_timestamp', true);
    $status_country    = get_tracking_order_meta($order_id, 'dhl_status_location_address_countryCode', true);
    $status_locality   = get_tracking_order_meta($order_id, 'dhl_status_location_address_addressLocality', true);
    $status_code       = get_tracking_order_meta($order_id, 'dhl_status_statusCode', true);
    $status_desc       = get_tracking_order_meta($order_id, 'dhl_status_description', true);
    $carrier_type      = get_tracking_order_meta($order_id, 'dhl_details_carrier_@type', true);
    $carrier_org       = get_tracking_order_meta($order_id, 'dhl_details_carrier_organizationName', true);
    $product_name      = get_tracking_order_meta($order_id, 'dhl_details_product_productName', true);


    // Per le referenze, raccogliamo eventuali valori (si assume che esistano in forma multipla)
    $ref_numbers = get_tracking_order_meta($order_id, 'dhl_details_references_number', false);
    $ref_types   = get_tracking_order_meta($order_id, 'dhl_details_references_type', false);

    $references_display = '';
    if (!empty($ref_numbers) && !empty($ref_types) && is_array($ref_numbers) && is_array($ref_types)) {
        $count = min(count($ref_numbers), count($ref_types));
        for ($i = 0; $i < $count; $i++) {
            if ($i > 0) $references_display .= " / ";
            $references_display .= $ref_types[$i] . ": " . $ref_numbers[$i];
        }
    }

    // Visualizza l'overview in una sezione
    echo "<div class='wrap'>";
    echo "<h1>Dettagli Ordine DHL #$dhl_id</h1>";
    echo "<p><a href='javascript:history.back()' class='button'>Torna Indietro</a></p>";
    echo "<div class='order-container' style='display: flex; gap: 20px; flex-wrap: wrap;'>";
    // Colonna 1: Dettagli principali
    echo "<div class='order-details' style='flex: 1; min-width: 400px;'>";
    echo "<h2>&#x1F4E6; Shipping Overview</h2>";
    echo "<table class='wp-list-table widefat fixed striped'>";
    echo "<tbody>";
    echo "<tr><td><strong>Tracking Number</strong></td><td>" . esc_html($dhl_id) . "</td></tr>";
    echo "<tr><td><strong>Service</strong></td><td>" . esc_html($service) . "</td></tr>";
    echo "<tr><td><strong>Origine</strong></td><td>" . esc_html($origin_locality . ', ' . $origin_country) . "</td></tr>";
    echo "<tr><td><strong>Destinazione</strong></td><td>" . esc_html($destination_locality . ', ' . $destination_country) . "</td></tr>";
    echo "<tr><td><strong>Status Time</strong></td><td>" . esc_html($status_timestamp) . "</td></tr>";
    echo "<tr><td><strong>Status</strong></td><td>" . esc_html($status_code) . " - " . esc_html($status_desc) . "</td></tr>";
    //echo "<tr><td><strong>Carrier</strong></td><td>" . esc_html($carrier_org) . " (" . esc_html($carrier_type) . ")</td></tr>";
    //echo "<tr><td><strong>Product</strong></td><td>" . esc_html($product_name) . "</td></tr>";
    //echo "<tr><td><strong>References</strong></td><td>" . esc_html($references_display) . "</td></tr>";
    echo "</tbody>";
    echo "</table>";
    display_dhl_nick_details($order_id); 
    echo "</div>"; // fine colonna dettagli

    // Colonna 2: Timeline degli eventi DHL
    echo "<div class='order-timeline' style='flex: 1; min-width: 400px;'>";
    printScanEventsTimeline_dhl($order_id);
    echo "</div>";
    echo "</div>"; // fine order-container
    echo "</div>"; // fine wrap
}

/**
 * Stampa la timeline degli eventi DHL raggruppati per giorno.
 * Estrae i meta dati con prefisso "dhl_events_".
 */
function printScanEventsTimeline_dhl($order_id) {
    // Recupera i meta per gli eventi DHL
    $dates = get_tracking_order_meta($order_id, 'dhl_events_timestamp', false);
    $descriptions = get_tracking_order_meta($order_id, 'dhl_events_description', false);
    $cities = get_tracking_order_meta($order_id, 'dhl_events_location_address_addressLocality', false);
    $countries = get_tracking_order_meta($order_id, 'dhl_events_location_address_countryCode', false);
    $statusCodes = get_tracking_order_meta($order_id, 'dhl_events_statusCode', false);

    // Costruiamo un array di eventi
    $events = [];
    $count = count($dates);
    for ($i = 0; $i < $count; $i++) {
        $dateStr = isset($dates[$i]) ? $dates[$i] : '';
        $desc = isset($descriptions[$i]) ? $descriptions[$i] : '';
        $city = isset($cities[$i]) ? $cities[$i] : '';
        $country = isset($countries[$i]) ? $countries[$i] : '';
        $statusCode = isset($statusCodes[$i]) ? $statusCodes[$i] : '';

        try {
            $dt = new DateTime($dateStr);
        } catch (Exception $e) {
            $dt = null;
        }

        $events[] = [
            'rawDate'  => $dateStr,
            'desc'     => $desc,
            'city'     => $city,
            'country'  => $country,
            'statusCode' => $statusCode,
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

    // Stampa la timeline in formato tabellare (4 colonne: Data, Ora, Evento, Località)
    echo '<h2>Storico eventi DHL</h2>';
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
        // Ordina gli eventi del gruppo per orario ascendente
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
            $loc = esc_html(trim($ev['city'] . ', ' . $ev['country']));
            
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
        echo '<tr><td colspan="4">Nessun evento di tracking DHL.</td></tr>';
    }
    echo '</tbody>';
    echo '</table>';
}

/**
 * Stampa la sezione "Dettagli del collo" per DHL.
 * Estrae i meta dati dai campi della tabella jfm_tracking_order_meta utilizzando il prefisso "dhl_details_".
 */
function display_dhl_nick_details($order_id) {
    // Estrarre il peso e l'unità di misura per DHL
    $weightValues = get_tracking_order_meta($order_id, 'dhl_details_weight_value', false);
    $weightUnits  = get_tracking_order_meta($order_id, 'dhl_details_weight_unitText', false);
    $total_pieces      = get_tracking_order_meta($order_id, 'dhl_details_totalNumberOfPieces', true);
    $weight_value      = get_tracking_order_meta($order_id, 'dhl_details_weight_value', true);
    $weight_unit       = get_tracking_order_meta($order_id, 'dhl_details_weight_unitText', true);
    $volume_value      = get_tracking_order_meta($order_id, 'dhl_details_volume_value', true);
    $volume_unit       = get_tracking_order_meta($order_id, 'dhl_details_volume_unitText', true);

    // Costruisce una stringa per il peso (es. "23321,46 KGM")
    $weightDisplay = '';
    $countWeightValues = count($weightValues);
    for ($i = 0; $i < $countWeightValues; $i++) {
        $val  = isset($weightValues[$i]) ? $weightValues[$i] : '';
        $unit = isset($weightUnits[$i]) ? $weightUnits[$i] : '';
        // Sostituisce il punto decimale con la virgola (opzionale)
        $val = str_replace('.', ',', $val);
        if ($i > 0) {
            $weightDisplay .= ' / ';
        }
        $weightDisplay .= $val . ' ' . $unit;
    }

    // Le dimensioni non sono presenti nella risposta DHL (almeno nell'esempio attuale)
    // In alternativa, se in futuro fossero disponibili, qui potresti estrarle.
    $dimDisplay = 'N/D';

    // Totale colli: estraiamo dal meta key "dhl_details_totalNumberOfPieces"
    $totalPackages = get_tracking_order_meta($order_id, 'dhl_details_totalNumberOfPieces', true);

    // Il peso complessivo (per questo esempio si usa lo stesso valore del peso)
    $weightTotalDisplay = $weightDisplay;

    // Imballaggio: proviamo a recuperarlo (se non presente, impostiamo "N/D")
    $packaging = get_tracking_order_meta($order_id, 'dhl_details_packagingDescription_description', true);
    if (!$packaging) {
        $packaging = 'N/D';
    }

    // Stampa la tabella "Dettagli del collo" per DHL
    echo "<h2>Dettagli del collo</h2>";
    echo "<table class='wp-list-table widefat fixed striped'>";
    echo "<tbody>";
    echo "<tr>";
    echo "<td><strong>PESO</strong></td>";
    echo "<td>" . esc_html($weight_value . ' ' . $weight_unit) . "</td>";
    echo "</tr>";
    echo "<tr>";
    echo "<td><strong>VOLUME</strong></td>";
    echo "<td>" . esc_html($volume_value . ' ' . $volume_unit) . "</td>";
    echo "</tr>";
    echo "<tr>";
    echo "<td><strong>TOTALE COLLI</strong></td>";
    echo "<td>" . esc_html($totalPackages) . "</td>";
    echo "</tr>";
    echo "<tr>";
    echo "<td><strong>PESO COMPLESSIVO DELLA SPEDIZIONE</strong></td>";
    echo "<td>" . esc_html($weightTotalDisplay) . "</td>";
    echo "</tr>";
    echo "</tbody>";
    echo "</table>";
}
