import { useEffect, useRef, useState } from 'react';
import { Link, Navigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import api, { errorMessage } from '../../services/api';

const CLAIM_KEY = 'omit-pointage-ticket';

function readClaim() {
    try {
        return sessionStorage.getItem(CLAIM_KEY);
    } catch {
        return null;
    }
}

function saveClaim(claim) {
    try {
        if (claim) {
            sessionStorage.setItem(CLAIM_KEY, claim);
        } else {
            sessionStorage.removeItem(CLAIM_KEY);
        }
    } catch {
        // Stockage indisponible (navigation privée) : l'agent rescanne le QR après connexion.
    }
}

function Screen({ tone = 'neutral', title, children }) {
    const tones = {
        neutral: 'bg-slate-50 text-slate-900',
        ok: 'bg-emerald-600 text-white',
        refused: 'bg-red-600 text-white',
    };

    return (
        <div className={`flex min-h-screen flex-col items-center justify-center gap-4 px-4 py-10 text-center ${tones[tone]}`}>
            <p className="text-lg font-semibold tracking-[0.3em] opacity-80">OMIT</p>
            <h1 className="text-3xl font-bold">{title}</h1>
            {children}
        </div>
    );
}

/**
 * Page ouverte par le téléphone après le scan du QR mural : pointage à l'arrivée ou au départ.
 * Le code du mur est d'abord échangé contre un ticket de quelques minutes, gardé le temps de se connecter.
 */
export default function PhoneCheckIn() {
    const { user, loading } = useAuth();
    const [searchParams] = useSearchParams();
    const code = searchParams.get('c');
    const [claim, setClaim] = useState(() => (code ? null : readClaim()));
    const [result, setResult] = useState(null);
    const started = useRef(false);

    // 1. Code du mur → ticket, même sans être connecté.
    useEffect(() => {
        if (!code) {
            return;
        }
        api.get('/pointage/kiosk/claim', { params: { code } })
            .then(({ data }) => {
                if (data.ok) {
                    saveClaim(data.claim);
                    setClaim(data.claim);
                } else {
                    setResult(data);
                }
            })
            .catch((error) => setResult({ ok: false, message: errorMessage(error) }));
    }, [code]);

    // 2. Connecté avec un ticket : pointage.
    useEffect(() => {
        if (loading || !user || !claim || started.current || user.must_change_password) {
            return;
        }
        started.current = true;
        api.post('/pointage/kiosk/check-in', { claim })
            .then(({ data }) => setResult(data))
            .catch((error) => setResult({ ok: false, message: errorMessage(error) }))
            .finally(() => saveClaim(null));
    }, [loading, user, claim]);

    if (result) {
        const { ok, message, employee, attendance } = result;

        return (
            <Screen tone={ok ? 'ok' : 'refused'} title={`${ok ? '✓' : '✕'} ${message}`}>
                {employee && (
                    <p className="text-2xl font-semibold uppercase">
                        {employee.nom} <span className="normal-case">{employee.prenom}</span>
                    </p>
                )}
                {attendance && (
                    <p className="text-2xl">
                        {attendance.type_label} à <strong>{attendance.time}</strong>
                    </p>
                )}
                <Link to="/" className="mt-6 rounded-md bg-white/20 px-4 py-2 text-base ring-1 ring-white/40">
                    Ouvrir l'application
                </Link>
            </Screen>
        );
    }

    if (!code && !claim) {
        return (
            <Screen title="Scannez le QR code du mur">
                <p className="max-w-sm text-slate-600">Au poste d'accueil, ouvrez l'appareil photo de votre téléphone et visez le QR code affiché à l'écran.</p>
            </Screen>
        );
    }

    if (!loading && !user && claim) {
        return <Navigate to="/connexion" replace state={{ from: '/pointer' }} />;
    }

    if (!loading && user?.must_change_password) {
        return <Navigate to="/mot-de-passe" replace />;
    }

    return <Screen title="Pointage en cours…" />;
}
