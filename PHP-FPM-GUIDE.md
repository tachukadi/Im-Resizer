# PHP-FPM Configuration Guide for Im Resizer

## Understanding PHP-FPM Limits

PHP-FPM (FastCGI Process Manager) controls how many PHP processes can run simultaneously on your server. When this limit is reached, your website can become slow or unavailable.

### Common PHP-FPM Configurations

**Shared Hosting**: Typically 5-10 processes
**VPS/Cloud**: 10-25 processes  
**Dedicated Server**: 25-100+ processes

## Checking Your PHP-FPM Limit

### Method 1: Contact Your Host
Ask your hosting provider: "What is my PHP-FPM process limit?"

### Method 2: Check Configuration Files
SSH into your server and check:

```bash
# For cPanel/WHM servers
cat /opt/cpanel/ea-php*/root/etc/php-fpm.d/www.conf | grep "pm.max_children"

# For Ubuntu/Debian
cat /etc/php/*/fpm/pool.d/www.conf | grep "pm.max_children"

# For CentOS/RHEL
cat /etc/php-fpm.d/www.conf | grep "pm.max_children"
```

The `pm.max_children` value is your PHP-FPM limit.

### Method 3: Monitor via Tools
- **New Relic**: Shows PHP-FPM usage
- **WHM/cPanel**: "Service Status" → PHP-FPM
- **Plesk**: Tools & Settings → PHP Settings

## Optimal Im Resizer Settings by Server Type

### Shared Hosting (5 PHP-FPM processes)
```
Batch Size: 5-10
Batch Delay: 3-5 seconds
Max Concurrent Requests: 1
```

**Why**: Leaves 4 processes for regular website traffic

### VPS/Small Cloud (10-15 PHP-FPM processes)
```
Batch Size: 10-15
Batch Delay: 2-3 seconds
Max Concurrent Requests: 1
```

**Why**: Balances processing speed with server availability

### Larger VPS/Cloud (20-30 PHP-FPM processes)
```
Batch Size: 20-30
Batch Delay: 2 seconds
Max Concurrent Requests: 1-2
```

**Why**: Can handle more concurrent processing

### Dedicated Server (50+ PHP-FPM processes)
```
Batch Size: 30-50
Batch Delay: 1-2 seconds
Max Concurrent Requests: 2-3
```

**Why**: Maximum performance with minimal risk

## Signs of PHP-FPM Overload

If you see these symptoms during batch processing:

1. **502 Bad Gateway errors**
   - All PHP-FPM processes are busy
   - **Solution**: Increase batch delay to 5 seconds

2. **Website becomes slow**
   - Not enough processes for regular traffic
   - **Solution**: Decrease batch size to 5-10

3. **Batch processing fails frequently**
   - Timeout due to resource exhaustion
   - **Solution**: Increase batch delay, decrease batch size

4. **"Another batch is currently processing" errors**
   - This is normal - the plugin is protecting your server
   - Wait for current batch to finish

## How Im Resizer Protects Your Server

### 1. Request Locking
```php
// Server-side transient lock (2 minutes)
set_transient('im_resizer_processing_lock', time(), 120);
```
Only ONE batch can process at a time on the server.

### 2. JavaScript Queue
```javascript
if (this.requestInProgress) {
    // Wait for current request to complete
    return;
}
```
Browser waits for each batch to finish before requesting the next.

### 3. Configurable Delays
```javascript
setTimeout(function() {
    this.processBatch();
}.bind(this), this.batchDelay);
```
Pauses between batches to free up PHP-FPM workers.

### 4. Image-Level Delays
```php
foreach ($images as $image) {
    $this->resize_image($image['path'], $settings);
    usleep(100000); // 0.1 second pause
}
```
Small pauses between individual images in each batch.

## Best Practices

### ✅ DO:
- Start with conservative settings (small batch, long delay)
- Run a test batch of 10-20 images first
- Monitor your website during processing
- Process during low-traffic hours
- Keep Max Concurrent at 1 for most servers

### ❌ DON'T:
- Set batch size larger than your PHP-FPM limit
- Set batch delay to less than 1 second on shared hosting
- Run multiple browser tabs processing simultaneously
- Process during peak traffic hours
- Ignore "Another batch is processing" warnings

## Troubleshooting

### Problem: Processing is too slow
**Cause**: Batch delay is too long
**Solution**: 
- Reduce delay from 5s to 3s
- Increase batch size from 10 to 15

### Problem: Website becomes unavailable
**Cause**: Too many PHP-FPM processes used
**Solution**:
- Increase delay to 5-10 seconds
- Reduce batch size to 5-10
- Ensure Max Concurrent is set to 1

### Problem: Batches keep failing
**Cause**: Server timeout or memory issues
**Solution**:
- Reduce batch size to 5
- Increase batch delay to 5 seconds
- Check server memory limits (increase if possible)

### Problem: "Another batch is processing" persists
**Cause**: Previous batch crashed and left a lock
**Solution**:
```php
// In WordPress, delete the transient:
delete_transient('im_resizer_processing_lock');
```
Or wait 2 minutes for the lock to expire automatically.

## Monitoring During Processing

While processing is running, monitor:

1. **Website Response Time**
   - Open your site in another tab
   - It should load normally
   - If slow, stop processing and adjust settings

2. **Server Load** (if you have access)
   ```bash
   top
   # Watch CPU and memory usage
   ```

3. **Processing Log**
   - Check for consistent success messages
   - Look for patterns in failures

## Example Calculation

**Scenario**: 1000 images need resizing, PHP-FPM limit of 5

**Settings**:
- Batch Size: 10
- Batch Delay: 3 seconds

**Calculation**:
- Batches needed: 1000 ÷ 10 = 100 batches
- Time per batch: ~10 seconds processing + 3 seconds delay = 13 seconds
- Total time: 100 × 13 = 1,300 seconds ≈ **22 minutes**

**Resource usage**:
- 1 PHP-FPM process during processing
- 4 processes available for website traffic
- Website remains fully functional

## Advanced: Custom Configuration

For advanced users who know their exact server limits:

### Formula
```
Safe Batch Size = (PHP-FPM Limit - Average Concurrent Traffic) - 2
```

**Example**:
- PHP-FPM Limit: 10
- Average Traffic: 3 concurrent users
- Reserve: 2 processes for spikes
- **Safe Batch Size**: 10 - 3 - 2 = 5

### Minimum Delay Formula
```
Minimum Delay = (Batch Processing Time × 1.5) / 1000
```

**Example**:
- Batch of 10 images takes 8 seconds
- Minimum safe delay: 8 × 1.5 = 12 seconds
- **Recommended**: Use 3-5 seconds and monitor

## Support

If you're still experiencing issues:

1. Document your settings
2. Note error messages from the log
3. Check server error logs
4. Contact your hosting provider
5. Consider upgrading hosting if resource-limited

---

**Remember**: It's always safer to start with conservative settings and gradually increase performance once you understand your server's capabilities.
