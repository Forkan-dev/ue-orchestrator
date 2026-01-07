# Pixel Streaming Orchestration System - Technical Documentation

## Executive Summary

A Laravel-based orchestration system that manages multiple concurrent Unreal Engine Pixel Streaming instances, providing isolated streaming sessions for multiple users simultaneously. The system handles instance lifecycle management, port allocation, WebSocket proxy, and automatic cleanup.

---

## System Architecture

### High-Level Overview

```
┌─────────────────────────────────────────────────────────────────┐
│                         User Browser                             │
│  (Vue 3 + Inertia.js Frontend)                                  │
└────────────────┬────────────────────────────────────────────────┘
                 │ HTTP/WebSocket
                 ▼
┌─────────────────────────────────────────────────────────────────┐
│                    Laravel Application                           │
│  ┌──────────────────────────────────────────────────────────┐  │
│  │  StreamProxyController (JavaScript Rewriting Proxy)      │  │
│  └──────────────────────────────────────────────────────────┘  │
│  ┌──────────────────────────────────────────────────────────┐  │
│  │  PixelStreamingController (Instance Management)          │  │
│  └──────────────────────────────────────────────────────────┘  │
│  ┌──────────────────────────────────────────────────────────┐  │
│  │  InstanceOrchestrationService (Core Logic)               │  │
│  └──────────────────────────────────────────────────────────┘  │
└────────────────┬────────────────────────────────────────────────┘
                 │
                 ├─────────────────┬──────────────────┐
                 ▼                 ▼                  ▼
┌─────────────────────┐  ┌─────────────────┐  ┌─────────────────┐
│ Node.js Signaling   │  │ Node.js         │  │ Node.js         │
│ Server (Port 9000)  │  │ (Port 9002)     │  │ (Port 9004)     │
│ ├─ Player: 9000     │  │ ├─ Player: 9002 │  │ ├─ Player: 9004 │
│ ├─ Streamer: 9001   │  │ ├─ Streamer:9003│  │ ├─ Streamer:9005│
│ └─ SFU: 9100        │  │ └─ SFU: 9102    │  │ └─ SFU: 9104    │
└──────────┬──────────┘  └────────┬────────┘  └────────┬────────┘
           │                      │                     │
           ▼                      ▼                     ▼
┌─────────────────────┐  ┌─────────────────┐  ┌─────────────────┐
│ Unreal Engine       │  │ Unreal Engine   │  │ Unreal Engine   │
│ VideoTest.exe       │  │ VideoTest.exe   │  │ VideoTest.exe   │
│ (User 1 Instance)   │  │ (User 2)        │  │ (User 3)        │
└─────────────────────┘  └─────────────────┘  └─────────────────┘
```

---

## Core Components

### 1. **InstanceOrchestrationService** 
**Location:** `app/Services/InstanceOrchestrationService.php`

**Responsibilities:**
- Instance lifecycle management (create, start, stop)
- Port allocation and deallocation with cache-based locking
- Process spawning for Node.js signaling servers
- Process spawning for Unreal Engine instances
- Cleanup of inactive instances

**Key Methods:**
- `getOrCreateInstance(User $user)` - Get existing or create new instance
- `createInstance(User $user)` - Create fresh instance with port allocation
- `allocatePort()` - Thread-safe port allocation using cache locks
- `releasePort(int $port)` - Return port to available pool
- `startSignalingServer(int $port)` - Spawn Node.js signaling server
- `startUEInstance(int $port)` - Launch Unreal Engine with Pixel Streaming
- `stopInstance(PixelStreamingInstance $instance)` - Clean shutdown
- `cleanupInactiveInstances()` - Remove stale instances

### 2. **StreamProxyController**
**Location:** `app/Http/Controllers/StreamProxyController.php`

**Responsibilities:**
- Proxy HTTP requests to Node.js signaling servers
- On-the-fly JavaScript modification to inject correct WebSocket URLs
- Asset proxying (JS, CSS, images, fonts)
- HTML path rewriting for proper asset loading

