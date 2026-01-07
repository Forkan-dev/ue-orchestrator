<?php

namespace App\Services;

use App\Models\PixelStreamingInstance;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Process as SymfonyProcess;

class InstanceOrchestrationService
{
    protected string $cachePrefix;
    protected int $portStart;
    protected int $portEnd;

    public function __construct()
    {
        $this->cachePrefix = config('pixel_streaming.cache_prefix');
        $this->portStart = config('pixel_streaming.port_start');
        $this->portEnd = config('pixel_streaming.port_end');
    }

    /**
     * Get or create an instance for a user.
     */
    public function getOrCreateInstance(User $user): PixelStreamingInstance
    {
        // Check if user already has an active instance
        $existingInstance = PixelStreamingInstance::where('user_id', $user->id)
            ->whereIn('status', ['starting', 'running'])
            ->first();

        if ($existingInstance) {
            $existingInstance->updateActivity();
            return $existingInstance;
        }

        // Create new instance
        return $this->createInstance($user);
    }

    /**
     * Create a new instance for a user.
     */
    protected function createInstance(User $user): PixelStreamingInstance
    {
        // Allocate a port
        $port = $this->allocatePort();

        if (!$port) {
            throw new \Exception('No available ports for new instance');
        }

        // Create instance record
        $instance = PixelStreamingInstance::create([
            'user_id' => $user->id,
            'signaling_port' => $port,
            'status' => 'starting',
            'last_activity' => now(),
        ]);

        try {
            // Start signaling server
            $signalingPid = $this->startSignalingServer($port);
            $instance->update(['signaling_pid' => $signalingPid]);

            // Wait a bit for signaling server to start
            sleep(2);

            // Start UE instance
            $uePid = $this->startUEInstance($port);
            $instance->update([
                'ue_pid' => $uePid,
                'status' => 'running',
            ]);

            Log::info("Instance created successfully", [
                'user_id' => $user->id,
                'port' => $port,
                'signaling_pid' => $signalingPid,
                'ue_pid' => $uePid,
            ]);

            return $instance;
        } catch (\Exception $e) {
            // Cleanup on failure
            $this->releasePort($port);
            $instance->update(['status' => 'failed']);

            Log::error("Failed to create instance", [
                'user_id' => $user->id,
                'port' => $port,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Allocate an available port from the pool.
     */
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

    /**
     * Release a port back to the pool.
     */
    protected function releasePort(int $port): void
    {
        $cacheKey = $this->cachePrefix . 'allocated_ports';

        Cache::lock($cacheKey . ':lock', 10)->block(5, function () use ($cacheKey, $port) {
            $allocatedPorts = Cache::get($cacheKey, []);
            $allocatedPorts = array_diff($allocatedPorts, [$port]);
            Cache::put($cacheKey, array_values($allocatedPorts), now()->addHours(24));
        });
    }

    /**
     * Start the Node.js signaling server.
     */
    protected function startSignalingServer(int $port): int
    {
        $nodePath = config('pixel_streaming.node_path');
        $signalingScript = config('pixel_streaming.signaling_server');
        $scriptPath = $nodePath . DIRECTORY_SEPARATOR . $signalingScript;

        if (!file_exists($scriptPath)) {
            throw new \Exception("Signaling server script not found at: {$scriptPath}");
        }

        // Build the command to run the signaling server
        $command = "cmd /c \"cd /d \"{$nodePath}\" && start /B {$signalingScript} --HttpPort={$port} --StreamerPort={$port}\"";

        // Execute the command
        $process = SymfonyProcess::fromShellCommandline($command);
        $process->setTimeout(null);
        $process->start();

        // Since we're using start /B, we need to find the PID differently
        // For now, we'll return a placeholder. In production, you'd want to track this properly
        sleep(1);
        $pid = $this->findProcessByPort($port);

        Log::info("Signaling server started", [
            'port' => $port,
            'pid' => $pid,
            'path' => $nodePath,
        ]);

        return $pid ?? 0;
    }

    /**
     * Start the Unreal Engine instance.
     */
    protected function startUEInstance(int $port): int
    {
        $uePath = config('pixel_streaming.ue_path');
        $ueExe = config('pixel_streaming.ue_exe');
        $exePath = $uePath . DIRECTORY_SEPARATOR . $ueExe;

        if (!file_exists($exePath)) {
            throw new \Exception("UE executable not found at: {$exePath}");
        }

        // Build command to start UE with pixel streaming arguments
        $command = "cmd /c \"cd /d \"{$uePath}\" && start /B \"{$ueExe}\" -PixelStreamingIP=localhost -PixelStreamingPort={$port} -RenderOffScreen\"";

        // Execute the command
        $process = SymfonyProcess::fromShellCommandline($command);
        $process->setTimeout(null);
        $process->start();

        sleep(1);
        $pid = $this->findUEProcess();

        Log::info("UE instance started", [
            'port' => $port,
            'pid' => $pid,
            'path' => $uePath,
        ]);

        return $pid ?? 0;
    }

    /**
     * Find process ID by port (Windows specific).
     */
    protected function findProcessByPort(int $port): ?int
    {
        try {
            $result = shell_exec("netstat -ano | findstr :{$port}");
            if ($result) {
                preg_match('/\s+(\d+)\s*$/', $result, $matches);
                return isset($matches[1]) ? (int)$matches[1] : null;
            }
        } catch (\Exception $e) {
            Log::warning("Could not find process by port", ['port' => $port, 'error' => $e->getMessage()]);
        }
        return null;
    }

    /**
     * Find UE process (simplified - in production you'd want better tracking).
     */
    protected function findUEProcess(): ?int
    {
        try {
            $ueExe = config('pixel_streaming.ue_exe');
            $result = shell_exec("tasklist /FI \"IMAGENAME eq {$ueExe}\" /FO CSV /NH");
            if ($result && strpos($result, $ueExe) !== false) {
                preg_match('/","(\d+)"/', $result, $matches);
                return isset($matches[1]) ? (int)$matches[1] : null;
            }
        } catch (\Exception $e) {
            Log::warning("Could not find UE process", ['error' => $e->getMessage()]);
        }
        return null;
    }

    /**
     * Stop an instance and clean up resources.
     */
    public function stopInstance(PixelStreamingInstance $instance): void
    {
        $instance->update(['status' => 'stopping']);

        try {
            // Kill UE process
            if ($instance->ue_pid) {
                $this->killProcess($instance->ue_pid);
            }

            // Kill signaling server process
            if ($instance->signaling_pid) {
                $this->killProcess($instance->signaling_pid);
            }

            // Release port
            $this->releasePort($instance->signaling_port);

            $instance->update(['status' => 'stopped']);

            Log::info("Instance stopped successfully", [
                'instance_id' => $instance->id,
                'user_id' => $instance->user_id,
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to stop instance", [
                'instance_id' => $instance->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Kill a process by PID (Windows).
     */
    protected function killProcess(int $pid): void
    {
        try {
            shell_exec("taskkill /F /PID {$pid}");
            Log::info("Process killed", ['pid' => $pid]);
        } catch (\Exception $e) {
            Log::warning("Could not kill process", ['pid' => $pid, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Get all active instances.
     */
    public function getActiveInstances()
    {
        return PixelStreamingInstance::whereIn('status', ['starting', 'running'])
            ->with('user')
            ->get();
    }

    /**
     * Clean up inactive instances.
     */
    public function cleanupInactiveInstances(): int
    {
        $timeout = config('pixel_streaming.instance_timeout', 30);
        $cutoff = now()->subMinutes($timeout);

        $instances = PixelStreamingInstance::where('status', 'running')
            ->where('last_activity', '<', $cutoff)
            ->get();

        $count = 0;
        foreach ($instances as $instance) {
            try {
                $this->stopInstance($instance);
                $count++;
            } catch (\Exception $e) {
                Log::error("Failed to cleanup instance", [
                    'instance_id' => $instance->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }
}
