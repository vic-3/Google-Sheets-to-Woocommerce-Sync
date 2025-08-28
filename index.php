<?php
/**
 * Plugin Name: WooCommerce Google Sheets Product Sync Pro
 * Description: Advanced sync between WooCommerce and Google Sheets with bi-directional updates and enhanced image handling
 * Version: 2.0.0
 * Author: Vic Okeke
 * Requires at least: 5.0
 * Tested up to: 6.3
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Check if WooCommerce is active
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    return;
}

class WC_Google_Sheets_Sync_Pro {
    
    private $option_name = 'wc_gsheets_sync_pro';
    
    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'settings_init'));
        
        // AJAX hooks
        add_action('wp_ajax_sync_products', array($this, 'sync_products'));
        add_action('wp_ajax_sync_to_sheets', array($this, 'sync_to_sheets'));
        add_action('wp_ajax_test_connection', array($this, 'test_connection'));
        
        // WooCommerce product hooks for bi-directional sync
        add_action('woocommerce_new_product', array($this, 'product_saved'), 10, 1);
        add_action('woocommerce_update_product', array($this, 'product_saved'), 10, 1);
        add_action('woocommerce_delete_product', array($this, 'product_deleted'), 10, 1);
        
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // Webhook endpoint
        add_action('init', array($this, 'add_webhook_endpoint'));
    }
    
    public function init() {
        // Add scheduled event for automatic sync
        if (!wp_next_scheduled('wc_gsheets_auto_sync')) {
            wp_schedule_event(time(), 'hourly', 'wc_gsheets_auto_sync');
        }
        add_action('wc_gsheets_auto_sync', array($this, 'auto_sync_products'));
    }
    
    public function add_webhook_endpoint() {
        add_action('wp_ajax_nopriv_gsheets_webhook', array($this, 'handle_webhook'));
        add_action('wp_ajax_gsheets_webhook', array($this, 'handle_webhook'));
    }
    
    public function handle_webhook() {
        // Verify webhook secret
        $options = get_option($this->option_name);
        $provided_secret = $_GET['secret'] ?? '';
        $stored_secret = $options['webhook_secret'] ?? '';
        
        if (empty($stored_secret) || $provided_secret !== $stored_secret) {
            http_response_code(403);
            wp_die('Unauthorized');
        }
        
        // Trigger sync
        $this->auto_sync_products();
        
        wp_send_json_success('Webhook processed');
    }
    
    public function add_admin_menu() {
        add_options_page(
            'WC Google Sheets Sync Pro',
            'Google Sheets Sync Pro',
            'manage_options',
            'wc-gsheets-sync-pro',
            array($this, 'options_page')
        );
    }
    
    public function settings_init() {
        register_setting('wc_gsheets_sync_pro', $this->option_name);
        
        add_settings_section(
            'wc_gsheets_sync_section',
            __('Google Sheets Configuration', 'wc-gsheets-sync-pro'),
            array($this, 'settings_section_callback'),
            'wc_gsheets_sync_pro'
        );
        
        $fields = array(
            'google_api_key' => 'Google API Key',
            'spreadsheet_id' => 'Google Spreadsheet ID',
            'products_sheet_name' => 'Products Sheet Name',
            'images_sheet_name' => 'Images Sheet Name',
            'webhook_secret' => 'Webhook Secret',
            'sync_direction' => 'Sync Direction',
            'image_method' => 'Image Upload Method',
            'auto_sync_enabled' => 'Enable Auto Sync',
            'google_drive_folder_id' => 'Google Drive Folder ID'
        );
        
        foreach ($fields as $field_key => $field_title) {
            add_settings_field(
                $field_key,
                __($field_title, 'wc-gsheets-sync-pro'),
                array($this, $field_key . '_render'),
                'wc_gsheets_sync_pro',
                'wc_gsheets_sync_section'
            );
        }
    }
    
    public function google_api_key_render() {
        $options = get_option($this->option_name);
        echo '<input type="password" name="' . $this->option_name . '[google_api_key]" value="' . 
             (isset($options['google_api_key']) ? $options['google_api_key'] : '') . '" size="50" />';
        echo '<p class="description">Get your API key from Google Cloud Console (enable Sheets and Drive APIs)</p>';
    }
    
    public function spreadsheet_id_render() {
        $options = get_option($this->option_name);
        echo '<input type="text" name="' . $this->option_name . '[spreadsheet_id]" value="' . 
             (isset($options['spreadsheet_id']) ? $options['spreadsheet_id'] : '') . '" size="50" />';
        echo '<p class="description">Copy from your Google Sheets URL</p>';
    }
    
    public function products_sheet_name_render() {
        $options = get_option($this->option_name);
        echo '<input type="text" name="' . $this->option_name . '[products_sheet_name]" value="' . 
             (isset($options['products_sheet_name']) ? $options['products_sheet_name'] : 'Products') . '" size="20" />';
    }
    
    public function images_sheet_name_render() {
        $options = get_option($this->option_name);
        echo '<input type="text" name="' . $this->option_name . '[images_sheet_name]" value="' . 
             (isset($options['images_sheet_name']) ? $options['images_sheet_name'] : 'Images') . '" size="20" />';
        echo '<p class="description">Sheet for managing product images</p>';
    }
    
    public function webhook_secret_render() {
        $options = get_option($this->option_name);
        $secret = isset($options['webhook_secret']) ? $options['webhook_secret'] : wp_generate_password(32, false);
        echo '<input type="text" name="' . $this->option_name . '[webhook_secret]" value="' . $secret . '" size="40" readonly />';
        echo '<p class="description">Webhook URL: <code>' . admin_url('admin-ajax.php?action=gsheets_webhook&secret=' . $secret) . '</code></p>';
    }
    
    public function sync_direction_render() {
        $options = get_option($this->option_name);
        $value = isset($options['sync_direction']) ? $options['sync_direction'] : 'both';
        echo '<select name="' . $this->option_name . '[sync_direction]">';
        echo '<option value="sheets_to_wp"' . selected($value, 'sheets_to_wp', false) . '>Sheets → WordPress Only</option>';
        echo '<option value="wp_to_sheets"' . selected($value, 'wp_to_sheets', false) . '>WordPress → Sheets Only</option>';
        echo '<option value="both"' . selected($value, 'both', false) . '>Bi-directional Sync</option>';
        echo '</select>';
    }
    
    public function image_method_render() {
        $options = get_option($this->option_name);
        $value = isset($options['image_method']) ? $options['image_method'] : 'url';
        echo '<select name="' . $this->option_name . '[image_method]">';
        echo '<option value="url"' . selected($value, 'url', false) . '>Image URLs</option>';
        echo '<option value="google_drive"' . selected($value, 'google_drive', false) . '>Google Drive File IDs</option>';
        echo '<option value="base64"' . selected($value, 'base64', false) . '>Base64 Encoded Images</option>';
        echo '<option value="reference"' . selected($value, 'reference', false) . '>Reference Images Sheet</option>';
        echo '</select>';
    }
    
    public function auto_sync_enabled_render() {
        $options = get_option($this->option_name);
        $checked = isset($options['auto_sync_enabled']) ? $options['auto_sync_enabled'] : true;
        echo '<input type="checkbox" name="' . $this->option_name . '[auto_sync_enabled]" value="1"' . checked($checked, true, false) . ' />';
        echo '<p class="description">Automatically sync every hour</p>';
    }
    
    public function google_drive_folder_id_render() {
        $options = get_option($this->option_name);
        echo '<input type="text" name="' . $this->option_name . '[google_drive_folder_id]" value="' . 
             (isset($options['google_drive_folder_id']) ? $options['google_drive_folder_id'] : '') . '" size="50" />';
        echo '<p class="description">Optional: Specific Google Drive folder for product images</p>';
    }
    
    public function settings_section_callback() {
        echo __('Configure your Google Sheets connection and sync preferences:', 'wc-gsheets-sync-pro');
    }
    
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'settings_page_wc-gsheets-sync-pro') {
            return;
        }
        
        wp_enqueue_script('jquery');
        wp_localize_script('jquery', 'wc_gsheets_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wc_gsheets_nonce')
        ));
    }
    
    public function options_page() {
        ?>
        <div class="wrap">
            <h1>WooCommerce Google Sheets Sync Pro</h1>
            <form action='options.php' method='post'>
                <?php
                settings_fields('wc_gsheets_sync_pro');
                do_settings_sections('wc_gsheets_sync_pro');
                submit_button();
                ?>
            </form>
            
            <div style="margin-top: 30px;">
                <h2>Sync Operations</h2>
                <div style="display: flex; gap: 10px; margin-bottom: 20px;">
                    <button id="test-connection-btn" class="button">Test Connection</button>
                    <button id="sync-from-sheets-btn" class="button button-primary">Sync FROM Sheets</button>
                    <button id="sync-to-sheets-btn" class="button button-secondary">Sync TO Sheets</button>
                </div>
                <div id="sync-status" style="margin-top: 10px;"></div>
            </div>
            
            <div style="margin-top: 30px;">
                <h2>Image Upload Methods</h2>
                <div class="image-methods">
                    <h3>Method 1: Google Drive File IDs</h3>
                    <p>Upload images to Google Drive, then use file IDs in your sheet:</p>
                    <table class="wp-list-table widefat" style="max-width: 600px;">
                        <thead><tr><th>Column</th><th>Example Value</th></tr></thead>
                        <tbody>
                            <tr><td>image_id</td><td>1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms</td></tr>
                            <tr><td>gallery_ids</td><td>1ABC..., 1DEF..., 1GHI...</td></tr>
                        </tbody>
                    </table>
                    
                    <h3>Method 2: Base64 Images</h3>
                    <p>Encode images as Base64 and paste directly in cells:</p>
                    <table class="wp-list-table widefat" style="max-width: 600px;">
                        <thead><tr><th>Column</th><th>Example Value</th></tr></thead>
                        <tbody>
                            <tr><td>image_base64</td><td>data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD...</td></tr>
                        </tbody>
                    </table>
                    
                    <h3>Method 3: Images Reference Sheet</h3>
                    <p>Create a separate "Images" sheet with columns:</p>
                    <ul>
                        <li><strong>image_name</strong> - Unique identifier</li>
                        <li><strong>image_url</strong> - Direct URL to image</li>
                        <li><strong>alt_text</strong> - Image alt text</li>
                        <li><strong>description</strong> - Image description</li>
                    </ul>
                    <p>Then reference in Products sheet: <code>product1-main, product1-gallery1</code></p>
                </div>
            </div>
            
            <div style="margin-top: 30px;">
                <h2>Products Sheet Format</h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Column</th>
                            <th>Description</th>
                            <th>Required</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>product_id</td><td>WordPress product ID (auto-filled)</td><td>No</td></tr>
                        <tr><td>name</td><td>Product name</td><td>Yes</td></tr>
                        <tr><td>description</td><td>Product description</td><td>No</td></tr>
                        <tr><td>short_description</td><td>Product short description</td><td>No</td></tr>
                        <tr><td>price</td><td>Regular price</td><td>Yes</td></tr>
                        <tr><td>sale_price</td><td>Sale price</td><td>No</td></tr>
                        <tr><td>sku</td><td>Product SKU</td><td>No</td></tr>
                        <tr><td>stock_quantity</td><td>Stock quantity</td><td>No</td></tr>
                        <tr><td>stock_status</td><td>instock, outofstock, onbackorder</td><td>No</td></tr>
                        <tr><td>categories</td><td>Categories (comma separated)</td><td>No</td></tr>
                        <tr><td>tags</td><td>Tags (comma separated)</td><td>No</td></tr>
                        <tr><td>weight</td><td>Product weight</td><td>No</td></tr>
                        <tr><td>dimensions_length</td><td>Length</td><td>No</td></tr>
                        <tr><td>dimensions_width</td><td>Width</td><td>No</td></tr>
                        <tr><td>dimensions_height</td><td>Height</td><td>No</td></tr>
                        <tr><td>status</td><td>publish, draft, private</td><td>No</td></tr>
                        <tr><td>featured</td><td>yes/no - Featured product</td><td>No</td></tr>
                        <tr><td>last_updated</td><td>Timestamp (auto-filled)</td><td>No</td></tr>
                    </tbody>
                </table>
            </div>
            
            <div style="margin-top: 30px;">
                <h2>Webhook Setup for Real-time Updates</h2>
                <p>For real-time updates when your Google Sheet changes:</p>
                <ol>
                    <li>Go to Extensions → Apps Script in your Google Sheet</li>
                    <li>Add this trigger code:</li>
                </ol>
                <textarea readonly style="width: 100%; height: 120px; font-family: monospace; font-size: 12px;">
function onEdit(e) {
  var webhookUrl = '<?php echo admin_url('admin-ajax.php?action=gsheets_webhook&secret=' . (get_option($this->option_name)['webhook_secret'] ?? '')); ?>';
  
  UrlFetchApp.fetch(webhookUrl, {
    method: 'POST',
    payload: {
      'range': e.range.getA1Notation(),
      'sheet': e.source.getActiveSheet().getName()
    }
  });
}
                </textarea>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            function showStatus(message, type = 'info') {
                $('#sync-status').html('<div class="notice notice-' + type + '"><p>' + message + '</p></div>');
            }
            
            $('#test-connection-btn').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('Testing...');
                
                $.ajax({
                    url: wc_gsheets_ajax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'test_connection',
                        nonce: wc_gsheets_ajax.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            showStatus('Connection successful!', 'success');
                        } else {
                            showStatus('Connection failed: ' + response.data.message, 'error');
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Test Connection');
                    }
                });
            });
            
            $('#sync-from-sheets-btn').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('Syncing...');
                showStatus('Syncing products from Google Sheets...');
                
                $.ajax({
                    url: wc_gsheets_ajax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'sync_products',
                        nonce: wc_gsheets_ajax.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            showStatus(response.data.message, 'success');
                        } else {
                            showStatus(response.data.message, 'error');
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Sync FROM Sheets');
                    }
                });
            });
            
            $('#sync-to-sheets-btn').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('Syncing...');
                showStatus('Syncing products to Google Sheets...');
                
                $.ajax({
                    url: wc_gsheets_ajax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'sync_to_sheets',
                        nonce: wc_gsheets_ajax.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            showStatus(response.data.message, 'success');
                        } else {
                            showStatus(response.data.message, 'error');
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Sync TO Sheets');
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    public function test_connection() {
        check_ajax_referer('wc_gsheets_nonce', 'nonce');
        
        $options = get_option($this->option_name);
        
        if (empty($options['google_api_key']) || empty($options['spreadsheet_id'])) {
            wp_send_json_error(array('message' => 'Please configure API key and Spreadsheet ID first.'));
        }
        
        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$options['spreadsheet_id']}?key={$options['google_api_key']}";
        
        $response = wp_remote_get($url);
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => $response->get_error_message()));
        }
        
        $code = wp_remote_retrieve_response_code($response);
        if ($code === 200) {
            wp_send_json_success(array('message' => 'Connection successful!'));
        } else {
            wp_send_json_error(array('message' => 'HTTP ' . $code . ': ' . wp_remote_retrieve_response_message($response)));
        }
    }
    
    public function sync_products() {
        check_ajax_referer('wc_gsheets_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        $options = get_option($this->option_name);
        
        if (empty($options['google_api_key']) || empty($options['spreadsheet_id'])) {
            wp_send_json_error(array('message' => 'Please configure Google API key and Spreadsheet ID first.'));
        }
        
        $result = $this->sync_from_sheets($options);
        
        if ($result['success']) {
            wp_send_json_success(array('message' => $result['message']));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
    
    public function sync_to_sheets() {
        check_ajax_referer('wc_gsheets_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        $options = get_option($this->option_name);
        
        if (empty($options['google_api_key']) || empty($options['spreadsheet_id'])) {
            wp_send_json_error(array('message' => 'Please configure Google API key and Spreadsheet ID first.'));
        }
        
        $result = $this->sync_to_google_sheets($options);
        
        if ($result['success']) {
            wp_send_json_success(array('message' => $result['message']));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
    
    public function auto_sync_products() {
        $options = get_option($this->option_name);
        
        if (!isset($options['auto_sync_enabled']) || !$options['auto_sync_enabled']) {
            return;
        }
        
        if (!empty($options['google_api_key']) && !empty($options['spreadsheet_id'])) {
            $sync_direction = isset($options['sync_direction']) ? $options['sync_direction'] : 'both';
            
            if (in_array($sync_direction, ['sheets_to_wp', 'both'])) {
                $this->sync_from_sheets($options);
            }
        }
    }
    
    public function product_saved($product_id) {
        $options = get_option($this->option_name);
        $sync_direction = isset($options['sync_direction']) ? $options['sync_direction'] : 'both';
        
        if (in_array($sync_direction, ['wp_to_sheets', 'both'])) {
            // Queue this for batch processing to avoid API limits
            $this->queue_product_sync($product_id, 'update');
        }
    }
    
    public function product_deleted($product_id) {
        $options = get_option($this->option_name);
        $sync_direction = isset($options['sync_direction']) ? $options['sync_direction'] : 'both';
        
        if (in_array($sync_direction, ['wp_to_sheets', 'both'])) {
            $this->queue_product_sync($product_id, 'delete');
        }
    }
    
    private function queue_product_sync($product_id, $action) {
        $queue = get_option('wc_gsheets_sync_queue', array());
        $queue[] = array(
            'product_id' => $product_id,
            'action' => $action,
            'timestamp' => time()
        );
        update_option('wc_gsheets_sync_queue', $queue);
        
        // Schedule immediate processing if not already scheduled
        if (!wp_next_scheduled('process_gsheets_sync_queue')) {
            wp_schedule_single_event(time() + 30, 'process_gsheets_sync_queue');
        }
    }
    
    private function sync_from_sheets($options) {
        $api_key = $options['google_api_key'];
        $spreadsheet_id = $options['spreadsheet_id'];
        $sheet_name = isset($options['products_sheet_name']) ? $options['products_sheet_name'] : 'Products';
        
        // Fetch data from Google Sheets
        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}?key={$api_key}";
        
        $response = wp_remote_get($url);
        
        if (is_wp_error($response)) {
            return array('success' => false, 'message' => 'Failed to connect to Google Sheets: ' . $response->get_error_message());
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (!isset($data['values']) || empty($data['values'])) {
            return array('success' => false, 'message' => 'No data found in the spreadsheet.');
        }
        
        $rows = $data['values'];
        $headers = array_shift($rows); // Remove header row
        
        $created_count = 0;
        $updated_count = 0;
        $errors = array();
        
        foreach ($rows as $row_index => $row) {
            if (empty($row) || count($row) < 2) continue;
            
            $product_data = array();
            foreach ($headers as $col_index => $header) {
                $product_data[strtolower(trim($header))] = isset($row[$col_index]) ? trim($row[$col_index]) : '';
            }
            
            try {
                $result = $this->create_or_update_product($product_data, $options);
                if ($result['created']) {
                    $created_count++;
                } else {
                    $updated_count++;
                }
            } catch (Exception $e) {
                $errors[] = "Row " . ($row_index + 2) . ": " . $e->getMessage();
            }
        }
        
        $message = "Sync completed! Created: {$created_count}, Updated: {$updated_count}";
        if (!empty($errors)) {
            $message .= ". Errors: " . implode(', ', array_slice($errors, 0, 3));
            if (count($errors) > 3) {
                $message .= " and " . (count($errors) - 3) . " more.";
            }
        }
        
        return array('success' => true, 'message' => $message);
    }
    
    private function sync_to_google_sheets($options) {
        // Get all WooCommerce products
        $args = array(
            'post_type' => 'product',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'meta_query' => array(
                array(
                    'key' => '_wc_gsheets_sync',
                    'compare' => 'NOT EXISTS'
                )
            )
        );
        
        $products = get_posts($args);
        $product_data = array();
        
        // Add header row
        $headers = array(
            'product_id', 'name', 'description', 'short_description', 'price', 'sale_price',
            'sku', 'stock_quantity', 'stock_status', 'categories', 'tags', 'weight',
            'dimensions_length', 'dimensions_width', 'dimensions_height', 'status',
            'featured', 'last_updated'
        );
        $product_data[] = $headers;
        
        foreach ($products as $post) {
            $product = wc_get_product($post->ID);
            if (!$product) continue;
            
            $categories = wp_get_post_terms($post->ID, 'product_cat', array('fields' => 'names'));
            $tags = wp_get_post_terms($post->ID, 'product_tag', array('fields' => 'names'));
            
            $row = array(
                $post->ID,
                $product->get_name(),
                $product->get_description(),
                $product->get_short_description(),
                $product->get_regular_price(),
                $product->get_sale_price(),
                $product->get_sku(),
                $product->get_stock_quantity(),
                $product->get_stock_status(),
                implode(', ', $categories),
                implode(', ', $tags),
                $product->get_weight(),
                $product->get_length(),
                $product->get_width(),
                $product->get_height(),
                $product->get_status(),
                $product->is_featured() ? 'yes' : 'no',
                current_time('Y-m-d H:i:s')
            );
            
            $product_data[] = $row;
            
            // Mark as synced
            update_post_meta($post->ID, '_wc_gsheets_sync', time());
        }
        
        if (count($product_data) <= 1) {
            return array('success' => true, 'message' => 'No new products to sync.');
        }
        
        // Send to Google Sheets
        $result = $this->update_google_sheet($options, $product_data);
        
        if ($result) {
            return array('success' => true, 'message' => 'Successfully synced ' . (count($product_data) - 1) . ' products to Google Sheets.');
        } else {
            return array('success' => false, 'message' => 'Failed to update Google Sheets.');
        }
    }
    
    private function update_google_sheet($options, $data) {
        $api_key = $options['google_api_key'];
        $spreadsheet_id = $options['spreadsheet_id'];
        $sheet_name = isset($options['products_sheet_name']) ? $options['products_sheet_name'] : 'Products';
        
        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}:clear?key={$api_key}";
        
        // Clear existing data first
        wp_remote_request($url, array(
            'method' => 'POST',
            'headers' => array('Content-Type' => 'application/json'),
        ));
        
        // Add new data
        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}?valueInputOption=RAW&key={$api_key}";
        
        $response = wp_remote_request($url, array(
            'method' => 'PUT',
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode(array(
                'values' => $data
            ))
        ));
        
        return !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200;
    }
    
    private function create_or_update_product($data, $options) {
        if (empty($data['name']) || empty($data['price'])) {
            throw new Exception('Product name and price are required');
        }
        
        // Check if product exists
        $existing_product = null;
        if (!empty($data['product_id']) && is_numeric($data['product_id'])) {
            $existing_product = $data['product_id'];
        } elseif (!empty($data['sku'])) {
            $existing_product = wc_get_product_id_by_sku($data['sku']);
        }
        
        if (!$existing_product && !empty($data['name'])) {
            $existing_posts = get_posts(array(
                'post_type' => 'product',
                'title' => $data['name'],
                'post_status' => 'any',
                'numberposts' => 1
            ));
            if (!empty($existing_posts)) {
                $existing_product = $existing_posts[0]->ID;
            }
        }
        
        $created = false;
        
        if ($existing_product) {
            $product = wc_get_product($existing_product);
        } else {
            $product = new WC_Product_Simple();
            $created = true;
        }
        
        // Set basic product data
        $product->set_name($data['name']);
        $product->set_description(isset($data['description']) ? $data['description'] : '');
        $product->set_short_description(isset($data['short_description']) ? $data['short_description'] : '');
        $product->set_regular_price($data['price']);
        
        if (!empty($data['sale_price']) && is_numeric($data['sale_price'])) {
            $product->set_sale_price($data['sale_price']);
        }
        
        if (!empty($data['sku'])) {
            $product->set_sku($data['sku']);
        }
        
        // Stock management
        if (isset($data['stock_quantity']) && is_numeric($data['stock_quantity'])) {
            $product->set_stock_quantity(intval($data['stock_quantity']));
            $product->set_manage_stock(true);
        }
        
        if (!empty($data['stock_status'])) {
            $product->set_stock_status($data['stock_status']);
        }
        
        // Dimensions and weight
        if (!empty($data['weight']) && is_numeric($data['weight'])) {
            $product->set_weight($data['weight']);
        }
        
        if (!empty($data['dimensions_length']) && is_numeric($data['dimensions_length'])) {
            $product->set_length($data['dimensions_length']);
        }
        
        if (!empty($data['dimensions_width']) && is_numeric($data['dimensions_width'])) {
            $product->set_width($data['dimensions_width']);
        }
        
        if (!empty($data['dimensions_height']) && is_numeric($data['dimensions_height'])) {
            $product->set_height($data['dimensions_height']);
        }
        
        // Status and featured
        $status = isset($data['status']) ? $data['status'] : 'publish';
        $product->set_status($status);
        
        if (isset($data['featured']) && strtolower($data['featured']) === 'yes') {
            $product->set_featured(true);
        }
        
        // Save the product first to get an ID
        $product_id = $product->save();
        
        // Handle categories
        if (!empty($data['categories'])) {
            $categories = array_map('trim', explode(',', $data['categories']));
            $category_ids = array();
            
            foreach ($categories as $category_name) {
                if (empty($category_name)) continue;
                
                $term = get_term_by('name', $category_name, 'product_cat');
                if (!$term) {
                    $term_data = wp_insert_term($category_name, 'product_cat');
                    if (!is_wp_error($term_data)) {
                        $category_ids[] = $term_data['term_id'];
                    }
                } else {
                    $category_ids[] = $term->term_id;
                }
            }
            
            if (!empty($category_ids)) {
                wp_set_object_terms($product_id, $category_ids, 'product_cat');
            }
        }
        
        // Handle tags
        if (!empty($data['tags'])) {
            $tags = array_map('trim', explode(',', $data['tags']));
            wp_set_object_terms($product_id, array_filter($tags), 'product_tag');
        }
        
        // Handle images based on selected method
        $this->handle_product_images($product_id, $data, $options);
        
        return array('created' => $created, 'product_id' => $product_id);
    }
    
    private function handle_product_images($product_id, $data, $options) {
        $image_method = isset($options['image_method']) ? $options['image_method'] : 'url';
        
        switch ($image_method) {
            case 'google_drive':
                $this->handle_google_drive_images($product_id, $data, $options);
                break;
                
            case 'base64':
                $this->handle_base64_images($product_id, $data);
                break;
                
            case 'reference':
                $this->handle_reference_images($product_id, $data, $options);
                break;
                
            default: // URL method
                $this->handle_url_images($product_id, $data);
                break;
        }
    }
    
    private function handle_google_drive_images($product_id, $data, $options) {
        $api_key = $options['google_api_key'];
        
        // Handle main image
        if (!empty($data['image_id'])) {
            $this->set_google_drive_image($product_id, $data['image_id'], $api_key, true);
        }
        
        // Handle gallery images
        if (!empty($data['gallery_ids'])) {
            $gallery_ids = array_map('trim', explode(',', $data['gallery_ids']));
            foreach ($gallery_ids as $file_id) {
                if (!empty($file_id)) {
                    $this->set_google_drive_image($product_id, $file_id, $api_key, false);
                }
            }
        }
    }
    
    private function set_google_drive_image($product_id, $file_id, $api_key, $is_featured = false) {
        // Check if image already exists
        $existing_attachments = get_attached_media('image', $product_id);
        foreach ($existing_attachments as $attachment) {
            if (get_post_meta($attachment->ID, '_google_drive_file_id', true) === $file_id) {
                if ($is_featured) {
                    set_post_thumbnail($product_id, $attachment->ID);
                }
                return $attachment->ID;
            }
        }
        
        // Get file info from Google Drive
        $info_url = "https://www.googleapis.com/drive/v3/files/{$file_id}?key={$api_key}&fields=name,mimeType";
        $info_response = wp_remote_get($info_url);
        
        if (is_wp_error($info_response)) return false;
        
        $file_info = json_decode(wp_remote_retrieve_body($info_response), true);
        if (!isset($file_info['name'])) return false;
        
        // Download the image
        $download_url = "https://www.googleapis.com/drive/v3/files/{$file_id}?alt=media&key={$api_key}";
        $image_data = wp_remote_get($download_url);
        
        if (is_wp_error($image_data) || wp_remote_retrieve_response_code($image_data) !== 200) {
            return false;
        }
        
        $image_content = wp_remote_retrieve_body($image_data);
        $filename = $file_info['name'];
        
        // Upload the image
        $upload = wp_upload_bits($filename, null, $image_content);
        if ($upload['error']) return false;
        
        // Create attachment
        $attachment_data = array(
            'post_title' => sanitize_file_name(pathinfo($filename, PATHINFO_FILENAME)),
            'post_content' => '',
            'post_status' => 'inherit',
            'post_parent' => $product_id,
            'post_mime_type' => $file_info['mimeType']
        );
        
        $attachment_id = wp_insert_attachment($attachment_data, $upload['file'], $product_id);
        
        if ($attachment_id) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            $attachment_metadata = wp_generate_attachment_metadata($attachment_id, $upload['file']);
            wp_update_attachment_metadata($attachment_id, $attachment_metadata);
            
            // Store Google Drive file ID for future reference
            update_post_meta($attachment_id, '_google_drive_file_id', $file_id);
            
            if ($is_featured) {
                set_post_thumbnail($product_id, $attachment_id);
            } else {
                $this->add_to_product_gallery($product_id, $attachment_id);
            }
        }
        
        return $attachment_id;
    }
    
    private function handle_base64_images($product_id, $data) {
        // Handle main image
        if (!empty($data['image_base64'])) {
            $this->set_base64_image($product_id, $data['image_base64'], true);
        }
        
        // Handle gallery images
        if (!empty($data['gallery_base64'])) {
            $gallery_images = array_map('trim', explode(',', $data['gallery_base64']));
            foreach ($gallery_images as $base64_data) {
                if (!empty($base64_data)) {
                    $this->set_base64_image($product_id, $base64_data, false);
                }
            }
        }
    }
    
    private function set_base64_image($product_id, $base64_data, $is_featured = false) {
        // Decode base64 data
        if (strpos($base64_data, 'data:') === 0) {
            list($type, $data) = explode(';', $base64_data);
            list(, $data) = explode(',', $data);
            $mime_type = str_replace('data:', '', $type);
        } else {
            $data = $base64_data;
            $mime_type = 'image/jpeg'; // Default
        }
        
        $image_content = base64_decode($data);
        if ($image_content === false) return false;
        
        // Generate filename
        $extension = '';
        switch ($mime_type) {
            case 'image/jpeg':
                $extension = '.jpg';
                break;
            case 'image/png':
                $extension = '.png';
                break;
            case 'image/gif':
                $extension = '.gif';
                break;
            case 'image/webp':
                $extension = '.webp';
                break;
            default:
                $extension = '.jpg';
        }
        
        $filename = 'product-' . $product_id . '-' . time() . $extension;
        
        // Upload the image
        $upload = wp_upload_bits($filename, null, $image_content);
        if ($upload['error']) return false;
        
        // Create attachment
        $attachment_data = array(
            'post_title' => 'Product Image',
            'post_content' => '',
            'post_status' => 'inherit',
            'post_parent' => $product_id,
            'post_mime_type' => $mime_type
        );
        
        $attachment_id = wp_insert_attachment($attachment_data, $upload['file'], $product_id);
        
        if ($attachment_id) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            $attachment_metadata = wp_generate_attachment_metadata($attachment_id, $upload['file']);
            wp_update_attachment_metadata($attachment_id, $attachment_metadata);
            
            if ($is_featured) {
                set_post_thumbnail($product_id, $attachment_id);
            } else {
                $this->add_to_product_gallery($product_id, $attachment_id);
            }
        }
        
        return $attachment_id;
    }
    
    private function handle_reference_images($product_id, $data, $options) {
        // Get images from the Images sheet
        $images_data = $this->get_images_from_sheet($options);
        if (!$images_data) return;
        
        // Handle main image
        if (!empty($data['image_name'])) {
            $image_names = array_map('trim', explode(',', $data['image_name']));
            $main_image = array_shift($image_names);
            
            if (isset($images_data[$main_image])) {
                $this->set_product_image($product_id, $images_data[$main_image]['url'], true);
            }
            
            // Handle remaining as gallery
            foreach ($image_names as $image_name) {
                if (isset($images_data[$image_name])) {
                    $this->set_product_image($product_id, $images_data[$image_name]['url'], false);
                }
            }
        }
    }
    
    private function get_images_from_sheet($options) {
        $api_key = $options['google_api_key'];
        $spreadsheet_id = $options['spreadsheet_id'];
        $sheet_name = isset($options['images_sheet_name']) ? $options['images_sheet_name'] : 'Images';
        
        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}?key={$api_key}";
        
        $response = wp_remote_get($url);
        if (is_wp_error($response)) return false;
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (!isset($data['values']) || empty($data['values'])) return false;
        
        $rows = $data['values'];
        $headers = array_shift($rows);
        
        $images = array();
        foreach ($rows as $row) {
            if (count($row) < 2) continue;
            
            $image_data = array();
            foreach ($headers as $col_index => $header) {
                $image_data[strtolower(trim($header))] = isset($row[$col_index]) ? trim($row[$col_index]) : '';
            }
            
            if (!empty($image_data['image_name']) && !empty($image_data['image_url'])) {
                $images[$image_data['image_name']] = array(
                    'url' => $image_data['image_url'],
                    'alt' => isset($image_data['alt_text']) ? $image_data['alt_text'] : '',
                    'description' => isset($image_data['description']) ? $image_data['description'] : ''
                );
            }
        }
        
        return $images;
    }
    
    private function handle_url_images($product_id, $data) {
        // Handle main product image (original method)
        if (!empty($data['image_url'])) {
            $this->set_product_image($product_id, $data['image_url'], true);
        }
        
        // Handle gallery images
        if (!empty($data['gallery_urls'])) {
            $gallery_urls = array_map('trim', explode(',', $data['gallery_urls']));
            foreach ($gallery_urls as $url) {
                if (!empty($url)) {
                    $this->set_product_image($product_id, $url, false);
                }
            }
        }
    }
    
    private function set_product_image($product_id, $image_url, $is_featured = false) {
        // Check if image already exists
        $existing_attachments = get_attached_media('image', $product_id);
        foreach ($existing_attachments as $attachment) {
            if (get_post_meta($attachment->ID, '_source_url', true) === $image_url) {
                if ($is_featured) {
                    set_post_thumbnail($product_id, $attachment->ID);
                }
                return $attachment->ID;
            }
        }
        
        // Download and attach the image
        $image_data = wp_remote_get($image_url, array('timeout' => 30));
        if (is_wp_error($image_data) || wp_remote_retrieve_response_code($image_data) !== 200) {
            return false;
        }
        
        $image_content = wp_remote_retrieve_body($image_data);
        $filename = basename(parse_url($image_url, PHP_URL_PATH));
        
        if (empty($filename) || strpos($filename, '.') === false) {
            $filename = 'product-image-' . time() . '.jpg';
        }
        
        // Upload the image
        $upload = wp_upload_bits($filename, null, $image_content);
        if ($upload['error']) return false;
        
        // Create attachment
        $attachment_data = array(
            'post_title' => sanitize_file_name($filename),
            'post_content' => '',
            'post_status' => 'inherit',
            'post_parent' => $product_id,
            'post_mime_type' => wp_get_image_mime($upload['file'])
        );
        
        $attachment_id = wp_insert_attachment($attachment_data, $upload['file'], $product_id);
        
        if ($attachment_id) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            $attachment_metadata = wp_generate_attachment_metadata($attachment_id, $upload['file']);
            wp_update_attachment_metadata($attachment_id, $attachment_metadata);
            
            // Store source URL for future reference
            update_post_meta($attachment_id, '_source_url', $image_url);
            
            if ($is_featured) {
                set_post_thumbnail($product_id, $attachment_id);
            } else {
                $this->add_to_product_gallery($product_id, $attachment_id);
            }
        }
        
        return $attachment_id;
    }
    
    private function add_to_product_gallery($product_id, $attachment_id) {
        $existing_gallery = get_post_meta($product_id, '_product_image_gallery', true);
        $gallery_ids = !empty($existing_gallery) ? explode(',', $existing_gallery) : array();
        
        if (!in_array($attachment_id, $gallery_ids)) {
            $gallery_ids[] = $attachment_id;
            update_post_meta($product_id, '_product_image_gallery', implode(',', $gallery_ids));
        }
    }
}

// Initialize the plugin
new WC_Google_Sheets_Sync_Pro();

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    wp_clear_scheduled_hook('wc_gsheets_auto_sync');
    wp_clear_scheduled_hook('process_gsheets_sync_queue');
});
?>