import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { motion, AnimatePresence, useReducedMotion } from 'framer-motion';

const TELEGRAM_LINK = 'https://t.me/wartixdotcom';
const WHATSAPP_LINK = 'https://chat.whatsapp.com/CBgJ9tYH2F08OlteajZcBJ?s=cl&p=i&ilr=4';
const X_LINK = 'https://x.com/warindongcom';
const TIKTOK_LINK = 'https://www.tiktok.com/@warindong.com';
const INSTAGRAM_LINK = 'https://www.instagram.com/warindongcom';
const THREADS_LINK = 'https://www.threads.com/@warindong.id';

function TelegramIcon({ className }) {
    return (
        <svg className={className} viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M9.04 15.38 8.9 19.33c.42 0 .6-.18.83-.4l1.98-1.9 4.1 3c.75.42 1.29.2 1.48-.7l2.68-12.63c.24-1.12-.4-1.56-1.14-1.28L3.8 9.56c-1.1.43-1.08 1.05-.2 1.33l4.05 1.26 9.4-5.92c.44-.29.84-.13.51.17z" />
        </svg>
    );
}

function HamburgerIcon({ open }) {
    return (
        <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            {open ? (
                <path d="M6 18L18 6M6 6l12 12" />
            ) : (
                <>
                    <path d="M4 6h16" />
                    <path d="M4 12h16" />
                    <path d="M4 18h16" />
                </>
            )}
        </svg>
    );
}

const NAV_LINKS = [
    { label: 'Beranda', href: () => route('home') },
    { label: 'Event', href: () => `${route('home')}#active-events` },
    { label: 'Monitor', href: () => `${route('home')}#monitor` },
    { label: 'Cara Order', href: () => `${route('home')}#cara-order` },
    { label: 'FAQ', href: () => `${route('home')}#faq` },
];

const SOCIAL_LINKS = [
    { label: 'Telegram', href: TELEGRAM_LINK },
    { label: 'Grup WhatsApp', href: WHATSAPP_LINK },
    { label: 'Instagram', href: INSTAGRAM_LINK },
    { label: 'Threads', href: THREADS_LINK },
    { label: 'TikTok', href: TIKTOK_LINK },
    { label: 'X', href: X_LINK },
];

