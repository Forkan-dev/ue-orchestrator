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
        // Clean up any old stopped instances for this user
        PixelStreamingInstance::where('user_id', $user->id)
            ->where('status', 'stopped')
            ->delete();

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

            // Start UE instance (connects to streamer port)
            $streamerPort = $port + 1;
            $uePid = $this->startUEInstance($streamerPort);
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

            // Increment by 2 to use only even ports (9000, 9002, 9004, 9006)
            for ($port = $this->portStart; $port <= $this->portEnd; $port += 2) {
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
        $signalingServerPath = $nodePath . DIRECTORY_SEPARATOR . 'SignallingWebServer';
        $entryPoint = 'dist' . DIRECTORY_SEPARATOR . 'index.js';
        $fullEntryPoint = $signalingServerPath . DIRECTORY_SEPARATOR . $entryPoint;

        if (!file_exists($fullEntryPoint)) {
            throw new \Exception("Signaling server entry point not found at: {$fullEntryPoint}");
        }

        $streamerPort = $port + 1; // Streamer needs separate port from player
        $sfuPort = $port + 100;
        $wwwPath = $signalingServerPath . DIRECTORY_SEPARATOR . 'www';

        // Create custom config file for this instance
        $configPath = $this->createInstanceConfig($signalingServerPath, $port, $streamerPort, $sfuPort, $wwwPath);

        // PowerShell command to start node process with working directory set correctly
        $psCommand = sprintf(
            'Start-Process -FilePath "node" -ArgumentList "%s","--config_file=%s" -WorkingDirectory "%s" -WindowStyle Hidden -PassThru | Select-Object -ExpandProperty Id',
            $entryPoint,
            $configPath,
            $signalingServerPath
        );

        $command = sprintf(
            'powershell -NoProfile -Command "%s"',
            addslashes($psCommand)
        );

        Log::info("Starting signaling server", [
            'command' => $command,
            'port' => $port,
        ]);

        // Execute and capture PID
        $output = shell_exec($command);
        $pid = $output ? (int)trim($output) : 0;

        if ($pid > 0) {
            // Wait for server to actually bind to port
            sleep(3);

            // Verify it's listening
            $listening = $this->isPortListening($port);
            if ($listening) {
                Log::info("Signaling server started successfully", [
                    'port' => $port,
                    'pid' => $pid,
                ]);
            } else {
                Log::warning("Signaling server process started but not listening on port", [
                    'port' => $port,
                    'pid' => $pid,
                ]);
            }
        } else {
            Log::error("Failed to start signaling server - no PID returned", [
                'port' => $port,
            ]);
        }

        return $pid;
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
        // UE connects to the streamer port (not the player port)
        $command = "cmd /c \"cd /d \"{$uePath}\" && start \"UE_Instance\" /B \"{$ueExe}\" -PixelStreamingIP=localhost -PixelStreamingPort={$port} -RenderOffScreen\"";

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
     * Create instance-specific www folder with modified index.html.
     */
    protected function createInstanceWwwFolder(string $originalWwwPath, int $port): string
    {
        $instanceWwwDir = storage_path('pixel_streaming_www') . DIRECTORY_SEPARATOR . "www_{$port}";

        // Remove old instance folder if exists
        if (is_dir($instanceWwwDir)) {
            $this->deleteDirectory($instanceWwwDir);
        }

        mkdir($instanceWwwDir, 0755, true);

        // Copy all files from original www
        $this->recursiveCopy($originalWwwPath, $instanceWwwDir);

        // Modify index.html to inject WebSocket URL
        $indexPath = $instanceWwwDir . DIRECTORY_SEPARATOR . 'index.html';
        if (file_exists($indexPath)) {
            $html = file_get_contents($indexPath);
            $wsUrl = "ws://127.0.0.1:{$port}";

            // Inject WebSocket URL as a global variable before any scripts load
            $inject = "<script>window.PIXEL_STREAMING_SETTINGS = { signallingServerUrl: '{$wsUrl}' };</script>";
            $html = str_replace('</head>', $inject . '</head>', $html);

            file_put_contents($indexPath, $html);

            Log::info("Modified index.html for instance", [
                'path' => $indexPath,
                'ws_url' => $wsUrl,
            ]);
        }

        return $instanceWwwDir;
    }

    /**
     * Recursively copy directory.
     */
    protected function recursiveCopy(string $src, string $dst): void
    {
        $dir = opendir($src);
        @mkdir($dst);
        while(($file = readdir($dir)) !== false) {
            if ($file != '.' && $file != '..') {
                if (is_dir($src . DIRECTORY_SEPARATOR . $file)) {
                    $this->recursiveCopy($src . DIRECTORY_SEPARATOR . $file, $dst . DIRECTORY_SEPARATOR . $file);
                } else {
                    copy($src . DIRECTORY_SEPARATOR . $file, $dst . DIRECTORY_SEPARATOR . $file);
                }
            }
        }
        closedir($dir);
    }

    /**
     * Recursively delete directory.
     */
    protected function deleteDirectory(string $dir): bool
    {
        if (!file_exists($dir)) {
            return true;
        }
        if (!is_dir($dir)) {
            return unlink($dir);
        }
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            if (!$this->deleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) {
                return false;
            }
        }
        return rmdir($dir);
    }

    /**
     * Create instance-specific config file.
     */
    protected function createInstanceConfig(string $signalingServerPath, int $playerPort, int $streamerPort, int $sfuPort, string $wwwPath): string
    {
        $configDir = storage_path('pixel_streaming_configs');
        if (!is_dir($configDir)) {
            mkdir($configDir, 0755, true);
        }

        $configFile = $configDir . DIRECTORY_SEPARATOR . "config_{$playerPort}.json";

        $config = [
            'player_port' => $playerPort,
            'streamer_port' => $streamerPort,
            'sfu_port' => $sfuPort,
            'http_root' => $wwwPath,
            'homepage' => 'index.html',
            'public_ip' => '127.0.0.1',
            'https' => false,
            'serve' => true,
            'log_level_console' => 'info',
            'log_folder' => $signalingServerPath . DIRECTORY_SEPARATOR . 'logs',
        ];

        file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        Log::info("Created config file for instance", [
            'config_file' => $configFile,
            'player_port' => $playerPort,
        ]);

        return $configFile;
    }

    /**
     * Check if a port is listening (Windows specific).
     */
    protected function isPortListening(int $port): bool
    {
        try {
            $result = shell_exec("netstat -ano | findstr :{$port}");
            if ($result && (strpos($result, 'LISTENING') !== false || strpos($result, 'ESTABLISHED') !== false)) {
                return true;
            }
        } catch (\Exception $e) {
            Log::warning("Could not check port status", ['port' => $port, 'error' => $e->getMessage()]);
        }
        return false;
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
