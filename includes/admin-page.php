<?php

/**
 * File che contiene la logica dell’interfaccia di amministrazione.
 */

// 1. Includiamo le funzioni per le API FedEx (adatta il percorso in base alla tua struttura)
require_once __DIR__ . '/api-couriers/fedex.php';

/**
 * Callback per la pagina di amministrazione "Tracking Ordini".
 */
function tracking_plugin_admin_page() {
    // Verifica permessi
    if (!current_user_can('manage_options')) {
        return;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_orders';

    // ====================
    // SALVATAGGIO NUOVO ORDINE
    // ====================
    if (isset($_POST['tracking_plugin_save'])) {
        $cliente       = sanitize_text_field($_POST['cliente']);
        $acquisto      = sanitize_text_field($_POST['acquisto']);
        $email         = sanitize_email($_POST['email']);
        $tracking      = sanitize_text_field($_POST['tracking']);
        $spedizioniere = sanitize_text_field($_POST['spedizioniere']); // Nuovo campo
        $note          = sanitize_textarea_field($_POST['note']);

        $wpdb->insert($table_name, [
            'cliente'       => $cliente,
            'acquisto'      => $acquisto,
            'email'         => $email,
            'tracking'      => $tracking,
            'spedizioniere' => $spedizioniere,
            'note'          => $note,
            'stato'         => 'Da Aggiornare'
        ]);

        echo '<div class="updated notice"><p>Ordine salvato correttamente.</p></div>';
    }
    
    // ====================
    // SALVA MODIFICHE INLINE ORDINE
    // ====================

    if (isset($_POST['save_row'])) {
        $id = intval($_POST['save_row']); // L'ID della riga su cui è stato cliccato "Salva"

        // Recupera i valori dai campi
        $new_cliente       = sanitize_text_field($_POST['cliente'][$id]);
        $new_acquisto      = sanitize_text_field($_POST['acquisto'][$id]);
        $new_email         = sanitize_email($_POST['email'][$id]);
        $new_tracking      = sanitize_text_field($_POST['tracking'][$id]);
        $new_spedizioniere = sanitize_text_field($_POST['spedizioniere'][$id]);
        $new_note          = sanitize_textarea_field($_POST['note'][$id]);

        // Aggiorna nel DB
        $wpdb->update(
            $table_name,
            [
                'cliente'       => $new_cliente,
                'acquisto'      => $new_acquisto,
                'email'         => $new_email,
                'tracking'      => $new_tracking,
                'spedizioniere' => $new_spedizioniere,
                'note'          => $new_note
                // NON tocchiamo 'stato' e 'last_update' qui, a meno che non vogliamo resettarli
            ],
            ['id' => $id]
        );

        echo '<div class="updated notice"><p>Ordine ID ' . $id . ' aggiornato correttamente.</p></div>';
    }



    // ====================
    // Archiviazione ORDINE SINGOLO
    // ====================
    if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
        $id = intval($_GET['id']);
        // Invece di $wpdb->delete(...), facciamo:
        $wpdb->update($table_name, ['archived' => 1], ['id' => $id]);
        echo '<div class="updated notice"><p>Ordine archiviato correttamente.</p></div>';
    }


    // ====================
    // AGGIORNA STATO SINGOLO (CHIAMATA API CORRIERE)
    // ====================
    if (isset($_GET['action']) && $_GET['action'] === 'update' && isset($_GET['id'])) {
        $id = intval($_GET['id']);
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $id));
        if (!$order) {
            echo '<div class="error notice"><p>Ordine non trovato.</p></div>';
        } else {
            $status_result = '';

            // Verifichiamo quale corriere è impostato per questo ordine
            switch ($order->spedizioniere) {
                case 'Fedex':
                    $status_result = fedex_track_by_number($order->tracking, $order->id);
                    break;

                case 'UPS':
                    // Esempio di placeholder
                    // $status_result = ups_track_by_number($order->tracking);
                    $status_result = ups_track_by_number($order->tracking, $order->id);
                    break;

                case 'DHL':
                    // Esempio di placeholder
                    // $status_result = dhl_track_by_number($order->tracking);
                    $status_result = dhl_track_by_number($order->tracking, $order->id);
                    break;
                case 'TNT':
                    // Esempio di placeholder
                    // $status_result = dhl_track_by_number($order->tracking);
                    $status_result = tnt_track_by_number($order->tracking, $order->id);
                    break;
                case 'SDA':
                    // Esempio di placeholder
                    // $status_result = dhl_track_by_number($order->tracking);
                    $status_result = sda_track_by_number($order->tracking, $order->id);
                    break;

                default:
                    // Corriere non gestito
                    $status_result = 'Corriere non gestito';
                    break;
            }

            // Se la funzione di tracking (o il placeholder) restituisce un valore
            if ($status_result) {
                // Aggiorniamo stato + last_update
                $wpdb->update($table_name, [
                    'stato'       => sanitize_text_field($status_result),
                    'last_update' => current_time('mysql') // data/ora WP
                ], ['id' => $id]);

                echo '<div class="updated notice"><p>Stato aggiornato a: ' . esc_html($status_result) . '</p></div>';
            } else {
                echo '<div class="error notice"><p>Errore durante l\'aggiornamento dello stato.</p></div>';
            }
        }
    }




