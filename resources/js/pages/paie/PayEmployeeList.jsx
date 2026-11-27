import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import Alert from '../../components/Alert';
import api, { errorMessage, validationErrors } from '../../services/api';

function formatAr(value) {
    const n = parseFloat(value ?? 0);
    if (!n) { return '—'; }
    return new Intl.NumberFormat('fr-MG').format(n) + ' Ar';
}

function totalIndemnites(dossier) {
    if (!dossier) { return 0; }
    return ['ind_fonction', 'ind_risque', 'ind_logement', 'ind_deplacement', 'ind_garde', 'ind_jour_ferie']
        .reduce((sum, f) => sum + parseFloat(dossier[f] ?? 0), 0);
}

function CongeForm({ emp, onClose }) {
    const [balance, setBalance] = useState(null);
    const [form, setForm]       = useState({ nb_jours: '', sens: 'credit', raison: '' });
    const [errors, setErrors]   = useState({});
    const [busy, setBusy]       = useState(false);
    const [saved, setSaved]     = useState(false);
    const inputCls = 'rounded-md border border-slate-300 bg-white px-2 py-1 text-sm w-full focus:outline-none focus:ring-2 focus:ring-blue-500';

    useEffect(() => {
        api.get(`/leave-balances/${emp.id}`)
            .then(({ data }) => setBalance(data.data))
            .catch(() => setBalance(null));
    }, [emp.id]);

    async function handleSubmit(e) {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        try {
            const payload = {
                nb_jours: parseFloat(form.nb_jours),
                sens:     form.sens,
                raison:   form.raison || undefined,
            };
            await api.post(`/leave-balances/${emp.id}/adjustments`, payload);
            setSaved(true);
            const { data } = await api.get(`/leave-balances/${emp.id}`);
            setBalance(data.data);
            setForm({ nb_jours: '', sens: 'credit', raison: '' });
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setErrors(ve); } else { setErrors({ _global: errorMessage(err) }); }
        } finally {
            setBusy(false);
        }
    }

    const solde = balance?.solde_actuel ?? balance?.solde ?? null;

    return (
        <tr className="bg-emerald-50/60 border-t border-emerald-100">
            <td colSpan={9} className="px-4 py-4">
                <div className="flex items-center justify-between mb-3">
                    <div className="flex items-center gap-3">
                        <span className="text-sm font-medium text-slate-700">
                            Congés — {emp.prenom} {emp.nom}
                        </span>
                        {solde !== null && (
                            <span className="rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-semibold text-emerald-700">
                                Solde actuel : {solde} j
                            </span>
                        )}
                        {saved && (
                            <span className="text-xs text-emerald-600 font-medium">✓ Ajustement enregistré</span>
                        )}
                    </div>
                    <button type="button" onClick={onClose} className="text-xs text-slate-400 hover:text-slate-600">Fermer ✕</button>
                </div>
                {errors._global && <p className="mb-2 text-sm text-red-600">{errors._global}</p>}
                <form onSubmit={handleSubmit}>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-slate-600">
                                Nombre de jours <span className="text-red-500">*</span>
                            </label>
                            <input type="number" className={inputCls} min={0.5} step={0.5} required
                                value={form.nb_jours}
                                onChange={(e) => setForm((f) => ({ ...f, nb_jours: e.target.value }))} />
                            {errors.nb_jours && <p className="mt-0.5 text-xs text-red-500">{errors.nb_jours}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-slate-600">Opération</label>
                            <select className={inputCls} value={form.sens}
                                onChange={(e) => setForm((f) => ({ ...f, sens: e.target.value }))}>
                                <option value="credit">+ Créditer (ajouter des jours)</option>
                                <option value="debit">− Débiter (retirer des jours)</option>
                            </select>
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-slate-600">Motif</label>
                            <input type="text" className={inputCls} placeholder="ex : report, correction…"
                                value={form.raison}
                                onChange={(e) => setForm((f) => ({ ...f, raison: e.target.value }))} />
                        </div>
                    </div>
                    <div className="mt-3 flex gap-3">
                        <button type="submit" disabled={busy}
                            className="rounded-md bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">
                            {busy ? 'Enregistrement…' : 'Appliquer l\'ajustement'}
                        </button>
                        <button type="button" onClick={onClose}
                            className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">
                            Fermer
                        </button>
                    </div>
                </form>
            </td>
        </tr>
    );
}

