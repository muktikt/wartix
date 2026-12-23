import { Link } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { formatRp } from '../../utils/format';

export default function OrderSuccess({ order, telegramLinkUrl, whatsappLinkUrl, telegramGroupLink }) {
    const categoryName = order?.ticket_category?.name
        ?? order?.category_choices?.[0]?.ticket_category?.name
        ?? '-';

    const isCancelled = order?.order_status === 'cancelled';
    const homeUrl = typeof route === 'function' ? route('home') : '/';

    return (
        <PublicLayout title="Order Terkirim" hideNav hideFooter hideFloating>
            <div className="min-h-screen flex items-center justify-center px-4 py-8 sm:py-12">
                <div className="max-w-md w-full">
                    <div className="bg-white border border-gray-200 rounded-xl p-6 sm:p-7 text-center">
                        {isCancelled ? (
                            <div className="w-14 h-14 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto mb-4 border border-red-100">
                                <svg className="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </div>
                        ) : (
                            <div className="w-14 h-14 bg-green-50 text-green-500 rounded-full flex items-center justify-center mx-auto mb-4 border border-green-100">
                                <svg className="w-7 h-7 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M5 13l4 4L19 7" />
                                </svg>
                            </div>
                        )}

                        <h1 className="text-lg sm:text-xl font-bold text-gray-900 mb-1">
                            {isCancelled ? 'Order dibatalkan' : 'Order berhasil dikirim'}
                        </h1>
                        <p className="text-xs sm:text-sm text-gray-500 mb-5 leading-relaxed">
                            {isCancelled 
                                ? 'Waktu konfirmasi order telah berakhir (10 menit) sehingga order dibatalkan otomatis.'
                                : 'Tim Warindong akan segera memproses order kamu.'
                            }
                        </p>

                        <div className="border border-gray-200 rounded-lg p-4 text-left mb-5 space-y-2.5">
                            <div className="flex justify-between items-center text-sm gap-3">
                                <span className="text-gray-500 text-xs sm:text-sm shrink-0">Kode order</span>
                                <span className="font-semibold text-gray-900 font-mono text-xs sm:text-sm bg-white px-2 py-0.5 rounded border border-gray-200">
                                    {order?.order_code || '-'}
                                </span>
                            </div>

                            <div className="flex justify-between items-start text-sm gap-3">
                                <span className="text-gray-500 text-xs sm:text-sm shrink-0 min-w-[70px]">Event</span>
                                <span className="font-medium text-gray-800 text-right text-xs sm:text-sm break-words flex-1 leading-snug">
                                    {order?.event?.title || '-'}
                                </span>
                            </div>

                            <div className="flex justify-between items-start text-sm gap-3">
                                <span className="text-gray-500 text-xs sm:text-sm shrink-0 min-w-[70px]">Fase penjualan</span>
                                <span className="font-medium text-gray-800 text-right text-xs sm:text-sm break-words flex-1 leading-snug">
                                    {order?.sale_phase?.name ?? '-'}
                                </span>
                            </div>

                            <div className="flex justify-between items-start text-sm gap-3">
                                <span className="text-gray-500 text-xs sm:text-sm shrink-0 min-w-[70px]">Kategori</span>
                                <span className="font-medium text-gray-800 text-right text-xs sm:text-sm break-words flex-1">
                                    {categoryName} x{order?.qty || 1}
                                </span>
                            </div>

                            <div className="flex justify-between items-center text-sm border-t border-gray-200 pt-2.5 mt-2.5">
                                <span className="text-gray-600 font-medium text-xs sm:text-sm">Fee jasa</span>
                                <span className="font-bold text-indigo-600 text-sm sm:text-base">
                                    {formatRp(order?.grand_total || 0)}
                                </span>
                            </div>
                        </div>

                        {!isCancelled && (whatsappLinkUrl || telegramLinkUrl) ? (
                            <div className="border border-gray-200 rounded-lg p-4 mb-5 space-y-2.5">
                                <p className="text-sm text-gray-700 mb-1 text-center font-medium">
                                    Pilih salah satu untuk konfirmasi dan menerima notifikasi order kamu:
                                </p>
                                {whatsappLinkUrl && (
                                    <a
                                        href={whatsappLinkUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="block w-full text-center bg-[#25D366] hover:bg-[#1ebe5d] text-white text-sm font-semibold py-2.5 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                                    >
                                        Konfirmasi via WhatsApp
                                    </a>
                                )}
                                {telegramLinkUrl && (
                                    <a
                                        href={telegramLinkUrl}
                                        className="block w-full text-center bg-[#229ED9] hover:bg-[#1e8dcc] text-white text-sm font-semibold py-2.5 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                                    >
                                        Konfirmasi via Telegram
                                    </a>
                                )}
                                <p className="text-xs text-gray-500 pt-1 text-center">
                                    Klik salah satu tombol di atas lalu kirim pesan yang sudah terisi untuk aktivasi order.
                                </p>
                            </div>
                        ) : (
                            <div className="border border-gray-200 rounded-lg p-3.5 mb-5">
                                <p className="text-sm text-gray-600 text-center leading-relaxed">
                                    Pantau status order kamu lewat WhatsApp atau Telegram. QRIS fee jasa dikirim setelah tiket berhasil.
                                </p>
                            </div>
                        )}

                        <div className="flex gap-2.5">
                            <Link
                                href={homeUrl}
                                className="flex-1 text-center text-sm border border-gray-300 text-gray-700 py-2.5 rounded-lg hover:bg-gray-50 font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"
                            >
                                Kembali ke beranda
                            </Link>
                            {telegramGroupLink && (
                                <a
                                    href={telegramGroupLink}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex-1 text-center text-sm bg-indigo-600 hover:bg-indigo-700 text-white py-2.5 rounded-lg font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                                >
                                    Gabung Telegram
                                </a>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
