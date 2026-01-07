# Pixel Streaming Orchestration System - Setup Guide

This Laravel-based orchestration system manages Pixel Streaming instances for multiple users, providing isolated game instances with automatic lifecycle management.

## Architecture Overview

- **Laravel**: Orchestration layer (API, database, cache, port allocation)
- **Node.js PixelStreamingInfrastructure**: Signaling server per instance
- **Unreal Engine**: Game executable per user
- **Vue.js + Inertia**: Frontend interface
- **MySQL**: Instance tracking and persistence
- **Cache**: Port allocation and temporary metadata

## Prerequisites

1. **PHP 8.2+** with extensions: PDO, MySQL, OpenSSL, Mbstring
2. **Composer** for dependency management
3. **Node.js 18+** and npm
4. **MySQL 8.0+** database server
5. **PixelStreamingInfrastructure** (Node.js signaling server)
6. **Unreal Engine build** (packaged game with Pixel Streaming plugin)

## Installation Steps

### 1. Clone and Setup Laravel

```bash
cd C:\laragon\www\orhcestrator

# Install PHP dependencies
composer install

# Install Node.js dependencies
npm install

# Copy environment file (already exists)
# Configure .env with your settings
```

### 2. Configure Environment Variables

Edit `.env` file with your specific paths:

```env
# Database Configuration
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=orchestrator
DB_USERNAME=root
DB_PASSWORD=your_password

# Cache Configuration (using database for port allocation)
CACHE_STORE=database

# Pixel Streaming Configuration
PIXEL_STREAMING_NODE_PATH=C:\laragon\www\orhcestrator\PixelStreamingInfrastructure
PIXEL_STREAMING_UE_PATH=C:\laragon\www\orhcestrator\UEBuilds
PIXEL_STREAMING_UE_EXE=YourGameName.exe
PIXEL_STREAMING_PORT_START=8888
PIXEL_STREAMING_PORT_END=8894
PIXEL_STREAMING_SIGNALING_SERVER=run.bat
PIXEL_STREAMING_BASE_URL=http://localhost
PIXEL_STREAMING_INSTANCE_TIMEOUT=30
```

### 3. Setup Directory Structure

Create the required directories:

```bash
# Create PixelStreamingInfrastructure directory
mkdir PixelStreamingInfrastructure

# Create UE builds directory
mkdir UEBuilds
```

### 4. Install PixelStreamingInfrastructure

1. Download the official PixelStreamingInfrastructure from Unreal Engine
2. Extract to: `C:\laragon\www\orhcestrator\PixelStreamingInfrastructure`
3. Install Node.js dependencies:

```bash
cd PixelStreamingInfrastructure
npm install
```

4. Verify `run.bat` exists in the directory

### 5. Copy Unreal Engine Build

1. Package your UE project with Pixel Streaming plugin enabled
2. Copy the packaged game to: `C:\laragon\www\orhcestrator\UEBuilds`
3. Update `.env` with the correct executable name

### 6. Database Setup

```bash
# Create database
mysql -u root -p
CREATE DATABASE orchestrator;
exit;

# Run migrations
php artisan migrate
```

### 7. Build Frontend Assets

```bash
npm run build
```

For development with hot reload:
```bash
npm run dev
```

### 8. Start the Application

```bash
# Start Laravel development server
php artisan serve

# In a separate terminal, start the scheduler (for cleanup)
php artisan schedule:work
```

Visit: `http://localhost:8000`

## Port Configuration

The system allocates ports from a predefined pool:
- Default range: 8888-8894 (7 concurrent instances)
- Each instance gets a unique port
- Ports are tracked in cache and released when instances stop

To modify the port range, update `.env`:
```env
PIXEL_STREAMING_PORT_START=9000
PIXEL_STREAMING_PORT_END=9020
```

## Usage

### For Users

