import { useState, useEffect } from 'react';
import { Head, Link } from '@inertiajs/react';
import { PageProps, Spot } from '@/types';
import NightSkyMap from '@/Components/NightSkyMap';
import ThemeToggle from '@/Components/ThemeToggle';
import ControlToggle from '@/Components/ControlToggle';
import AddSpotModal from '@/Components/AddSpotModal';

enum Theme {
    Light = 'light',
    Dark = 'dark',
}

interface WelcomeProps extends PageProps<{
    laravelVersion: string;
    phpVersion: string;
}> {
    spots: Spot[];
}

export default function Welcome({ auth, spots = [] }: WelcomeProps) {
    // 1. Základní preference uživatele (Slunce / Měsíc)
    const [baseTheme, setBaseTheme] = useState<Theme>(() => {
        if (typeof window === 'undefined') return Theme.Dark;
        const saved = localStorage.getItem('theme');
        if (saved === Theme.Light || saved === Theme.Dark) return saved;
        return window.matchMedia('(prefers-color-scheme: dark)').matches
            ? Theme.Dark
            : Theme.Light;
    });

    // Výchozí stav vrstvy z localStorage (jen při úplně první návštěvě podle Dark Mode)
    const [showPollution, setShowPollution] = useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        const saved = localStorage.getItem('showPollution');
        if (saved !== null) return saved === 'true';
        return baseTheme === Theme.Dark;
    });

    // Stav pro přidávání nového místa na mapu
    const [isPickingLocation, setIsPickingLocation] = useState<boolean>(false);
    const [pickedCoords, setPickedCoords] = useState<{ lat: number; lng: number } | null>(null);

    useEffect(() => {
        localStorage.setItem('showPollution', String(showPollution));
    }, [showPollution]);

    // 2. Odvozený stav: Dark Mode platí, pokud jsou zapnuté hvězdičky NEBO je zvolen Dark motiv
    const isDark = showPollution || baseTheme === Theme.Dark;

    useEffect(() => {
        const root = document.documentElement;
        if (isDark) {
            root.classList.add('dark');
        } else {
            root.classList.remove('dark');
        }
    }, [isDark]);

    // Ukončení režimu vybírání klávesou Escape
    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape' && isPickingLocation) {
                setIsPickingLocation(false);
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isPickingLocation]);

    const handleThemeChange = (newDark: boolean) => {
        const nextTheme = newDark ? Theme.Dark : Theme.Light;
        setBaseTheme(nextTheme);
        localStorage.setItem('theme', nextTheme);

        if (nextTheme === Theme.Light && showPollution) {
            setShowPollution(false);
        }
    };

    const handleLocationPick = (lat: number, lng: number) => {
        setIsPickingLocation(false);
        setPickedCoords({ lat, lng });
    };

    return (
        <>
            <Head title="Hvězdář" />

            <div className="flex flex-col h-screen w-screen bg-slate-100 dark:bg-slate-950 text-slate-900 dark:text-white transition-colors duration-300 overflow-hidden">
                {/* Horní navigační lišta */}
                <header className="flex items-center justify-between px-6 py-3 bg-white/90 dark:bg-slate-900/90 backdrop-blur border-b border-slate-200 dark:border-slate-800 z-10 transition-colors duration-300">
                    <div className="flex items-center gap-3">
                        <div>
                            <h1 className="text-lg font-bold tracking-wide text-slate-900 dark:text-white">Hvězdář</h1>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        {/* Tlačítko + Přidat místo (pouze pro přihlášené) */}
                        {auth.user && (
                            <button
                                type="button"
                                onClick={() => setIsPickingLocation((prev) => !prev)}
                                className={`px-3.5 py-2 text-xs font-semibold rounded-xl border transition-all duration-200 flex items-center gap-1.5 ${
                                    isPickingLocation
                                        ? 'bg-emerald-500 text-white border-emerald-400 shadow-sm'
                                        : 'bg-emerald-600 hover:bg-emerald-500 text-white border-emerald-500 shadow-sm'
                                }`}
                            >
                                <span>{isPickingLocation ? 'Vyberte bod...' : '+ Přidat místo'}</span>
                            </button>
                        )}

                        {/* Tlačítko pro vrstvu nočních světel / hvězd */}
                        <ControlToggle
                            onClick={() => setShowPollution((prev) => !prev)}
                            isActive={showPollution}
                            hasIndicator={true}
                            title={showPollution ? 'Vypnout vrstvu nočních světel NASA' : 'Zapnout vrstvu nočních světel NASA'}
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                className={`w-5 h-5 ${
                                    showPollution
                                        ? 'text-amber-500 dark:text-amber-400 fill-amber-500/20'
                                        : 'text-slate-400 dark:text-slate-500 fill-none'
                                }`}
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth={2}
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"
                                />
                            </svg>
                        </ControlToggle>

                        {/* Přepínač motivu */}
                        <ThemeToggle isDark={isDark} onToggle={handleThemeChange} />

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

                {/* Mapa s plovoucí nápovědou při vybírání polohy */}
                <main className="flex-1 relative w-full h-full z-0">
                    {isPickingLocation && (
                        <div className="absolute top-4 left-1/2 -translate-x-1/2 z-[1000] flex items-center gap-3 px-4 py-2.5 rounded-full bg-slate-900/95 text-white text-sm font-medium shadow-xl border border-emerald-500/50 backdrop-blur">
                            <span> Klikněte kamkoliv do mapy ČR pro výběr polohy</span>
                            <button
                                type="button"
                                onClick={() => setIsPickingLocation(false)}
                                className="px-2 py-0.5 text-xs rounded-full bg-slate-800 hover:bg-slate-700 text-slate-300 transition"
                            >
                                Zrušit (Esc)
                            </button>
                        </div>
                    )}

                    <NightSkyMap
                        isDark={isDark}
                        showPollution={showPollution}
                        spots={spots}
                        isPickingLocation={isPickingLocation}
                        onLocationPick={handleLocationPick}
                    />
                </main>
            </div>

            {/* Modální formulář pro přidání nového místa */}
            <AddSpotModal
                show={pickedCoords !== null}
                latitude={pickedCoords?.lat ?? null}
                longitude={pickedCoords?.lng ?? null}
                onClose={() => setPickedCoords(null)}
            />
        </>
    );
}