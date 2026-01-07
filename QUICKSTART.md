# Pixel Streaming Orchestration - Quick Start Guide

## 🚀 Quick Setup (5 Minutes)

### Step 1: Configure Environment
Edit [.env](.env) file:
```env
# Update these paths to match your setup
PIXEL_STREAMING_NODE_PATH=C:\laragon\www\orhcestrator\PixelStreamingInfrastructure
PIXEL_STREAMING_UE_PATH=C:\laragon\www\orhcestrator\UEBuilds
PIXEL_STREAMING_UE_EXE=YourGameName.exe

# Database
DB_DATABASE=orchestrator
DB_USERNAME=root
DB_PASSWORD=your_password
```

### Step 2: Install Dependencies
```bash
composer install
npm install
```

### Step 3: Setup Database
```bash
# Create database
mysql -u root -p -e "CREATE DATABASE orchestrator;"

# Run migrations
php artisan migrate
```

### Step 4: Build Frontend
```bash
npm run build
```

### Step 5: Start Application
```bash
# Terminal 1: Laravel server
php artisan serve

# Terminal 2: Scheduler (for cleanup)
php artisan schedule:work
```

### Step 6: Access Application
Open browser: `http://localhost:8000/pixel-streaming`

---

## 📁 Required Directory Structure

```
C:\laragon\www\orhcestrator\
├── PixelStreamingInfrastructure/
│   ├── run.bat
│   ├── package.json
│   └── node_modules/
├── UEBuilds/
│   ├── YourGameName.exe
│   └── [UE game files]
└── [Laravel files]
```

---

## ✅ Pre-Flight Checklist

Before first use, verify:

- [ ] MySQL database created
- [ ] Migrations run successfully
- [ ] PixelStreamingInfrastructure folder exists with `run.bat`
- [ ] UE executable exists in UEBuilds folder
- [ ] Ports 8888-8894 are available (or configure different range)
- [ ] `.env` paths are correct
- [ ] Frontend assets built
- [ ] Test user account created

---

## 🎮 User Workflow

1. **Register/Login** → Go to `/pixel-streaming`
2. **Click "Launch Game Instance"** → Wait for status: "running"
3. **Click "Open Stream"** → Game opens in new tab
4. **Play** → Automatic heartbeat keeps instance alive
5. **Click "Stop Instance"** → Clean shutdown

---

## 🔧 Admin Commands

```bash
# View all active instances
php artisan tinker
> \App\Models\PixelStreamingInstance::where('status', 'running')->get();

# Manual cleanup of inactive instances
php artisan pixel-streaming:cleanup

# Check allocated ports
> Cache::get('pixel_streaming:allocated_ports');

# Clear cache
php artisan cache:clear

# Check logs
tail -f storage/logs/laravel.log
```

---

## 🏗️ Architecture at a Glance

```
User Browser
    ↓
Laravel (Port Allocation, Orchestration)
    ↓
├─→ Node.js Signaling Server (Port 8888)
│       ↓
│   UE Instance 1 (User 1)
│
├─→ Node.js Signaling Server (Port 8889)
│       ↓
│   UE Instance 2 (User 2)
│
└─→ ...
```

**Per User Instance:**
- 1 Laravel record (database)
- 1 Unique port (cache tracked)
- 1 Node.js process (signaling)
- 1 UE process (game)

---

## 🔍 Quick Troubleshooting

### Issue: "No available ports"
→ Stop an existing instance or increase port range in `.env`

### Issue: Instance won't start
→ Check paths in `.env`, verify `run.bat` and UE exe exist

### Issue: Processes not cleaning up
→ Run: `php artisan pixel-streaming:cleanup`
→ Or manually: `taskkill /F /IM node.exe`

### Issue: Port already in use
→ Check: `netstat -ano | findstr :8888`
→ Kill: `taskkill /F /PID <PID>`

---

## 📊 System Limits

**Current Setup (Default):**
- **Max Concurrent Users**: 7 (ports 8888-8894)
- **Instance Timeout**: 30 minutes
- **Heartbeat Interval**: 30 seconds
- **Cleanup Frequency**: Every 5 minutes

**To Scale:**
- Increase port range in `.env`
- Monitor system resources (CPU, RAM)
- Consider dedicated server for production

---

## 📝 Files Created

### Backend
- [config/pixel_streaming.php](config/pixel_streaming.php) - Configuration
- [app/Services/InstanceOrchestrationService.php](app/Services/InstanceOrchestrationService.php) - Core logic
- [app/Http/Controllers/PixelStreamingController.php](app/Http/Controllers/PixelStreamingController.php) - API endpoints
- [app/Models/PixelStreamingInstance.php](app/Models/PixelStreamingInstance.php) - Database model
- [app/Console/Commands/CleanupInactiveInstances.php](app/Console/Commands/CleanupInactiveInstances.php) - Cleanup command
- [database/migrations/2026_01_07_063711_create_pixel_streaming_instances_table.php](database/migrations/2026_01_07_063711_create_pixel_streaming_instances_table.php) - Database schema

### Frontend
- [resources/js/pages/PixelStreaming/Index.vue](resources/js/pages/PixelStreaming/Index.vue) - User interface
- [resources/js/pages/PixelStreaming/Admin.vue](resources/js/pages/PixelStreaming/Admin.vue) - Admin dashboard

### Routes
- [routes/web.php](routes/web.php) - HTTP routes
- [routes/console.php](routes/console.php) - Console routes & scheduler

### Documentation
- [SETUP.md](SETUP.md) - Detailed setup guide
- [TESTING.md](TESTING.md) - Testing guide
- [QUICKSTART.md](QUICKSTART.md) - This file

---

## 🎯 Next Steps

1. **Test**: Follow [TESTING.md](TESTING.md) to validate setup
2. **Customize**: Modify Vue components for branding
3. **Secure**: Add admin role checks for admin routes
4. **Monitor**: Set up logging and alerting
5. **Scale**: Adjust port pool based on usage

---

## 📚 Full Documentation

- **Setup Instructions**: [SETUP.md](SETUP.md)
- **Testing Guide**: [TESTING.md](TESTING.md)
- **Task Overview**: [task.md](task.md)

---

## 🆘 Support

If you encounter issues:
1. Check [storage/logs/laravel.log](storage/logs/laravel.log)
2. Review [TESTING.md](TESTING.md) troubleshooting section
3. Verify all prerequisites from [SETUP.md](SETUP.md)

---

**Built with:** Laravel 11, Vue 3, Inertia.js, MySQL, Node.js