const EMPTY_QUICK = {
    salaire_de_base: '',
    nb_personnes_charge: 0,
    payment_mode: 'especes',
    bank_name: '',
    bank_account: '',
    mobile_money_number: '',
    ind_fonction: '',
    ind_risque: '',
    ind_logement: '',
    ind_deplacement: '',
    ind_garde: '',
    ind_jour_ferie: '',
};

function QuickForm({ emp, onSaved, onClose }) {
    const [form, setForm] = useState(() => {
        const d = emp.pay_dossier;
        if (!d) { return EMPTY_QUICK; }
        return {
            salaire_de_base: d.salaire_de_base ?? '',
            nb_personnes_charge: d.nb_personnes_charge ?? 0,
            payment_mode: d.payment_mode ?? 'especes',
            bank_name: d.bank_name ?? '',
            bank_account: d.bank_account ?? '',
            mobile_money_number: d.mobile_money_number ?? '',
            ind_fonction: d.ind_fonction ?? '',
            ind_risque: d.ind_risque ?? '',
            ind_logement: d.ind_logement ?? '',
            ind_deplacement: d.ind_deplacement ?? '',
            ind_garde: d.ind_garde ?? '',
            ind_jour_ferie: d.ind_jour_ferie ?? '',
        };
    });
    const [errors, setErrors] = useState({});
    const [busy, setBusy] = useState(false);
    const firstRef = useRef(null);

    useEffect(() => { firstRef.current?.focus(); }, []);

    const set = (key, val) => setForm((f) => ({ ...f, [key]: val }));
    const inputCls = 'rounded-md border border-slate-300 bg-white px-2 py-1 text-sm w-full focus:outline-none focus:ring-2 focus:ring-blue-500';

    async function handleSubmit(e) {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        try {
            await api.put(`/paie/employees/${emp.id}/dossier`, form);
            onSaved(emp.id);
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setErrors(ve); } else { setErrors({ _global: errorMessage(err) }); }
        } finally {
            setBusy(false);
        }
    }

    return (
        <tr className="bg-blue-50/60 border-t border-blue-100">
            <td colSpan={8} className="px-4 py-4">
                {errors._global && <p className="mb-2 text-sm text-red-600">{errors._global}</p>}
                <form onSubmit={handleSubmit}>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {/* Salaire de base */}
                        <div>
                            <label className="mb-1 block text-xs font-medium text-slate-600">
                                Salaire de base (Ar) <span className="text-red-500">*</span>
                            </label>
                            <input ref={firstRef} type="number" className={inputCls} min={0} required
                                value={form.salaire_de_base}
                                onChange={(e) => set('salaire_de_base', e.target.value)} />
                            {errors.salaire_de_base && <p className="mt-0.5 text-xs text-red-500">{errors.salaire_de_base}</p>}
                        </div>

                        {/* Personnes à charge */}
                        <div>
                            <label className="mb-1 block text-xs font-medium text-slate-600">Personnes à charge (IRSA)</label>
                            <input type="number" className={inputCls} min={0} max={20}
                                value={form.nb_personnes_charge}
                                onChange={(e) => set('nb_personnes_charge', +e.target.value)} />
                        </div>

                        {/* Mode de paiement */}
                        <div>
                            <label className="mb-1 block text-xs font-medium text-slate-600">Mode de paiement</label>
                            <select className={inputCls} value={form.payment_mode}
                                onChange={(e) => set('payment_mode', e.target.value)}>
                                <option value="especes">Espèces</option>
                                <option value="virement">Virement bancaire</option>
                                <option value="mobile_money">Mobile Money</option>
                            </select>
                        </div>

                        {/* Coordonnées bancaires selon mode */}
                        {form.payment_mode === 'virement' && (
                            <>
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-slate-600">Banque <span className="text-red-500">*</span></label>
                                    <input type="text" className={inputCls} required value={form.bank_name}
                                        onChange={(e) => set('bank_name', e.target.value)} />
                                    {errors.bank_name && <p className="mt-0.5 text-xs text-red-500">{errors.bank_name}</p>}
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-slate-600">N° de compte <span className="text-red-500">*</span></label>
                                    <input type="text" className={inputCls} required value={form.bank_account}
                                        onChange={(e) => set('bank_account', e.target.value)} />
                                    {errors.bank_account && <p className="mt-0.5 text-xs text-red-500">{errors.bank_account}</p>}
                                </div>
                            </>
                        )}
                        {form.payment_mode === 'mobile_money' && (
                            <div>
                                <label className="mb-1 block text-xs font-medium text-slate-600">N° Mobile Money <span className="text-red-500">*</span></label>
                                <input type="text" className={inputCls} required value={form.mobile_money_number}
                                    onChange={(e) => set('mobile_money_number', e.target.value)} />
                                {errors.mobile_money_number && <p className="mt-0.5 text-xs text-red-500">{errors.mobile_money_number}</p>}
                            </div>
                        )}
                    </div>

                    {/* Indemnités */}
                    <div className="mt-3">
                        <p className="mb-2 text-xs font-medium text-slate-500 uppercase tracking-wide">Avantages & indemnités (Ar/mois, laisser vide si non applicable)</p>
                        <div className="grid gap-2 sm:grid-cols-3 lg:grid-cols-6">
                            {[
                                ['ind_fonction',    'Indemnité de fonction'],
                                ['ind_risque',      'Risque de travail'],
                                ['ind_logement',    'Logement'],
                                ['ind_deplacement', 'Déplacement'],
                                ['ind_garde',       'Garde'],
                                ['ind_jour_ferie',  'Jour férié'],
                            ].map(([key, label]) => (
                                <div key={key}>
                                    <label className="mb-1 block text-xs text-slate-500">{label}</label>
                                    <input type="number" className={inputCls} min={0}
                                        value={form[key]}
                                        onChange={(e) => set(key, e.target.value)} />
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="mt-4 flex items-center gap-3">
                        <button type="submit" disabled={busy}
                            className="rounded-md bg-ink px-4 py-1.5 text-sm font-medium text-gold-light ring-1 ring-gold/60 hover:bg-black disabled:opacity-50">
                            {busy ? 'Enregistrement…' : 'Enregistrer'}
                        </button>
                        <button type="button" onClick={onClose}
                            className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">
                            Annuler
                        </button>
                        <Link to={`/paie/dossier/${emp.id}`}
                            className="ml-auto text-xs text-slate-500 hover:text-slate-700 hover:underline">
                            Paramètres complets →
                        </Link>
                    </div>
                </form>
            </td>
        </tr>
    );
}

export default function PayEmployeeList() {
    const [employees, setEmployees] = useState([]);
    const [departments, setDepartments] = useState([]);
    const [deptFilter, setDeptFilter] = useState('');
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [openId, setOpenId]         = useState(null);
    const [openCongeId, setOpenCongeId] = useState(null);
    const [savedMsg, setSavedMsg]     = useState('');

    useEffect(() => {
        api.get('/departments').then(({ data }) => setDepartments(data.data));
    }, []);

    useEffect(() => {
        setLoading(true);
        setError('');
        api.get('/paie/employees', {
            params: { department_id: deptFilter || undefined, search: search || undefined },
        })
            .then(({ data }) => setEmployees(data.data))
            .catch((err) => setError(errorMessage(err)))
            .finally(() => setLoading(false));
    }, [deptFilter, search]);

    function handleSaved(empId) {
        setOpenId(null);
        setSavedMsg('Dossier enregistré.');
        setTimeout(() => setSavedMsg(''), 3000);
        setLoading(true);
        api.get('/paie/employees', {
            params: { department_id: deptFilter || undefined, search: search || undefined },
        })
            .then(({ data }) => setEmployees(data.data))
            .finally(() => setLoading(false));
    }

    const configured = employees.filter((e) => parseFloat(e.pay_dossier?.salaire_de_base ?? 0) > 0).length;
    const selectCls = 'rounded-md border border-slate-300 bg-white px-3 py-2 text-sm';

    return (
        <div className="flex flex-col gap-6">
            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-xl font-semibold">Dossiers de paie — Salaires</h1>
                    <p className="mt-0.5 text-sm text-slate-500">
                        {configured} / {employees.length} employés configurés
                    </p>
                </div>
            </div>

            <Alert>{error}</Alert>
            {savedMsg && <Alert type="success">{savedMsg}</Alert>}

            <div className="flex flex-wrap gap-3">
                <input
                    type="search"
                    placeholder="Rechercher un employé…"
                    className={`${selectCls} w-56`}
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
                <div className="overflow-x-auto rounded-lg border border-slate-200">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-4 py-2 text-left">Matricule</th>
                                <th className="px-4 py-2 text-left">Nom & Prénoms</th>
                                <th className="px-4 py-2 text-left">Service</th>
                                <th className="px-4 py-2 text-left">Poste</th>
                                <th className="px-4 py-2 text-right">Salaire de base</th>
                                <th className="px-4 py-2 text-right">Indemnités</th>
                                <th className="px-4 py-2 text-right">Brut estimé</th>
                                <th className="px-4 py-2 text-center">Congés</th>
                                <th className="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {employees.map((emp) => {
                                const dossier = emp.pay_dossier ?? null;
                                const base = parseFloat(dossier?.salaire_de_base ?? 0);
                                const indem = totalIndemnites(dossier);
                                const brut = base + indem;
                                const configured = base > 0;
                                const isOpen = openId === emp.id;

                                const isCongeOpen = openCongeId === emp.id;

                                return [
                                    <tr key={emp.id} className={!configured ? 'bg-amber-50/60' : isOpen ? 'bg-blue-50/40' : isCongeOpen ? 'bg-emerald-50/40' : ''}>
                                        <td className="px-4 py-2 font-mono text-xs text-slate-500">{emp.matricule}</td>
                                        <td className="px-4 py-2 font-medium">{emp.prenom} {emp.nom}</td>
                                        <td className="px-4 py-2 text-slate-600">{emp.department?.name ?? '—'}</td>
                                        <td className="px-4 py-2 text-slate-600">{emp.position ?? '—'}</td>
                                        <td className="px-4 py-2 text-right">
                                            {configured ? (
                                                <span className="font-medium text-slate-800">{formatAr(base)}</span>
                                            ) : (
                                                <span className="text-xs font-medium text-amber-600">Non configuré</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right text-slate-600">
                                            {indem > 0 ? formatAr(indem) : '—'}
                                        </td>
                                        <td className="px-4 py-2 text-right font-semibold text-slate-800">
                                            {brut > 0 ? formatAr(brut) : '—'}
                                        </td>
                                        <td className="px-4 py-2 text-center">
                                            <button
                                                type="button"
                                                onClick={() => { setOpenCongeId(isCongeOpen ? null : emp.id); setOpenId(null); }}
                                                className={`text-xs whitespace-nowrap rounded px-2 py-1 ${isCongeOpen ? 'bg-emerald-100 text-emerald-700' : 'bg-emerald-50 text-emerald-600 hover:bg-emerald-100'}`}
                                            >
                                                {isCongeOpen ? 'Fermer ✕' : 'Congés ✎'}
                                            </button>
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            <button
                                                type="button"
                                                onClick={() => { setOpenId(isOpen ? null : emp.id); setOpenCongeId(null); }}
                                                className={`text-sm whitespace-nowrap ${isOpen ? 'text-slate-500' : 'text-blue-600 hover:underline'}`}
                                            >
                                                {isOpen ? 'Fermer ✕' : configured ? 'Modifier ✎' : 'Saisir le salaire ↓'}
                                            </button>
                                        </td>
                                    </tr>,
                                    isOpen && (
                                        <QuickForm
                                            key={`form-${emp.id}`}
                                            emp={emp}
                                            onSaved={handleSaved}
                                            onClose={() => setOpenId(null)}
                                        />
                                    ),
                                    isCongeOpen && (
                                        <CongeForm
                                            key={`conge-${emp.id}`}
                                            emp={emp}
                                            onClose={() => setOpenCongeId(null)}
                                        />
                                    ),
                                ];
                            })}
                            {employees.length === 0 && (
                                <tr>
                                    <td colSpan={9} className="px-4 py-6 text-center text-slate-400">
                                        Aucun employé actif trouvé.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
