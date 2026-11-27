import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Alert from '../../components/Alert';
import StatTile from '../../components/StatTile';
import api, { errorMessage } from '../../services/api';
import { formatDate } from '../../services/labels';

function Panel({ title, count, tone = 'slate', children }) {
    const tones = { slate: 'text-slate-600 bg-slate-100', red: 'text-red-700 bg-red-50', amber: 'text-amber-800 bg-amber-50' };

    return (
        <section className="flex flex-col rounded-lg border border-slate-200 bg-white">
            <h2 className="flex items-center justify-between border-b border-slate-200 px-4 py-3 text-sm font-semibold">
                {title}
                <span className={`rounded-full px-2 py-0.5 text-xs ${tones[count ? tone : 'slate']}`}>{count}</span>
            </h2>
            <div className="max-h-72 overflow-y-auto">{children}</div>
        </section>
    );
}

function Empty({ children }) {
    return <p className="px-4 py-4 text-center text-sm text-slate-500">{children}</p>;
}

/**
 * Tableau de bord de l'Admin de sécurité : présence en temps réel et alertes (section 6.1).
 */
export default function SecurityDashboard() {
    const [data, setData] = useState(null);
    const [message, setMessage] = useState('');

    useEffect(() => {
        const load = () =>
            api.get('/pointage/dashboard')
                .then(({ data }) => {
                    setData(data.data);
                    setMessage('');
                })
                .catch((error) => setMessage(errorMessage(error)));
        load();
        const timer = setInterval(load, 30000);

        return () => clearInterval(timer);
    }, []);

    if (!data) {
        return message ? <Alert>{message}</Alert> : <p className="text-sm text-slate-500">Chargement…</p>;
    }

    const { counts, on_site: onSite, alerts } = data;

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Tableau de bord sécurité</h1>
                <span className="text-xs text-slate-500">Mis à jour toutes les 30 secondes</span>
            </div>
            <Alert>{message}</Alert>

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <StatTile label="Présents aujourd'hui" value={counts.present} hint={`sur ${counts.total} agents`} to="/pointage/presences" />
                <StatTile label="En retard" value={counts.retard} to="/pointage/presences" />
                <StatTile label="Absents" value={counts.absent} hint={counts.a_venir ? `${counts.a_venir} pas encore arrivé(s)` : undefined} to="/pointage/presences" />
                <StatTile label="Congé / permission" value={counts.justifie} />
                <StatTile label="Dans l'établissement" value={onSite.length} />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Panel title="Agents actuellement dans l'établissement" count={onSite.length}>
                    {onSite.length === 0 && <Empty>Personne n'est pointé à l'intérieur.</Empty>}
                    <ul className="divide-y divide-slate-100 text-sm">
                        {onSite.map((agent) => (
                            <li key={agent.employee_id} className="flex items-center gap-3 px-4 py-2">
                                <span className="h-3 w-3 shrink-0 rounded-full ring-1 ring-black/10" style={{ background: agent.color || '#94a3b8' }} aria-hidden="true" />
                                <span className="min-w-0 flex-1 truncate">
                                    <strong>{agent.name}</strong> <span className="text-slate-500">· {agent.department}</span>
                                </span>
                                <span className="font-mono text-xs text-slate-500">depuis {agent.since}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>

                <Panel title="Tentatives refusées aujourd'hui" count={alerts.refused.length} tone="red">
                    {alerts.refused.length === 0 && <Empty>Aucune tentative refusée.</Empty>}
                    <ul className="divide-y divide-slate-100 text-sm">
                        {alerts.refused.map((scan, index) => (
                            <li key={index} className="flex items-center gap-3 px-4 py-2">
                                <span className="font-mono text-xs">{scan.time}</span>
                                <span className="flex-1">{scan.name}</span>
                                <span className="text-xs text-red-700">{scan.outcome}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>

                <Panel title="Pointages incomplets (7 derniers jours)" count={alerts.incomplete.length} tone="amber">
                    {alerts.incomplete.length === 0 && <Empty>Aucun pointage à régulariser.</Empty>}
                    <ul className="divide-y divide-slate-100 text-sm">
                        {alerts.incomplete.map((day) => (
                            <li key={`${day.employee_id}-${day.date}`} className="flex items-center justify-between gap-3 px-4 py-2">
                                <Link to={`/pointage/presences/${day.employee_id}`} className="text-sky-700 hover:underline">
                                    {day.name}
                                </Link>
                                <span className="text-xs text-slate-500">{formatDate(day.date)}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>

                <Panel title="Badges" count={alerts.expired_badges.length + alerts.expiring_badges + alerts.without_badge} tone="amber">
                    <ul className="divide-y divide-slate-100 text-sm">
                        <li className="px-4 py-2">
                            <Link to="/pointage/badges" className="text-sky-700 hover:underline">
                                {alerts.expiring_badges} badge(s) à renouveler · {alerts.without_badge} agent(s) sans badge
                            </Link>
                        </li>
                        {alerts.expired_badges.map((badge) => (
                            <li key={badge.employee_id} className="flex items-center justify-between gap-3 px-4 py-2">
                                <span>{badge.name}</span>
                                <span className="text-xs text-red-700">expiré le {formatDate(badge.expires_on)}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </div>
    );
}
