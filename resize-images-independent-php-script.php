<?php
/**
 * Standalone Image Resizer Script by Sachin Solanki - https://forward.co.in
 * 
 * Run this script via:
 * Rename this file to resize-images.php
 * - Command line: php resize-images.php
 * - Browser: http://yoursite.com/resize-images.php
 * 
 * Configure settings below and run. Results shown at the end.
 */

// ============================================================================
// CONFIGURATION - EDIT THESE SETTINGS
// ============================================================================

// Directory to scan (absolute path)
// Example: /home/username/public_html/wp-content/uploads
$SCAN_DIRECTORY = '/home/username/public_html/wp-content/uploads';

// Maximum image dimensions
$MAX_WIDTH = 1920;
$MAX_HEIGHT = 1080;

// JPEG quality (1-100, higher is better quality)
$JPEG_QUALITY = 95;

// How many images to process per batch (set this to limit how many images to process)
// Set to 0 to process ALL images
$BATCH_SIZE = 20;

// Skip images that are already smaller than max dimensions
$SKIP_SMALLER = true;

// Process subdirectories recursively
$RECURSIVE = true;

// Supported image extensions
$ALLOWED_EXTENSIONS = array('jpg', 'jpeg', 'png', 'gif', 'bmp');

// Time limit (0 = unlimited)
set_time_limit(0);
ini_set('memory_limit', '512M');

// ============================================================================
// DO NOT EDIT BELOW THIS LINE
// ============================================================================

// Check if running from CLI or browser
$is_cli = (php_sapi_name() === 'cli');

// Output functions
function output($message, $type = 'info') {
    global $is_cli;
    
    $colors = array(
        'success' => "\033[32m",
        'error' => "\033[31m",
        'warning' => "\033[33m",
        'info' => "\033[36m",
        'reset' => "\033[0m"
    );
    
    if ($is_cli) {
        $color = isset($colors[$type]) ? $colors[$type] : '';
        $reset = $colors['reset'];
        echo $color . $message . $reset . "\n";
    } else {
        $style = array(
            'success' => 'color: green;',
            'error' => 'color: red;',
            'warning' => 'color: orange;',
            'info' => 'color: blue;'
        );
        $css = isset($style[$type]) ? $style[$type] : '';
        echo "<div style='$css margin: 5px 0;'>$message</div>";
    }
}

function output_header($text) {
    global $is_cli;
    if ($is_cli) {
        echo "\n" . str_repeat('=', 70) . "\n";
        echo $text . "\n";
        echo str_repeat('=', 70) . "\n\n";
    } else {
        echo "<h2 style='margin-top: 20px; border-bottom: 2px solid #333; padding-bottom: 10px;'>$text</h2>";
    }
}

function format_bytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB');
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

