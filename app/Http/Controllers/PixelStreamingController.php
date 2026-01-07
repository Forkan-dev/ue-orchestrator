<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\InstanceOrchestrationService;
use App\Models\PixelStreamingInstance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PixelStreamingController extends Controller
{
    public function __construct(
        protected InstanceOrchestrationService $orchestrationService
    ) {}

    /**
     * Show the pixel streaming landing page.
     */
    public function index(): Response
    {
        $user = Auth::user();

        // Get user's active instance if exists
        $activeInstance = PixelStreamingInstance::where('user_id', $user->id)
            ->whereIn('status', ['starting', 'running'])
            ->first();

        return Inertia::render('PixelStreaming/Index', [
            'activeInstance' => $activeInstance ? [
                'id' => $activeInstance->id,
                'status' => $activeInstance->status,
                'streamingUrl' => $activeInstance->getStreamingUrl(),
                'port' => $activeInstance->signaling_port,
            ] : null,
        ]);
    }

    /**
     * Start a new pixel streaming instance for the authenticated user.
     */
    public function start(Request $request)
    {
        try {
            $user = Auth::user();
            $instance = $this->orchestrationService->getOrCreateInstance($user);

            return response()->json([
                'success' => true,
                'instance' => [
                    'id' => $instance->id,
                    'status' => $instance->status,
                    'streamingUrl' => $instance->getStreamingUrl(),
                    'port' => $instance->signaling_port,
                ],
                'message' => 'Instance started successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to start instance: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Stop the user's active instance.
     */
    public function stop(Request $request)
    {
        try {
            $user = Auth::user();

            $instance = PixelStreamingInstance::where('user_id', $user->id)
                ->whereIn('status', ['starting', 'running'])
                ->firstOrFail();

            $this->orchestrationService->stopInstance($instance);

            return response()->json([
                'success' => true,
                'message' => 'Instance stopped successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to stop instance: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update activity timestamp for the user's instance (heartbeat).
     */
    public function heartbeat(Request $request)
    {
        try {
            $user = Auth::user();

            $instance = PixelStreamingInstance::where('user_id', $user->id)
                ->whereIn('status', ['starting', 'running'])
                ->first();

            if ($instance) {
                $instance->updateActivity();

                return response()->json([
                    'success' => true,
                    'message' => 'Heartbeat recorded',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No active instance found',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to record heartbeat: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get the status of the user's instance.
     */
    public function status(Request $request)
    {
        try {
            $user = Auth::user();

            $instance = PixelStreamingInstance::where('user_id', $user->id)
                ->whereIn('status', ['starting', 'running'])
                ->first();

            if ($instance) {
                return response()->json([
                    'success' => true,
                    'instance' => [
                        'id' => $instance->id,
                        'status' => $instance->status,
                        'streamingUrl' => $instance->getStreamingUrl(),
                        'port' => $instance->signaling_port,
                    ],
                ]);
            }

            return response()->json([
                'success' => true,
                'instance' => null,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get status: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all active instances (admin only).
     */
    public function admin(Request $request)
    {
        $instances = $this->orchestrationService->getActiveInstances();

        return Inertia::render('PixelStreaming/Admin', [
            'instances' => $instances->map(fn($instance) => [
                'id' => $instance->id,
                'user_id' => $instance->user_id,
                'user_name' => $instance->user->name,
                'user_email' => $instance->user->email,
                'status' => $instance->status,
                'port' => $instance->signaling_port,
                'streamingUrl' => $instance->getStreamingUrl(),
                'last_activity' => $instance->last_activity?->diffForHumans(),
                'created_at' => $instance->created_at->diffForHumans(),
            ]),
        ]);
    }
}
