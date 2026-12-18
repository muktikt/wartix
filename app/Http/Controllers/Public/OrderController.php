<?php
namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderGuest;
use App\Models\OrderCustomField;
use App\Models\OrderCategoryChoice;
use App\Models\SalePhase;
use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Models\Scopes\HideUnlinkedOrdersScope;
use App\Services\TelegramLinkTokenService;
use Inertia\Inertia;

class OrderController extends Controller
{
    public function store(Request $request)
    {
        // --- Validasi awal ---
        $request->validate([
            'event_id'                              => 'required|exists:events,id',
            'sale_phase_id'                         => 'required|exists:sale_phases,id',
            'category_choices'                      => 'required|array|min:1',
            'category_choices.*.ticket_category_id' => 'nullable|exists:ticket_categories,id',
            'category_choices.*.priority'           => 'required|integer|min:1',
            'full_name'                             => 'required|string|max:255',
            'phone_number'                          => 'required|string|max:20',
            'email'                                 => 'required|email|max:255',
            'telegram_username'                     => 'required|string|max:100',
            'social_media_screenshot'               => 'required|extensions:jpg,jpeg,png,webp|max:2048',
            'identity_number'                       => 'nullable|string|max:16',
        ]);

        $event = Event::with('customFields')->findOrFail($request->event_id);

        // --- Cek status event ---
        if (in_array($event->status, ['finished', 'slot_penuh'])) {
            return back()->withInput()->withErrors([
                'event_id' => 'Pendaftaran untuk event ini sudah ditutup.',
            ]);
        }

        // --- Cek device token (rate limit: 1 order per device per event) ---
        $deviceToken = $request->cookie('device_token') ?: Str::uuid()->toString();

        $existingOrder = Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
            ->where('device_token', $deviceToken)
            ->where('event_id', $event->id)
            ->whereNotIn('order_status', ['cancelled', 'failed'])
            ->first();

        if ($existingOrder) {
            return back()->withInput()->withErrors([
                'event_id' => 'Kamu sudah pernah order untuk event ini. Order kamu ('. $existingOrder->order_code .') sedang diproses. Silakan tunggu hingga order selesai atau dihubungi admin.',
            ]);
        }

        // --- Cek sale phase ---
        $phase = SalePhase::where('event_id', $event->id)->find($request->sale_phase_id);

        if (!$phase) {
            return back()->withInput()->withErrors([
                'sale_phase_id' => 'Sale phase tidak valid untuk event ini.',
            ]);
        }

        if ($phase->status === 'closed') {
            return back()->withInput()->withErrors([
                'sale_phase_id' => 'Sale phase ini sudah ditutup.',
            ]);
        }

        // --- Filter dan urutkan pilihan kategori ---
        $categoryChoices = collect($request->category_choices)
            ->filter(fn ($choice) => !empty($choice['ticket_category_id']))
            ->sortBy('priority')
            ->values();

        if ($categoryChoices->isEmpty()) {
            return back()->withInput()->withErrors([
                'category_choices' => 'Silakan pilih minimal satu kategori tiket.',
            ]);
        }

        // --- Kategori utama & cadangan gak boleh sama --- 
        $duplicateCategoryIds = $categoryChoices->pluck('ticket_category_id')->duplicates(); 
        if ($duplicateCategoryIds->isNotEmpty()) { 
            return back()->withInput()->withErrors([ 
                'category_choices' => 'Kategori utama dan cadangan tidak boleh sama. Silakan pilih kategori yang berbeda.', 
            ]); 
        }

        // --- Kategori UTAMA ---
        $primaryCategoryId = $categoryChoices->first()['ticket_category_id'];
        $category = TicketCategory::where('event_id', $event->id)
            ->where('is_active', true)
            ->find($primaryCategoryId);

        if (!$category) {
            return back()->withInput()->withErrors([
                'category_choices' => 'Kategori utama tidak valid untuk event ini.',
            ]);
        }

        // --- Validasi kategori cadangan ---
        foreach ($categoryChoices->skip(1) as $choice) {
            if (!TicketCategory::where('event_id', $event->id)->where('is_active', true)->where('id', $choice['ticket_category_id'])->exists()) {
                return back()->withInput()->withErrors([
                    'category_choices' => 'Salah satu kategori cadangan tidak valid untuk event ini.',
                ]);
            }
        }

        // --- Validasi tambahan berdasarkan event setting ---
        $maxQty = min($event->max_ticket_per_order, $category->max_qty ?: $event->max_ticket_per_order);

        $rules = [
            'qty' => "required|integer|min:1|max:{$maxQty}",
        ];

        if ($event->identity_mode === 'nik_only') {
            $rules['identity_number'] = 'required|digits:16';
        }

        if ($phase && $phase->is_membership) {
            $rules['membership_code'] = 'required|string|max:255';
        }

        // Gelar hanya wajib untuk platform yang punya field gelar di form aslinya
        if (in_array($event->platform_type, \App\Models\Order::PLATFORMS_WITH_TITLE, true)) {
            $rules['title'] = 'required|in:' . implode(',', array_keys(\App\Models\Order::TITLE_OPTIONS));
        }

        // Gender hanya wajib untuk platform yang punya field ini (goers)
        if (in_array($event->platform_type, \App\Models\Order::PLATFORMS_WITH_GENDER, true)) {
            $rules['gender'] = 'required|in:' . implode(',', array_keys(\App\Models\Order::GENDER_OPTIONS));
        }

        // Tanggal lahir hanya wajib untuk platform yang punya field ini (loket, goers)
        if (in_array($event->platform_type, \App\Models\Order::PLATFORMS_WITH_BIRTH_DATE, true)) {
            $rules['birth_date'] = 'required|date|before:today';
        }

        // Kota hanya wajib untuk platform yang punya field ini (goers)
        if (in_array($event->platform_type, \App\Models\Order::PLATFORMS_WITH_CITY, true)) {
            $rules['city'] = 'required|string|max:255';
        }

        // Metode pembayaran hanya wajib untuk platform yang punya field ini (fasticket)
        if (in_array($event->platform_type, \App\Models\Order::PLATFORMS_WITH_PAYMENT_METHOD, true)) {
            $allowedPaymentMethods = collect(\App\Models\Order::PAYMENT_METHOD_GROUPS)->flatMap(fn ($options) => array_keys($options));
            $rules['payment_method'] = 'required|in:' . $allowedPaymentMethods->implode(',');
        }

        $activeCustomFields = $event->customFields->where('is_active', true);

        foreach ($activeCustomFields as $field) {
            $fieldRules = [$field->is_required ? 'required' : 'nullable', 'string', 'max:1000'];

            if ($field->field_type === 'select' && !empty($field->options)) {
                $fieldRules[] = Rule::in($field->options);
            }

            $rules["custom_fields.{$field->id}"] = $fieldRules;
        }

        $requestedQty = (int) $request->input('qty', 1);
        if ($event->guest_enabled && $event->guest_mode === 'multi_guest' && $requestedQty > 1) {
            for ($i = 2; $i <= $requestedQty; $i++) {
                $rules["guest_nik_{$i}"] = 'required|digits:16';
            }
        }

        $request->validate($rules);

        $qty = (int) $request->qty;

        if ($event->require_unique_identity_number && $event->guest_enabled && $event->guest_mode === 'multi_guest' && $qty > 1) {
            $identityNumbers = collect([$request->identity_number])
                ->merge(collect(range(2, $qty))->map(fn ($i) => $request->input("guest_nik_{$i}")))
                ->filter()
                ->map(fn ($value) => trim((string) $value));

            if ($identityNumbers->duplicates()->isNotEmpty()) {
                return back()->withInput()->withErrors([
                    'identity_number' => 'NIK pemesan dan guest tambahan tidak boleh sama.',
                ]);
            }
        }

        // --- Cek slot event ---
        // One order consumes one slot, regardless of its ticket qty.
        $availableSlots = $event->resolved_available_slots;
        if ($availableSlots !== null && $availableSlots < 1) {
            return back()->withInput()->withErrors([
                'qty' => 'Slot untuk event ini sudah penuh.',
            ]);
        }

        // --- Cek slot kategori ---
        if ($category->slot_limit !== null) {
            $soldCategory = Order::withoutGlobalScopes()
                ->where('ticket_category_id', $category->id)
                ->whereNotIn('order_status', ['failed', 'cancelled'])
                ->count();

            if ($soldCategory + 1 > $category->slot_limit) {
                return back()->withInput()->withErrors([
                    'category_choices' => 'Slot untuk kategori utama sudah penuh atau tidak mencukupi.',
                ]);
            }
        }

        // --- Cek slot phase ---
        if ($phase->slot_limit !== null) {
            $soldPhase = Order::withoutGlobalScopes()
                ->where('sale_phase_id', $phase->id)
                ->whereNotIn('order_status', ['failed', 'cancelled'])
                ->count();

            if ($soldPhase + 1 > $phase->slot_limit) {
                return back()->withInput()->withErrors([
                    'sale_phase_id' => 'Slot untuk sale phase ini sudah penuh atau tidak mencukupi.',
                ]);
            }
        }

        // --- Hitung fee ---
        $serviceFeeTotal  = $category->fee_per_ticket * $qty;
        $ticketPriceTotal = 0;
        $grandTotal       = 0;

        if ($category->payment_mode === 'service_fee_only') {
            $grandTotal = $serviceFeeTotal;
        } elseif ($category->payment_mode === 'full_payment') {
            $ticketPriceTotal = $category->ticket_price * $qty;
            $grandTotal       = $serviceFeeTotal + $ticketPriceTotal;
        } elseif ($category->payment_mode === 'custom_payment') {
            $grandTotal = $category->custom_payment_amount ?? $serviceFeeTotal;
        }

        // --- Simpan order dalam database transaction ---
        $screenshotPath = null;

        try {
            // Verify the uploaded file is really an image. The server may
            // not have fileinfo, so do not rely on the client extension.
            $screenshotFile = $request->file('social_media_screenshot');
            $imageInfo = $screenshotFile ? @getimagesize($screenshotFile->getRealPath()) : false;
            $imageExtensions = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            if (!$imageInfo || !isset($imageExtensions[$imageInfo['mime'] ?? ''])) {
                return back()->withInput()->withErrors([
                    'social_media_screenshot' => 'Screenshot harus berupa gambar JPG, PNG, atau WebP yang valid.',
                ]);
            }

            $screenshotName = Str::uuid() . '.' . $imageExtensions[$imageInfo['mime']];
            $screenshotPath = $screenshotFile->storeAs(
                'social_media_screenshots',
                $screenshotName,
                'local' // private disk; admins use an authorized route
            );

            $order = DB::transaction(function () use (
                $request,
                $event,
                $phase,
                $category,
                $categoryChoices,
                $activeCustomFields,
                $qty,
                $deviceToken,
                $screenshotPath,
                $serviceFeeTotal,
                $ticketPriceTotal,
                $grandTotal
            ) {
                // Serialize slot allocation for this event. Lock rows in a
                // consistent order to avoid deadlocks between requests.
                $lockedEvent = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
                $lockedPhase = SalePhase::whereKey($phase->id)
                    ->where('event_id', $lockedEvent->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedCategories = TicketCategory::whereIn(
                        'id',
                        $categoryChoices->pluck('ticket_category_id')->all()
                    )
                    ->where('event_id', $lockedEvent->id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($lockedCategories->count() !== $categoryChoices->count()) {
                    throw ValidationException::withMessages([
                        'category_choices' => 'Salah satu kategori tiket tidak lagi tersedia.',
                    ]);
                }

                if (in_array($lockedEvent->status, ['finished', 'slot_penuh'], true)
                    || $lockedPhase->status === 'closed') {
                    throw ValidationException::withMessages([
                        'event_id' => 'Pendaftaran untuk event ini sudah ditutup.',
                    ]);
                }

                $existingOrder = Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
                    ->where('device_token', $deviceToken)
                    ->where('event_id', $lockedEvent->id)
                    ->whereNotIn('order_status', ['cancelled', 'failed'])
                    ->first();

                if ($existingOrder) {
                    throw ValidationException::withMessages([
                        'event_id' => 'Kamu sudah pernah order untuk event ini. Order kamu (' . $existingOrder->order_code . ') sedang diproses.',
                    ]);
                }

                // Re-check inside the lock: this order needs one slot,
                // even when it requests multiple tickets.
                $availableSlots = $lockedEvent->resolved_available_slots;
                if ($availableSlots !== null && $availableSlots < 1) {
                    throw ValidationException::withMessages([
                        'qty' => 'Slot untuk event ini sudah penuh.',
                    ]);
                }

                $lockedCategory = $lockedCategories->get($category->id);

                if ($lockedCategory->slot_limit !== null) {
                    $usedCategorySlots = Order::withoutGlobalScopes()
                        ->where('ticket_category_id', $lockedCategory->id)
                        ->whereNotIn('order_status', ['failed', 'cancelled'])
                        ->count();

                    if ($usedCategorySlots + 1 > $lockedCategory->slot_limit) {
                        throw ValidationException::withMessages([
                            'category_choices' => 'Slot untuk kategori utama sudah penuh atau tidak mencukupi.',
                        ]);
                    }
                }

                if ($lockedPhase->slot_limit !== null) {
                    $usedPhaseSlots = Order::withoutGlobalScopes()
                        ->where('sale_phase_id', $lockedPhase->id)
                        ->whereNotIn('order_status', ['failed', 'cancelled'])
                        ->count();

                    if ($usedPhaseSlots + 1 > $lockedPhase->slot_limit) {
                        throw ValidationException::withMessages([
                            'sale_phase_id' => 'Slot untuk sale phase ini sudah penuh atau tidak mencukupi.',
                        ]);
                    }
                }

                $linkToken = (new TelegramLinkTokenService())->generate($lockedEvent);

                $order = Order::create([
                    'order_code'          => 'WRTX-' . date('Y') . '-' . strtoupper(Str::random(10)),
                    'event_id'            => $lockedEvent->id,
                    'sale_phase_id'       => $lockedPhase->id,
                    'ticket_category_id'  => $lockedCategory->id,
                    'qty'                 => $qty,
                    'title'               => $request->title ?? null,
                    'birth_date'          => $request->birth_date ?? null,
                    'gender'              => $request->gender ?? null,
                    'city'                => $request->city ?? null,
                    'payment_method'      => $request->payment_method ?? null,
                    'full_name'           => $request->full_name,
                    'phone_number'        => $request->phone_number,
                    'email'               => $request->email,
                    'identity_number'     => $request->identity_number,
                    'telegram_username'   => $request->telegram_username,
                    'social_media_screenshot' => $screenshotPath,
                    'telegram_link_token' => $linkToken,
                    'service_fee_total'   => $serviceFeeTotal,
                    'ticket_price_total'  => $ticketPriceTotal,
                    'admin_fee'           => 0,
                    'grand_total'         => $grandTotal,
                    'payment_mode'        => $lockedCategory->payment_mode,
                    'payment_status'      => 'unpaid',
                    'order_status'        => 'pending_link',
                    'membership_code'     => $request->membership_code ?? null,
                    'device_token'        => $deviceToken,
                ]);

                foreach ($categoryChoices as $choice) {
                    OrderCategoryChoice::create([
                        'order_id'           => $order->id,
                        'ticket_category_id' => $choice['ticket_category_id'],
                        'priority'           => $choice['priority'],
                    ]);
                }

                if ($lockedEvent->guest_enabled && $lockedEvent->guest_mode === 'multi_guest' && $qty > 1) {
                    OrderGuest::create([
                        'order_id'        => $order->id,
                        'ticket_position' => 1,
                        'guest_type'      => 'main_buyer',
                        'title'           => $request->title ?? null,
                        'full_name'       => $request->full_name,
                        'identity_number' => $request->identity_number,
                    ]);

                    for ($i = 2; $i <= $qty; $i++) {
                        OrderGuest::create([
                            'order_id'        => $order->id,
                            'ticket_position' => $i,
                            'guest_type'      => 'additional_guest',
                            'title'           => ($lockedEvent->same_title_for_guest ? ($request->title ?? null) : null),
                            'full_name'       => null,
                            'identity_number' => $request->input("guest_nik_{$i}"),
                        ]);
                    }
                }

                foreach ($activeCustomFields as $field) {
                    $value = $request->input("custom_fields.{$field->id}");
                    if ($value !== null && $value !== '') {
                        OrderCustomField::create([
                            'order_id'        => $order->id,
                            'custom_field_id' => $field->id,
                            'value'           => $value,
                        ]);
                    }
                }

                return $order;
            });

            Cache::forget('active_events');
            Cache::forget('home_stats');

            try {
                \App\Models\AdminNotification::notifyNewOrder($order->load('event'));
            } catch (\Throwable $e) {
                Log::warning('AdminNotification gagal dibuat: ' . $e->getMessage());
            }

            dispatch(new \App\Jobs\TriggerN8nWebhook([
                'event_type' => 'order_created',
                'order_id'   => $order->id,
            ]));

            $cookie = Cookie::make(
                'device_token',
                $deviceToken,
                60 * 24 * 365 * 2,
                '/',
                null,
                app()->environment('production') || $request->isSecure(),
                true,
                false,
                'Lax'
            );

            return redirect()->route('order.success', $order->order_code)
                ->withCookie($cookie);

        } catch (ValidationException $e) {
            if ($screenshotPath) {
                Storage::disk('local')->delete($screenshotPath);
            }

            throw $e;
        } catch (\Throwable $e) {
            if ($screenshotPath) {
                Storage::disk('local')->delete($screenshotPath);
            }

            // Never log the submitted identity/contact/membership data.
            Log::error('Order store error', [
                'exception' => class_basename($e),
                'event_id'  => $event->id,
            ]);

            return back()->withInput()->withErrors([
                'email' => 'Terjadi kesalahan saat memproses order. Silakan coba lagi. (' . class_basename($e) . ')',
            ]);
        }
    }

    public function success(string $orderCode)
    {
        Order::cancelExpiredUnlinkedOrders();

        $order = Order::withoutGlobalScope(\App\Models\Scopes\HideUnlinkedOrdersScope::class)
            ->where('order_code', $orderCode)
            ->with(['event:id,title', 'salePhase:id,name', 'ticketCategory:id,name'])
            ->firstOrFail();

        $telegramBotUsername = \App\Models\Setting::get('telegram_bot_username', '');
        $telegramLinkUrl     = null;

        if ($telegramBotUsername && $order->telegram_link_token && $order->order_status === 'pending_link') {
            $telegramLinkUrl = "https://t.me/{$telegramBotUsername}?start={$order->telegram_link_token}";
        }

        $whatsappBotNumber = (string) (\App\Models\Setting::get('whatsapp_bot_number') ?: env('WHATSAPP_BOT_NUMBER', ''));
        $waDigits          = preg_replace('/\D+/', '', $whatsappBotNumber) ?? '';
        if (str_starts_with($waDigits, '0')) {
            $waDigits = '62' . substr($waDigits, 1);
        }

        $whatsappLinkUrl = null;
        if ($waDigits !== '' && $order->telegram_link_token && $order->order_status === 'pending_link') {
            $whatsappLinkUrl = "https://wa.me/{$waDigits}?text=" . rawurlencode($order->telegram_link_token);
        }

        return Inertia::render('Public/OrderSuccess', [
            // Only fields rendered by OrderSuccess.jsx. Do not serialize
            // identity/contact/token/screenshot data to this public page.
            'order' => [
                'order_code'   => $order->order_code,
                'order_status' => $order->order_status,
                'qty'          => $order->qty,
                'grand_total'  => $order->grand_total,
                'event'        => ['title' => $order->event->title ?? '-'],
                'sale_phase'   => ['name' => $order->salePhase->name ?? '-'],
                'ticket_category' => ['name' => $order->ticketCategory->name ?? '-'],
            ],
            'telegramLinkUrl'   => $telegramLinkUrl,
            'whatsappLinkUrl'   => $whatsappLinkUrl,
            'telegramGroupLink' => \App\Models\Setting::get('telegram_group_link', '#'),
        ]);
    }
}