// Start HTML output if browser
if (!$is_cli) {
    echo '<!DOCTYPE html>
<html>
<head>
    <title>Image Resizer</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .stats { background: #f0f0f0; padding: 15px; margin: 10px 0; border-radius: 5px; }
        .stat-item { display: inline-block; margin-right: 30px; }
        .stat-label { font-weight: bold; }
    </style>
</head>
<body>
<div class="container">';
}

// Validate configuration
output_header('Image Resizer - Configuration');
output("Scan Directory: $SCAN_DIRECTORY");
output("Max Dimensions: {$MAX_WIDTH}x{$MAX_HEIGHT}");
output("JPEG Quality: $JPEG_QUALITY");
output("Batch Size: " . ($BATCH_SIZE > 0 ? $BATCH_SIZE : 'ALL'));
output("Skip Smaller: " . ($SKIP_SMALLER ? 'Yes' : 'No'));
output("Recursive: " . ($RECURSIVE ? 'Yes' : 'No'));

// Check if directory exists
if (!is_dir($SCAN_DIRECTORY)) {
    output("ERROR: Directory does not exist: $SCAN_DIRECTORY", 'error');
    exit(1);
}

// Check if directory is readable
if (!is_readable($SCAN_DIRECTORY)) {
    output("ERROR: Directory is not readable: $SCAN_DIRECTORY", 'error');
    exit(1);
}

// Check for GD library
if (!extension_loaded('gd')) {
    output("ERROR: GD library is not installed. Required for image processing.", 'error');
    exit(1);
}

output("Configuration validated successfully!", 'success');

// ============================================================================
// SCAN FOR IMAGES
// ============================================================================

output_header('Scanning for Images');
output("Scanning directory...");

$start_time = microtime(true);
$images_found = array();

function scan_directory($dir, $recursive = true) {
    global $ALLOWED_EXTENSIONS, $images_found, $MAX_WIDTH, $MAX_HEIGHT, $SKIP_SMALLER;
    
    try {
        if ($recursive) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
        } else {
            $iterator = new DirectoryIterator($dir);
        }
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $extension = strtolower(pathinfo($file->getPathname(), PATHINFO_EXTENSION));
                
                if (in_array($extension, $ALLOWED_EXTENSIONS)) {
                    $filepath = $file->getPathname();
                    $size = $file->getSize();
                    
                    // Get image dimensions
                    $image_data = @getimagesize($filepath);
                    
                    if ($image_data !== false) {
                        $width = $image_data[0];
                        $height = $image_data[1];
                        
                        $needs_resize = ($width > $MAX_WIDTH || $height > $MAX_HEIGHT);
                        
                        if (!$SKIP_SMALLER || $needs_resize) {
                            $images_found[] = array(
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
        }
    } catch (Exception $e) {
        output("Warning: Error scanning directory: " . $e->getMessage(), 'warning');
    }
}

scan_directory($SCAN_DIRECTORY, $RECURSIVE);

$scan_time = microtime(true) - $start_time;

output("Scan completed in " . round($scan_time, 2) . " seconds", 'success');
output("Total images found: " . count($images_found));

// Filter images that need resizing
$images_to_process = array_filter($images_found, function($img) {
    return $img['needs_resize'];
});

output("Images needing resize: " . count($images_to_process), 'info');

if (count($images_to_process) === 0) {
    output("No images need resizing. All done!", 'success');
    if (!$is_cli) {
        echo '</div></body></html>';
    }
    exit(0);
}

// Calculate total size
$total_size = array_sum(array_column($images_to_process, 'size'));
output("Total size of oversized images: " . format_bytes($total_size), 'info');

// Limit to batch size if set
if ($BATCH_SIZE > 0 && count($images_to_process) > $BATCH_SIZE) {
    $images_to_process = array_slice($images_to_process, 0, $BATCH_SIZE);
    output("Processing limited to first $BATCH_SIZE images", 'warning');
}

// ============================================================================
// RESIZE IMAGES
// ============================================================================

output_header('Processing Images');
output("Starting resize process...");

$processed = 0;
$failed = 0;
$skipped = 0;
$total_saved = 0;
$results = array();

$process_start = microtime(true);

foreach ($images_to_process as $image) {
    $result = resize_image($image['path'], $MAX_WIDTH, $MAX_HEIGHT, $JPEG_QUALITY);
    
    if ($result['success']) {
        $processed++;
        $saved = $image['size'] - $result['new_size'];
        $total_saved += $saved;
        
        $results[] = array(
            'filename' => $image['filename'],
            'status' => 'success',
            'original_size' => $image['size'],
            'new_size' => $result['new_size'],
            'original_dimensions' => $image['width'] . 'x' . $image['height'],
            'new_dimensions' => $result['new_dimensions'],
            'saved' => $saved
        );
    } else {
        $failed++;
        $results[] = array(
            'filename' => $image['filename'],
            'status' => 'failed',
            'message' => $result['message']
        );
    }
    
    // Small delay to prevent server overload
    usleep(50000); // 0.05 seconds
}

$process_time = microtime(true) - $process_start;

// ============================================================================
// RESIZE FUNCTION
// ============================================================================

function resize_image($filepath, $max_width, $max_height, $quality) {
    try {
        if (!file_exists($filepath)) {
            return array('success' => false, 'message' => 'File not found');
        }
        
        if (!is_writable($filepath)) {
            return array('success' => false, 'message' => 'File not writable');
        }
        
        $image_data = @getimagesize($filepath);
        
        if ($image_data === false) {
            return array('success' => false, 'message' => 'Invalid image');
        }
        
        $width = $image_data[0];
        $height = $image_data[1];
        $mime_type = $image_data['mime'];
        
        // Calculate new dimensions
        $new_width = $width;
        $new_height = $height;
        
        if ($width > $max_width || $height > $max_height) {
            $ratio = min($max_width / $width, $max_height / $height);
            $new_width = round($width * $ratio);
            $new_height = round($height * $ratio);
        } else {
            // Image is already smaller
            return array(
                'success' => true,
                'new_size' => filesize($filepath),
                'new_dimensions' => $width . 'x' . $height
            );
        }
        
        // Load source image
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
                if (function_exists('imagecreatefrombmp')) {
                    $source = @imagecreatefrombmp($filepath);
                } else {
                    return array('success' => false, 'message' => 'BMP not supported');
                }
                break;
            default:
                return array('success' => false, 'message' => 'Unsupported format');
        }
        
        if ($source === false) {
            return array('success' => false, 'message' => 'Failed to load image');
        }
        
        // Create new image
        $destination = imagecreatetruecolor($new_width, $new_height);
        
        if ($destination === false) {
            imagedestroy($source);
            return array('success' => false, 'message' => 'Failed to create canvas');
        }
        
        // Preserve transparency for PNG and GIF
        if ($mime_type === 'image/png' || $mime_type === 'image/gif') {
            imagealphablending($destination, false);
            imagesavealpha($destination, true);
            $transparent = imagecolorallocatealpha($destination, 255, 255, 255, 127);
            imagefilledrectangle($destination, 0, 0, $new_width, $new_height, $transparent);
        }
        
        // Resize
        $resized = imagecopyresampled($destination, $source, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
        
        if (!$resized) {
            imagedestroy($source);
            imagedestroy($destination);
            return array('success' => false, 'message' => 'Resize failed');
        }
        
        // Save
        $saved = false;
        switch ($mime_type) {
            case 'image/jpeg':
                $saved = imagejpeg($destination, $filepath, $quality);
                break;
            case 'image/png':
                $saved = imagepng($destination, $filepath, 9);
                break;
            case 'image/gif':
                $saved = imagegif($destination, $filepath);
                break;
            case 'image/bmp':
            case 'image/x-ms-bmp':
                if (function_exists('imagebmp')) {
                    $saved = imagebmp($destination, $filepath);
                }
                break;
        }
        
        // Clean up
        imagedestroy($source);
        imagedestroy($destination);
        
        if ($saved) {
            clearstatcache(true, $filepath);
            return array(
                'success' => true,
                'new_size' => filesize($filepath),
                'new_dimensions' => $new_width . 'x' . $new_height
            );
        } else {
            return array('success' => false, 'message' => 'Failed to save');
        }
        
    } catch (Exception $e) {
        return array('success' => false, 'message' => $e->getMessage());
    }
}

// ============================================================================
// DISPLAY RESULTS
// ============================================================================

output_header('Processing Results');

if (!$is_cli) {
    echo '<div class="stats">';
    echo '<div class="stat-item"><span class="stat-label">Total Processed:</span> ' . $processed . '</div>';
    echo '<div class="stat-item"><span class="stat-label">Failed:</span> ' . $failed . '</div>';
    echo '<div class="stat-item"><span class="stat-label">Time Taken:</span> ' . round($process_time, 2) . 's</div>';
    echo '<div class="stat-item"><span class="stat-label">Space Saved:</span> ' . format_bytes($total_saved) . '</div>';
    echo '</div>';
} else {
    output("Total Processed: $processed", 'success');
    output("Failed: $failed", ($failed > 0 ? 'error' : 'info'));
    output("Time Taken: " . round($process_time, 2) . " seconds");
    output("Space Saved: " . format_bytes($total_saved), 'success');
}

// Display detailed results
if ($processed > 0) {
    output_header('Successfully Processed Images');
    
    foreach ($results as $result) {
        if ($result['status'] === 'success') {
            $saved_percent = round(($result['saved'] / $result['original_size']) * 100, 1);
            $message = sprintf(
                "%s | %s -> %s | %s -> %s | Saved: %s (%s%%)",
                $result['filename'],
                $result['original_dimensions'],
                $result['new_dimensions'],
                format_bytes($result['original_size']),
                format_bytes($result['new_size']),
                format_bytes($result['saved']),
                $saved_percent
            );
            output($message, 'success');
        }
    }
}

if ($failed > 0) {
    output_header('Failed Images');
    
    foreach ($results as $result) {
        if ($result['status'] === 'failed') {
            output($result['filename'] . " - " . $result['message'], 'error');
        }
    }
}

// Final summary
$total_time = microtime(true) - $start_time;
output_header('Summary');
output("Total execution time: " . round($total_time, 2) . " seconds");
output("Average time per image: " . round($process_time / count($images_to_process), 3) . " seconds");

if ($processed > 0) {
    $avg_saved = $total_saved / $processed;
    output("Average space saved per image: " . format_bytes($avg_saved), 'success');
}

output("Script completed successfully!", 'success');

// Close HTML
if (!$is_cli) {
    echo '</div></body></html>';
}

exit(0);
