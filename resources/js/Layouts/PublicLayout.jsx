import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { motion, AnimatePresence, useReducedMotion } from 'framer-motion';

const TELEGRAM_LINK = 'https://t.me/wartixdotcom';
const WHATSAPP_LINK = 'https://chat.whatsapp.com/CBgJ9tYH2F08OlteajZcBJ?s=cl&p=i&ilr=4';
const X_LINK = 'https://x.com/warindongcom';
const TIKTOK_LINK = 'https://www.tiktok.com/@warindong.com';
const INSTAGRAM_LINK = 'https://www.instagram.com/warindongcom';
const THREADS_LINK = 'https://www.threads.com/@warindongcom';

function TelegramIcon({ className }) {
    return (
        <svg className={className} viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M9.04 15.38 8.9 19.33c.42 0 .6-.18.83-.4l1.98-1.9 4.1 3c.75.42 1.29.2 1.48-.7l2.68-12.63c.24-1.12-.4-1.56-1.14-1.28L3.8 9.56c-1.1.43-1.08 1.05-.2 1.33l4.05 1.26 9.4-5.92c.44-.29.84-.13.51.17z" />
        </svg>
    );
}

function HamburgerIcon({ open }) {
    return (
        <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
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
    { label: 'Home', href: () => route('home') },
    { label: 'Events', href: () => `${route('home')}#active-events` },
    { label: 'Realtime Monitor', href: () => `${route('home')}#monitor` },
    { label: 'Cara Order', href: () => `${route('home')}#cara-order` },
    { label: 'FAQ', href: () => `${route('home')}#faq` },
];

export default function PublicLayout({ children, title, description, hideNav = false, hideFooter = false, hideFloating = false }) {
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const prefersReducedMotion = useReducedMotion();

    return (
        <>
            <Head>
                <title>{title ? `${title} - Warindong` : 'Warindong Priority Ticket Assistance'}</title>
                <meta
                    name="description"
                    content={description || 'Warindong membantu kamu mendapatkan tiket konser, festival, dan fanmeeting dengan Priority Access, Realtime Monitoring, dan update via Telegram.'}
                />
                <meta property="og:url" content={typeof window !== 'undefined' ? window.location.href : ''} />
            </Head>

            {/* NAVBAR */}
            {!hideNav && (
                <nav className="sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-gray-100 py-2.5 px-4 sm:px-6 lg:px-8 w-full">
                <div className="flex items-center justify-between">
                    {/* Logo & Divider */}
                    <div className="flex items-center gap-3">
                        <Link href={route('home')} className="flex items-center gap-2">
                            <img src="/images/logo-w.png" alt="Warindong" width="36" height="36" className="h-8 sm:h-9 w-auto max-w-[36px] object-contain" />
                        </Link>
                        <div className="h-4 w-px bg-gray-200"></div>
                        <span className="text-[11px] font-medium text-slate-500 tracking-tight">Warindong</span>
                    </div>

                    {/* Nav Links (Desktop) */}
                    <div className="hidden md:flex items-center gap-6 lg:gap-8">
                        {NAV_LINKS.map((link) => (
                            link.label === 'Home' ? (
                                <Link key={link.label} href={link.href()} className="relative py-1 text-xs font-semibold uppercase tracking-wider transition-colors btn-press text-gray-600 hover:text-indigo-600 active:text-indigo-700">
                                    {link.label}
                                </Link>
                            ) : (
                                <a key={link.label} href={link.href()} className="relative py-1 text-xs font-semibold uppercase tracking-wider transition-colors btn-press text-gray-600 hover:text-indigo-600 active:text-indigo-700">
                                    {link.label}
                                </a>
                            )
                        ))}
                    </div>

                    {/* Right side: CTA + Hamburger */}
                    <div className="flex items-center gap-2">
                        <a
                            href={TELEGRAM_LINK}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="hidden sm:flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold pl-4 pr-1.5 py-1.5 rounded-full transition-all duration-300 shadow-md shadow-indigo-200 hover:shadow-indigo-300 group btn-press"
                        >
                            <span>Join Telegram</span>
                            <span className="w-6 h-6 rounded-full bg-white/20 flex items-center justify-center transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5">
                                <TelegramIcon className="w-3.5 h-3.5" />
                            </span>
                        </a>

                        {/* Mobile Hamburger Button */}
                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
                            className="md:hidden p-2 rounded-xl text-gray-600 hover:text-indigo-600 hover:bg-gray-50 transition-colors duration-150 btn-press"
                            aria-label="Toggle menu"
                            aria-expanded={mobileMenuOpen}
                        >
                            <HamburgerIcon open={mobileMenuOpen} />
                        </button>
                    </div>
                </div>

                {/* Mobile Menu Drawer */}
                <AnimatePresence>
                    {mobileMenuOpen && (
                        <motion.div
                            initial={{ height: 0, opacity: 0 }}
                            animate={{ height: 'auto', opacity: 1 }}
                            exit={{ height: 0, opacity: 0 }}
                            transition={{ duration: 0.24, ease: [0.23, 1, 0.32, 1] }}
                            className="md:hidden overflow-hidden"
                        >
                            <div className="py-4 space-y-1 border-t border-gray-100 mt-2.5">
                                {NAV_LINKS.map((link) => (
                                    link.label === 'Home' ? (
                                        <Link
                                            key={link.label}
                                            href={link.href()}
                                            onClick={() => setMobileMenuOpen(false)}
                                            className="block px-3 py-2.5 text-sm font-medium text-gray-700 hover:text-indigo-600 hover:bg-indigo-50/50 rounded-xl transition-all duration-200"
                                        >
                                            {link.label}
                                        </Link>
                                    ) : (
                                        <a
                                            key={link.label}
                                            href={link.href()}
                                            onClick={() => setMobileMenuOpen(false)}
                                            className="block px-3 py-2.5 text-sm font-medium text-gray-700 hover:text-indigo-600 hover:bg-indigo-50/50 rounded-xl transition-all duration-200"
                                        >
                                            {link.label}
                                        </a>
                                    )
                                ))}
                                <div className="pt-2 px-3">
                                    <a
                                        href={TELEGRAM_LINK}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="flex items-center justify-center gap-2 w-full bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2.5 rounded-xl transition-all duration-300 shadow-md shadow-indigo-200 btn-press"
                                    >
                                        <TelegramIcon className="w-4 h-4" />
                                        <span>Join Telegram</span>
                                    </a>
                                </div>
                            </div>
                        </motion.div>
                    )}
                </AnimatePresence>
            </nav>
            )}

            {/* PAGE CONTENT */}
            <motion.main
                key={typeof window !== 'undefined' ? window.location.pathname : 'page'}
                initial={{ opacity: 0, y: prefersReducedMotion ? 0 : 8 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.24, ease: [0.23, 1, 0.32, 1] }}
            >
                {children}
            </motion.main>

            {/* FOOTER */}
            {!hideFooter && (
                <footer className="bg-gray-900 text-gray-400 py-12 px-4">
                    <div className="max-w-7xl mx-auto">
                        <div className="grid grid-cols-2 md:grid-cols-4 gap-8 mb-8">
                            <div>
                                <div className="flex items-center gap-2 mb-3">
                                    <span className="text-sm font-semibold text-white">Warindong</span>
                                </div>
                                <p className="text-xs leading-relaxed text-gray-400 mb-4">
                                    Platform Ticket Assistance untuk event high-demand.
                                    Priority Access, Realtime Monitoring, dan update via Telegram.
                                </p>
                            </div>
                            <div>
                                <h3 className="text-xs font-semibold text-white uppercase tracking-wider mb-3">Product</h3>
                                <ul className="space-y-2 text-xs">
                                    <li><Link href={route('events.index')} className="hover:text-white transition-colors duration-200">Events</Link></li>
                                    <li><a href={`${route('home')}#monitor`} className="hover:text-white transition-colors duration-200">Realtime Monitor</a></li>
                                    <li><a href={`${route('home')}#cara-order`} className="hover:text-white transition-colors duration-200">Cara Order</a></li>
                                    <li><a href={`${route('home')}#faq`} className="hover:text-white transition-colors duration-200">FAQ</a></li>
                                </ul>
                            </div>
                            <div>
                                <h3 className="text-xs font-semibold text-white uppercase tracking-wider mb-3">Community</h3>
                                <ul className="space-y-2 text-xs">
                                    <li><a href={TELEGRAM_LINK} target="_blank" rel="noopener noreferrer" className="hover:text-white transition-colors duration-200">Telegram Channel</a></li>
                                    <li><a href={WHATSAPP_LINK} target="_blank" rel="noopener noreferrer" className="hover:text-white transition-colors duration-200">WhatsApp Group</a></li>
                                    <li><a href={INSTAGRAM_LINK} target="_blank" rel="noopener noreferrer" className="hover:text-white transition-colors duration-200">Instagram</a></li>
                                    <li><a href={THREADS_LINK} target="_blank" rel="noopener noreferrer" className="hover:text-white transition-colors duration-200">Threads</a></li>
                                    <li><a href={X_LINK} target="_blank" rel="noopener noreferrer" className="hover:text-white transition-colors duration-200">X (Twitter)</a></li>
                                    <li><a href={TIKTOK_LINK} target="_blank" rel="noopener noreferrer" className="hover:text-white transition-colors duration-200">TikTok</a></li>
                                </ul>
                            </div>
                            <div>
                                <h3 className="text-xs font-semibold text-white uppercase tracking-wider mb-3">Legal</h3>
                                <ul className="space-y-2 text-xs">
                                    <li><a href="#" className="hover:text-white transition-colors duration-200">Terms of Service</a></li>
                                    <li><a href="#" className="hover:text-white transition-colors duration-200">Privacy Policy</a></li>
                                    <li><a href="#" className="hover:text-white transition-colors duration-200">Refund Policy</a></li>
                                </ul>
                            </div>
                        </div>
                        <div className="border-t border-gray-800 pt-6 flex flex-col sm:flex-row items-center justify-between gap-2">
                            <p className="text-xs">&copy; {new Date().getFullYear()} Warindong. All rights reserved.</p>
                            <p className="text-xs">Event Assistance Platform</p>
                        </div>
                    </div>
                </footer>
            )}

            {/* Floating Telegram Button */}
            {!hideFloating && (
                <a
                    href={TELEGRAM_LINK}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Chat via Telegram Channel"
                    title="Chat via Telegram Channel"
                    className="fixed bottom-6 right-6 w-12 h-12 bg-[#229ED9] hover:bg-[#1e8dcc] text-white rounded-full flex items-center justify-center shadow-lg hover:shadow-xl transition-all duration-300 z-50 float-btn-glow hover:scale-110 btn-press"
                >
                    <TelegramIcon className="w-6 h-6" />
                </a>
            )}
        </>
    );
}
