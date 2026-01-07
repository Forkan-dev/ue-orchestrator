# Monitoring Commands for Pixel Streaming Orchestration

## Check Specific Port Status

Check if port 8890 is in use:
```
netstat -ano | findstr :8890
```

## Check All Pixel Streaming Ports

Check ports 8888-8894:
```
netstat -ano | findstr :8888
netstat -ano | findstr :8889
netstat -ano | findstr :8890
netstat -ano | findstr :8891
netstat -ano | findstr :8892
netstat -ano | findstr :8893
netstat -ano | findstr :8894
```

## Check Running Processes

Check all node.js processes:
```
tasklist | findstr node.exe
```

Check UE game process:
```
tasklist | findstr VideoTest.exe
```

Check specific process by PID (replace 30052 with actual PID):
```
tasklist /FI "PID eq 30052"
```

## Process Management

Kill a specific process by PID:
```
taskkill /F /PID 30052
```

Kill all node processes:
```
taskkill /F /IM node.exe
```

Kill all UE processes:
```
taskkill /F /IM VideoTest.exe
```

## Test Web Server

Test if signaling server is responding on port 8890:
```
curl http://127.0.0.1:8890
```

Test other ports:
```
curl http://127.0.0.1:8888
curl http://127.0.0.1:8889
```

## Database and Cache Checks

Check active instances in database:
```
php artisan tinker --execute="App\Models\PixelStreamingInstance::where('status','running')->get(['id','user_id','signaling_port','signaling_pid','ue_pid'])"
```

Check allocated ports in cache:
```
php artisan tinker --execute="Cache::get('pixel_streaming:allocated_ports')"
```

Get total running instances count:
```
php artisan tinker --execute="App\Models\PixelStreamingInstance::where('status','running')->count()"
```

## Laravel Logs

View last 20 lines of Laravel log:
```
Get-Content storage\logs\laravel.log -Tail 20
```

View last 50 lines:
```
Get-Content storage\logs\laravel.log -Tail 50
```

Follow log in real-time:
```
Get-Content storage\logs\laravel.log -Wait -Tail 10
```

## Advanced Checks

Check all listening ports:
```
netstat -ano | findstr LISTENING
```

Check all established connections:
```
netstat -ano | findstr ESTABLISHED
```

Get detailed process information:
```
Get-Process node | Select-Object Id, ProcessName, StartTime, @{Name='MemoryMB';Expression={[math]::Round($_.WS/1MB,2)}}
```

## Cleanup Commands

Clear cache:
```
php artisan cache:clear
```

Clear config cache:
```
php artisan config:clear
```

Delete all stopped instances from database:
```
php artisan tinker --execute="App\Models\PixelStreamingInstance::where('status','stopped')->delete()"
```

Run manual cleanup:
```
php artisan pixel-streaming:cleanup
```

## Interpreting netstat Output

**LISTENING** - Server is listening on this port (ready to accept connections)
```
TCP    0.0.0.0:8890    0.0.0.0:0    LISTENING    12345
```
This means port 8890 is OPEN and listening, PID 12345

**ESTABLISHED** - Active connection
```
TCP    127.0.0.1:8890    127.0.0.1:54321    ESTABLISHED    12345
```
This means there's an active connection to port 8890

**SYN_SENT** - Trying to connect but no server listening
```
TCP    [::1]:56023    [::1]:8890    SYN_SENT    14480
```
This means port 8890 is NOT listening (server not running)

**No output** - Port is not in use at all

## Quick Diagnostic Script

Run this all-in-one command:
```powershell
Write-Host "`n=== LISTENING PORTS ===" -ForegroundColor Cyan
netstat -ano | findstr "LISTENING" | findstr "888"
Write-Host "`n=== NODE PROCESSES ===" -ForegroundColor Cyan
tasklist | findstr node.exe
Write-Host "`n=== UE PROCESSES ===" -ForegroundColor Cyan
tasklist | findstr VideoTest.exe
```
