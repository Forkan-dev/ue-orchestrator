# Pixel Streaming Orchestration - Testing Guide

## Pre-Testing Checklist

Before testing the orchestration system, ensure the following are in place:

### 1. Environment Setup
- [ ] `.env` file configured with correct paths
- [ ] Database created and migrations run
- [ ] PixelStreamingInfrastructure installed in correct location
- [ ] UE executable placed in UEBuilds directory
- [ ] Port range defined (default: 8888-8894)

### 2. Dependencies
- [ ] PHP dependencies installed (`composer install`)
- [ ] Node.js dependencies installed (`npm install`)
- [ ] Frontend built (`npm run build` or `npm run dev`)

### 3. Services Running
- [ ] MySQL server running
- [ ] Laravel application running (`php artisan serve`)
- [ ] Laravel scheduler running (`php artisan schedule:work`)

## Test Scenarios

### Test 1: Single User Instance Creation

**Objective**: Verify a single user can create and access an instance.

**Steps**:
1. Login as a test user
2. Navigate to `/pixel-streaming`
3. Click "Launch Game Instance"
4. Verify instance status changes from "starting" to "running"
5. Note the assigned port (should be 8888 for first instance)
6. Click "Open Stream" and verify streaming URL opens
7. Check database: `SELECT * FROM pixel_streaming_instances;`
8. Verify Node.js process is running (check Task Manager)
9. Verify UE process is running (check Task Manager)

**Expected Results**:
- Instance created successfully
- Port 8888 allocated
- Both processes running
- Streaming URL accessible

---

### Test 2: Multiple Concurrent Users

**Objective**: Test that multiple users get separate instances with different ports.

**Steps**:
1. Login as User 1, start instance (should get port 8888)
2. In incognito/different browser, login as User 2, start instance (should get port 8889)
3. Repeat for User 3, 4, 5 (ports 8890-8892)
4. Check database: `SELECT user_id, signaling_port, status FROM pixel_streaming_instances;`
5. Verify each user has unique port
6. Check Task Manager for multiple Node.js and UE processes
7. Verify each user can access their own streaming URL

**Expected Results**:
- Each user gets unique port (8888, 8889, 8890, etc.)
- No port conflicts
- All instances running independently
- Each user sees only their own instance

---

### Test 3: Port Allocation and Release

**Objective**: Verify ports are properly allocated and released.

**Steps**:
1. Start 3 instances (User 1, 2, 3) - ports 8888, 8889, 8890
2. Stop User 2's instance
3. Start a new instance (User 4)
4. Verify User 4 gets port 8889 (the released port)
5. Check cache: Run in tinker:
   ```php
   php artisan tinker
   Cache::get('pixel_streaming:allocated_ports');
   ```

**Expected Results**:
- Released ports return to pool
- Next user gets lowest available port
- Cache accurately tracks allocated ports

---

### Test 4: Heartbeat and Activity Tracking

**Objective**: Verify heartbeat mechanism keeps instances alive.

**Steps**:
1. Start an instance
2. Keep the browser tab open
3. Wait 2-3 minutes
4. Check database: `SELECT last_activity FROM pixel_streaming_instances WHERE id = ?;`
5. Verify last_activity timestamp updates every 30 seconds
6. Close browser tab (stop sending heartbeats)
7. Wait 31 minutes
8. Run cleanup: `php artisan pixel-streaming:cleanup`
9. Verify instance is stopped

**Expected Results**:
- Heartbeat updates last_activity every 30 seconds
- Instance remains active while heartbeat is sent
- Inactive instances (>30 min) are cleaned up

---

### Test 5: Manual Stop

**Objective**: Test manual instance termination.

**Steps**:
1. Start an instance
2. Note the PIDs of Node.js and UE processes
3. Click "Stop Instance"
4. Check Task Manager - verify both processes are killed
5. Check database: `SELECT status FROM pixel_streaming_instances WHERE id = ?;`
6. Try to start a new instance
7. Verify port is reused

**Expected Results**:
- Both processes terminated successfully
- Status updated to "stopped"
- Port released back to pool
- Can immediately start new instance

---

### Test 6: Error Handling

**Objective**: Test error conditions and recovery.

**Test 6a: Invalid Node.js Path**
1. Temporarily change `PIXEL_STREAMING_NODE_PATH` in `.env` to invalid path
2. Clear config cache: `php artisan config:clear`
3. Try to start instance
4. Verify error message is shown
5. Fix path and retry

**Test 6b: Invalid UE Path**
1. Temporarily change `PIXEL_STREAMING_UE_PATH` to invalid path
2. Try to start instance
3. Verify appropriate error is shown
4. Check that port is not permanently allocated

**Test 6c: Port Pool Exhaustion**
1. Start 7 instances (all available ports)
2. Try to start 8th instance
3. Verify error message: "No available ports"
4. Stop one instance
5. Verify new instance can now start

**Expected Results**:
- Clear error messages for each failure scenario
- No resource leaks (ports, processes)
- System recovers gracefully

---

### Test 7: Cleanup Command

**Objective**: Test automatic cleanup functionality.

**Steps**:
1. Start 2 instances
2. Manually update last_activity to 35 minutes ago:
   ```sql
   UPDATE pixel_streaming_instances 
   SET last_activity = DATE_SUB(NOW(), INTERVAL 35 MINUTE) 
   WHERE status = 'running';
   ```
