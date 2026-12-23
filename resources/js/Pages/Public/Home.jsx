import { useState } from 'react';
import { Link } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import EventCard from '../../Components/EventCard';

const TELEGRAM_LINK = 'https://t.me/wartixdotcom';

const ORDER_STEPS = [
    { title: 'Pilih event dan kategori', desc: 'Buka event yang sedang dibuka, lalu pilih kategori utama. Kamu juga bisa menambahkan kategori cadangan kalau kategori utama habis.' },
    { title: 'Isi form order', desc: 'Lengkapi data yang dibutuhkan dan jumlah tiket. Satu slot dihitung per order, bukan per tiket.' },
    { title: 'Hubungkan Telegram atau WhatsApp', desc: 'Setelah order terkirim, klik tombol konfirmasi dan kirim pesan yang sudah terisi supaya order kamu aktif.' },
    { title: 'Bayar fee setelah berhasil', desc: 'Kalau tiket berhasil didapatkan, QRIS fee jasa dikirim ke Telegram atau WhatsApp kamu. Fee dihitung dari kategori yang berhasil.' },
];

const FAQS = [
    { q: 'Apa itu warindong.id?', a: 'warindong.id adalah jasa order tiket konser, festival, dan fanmeeting yang ramai peminat. Kamu order lewat website ini, lalu konfirmasi dan menerima notifikasi lewat Telegram atau WhatsApp.' },
    { q: 'Apakah ada jaminan berhasil?', a: 'Tidak ada jaminan mutlak karena hasil bergantung pada ketersediaan tiket di platform resmi. Angka tingkat keberhasilan di halaman ini dihitung dari order yang benar-benar berhasil.' },
    { q: 'Kapan saya membayar fee jasa?', a: 'Setelah tiket berhasil didapatkan. QRIS fee jasa dikirim ke Telegram atau WhatsApp yang kamu hubungkan, dan fee dihitung dari kategori tiket yang berhasil.' },
    { q: 'Data saya dipakai untuk apa?', a: 'Data order dipakai untuk proses reservasi tiket dan tidak ditampilkan utuh secara publik. Di monitor, email ditampilkan tersensor.' },
    { q: 'Bagaimana cara memantau status order?', a: 'Notifikasi dikirim ke Telegram atau WhatsApp yang kamu hubungkan. Kamu juga bisa melihat order yang berhasil di monitor halaman ini.' },
];

function ChevronIcon({ open }) {
    return (
        <svg className={`w-4 h-4 text-gray-500 shrink-0 ${open ? 'rotate-180' : ''}`} fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 9l-7 7-7-7" />
        </svg>
    );
}

