<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class IntegrationSettingController extends Controller
{
    public function index()
    {
        $settings = Setting::pluck('value', 'key');

        // Never send stored secrets back to the browser. An empty secret
        // field on submit means "keep the existing value" (see update()).
        foreach ($settings->keys() as $key) {
            if (Setting::isSecretKey($key)) {
                $settings[$key] = '';
            }
        }

        return view('admin.integrations.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'telegram_group_link'    => 'nullable|url',
            'telegram_bot_token'     => 'nullable|string',
            'telegram_bot_username'  => 'nullable|string|max:100',
            'telegram_admin_username' => 'nullable|string|max:100',
            'n8n_webhook_url'        => 'nullable|url',
            'n8n_webhook_secret'     => 'nullable|string',
            'n8n_admin_webhook_url'    => 'nullable|url',
            'n8n_admin_webhook_secret' => 'nullable|string',
            'whatsapp_bot_number'         => 'nullable|string|max:30',
            'n8n_whatsapp_webhook_url'    => 'nullable|url',
            'n8n_whatsapp_webhook_secret' => 'nullable|string',
            'dompetx_merchant_id'    => 'nullable|string',
            'dompetx_api_key'        => 'nullable|string',
            'belibayar_mode'         => 'nullable|in:live,sandbox',
            'belibayar_api_key'      => 'nullable|string',
            'belibayar_secret_key'   => 'nullable|string',
            'belibayar_webhook_secret' => 'nullable|string',
            'belibayar_whitelist_ip' => 'nullable|string',
            'threads_access_token'   => 'nullable|string',
            'threads_user_id'        => 'nullable|string',
            'payment_expired_minutes'=> 'nullable|integer|min:5|max:60',
            'default_slot_availability' => 'nullable|integer|min:0',
            'n8n_whitelist_ip'       => 'nullable|string',
            'dompetx_whitelist_ip'   => 'nullable|string',
        ]);

        $keys = [
            'telegram_group_link',
            'telegram_bot_token',
            'telegram_bot_username',
            'telegram_admin_username',
            'telegram_group_chat_id',
            'n8n_webhook_url',
            'n8n_webhook_secret',
            'n8n_admin_webhook_url',
            'n8n_admin_webhook_secret',
            'whatsapp_bot_number',
            'n8n_whatsapp_webhook_url',
            'n8n_whatsapp_webhook_secret',
            'dompetx_merchant_id',
            'dompetx_api_key',
            'dompetx_callback_url',
            'belibayar_mode',
            'belibayar_api_key',
            'belibayar_secret_key',
            'belibayar_webhook_secret',
            'belibayar_whitelist_ip',
            'threads_access_token',
            'threads_user_id',
            'payment_expired_minutes',
            'default_slot_availability',
            'n8n_whitelist_ip',
            'dompetx_whitelist_ip',
        ];

        foreach ($keys as $key) {
            if (!$request->has($key)) {
                continue;
            }

            $value = $request->get($key);

            // Secret fields are rendered empty; blank means unchanged.
            if (Setting::isSecretKey($key) && ($value === null || trim((string) $value) === '')) {
                continue;
            }

            Setting::set($key, $value);
        }

        Setting::set('threads_auto_post', $request->boolean('threads_auto_post') ? '1' : '0');

        return back()->with('success', 'Integration settings berhasil disimpan.');
    }
}