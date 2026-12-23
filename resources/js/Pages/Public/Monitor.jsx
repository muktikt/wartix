import { useEffect, useState } from 'react';
import PublicLayout from '../../Layouts/PublicLayout';

export default function Monitor({ logs: initialLogs = [] }) {
    const [logs, setLogs] = useState(initialLogs);

    useEffect(() => {
        let channel = null;
        import('../../echo').then(() => {
            if (window.Echo) {
                channel = window.Echo.channel('success-monitor-public')
                    .listen('.success.log.created', (data) => {
                        const newLog = {
                            email: data.publicData?.email ?? 'us***@example.com',
                            event: data.publicData?.event ?? '-',
                            phase: data.publicData?.phase ?? '-',
                            category: data.publicData?.category ?? '-',
                            qty: data.publicData?.qty ?? 1,
                            time: new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
                        };
                        setLogs((prev) => [newLog, ...prev]);
                    });
            }
        });

        return () => {
            if (channel) {
                channel.stopListening('.success.log.created');
            }
        };
    }, []);

    return (
        <PublicLayout title="Monitor Order Berhasil">
            <div className="max-w-5xl mx-auto px-4 py-10">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="w-2.5 h-2.5 bg-emerald-500 rounded-full live-indicator" aria-hidden="true"></span>
                            <h1 className="text-xl font-bold text-gray-900">Monitor order berhasil</h1>
                        </div>
                        <p className="text-xs text-gray-500 mt-1">Order yang berhasil masuk ke daftar ini secara langsung</p>
                    </div>
                    <span className="text-xs text-gray-500 self-start sm:self-auto">Email ditampilkan tersensor</span>
                </div>

                <div className="bg-white border border-gray-200 rounded-xl overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs text-gray-600">
                            <thead className="bg-gray-50 border-b border-gray-200 text-gray-500 font-semibold uppercase tracking-wide">
                                <tr>
                                    <th className="px-5 py-3.5">Status</th>
                                    <th className="px-5 py-3.5">Email</th>
                                    <th className="px-5 py-3.5">Event</th>
                                    <th className="px-5 py-3.5">Fase</th>
                                    <th className="px-5 py-3.5">Kategori</th>
                                    <th className="px-5 py-3.5">Jumlah</th>
                                    <th className="px-5 py-3.5 text-right">Waktu</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 bg-white">
                                {logs.length ? (
                                    logs.map((log, index) => (
                                        <tr key={index}>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <span className="font-medium text-emerald-700">Berhasil</span>
                                            </td>
                                            <td className="px-5 py-3.5 font-medium text-gray-900 whitespace-nowrap font-mono">
                                                {log.email}
                                            </td>
                                            <td className="px-5 py-3.5 font-medium text-gray-800 whitespace-nowrap">
                                                {log.event}
                                            </td>
                                            <td className="px-5 py-3.5 text-gray-600 whitespace-nowrap">
                                                {log.phase}
                                            </td>
                                            <td className="px-5 py-3.5 text-gray-600 whitespace-nowrap">
                                                {log.category}
                                            </td>
                                            <td className="px-5 py-3.5 text-gray-600 whitespace-nowrap">
                                                {log.qty} tiket
                                            </td>
                                            <td className="px-5 py-3.5 text-right text-gray-400 whitespace-nowrap">
                                                {log.time}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan="7" className="text-center py-12 text-gray-500">
                                            Belum ada order berhasil. Monitor terisi saat event berlangsung.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
