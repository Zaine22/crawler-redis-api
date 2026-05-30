# Deployment Guide - Crawler Redis API Gateway

This guide provides step-by-step instructions for deploying the Crawler Redis API Gateway to the production server (34.80.34.114).

## Prerequisites

- Server: 34.80.34.114 (with Redis at 192.168.0.9)
- PHP 8.3+ with extensions: redis, mbstring, xml, curl, zip
- Composer
- Nginx
- Redis Server running on localhost or 192.168.0.9
- SSL Certificate (Let's Encrypt or custom)
- Root/sudo access

## Deployment Steps

### 1. Server Preparation

```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install required packages
sudo apt install -y php8.3-fpm php8.3-cli php8.3-redis php8.3-mbstring \
    php8.3-xml php8.3-curl php8.3-zip php8.3-sqlite3 \
    nginx certbot python3-certbot-nginx redis-tools

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 2. Deploy Application

```bash
# Create application directory
sudo mkdir -p /var/www/crawler-redis-api
sudo chown -R $USER:$USER /var/www/crawler-redis-api

# Upload/clone the application
cd /var/www
# Option 1: Upload via SCP/SFTP
# Option 2: Git clone (if using version control)
# git clone <repository-url> crawler-redis-api

cd crawler-redis-api

# Install dependencies
composer install --no-dev --optimize-autoloader

# Set up environment
cp .env.example .env
php artisan key:generate

# Edit .env file
nano .env
```

### 3. Configure Environment (.env)

```env
APP_NAME="Crawler Redis API"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://34.80.34.114

# Redis Configuration (use internal IP)
REDIS_HOST=192.168.0.9
REDIS_PORT=6379
REDIS_PASSWORD=null

# Generate secure API keys
CRAWLER_API_KEYS=surveillance_$(openssl rand -hex 16),client_$(openssl rand -hex 16)

# Stream Configuration
CRAWLER_TASK_STREAM=crawler:task:stream
CRAWLER_RESULT_STREAM=crawler:result:stream
CRAWLER_CONSUMER_GROUP=backend_group

# Logging
LOG_CHANNEL=daily
LOG_LEVEL=info
```

### 4. Set Permissions

```bash
cd /var/www/crawler-redis-api

# Set ownership
sudo chown -R www-data:www-data storage bootstrap/cache

# Set permissions
sudo chmod -R 755 storage bootstrap/cache

# Optimize for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### 5. Configure Nginx with HTTPS

Create Nginx configuration:

```bash
sudo nano /etc/nginx/sites-available/crawler-redis-api
```

Add the following configuration:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name 34.80.34.114;

    # Redirect HTTP to HTTPS
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name 34.80.34.114;

    root /var/www/crawler-redis-api/public;
    index index.php;

    # SSL Configuration
    ssl_certificate /etc/ssl/certs/crawler-api.crt;
    ssl_certificate_key /etc/ssl/private/crawler-api.key;
    
    # SSL Security Settings
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_prefer_server_ciphers on;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;

    # Logging
    access_log /var/log/nginx/crawler-api-access.log;
    error_log /var/log/nginx/crawler-api-error.log;

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    # Rate Limiting
    limit_req_zone $binary_remote_addr zone=api_limit:10m rate=60r/m;
    limit_req zone=api_limit burst=10 nodelay;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        
        # Increase timeouts for long-polling
        fastcgi_read_timeout 60s;
        fastcgi_send_timeout 60s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    # Deny access to sensitive files
    location ~ /\.(env|git|htaccess) {
        deny all;
    }
}
```

Enable the site:

```bash
sudo ln -s /etc/nginx/sites-available/crawler-redis-api /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

### 6. SSL Certificate Setup

#### Option A: Let's Encrypt (Free)

```bash
sudo certbot --nginx -d 34.80.34.114
```

#### Option B: Self-Signed Certificate (Development/Testing)

```bash
sudo openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
    -keyout /etc/ssl/private/crawler-api.key \
    -out /etc/ssl/certs/crawler-api.crt \
    -subj "/C=US/ST=State/L=City/O=Organization/CN=34.80.34.114"
```

#### Option C: Custom Certificate

```bash
# Upload your certificate files
sudo cp your-certificate.crt /etc/ssl/certs/crawler-api.crt
sudo cp your-private-key.key /etc/ssl/private/crawler-api.key
sudo chmod 600 /etc/ssl/private/crawler-api.key
```

### 7. Configure PHP-FPM

```bash
sudo nano /etc/php/8.3/fpm/pool.d/www.conf
```

Adjust these settings:

```ini
pm = dynamic
pm.max_children = 50
pm.start_servers = 10
pm.min_spare_servers = 5
pm.max_spare_servers = 20
pm.max_requests = 500

# Increase timeouts
request_terminate_timeout = 60s
```

