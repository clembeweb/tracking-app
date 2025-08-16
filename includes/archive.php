<?php
function tracking_plugin_archivio_page() {
    // Controllo permessi
    if (!current_user_can('manage_options')) {
        return;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'tracking_orders';

    // 1) Gestione "Ripristina Selezionati" (bulk_unarchive)
    if (isset($_POST['bulk_unarchive']) && !empty($_POST['order_ids'])) {
        $ids = array_map('intval', $_POST['order_ids']);
        foreach ($ids as $id) {
            $wpdb->update($table_name, ['archived' => 0], ['id' => $id]);
        }
        echo '<div class="updated notice"><p>Ordini ripristinati correttamente.</p></div>';
    }

    // 2) Gestione "Elimina Selezionati" (bulk_delete)
    if (isset($_POST['bulk_delete']) && !empty($_POST['order_ids'])) {
        $ids = array_map('intval', $_POST['order_ids']);
        foreach ($ids as $id) {
            $wpdb->delete($table_name, ['id' => $id]);
        }
        echo '<div class="updated notice"><p>Ordini eliminati definitivamente.</p></div>';
    }

    // 3) Azione singola "unarchive" => ripristina archived=0
    if (isset($_GET['action']) && $_GET['action'] === 'unarchive' && isset($_GET['id'])) {
        $id = intval($_GET['id']);
        $wpdb->update($table_name, ['archived' => 0], ['id' => $id]);
        echo '<div class="updated notice"><p>Ordine ripristinato correttamente.</p></div>';
    }

    // 4) Azione singola "delete" => elimina definitivamente la riga dal DB
    if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
        $id = intval($_GET['id']);
        $wpdb->delete($table_name, ['id' => $id]);
        echo '<div class="updated notice"><p>Ordine eliminato definitivamente.</p></div>';
    }

    // 5) Recupero ordini archiviati (archived=1)
    $orders = $wpdb->get_results("
        SELECT *
        FROM $table_name
        WHERE archived = 1
        ORDER BY created_at DESC
    ");

    // Includi CSS e JS di DataTables se non già inclusi globalmente
    // (Puoi anche usare wp_enqueue_script/wp_enqueue_style se preferisci)
    ?>
    <!-- DataTables CSS (CDN) -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css">
    <!-- jQuery e DataTables JS (CDN) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>

    <div class="wrap">
        <h1>Archivio Ordini</h1>

        <!-- Form per le azioni bulk (ripristino / eliminazione) -->
        <form method="post">
            <table id="archiveOrdersTable" class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <!-- Colonna checkbox “select all” -->
                        <th style="width:3%;">
                            <input type="checkbox" id="select-all">
                        </th>
                        <th>Cliente</th>
                        <th>Acquisto</th>
                        <th>Email</th>
                        <th>Tracking</th>
                        <th>Spedizioniere</th>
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
                                <input type="checkbox" class="archive-checkbox" name="order_ids[]" value="<?php echo esc_attr($order->id); ?>">
                            </td>
                            <td><?php echo esc_html($order->cliente); ?></td>
                            <td><?php echo esc_html($order->acquisto); ?></td>
                            <td><?php echo esc_html($order->email); ?></td>
                            <td><?php echo esc_html($order->tracking); ?></td>
                            <td><?php echo esc_html($order->spedizioniere); ?></td>
                            <td><?php echo esc_html($order->note); ?></td>
                            <!-- STATO (solo lettura) -->
                            <td>
                                <?php
                                echo check_label_status($order);
                                ?>
                            </td>
                            <td><?php echo esc_html($order->last_update ?: 'N/D'); ?></td>
                            <td>
                                <!-- Pulsante per re-integrare l'ordine nell’elenco principale -->
                                <a href="?page=tracking-ordini-archivio&action=unarchive&id=<?php echo esc_attr($order->id); ?>"
                                   class="button">
                                   ↩
                                </a>
                                <!-- Elimina definitivamente -->
                                <a href="?page=tracking-ordini-archivio&action=delete&id=<?php echo esc_attr($order->id); ?>"
                                   class="button"
                                   onclick="return confirm('Sei sicuro di voler eliminare definitivamente questo ordine?');">
                                   🗑️
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <!-- Se la tabella ha 10 colonne nel thead, qui usiamo colspan="10" -->
                        <td colspan="10">Nessun ordine presente.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>

            <!-- Pulsanti per l'azione bulk -->
            <p style="margin-top:10px;">
                <input type="submit" name="bulk_unarchive" class="button"
                       value="Ripristina Selezionati">
                <input type="submit" name="bulk_delete" class="button"
                       value="Elimina Selezionati"
                       onclick="return confirm('Sei sicuro di voler eliminare definitivamente gli ordini selezionati?');">
            </p>
        </form>
    </div>

    <!-- Script per inizializzare DataTables e il "select all" -->
    <script>
    document.getElementById('select-all')?.addEventListener('click', function(e) {
        const checkboxes = document.querySelectorAll('.archive-checkbox');
        checkboxes.forEach(chk => { chk.checked = e.target.checked; });
    });
 <?php if ($orders): ?>   
    jQuery(document).ready(function($){
        // Inizializza DataTables sulla tabella #archiveOrdersTable
        $('#archiveOrdersTable').DataTable({
            pageLength: 10,
            lengthMenu: [ [10, 20, 50, 100, -1], [10, 20, 50, 100, "Tutti"] ],
            // Aggiungi altre opzioni (es. lingua, bottoni export, ecc.) se desideri
        });
    });
<?php endif; ?>

    </script>
<?php
}