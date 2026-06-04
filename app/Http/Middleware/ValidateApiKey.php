<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

class ValidateApiKey
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-API-Key');

        if (!$apiKey) {
            Log::warning('API request without API key', [
                'ip'   => $request->ip(),
                'path' => $request->path(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'API key is required. Please provide X-API-Key header.',
            ], 401);
        }

        $validKeys = $this->getValidApiKeys();

        if (!in_array($apiKey, $validKeys, true)) {
            Log::warning('API request with invalid API key', [
                'ip'      => $request->ip(),
                'path'    => $request->path(),
                'api_key' => substr($apiKey, 0, 8) . '...',
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid API key.',
            ], 403);
        }

        // Log::info('API request authenticated', [
        //     'ip'   => $request->ip(),
        //     'path' => $request->path(),
        // ]);

        return $next($request);
    }

    /**
     * Get valid API keys from configuration
     */
    protected function getValidApiKeys(): array
    {
        $keys = config('crawler.api_keys', '');

        if (empty($keys)) {
            return [];
        }

        // Support comma-separated keys
        if (is_string($keys)) {
            return array_filter(array_map('trim', explode(',', $keys)));
        }

        // Support array of keys
        if (is_array($keys)) {
            return array_filter($keys);
        }

        return [];
    }
}