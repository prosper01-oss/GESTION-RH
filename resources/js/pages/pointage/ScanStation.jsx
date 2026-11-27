import { useCallback, useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import EmployeePicker from '../../components/EmployeePicker';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const RESULT_DISPLAY_MS = 6000;

/**
 * Validation automatique du lecteur USB, même s'il n'envoie pas la touche Entrée :
 * un badge complet part tout de suite, tout autre code après une courte pause de saisie.
 */
const COMPLETE_BADGE = /(^OMIT-B1:|^https?:\/\/[^/\s]+\/badge#)[A-Za-z0-9]{40}$/;
const SCAN_IDLE_MS = 300;
const MIN_CODE_LENGTH = 4;
const CAMERA_PAUSE_MS = 2500;

/**
 * Signal sonore : un bip aigu pour un pointage enregistré, deux bips graves pour un refus.
 */
function beep(success) {
    try {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        const context = new AudioContext();
        const tones = success ? [[880, 0, 0.15]] : [[220, 0, 0.18], [220, 0.25, 0.18]];
        tones.forEach(([frequency, start, duration]) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            oscillator.frequency.value = frequency;
            oscillator.type = success ? 'sine' : 'square';
            gain.gain.value = 0.2;
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(context.currentTime + start);
            oscillator.stop(context.currentTime + start + duration);
        });
        setTimeout(() => context.close(), 1000);
    } catch {
        // Pas de son disponible : le retour visuel suffit.
    }
}

/**
 * Message adapté à la raison du refus d'accès à la caméra.
 */
function cameraErrorMessage(error) {
    switch (error?.name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return "Accès à la caméra refusé. Dans Chrome : touchez l'icône à gauche de l'adresse → Autorisations → Caméra → Autoriser, puis rechargez la page. Vérifiez aussi dans les paramètres Android → Applications → Chrome → Autorisations → Appareil photo.";
        case 'NotReadableError':
        case 'AbortError':
            return 'La caméra est déjà utilisée par une autre application. Fermez-la (appareil photo, WhatsApp, visio…) puis réessayez.';
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'Aucune caméra utilisable sur cet appareil.';
        default:
            return `Impossible d'accéder à la caméra (${error?.name || 'erreur inconnue'}). Vérifiez l'autorisation du navigateur.`;
    }
}

/**
 * Caméra arrière de préférence ; à défaut, n'importe quelle caméra disponible.
 */
async function openCamera() {
    try {
        return await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } } });
    } catch (error) {
        if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
            throw error;
        }

        return navigator.mediaDevices.getUserMedia({ video: true });
    }
}

function AgentPhoto({ employee, className }) {
    if (!employee?.has_photo) {
        return <div className={`grid place-items-center bg-slate-100 text-sm text-slate-400 ${className}`}>Pas de photo</div>;
    }

    return <img src={`/api/v1/pointage/employees/${employee.id}/photo`} alt={`Photo de ${employee.prenom} ${employee.nom}`} className={`object-cover ${className}`} />;
}

function ScanResult({ result }) {
    if (!result) {
        return (
            <div className="grid min-h-64 place-items-center rounded-xl border-2 border-dashed border-slate-300 bg-white p-6 text-center text-slate-500">
                <div>
                    <p className="text-2xl font-semibold">Présentez votre badge</p>
                    <p className="mt-2 text-base">Placez le QR code devant le lecteur.</p>
                </div>
            </div>
        );
    }

    const { ok, message, employee, attendance } = result;
    const tone = ok ? 'border-emerald-500 bg-emerald-50 text-emerald-900' : 'border-red-500 bg-red-50 text-red-900';

    return (
        <div role="status" aria-live="assertive" className={`flex min-h-64 flex-col gap-5 rounded-xl border-4 p-6 sm:flex-row sm:items-center ${tone}`}>
            {employee && <AgentPhoto employee={employee} className="h-44 w-33 shrink-0 self-center rounded-lg ring-1 ring-black/10" />}
            <div className="min-w-0 flex-1">
                <p className="text-3xl font-bold">{ok ? '✓' : '✕'} {message}</p>
                {employee && (
                    <>
                        <p className="mt-3 text-2xl font-semibold uppercase">
                            {employee.nom} <span className="normal-case">{employee.prenom}</span>
                        </p>
                        <p className="mt-1 text-lg">Matricule {employee.matricule}</p>
                        {employee.department && (
                            <p className="mt-2 inline-flex items-center gap-2 text-lg font-medium">
                                <span className="h-4 w-4 rounded-full ring-1 ring-black/10" style={{ background: employee.department.color || '#64748b' }} aria-hidden="true" />
                                {employee.department.name}
                            </p>
                        )}
                    </>
                )}
                {attendance && (
                    <p className="mt-3 text-xl">
                        {attendance.type_label} à <strong>{attendance.time}</strong>
                    </p>
                )}
            </div>
        </div>
    );
}