export default function Home({ stats, activeEvents, recentSuccess }) {
    const [openFaq, setOpenFaq] = useState(null);
    const previewSuccess = recentSuccess.slice(0, 4);

    const statsSummary = [
        { value: `${stats.success_rate}%`, label: 'tingkat keberhasilan' },
        { value: Number(stats.total_accounts).toLocaleString('id-ID'), label: 'akun pernah order' },
        { value: Number(stats.success_accounts).toLocaleString('id-ID'), label: 'akun berhasil' },
        { value: Number(stats.active_events).toLocaleString('id-ID'), label: 'event sedang dibuka' },
    ];

    return (
        <PublicLayout title="Jasa War Tiket">
            <section className="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
                <div className="max-w-7xl mx-auto grid gap-10 lg:grid-cols-[1fr_380px] items-start">
                    <div>
                        <h1 className="text-3xl sm:text-4xl font-extrabold text-gray-900 leading-tight max-w-2xl">
                            Order jasa war tiket, bayar fee setelah berhasil
                        </h1>
                        <p className="text-gray-600 text-base leading-relaxed mt-4 max-w-xl">
                            Pilih event dan kategori tiketnya, hubungkan Telegram atau WhatsApp untuk konfirmasi, lalu tunggu hasilnya. Kalau tiket berhasil didapatkan, QRIS fee jasa dikirim ke kamu.
                        </p>
                        <div className="flex flex-col sm:flex-row gap-3 mt-7">
                            <a href="#active-events" className="inline-flex justify-center bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm px-6 py-3 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">
                                Lihat event yang dibuka
                            </a>
                            <a href={TELEGRAM_LINK} target="_blank" rel="noopener noreferrer" className="inline-flex justify-center bg-white hover:bg-gray-50 text-gray-900 border border-gray-300 font-semibold text-sm px-6 py-3 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">
                                Gabung kanal Telegram
                            </a>
                        </div>
                        <dl className="grid grid-cols-2 sm:grid-cols-4 gap-x-6 gap-y-4 mt-10 pt-6 border-t border-gray-200 max-w-2xl">
                            {statsSummary.map((stat) => (
                                <div key={stat.label}>
                                    <dt className="text-sm text-gray-500 order-2">{stat.label}</dt>
                                    <dd className="text-2xl font-bold text-gray-900">{stat.value}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>

                    <div className="border border-gray-200 rounded-xl p-5">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-sm font-bold text-gray-900">Order berhasil terakhir</h2>
                            <span className="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700">
                                <span className="w-2 h-2 bg-emerald-500 rounded-full live-indicator" aria-hidden="true"></span>
                                Langsung
                            </span>
                        </div>
                        {previewSuccess.length ? (
                            <ul className="divide-y divide-gray-100 mt-3">
                                {previewSuccess.map((log) => (
                                    <li key={log.id} className="py-3">
                                        <p className="text-sm font-medium text-gray-900">{log.event?.title ?? '-'}</p>
                                        <p className="text-xs text-gray-500 mt-0.5">
                                            {log.email} &middot; {log.sale_phase?.name ?? '-'} &middot; {log.ticket_category?.name ?? '-'} &middot; {log.qty} tiket
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-sm text-gray-500 mt-3">Belum ada order berhasil yang ditampilkan.</p>
                        )}
                        <a href="#monitor" className="inline-block mt-3 text-sm font-medium text-indigo-700 hover:underline">
                            Lihat monitor lengkap
                        </a>
                    </div>
                </div>
            </section>

            <section className="py-12 px-4 sm:px-6 lg:px-8 bg-white" id="active-events">
                <div className="max-w-7xl mx-auto">
                    <div className="flex items-end justify-between gap-4 mb-6">
                        <div>
                            <h2 className="text-2xl font-bold text-gray-900">Event yang sedang dibuka</h2>
                            <p className="text-sm text-gray-500 mt-1">Pilih event untuk melihat fase penjualan, kategori, dan fee jasa.</p>
                        </div>
                        <Link href={route('events.index')} className="text-sm text-indigo-700 hover:underline font-medium shrink-0">
                            Semua event
                        </Link>
                    </div>

                    {activeEvents.length === 0 ? (
                        <div className="border border-gray-200 rounded-xl p-8 text-center">
                            <h3 className="text-gray-900 font-bold text-base">Belum ada event yang dibuka</h3>
                            <p className="text-gray-500 text-sm mt-1">Event baru akan muncul di sini. Pantau kanal Telegram untuk pengumuman pembukaan order.</p>
                        </div>
                    ) : (
                        <div className="grid md:grid-cols-2 lg:grid-cols-3 gap-5">
                            {activeEvents.map((event) => (
                                <EventCard key={event.id} event={event} />
                            ))}
                        </div>
                    )}
                </div>
            </section>

            <section className="bg-gray-50 border-y border-gray-200 py-12 px-4 sm:px-6 lg:px-8 scroll-mt-20" id="monitor">
                <div className="max-w-7xl mx-auto">
                    <div className="flex flex-wrap items-center gap-3 mb-5">
                        <span className="w-2.5 h-2.5 bg-emerald-500 rounded-full live-indicator" aria-hidden="true"></span>
                        <h2 className="text-lg font-bold text-gray-900">Monitor order berhasil</h2>
                        <span className="text-xs text-gray-500 ml-auto">Email ditampilkan tersensor</span>
                    </div>

                    <div className="bg-white border border-gray-200 rounded-xl overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm text-gray-600">
                                <thead className="bg-gray-50 border-b border-gray-200 text-gray-500 text-xs uppercase tracking-wide">
                                    <tr>
                                        <th className="px-5 py-3 font-semibold">Status</th>
                                        <th className="px-5 py-3 font-semibold">Email</th>
                                        <th className="px-5 py-3 font-semibold">Event</th>
                                        <th className="px-5 py-3 font-semibold">Fase</th>
                                        <th className="px-5 py-3 font-semibold">Kategori</th>
                                        <th className="px-5 py-3 font-semibold">Jumlah</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {recentSuccess.length ? (
                                        recentSuccess.slice(0, 5).map((log) => (
                                            <tr key={log.id}>
                                                <td className="px-5 py-3 whitespace-nowrap font-medium text-emerald-700">Berhasil</td>
                                                <td className="px-5 py-3 whitespace-nowrap font-mono text-xs">{log.email}</td>
                                                <td className="px-5 py-3 whitespace-nowrap font-medium text-gray-800">{log.event?.title ?? '-'}</td>
                                                <td className="px-5 py-3 whitespace-nowrap">{log.sale_phase?.name ?? '-'}</td>
                                                <td className="px-5 py-3 whitespace-nowrap">{log.ticket_category?.name ?? '-'}</td>
                                                <td className="px-5 py-3 whitespace-nowrap">{log.qty} tiket</td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan="6" className="text-center py-10 text-gray-500">
                                                Belum ada order berhasil. Monitor terisi saat event berlangsung.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <p className="mt-5">
                        <Link href={route('monitor')} className="text-sm text-indigo-700 hover:underline font-medium">
                            Buka halaman monitor
                        </Link>
                    </p>
                </div>
            </section>

            <section className="py-12 px-4 sm:px-6 lg:px-8 bg-white" id="cara-order">
                <div className="max-w-3xl mx-auto">
                    <h2 className="text-2xl font-bold text-gray-900">Cara order</h2>
                    <ol className="mt-6 divide-y divide-gray-200 border-y border-gray-200">
                        {ORDER_STEPS.map((step, i) => (
                            <li key={step.title} className="flex gap-4 py-5">
                                <span className="text-sm font-bold text-indigo-700 shrink-0 w-6">{i + 1}.</span>
                                <div>
                                    <h3 className="font-semibold text-gray-900 text-sm">{step.title}</h3>
                                    <p className="text-sm text-gray-600 leading-relaxed mt-1">{step.desc}</p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            <section className="py-12 px-4 sm:px-6 lg:px-8 bg-white border-t border-gray-200" id="faq">
                <div className="max-w-3xl mx-auto">
                    <h2 className="text-2xl font-bold text-gray-900">Pertanyaan yang sering ditanyakan</h2>
                    <div className="mt-6 divide-y divide-gray-200 border-y border-gray-200">
                        {FAQS.map((faq, i) => (
                            <div key={faq.q}>
                                <button
                                    type="button"
                                    className="w-full flex items-center justify-between gap-4 py-4 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 rounded"
                                    onClick={() => setOpenFaq(openFaq === i ? null : i)}
                                    aria-expanded={openFaq === i}
                                >
                                    <span className="font-medium text-gray-900 text-sm">{faq.q}</span>
                                    <ChevronIcon open={openFaq === i} />
                                </button>
                                {openFaq === i && (
                                    <p className="pb-5 text-sm text-gray-600 leading-relaxed">{faq.a}</p>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