**Key Methods:**
- `player(Request $request, int $port)` - Proxy main HTML player
- `asset(Request $request, int $port, string $path)` - Proxy static assets

**Critical Innovation:**
```php
// JavaScript rewriting to replace hardcoded WebSocket URLs
if (str_ends_with($path, '.js')) {
    $wsUrl = "ws://127.0.0.1:{$port}";
    $body = str_replace('ws://localhost:80', $wsUrl, $body);
    $body = str_replace('ws://localhost/', $wsUrl, $body);
}
```

### 3. **PixelStreamingController**
**Location:** `app/Http/Controllers/PixelStreamingController.php`

**Responsibilities:**
- User-facing API endpoints
- Instance status management
- Heartbeat tracking for active sessions
- Admin dashboard data

**Endpoints:**
- `GET /pixel-streaming` - Landing page
- `POST /pixel-streaming/start` - Start user instance
- `POST /pixel-streaming/stop` - Stop user instance
- `POST /pixel-streaming/heartbeat` - Keep instance alive
- `GET /pixel-streaming/status` - Get instance status
- `GET /pixel-streaming/admin` - Admin monitoring

### 4. **PixelStreamingInstance Model**
**Location:** `app/Models/PixelStreamingInstance.php`

**Database Schema:**
```sql
CREATE TABLE pixel_streaming_instances (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    signaling_port INT NOT NULL UNIQUE,
    streamer_port INT,
    signaling_pid INT,
    ue_pid INT,
    status ENUM('starting', 'running', 'stopping', 'stopped', 'failed'),
    last_activity TIMESTAMP,
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX (user_id),
    INDEX (status)
);
```

---

## Technical Implementation Details

### Port Allocation Strategy

**Port Ranges:**
- **Player Ports:** 9000, 9002, 9004, 9006 (even numbers)
- **Streamer Ports:** 9001, 9003, 9005, 9007 (player_port + 1)
- **SFU Ports:** 9100, 9102, 9104, 9106 (player_port + 100)

**Thread-Safe Allocation:**
```php
protected function allocatePort(): ?int
{
    $cacheKey = $this->cachePrefix . 'allocated_ports';
    
    return Cache::lock($cacheKey . ':lock', 10)->block(5, function () use ($cacheKey) {
        $allocatedPorts = Cache::get($cacheKey, []);
        
        for ($port = $this->portStart; $port <= $this->portEnd; $port++) {
            if (!in_array($port, $allocatedPorts)) {
                $allocatedPorts[] = $port;
                Cache::put($cacheKey, $allocatedPorts, now()->addHours(24));
                return $port;
            }
        }
        return null;
    });
}
```

### Process Spawning

**Node.js Signaling Server:**
```powershell
Start-Process -FilePath "node" 
  -ArgumentList "dist\index.js","--config_file=C:\path\to\config_9000.json" 
  -WorkingDirectory "C:\path\to\SignallingWebServer" 
  -WindowStyle Hidden 
  -PassThru | Select-Object -ExpandProperty Id
```

**Unreal Engine Instance:**
```cmd
cmd /c "cd /d "C:\path\to\UE" && 
  start "UE_Instance" /B "VideoTest.exe" 
  -PixelStreamingIP=localhost 
  -PixelStreamingPort=9001 
  -RenderOffScreen"
```

### Dynamic Configuration Generation

**Per-Instance Config Files:**
```json
{
    "player_port": 9000,
    "streamer_port": 9001,
    "sfu_port": 9100,
    "http_root": "C:\\...\\SignallingWebServer\\www",
    "homepage": "index.html",
    "public_ip": "127.0.0.1",
    "https": false,
    "serve": true,
    "log_level_console": "info",
    "log_folder": "C:\\...\\logs"
}
```

---

## Key Challenges & Solutions

### Challenge 1: WebSocket Connection Issues
**Problem:** Pixel Streaming frontend had hardcoded `ws://localhost:80` WebSocket URL

