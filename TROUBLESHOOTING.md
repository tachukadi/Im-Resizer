# Im Resizer - Changelog & Troubleshooting

## Version 1.0.1 - PHP-FPM Error Handling Update

### What's Fixed

The plugin now handles server errors gracefully without getting stuck in a locked state.

### Changes Made

1. **Proper Lock Release on Errors**
   - Locks are now released even when PHP errors occur
   - Try-catch-finally pattern ensures cleanup
   - Stale lock detection (auto-clears after 5 minutes)

2. **Clear Locks Button**
   - New "Clear Locks" button in the UI
   - Manually clear stuck processing locks
   - Helpful when server errors leave locks in place

3. **Improved Error Handling**
   - Server errors (500+) now stop processing automatically
   - Prevents infinite retry loops on persistent errors
   - Better error messages in the log

4. **Smart Retry Logic**
   - Lock errors: Stop processing, suggest clearing locks
   - Server errors: Stop processing, clear locks first
   - Timeout errors: Continue with next batch
   - Network errors: Retry after delay

## Common Issues & Solutions

### Issue: "Another batch is currently processing" Error

**What it means**: A previous batch operation didn't complete properly and left a lock in place.

**Solutions**:
1. **Wait 5 minutes** - Locks auto-expire after 5 minutes
2. **Click "Clear Locks"** - Immediately clears all locks
3. **Check server logs** - Look for PHP errors in `/var/log/` or cPanel error log

**Why it happens**:
- PHP fatal error during processing
- Server timeout (max_execution_time exceeded)
- Out of memory error
- Server crash or restart

### Issue: "Internal Server Error" (500)

**What it means**: PHP encountered a fatal error during image processing.

**Common Causes & Solutions**:

1. **Memory Limit Too Low**
   - **Symptom**: Error after processing a few large images
   - **Solution**: Increase PHP memory_limit
   ```php
   // Add to wp-config.php
   define('WP_MEMORY_LIMIT', '512M');
   ```

2. **Missing GD Library**
   - **Symptom**: Errors on first image processing attempt
   - **Check**: Run `php -m | grep gd` in terminal
   - **Solution**: Install PHP GD extension
   ```bash
   # Ubuntu/Debian
   sudo apt-get install php-gd
   sudo service apache2 restart
   
   # CentOS/RHEL
   sudo yum install php-gd
   sudo service httpd restart
   ```

3. **File Permission Issues**
   - **Symptom**: "Failed to save image" in log
   - **Solution**: Fix permissions
   ```bash
   chmod -R 755 wp-content/uploads
   chown -R www-data:www-data wp-content/uploads
   ```

4. **Corrupted Image Files**
   - **Symptom**: Specific images always fail
   - **Solution**: Skip or delete corrupted images
   - **Indicator**: "Invalid image file" in log

5. **Max Execution Time**
   - **Symptom**: Processing stops mid-batch
   - **Solution**: Increase max_execution_time
   ```php
   // Add to wp-config.php
   set_time_limit(300); // 5 minutes
   ```

### Issue: Processing Extremely Slow

**Causes & Solutions**:

1. **Batch Size Too Small**
   - **Current**: 5-10 images per batch
   - **Try**: Increase to 15-20
   - **Result**: Fewer HTTP requests, faster overall

2. **Batch Delay Too Long**
   - **Current**: 5-10 seconds
   - **Try**: Reduce to 2-3 seconds
   - **Note**: Monitor server load

3. **Large Image Files**
   - **Symptom**: Each batch takes 30+ seconds
   - **Cause**: Processing 10MB+ images
   - **Solution**: 
     - Reduce batch size to 5
     - Increase memory limit
     - Process during off-peak hours

### Issue: Website Slow During Processing

**What it means**: Too many PHP-FPM processes being used.

**Solutions**:

1. **Increase Batch Delay**
   - Change from 2 seconds to 5 seconds
   - Gives more breathing room for regular traffic

2. **Reduce Batch Size**
   - Change from 20 to 10 images
   - Uses less resources per batch

