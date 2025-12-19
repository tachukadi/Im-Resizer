<?php
/**
 * Plugin Name: Im Resizer
 * Plugin URI: https://github.com/tachukadi/im-resizer
 * Description: Automatically resize images on upload and batch process existing images to save hosting space
 * Version: 1.0.5
 * Author: Sachin Solanki
 * Author URI: https://github.com/tachukadi
 * License: GPL v2 or later
 * Text Domain: im-resizer
 */

if (!defined('ABSPATH')) {
    exit;
}

class ImResizer {
    
    private static $instance = null;
    private $option_name = 'im_resizer_settings';
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Register settings
        add_action('admin_init', array($this, 'register_settings'));
        
        // AJAX handlers
        add_action('wp_ajax_im_resizer_scan', array($this, 'ajax_scan_images'));
        add_action('wp_ajax_im_resizer_process', array($this, 'ajax_process_images'));
        add_action('wp_ajax_im_resizer_get_batch', array($this, 'ajax_get_batch'));
        add_action('wp_ajax_im_resizer_clear_locks', array($this, 'ajax_clear_locks'));
        
        // Auto resize on upload
        add_filter('wp_handle_upload', array($this, 'auto_resize_on_upload'));
        
        // Enqueue scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    public function add_admin_menu() {
        add_menu_page(
            'Im Resizer',
            'Im Resizer',
            'manage_options',
            'im-resizer',
            array($this, 'admin_page'),
            'dashicons-format-image',
            80
        );
    }
    
    public function register_settings() {
        register_setting('im_resizer_settings_group', $this->option_name);
    }
    
    public function get_default_settings() {
        return array(
            'max_width' => 1920,
            'max_height' => 1920,
            'batch_size' => 20,
            'auto_resize' => 0,
            'quality' => 85,
            'batch_delay' => 2000,
            'max_concurrent' => 1
        );
    }
    
    public function get_settings() {
        $defaults = $this->get_default_settings();
        $settings = get_option($this->option_name, $defaults);
        return wp_parse_args($settings, $defaults);
    }
    
    public function enqueue_admin_scripts($hook) {
        if ('toplevel_page_im-resizer' !== $hook) {
            return;
        }
        
        wp_enqueue_style('im-resizer-admin', plugin_dir_url(__FILE__) . 'css/admin.css', array(), '1.0.0');
        wp_enqueue_script('im-resizer-admin', plugin_dir_url(__FILE__) . 'js/admin.js', array('jquery'), '1.0.0', true);
        
        wp_localize_script('im-resizer-admin', 'imResizerAjax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('im_resizer_nonce')
        ));
    }
    
    public function admin_page() {
        $settings = $this->get_settings();
        ?>
        <div class="wrap im-resizer-wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="im-resizer-container">
                <div class="im-resizer-settings-panel">
                    <h2>Settings</h2>
                    <form method="post" action="options.php" id="im-resizer-settings-form">
                        <?php
                        settings_fields('im_resizer_settings_group');
                        ?>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="max_width">Max Width (px)</label>
                                </th>
                                <td>
                                    <input type="number" id="max_width" name="<?php echo $this->option_name; ?>[max_width]" 
                                           value="<?php echo esc_attr($settings['max_width']); ?>" 
                                           min="100" max="10000" step="1" class="regular-text">
                                    <p class="description">Maximum image width in pixels</p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="max_height">Max Height (px)</label>
                                </th>
                                <td>
                                    <input type="number" id="max_height" name="<?php echo $this->option_name; ?>[max_height]" 
                                           value="<?php echo esc_attr($settings['max_height']); ?>" 
                                           min="100" max="10000" step="1" class="regular-text">
                                    <p class="description">Maximum image height in pixels</p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="quality">JPEG Quality</label>
                                </th>
                                <td>
                                    <input type="number" id="quality" name="<?php echo $this->option_name; ?>[quality]" 
                                           value="<?php echo esc_attr($settings['quality']); ?>" 
                                           min="1" max="100" step="1" class="regular-text">
                                    <p class="description">JPEG compression quality (1-100, higher is better quality)</p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="batch_size">Batch Size</label>
                                </th>
                                <td>
                                    <select id="batch_size" name="<?php echo $this->option_name; ?>[batch_size]">
                                        <?php
                                        $batch_sizes = array(5, 10, 15, 20, 30, 40, 50);
                                        foreach ($batch_sizes as $size) {
                                            $selected = selected($settings['batch_size'], $size, false);
                                            echo "<option value='{$size}' {$selected}>{$size}</option>";
                                        }
                                        ?>
                                    </select>
                                    <p class="description">Number of images to process per batch</p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="batch_delay">Batch Delay (ms)</label>
                                </th>
                                <td>
                                    <select id="batch_delay" name="<?php echo $this->option_name; ?>[batch_delay]">
                                        <?php
                                        $delays = array(
                                            '1000' => '1 second',
                                            '2000' => '2 seconds',
                                            '3000' => '3 seconds',
                                            '5000' => '5 seconds',
                                            '10000' => '10 seconds'
                                        );
                                        foreach ($delays as $value => $label) {
                                            $selected = selected($settings['batch_delay'], $value, false);
                                            echo "<option value='{$value}' {$selected}>{$label}</option>";
                                        }
                                        ?>
                                    </select>
                                    <p class="description">Delay between batches to reduce server load (prevents PHP-FPM overload)</p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="max_concurrent">Max Concurrent Requests</label>
                                </th>
                                <td>
                                    <select id="max_concurrent" name="<?php echo $this->option_name; ?>[max_concurrent]">
                                        <?php
                                        $concurrent = array(1 => '1 (Safest)', 2 => '2', 3 => '3');
                                        foreach ($concurrent as $value => $label) {
                                            $selected = selected($settings['max_concurrent'], $value, false);
                                            echo "<option value='{$value}' {$selected}>{$label}</option>";
                                        }
                                        ?>
                                    </select>
                                    <p class="description">Maximum simultaneous processing requests (keep at 1 for PHP-FPM limit of 5)</p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="auto_resize">Auto Resize on Upload</label>
                                </th>
                                <td>
                                    <label class="im-resizer-toggle">
                                        <input type="checkbox" id="auto_resize" 
                                               name="<?php echo $this->option_name; ?>[auto_resize]" 
                                               value="1" <?php checked($settings['auto_resize'], 1); ?>>
                                        <span class="im-resizer-toggle-slider"></span>
                                    </label>
                                    <p class="description">Automatically resize images when uploaded to WordPress</p>
                                </td>
                            </tr>
                        </table>
                        
                        <?php submit_button('Save Settings'); ?>
                    </form>
                </div>
                
                <div class="im-resizer-process-panel">
                    <h2>Batch Processing</h2>
                    
                    <div class="im-resizer-actions">
                        <button type="button" class="button button-primary" id="im-resizer-scan">
                            <span class="dashicons dashicons-search"></span> Scan Images
                        </button>
                        <button type="button" class="button button-primary" id="im-resizer-process" disabled>
                            <span class="dashicons dashicons-image-rotate"></span> Process Images
                        </button>
                        <button type="button" class="button" id="im-resizer-stop" disabled>
                            <span class="dashicons dashicons-no"></span> Stop Processing
                        </button>
                        <button type="button" class="button" id="im-resizer-clear-locks" title="Clear processing locks if stuck">
                            <span class="dashicons dashicons-unlock"></span> Clear Locks
                        </button>
                    </div>
                    
                    <div class="im-resizer-stats" id="im-resizer-stats" style="display:none;">
                        <div class="stat-item">
                            <span class="stat-label">Total Images Found:</span>
                            <span class="stat-value" id="total-images">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Images Needing Resize:</span>
                            <span class="stat-value" id="oversized-images">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Total Size:</span>
                            <span class="stat-value" id="total-size">0 MB</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Processed:</span>
                            <span class="stat-value" id="processed-count">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Failed:</span>
                            <span class="stat-value" id="failed-count">0</span>
                        </div>
                    </div>
                    
                    <div class="im-resizer-progress" id="im-resizer-progress" style="display:none;">
                        <div class="progress-bar">
                            <div class="progress-fill" id="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text" id="progress-text">0%</div>
                    </div>
                    
                    <div class="im-resizer-log-container">
                        <h3>Processing Log</h3>
                        <div class="im-resizer-log" id="im-resizer-log">
                            <div class="log-empty">No activity yet. Click "Scan Images" to start.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function ajax_scan_images() {
        check_ajax_referer('im_resizer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        // Check if another scan is running
        $lock = get_transient('im_resizer_scan_lock');
        if ($lock) {
            // Check if lock is stale (older than 15 minutes)
            if ((time() - $lock) > 900) {
                delete_transient('im_resizer_scan_lock');
            } else {
                wp_send_json_error('Another scan is currently running. Please wait.');
            }
        }
        
        // Set a lock with current timestamp
        set_transient('im_resizer_scan_lock', time(), 900); // 15 minute timeout
        
        try {
            set_time_limit(0);
            ini_set('memory_limit', '512M');
            
            $settings = $this->get_settings();
            $upload_dir = wp_upload_dir();
            $base_dir = $upload_dir['basedir'];
            
            if (!is_dir($base_dir)) {
                delete_transient('im_resizer_scan_lock');
                wp_send_json_error('Upload directory not found');
            }
            
            $images = $this->scan_directory($base_dir, $settings);
            
            // Store in transient for processing
            set_transient('im_resizer_scan_results', $images, HOUR_IN_SECONDS);
            
            $total_size = 0;
            $oversized_count = 0;
            
            foreach ($images as $image) {
                $total_size += $image['size'];
                if ($image['needs_resize']) {
                    $oversized_count++;
                }
            }
            
            // Release the lock
            delete_transient('im_resizer_scan_lock');
            
            wp_send_json_success(array(
                'total' => count($images),
                'oversized' => $oversized_count,
                'total_size' => $this->format_bytes($total_size),
                'images' => $images
            ));
            
        } catch (Exception $e) {
            // Always release the lock on error
            delete_transient('im_resizer_scan_lock');
            wp_send_json_error('Scan error: ' . $e->getMessage());
        }
    }
    
    private function scan_directory($dir, $settings) {
        $images = array();
        $allowed_extensions = array('jpg', 'jpeg', 'png', 'bmp', 'gif');
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $extension = strtolower($file->getExtension());
                
                if (in_array($extension, $allowed_extensions)) {
                    $filepath = $file->getPathname();
                    $size = $file->getSize();
                    
                    // Get image dimensions
                    $image_data = @getimagesize($filepath);
                    
                    if ($image_data !== false) {
                        $width = $image_data[0];
                        $height = $image_data[1];
                        
                        $needs_resize = ($width > $settings['max_width'] || $height > $settings['max_height']);
                        
                        $images[] = array(
                            'path' => $filepath,
                            'filename' => basename($filepath),
                            'size' => $size,
                            'width' => $width,
                            'height' => $height,
                            'needs_resize' => $needs_resize
                        );
                    }
                }
            }
        }
        
        return $images;
    }
    
    public function ajax_get_batch() {
        check_ajax_referer('im_resizer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        $settings = $this->get_settings();
        $batch_size = $settings['batch_size'];
        
        $images = get_transient('im_resizer_scan_results');
        
        if ($images === false) {
            wp_send_json_error('No scan results found. Please scan first.');
        }
        
        // Filter only images that need resizing
        $oversized = array_filter($images, function($img) {
            return $img['needs_resize'];
        });
        
        $oversized = array_values($oversized);
        $batch = array_slice($oversized, $offset, $batch_size);
        
        wp_send_json_success(array(
            'batch' => $batch,
            'has_more' => ($offset + $batch_size) < count($oversized),
            'total' => count($oversized)
        ));
    }
    
    public function ajax_clear_locks() {
        check_ajax_referer('im_resizer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        delete_transient('im_resizer_processing_lock');
        delete_transient('im_resizer_scan_lock');
        
        wp_send_json_success('Locks cleared successfully');
    }
    
    public function ajax_process_images() {
        check_ajax_referer('im_resizer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        // Check if another process is running
        $lock = get_transient('im_resizer_processing_lock');
        if ($lock) {
            // Check if lock is stale (older than 5 minutes)
            if ((time() - $lock) > 300) {
                delete_transient('im_resizer_processing_lock');
            } else {
                wp_send_json_error('Another batch is currently processing. Please wait.');
            }
        }
        
        // Set a lock with current timestamp
        set_transient('im_resizer_processing_lock', time(), 300); // 5 minute timeout
        
        try {
            set_time_limit(0);
            ini_set('memory_limit', '512M');
            
            $images = isset($_POST['images']) ? json_decode(stripslashes($_POST['images']), true) : array();
            
            if (empty($images) || !is_array($images)) {
                delete_transient('im_resizer_processing_lock');
                wp_send_json_error('No images provided for processing');
            }
            
            $settings = $this->get_settings();
            $results = array();
            
            foreach ($images as $image) {
                try {
                    $result = $this->resize_image($image['path'], $settings);
                    $results[] = array(
                        'filename' => $image['filename'],
                        'original_size' => $this->format_bytes($image['size']),
                        'original_dimensions' => $image['width'] . 'x' . $image['height'],
                        'success' => $result['success'],
                        'message' => $result['message'],
                        'new_size' => isset($result['new_size']) ? $this->format_bytes($result['new_size']) : '',
                        'new_dimensions' => isset($result['new_dimensions']) ? $result['new_dimensions'] : ''
                    );
                } catch (Exception $e) {
                    $results[] = array(
                        'filename' => $image['filename'],
                        'original_size' => $this->format_bytes($image['size']),
                        'original_dimensions' => $image['width'] . 'x' . $image['height'],
                        'success' => false,
                        'message' => 'Exception: ' . $e->getMessage(),
                        'new_size' => '',
                        'new_dimensions' => ''
                    );
                }
                
                // Small delay between images to reduce load
                usleep(100000); // 0.1 second
            }
            
            // Release the lock
            delete_transient('im_resizer_processing_lock');
            
            wp_send_json_success($results);
            
        } catch (Exception $e) {
            // Always release the lock on error
            delete_transient('im_resizer_processing_lock');
            wp_send_json_error('Processing error: ' . $e->getMessage());
        }
    }
    
    private function resize_image($filepath, $settings) {
        try {
            if (!file_exists($filepath)) {
                return array(
                    'success' => false,
                    'message' => 'File not found'
                );
            }
            
            $image_data = @getimagesize($filepath);
            
            if ($image_data === false) {
                return array(
                    'success' => false,
                    'message' => 'Invalid image file'
                );
            }
            
            $width = $image_data[0];
            $height = $image_data[1];
            $mime_type = $image_data['mime'];
            
            // Calculate new dimensions
            $new_width = $width;
            $new_height = $height;
            
            if ($width > $settings['max_width'] || $height > $settings['max_height']) {
                $ratio = min($settings['max_width'] / $width, $settings['max_height'] / $height);
                $new_width = round($width * $ratio);
                $new_height = round($height * $ratio);
            }
            
            // Load image based on type
            switch ($mime_type) {
                case 'image/jpeg':
                    $source = @imagecreatefromjpeg($filepath);
                    break;
                case 'image/png':
                    $source = @imagecreatefrompng($filepath);
                    break;
                case 'image/gif':
                    $source = @imagecreatefromgif($filepath);
                    break;
                case 'image/bmp':
                case 'image/x-ms-bmp':
                    $source = @imagecreatefrombmp($filepath);
                    break;
                default:
                    return array(
                        'success' => false,
                        'message' => 'Unsupported image type'
                    );
            }
            
            if ($source === false) {
                return array(
                    'success' => false,
                    'message' => 'Failed to load image'
                );
            }
            
            // Create new image
            $destination = imagecreatetruecolor($new_width, $new_height);
            
            // Preserve transparency for PNG and GIF
            if ($mime_type === 'image/png' || $mime_type === 'image/gif') {
                imagealphablending($destination, false);
                imagesavealpha($destination, true);
                $transparent = imagecolorallocatealpha($destination, 255, 255, 255, 127);
                imagefilledrectangle($destination, 0, 0, $new_width, $new_height, $transparent);
            }
            
            // Resize
            imagecopyresampled($destination, $source, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
            
            // Save based on type
            $saved = false;
            switch ($mime_type) {
                case 'image/jpeg':
                    $saved = imagejpeg($destination, $filepath, $settings['quality']);
                    break;
                case 'image/png':
                    $saved = imagepng($destination, $filepath, 9);
                    break;
                case 'image/gif':
                    $saved = imagegif($destination, $filepath);
                    break;
                case 'image/bmp':
                case 'image/x-ms-bmp':
                    $saved = imagebmp($destination, $filepath);
                    break;
            }
            
            // Clean up
            imagedestroy($source);
            imagedestroy($destination);
            
            if ($saved) {
                clearstatcache(true, $filepath);
                $new_size = filesize($filepath);
                
                return array(
                    'success' => true,
                    'message' => 'Resized successfully',
                    'new_size' => $new_size,
                    'new_dimensions' => $new_width . 'x' . $new_height
                );
            } else {
                return array(
                    'success' => false,
                    'message' => 'Failed to save image'
                );
            }
            
        } catch (Exception $e) {
            return array(
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            );
        }
    }
    
    public function auto_resize_on_upload($file) {
        $settings = $this->get_settings();
        
        if (!$settings['auto_resize']) {
            return $file;
        }
        
        $filepath = $file['file'];
        $filetype = wp_check_filetype($filepath);
        
        $allowed_types = array('image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/bmp');
        
        if (in_array($filetype['type'], $allowed_types)) {
            $this->resize_image($filepath, $settings);
        }
        
        return $file;
    }
    
    private function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}

// Initialize plugin
ImResizer::get_instance();
