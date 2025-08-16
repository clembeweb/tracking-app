<?php
/**
 * File: order-details.php
 * Wrapper per visualizzare i dettagli dell'ordine.
 * In base al campo "spedizioniere" (nella tabella tracking_orders) viene incluso il template dedicato.
 */
function tracking_order_details_page(){
    // Assicuriamoci che le funzioni pluggable siano disponibili
    if ( ! function_exists('wp_get_current_user') ) {
        require_once( ABSPATH . WPINC . '/pluggable.php' );
    }

    // Controllo dei permessi
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Recupera l'ID ordine dalla query string
    $order_id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
    if ( ! $order_id ) {
        echo "<div class='wrap'><h1>Dettagli Ordine</h1><p>Nessun ID ordine specificato.</p></div>";
        return;
    }

    // Recupera il campo "spedizioniere" dalla tabella tracking_orders
    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_orders';
    $order_row = $wpdb->get_row( $wpdb->prepare( "SELECT spedizioniere FROM $table_name WHERE id = %d", $order_id ) );
    $carrier = $order_row ? $order_row->spedizioniere : '';

    // Confrontiamo in modo case-insensitive il valore del corriere
    $carrier = strtoupper( trim( $carrier ) );

    // Percorso base dei template dei corrieri
    $template_path = plugin_dir_path( __FILE__ ) . 'order-details-currier/';

    switch ( $carrier ) {
        case 'UPS':
            require_once $template_path . 'ups-order-details.php';
            tracking_order_details_page_ups();
            break;
        case 'FEDEX':
            require_once $template_path . 'fedex-order-details.php';
            tracking_order_details_page_fedex();
            break;
        case 'DHL':
            require_once $template_path . 'dhl-order-details.php';
            tracking_order_details_page_dhl();
            break;
        case 'SDA':
            require_once $template_path . 'sda-order-details.php';
            tracking_order_details_page_sda();
            break;
        case 'TNT':
            require_once $template_path . 'tnt-order-details.php';
            tracking_order_details_page_tnt();
            break;
        default:
            echo "<div class='wrap'><h1>Dettagli Ordine</h1><p>Corriere non supportato: " . esc_html($carrier) . "</p></div>";
            break;
    }
}

/**
 * Converte una data ISO in un formato italiano es: "23 Dicembre 2024 16:58".
 * Richiede che il server abbia installato la locale it_IT.UTF-8.
 */
function formatItalianDate($isoString) {
    try {
        // Crea l'oggetto DateTime dalla stringa ISO
        $dt = new DateTime($isoString);
        // Imposta il fuso orario a Europe/Rome
        $dt->setTimezone(new DateTimeZone("Europe/Rome"));
        // Usa IntlDateFormatter per ottenere il formato desiderato:
        // "dd MMMM yyyy HH:mm" => ad es. "23 Dicembre 2024 16:58"
        $formatter = new IntlDateFormatter(
            'it_IT',
            IntlDateFormatter::NONE,
            IntlDateFormatter::SHORT,
            'Europe/Rome',
            IntlDateFormatter::GREGORIAN,
            "dd MMMM yyyy"
        );
        $formatted = $formatter->format($dt);
        // Se il mese è in minuscolo, puoi forzare la prima lettera maiuscola
        // (ad es. "dicembre" → "Dicembre")
        $formatted = preg_replace_callback('/\b(\p{L})/u', function ($matches) {
            return mb_strtoupper($matches[1]);
        }, $formatted);
        return $formatted;
    } catch (Exception $e) {
        return $isoString;
    }
}