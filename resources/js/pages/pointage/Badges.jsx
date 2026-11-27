import { useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field from '../../components/Field';
import Modal from '../../components/Modal';
import Pagination from '../../components/Pagination';
import SearchInput from '../../components/SearchInput';
import api, { errorMessage, validationErrors } from '../../services/api';
import { formatDate } from '../../services/labels';

const badgeFilters = [
    ['', 'Tous les agents'],
    ['sans', 'Sans badge'],
    ['actif', 'Badge actif'],
    ['a_renouveler', 'À renouveler'],
    ['expire', 'Badge expiré'],
];

const statusStyles = {
    actif: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    perdu: 'bg-red-50 text-red-700 ring-red-600/20',
    desactive: 'bg-slate-100 text-slate-600 ring-slate-500/20',
    remplace: 'bg-slate-100 text-slate-600 ring-slate-500/20',
};

function BadgeState({ badge }) {
    if (!badge) {
        return <span className="text-slate-400">Aucun badge</span>;
    }
    if (badge.is_expired) {
        return <span className="inline-flex rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-red-600/20 ring-inset">Expiré le {formatDate(badge.expires_on)}</span>;
    }

    return (
        <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${badge.expires_soon ? 'bg-amber-50 text-amber-800 ring-amber-600/30' : statusStyles.actif}`}>
            {badge.expires_soon ? 'À renouveler' : 'Actif'} · jusqu'au {formatDate(badge.expires_on)}
        </span>
    );
}

function printUrl(params) {
    return `/api/v1/pointage/badges/print?${new URLSearchParams(params).toString()}`;
}

export default function Badges() {
    const [employees, setEmployees] = useState([]);
    const [meta, setMeta] = useState(null);
    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [departmentId, setDepartmentId] = useState('');
    const [badgeFilter, setBadgeFilter] = useState('');
    const [departments, setDepartments] = useState([]);
    const [selected, setSelected] = useState([]);
    const [message, setMessage] = useState({ type: 'error', text: '' });
    const [preview, setPreview] = useState(null);
    const [history, setHistory] = useState([]);
    const [lost, setLost] = useState(null);
    const [lostErrors, setLostErrors] = useState({});

    function load() {
        api.get('/pointage/badges', { params: { page, search: search || undefined, department_id: departmentId || undefined, badge: badgeFilter || undefined } })
            .then(({ data }) => {
                setEmployees(data.data);
                setMeta(data.meta);
            })
            .catch((error) => setMessage({ type: 'error', text: errorMessage(error) }));
    }

    useEffect(() => {
        api.get('/departments').then(({ data }) => setDepartments(data.data));
    }, []);

    useEffect(() => {
        const timer = setTimeout(load, 250);

        return () => clearTimeout(timer);
    }, [page, search, departmentId, badgeFilter]); // eslint-disable-line react-hooks/exhaustive-deps

    async function issue(employee) {
        const replacing = employee.active_badge !== null;
        if (replacing && !window.confirm(`Émettre un nouveau badge pour ${employee.nom} ${employee.prenom} ? L'ancien badge ne sera plus accepté.`)) {
            return;
        }
        try {
            const { data } = await api.post(`/pointage/employees/${employee.id}/badges`);
            setMessage({ type: 'success', text: `Badge émis pour ${employee.nom} ${employee.prenom}. Imprimez-le avant de le remettre à l'agent.` });
            setSelected((ids) => [...ids, data.data.id]);
            load();
        } catch (error) {
            setMessage({ type: 'error', text: errorMessage(error) });
        }
    }

    async function openPreview(employee) {
        setPreview(employee);
        setHistory([]);
        const { data } = await api.get(`/pointage/employees/${employee.id}/badges`);
        setHistory(data.data);
    }

    async function submitLost(event) {
        event.preventDefault();
        setLostErrors({});
        try {
            const { data } = await api.post(`/pointage/badges/${lost.employee.active_badge.id}/${lost.reissue ? 'lost' : 'deactivate'}`, { reason: lost.reason, reissue: lost.reissue });
            setMessage({ type: 'success', text: data.message ?? 'Badge désactivé.' });
            setLost(null);
            load();
        } catch (error) {
            setLostErrors(validationErrors(error));
            if (error.response?.status !== 422) {
                setMessage({ type: 'error', text: errorMessage(error) });
                setLost(null);
            }
        }
    }

    function toggle(badgeId) {
        setSelected((ids) => (ids.includes(badgeId) ? ids.filter((id) => id !== badgeId) : [...ids, badgeId]));
    }

    function printSelection() {
        const params = new URLSearchParams();
        selected.forEach((id) => params.append('badge_ids[]', id));
        window.open(`/api/v1/pointage/badges/print?${params.toString()}`, '_blank');
    }

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Badges du personnel</h1>
                <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" disabled={selected.length === 0} onClick={printSelection}>
                        Imprimer la sélection ({selected.length})
                    </Button>
                    <Button variant="secondary" disabled={!departmentId} onClick={() => window.open(printUrl({ department_id: departmentId }), '_blank')} title={departmentId ? '' : "Choisissez d'abord un service"}>
                        Imprimer tout le service
                    </Button>
                </div>
            </div>
            <Alert type={message.type}>{message.text}</Alert>

            <div className="flex flex-wrap gap-2">
                <SearchInput value={search} onChange={(value) => { setSearch(value); setPage(1); }} placeholder="Nom ou matricule…" className="min-w-56 flex-1" />
                <select aria-label="Service" value={departmentId} onChange={(event) => { setDepartmentId(event.target.value); setPage(1); }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">Tous les services</option>
                    {departments.map((department) => (
                        <option key={department.id} value={department.id}>
                            {department.name}
                        </option>
                    ))}
                </select>
                <select aria-label="État du badge" value={badgeFilter} onChange={(event) => { setBadgeFilter(event.target.value); setPage(1); }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                    {badgeFilters.map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </div>

            <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="w-8 px-3 py-2" aria-label="Sélection" />
                            <th className="px-3 py-2">Agent</th>
                            <th className="px-3 py-2">Service</th>
                            <th className="px-3 py-2">Horaire</th>
                            <th className="px-3 py-2">Badge</th>
                            <th className="px-3 py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {employees.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-3 py-6 text-center text-slate-500">
                                    Aucun agent.
                                </td>
                            </tr>
                        )}
                        {employees.map((employee) => {
                            const badge = employee.active_badge;

                            return (
                                <tr key={employee.id}>
                                    <td className="px-3 py-2">
                                        {badge && <input type="checkbox" checked={selected.includes(badge.id)} onChange={() => toggle(badge.id)} aria-label={`Sélectionner le badge de ${employee.nom}`} />}
                                    </td>
                                    <td className="px-3 py-2">
                                        <p className="font-medium">
                                            <span className="uppercase">{employee.nom}</span> {employee.prenom}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {employee.matricule}
                                            {!employee.has_photo && <span className="ml-2 text-amber-700">· sans photo</span>}
                                        </p>
                                    </td>
                                    <td className="px-3 py-2">
                                        <span className="inline-flex items-center gap-2">
                                            <span className="h-3 w-3 rounded-full ring-1 ring-black/10" style={{ background: employee.department?.color || '#94a3b8' }} aria-hidden="true" />
                                            {employee.department?.name}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2 text-slate-600">{employee.work_schedule ?? 'Par défaut'}</td>
                                    <td className="px-3 py-2">
                                        <BadgeState badge={badge} />
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                        {badge ? (
                                            <>
                                                <button type="button" className="mr-3 text-sky-700 hover:underline" onClick={() => openPreview(employee)}>
                                                    Aperçu
                                                </button>
                                                <button type="button" className="mr-3 text-sky-700 hover:underline" onClick={() => window.open(printUrl({ 'badge_ids[]': badge.id }), '_blank')}>
                                                    Imprimer
                                                </button>
                                                {(badge.is_expired || badge.expires_soon) && (
                                                    <button type="button" className="mr-3 text-sky-700 hover:underline" onClick={() => issue(employee)}>
                                                        Renouveler
                                                    </button>
                                                )}
                                                <button type="button" className="text-red-700 hover:underline" onClick={() => setLost({ employee, reason: '', reissue: true })}>
                                                    Perte / désactivation
                                                </button>
                                            </>
                                        ) : (
                                            <Button onClick={() => issue(employee)}>Émettre le badge</Button>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            <Pagination meta={meta} onPageChange={setPage} />

            <Modal open={preview !== null} onClose={() => setPreview(null)} title={preview ? `Badge de ${preview.nom} ${preview.prenom}` : ''} subtitle={preview?.matricule} size="lg">
                {preview?.active_badge && (
                    <div className="flex flex-col gap-4 sm:flex-row">
                        <img src={`/api/v1/pointage/badges/${preview.active_badge.id}/qr`} alt="QR code du badge" className="h-48 w-48 self-center rounded border border-slate-200" />
                        <div className="flex-1 text-sm">
                            <h3 className="mb-2 font-semibold">Historique des badges</h3>
                            <ul className="divide-y divide-slate-100 rounded border border-slate-200">
                                {history.map((item) => (
                                    <li key={item.id} className="px-3 py-2">
                                        <span className={`mr-2 inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${statusStyles[item.status]}`}>{item.status_label}</span>
                                        Émis le {formatDate(item.issued_on)}
                                        {item.issuer && ` par ${item.issuer}`}
                                        {item.deactivated_at && (
                                            <p className="mt-1 text-xs text-slate-500">
                                                Désactivé le {formatDate(item.deactivated_at)}
                                                {item.deactivator && ` par ${item.deactivator}`} : {item.deactivation_reason}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}
            </Modal>

            <Modal
                open={lost !== null}
                onClose={() => setLost(null)}
                title="Désactiver le badge"
                subtitle={lost ? `${lost.employee.nom} ${lost.employee.prenom} · ${lost.employee.matricule}` : ''}
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setLost(null)}>
                            Annuler
                        </Button>
                        <Button variant="danger" type="submit" form="lost-badge-form">
                            Désactiver immédiatement
                        </Button>
                    </>
                }
            >
                {lost && (
                    <form id="lost-badge-form" onSubmit={submitLost} className="flex flex-col gap-4">
                        <Alert type="warning">Le badge sera refusé au scanner dès la validation.</Alert>
                        <Field label="Motif *" name="reason" value={lost.reason} onChange={(event) => setLost({ ...lost, reason: event.target.value })} error={lostErrors.reason} placeholder="Badge perdu, volé, départ de l'agent…" />
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={lost.reissue} onChange={(event) => setLost({ ...lost, reissue: event.target.checked })} />
                            Perte ou vol : émettre un nouveau badge avec un nouveau QR code
                        </label>
                    </form>
                )}
            </Modal>
        </div>
    );
}
