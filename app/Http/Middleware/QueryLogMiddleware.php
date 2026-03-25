<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class QueryLogMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Enable query logging
        DB::enableQueryLog();

        $response = $next($request);

        // Get all executed queries
        $queries = DB::getQueryLog();
        $queryCount = count($queries);

        // Log query count and details
        $logData = [
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'query_count' => $queryCount,
            'queries' => $queries,
        ];

        // Log to Laravel log file
        Log::info('Database Query Log', $logData);

        // Optionally add query count to response headers (only in development)
        if (config('app.debug')) {
            $response->headers->set('X-Query-Count', $queryCount);
            $response->headers->set('X-Query-Time', $this->calculateTotalTime($queries) . 'ms');
        }

        return $response;
    }

    /**
     * Calculate total execution time for all queries
     */
    private function calculateTotalTime(array $queries): float
    {
        $totalTime = 0;
        foreach ($queries as $query) {
            $totalTime += $query['time'] ?? 0;
        }
        return round($totalTime, 2);
    }
}

