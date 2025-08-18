<?php
/*
Plugin Name: Tracking Ordini
Description: Gestione ordini con campi personalizzati, stato e azioni di aggiornamento singolo o in bulk.
Version: 1.1
Author: [Il Tuo Nome]
License: GPLv2 or later
*/
// ==========================
// 1. ATTIVAZIONE DEL PLUGIN
// ==========================
register_activation_hook(__FILE__, 'tracking_plugin_activation');

/**
 * Crea o aggiorna la tabella personalizzata (se non esiste).
 */
    function tracking_plugin_activation() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'tracking_orders';
        $charset_collate = $wpdb->get_charset_collate();

        // Creazione tabella (se non esiste)
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id MEDIUMINT(9) NOT NULL AUTO_INCREMENT,
            cliente VARCHAR(255) NOT NULL,
            acquisto VARCHAR(255) NOT NULL,
            email VARCHAR(255) NOT NULL,
            tracking VARCHAR(255) NOT NULL,
            note TEXT,
            stato VARCHAR(255) DEFAULT 'Da Aggiornare',
            spedizioniere VARCHAR(50) DEFAULT 'Fedex',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            last_update DATETIME DEFAULT NULL,
            archived TINYINT(1) DEFAULT 0, /* Nuova colonna per l’archiviazione */
            PRIMARY KEY (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        // Se la colonna archived non esiste, la creiamo
        $column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table_name LIKE 'archived'");
        if (empty($column_exists)) {
            $wpdb->query("ALTER TABLE $table_name ADD COLUMN archived TINYINT(1) DEFAULT 0");
        }

        tracking_plugin_meta_install();
    }

    function tracking_plugin_meta_install() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'tracking_order_meta';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            meta_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id BIGINT(20) UNSIGNED NOT NULL,
            meta_key VARCHAR(255) NOT NULL,
            meta_value LONGTEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (meta_id),
            KEY order_id (order_id),
            KEY meta_key (meta_key)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

// 4. Inclusione file
require_once plugin_dir_path(__FILE__) . 'includes/admin-page.php';  // Gestione ordini
require_once plugin_dir_path(__FILE__) . 'includes/setting.php';      // Pagina "Setting"
require_once plugin_dir_path(__FILE__) . 'includes/archive.php'; 
require_once plugin_dir_path(__FILE__) . 'includes/api-couriers/fedex.php';
require_once plugin_dir_path(__FILE__) . 'includes/api-couriers/ups.php';
require_once plugin_dir_path(__FILE__) . 'includes/api-couriers/dhl.php';
require_once plugin_dir_path(__FILE__) . 'includes/api-couriers/tnt.php';
require_once plugin_dir_path(__FILE__) . 'includes/api-couriers/sda.php';     
require_once plugin_dir_path(__FILE__) . 'includes/order-details.php';
require_once plugin_dir_path(__FILE__) . 'includes/order-details-currier/ups-order-details.php'; 
require_once plugin_dir_path(__FILE__) . 'includes/order-details-currier/fedex-order-details.php';  



// ============================
// 2. AGGIUNTA MENU NELL'ADMIN
// ============================
// 2. Menu Principale
add_action('admin_menu', 'tracking_plugin_add_admin_menu');
function tracking_plugin_add_admin_menu() {
    // Voce di menu principale
    add_menu_page(
        'Tracking Ordini',
        'Tracking Ordini',
        'manage_options',
        'tracking-ordini',
        'tracking_plugin_admin_page',
        'dashicons-admin-site-alt3',
        25
    );

    add_submenu_page(
        'tracking-ordini',            // slug del menu genitore
        'Impostazioni Tracking',      // Titolo pagina
        'Setting',                    // Testo nel menu
        'manage_options',             // Capability
        'tracking-ordini-settings',   // Slug univoco
        'tracking_plugin_settings_page' // Funzione callback
    );

    add_submenu_page(
        'tracking-ordini',           // slug del menu principale
        'Archivio Ordini',           // Titolo pagina
        'Archivio',                  // Testo nel menu
        'manage_options',            // Capability
        'tracking-ordini-archivio',  // Slug univoco
        'tracking_plugin_archivio_page' // Funzione callback
    );

    add_submenu_page(
        null,
        'Dettagli Ordine',
        'Dettagli Ordine',
        'manage_options',
        'tracking-order-details',
        'tracking_order_details_page'
    );

    add_submenu_page(
        null,
        'UPS Auth Callback',
        'UPS Auth Callback',
        'manage_options',
        'ups-auth-callback',
        'ups_auth_callback_page'
    );
}

// Funzione per enqueuare lo stile
function tracking_app_enqueue_styles() {
    // Carica il file CSS dalla cartella asset/css relative al file corrente
    wp_enqueue_style(
        'tracking-app-style', // Handle del file CSS
        plugins_url('asset/css/style.css', __FILE__), // URL del file CSS
        array(), // Dipendenze (nessuna in questo caso)
        '1.0.0', // Versione
        'all' // Media
    );
}
// Aggancia l'enqueue all'azione admin_enqueue_scripts
add_action('admin_enqueue_scripts', 'tracking_app_enqueue_styles');

