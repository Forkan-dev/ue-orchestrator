# Pixel Streaming Orchestration - Task Overview

This document outlines the tasks and architecture for building a **Pixel Streaming orchestration system** using **Laravel**, **Node.js PixelStreamingInfrastructure**, and **Unreal Engine (UE) EXE instances**. It is designed for on-premises deployment without cloud dependency.

---

## 1. Project Structure & Setup

**Objective:** Organize folders for Laravel, Node.js, and UE builds to keep everything modular and manageable.

**Tasks:**
- Create Laravel orchestration app in a dedicated folder.
- Place Node.js PixelStreamingInfrastructure in a separate folder outside Laravel.
- Place UE EXE builds in a separate folder outside Laravel.
- Define absolute paths for Node.js and UE binaries in Laravel config or `.env`.
- Configure MySQL database for tracking instances.
- Configure Laravel default cache to manage temporary port allocation and instance metadata.

---

## 2. Port Management

**Objective:** Allocate unique ports per user/game instance to avoid conflicts.

**Tasks:**
- Define a pool of ports in config (e.g., 5–7 ports for now).
- Check cache for available ports before spawning an instance.
- Reserve a port in cache once allocated.
- Release port manually or via lifecycle management later.
- Track mapping between `user_id` and assigned ports.

---

## 3. Instance Spawning Orchestration

**Objective:** Laravel acts as orchestration layer to start PixelStreaming Node server and UE instance per user.

**Tasks:**
- Create a service in Laravel to manage instances.
- Accept user requests to start a game instance.
- Check if the user already has an active instance.
- Allocate an available port for new instance.
- Trigger Node.js PixelStreamingInfrastructure server for that port.
- Launch UE EXE instance pointing to the correct Pixel Streaming port.
- Store instance metadata in cache and optionally MySQL (user_id, ports, timestamps, process IDs).

---

## 4. Frontend Integration

**Objective:** Enable users to start game instances from the landing page.

**Tasks:**
- Build a landing page using Inertia + Vue.
- Send request to Laravel backend to start a game instance.
- Receive allocated port and instance URL from backend.
- Redirect browser to the correct instance URL for streaming.
- Handle multiple users concurrently (each gets a separate instance).

---

## 5. Instance Metadata Tracking

**Objective:** Keep track of all running instances for orchestration and future cleanup.

**Tasks:**
- Store active instance data (user, port, timestamps) in Laravel cache.
- Optionally persist metadata in MySQL for auditing or debugging.
- Keep track of `signaling server PID` and `UE EXE PID` (for future cleanup).
- Maintain port allocation map in cache to avoid conflicts.

---

## 6. Lifecycle Management (Optional / Later)

**Objective:** Clean up inactive instances and free resources automatically.

**Tasks:**
- Implement heartbeat ping from frontend to backend to update last activity timestamp.
- Set up cron job or scheduled task in Laravel to:
  - Check instance last activity timestamp.
  - Release ports for inactive instances.
  - Optionally terminate Node.js and UE processes.
- Log cleanup actions for debugging and monitoring.
- Design lifecycle manager to handle 1:1 Pixel Streaming instances safely.

---

## 7. Testing & Validation

**Objective:** Ensure orchestration works correctly before implementing lifecycle automation.

**Tasks:**
- Test with 1–5 simultaneous users.
- Verify:
  - Node.js PixelStreamingInfrastructure starts on allocated port.
  - UE EXE launches and connects to correct port.
  - Browser can connect and stream to the allocated port.
  - Port allocation and cache tracking works correctly.
- Manually clean up instances to simulate lifecycle management.
- Validate that multiple users get separate instances and streams.

---

## 8. Future Enhancements

**Objective:** Extend orchestration to handle larger scale or more complex scenarios.

**Tasks:**
- Add automated lifecycle manager (heartbeat + cron cleanup).
- Add monitoring and logging dashboard in Laravel.
- Add retry or crash recovery for Node.js and UE processes.
- Extend port pool and instance allocation for more users.
- Explore multi-machine orchestration for scaling beyond single host.
- Optionally containerize Node.js + UE instances for better isolation.

---

## 9. Summary

- **Laravel app**: orchestration layer (API, cache, DB tracking, port allocation)
- **Node.js PixelStreamingInfrastructure**: signaling server per instance
- **UE EXE**: game instance per user
- **Cache + DB**: instance tracking, port management
- **Frontend (Inertia Vue)**: start game & redirect
- **Lifecycle manager**: optional, handles cleanup later

This setup allows **safe local orchestration** of 5–7 instances with potential to scale later.

