<?php

namespace App\Http\Controllers;

use App\Models\PixelStreamingInstance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class StreamProxyController extends Controller
{
    /**
     * Proxy the pixel streaming player with injected WebSocket URL.
     */
    public function player(Request $request, int $port)
    {
        // Verify this is a valid active instance
        $instance = PixelStreamingInstance::where('signaling_port', $port)
            ->whereIn('status', ['starting', 'running'])
            ->firstOrFail();

        // Fetch the original HTML from the signaling server
        try {
            $response = Http::timeout(5)->get("http://127.0.0.1:{$port}/");

            if (!$response->successful()) {
                abort(502, 'Signaling server not responding');
            }

            $html = $response->body();

            // Fix relative paths in HTML to include port
            $html = preg_replace(
                '/(href|src)=(["\'])(?!http|\/\/|data:)([^"\']+)(["\'])/i',
                '$1=$2/stream/' . $port . '/$3$4',
                $html
            );

            // Inject WebSocket configuration
            $wsUrl = "ws://127.0.0.1:{$port}";
            $inject = "<script>window.EPIC_PIXEL_STREAMING_CONFIG = { ss: '{$wsUrl}' };</script>";

            // Try multiple injection points
            if (strpos($html, '</head>') !== false) {
                $html = str_replace('</head>', $inject . '</head>', $html);
            } else {
                $html = $inject . $html;
            }

            return response($html)
                ->header('Content-Type', 'text/html')
                ->header('X-Streaming-Port', $port);

        } catch (\Exception $e) {
            abort(502, 'Failed to connect to signaling server: ' . $e->getMessage());
        }
    }

    /**
     * Proxy static assets (JS, CSS, images) from signaling server.
     */
    public function asset(Request $request, int $port, string $path)
    {
        try {
            $response = Http::timeout(5)->get("http://127.0.0.1:{$port}/{$path}");

            if (!$response->successful()) {
                abort(404);
            }

            // Determine content type
            $contentType = $response->header('Content-Type') ?: $this->getMimeType($path);

            $body = $response->body();

            // If it's JavaScript, replace hardcoded WebSocket URLs
            if (str_ends_with($path, '.js')) {
                $wsUrl = "ws://127.0.0.1:{$port}";

                // Replace common WebSocket URL patterns
                $body = preg_replace(
                    '/(ws:\/\/|wss:\/\/)(localhost|127\.0\.0\.1)(:\d+)?/i',
                    $wsUrl,
                    $body
                );

                // Replace localhost:80 specifically
                $body = str_replace('ws://localhost:80', $wsUrl, $body);
                $body = str_replace('ws://localhost/', $wsUrl, $body);
                $body = str_replace('ws://localhost', $wsUrl, $body);
            }

            return response($body)
                ->header('Content-Type', $contentType);

        } catch (\Exception $e) {
            abort(404);
        }
    }

    /**
     * Get MIME type from file extension.
     */
    protected function getMimeType(string $path): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return match($extension) {
            'js' => 'application/javascript',
            'css' => 'text/css',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            'woff', 'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            default => 'application/octet-stream',
        };
    }
}