export default function PublicLayout({ children, title, description, hideNav = false, hideFooter = false, hideFloating = false }) {
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const prefersReducedMotion = useReducedMotion();

    return (
        <>
            <Head>
                <title>{title ? `${title} - warindong.id` : 'warindong.id - Jasa War Tiket'}</title>
                <meta
                    name="description"
                    content={description || 'warindong.id membantu order tiket konser, festival, dan fanmeeting yang ramai peminat. Konfirmasi dan notifikasi lewat Telegram atau WhatsApp, fee dibayar setelah tiket berhasil.'}
                />
                <meta property="og:url" content={typeof window !== 'undefined' ? window.location.href : ''} />
            </Head>

            {!hideNav && (
                <nav className="sticky top-0 z-50 bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 w-full">
                    <div className="max-w-7xl mx-auto flex items-center justify-between py-3">
                        <Link href={route('home')} className="flex items-center gap-2 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">
                            <img src="/images/logo-w.png" alt="" width="36" height="36" className="h-8 sm:h-9 w-auto max-w-[36px] object-contain" />
                            <span className="text-sm font-bold text-gray-900">warindong.id</span>
                        </Link>

                        <div className="hidden md:flex items-center gap-7">
                            {NAV_LINKS.map((link) => (
                                <a key={link.label} href={link.href()} className="text-sm font-medium text-gray-600 hover:text-indigo-700 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">
                                    {link.label}
                                </a>
                            ))}
                        </div>

                        <div className="flex items-center gap-2">
                            <a
                                href={TELEGRAM_LINK}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="hidden sm:inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold px-4 py-2 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                            >
                                <TelegramIcon className="w-4 h-4" />
                                Gabung Telegram
                            </a>
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
                                className="md:hidden p-2 rounded-lg text-gray-700 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"
                                aria-label={mobileMenuOpen ? 'Tutup menu' : 'Buka menu'}
                                aria-expanded={mobileMenuOpen}
                            >
                                <HamburgerIcon open={mobileMenuOpen} />
                            </button>
                        </div>
                    </div>

                    <AnimatePresence>
                        {mobileMenuOpen && (
                            <motion.div
                                initial={{ height: 0, opacity: 0 }}
                                animate={{ height: 'auto', opacity: 1 }}
                                exit={{ height: 0, opacity: 0 }}
                                transition={{ duration: prefersReducedMotion ? 0 : 0.2 }}
                                className="md:hidden overflow-hidden"
                            >
                                <div className="pb-4 pt-1 border-t border-gray-100">
                                    {NAV_LINKS.map((link) => (
                                        <a
                                            key={link.label}
                                            href={link.href()}
                                            onClick={() => setMobileMenuOpen(false)}
                                            className="block px-2 py-2.5 text-sm font-medium text-gray-700 hover:text-indigo-700 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"
                                        >
                                            {link.label}
                                        </a>
                                    ))}
                                    <a
                                        href={TELEGRAM_LINK}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="mt-2 flex items-center justify-center gap-2 w-full bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2.5 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                                    >
                                        <TelegramIcon className="w-4 h-4" />
                                        Gabung Telegram
                                    </a>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </nav>
            )}

            <motion.main
                key={typeof window !== 'undefined' ? window.location.pathname : 'page'}
                initial={{ opacity: 0 }}
                animate={{ opacity: 1 }}
                transition={{ duration: prefersReducedMotion ? 0 : 0.2 }}
            >
                {children}
            </motion.main>

            {!hideFooter && (
                <footer className="border-t border-gray-200 bg-white px-4 sm:px-6 lg:px-8 py-10">
                    <div className="max-w-7xl mx-auto flex flex-col gap-6 md:flex-row md:items-start md:justify-between">
                        <div className="max-w-sm">
                            <p className="text-sm font-bold text-gray-900">warindong.id</p>
                            <p className="text-sm text-gray-600 mt-2 leading-relaxed">
                                Jasa order tiket konser, festival, dan fanmeeting. Konfirmasi lewat Telegram atau WhatsApp, fee dibayar setelah tiket berhasil.
                            </p>
                        </div>
                        <nav aria-label="Navigasi footer" className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                            <Link href={route('events.index')} className="text-gray-600 hover:text-indigo-700">Event</Link>
                            <a href={`${route('home')}#monitor`} className="text-gray-600 hover:text-indigo-700">Monitor</a>
                            <a href={`${route('home')}#cara-order`} className="text-gray-600 hover:text-indigo-700">Cara Order</a>
                            <a href={`${route('home')}#faq`} className="text-gray-600 hover:text-indigo-700">FAQ</a>
                        </nav>
                        <nav aria-label="Media sosial" className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                            {SOCIAL_LINKS.map((link) => (
                                <a key={link.label} href={link.href} target="_blank" rel="noopener noreferrer" className="text-gray-600 hover:text-indigo-700">
                                    {link.label}
                                </a>
                            ))}
                        </nav>
                    </div>
                    <p className="max-w-7xl mx-auto text-xs text-gray-500 mt-8">&copy; {new Date().getFullYear()} warindong.id</p>
                </footer>
            )}

            {!hideFloating && (
                <a
                    href={TELEGRAM_LINK}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Buka kanal Telegram warindong.id"
                    title="Kanal Telegram"
                    className="fixed bottom-6 right-6 w-12 h-12 bg-indigo-600 hover:bg-indigo-700 text-white rounded-full flex items-center justify-center z-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                >
                    <TelegramIcon className="w-6 h-6" />
                </a>
            )}
        </>
    );
}