// ====================
// AGGIORNAMENTO STATO IN BULK
// ====================
if (isset($_POST['bulk_update']) && !empty($_POST['order_ids'])) {
    $order_ids = array_map('intval', $_POST['order_ids']);

    foreach ($order_ids as $oid) {
        // Recuperiamo i dati dell'ordine
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $oid));

        if ($order) {
            // In base a spedizioniere, chiamiamo la funzione corretta
            $status_result = '';
            switch ($order->spedizioniere) {
                case 'Fedex':
                    $status_result = fedex_track_by_number($order->tracking, $order->id);
                    break;
                case 'UPS':
                    // $status_result = ups_track_by_number($order->tracking);
                    // placeholder
                    $status_result = ups_track_by_number($order->tracking, $order->id);
                    break;
                case 'DHL':
                    // Esempio di placeholder
                    // $status_result = dhl_track_by_number($order->tracking);
                    $status_result = dhl_track_by_number($order->tracking, $order->id);
                    break;
                case 'TNT':
                    // Esempio di placeholder
                    // $status_result = dhl_track_by_number($order->tracking);
                    $status_result = tnt_track_by_number($order->tracking, $order->id);
                    break;
                case 'SDA':
                    // Esempio di placeholder
                    // $status_result = dhl_track_by_number($order->tracking);
                    $status_result = sda_track_by_number($order->tracking, $order->id);
                    break;
            }

            // Se otteniamo un risultato
         if ($status_result) {
                $wpdb->update($table_name, [
                    'stato'       => sanitize_text_field($status_result),
                    'last_update' => current_time('mysql')
                ], ['id' => $oid]);
            } else {
                $wpdb->update($table_name, [
                    'stato'       => 'Errore chiamata API',
                    'last_update' => current_time('mysql')
                ], ['id' => $oid]);
            }
        }
    }

    echo '<div class="updated notice"><p>Stato di tutti gli ordini selezionati aggiornato.</p></div>';
}


    // ====================
    // RECUPERO ORDINI
    // ====================
    $orders = $wpdb->get_results("SELECT * FROM $table_name WHERE archived = 0 ORDER BY created_at ASC");
    ?>

    <div class="wrap">
        <h1>Absolute Tracking Ordini</h1>

        <!-- TABELLA ORDINI SALVATI (con form per bulk update e salvataggio singolo riga) -->
        <div class="header-wrapper">
            <h2>Ordini Inseriti</h2>
			<button class="accordion-button button button-primary" style="margin-bottom:30px">&#43; Inserisci Nuovo Ordine</button>
       <!-- 3) Accordion per INSERIRE NUOVO ORDINE -->
        <div class="accordion-content">
            <form method="post" style="margin:30px 0">
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="cliente">Cliente</label></th>
                        <td><input type="text" name="cliente" id="cliente" required></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="acquisto">Acquisto</label></th>
                        <td><input type="text" name="acquisto" id="acquisto" required></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="email">Email</label></th>
                        <td><input type="email" name="email" id="email" required></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="tracking">Tracking</label></th>
                        <td><input type="text" name="tracking" id="tracking" required></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="spedizioniere">Spedizioniere</label></th>
                        <td>
                            <select name="spedizioniere" id="spedizioniere">
                                <option value="Fedex">FedEx</option>
                                <option value="UPS">UPS</option>
                                <option value="DHL">DHL</option>
                                <option value="TNT">TNT</option>
                                <option value="SDA">SDA</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="note">Note</label></th>
                        <td><textarea name="note" id="note" rows="3"></textarea></td>
                    </tr>
                </table>
                <p>
                    <input type="submit" name="tracking_plugin_save" class="button button-primary" value="Salva">
                </p>
            </form>
        </div>        
        <!-- Un solo form che racchiude la tabella.
            - "bulk_update" per il pulsante "Aggiorna Stato Selezionati"
            - "save_row" (con valore = id) per salvare la singola riga. -->
        <form method="post">
            <table id="trackingOrdersTable" class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <!-- Colonna checkbox “select all” -->
                        <th style="width:3%;">
                            <input type="checkbox" id="select-all">
                        </th>
                        <th>Cliente</th>
                        <th>Acquisto</th>
                        <th>Email</th>
                        <th>Spedizioniere</th>
                        <th>Tracking</th>
                        <th>Note</th>
                        <th>Stato</th>
                        <th>Ultimo Update</th>
                        <th>Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($orders): ?>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <!-- Checkbox singola riga -->
                                <td>
                                    <input type="checkbox" class="order-checkbox" name="order_ids[]" value="<?php echo esc_attr($order->id); ?>">
                                </td>

                                <!-- CLIENTE (input text) -->
                                <td>
                                    <input type="text" 
                                        name="cliente[<?php echo $order->id; ?>]" 
                                        value="<?php echo esc_attr($order->cliente); ?>" 
                                        style="width: 100px;">
                                </td>

                                <!-- ACQUISTO (input text) -->
                                <td>
                                    <input type="text" 
                                        name="acquisto[<?php echo $order->id; ?>]" 
                                        value="<?php echo esc_attr($order->acquisto); ?>" 
                                        style="width: 100px;">
                                </td>

                                <!-- EMAIL (input email) -->
                                <td>
                                    <input type="email" 
                                        name="email[<?php echo $order->id; ?>]" 
                                        value="<?php echo esc_attr($order->email); ?>" 
                                        style="width: 150px;">
                                </td>
                                <!-- SPEDIZIONIERE (select) -->
                                <td>
                                    <select name="spedizioniere[<?php echo $order->id; ?>]" style="width: 80px;">
                                        <option value="Fedex" <?php selected($order->spedizioniere, 'Fedex'); ?>>FedEx</option>
                                        <option value="UPS"   <?php selected($order->spedizioniere, 'UPS'); ?>>UPS</option>
                                        <option value="DHL"   <?php selected($order->spedizioniere, 'DHL'); ?>>DHL</option>
										<option value="TNT"   <?php selected($order->spedizioniere, 'TNT'); ?>>TNT</option>
										<option value="SDA"   <?php selected($order->spedizioniere, 'SDA'); ?>>SDA</option>
                                    </select>
                                </td>
                                <!-- TRACKING (input text) -->
                                <td>
                                    <input type="text" 
                                        name="tracking[<?php echo $order->id; ?>]" 
                                        value="<?php echo esc_attr($order->tracking); ?>" 
                                        style="width: 100px;">
                                </td>

                                <!-- NOTE (textarea) -->
                                <td>
                                    <textarea name="note[<?php echo $order->id; ?>]" rows="2" style="width: 120px;"><?php 
                                        echo esc_textarea($order->note); 
                                    ?></textarea>
                                </td>

                                <!-- STATO (solo lettura) -->
                                <td>
                                    <?php
                                    echo check_label_status($order);
                                    ?>                                    
                                </td>

                                <!-- ULTIMO UPDATE (solo lettura) -->
                                <td>
                                    <?php
                                    if ($order->last_update) {
                                        echo esc_html($order->last_update);
                                    } else {
                                        echo 'N/D';
                                    }
                                    ?>
                                </td>

                                <!-- AZIONI (Aggiorna Stato, Elimina, Salva) -->
                                <td>
                                    <!-- Pulsante SALVA: invia i dati della riga -->
                                    <button type="submit" 
                                            class="button" 
                                            name="save_row" 
                                            value="<?php echo $order->id; ?>">💾
                                    </button>

                                    <!-- Aggiorna Stato (singolo) -->
                                    <a href="?page=tracking-ordini&action=update&id=<?php echo esc_attr($order->id); ?>" 
                                    class="button">🔄
                                    </a>

                                    <!-- Elimina Ordine -->
                                    <a href="?page=tracking-ordini&action=delete&id=<?php echo esc_attr($order->id); ?>"
                                    class="button"
                                    onclick="return confirm('Sei sicuro di voler archiviare questo ordine?');">
                                    📁
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="10">Nessun ordine presente.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Pulsante per l'aggiornamento bulk degli ordini selezionati -->
            <p style="margin-top:10px;">
                <input type="submit" name="bulk_update" class="button button-primary" value="Aggiorna Stato Selezionati">
            </p>
        </form>

        </div>
    </div>

    <script>
    // Seleziona/Deseleziona tutte le checkbox
    document.getElementById('select-all')?.addEventListener('click', function(e) {
        const checkboxes = document.querySelectorAll('.order-checkbox');
        checkboxes.forEach(chk => { chk.checked = e.target.checked; });
    });
    // Accordion
        const accordionBtns = document.querySelectorAll('.accordion-button');
        accordionBtns.forEach(btn => {
            btn.addEventListener('click', function(){
                this.classList.toggle('active');
                const content = this.nextElementSibling;
                if (content.style.display === 'block') {
                    content.style.display = 'none';
                } else {
                    content.style.display = 'block';
                }
            });
        });
    <?php if ($orders): ?>
    // Inizializza DataTables
    jQuery(document).ready(function($){
        $('#trackingOrdersTable').DataTable({
            // Usa 'lBfrtip' per includere anche il menu che permette di selezionare il numero di risultati
            dom: 'lBfrtip',
            buttons: [
                'copy', 'csv', 'excel', 'pdf', 'print'
            ],
            pageLength: 10,
            lengthMenu: [[10, 20, 50, 100, -1], [10, 20, 50, 100, "Tutti"]],
            // Imposta larghezze fisse per ciascuna colonna per una migliore proporzione:
            columnDefs: [
                { width: "3%", targets: 0 },   // Checkbox
                { width: "8%", targets: 1 },  // Cliente
                { width: "8%", targets: 2 },  // Acquisto
                { width: "10%", targets: 3 },  // Email
                { width: "8%", targets: 4 },  // Tracking
                { width: "10%", targets: 5 },  // Spedizioniere
                { width: "10%", targets: 6 },  // Note
                { width: "15%", targets: 7 },  // Stato
                { width: "10%", targets: 8 },  // Ultimo Update
                { width: "10%",  targets: 9 }   // Azioni
            ],
                language: {
            "sEmptyTable":     "Nessun dato disponibile nella tabella",
            "sInfo":           "Vista da _START_ a _END_ di _TOTAL_ elementi",
            "sInfoEmpty":      "Vista da 0 a 0 di 0 elementi",
            "sInfoFiltered":   "(filtrati da _MAX_ elementi totali)",
            "sInfoPostFix":    "",
            "sInfoThousands":  ".",
            "sLengthMenu":     "Visualizza _MENU_ elementi",
            "sLoadingRecords": "Caricamento...",
            "sProcessing":     "Elaborazione...",
            "sSearch":         "Cerca:",
            "sZeroRecords":    "La ricerca non ha portato alcun risultato.",
            "oPaginate": {
                "sFirst":    "Inizio",
                "sPrevious": "Precedente",
                "sNext":     "Successivo",
                "sLast":     "Fine"
            },
            "oAria": {
                "sSortAscending":  ": attiva per ordinare la colonna in ordine crescente",
                "sSortDescending": ": attiva per ordinare la colonna in ordine decrescente"
            },
            "buttons": {
                "copy": "Copia",
                "csv": "CSV",
                "excel": "Excel",
                "pdf": "PDF",
                "print": "Stampa"
            }
        }
            
        });
    });
    <?php endif; ?>
    </script>

    <?php
}
