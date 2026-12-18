<?php
namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\BelibayarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BelibayarCallbackController extends Controller
{
    public function handle(Request $request, BelibayarService $belibayar)
    {
        $rawBody   = $request->getContent();
        $signature = $request->header('X-Belibayar-Signature', '');

        Log::info('Belibayar callback received', [
            'signature' => $signature,
            'body'      => $rawBody,
        ]);

        $data   = $request->all();
        $result = $belibayar->handleCallback($data, $rawBody, $signature);

        if (!$result['ok']) {
            return response()->json(['error' => $result['message']], $result['status_code']);
        }

        return response()->json(['status' => 'ok']);
    }
}