1. **Register/Login** to the application
2. Navigate to **Pixel Streaming** page (`/pixel-streaming`)
3. Click **"Launch Game Instance"**
4. Wait for instance to start (status: starting → running)
5. Click **"Open Stream"** to open the game in a new window
6. The instance sends automatic heartbeats while active
7. Click **"Stop Instance"** when finished

### For Administrators

Visit `/pixel-streaming/admin` to view:
- All active instances
- User information
- Instance status and ports
- Activity timestamps

## Lifecycle Management

### Automatic Cleanup

The system automatically cleans up inactive instances:
- Runs every 5 minutes via Laravel scheduler
- Stops instances inactive for more than 30 minutes (configurable)
- Releases ports and kills processes

### Manual Cleanup

Run cleanup command manually:
```bash
php artisan pixel-streaming:cleanup
```

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/pixel-streaming` | Main landing page |
| POST | `/pixel-streaming/start` | Start new instance |
| POST | `/pixel-streaming/stop` | Stop user's instance |
| POST | `/pixel-streaming/heartbeat` | Update activity timestamp |
| GET | `/pixel-streaming/status` | Get instance status |
| GET | `/pixel-streaming/admin` | Admin dashboard |

## Troubleshooting

### Instance Won't Start

1. Check Node.js server path in `.env`
2. Verify `run.bat` exists in PixelStreamingInfrastructure folder
3. Check logs: `storage/logs/laravel.log`
4. Ensure ports are not already in use

### UE Instance Won't Launch

1. Verify UE executable path and name in `.env`
2. Check if UE build has Pixel Streaming plugin enabled
3. Ensure proper permissions on UE directory
4. Check Windows Task Manager for hanging processes

### Port Conflicts

1. Check which ports are in use:
   ```bash
   netstat -ano | findstr :8888
   ```
2. Adjust port range in `.env` if conflicts exist
3. Clear cache: `php artisan cache:clear`

### Processes Not Cleaning Up

1. Manually kill processes:
   ```bash
   taskkill /F /IM node.exe
   taskkill /F /IM YourGameName.exe
   ```
2. Clear allocated ports cache:
   ```bash
   php artisan cache:clear
   ```
3. Check scheduler is running: `php artisan schedule:work`

## Performance Optimization

### For Production

1. **Use Redis for cache** instead of database:
   ```env
   CACHE_STORE=redis
   ```

2. **Run Laravel with a proper web server** (nginx/Apache)

3. **Use queue workers** for async operations:
   ```bash
   php artisan queue:work
   ```

4. **Optimize Laravel**:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

5. **Monitor system resources** and adjust port pool size accordingly

## Security Considerations

1. **Authentication**: All routes require authentication
2. **Port isolation**: Each user gets isolated instance
3. **Process isolation**: Separate processes per user
4. **Timeout**: Automatic cleanup of inactive instances
5. **Admin access**: Restrict admin routes to admin users only

## Scaling

### Single Server Limits

Current setup supports 5-7 concurrent instances (based on port pool).

To scale on a single server:
1. Increase port range in `.env`
2. Monitor CPU/RAM usage
3. Consider system resources per instance

### Multi-Server Setup (Future)

For larger deployments:
1. Implement load balancer
2. Use centralized Redis for cache
3. Share MySQL database across servers
4. Use message queue for instance management

## Development

### Running Tests

```bash
php artisan test
```

### Adding New Features

Key files to modify:
- **Service**: `app/Services/InstanceOrchestrationService.php`
- **Controller**: `app/Http/Controllers/PixelStreamingController.php`
- **Model**: `app/Models/PixelStreamingInstance.php`
- **Frontend**: `resources/js/pages/PixelStreaming/Index.vue`

## Support

For issues or questions:
1. Check logs: `storage/logs/laravel.log`
2. Review task.md for architecture details
3. Verify all prerequisites are installed
4. Check process status in Task Manager

## License

This orchestration system is built with Laravel and follows the same license.
