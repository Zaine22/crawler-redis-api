<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Crawler API Configuration
    |--------------------------------------------------------------------------
    */

    // API Keys for authentication
    'api_keys' => env('CRAWLER_API_KEYS', ''),

    // Redis Stream Names
    'task_stream' => env('CRAWLER_TASK_STREAM', 'crawler:task:stream'),
    'result_stream' => env('CRAWLER_RESULT_STREAM', 'crawler:result:stream'),

    // Consumer Group
    'consumer_group' => env('CRAWLER_CONSUMER_GROUP', 'backend_group'),

    // Rate Limiting
    'rate_limit' => env('CRAWLER_API_RATE_LIMIT', 60), // requests per minute

];
