@extends('layouts.admin')
@section('title', 'Realtime Monitor')
@section('page-title', 'Realtime Monitor')

@section('content')
<div class="flex items-center gap-3 mb-5 reveal-drop">
    <div class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></div>
    <span class="text-sm font-medium text-gray-700">Live Monitor</span>
    <span class="text-xs text-gray-400 ml-auto">Data lengkap — admin only</span>
</div>

{{-- Filter --}}
<form method="GET" class="flex gap-3 mb-5 reveal-drop" data-delay="100">
    <select name="event_id"
        class="text-sm border border-gray-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <option value="">Semua Event</option>
        @foreach($events as $event)
        <option value="{{ $event->id }}" {{ request('event_id') == $event->id ? 'selected' : '' }}>
            {{ $event->title }}
        </option>
        @endforeach
    </select>
    <select name="status"
        class="text-sm border border-gray-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <option value="">Semua Status</option>
        <option value="success" {{ request('status') === 'success' ? 'selected' : '' }}>Success</option>
        <option value="needs_review" {{ request('status') === 'needs_review' ? 'selected' : '' }}>Perlu Review Kategori</option>
        <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Failed</option>
    </select>
    <button type="submit"
        class="bg-indigo-600 text-white text-sm px-4 py-2 rounded-xl hover:bg-indigo-700">
        Filter
    </button>
    <a href="{{ route('admin.monitor.index') }}"
        class="text-sm text-gray-500 px-4 py-2 border border-gray-200 rounded-xl hover:bg-gray-50">
        Reset
    </a>
</form>

{{-- Live Feed --}}
<div class="bg-white border border-gray-100 rounded-xl overflow-hidden mb-5">
    <div class="px-4 py-3 bg-gray-50 border-b border-gray-100 flex items-center gap-2">
        <span class="text-xs font-medium text-gray-700">Live Feed</span>
        <span class="text-xs text-gray-400">(update otomatis)</span>
    </div>
    <div id="liveFeed" class="divide-y divide-gray-50 max-h-48 overflow-y-auto">
        <div class="px-4 py-3 text-xs text-gray-400 text-center">
            Menunggu data realtime...
        </div>
    </div>
</div>

{{-- History Table --}}
<div class="bg-white border border-gray-100 rounded-xl overflow-x-auto">
    <div class="px-4 py-3 bg-gray-50 border-b border-gray-100 min-w-[700px]">
        <span class="text-xs font-medium text-gray-700">History Log</span>
    </div>
    <table class="w-full min-w-[700px]">
        <thead>
            <tr class="border-b border-gray-50">
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Order</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Email</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Event</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Phase</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Kategori</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Qty</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Status</th>
                <th class="text-left text-xs font-medium text-gray-400 px-4 py-3">Waktu</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50" id="monitorTable">
            @forelse($logs as $log)
            <tr class="hover:bg-gray-50 transition-colors">
                <td class="px-4 py-3 text-xs font-mono text-gray-700">
                    {{ $log->order->order_code ?? '-' }}
                </td>
                <td class="px-4 py-3 text-xs text-gray-600">{{ $log->email }}</td>
                <td class="px-4 py-3 text-xs text-gray-600 max-w-[140px] truncate">
                    {{ $log->event->title ?? '-' }}
                </td>
                <td class="px-4 py-3 text-xs text-gray-600">{{ $log->salePhase->name ?? '-' }}</td>
                <td class="px-4 py-3 text-xs text-gray-600">
                    {{ $log->status === 'needs_review' ? 'Belum terkonfirmasi' : ($log->ticketCategory->name ?? '-') }}
                </td>
                <td class="px-4 py-3 text-xs text-gray-600">x{{ $log->qty }}</td>
                <td class="px-4 py-3">
                    <span class="text-xs px-2 py-0.5 rounded font-medium {{ $log->status === 'needs_review' ? 'bg-amber-100 text-amber-800' : 'bg-green-50 text-green-700' }}">
                        {{ $log->status === 'needs_review' ? 'NEEDS REVIEW' : strtoupper($log->status) }}
                    </span>
                </td>
                <td class="px-4 py-3 text-xs text-gray-400">
                    {{ $log->created_at->format('d M H:i:s') }}
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="text-center py-12 text-sm text-gray-400">
                    Belum ada log sukses.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    @if($logs->hasPages())
    <div class="px-4 py-3 border-t border-gray-100">{{ $logs->links() }}</div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.Echo?.private('success-monitor-admin')
        .listen('.success.log.created', (data) => {
            const feed = document.getElementById('liveFeed');
            const table = document.getElementById('monitorTable');
            const d = data.adminData;
            if (!feed || !table || !d) return;

            const placeholder = feed.querySelector('.text-center');
            if (placeholder) placeholder.remove();

            const makeSpan = (className, text) => {
                const el = document.createElement('span');
                el.className = className;
                el.textContent = text ?? '-';
                return el;
            };

            const feedRow = document.createElement('div');
            feedRow.className = 'flex items-center gap-3 px-4 py-2.5 bg-green-50 border-l-2 border-green-500 animate-pulse';
            feedRow.append(
                makeSpan('text-xs bg-green-500 text-white px-2 py-0.5 rounded font-semibold', 'SUCCESS'),
                makeSpan('text-xs font-medium text-gray-900', d.order_code),
                makeSpan('text-xs text-gray-600', d.email),
                makeSpan('text-xs text-gray-400 ml-auto', `${d.event} | ${d.phase} | ${d.category} x${d.qty}`)
            );
            feed.prepend(feedRow);
            setTimeout(() => feedRow.classList.remove('animate-pulse', 'bg-green-50', 'border-green-500'), 3000);

            const tableRow = document.createElement('tr');
            tableRow.className = 'hover:bg-gray-50 bg-green-50 transition-colors';
            const cells = [
                ['px-4 py-3 text-xs font-mono text-gray-700', d.order_code],
                ['px-4 py-3 text-xs text-gray-600', d.email],
                ['px-4 py-3 text-xs text-gray-600', d.event],
                ['px-4 py-3 text-xs text-gray-600', d.phase],
                ['px-4 py-3 text-xs text-gray-600', d.category],
                ['px-4 py-3 text-xs text-gray-600', `x${d.qty}`],
                ['px-4 py-3 text-xs text-gray-400', 'just now'],
            ];
            cells.forEach(([className, text], index) => {
                const td = document.createElement('td');
                td.className = className;
                if (index === 5) {
                    const badge = makeSpan('text-xs bg-green-50 text-green-700 px-2 py-0.5 rounded font-medium', 'SUCCESS');
                    const qtyCell = document.createElement('td');
                    qtyCell.className = className;
                    qtyCell.textContent = text;
                    tableRow.append(qtyCell);
                    td.className = 'px-4 py-3';
                    td.append(badge);
                } else {
                    td.textContent = text ?? '-';
                }
                tableRow.append(td);
            });
            table.prepend(tableRow);
            setTimeout(() => tableRow.classList.remove('bg-green-50'), 3000);
        });
});
</script>
@endsection
