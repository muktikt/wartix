<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\BelibayarService;
use Illuminate\Http\Request;

class BelibayarCallbackController extends Controller
{
    public function handle(Request $request, BelibayarService $belibayar)
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Belibayar-Signature', '');
        $decoded = json_decode($rawBody, true);
        $data = is_array($decoded) ? $decoded : [];

        // Do not log the signature or raw callback body; both can contain
        // transaction and customer details.
        $result = $belibayar->handleCallback($data, $rawBody, $signature);

        if (!$result['ok']) {
            return response()->json(['error' => $result['message']], $result['status_code']);
        }

        return response()->json(['status' => 'ok']);
    }
}