**Solutions Attempted:**
1. ❌ Query parameter `?ss=ws://127.0.0.1:9000` - Not supported by frontend
2. ❌ `--public_ip` parameter - Only affects server-side config
3. ❌ Copying www folder per instance - Inefficient, didn't work
4. ✅ **Laravel Proxy with JavaScript Rewriting** - WORKING SOLUTION

**Final Implementation:**
- Laravel serves as reverse proxy
- Intercepts JavaScript files
- Performs regex replacement of WebSocket URLs on-the-fly
- Browser receives correct URLs without modifying source files

### Challenge 2: Port Conflicts
**Problem:** Multiple instances trying to bind to same ports

**Solution:**
- Implemented cache-based distributed locking
- Separate ports for player (HTTP), streamer (UE connection), and SFU
- Automatic port release on instance shutdown

### Challenge 3: Process Management
**Problem:** Node.js processes dying immediately after spawn

**Root Cause:** Working directory not set correctly, node couldn't find dependencies

**Solution:**
- Use PowerShell `Start-Process` with explicit `-WorkingDirectory`
- Use relative path for entry point: `dist\index.js`
- Verify port listening after spawn before marking as successful

### Challenge 4: UE Instance Not Connecting
**Problem:** UE connecting to wrong port

**Solution:**
- UE connects to **streamer port** (9001), not player port (9000)
- Pass `streamer_port` to `startUEInstance()` method
- Use `--streamer_port` parameter in signaling server config

---

## Configuration Files

### Environment Variables (.env)
```env
PIXEL_STREAMING_NODE_PATH=C:\laragon\www\PixelStreamingInfrastructure
PIXEL_STREAMING_UE_PATH=C:\laragon\www\TestUE_File\Windows
PIXEL_STREAMING_UE_EXE=VideoTest.exe
PIXEL_STREAMING_PORT_START=9000
PIXEL_STREAMING_PORT_END=9006
PIXEL_STREAMING_BASE_URL=http://127.0.0.1
PIXEL_STREAMING_INSTANCE_TIMEOUT=30
```

### Config File (config/pixel_streaming.php)
```php
return [
    'node_path' => env('PIXEL_STREAMING_NODE_PATH'),
    'ue_path' => env('PIXEL_STREAMING_UE_PATH'),
    'ue_exe' => env('PIXEL_STREAMING_UE_EXE'),
    'port_start' => env('PIXEL_STREAMING_PORT_START', 9000),
    'port_end' => env('PIXEL_STREAMING_PORT_END', 9006),
    'base_url' => env('PIXEL_STREAMING_BASE_URL', 'http://127.0.0.1'),
    'instance_timeout' => env('PIXEL_STREAMING_INSTANCE_TIMEOUT', 30),
    'cache_prefix' => 'pixel_streaming:',
];
```

---

## API Endpoints

### User Endpoints

| Method | Endpoint | Description | Auth Required |
|--------|----------|-------------|---------------|
| GET | `/pixel-streaming` | Landing page | ✅ |
| POST | `/pixel-streaming/start` | Start new instance | ✅ |
| POST | `/pixel-streaming/stop` | Stop user's instance | ✅ |
| POST | `/pixel-streaming/heartbeat` | Update last activity | ✅ |
| GET | `/pixel-streaming/status` | Get instance status | ✅ |
| GET | `/stream/{port}` | Pixel streaming player | ✅ |
| GET | `/stream/{port}/{path}` | Static assets | ✅ |

### Admin Endpoints

| Method | Endpoint | Description | Auth Required |
|--------|----------|-------------|---------------|
| GET | `/pixel-streaming/admin` | Admin dashboard | ✅ |

---

## Request/Response Flow

### Starting an Instance

```mermaid
sequenceDiagram
    User->>Laravel: POST /pixel-streaming/start
    Laravel->>Cache: Lock port allocation
    Cache-->>Laravel: Port 9000 allocated
    Laravel->>Config: Generate config_9000.json
    Laravel->>PowerShell: Start Node.js (port 9000)
    PowerShell-->>Laravel: PID 12345
    Laravel->>Database: Save instance (port:9000, pid:12345)
    Laravel->>PowerShell: Start UE (port 9001)
    PowerShell-->>Laravel: PID 67890
    Laravel->>Database: Update instance (ue_pid:67890, status:running)
    Laravel-->>User: {streamingUrl: "/stream/9000"}
```

