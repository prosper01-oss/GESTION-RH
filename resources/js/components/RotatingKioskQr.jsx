import { useCallback, useEffect, useRef, useState } from 'react';
import api from '../services/api';

const RETRY_MS = 5000;

/**
 * QR code de pointage par téléphone, renouvelé toutes les 30 secondes (écran mural ou tablette d'accueil).
 */
export default function RotatingKioskQr({ className = '', dark = false }) {
    const [qr, setQr] = useState(null);
    const [remaining, setRemaining] = useState(0);
    const [offline, setOffline] = useState(false);
    const refreshTimer = useRef(null);

    const loadCode = useCallback(async () => {
        clearTimeout(refreshTimer.current);
        try {
            const { data } = await api.get('/pointage/kiosk/code');
            setQr(data);
            setRemaining(data.expires_in);
            setOffline(false);
            refreshTimer.current = setTimeout(loadCode, data.expires_in * 1000 + 300);
        } catch {
            setOffline(true);
            refreshTimer.current = setTimeout(loadCode, RETRY_MS);
        }
    }, []);

    useEffect(() => {
        loadCode();
        const countdown = setInterval(() => setRemaining((seconds) => Math.max(0, seconds - 1)), 1000);

        return () => {
            clearTimeout(refreshTimer.current);
            clearInterval(countdown);
        };
    }, [loadCode]);

    const progress = qr ? (remaining / qr.rotation) * 100 : 0;

    return (
        <div className={className}>
            <div className="relative rounded-2xl bg-white p-3 shadow-lg ring-1 ring-black/5">
                {qr ? (
                    <div className="aspect-square w-full [&_svg]:h-full [&_svg]:w-full" dangerouslySetInnerHTML={{ __html: qr.svg }} />
                ) : (
                    <div className="grid aspect-square place-items-center text-slate-500">Chargement…</div>
                )}
                {offline && (
                    <div className="absolute inset-0 grid place-items-center rounded-2xl bg-red-700/90 p-4 text-center text-lg font-semibold text-white">
                        Serveur injoignable : utilisez la saisie manuelle.
                    </div>
                )}
            </div>
            <div className={`mt-2 h-1.5 overflow-hidden rounded-full ${dark ? 'bg-slate-700' : 'bg-slate-200'}`}>
                <div className="h-full bg-amber-400 transition-[width] duration-1000 ease-linear" style={{ width: `${progress}%` }} />
            </div>
            <p className={`mt-1 text-center text-sm ${dark ? 'text-slate-400' : 'text-slate-500'}`}>Nouveau QR code dans {remaining} s</p>
        </div>
    );
}
