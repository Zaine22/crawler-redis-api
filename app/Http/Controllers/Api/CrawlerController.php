<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RedisDispatchService;
use App\Services\RedisConsumeService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CrawlerController extends Controller
{
    public function __construct(
        protected RedisDispatchService $dispatchService,
        protected RedisConsumeService $consumeService
    ) {}

    /**
     * Dispatch a crawler task
     */
    public function dispatchTask(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'task_item_id'   => 'required|string',
            'keywords'       => 'required|array',
            'crawl_location' => 'required|string',
            'type'           => 'required|string|in:google_discovery_batch,patrol,non_patrol',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $messageId = $this->dispatchService->dispatch($request->all());

            Log::info('Crawler task dispatched', [
                'task_item_id' => $request->task_item_id,
                'message_id'   => $messageId,
            ]);

            return response()->json([
                'success'    => true,
                'message'    => 'Task dispatched successfully',
                'message_id' => $messageId,
            ], 201);

        } catch (\Throwable $e) {
            Log::error('Failed to dispatch crawler task', [
                'error' => $e->getMessage(),
                'data'  => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to dispatch task',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get crawler results
     */
    public function getResults(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit'   => 'sometimes|integer|min:1|max:100',
            'timeout' => 'sometimes|integer|min:0|max:30000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $limit = $request->input('limit', 10);
            $timeout = $request->input('timeout', 5000);

            $results = $this->consumeService->getResults($limit, $timeout);

            return response()->json([
                'success' => true,
                'results' => $results,
                'count'   => count($results),
            ]);

        } catch (\Throwable $e) {
            Log::error('Failed to get crawler results', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get results',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Acknowledge processed messages
     */
    public function acknowledgeResults(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'message_ids'   => 'required|array',
            'message_ids.*' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $acknowledged = $this->consumeService->acknowledge($request->message_ids);

            Log::info('Messages acknowledged', [
                'count'       => count($request->message_ids),
                'message_ids' => $request->message_ids,
            ]);

            return response()->json([
                'success'      => true,
                'message'      => 'Messages acknowledged successfully',
                'acknowledged' => $acknowledged,
            ]);

        } catch (\Throwable $e) {
            Log::error('Failed to acknowledge messages', [
                'error'       => $e->getMessage(),
                'message_ids' => $request->message_ids,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to acknowledge messages',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Health check endpoint
     */
    public function healthCheck(): JsonResponse
    {
        try {
            $redisStatus = $this->consumeService->checkRedisConnection();

            return response()->json([
                'status' => 'ok',
                'redis'  => $redisStatus ? 'connected' : 'disconnected',
                'time'   => now()->toIso8601String(),
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'redis'  => 'disconnected',
                'error'  => $e->getMessage(),
                'time'   => now()->toIso8601String(),
            ], 503);
        }
    }
}
