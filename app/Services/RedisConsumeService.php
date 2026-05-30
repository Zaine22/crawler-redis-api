<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class RedisConsumeService
{
    protected string $stream;
    protected string $group;
    protected string $consumer;

    public function __construct()
    {
        $this->stream = config('crawler.result_stream', 'crawler:result:stream');
        $this->group = config('crawler.consumer_group', 'backend_group');
        $this->consumer = 'api_' . gethostname() . '_' . uniqid();

        $this->ensureConsumerGroupExists();
    }

    /**
     * Ensure consumer group exists
     */
    protected function ensureConsumerGroupExists(): void
    {
        try {
            Redis::executeRaw([
                'XGROUP', 'CREATE',
                $this->stream,
                $this->group,
                '0',
                'MKSTREAM',
            ]);
        } catch (\Throwable $e) {
            // Group already exists, ignore
        }
    }

    /**
     * Get crawler results from Redis stream
     */
    public function getResults(int $limit = 10, int $timeout = 5000): array
    {
        try {
            $messages = Redis::executeRaw([
                'XREADGROUP',
                'GROUP', $this->group, $this->consumer,
                'COUNT', $limit,
                'BLOCK', $timeout,
                'STREAMS', $this->stream, '>',
            ]);

            if (empty($messages) || empty($messages[0][1])) {
                return [];
            }

            return $this->parseMessages($messages[0][1]);

        } catch (\Throwable $e) {
            Log::error('Failed to get results from Redis', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Parse Redis stream messages
     */
    protected function parseMessages(array $messages): array
    {
        $results = [];

        foreach ($messages as $message) {
            $id = $message[0];
            $raw = $message[1];

            $data = [];
            for ($i = 0; $i < count($raw); $i += 2) {
                $data[$raw[$i]] = $raw[$i + 1] ?? null;
            }

            $payload = [];
            if (!empty($data['payload'])) {
                $payload = json_decode($data['payload'], true) ?? [];
            }

            $results[] = [
                'message_id'     => $id,
                'task_item_id'   => $payload['task_item_id'] ?? $data['task_item_id'] ?? null,
                'result_file'    => $payload['result_file'] ?? null,
                'error_message'  => $payload['error_message'] ?? null,
                'no_result'      => $payload['no_result'] ?? false,
                'crawler_machine' => $payload['crawler_machine'] ?? null,
                'payload'        => $payload,
                'raw_data'       => $data,
            ];
        }

        return $results;
    }

    /**
     * Acknowledge processed messages
     */
    public function acknowledge(array $messageIds): int
    {
        try {
            $acknowledged = 0;

            foreach ($messageIds as $messageId) {
                $result = Redis::executeRaw([
                    'XACK',
                    $this->stream,
                    $this->group,
                    $messageId,
                ]);

                $acknowledged += $result;
            }

            Log::info('Messages acknowledged', [
                'count'       => $acknowledged,
                'message_ids' => $messageIds,
            ]);

            return $acknowledged;

        } catch (\Throwable $e) {
            Log::error('Failed to acknowledge messages', [
                'error'       => $e->getMessage(),
                'message_ids' => $messageIds,
            ]);
            throw $e;
        }
    }

    /**
     * Check Redis connection
     */
    public function checkRedisConnection(): bool
    {
        try {
            Redis::ping();
            return true;
        } catch (\Throwable $e) {
            Log::error('Redis connection check failed', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
