# Crawler Redis API Gateway

A Laravel-based API gateway that provides HTTPS access to Redis crawler operations. This service acts as a secure intermediary between client applications and the Redis server.

## Features

- ✅ RESTful API endpoints for crawler operations
- ✅ API Key authentication
- ✅ HTTPS/TLS support (port 443)
- ✅ Redis stream management
- ✅ Rate limiting
- ✅ Comprehensive logging
- ✅ Health check endpoint

## Requirements

- PHP 8.3+
- Redis Server
- Composer
- Nginx/Apache with SSL certificate
- Laravel 12+

## Installation

### 1. Install Dependencies

```bash
cd /path/to/crawler-redis-api
composer install --no-dev --optimize-autoloader
```

### 2. Configure Environment

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` file:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://34.80.34.114

# Redis Configuration
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null

# API Keys (comma-separated)
CRAWLER_API_KEYS=your-secure-key-1,your-secure-key-2

# Stream Configuration
CRAWLER_TASK_STREAM=crawler:task:stream
CRAWLER_RESULT_STREAM=crawler:result:stream
CRAWLER_CONSUMER_GROUP=backend_group
```

### 3. Set Permissions

```bash
chmod -R 755 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
```

### 4. Optimize for Production

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## API Endpoints

### Base URL
```
https://34.80.34.114/api/v1
```

### Authentication
All endpoints (except `/health`) require API key authentication via header:
```
X-API-Key: your-api-key-here
```

### Endpoints

#### 1. Health Check (No Auth Required)
```http
GET /health
```

**Response:**
```json
{
  "status": "ok",
  "redis": "connected",
  "time": "2026-05-30T11:30:00+00:00"
}
```

#### 2. Dispatch Crawler Task
```http
POST /api/v1/crawler/dispatch
Content-Type: application/json
X-API-Key: your-api-key-here

{
  "task_item_id": "019d3ca3-8797-7144-86f4-daa9a10f7c90",
  "keywords": ["keyword1", "keyword2"],
  "crawl_location": "https://example.com",
  "type": "patrol"
}
```

**Response:**
```json
{
  "success": true,
  "message": "Task dispatched successfully",
  "message_id": "1234567890-0"
}
```

#### 3. Get Crawler Results
```http
GET /api/v1/crawler/results?limit=10&timeout=5000
X-API-Key: your-api-key-here
```

**Query Parameters:**
- `limit` (optional): Number of results to fetch (1-100, default: 10)
- `timeout` (optional): Timeout in milliseconds (0-30000, default: 5000)

**Response:**
```json
{
  "success": true,
  "results": [
    {
      "message_id": "1234567890-0",
      "task_item_id": "019d3ca3-8797-7144-86f4-daa9a10f7c90",
      "result_file": "/path/to/result.json",
      "error_message": null,
      "no_result": false,
      "crawler_machine": "crawler-01",
      "payload": {...},
      "raw_data": {...}
    }
  ],
  "count": 1
}
```

#### 4. Acknowledge Results
```http
POST /api/v1/crawler/acknowledge
Content-Type: application/json
X-API-Key: your-api-key-here

{
  "message_ids": ["1234567890-0", "1234567891-0"]
}
```

**Response:**
```json
{
  "success": true,
  "message": "Messages acknowledged successfully",
  "acknowledged": 2
}
```

## Error Responses

### 401 Unauthorized
```json
{
  "success": false,
  "message": "API key is required. Please provide X-API-Key header."
}
```

### 403 Forbidden
```json
{
  "success": false,
  "message": "Invalid API key."
}
```

### 422 Validation Error
```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "task_item_id": ["The task item id field is required."]
  }
}
```

### 500 Server Error
```json
{
  "success": false,
  "message": "Failed to dispatch task",
  "error": "Connection refused"
}
```

## Client Integration Examples

### PHP (Laravel)

```php
use Illuminate\Support\Facades\Http;

$response = Http::withHeaders([
    'X-API-Key' => 'your-api-key-here',
])
->post('https://34.80.34.114/api/v1/crawler/dispatch', [
    'task_item_id' => '019d3ca3-8797-7144-86f4-daa9a10f7c90',
    'keywords' => ['keyword1', 'keyword2'],
    'crawl_location' => 'https://example.com',
    'type' => 'patrol',
]);

$data = $response->json();
```

### cURL

```bash
curl -X POST https://34.80.34.114/api/v1/crawler/dispatch \
  -H "Content-Type: application/json" \
  -H "X-API-Key: your-api-key-here" \
  -d '{
    "task_item_id": "019d3ca3-8797-7144-86f4-daa9a10f7c90",
    "keywords": ["keyword1", "keyword2"],
    "crawl_location": "https://example.com",
    "type": "patrol"
  }'
```

## Deployment

See [DEPLOYMENT.md](DEPLOYMENT.md) for detailed deployment instructions including:
- Nginx HTTPS configuration
- SSL certificate setup
- Systemd service configuration
- Security best practices

## Monitoring

### Logs
```bash
tail -f storage/logs/laravel.log
```

### Health Check
```bash
curl https://34.80.34.114/health
```

## Security

- All API endpoints require authentication via API key
- HTTPS/TLS encryption for all communications
- Rate limiting: 60 requests per minute per API key
- Request/response logging for audit trail
- No sensitive data in logs (API keys are masked)

## Support

For issues or questions, contact the development team.

## License

Proprietary - All rights reserved
