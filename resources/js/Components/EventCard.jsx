import { Link } from '@inertiajs/react';
import { formatDate, formatRp } from '../utils/format';

const STATUS_LABEL = {
    ongoing: 'Sedang proses',
    slot_penuh: 'Slot penuh',
    finished: 'Selesai',
    upcoming: 'Order dibuka',
};

export default function EventCard({ event }) {
    const statusLabel = STATUS_LABEL[event.status] ?? STATUS_LABEL.upcoming;
    const phases = event.sale_phases ?? [];
    const categories = event.ticket_categories ?? [];
    const minFee = categories.length ? Math.min(...categories.map((c) => c.fee_per_ticket)) : null;
    const slotText = event.total_slots !== null && event.total_slots !== undefined
        ? `${event.available_slots ?? 0} dari ${event.total_slots} slot tersisa`
        : 'Slot tersedia';

    return (
        <article className="bg-white border border-gray-200 rounded-xl overflow-hidden flex flex-col">
            {event.banner_image ? (
                <img
                    src={`/storage/${event.banner_image}`}
                    alt={event.title}
                    loading="lazy"
                    decoding="async"
                    className="w-full aspect-[16/9] object-cover"
                />
            ) : (
                <div className="w-full aspect-[16/9] bg-gray-100 flex items-center justify-center p-6 text-center">
                    <span className="text-gray-500 text-sm font-medium">{event.title}</span>
                </div>
            )}

            <div className="p-5 flex flex-col gap-3 flex-1">
                <div className="flex items-start justify-between gap-3">
                    <p className="text-xs font-semibold text-indigo-700">{statusLabel}</p>
                    {minFee !== null && (
                        <p className="text-xs text-gray-600 shrink-0">Fee mulai {formatRp(minFee)}</p>
                    )}
                </div>

                <div>
                    <h3 className="font-bold text-gray-900 text-base leading-snug">{event.title}</h3>
                    {event.artist_name && (
                        <p className="text-sm text-gray-600 mt-0.5">{event.artist_name}</p>
                    )}
                </div>

                <p className="text-sm text-gray-600">
                    {event.venue}, {event.city} &middot; {formatDate(event.event_date)}
                </p>

                <p className="text-sm text-gray-600">
                    {phases.length > 0 && <>{phases.slice(0, 2).map((phase) => phase.name).join(', ')}{phases.length > 2 ? `, +${phases.length - 2} fase lain` : ''} &middot; </>}
                    {event.status !== 'finished' ? slotText : 'Event selesai'}
                </p>

                <Link
                    href={route('events.show', event.slug)}
                    className="mt-auto w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-2.5 rounded-lg text-center text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                >
                    Lihat detail dan order
                </Link>
            </div>
        </article>
    );
}