// Icone dashicons in admin
add_action('admin_enqueue_scripts', function(){
    wp_enqueue_style('dashicons');
});
function tracking_plugin_enqueue_scripts() {
    // Carica i CSS
    wp_enqueue_style('datatables-css', 'https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css', array(), '1.13.4', 'all');
    wp_enqueue_style('datatables-buttons-css', 'https://cdn.datatables.net/buttons/2.3.6/css/buttons.dataTables.min.css', array(), '2.3.6', 'all');
    //wp_enqueue_style('bootstrap-css', 'https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/css/bootstrap.min.css' , array(), '3.3.7', 'all');
    //wp_enqueue_style('datatables-bootstrap-css', 'https://cdn.datatables.net/2.2.2/css/dataTables.bootstrap.css' , array(), '2.2.2', 'all');

    // Assicuriamoci che jQuery sia registrato
    wp_enqueue_script('jquery');

    // Includi i file JavaScript di DataTables (versione 1.13.4 e i pulsanti)
    wp_enqueue_script('datatables-js', 'https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js', array('jquery'), '1.13.4', true);
    wp_enqueue_script('datatables-buttons-js', 'https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js', array('jquery', 'datatables-js'), '2.3.6', true);
    wp_enqueue_script('buttons-flash-js', 'https://cdn.datatables.net/buttons/2.3.6/js/buttons.flash.min.js', array('jquery', 'datatables-js'), '2.3.6', true);
    wp_enqueue_script('jszip-js', 'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js', array(), '3.10.1', true);
    wp_enqueue_script('pdfmake-js', 'https://cdn.rawgit.com/bpampuch/pdfmake/0.1.68/build/pdfmake.min.js', array(), '0.1.68', true);
    wp_enqueue_script('vfs_fonts-js', 'https://cdn.rawgit.com/bpampuch/pdfmake/0.1.68/build/vfs_fonts.js', array('pdfmake-js'), '0.1.68', true);
    wp_enqueue_script('buttons-html5-js', 'https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js', array('jquery', 'datatables-js'), '2.3.6', true);
    wp_enqueue_script('buttons-print-js', 'https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js', array('jquery', 'datatables-js'), '2.3.6', true);

    // Includi Bootstrap JS
    //wp_enqueue_script('bootstrap-js', 'https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js', array('jquery'), '3.3.7', true);
    // Includi DataTables 2.2.2 e l'integrazione Bootstrap (già inclusi i CSS sopra)
   // wp_enqueue_script('datatables-old-js', 'https://cdn.datatables.net/2.2.2/js/dataTables.js', array('jquery'), '2.2.2', true);
    //wp_enqueue_script('datatables-bootstrap-js', 'https://cdn.datatables.net/2.2.2/js/dataTables.bootstrap.js', array('jquery', 'datatables-old-js'), '2.2.2', true);
}
add_action('admin_enqueue_scripts', 'tracking_plugin_enqueue_scripts');



/* 
/   Funzioni Globali
/
*/

function check_label_status($order) {
    $icon_error   = '❌';
    $icon_success = '✅';
    $icon_other   = '🚚';

    // Configurazione per ciascun corriere:
    // - 'error' => se l'errore va verificato per uguaglianza;
    // - 'error_prefix' => se l'errore va verificato controllando l'inizio della stringa;
    // - 'delivered' => valore esatto che indica consegna.
    // - 'error_message' => messaggio da mostrare in caso d’errore.
    $config = [
        'Fedex' => [
            'error_prefix'  => 'Errore',
            'delivered'     => 'Delivered (Delivered)',
            'error_message' => 'Numero tracking non valido'
        ],
        'UPS' => [
            'error'         => 'Tracking Information Not Found',
            'delivered'     => 'CONSEGNATO',
            'error_message' => 'Numero tracking non valido'
        ],
        'DHL' => [
            'error_prefix'  => 'Errore DHL',
            'delivered'     => 'Delivered',
            'error_message' => 'Numero tracking non valido'
        ],
        'TNT' => [
            'error_prefix'  => 'Errore TNT',
            'delivered'     => 'Spedizione consegnata',
            'error_message' => 'Numero tracking non valido'
        ],
        'SDA' => [
            'error_prefix'  => 'Errore SDA',
            'delivered'     => '5',
            'error_message' => 'Numero tracking non valido'
        ]
    ];

    $carrier = $order->spedizioniere;
    $status  = $order->stato;

    if (!isset($config[$carrier])) {
        return 'Corriere non gestito';
    }

    $conf = $config[$carrier];

    // Verifica l'eventuale presenza di errore
    if (isset($conf['error'])) {
        if ($status === $conf['error']) {
            return $icon_error . ' ' . $conf['error_message'];
        }
    } elseif (isset($conf['error_prefix'])) {
        if (stripos($status, $conf['error_prefix']) === 0) {
            return $icon_error . ' ' . $conf['error_message'];
        }
    }

    // Match "delivered"/"consegnato" ovunque nella stringa (tutti i corrieri)
    $status_lower = strtolower($status);
    if (strpos($status_lower, 'delivered') !== false || strpos($status_lower, 'consegnato') !== false) {
        return $icon_success . ' Consegnato</br><a href="?page=tracking-order-details&id='.$order->id.'">Dettagli Ordine</a>';
    }
    // Fallback legacy: confronto puntuale per corriere
    if (isset($conf['delivered']) && $status === $conf['delivered']) {
        return $icon_success . ' Consegnato</br><a href="?page=tracking-order-details&id='.$order->id.'">Dettagli Ordine</a>';
    }

    // Altrimenti, restituisce lo stato con icona generica
    return $icon_other . ' ' . esc_html($status).'</br><a href="?page=tracking-order-details&id='.$order->id.'">Dettagli Ordine</a>';
}