3. Run cleanup: `php artisan pixel-streaming:cleanup`
4. Verify instances are stopped
5. Check Task Manager for terminated processes
6. Check freed ports

**Expected Results**:
- Inactive instances stopped
- Processes killed
- Ports released
- Database updated

---

### Test 8: Admin Dashboard

**Objective**: Verify admin can monitor all instances.

**Steps**:
1. Start instances for 3 different users
2. Navigate to `/pixel-streaming/admin`
3. Verify all 3 instances are displayed
4. Check displayed information:
   - User name and email
   - Status
   - Port number
   - Streaming URL
   - Last activity
   - Created timestamp

**Expected Results**:
- All active instances visible
- Accurate information displayed
- Real-time status updates

---

### Test 9: Existing Instance Detection

**Objective**: Verify users with active instances can't create duplicates.

**Steps**:
1. User 1 starts an instance
2. User 1 clicks "Launch Game Instance" again
3. Verify user gets existing instance (not a new one)
4. Check database - confirm only 1 record for User 1
5. Verify same port is returned

**Expected Results**:
- No duplicate instances created
- Existing instance returned
- Same port maintained

---

### Test 10: Concurrent Stress Test

**Objective**: Test system under concurrent load.

**Steps**:
1. Use multiple browsers/devices
2. Simultaneously start 5 instances
3. Monitor for race conditions in port allocation
4. Check for any duplicate port assignments
5. Verify all instances start successfully

**Expected Results**:
- No port conflicts
- All instances start successfully
- Cache locking prevents race conditions

---

## Performance Metrics to Monitor

During testing, monitor:

1. **Response Times**
   - Instance start time: Should be < 10 seconds
   - API response time: Should be < 500ms
   - Heartbeat response: Should be < 100ms

2. **Resource Usage**
   - CPU usage per instance
   - RAM usage per instance
   - Network bandwidth per instance

3. **Database Queries**
   - Check slow query log
   - Monitor connection pool

4. **Cache Performance**
   - Cache hit/miss ratio
   - Lock contention

## Debugging Commands

```bash
# Check active instances in database
php artisan tinker
> \App\Models\PixelStreamingInstance::where('status', 'running')->get();

# Check allocated ports in cache
> Cache::get('pixel_streaming:allocated_ports');

# Check Laravel logs
tail -f storage/logs/laravel.log

# Check running Node.js processes
tasklist /FI "IMAGENAME eq node.exe"

# Check running UE processes
tasklist /FI "IMAGENAME eq YourGameName.exe"

# Check port usage
netstat -ano | findstr :8888

# Manual cleanup
php artisan pixel-streaming:cleanup

# Clear all cache
php artisan cache:clear
```

## Common Issues and Solutions

### Issue: Port Already in Use
**Solution**: 
```bash
# Find process using port
netstat -ano | findstr :8888
# Kill process
taskkill /F /PID <PID>
# Clear cache
php artisan cache:clear
```

### Issue: Processes Not Stopping
**Solution**:
```bash
# Force kill all Node processes
taskkill /F /IM node.exe
# Force kill all UE processes
taskkill /F /IM YourGameName.exe
# Clear instance records
php artisan tinker
> \App\Models\PixelStreamingInstance::where('status', 'running')->update(['status' => 'stopped']);
```

### Issue: Heartbeat Not Working
**Solution**:
- Check browser console for errors
- Verify axios is configured correctly
- Check CSRF token
- Review network tab in browser dev tools

## Test Report Template

After completing tests, document results:

```
TEST REPORT - Pixel Streaming Orchestration
Date: [Date]
Tester: [Name]

Environment:
- OS: Windows [version]
- PHP: [version]
- Node.js: [version]
- MySQL: [version]

Test Results:
- Test 1 (Single Instance): [PASS/FAIL]
- Test 2 (Multiple Users): [PASS/FAIL]
- Test 3 (Port Allocation): [PASS/FAIL]
- Test 4 (Heartbeat): [PASS/FAIL]
- Test 5 (Manual Stop): [PASS/FAIL]
- Test 6 (Error Handling): [PASS/FAIL]
- Test 7 (Cleanup): [PASS/FAIL]
- Test 8 (Admin Dashboard): [PASS/FAIL]
- Test 9 (Duplicate Detection): [PASS/FAIL]
- Test 10 (Stress Test): [PASS/FAIL]

Issues Found:
1. [Issue description]
   - Severity: [High/Medium/Low]
   - Steps to reproduce: [...]
   - Expected: [...]
   - Actual: [...]

Performance Metrics:
- Average start time: [X] seconds
- Average memory per instance: [X] MB
- Average CPU per instance: [X]%

Recommendations:
- [Recommendation 1]
- [Recommendation 2]
```

## Next Steps After Testing

1. **Fix Critical Issues**: Address any bugs found during testing
2. **Optimize Performance**: Based on metrics collected
3. **Security Review**: Ensure proper authentication and authorization
4. **Documentation**: Update user and admin guides
5. **Production Setup**: Configure for production environment
6. **Monitoring**: Set up logging and monitoring tools
7. **Backup**: Implement database backup strategy
