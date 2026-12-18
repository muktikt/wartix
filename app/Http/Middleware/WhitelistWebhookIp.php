<?php
namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhitelistWebhookIp
{
    public function handle(Request $request, Closure $next, string $type = 'n8n')
    {
        $settingKey = match ($type) {
            'dompetx'   => 'dompetx_whitelist_ip',
            'belibayar' => 'belibayar_whitelist_ip',
            default     => 'n8n_whitelist_ip',
        };
        $envKey = match ($type) {
            'dompetx'   => 'DOMPETX_WHITELIST_IP',
            'belibayar' => 'BELIBAYAR_WHITELIST_IP',
            default     => 'N8N_WHITELIST_IP',
        };

        $whitelist = Setting::get($settingKey, env($envKey, ''));

        if (empty(trim($whitelist))) {
            return $next($request);
        }

        $allowedIps = array_map('trim', explode(',', $whitelist));
        $clientIp   = $request->ip();

        if (!in_array($clientIp, $allowedIps)) {
            Log::warning("Webhook IP blocked: {$clientIp} (type: {$type})");
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return $next($request);
    }
}