### Accessing Stream

```mermaid
sequenceDiagram
    User->>Laravel: GET /stream/9000
    Laravel->>Node:9000: GET http://127.0.0.1:9000/
    Node:9000-->>Laravel: HTML with <script src="index.js">
    Laravel->>Laravel: Rewrite paths: src="/stream/9000/index.js"
    Laravel-->>User: Modified HTML
    User->>Laravel: GET /stream/9000/index.js
    Laravel->>Node:9000: GET http://127.0.0.1:9000/index.js
    Node:9000-->>Laravel: JavaScript with ws://localhost:80
    Laravel->>Laravel: Replace with ws://127.0.0.1:9000
    Laravel-->>User: Modified JavaScript
    User->>Node:9000: WebSocket ws://127.0.0.1:9000
    Node:9000->>UE: Streamer connected on 9001
    UE-->>Node:9000: Video stream
    Node:9000-->>User: Pixel streaming active
```

---

## File Structure

```
orhcestrator/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── PixelStreamingController.php
│   │   │   └── StreamProxyController.php
│   ├── Models/
│   │   └── PixelStreamingInstance.php
│   ├── Services/
│   │   └── InstanceOrchestrationService.php
│   └── Console/
│       └── Commands/
│           └── CleanupInactiveInstances.php
├── config/
│   └── pixel_streaming.php
├── database/
│   └── migrations/
│       └── xxxx_create_pixel_streaming_instances_table.php
├── resources/
│   └── js/
│       └── pages/
│           └── PixelStreaming/
│               ├── Index.vue
│               └── Admin.vue
├── routes/
│   └── web.php
├── storage/
│   └── pixel_streaming_configs/
│       ├── config_9000.json
│       ├── config_9002.json
│       └── ...
└── .env
```

---

## Database Schema

### pixel_streaming_instances

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | BIGINT | PRIMARY KEY | Auto-increment ID |
| user_id | BIGINT | NOT NULL, FK | User who owns instance |
| signaling_port | INT | NOT NULL, UNIQUE | Player port (9000, 9002...) |
| streamer_port | INT | NULL | Streamer port (9001, 9003...) |
| signaling_pid | INT | NULL | Node.js process ID |
| ue_pid | INT | NULL | Unreal Engine process ID |
| status | VARCHAR | NOT NULL | starting/running/stopping/stopped/failed |
| last_activity | TIMESTAMP | NULL | Last heartbeat timestamp |
| created_at | TIMESTAMP | NULL | Record creation time |
| updated_at | TIMESTAMP | NULL | Record update time |

**Indexes:**
- PRIMARY KEY on `id`
- UNIQUE KEY on `signaling_port`
- INDEX on `user_id`
- INDEX on `status`
- FOREIGN KEY `user_id` REFERENCES `users(id)`

---

## Deployment Considerations

### System Requirements
- **OS:** Windows (PowerShell, cmd commands)
- **PHP:** 8.2+ with extensions: pdo_mysql, curl, mbstring
- **Node.js:** v22+ (for Pixel Streaming Infrastructure)
- **MySQL:** 8.0+
- **Unreal Engine:** Packaged build with Pixel Streaming plugin

### Performance Tuning
- **Max Concurrent Instances:** Currently 4 (9000-9006, step by 2)
- **Instance Timeout:** 30 minutes of inactivity
- **Port Range:** Expandable by modifying config
- **Memory:** ~1.5GB per UE instance
- **CPU:** Recommend 2+ cores per instance

### Monitoring
- Laravel logs: `storage/logs/laravel.log`
- Signaling server logs: `PixelStreamingInfrastructure/SignallingWebServer/logs/`
- Database: Query `pixel_streaming_instances` for active instances
- Process monitoring: `tasklist | findstr "node VideoTest"`

