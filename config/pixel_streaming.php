<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pixel Streaming Infrastructure Path
    |--------------------------------------------------------------------------
    |
    | The absolute path to the Node.js PixelStreamingInfrastructure directory
    |
    */
    'node_path' => env('PIXEL_STREAMING_NODE_PATH', 'C:\PixelStreamingInfrastructure'),

    /*
    |--------------------------------------------------------------------------
    | Unreal Engine Builds Path
    |--------------------------------------------------------------------------
    |
    | The absolute path to the directory containing UE executable builds
    |
    */
    'ue_path' => env('PIXEL_STREAMING_UE_PATH', 'C:\UEBuilds'),

    /*
    |--------------------------------------------------------------------------
    | Unreal Engine Executable Name
    |--------------------------------------------------------------------------
    |
    | The name of the UE executable file to launch
    |
    */
    'ue_exe' => env('PIXEL_STREAMING_UE_EXE', 'YourGameName.exe'),

    /*
    |--------------------------------------------------------------------------
    | Signaling Server Script
    |--------------------------------------------------------------------------
    |
    | The script file to run the Node.js signaling server (e.g., run.bat)
    |
    */
    'signaling_server' => env('PIXEL_STREAMING_SIGNALING_SERVER', 'run.bat'),

    /*
    |--------------------------------------------------------------------------
    | Port Pool Configuration
    |--------------------------------------------------------------------------
    |
    | Define the range of ports available for allocation to instances
    |
    */
    'port_start' => env('PIXEL_STREAMING_PORT_START', 8888),
    'port_end' => env('PIXEL_STREAMING_PORT_END', 8894),

    /*
    |--------------------------------------------------------------------------
    | Base URL
    |--------------------------------------------------------------------------
    |
    | The base URL for accessing pixel streaming instances
    |
    */
    'base_url' => env('PIXEL_STREAMING_BASE_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Instance Timeout
    |--------------------------------------------------------------------------
    |
    | Maximum idle time (in minutes) before an instance is considered inactive
    |
    */
    'instance_timeout' => env('PIXEL_STREAMING_INSTANCE_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Cache Key Prefix
    |--------------------------------------------------------------------------
    |
    | Prefix for cache keys used by the orchestration system
    |
    */
    'cache_prefix' => 'pixel_streaming:',

];