3. **Ensure Max Concurrent = 1**
   - Check settings page
   - Never set higher than 1 on shared hosting

4. **Process During Off-Hours**
   - Run processing at 2-4 AM
   - Minimal user impact

### Issue: Some Images Not Resizing

**Possible Causes**:

1. **Already Correct Size**
   - Check original dimensions in log
   - If within max width/height, skip is normal

2. **Unsupported Format**
   - Check file extension
   - Supported: JPG, JPEG, PNG, GIF, BMP
   - Not supported: WEBP, TIFF, SVG

3. **File Permissions**
   - Plugin can't write to file
   - Fix: `chmod 644 filename.jpg`

4. **Locked by Another Process**
   - File in use by backup/sync software
   - Wait and try again later

## Server Requirements Check

### Minimum Requirements
```
PHP: 7.4+
Memory: 256MB (512MB recommended)
GD Library: Enabled
max_execution_time: 300 (5 minutes)
post_max_size: 32M
upload_max_filesize: 32M
```

### Check Your Settings
Add this to a PHP file and visit it in browser:
```php
<?php
phpinfo();
```

Look for:
- `memory_limit`
- `max_execution_time`
- `GD Support` (should say "enabled")

## Debugging Steps

### 1. Enable WordPress Debug Mode
```php
// Add to wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

Check `/wp-content/debug.log` for errors.

### 2. Check PHP Error Log
```bash
# Common locations
/var/log/php_errors.log
/var/log/apache2/error.log
/var/log/nginx/error.log
~/logs/error.log (cPanel)
```

### 3. Test Single Image
1. Find a failing image from the log
2. Try to edit it manually in WordPress
3. If WordPress can't edit it, file may be corrupted

### 4. Check Server Resources
```bash
# Check available disk space
df -h

# Check memory usage
free -m

# Check PHP-FPM processes
ps aux | grep php-fpm | wc -l
```

## Safe Processing Workflow

### Before Starting
1. **Backup everything** - Use a plugin like UpdraftPlus
2. **Test on staging** - If available
3. **Check server resources** - Ensure adequate space/memory
4. **Start small** - Process 10 images as a test
5. **Monitor** - Watch the log and website responsiveness

### During Processing
1. **Keep browser tab open** - Don't close or refresh
2. **Don't start multiple processes** - One at a time only
3. **Monitor website** - Check in another tab occasionally
4. **Watch the log** - Look for patterns in failures

### If Something Goes Wrong
1. **Stop processing** - Click "Stop" button
2. **Clear locks** - Click "Clear Locks" button
3. **Check logs** - Look for error messages
4. **Fix the issue** - See troubleshooting above
5. **Resume** - Click "Process" again (it will continue where it left off)

## Performance Tips

### For Large Sites (1000+ images)
- Process in off-peak hours
- Batch size: 10-15
- Batch delay: 3-5 seconds
- Disable auto-resize until done
- Enable after bulk processing

### For Small Sites (<500 images)
- Can process anytime
- Batch size: 20-30
- Batch delay: 2 seconds
- Enable auto-resize immediately

### For Shared Hosting
- Process during night hours
- Batch size: 5-10 (small)
- Batch delay: 5 seconds (long)
- Max concurrent: 1 (always)
- Check with host about scheduled tasks

## Getting Help

If issues persist:

1. **Note the error** - Copy exact error message from log
2. **Check server specs** - PHP version, memory limit, etc.
3. **Document settings** - What batch size/delay you used
4. **Check server logs** - Look for PHP errors
5. **Contact host** - They may see server-side issues

## Version History

### Version 1.0.1 (Current)
- Fixed: Lock not releasing on errors
- Added: Clear Locks button
- Added: Stale lock detection
- Added: Smart error handling
- Added: Server error detection
- Improved: Retry logic
- Improved: Error messages

### Version 1.0.0
- Initial release
- Basic batch processing
- PHP-FPM optimization
- Auto-resize on upload