---

## Maintenance Commands

### Cleanup Inactive Instances
```bash
php artisan instances:cleanup
```

### Check Active Instances
```bash
php artisan tinker --execute="DB::table('pixel_streaming_instances')->where('status', 'running')->count();"
```

### Kill All Instances
```powershell
Get-Process | Where-Object { $_.Name -eq 'node' -or $_.Name -eq 'VideoTest' } | Stop-Process -Force
```

### Clear Port Cache
```bash
php artisan tinker --execute="Cache::forget('pixel_streaming:allocated_ports');"
```

---

## Future Enhancements

### Scalability
- [ ] Kubernetes deployment for multi-server orchestration
- [ ] Redis-based distributed locking instead of cache
- [ ] Load balancer integration
- [ ] Auto-scaling based on demand

### Features
- [ ] Recording/replay functionality
- [ ] Multi-user collaboration (shared sessions)
- [ ] Quality settings per user (resolution, bitrate)
- [ ] Session analytics and metrics
- [ ] Customizable UE launch parameters per user

### Reliability
- [ ] Health check endpoints
- [ ] Automatic instance restart on crash
- [ ] Graceful shutdown handling
- [ ] Resource usage monitoring

---

## Troubleshooting Guide

### Instance Won't Start

**Check:**
1. Port availability: `netstat -ano | findstr ":9000"`
2. Laravel logs: `tail storage/logs/laravel.log`
3. Node.js path correct in `.env`
4. UE executable exists and has permissions

### WebSocket Connection Failed

**Check:**
1. Signaling server running: `netstat -ano | findstr "LISTENING" | findstr ":9000"`
2. Browser console for actual WebSocket URL attempted
3. Firewall not blocking ports
4. Proxy rewriting working: Check Network tab for modified JS

### UE Instance Not Connecting

**Check:**
1. UE connecting to streamer port (9001) not player port (9000)
2. Signaling server logs show "New streamer connection"
3. `-PixelStreamingPort` parameter correct
4. UE Pixel Streaming plugin enabled in build

---

## Credits & Technologies

- **Laravel 11** - Web framework
- **Inertia.js + Vue 3** - Frontend stack
- **Epic Games Pixel Streaming** - UE streaming infrastructure
- **Node.js** - Signaling server runtime
- **Unreal Engine** - Real-time 3D rendering
- **PowerShell** - Process management on Windows

---

## Document Version

**Version:** 1.0  
**Date:** January 7, 2026  
**Status:** Production Ready ✅  
**Author:** Development Team  

---

## Appendix: Key Code Snippets

### JavaScript Rewriting Logic
```php
// StreamProxyController.php - The breakthrough solution
if (str_ends_with($path, '.js')) {
    $wsUrl = "ws://127.0.0.1:{$port}";
    
    // Replace all WebSocket URL patterns
    $body = preg_replace(
        '/(ws:\/\/|wss:\/\/)(localhost|127\.0\.0\.1)(:\d+)?/i',
        $wsUrl,
        $body
    );
    
    // Specific replacements for common patterns
    $body = str_replace('ws://localhost:80', $wsUrl, $body);
    $body = str_replace('ws://localhost/', $wsUrl, $body);
    $body = str_replace('ws://localhost', $wsUrl, $body);
}
```

### Port Allocation with Locking
```php
// InstanceOrchestrationService.php
protected function allocatePort(): ?int
{
    $cacheKey = $this->cachePrefix . 'allocated_ports';
    
    return Cache::lock($cacheKey . ':lock', 10)->block(5, function () use ($cacheKey) {
        $allocatedPorts = Cache::get($cacheKey, []);
        
        for ($port = $this->portStart; $port <= $this->portEnd; $port++) {
            if (!in_array($port, $allocatedPorts)) {
                $allocatedPorts[] = $port;
                Cache::put($cacheKey, $allocatedPorts, now()->addHours(24));
                return $port;
            }
        }
        return null;
    });
}
```

---

**End of Document**
