<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantAuth
{
    public function handle(Request $request, Closure $next)
    {
        $id = DB::table('merchants')
            ->where('api_key_hash', hash('sha256', (string) $request->header('X-Api-Key')))->value('id');
        if (! $id) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid API key. Please provide a valid registered merchant API key.',
                'error_code' => 'INVALID_API_KEY',
            ], 401);
        }
        $request->attributes->set('merchant_id', (int) $id);
        return $next($request);
    }
}
