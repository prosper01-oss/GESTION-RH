import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Alert from '../../components/Alert';
import api, { errorMessage } from '../../services/api';

const MONTHS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

const STATUS_LABELS = {
    ouverte:  { label: 'Ouverte',  cls: 'bg-blue-100 text-blue-800' },
    calculee: { label: 'Calculée', cls: 'bg-yellow-100 text-yellow-800' },
    validee:  { label: 'Validée',  cls: 'bg-green-100 text-green-800' },
    cloturee: { label: 'Clôturée', cls: 'bg-slate-100 text-slate-700' },
};

function fmt(n) {
    const v = parseFloat(n ?? 0);
    if (!v) { return '—'; }
    return new Intl.NumberFormat('fr-MG').format(Math.round(v)) + ' Ar';
}

function fmtSigned(n) {
    const v = Math.round(parseFloat(n ?? 0));
    if (!v) { return '—'; }
    const s = new Intl.NumberFormat('fr-MG').format(Math.abs(v)) + ' Ar';
    return v < 0 ? `−${s}` : `+${s}`;
}

function totalIndemnites(dossier) {
    if (!dossier) { return 0; }
    return ['ind_fonction','ind_risque','ind_logement','ind_deplacement','ind_garde','ind_jour_ferie']
        .reduce((s, f) => s + parseFloat(dossier[f] ?? 0), 0);
}

function computeEstimatedBrut(dossier, variables) {
    const base = parseFloat(dossier?.salaire_de_base ?? 0);
    const indem = totalIndemnites(dossier);
    const varGains = variables
        .filter((v) => v.item?.type === 'gain')
        .reduce((s, v) => s + parseFloat(v.amount ?? 0), 0);
    return base + indem + varGains;
}

function computeVariableRetenues(variables) {
    return variables
        .filter((v) => v.item?.type === 'retenue')
        .reduce((s, v) => s + parseFloat(v.amount ?? 0), 0);
}