Restart PHP-FPM:

```bash
sudo systemctl restart php8.3-fpm
```

### 8. Test Redis Connection

```bash
# Test Redis connection from the server
redis-cli -h 192.168.0.9 -p 6379 ping
# Should return: PONG

# Test from PHP
php -r "
\$redis = new Redis();
\$redis->connect('192.168.0.9', 6379);
echo \$redis->ping() ? 'Connected!' : 'Failed!';
"
```

### 9. Test API Endpoints

```bash
# Health check (no auth)
curl https://34.80.34.114/health

# Test with API key
API_KEY="your-api-key-from-env"

curl -X POST https://34.80.34.114/api/v1/crawler/dispatch \
  -H "Content-Type: application/json" \
  -H "X-API-Key: $API_KEY" \
  -d '{
    "task_item_id": "test-123",
    "keywords": ["test"],
    "crawl_location": "https://example.com",
    "type": "patrol"
  }'
```

### 10. Monitoring & Logging

```bash
# View application logs
tail -f /var/www/crawler-redis-api/storage/logs/laravel.log

# View Nginx access logs
tail -f /var/log/nginx/crawler-api-access.log

# View Nginx error logs
tail -f /var/log/nginx/crawler-api-error.log

# Monitor PHP-FPM
sudo systemctl status php8.3-fpm
```

### 11. Firewall Configuration

```bash
# Allow HTTPS traffic
sudo ufw allow 443/tcp
sudo ufw allow 80/tcp  # For Let's Encrypt renewal

# Reload firewall
sudo ufw reload
sudo ufw status
```

## Post-Deployment

### 1. Save API Keys

Save the generated API keys from `.env`:

```bash
grep CRAWLER_API_KEYS /var/www/crawler-redis-api/.env
```

Provide these keys to:
- Surveillance application team
- Client's PHP service team

### 2. Set Up Log Rotation

```bash
sudo nano /etc/logrotate.d/crawler-api
```

Add:

```
/var/www/crawler-redis-api/storage/logs/*.log {
    daily
    missingok
    rotate 14
    compress
    delaycompress
    notifempty
    create 0640 www-data www-data
    sharedscripts
}
```

### 3. Set Up Monitoring (Optional)

```bash
# Install monitoring tools
sudo apt install -y htop iotop nethogs

# Monitor API health
watch -n 10 'curl -s https://34.80.34.114/health | jq'
```

## Troubleshooting

### Issue: 502 Bad Gateway

```bash
# Check PHP-FPM status
sudo systemctl status php8.3-fpm

# Check PHP-FPM logs
sudo tail -f /var/log/php8.3-fpm.log

# Restart PHP-FPM
sudo systemctl restart php8.3-fpm
```

### Issue: Redis Connection Failed

```bash
# Check Redis is running
redis-cli -h 192.168.0.9 ping

# Check network connectivity
ping 192.168.0.9

# Check firewall rules
sudo ufw status
```

### Issue: Permission Denied

```bash
# Fix permissions
cd /var/www/crawler-redis-api
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 755 storage bootstrap/cache
```

### Issue: SSL Certificate Errors

```bash
# Test SSL certificate
openssl s_client -connect 34.80.34.114:443 -servername 34.80.34.114

# Check certificate expiry
openssl x509 -in /etc/ssl/certs/crawler-api.crt -noout -dates
```

## Maintenance

### Update Application

```bash
cd /var/www/crawler-redis-api

# Backup current version
sudo tar -czf ../crawler-api-backup-$(date +%Y%m%d).tar.gz .

# Pull updates (if using git)
git pull origin main

# Update dependencies
composer install --no-dev --optimize-autoloader

# Clear and rebuild cache
php artisan config:clear
php artisan cache:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Restart services
sudo systemctl reload php8.3-fpm
sudo systemctl reload nginx
```

### Renew SSL Certificate (Let's Encrypt)

```bash
# Test renewal
sudo certbot renew --dry-run

# Renew (automatic via cron)
sudo certbot renew
```

## Security Checklist

- ✅ HTTPS enabled with valid SSL certificate
- ✅ API key authentication required
- ✅ Rate limiting configured
- ✅ Firewall rules in place
- ✅ Debug mode disabled in production
- ✅ Sensitive files protected (.env, .git)
- ✅ Security headers configured
- ✅ Log rotation enabled
- ✅ Regular backups scheduled
- ✅ Monitoring in place

## Support

For deployment issues, contact the development team with:
- Error logs from `/var/www/crawler-redis-api/storage/logs/laravel.log`
- Nginx error logs from `/var/log/nginx/crawler-api-error.log`
- Server details and configuration
