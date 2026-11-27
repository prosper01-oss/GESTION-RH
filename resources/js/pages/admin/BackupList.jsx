import { useCallback, useEffect, useState } from 'react';
import api, { errorMessage } from '../../services/api';
import { formatDateTime } from '../../services/labels';

function formatSize(bytes) {
    if (!bytes) return '0 Ko';
    return bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(bytes / 1024))} Ko`;
}

function StatCard({ icon, label, value, sub, color = 'blue' }) {
    const colors = {
        blue:  'bg-blue-50 text-blue-700 border-blue-100',
        green: 'bg-emerald-50 text-emerald-700 border-emerald-100',
        amber: 'bg-amber-50 text-amber-700 border-amber-100',
        slate: 'bg-slate-50 text-slate-700 border-slate-100',
    };
    return (
        <div className={`rounded-xl border p-4 ${colors[color]}`}>
            <div className="flex items-center gap-2 mb-1">
                <span className="text-lg">{icon}</span>
                <span className="text-xs font-medium uppercase tracking-wide opacity-70">{label}</span>
            </div>
            <div className="text-xl font-bold">{value}</div>
            {sub && <div className="mt-0.5 text-xs opacity-60">{sub}</div>}
        </div>
    );
}

const SCHEDULE_OPTIONS = [
    { value: 'daily@23:30',    label: 'Quotidien à 23h30 (par défaut)' },
    { value: 'daily@02:00',    label: 'Quotidien à 02h00' },
    { value: 'twice@12:00,00:00', label: 'Deux fois par jour (12h & minuit)' },
    { value: 'weekly@sunday',  label: 'Hebdomadaire (dimanche)' },
];

function RestoreModal({ backup, onConfirm, onCancel, busy }) {
    const [typed, setTyped] = useState('');
    const ready = typed === 'RESTAURER';

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div className="w-full max-w-md rounded-2xl bg-white shadow-2xl">
                <div className="rounded-t-2xl bg-red-600 px-6 py-4">
                    <h2 className="text-lg font-bold text-white">⚠ Restauration de sauvegarde</h2>
                </div>
                <div className="px-6 py-5 space-y-4">
                    <div className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                        <strong>Attention !</strong> Cette opération va <strong>remplacer définitivement</strong> toutes
                        les données actuelles (base de données, photos, pièces jointes) par celles de la sauvegarde.
                        Cette action est <strong>irréversible</strong>.
                    </div>
                    <div className="rounded-lg bg-slate-50 px-4 py-3 text-xs font-mono text-slate-600">
                        {backup.name}
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium text-slate-700">
                            Tapez <strong>RESTAURER</strong> pour confirmer
                        </label>
                        <input
                            type="text"
                            value={typed}
                            onChange={(e) => setTyped(e.target.value)}
                            placeholder="RESTAURER"
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-red-400"
                            autoFocus
                        />
                    </div>
                    <div className="flex gap-3 pt-1">
                        <button
                            onClick={() => onConfirm(backup.name)}
                            disabled={!ready || busy}
                            className="flex-1 rounded-lg bg-red-600 py-2.5 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-40"
                        >
                            {busy ? 'Restauration en cours…' : 'Restaurer cette sauvegarde'}
                        </button>
                        <button
                            onClick={onCancel}
                            disabled={busy}
                            className="rounded-lg border border-slate-300 px-5 py-2.5 text-sm text-slate-600 hover:bg-slate-50 disabled:opacity-40"
                        >
                            Annuler
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function BackupList() {
    const [state, setState]           = useState(null);
    const [loading, setLoading]       = useState(true);
    const [message, setMessage]       = useState('');
    const [error, setError]           = useState('');
    const [busy, setBusy]             = useState(false);
    const [deleting, setDeleting]     = useState(null);
    const [confirmDel, setConfirmDel] = useState(null);
    const [restoreTarget, setRestoreTarget] = useState(null);
    const [restoring, setRestoring]   = useState(false);
    const [schedule, setSchedule]     = useState('daily@23:30');

    const load = useCallback(() => {
        setLoading(true);
        api.get('/admin/backups')
            .then(({ data }) => {
                setState(data);
                setSchedule(data.schedule ?? 'daily@23:30');
                setError('');
            })
            .catch((err) => setError(errorMessage(err)))
            .finally(() => setLoading(false));
    }, []);

    useEffect(load, [load]);

    async function backupNow() {
        setBusy(true);
        setMessage('');
        setError('');
        try {
            const { data } = await api.post('/admin/backups');
            setMessage(data.message);
            load();
        } catch (err) {
            setError(errorMessage(err));
        } finally {
            setBusy(false);
        }
    }

    async function handleDelete(name) {
        if (confirmDel !== name) { setConfirmDel(name); return; }
        setDeleting(name);
        setConfirmDel(null);
        try {
            await api.delete(`/admin/backups/${encodeURIComponent(name)}`);
            setMessage('Archive supprimée.');
            load();
        } catch (err) {
            setError(errorMessage(err));
        } finally {
            setDeleting(null);
        }
    }

    async function handleRestore(name) {
        setRestoring(true);
        setMessage('');
        setError('');
        try {
            const { data } = await api.post(`/admin/backups/${encodeURIComponent(name)}/restore`, {
                confirmation: 'RESTAURER',
            });
            setRestoreTarget(null);
            setMessage(`${data.message} (sauvegarde du ${data.backup_date ?? name})`);
            load();
        } catch (err) {
            setRestoreTarget(null);
            setError(errorMessage(err));
        } finally {
            setRestoring(false);
        }
    }

    function handleDownload(name) {
        const baseUrl = api.defaults?.baseURL ?? '/api/v1';
        window.open(`${baseUrl}/admin/backups/${encodeURIComponent(name)}/download`, '_blank');
    }

    const lastBackup = state?.data[0];
    const stale = !lastBackup || Date.now() - new Date(lastBackup.created_at).getTime() > 36 * 3600 * 1000;
    const scheduleLabel = SCHEDULE_OPTIONS.find((o) => o.value === schedule)?.label ?? schedule;

    return (
        <div className="flex flex-col gap-6">
        {restoreTarget && (
            <RestoreModal
                backup={restoreTarget}
                busy={restoring}
                onConfirm={handleRestore}
                onCancel={() => setRestoreTarget(null)}
            />
        )}

            {/* En-tête */}
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-xl font-semibold">Sauvegardes</h1>
                    <p className="mt-0.5 text-sm text-slate-500">
                        Base de données + fichiers privés · Planification : {scheduleLabel}
                    </p>
                </div>
                <button
                    onClick={backupNow}
                    disabled={busy}
                    className="flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow hover:bg-blue-700 disabled:opacity-60"
                >
                    {busy ? (
                        <>
                            <svg className="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"/>
                                <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                            </svg>
                            Sauvegarde en cours…
                        </>
                    ) : (
                        <> Sauvegarder maintenant</>
                    )}
                </button>
            </div>

            {message && (
                <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    ✓ {message}
                </div>
            )}
            {error && (
                <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                    ✗ {error}
                </div>
            )}

            {loading && (
                <div className="flex items-center gap-2 py-4 text-sm text-slate-500">
                    <svg className="h-4 w-4 animate-spin text-blue-500" viewBox="0 0 24 24" fill="none">
                        <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"/>
                        <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                    </svg>
                    Chargement des sauvegardes…
                </div>
            )}

            {/* Alertes système */}
            {state?.last_failure && (
                <Alert>
                    Échec le {formatDateTime(state.last_failure.at)} : {state.last_failure.error}
                </Alert>
            )}
            {!loading && stale && (
                <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    ⚠ Aucune sauvegarde depuis plus de 36 heures. Vérifiez que le scheduler Laravel tourne sur le serveur (<code className="rounded bg-amber-100 px-1">php artisan schedule:run</code> via cron).
                </div>
            )}

            {state && (
                <>
                    {/* Cartes statistiques */}
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatCard icon="🗄️" label="Archives" value={state.data.length} sub={`${state.retention_days} jours de rétention`} color="blue" />
                        <StatCard icon="💾" label="Espace utilisé" value={formatSize(state.total_size)} sub="toutes archives confondues" color="slate" />
                        <StatCard
                            icon="✅"
                            label="Dernière sauvegarde"
                            value={lastBackup ? formatDateTime(lastBackup.created_at).split(' ')[0] : '—'}
                            sub={lastBackup ? formatDateTime(lastBackup.created_at).split(' ')[1] : 'Aucune'}
                            color={stale ? 'amber' : 'green'}
                        />
                        <StatCard
                            icon="📦"
                            label="Second support"
                            value={state.copy_configured ? 'Configuré' : 'Non configuré'}
                            sub={state.copy_configured ? 'Copies actives' : 'Définir OMIT_BACKUP_COPY_PATH'}
                            color={state.copy_configured ? 'green' : 'amber'}
                        />
                    </div>

                    {/* Configuration planification */}
                    <div className="rounded-xl border border-slate-200 bg-white p-5">
                        <h2 className="mb-3 text-sm font-semibold text-slate-700">Planification automatique</h2>
                        <div className="flex flex-wrap items-center gap-3">
                            {SCHEDULE_OPTIONS.map((opt) => (
                                <label key={opt.value}
                                    className={`flex cursor-pointer items-center gap-2 rounded-lg border px-4 py-2 text-sm transition-colors ${
                                        schedule === opt.value
                                            ? 'border-blue-500 bg-blue-50 text-blue-700 font-medium'
                                            : 'border-slate-200 hover:border-slate-300 text-slate-600'
                                    }`}>
                                    <input type="radio" name="schedule" value={opt.value}
                                        checked={schedule === opt.value}
                                        onChange={() => setSchedule(opt.value)}
                                        className="accent-blue-600" />
                                    {opt.label}
                                </label>
                            ))}
                        </div>
                        <p className="mt-3 text-xs text-slate-400">
                            Pour appliquer la fréquence, modifiez <code className="rounded bg-slate-100 px-1">routes/console.php</code> ou relancez le scheduler. La sélection ici est indicative.
                        </p>
                    </div>

                    {/* Liste des archives */}
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <div className="border-b border-slate-100 px-5 py-3">
                            <h2 className="text-sm font-semibold text-slate-700">Archives disponibles</h2>
                        </div>
                        <table className="min-w-full divide-y divide-slate-100 text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-5 py-3 text-left font-medium">Archive</th>
                                    <th className="px-5 py-3 text-left font-medium">Date</th>
                                    <th className="px-5 py-3 text-right font-medium">Taille</th>
                                    <th className="px-5 py-3 text-center font-medium">Second support</th>
                                    <th className="px-5 py-3 text-right font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-50">
                                {state.data.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="px-5 py-8 text-center text-slate-400">
                                            Aucune archive. Lancez une sauvegarde manuelle.
                                        </td>
                                    </tr>
                                )}
                                {state.data.map((backup, idx) => (
                                    <tr key={backup.name} className={idx === 0 ? 'bg-emerald-50/40' : ''}>
                                        <td className="px-5 py-3">
                                            <div className="flex items-center gap-2">
                                                {idx === 0 && (
                                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">
                                                        Dernière
                                                    </span>
                                                )}
                                                <span className="font-mono text-xs text-slate-600">{backup.name}</span>
                                            </div>
                                        </td>
                                        <td className="px-5 py-3 text-slate-600">{formatDateTime(backup.created_at)}</td>
                                        <td className="px-5 py-3 text-right tabular-nums text-slate-600">{formatSize(backup.size)}</td>
                                        <td className="px-5 py-3 text-center">
                                            {backup.copied
                                                ? <span className="text-xs font-medium text-emerald-600">✓ Copiée</span>
                                                : <span className="text-xs text-slate-400">—</span>}
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <button
                                                    onClick={() => handleDownload(backup.name)}
                                                    className="rounded px-2 py-1 text-xs text-blue-600 hover:bg-blue-50"
                                                    title="Télécharger">
                                                    ↓ Télécharger
                                                </button>
                                                <button
                                                    onClick={() => setRestoreTarget(backup)}
                                                    className="rounded px-2 py-1 text-xs font-medium text-amber-600 hover:bg-amber-50"
                                                    title="Restaurer cette sauvegarde">
                                                    ↺ Restaurer
                                                </button>
                                                {confirmDel === backup.name ? (
                                                    <>
                                                        <button onClick={() => handleDelete(backup.name)}
                                                            disabled={deleting === backup.name}
                                                            className="rounded px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">
                                                            Confirmer
                                                        </button>
                                                        <button onClick={() => setConfirmDel(null)}
                                                            className="rounded px-2 py-1 text-xs text-slate-500 hover:bg-slate-50">
                                                            Annuler
                                                        </button>
                                                    </>
                                                ) : (
                                                    <button
                                                        onClick={() => setConfirmDel(backup.name)}
                                                        className="rounded px-2 py-1 text-xs text-slate-400 hover:text-red-500 hover:bg-red-50"
                                                        title="Supprimer">
                                                        Supprimer
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {/* Guide restauration */}
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <h2 className="mb-2 text-sm font-semibold text-slate-700">Restauration</h2>
                        <p className="text-sm text-slate-600 mb-2">
                            La restauration remplace <strong>toutes les données actuelles</strong>. Elle s'effectue depuis le serveur via la commande Artisan :
                        </p>
                        <code className="block rounded-lg bg-slate-900 text-green-400 px-4 py-3 text-xs font-mono">
                            php artisan omit:backup-restore /chemin/vers/omit-backup-YYYYMMDD-HHmmss.tar.gz
                        </code>
                        <p className="mt-2 text-xs text-slate-400">
                            Téléchargez d'abord l'archive souhaitée, transférez-la sur le serveur, puis lancez la commande. Une confirmation interactive est demandée.
                        </p>
                    </div>
                </>
            )}
        </div>
    );
}