export default function PayChargesManager() {
    const { id } = useParams();
    const [period, setPeriod] = useState(null);
    const [employees, setEmployees] = useState([]);
    const [search, setSearch] = useState('');
    const [deptFilter, setDeptFilter] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => { load(); }, [id]);

    function load() {
        setLoading(true);
        api.get(`/paie/periods/${id}/charges`)
            .then(({ data }) => {
                setPeriod(data.data.period);
                setEmployees(data.data.employees);
            })
            .catch((err) => setError(errorMessage(err)))
            .finally(() => setLoading(false));
    }

    const departments = [...new Map(
        employees
            .filter((e) => e.department)
            .map((e) => [e.department.id, e.department])
    ).values()].sort((a, b) => a.name.localeCompare(b.name));

    const filtered = employees.filter((emp) => {
        const q = search.toLowerCase();
        const matchSearch = !q || [emp.nom, emp.prenom, emp.matricule].some((v) => v?.toLowerCase().includes(q));
        const matchDept = !deptFilter || emp.department?.id === +deptFilter;
        return matchSearch && matchDept;
    });

    const configured = filtered.filter((e) => e.pay_dossier);
    const notConfigured = filtered.filter((e) => !e.pay_dossier);

    const totals = configured.reduce(
        (acc, emp) => {
            const brut = computeEstimatedBrut(emp.pay_dossier, emp.variables);
            const retVar = computeVariableRetenues(emp.variables);
            acc.brut += brut;
            acc.retVar += retVar;
            acc.count++;
            return acc;
        },
        { brut: 0, retVar: 0, count: 0 },
    );

    const isLocked = period && ['validee', 'cloturee'].includes(period.status);
    const st = period ? STATUS_LABELS[period.status] ?? { label: period.status, cls: '' } : null;

    const selectCls = 'rounded-md border border-slate-300 bg-white px-3 py-2 text-sm';

    return (
        <div className="flex flex-col gap-6">
            {/* En-tête */}
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex items-center gap-2 text-sm text-slate-500 mb-1">
                        <Link to={`/paie/periodes/${id}`} className="hover:text-slate-700">← Période</Link>
                    </div>
                    <h1 className="text-xl font-semibold">
                        Engagements de charge salariale
                    </h1>
                    {period && (
                        <div className="flex items-center gap-2 mt-1">
                            <span className="text-sm text-slate-500">{MONTHS[period.month - 1]} {period.year}</span>
                            {st && <span className={`rounded px-2 py-0.5 text-xs font-medium ${st.cls}`}>{st.label}</span>}
                        </div>
                    )}
                </div>
                {!isLocked && (
                    <div className="flex gap-2">
                        <Link
                            to={`/paie/periodes/${id}/variables`}
                            className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50"
                        >
                            + Éléments variables
                        </Link>
                        <Link
                            to="/paie/employes"
                            className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50"
                        >
                            Modifier un dossier
                        </Link>
                    </div>
                )}
            </div>

            <Alert>{error}</Alert>

            {/* Synthèse */}
            {!loading && (
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    {[
                        ['Employés configurés', totals.count, false],
                        ['Masse brute estimée', fmt(totals.brut), false],
                        ['Retenues variables', fmt(totals.retVar), true],
                        ['Net estimé', fmt(totals.brut - totals.retVar), false],
                    ].map(([label, val, red]) => (
                        <div key={label} className="rounded-lg border border-slate-200 p-4">
                            <p className="text-xs text-slate-500">{label}</p>
                            <p className={`mt-1 text-lg font-semibold ${red ? 'text-red-600' : ''}`}>{val}</p>
                        </div>
                    ))}
                </div>
            )}

            {/* Filtres */}
            <div className="flex flex-wrap gap-3">
                <input
                    type="search"
                    placeholder="Rechercher…"
                    className={`${selectCls} w-52`}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select className={selectCls} value={deptFilter} onChange={(e) => setDeptFilter(e.target.value)}>
                    <option value="">Tous les services</option>
                    {departments.map((d) => (
                        <option key={d.id} value={d.id}>{d.name}</option>
                    ))}
                </select>
            </div>

            {loading ? (
                <p className="text-sm text-slate-500">Chargement…</p>
            ) : (
                <>
                    {/* Tableau des charges */}
                    <div className="overflow-x-auto rounded-lg border border-slate-200">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-2 text-left">Matricule</th>
                                    <th className="px-4 py-2 text-left">Employé</th>
                                    <th className="px-4 py-2 text-left">Service</th>
                                    <th className="px-4 py-2 text-right">Salaire de base</th>
                                    <th className="px-4 py-2 text-right">Indemnités</th>
                                    <th className="px-4 py-2 text-left">Éléments variables</th>
                                    <th className="px-4 py-2 text-right">Brut estimé</th>
                                    {!isLocked && <th className="px-4 py-2"></th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {configured.map((emp) => {
                                    const dossier = emp.pay_dossier;
                                    const base = parseFloat(dossier?.salaire_de_base ?? 0);
                                    const indem = totalIndemnites(dossier);
                                    const brut = computeEstimatedBrut(dossier, emp.variables);
                                    const gains = emp.variables.filter((v) => v.item?.type === 'gain');
                                    const retenues = emp.variables.filter((v) => v.item?.type === 'retenue');

                                    return (
                                        <tr key={emp.id}>
                                            <td className="px-4 py-2 font-mono text-xs text-slate-500">{emp.matricule}</td>
                                            <td className="px-4 py-2 font-medium">{emp.prenom} {emp.nom}</td>
                                            <td className="px-4 py-2 text-slate-600">{emp.department?.name ?? '—'}</td>
                                            <td className="px-4 py-2 text-right">{fmt(base)}</td>
                                            <td className="px-4 py-2 text-right text-slate-600">{indem > 0 ? fmt(indem) : '—'}</td>
                                            <td className="px-4 py-2">
                                                <div className="flex flex-wrap gap-1">
                                                    {gains.map((v) => (
                                                        <span key={v.id} className="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800">
                                                            +{new Intl.NumberFormat('fr-MG').format(Math.round(v.amount))} {v.item?.name}
                                                        </span>
                                                    ))}
                                                    {retenues.map((v) => (
                                                        <span key={v.id} className="rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">
                                                            −{new Intl.NumberFormat('fr-MG').format(Math.round(v.amount))} {v.item?.name}
                                                        </span>
                                                    ))}
                                                    {emp.variables.length === 0 && <span className="text-slate-400 text-xs">—</span>}
                                                </div>
                                            </td>
                                            <td className="px-4 py-2 text-right font-semibold">{fmt(brut)}</td>
                                            {!isLocked && (
                                                <td className="px-4 py-2 whitespace-nowrap">
                                                    <Link
                                                        to={`/paie/dossier/${emp.id}`}
                                                        className="text-xs text-blue-600 hover:underline"
                                                    >
                                                        Modifier →
                                                    </Link>
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}

                                {/* Ligne totaux */}
                                {configured.length > 0 && (
                                    <tr className="bg-slate-50 font-semibold text-slate-700">
                                        <td colSpan={3} className="px-4 py-2">Total — {totals.count} employé(s)</td>
                                        <td className="px-4 py-2 text-right">
                                            {fmt(configured.reduce((s, e) => s + parseFloat(e.pay_dossier?.salaire_de_base ?? 0), 0))}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {fmt(configured.reduce((s, e) => s + totalIndemnites(e.pay_dossier), 0))}
                                        </td>
                                        <td className="px-4 py-2"></td>
                                        <td className="px-4 py-2 text-right">{fmt(totals.brut)}</td>
                                        {!isLocked && <td className="px-4 py-2"></td>}
                                    </tr>
                                )}

                                {configured.length === 0 && (
                                    <tr>
                                        <td colSpan={8} className="px-4 py-6 text-center text-slate-400">
                                            Aucun employé avec dossier de paie configuré.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Employés sans dossier */}
                    {notConfigured.length > 0 && (
                        <div className="rounded-lg border border-amber-200 bg-amber-50 p-4">
                            <p className="mb-2 text-sm font-medium text-amber-800">
                                {notConfigured.length} employé(s) sans dossier de paie — exclus du calcul
                            </p>
                            <ul className="flex flex-wrap gap-2">
                                {notConfigured.map((emp) => (
                                    <li key={emp.id}>
                                        <Link
                                            to={`/paie/dossier/${emp.id}`}
                                            className="rounded bg-white px-2 py-1 text-xs text-amber-700 shadow-sm ring-1 ring-amber-200 hover:bg-amber-100"
                                        >
                                            {emp.prenom} {emp.nom} ({emp.matricule}) — Configurer →
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </>
            )}
        </div>
    );
}