export default function ScanStation() {
    const [result, setResult] = useState(null);
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [today, setToday] = useState([]);
    const [message, setMessage] = useState('');
    const [cameraOn, setCameraOn] = useState(false);
    const [manualOpen, setManualOpen] = useState(false);
    const [manual, setManual] = useState({ employee: null, reason: '', type: '' });
    const [manualErrors, setManualErrors] = useState({});
    const inputRef = useRef(null);
    const videoRef = useRef(null);
    const clearTimer = useRef(null);
    const cameraPausedUntil = useRef(0);
    const busyRef = useRef(false);
    const idleTimer = useRef(null);
    const cameraSupported = typeof window !== 'undefined' && 'BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia;

    const loadToday = useCallback(() => {
        api.get('/pointage/attendances/today')
            .then(({ data }) => setToday(data.data))
            .catch(() => {});
    }, []);

    useEffect(() => {
        loadToday();
        const timer = setInterval(loadToday, 30000);

        return () => clearInterval(timer);
    }, [loadToday]);

    const show = useCallback(
        (data) => {
            setResult(data);
            beep(data.ok);
            clearTimeout(clearTimer.current);
            clearTimer.current = setTimeout(() => setResult(null), RESULT_DISPLAY_MS);
            loadToday();
        },
        [loadToday],
    );

    // Badge scanné avec l'appli du téléphone : le lien du badge a déjà enregistré le pointage (page /badge).
    const location = useLocation();
    const navigate = useNavigate();
    useEffect(() => {
        if (location.state?.scanResult) {
            show(location.state.scanResult);
            navigate(location.pathname, { replace: true, state: null });
        }
    }, [location.state, location.pathname, navigate, show]);

    const submitCode = useCallback(
        async (value) => {
            const scanned = value.trim();
            if (!scanned || busyRef.current) {
                return;
            }
            busyRef.current = true;
            setBusy(true);
            setMessage('');
            try {
                const { data } = await api.post('/pointage/scans', { code: scanned });
                show(data);
            } catch (error) {
                // Panne réseau ou serveur : l'agent de sécurité bascule sur la saisie manuelle.
                show({ ok: false, message: errorMessage(error) });
            } finally {
                busyRef.current = false;
                setBusy(false);
                setCode('');
            }
        },
        [show],
    );

    // Lecteur USB (émulation clavier) : le champ garde le focus tant qu'aucun formulaire n'est ouvert.
    useEffect(() => {
        if (manualOpen) {
            return undefined;
        }
        inputRef.current?.focus();
        const refocus = () => {
            const active = document.activeElement;
            if (!active || active === document.body) {
                inputRef.current?.focus();
            }
        };
        const timer = setInterval(refocus, 1000);

        return () => clearInterval(timer);
    }, [manualOpen]);

    // Caméra du poste (tablette, smartphone) via l'API BarcodeDetector du navigateur.
    useEffect(() => {
        if (!cameraOn) {
            return undefined;
        }
        let stream;
        let stopped = false;
        let frame;
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });

        openCamera()
            .then((media) => {
                if (stopped) {
                    media.getTracks().forEach((track) => track.stop());
                    return undefined;
                }
                stream = media;
                videoRef.current.srcObject = media;
                return videoRef.current.play();
            })
            .then(() => {
                const detect = async () => {
                    if (stopped) {
                        return;
                    }
                    if (Date.now() > cameraPausedUntil.current && videoRef.current?.readyState >= 2) {
                        try {
                            const codes = await detector.detect(videoRef.current);
                            if (codes.length > 0) {
                                cameraPausedUntil.current = Date.now() + CAMERA_PAUSE_MS;
                                submitCode(codes[0].rawValue);
                            }
                        } catch {
                            // Image illisible : nouvel essai à l'image suivante.
                        }
                    }
                    frame = setTimeout(detect, 250);
                };
                detect();
            })
            .catch((error) => {
                setMessage(cameraErrorMessage(error));
                setCameraOn(false);
            });

        return () => {
            stopped = true;
            clearTimeout(frame);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, [cameraOn, submitCode]);

    function handleCodeChange(value) {
        setCode(value);
        clearTimeout(idleTimer.current);
        const trimmed = value.trim();

        if (COMPLETE_BADGE.test(trimmed)) {
            submitCode(trimmed);
        } else if (trimmed.length >= MIN_CODE_LENGTH) {
            idleTimer.current = setTimeout(() => submitCode(trimmed), SCAN_IDLE_MS);
        }
    }

    useEffect(() => () => clearTimeout(idleTimer.current), []);

    async function submitManual(event) {
        event.preventDefault();
        setManualErrors({});
        try {
            const { data } = await api.post('/pointage/attendances/manual', {
                employee_id: manual.employee?.id,
                reason: manual.reason,
                type: manual.type || null,
            });
            show(data);
            setManual({ employee: null, reason: '', type: '' });
            setManualOpen(false);
        } catch (error) {
            setManualErrors(validationErrors(error));
            if (error.response?.status !== 422) {
                setMessage(errorMessage(error));
            }
        }
    }

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Poste d'accueil – Pointage</h1>
                <div className="flex flex-wrap gap-2">
                    {cameraSupported && (
                        <Button variant="secondary" onClick={() => setCameraOn((on) => !on)}>
                            {cameraOn ? 'Arrêter la caméra' : 'Scanner avec la caméra'}
                        </Button>
                    )}
                    <Button variant={manualOpen ? 'secondary' : 'primary'} onClick={() => setManualOpen((open) => !open)}>
                        {manualOpen ? 'Fermer la saisie manuelle' : 'Badge oublié : saisie manuelle'}
                    </Button>
                </div>
            </div>
            <Alert>{message}</Alert>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    clearTimeout(idleTimer.current);
                    submitCode(code);
                }}
                className="flex gap-2"
            >
                <input
                    ref={inputRef}
                    value={code}
                    onChange={(event) => handleCodeChange(event.target.value)}
                    onKeyDown={(event) => {
                        // Certains lecteurs terminent par Tabulation au lieu d'Entrée.
                        if (event.key === 'Tab' && code.trim()) {
                            event.preventDefault();
                            clearTimeout(idleTimer.current);
                            submitCode(code);
                        }
                    }}
                    autoComplete="off"
                    aria-label="Code du badge"
                    placeholder="Lecteur prêt : scannez un badge…"
                    className="flex-1 rounded-md border border-slate-300 bg-white px-4 py-3 text-lg focus:ring-2 focus:ring-emerald-300 focus:outline-none"
                />
                <Button type="submit" disabled={busy || !code.trim()}>
                    Valider
                </Button>
            </form>

            <div className={`grid gap-4 ${cameraOn ? 'lg:grid-cols-[1fr_20rem]' : ''}`}>
                <ScanResult result={result} />
                {cameraOn && <video ref={videoRef} muted playsInline className="aspect-[4/3] w-full rounded-xl bg-black object-cover" />}
            </div>

            {manualOpen && (
                <form onSubmit={submitManual} className="grid gap-4 rounded-lg border border-amber-300 bg-amber-50 p-4 md:grid-cols-[1fr_1fr_10rem_auto] md:items-end">
                    <EmployeePicker label="Agent (identité vérifiée)" endpoint="/pointage/employees" value={manual.employee} onChange={(employee) => setManual({ ...manual, employee })} error={manualErrors.employee_id} />
                    <Field label="Motif *" name="reason" value={manual.reason} onChange={(event) => setManual({ ...manual, reason: event.target.value })} error={manualErrors.reason} placeholder="Badge oublié, CIN vérifiée…" />
                    <Field label="Type" name="type" as="select" value={manual.type} onChange={(event) => setManual({ ...manual, type: event.target.value })} error={manualErrors.type}>
                        <option value="">Automatique</option>
                        <option value="entree">Entrée</option>
                        <option value="sortie">Sortie</option>
                    </Field>
                    <Button type="submit">Enregistrer</Button>
                </form>
            )}

            <section className="rounded-lg border border-slate-200 bg-white">
                <h2 className="border-b border-slate-200 px-4 py-3 text-sm font-semibold">Derniers pointages du jour</h2>
                <ul className="divide-y divide-slate-100">
                    {today.length === 0 && <li className="px-4 py-6 text-center text-sm text-slate-500">Aucun pointage aujourd'hui.</li>}
                    {today.map((attendance) => (
                        <li key={attendance.id} className="flex items-center gap-3 px-4 py-2 text-sm">
                            <span className="w-12 font-mono font-semibold">{attendance.time}</span>
                            <span className={`w-16 rounded-full px-2 py-0.5 text-center text-xs font-medium ${attendance.type === 'entree' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700'}`}>{attendance.type_label}</span>
                            <span className="h-3 w-3 shrink-0 rounded-full" style={{ background: attendance.employee?.department?.color || '#94a3b8' }} aria-hidden="true" />
                            <span className="min-w-0 flex-1 truncate">
                                <strong className="uppercase">{attendance.employee?.nom}</strong> {attendance.employee?.prenom}
                                <span className="text-slate-500"> · {attendance.employee?.department?.name}</span>
                            </span>
                            {attendance.mode === 'borne' && <span className="text-xs text-slate-500">téléphone</span>}
                            {attendance.mode === 'manuel' && (
                                <span className="text-xs text-amber-700" title={attendance.reason}>
                                    manuel
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}
