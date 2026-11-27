import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import RotatingKioskQr from '../../components/RotatingKioskQr';
import api from '../../services/api';

const RECENT_REFRESH_MS = 4000;
const HIGHLIGHT_SECONDS = 15;

/**
 * Écran mural du poste d'accueil : QR code renouvelé toutes les 30 secondes,
 * scanné par chaque agent avec l'appareil photo de son téléphone.
 * Les derniers pointages s'affichent à côté, pour confirmer le passage.
 */
export default function WallKiosk() {
    const [recent, setRecent] = useState([]);
    const [clock, setClock] = useState(new Date());

    useEffect(() => {
        const timer = setInterval(() => setClock(new Date()), 1000);

        return () => clearInterval(timer);
    }, []);

    useEffect(() => {
        const load = () =>
            api
                .get('/pointage/attendances/today')
                .then(({ data }) => setRecent(data.data.slice(0, 8)))
                .catch(() => {});
        load();
        const timer = setInterval(load, RECENT_REFRESH_MS);

        return () => clearInterval(timer);
    }, []);

    function toggleFullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen?.();
        } else {
            document.documentElement.requestFullscreen?.().catch(() => {});
        }
    }

    return (
        <div className="flex min-h-screen flex-col bg-slate-900 text-white">
            <header className="flex items-center justify-between gap-4 px-6 py-4">
                <div>
                    <p className="text-2xl font-semibold tracking-[0.3em] text-amber-300">OMIT</p>
                    <p className="text-sm text-slate-300">Pointage du personnel</p>
                </div>
                <p className="font-mono text-4xl font-semibold tabular-nums">{clock.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' })}</p>
                <div className="flex gap-2 text-sm">
                    <button type="button" onClick={toggleFullscreen} className="rounded-md px-3 py-2 text-slate-300 ring-1 ring-slate-600 hover:bg-slate-800">
                        Plein écran
                    </button>
                    <Link to="/pointage/accueil" className="rounded-md px-3 py-2 text-slate-300 ring-1 ring-slate-600 hover:bg-slate-800">
                        Quitter
                    </Link>
                </div>
            </header>

            <main className="grid flex-1 gap-6 px-6 pb-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                <section className="flex flex-col items-center justify-center gap-5 text-center">
                    <h1 className="text-3xl font-bold sm:text-4xl">Scannez ce QR code avec votre téléphone</h1>
                    <p className="text-lg text-slate-300">Ouvrez l'appareil photo, visez le QR code, puis touchez le lien qui apparaît.</p>
                    <RotatingKioskQr dark className="w-full max-w-[min(70vh,32rem)]" />
                </section>

                <section className="rounded-xl bg-slate-800 p-4">
                    <h2 className="mb-3 text-lg font-semibold">Derniers pointages</h2>
                    <ul className="flex flex-col gap-2">
                        {recent.length === 0 && <li className="py-6 text-center text-slate-400">Aucun pointage aujourd'hui.</li>}
                        {recent.map((attendance) => {
                            const isNew = (clock - new Date(attendance.recorded_at)) / 1000 < HIGHLIGHT_SECONDS;

                            return (
                                <li key={attendance.id} className={`flex items-center gap-3 rounded-lg px-3 py-2 ${isNew ? 'bg-emerald-600 text-white' : 'bg-slate-900/60'}`}>
                                    <span className="font-mono text-lg font-semibold">{attendance.time}</span>
                                    <span className="h-3 w-3 shrink-0 rounded-full ring-1 ring-white/30" style={{ background: attendance.employee?.department?.color || '#94a3b8' }} aria-hidden="true" />
                                    <span className="min-w-0 flex-1 truncate">
                                        <strong className="uppercase">{attendance.employee?.nom}</strong> {attendance.employee?.prenom}
                                    </span>
                                    <span className="text-sm">{attendance.type_label}</span>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            </main>
        </div>
    );
}
