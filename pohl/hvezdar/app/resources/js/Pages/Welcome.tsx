import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { PageProps } from '@/types';
import NightSkyMap from '@/Components/NightSkyMap';
import ThemeToggle from '@/Components/ThemeToggle';

export default function Welcome({ auth }: PageProps<{ laravelVersion: string; phpVersion: string }>) {
    // Stav motivu (Dark / Light)
    const [isDark, setIsDark] = useState<boolean>(() => {
        if (typeof window === 'undefined') return true;
        const saved = localStorage.getItem('theme');
        if (saved) return saved === 'dark';
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    });

    // Stav vrstvy světelného znečištění (výchozí zapnuto)
    const [showPollution, setShowPollution] = useState<boolean>(true);

    return (
        <>
            <Head title="Pod hvězdami - Průvodce noční oblohou" />

            <div className="flex flex-col h-screen w-screen bg-slate-100 dark:bg-slate-950 text-slate-900 dark:text-white transition-colors duration-300 overflow-hidden">
                {/* Horní navigační lišta */}
                <header className="flex items-center justify-between px-6 py-3 bg-white/90 dark:bg-slate-900/90 backdrop-blur border-b border-slate-200 dark:border-slate-800 z-10 transition-colors duration-300">
                    <div className="flex items-center gap-3">
                        <div>
                            <h1 className="text-lg font-bold tracking-wide text-slate-900 dark:text-white">Pod hvězdami</h1>
                            <p className="text-xs text-slate-500 dark:text-slate-400">Atlas noční oblohy v ČR</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        {/* tlačítko pro vrstvu světelného znečištění */}
                        <button
                            type="button"
                            onClick={() => setShowPollution(!showPollution)}
                            className={`relative p-2 rounded-xl transition-all duration-300 border focus:outline-none focus:ring-2 focus:ring-indigo-500 flex items-center justify-center w-10 h-10 ${
                                showPollution
                                    ? 'bg-amber-500/10 text-amber-500 border-amber-500/40 shadow-sm dark:bg-amber-400/10 dark:text-amber-400 dark:border-amber-400/40'
                                    : 'bg-white/80 hover:bg-slate-100/90 text-slate-400 border-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700/80 dark:text-slate-500 dark:border-slate-700'
                            }`}
                            title={showPollution ? 'Vypnout satelitní vrstvu světelného znečištění (NASA)' : 'Zapnout satelitní vrstvu světelného znečištění (NASA)'}
                            aria-label="Přepnout vrstvu světelného znečištění"
                        >
                            <span className="text-lg">🛰️</span>

                        </button>

                        {/* Přepínač motivu (Sun/Moon) */}
                        <ThemeToggle onToggle={setIsDark} />

                        <div className="h-6 w-px bg-slate-200 dark:bg-slate-800 mx-1" />

                        <nav className="flex items-center gap-3">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="px-4 py-2 text-sm font-medium text-white transition rounded-lg bg-indigo-600 hover:bg-indigo-500 shadow-sm"
                                >
                                    Můj účet ({auth.user.name})
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('login')}
                                        className="px-3 py-1.5 text-sm font-medium text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition"
                                    >
                                        Přihlásit se
                                    </Link>
                                    <Link
                                        href={route('register')}
                                        className="px-3.5 py-1.5 text-sm font-medium text-white transition rounded-lg bg-indigo-600 hover:bg-indigo-500 shadow-sm"
                                    >
                                        Registrace
                                    </Link>
                                </>
                            )}
                        </nav>
                    </div>
                </header>

                {/* Celoobrazovková interaktivní mapa */}
                <main className="flex-1 relative w-full h-full">
                    <NightSkyMap isDark={isDark} showPollution={showPollution} />
                </main>
            </div>
        </>
    );
}