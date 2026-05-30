<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class RedisDispatchService
{
    protected string $stream;

    public function __construct()
    {
        $this->stream = config('crawler.task_stream', 'crawler:task:stream');
    }

    /**
     * Dispatch a task to Redis stream
     */
    public function dispatch(array $data): string
    {
        try {
            $messageId = Redis::xadd(
                $this->stream,
                '*',
                [
                    'task_item_id'   => (string) $data['task_item_id'],
                    'keywords'       => json_encode($data['keywords'], JSON_UNESCAPED_UNICODE),
                    'crawl_location' => (string) $data['crawl_location'],
                    'type'           => (string) $data['type'],
                ]
            );

            Log::info('Task dispatched to Redis stream', [
                'stream'     => $this->stream,
                'message_id' => $messageId,
                'task_id'    => $data['task_item_id'],
            ]);

            return $messageId;

        } catch (\Throwable $e) {
            Log::error('Failed to dispatch task to Redis', [
                'error' => $e->getMessage(),
                'data'  => $data,
            ]);
            throw $e;
        }
    }
}