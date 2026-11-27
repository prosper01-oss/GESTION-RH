import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import api, { errorMessage } from '../../services/api';

const STATUS_LABELS = {
    ouverte: { label: 'Ouverte', cls: 'bg-blue-100 text-blue-800' },
    calculee: { label: 'Calculée', cls: 'bg-yellow-100 text-yellow-800' },
    validee: { label: 'Validée', cls: 'bg-green-100 text-green-800' },
    cloturee: { label: 'Clôturée', cls: 'bg-slate-100 text-slate-700' },
};

const MONTHS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

function fmt(n) {
    return new Intl.NumberFormat('fr-MG').format(Math.round(n)) + ' Ar';
}

export default function PayPeriodDetail() {
    const { id } = useParams();
    const [period, setPeriod] = useState(null);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => { load(); }, [id]);

    function load() {
        api.get(`/paie/periods/${id}`).then(({ data }) => setPeriod(data.data));
    }

    async function action(endpoint, label) {
        if (!confirm(`Confirmer : ${label} ?`)) { return; }
        setBusy(true);
        setError('');
        try {
            await api.post(`/paie/periods/${id}/${endpoint}`);
            setMessage(`${label} effectué.`);
            load();
        } catch (err) {
            setError(errorMessage(err));
        } finally {
            setBusy(false);
        }
    }

    if (!period) { return <p className="p-6 text-slate-400">Chargement…</p>; }

    const st = STATUS_LABELS[period.status] ?? { label: period.status, cls: '' };
    const payslips = period.payslips ?? [];
    const totalNet = payslips.reduce((s, p) => s + parseFloat(p.net_a_payer ?? 0), 0);
    const totalBrut = payslips.reduce((s, p) => s + parseFloat(p.brut_total ?? 0), 0);
    const totalCout = payslips.reduce((s, p) => s + parseFloat(p.cout_employeur ?? 0), 0);

    return (
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-xl font-semibold">
                        Paie — {MONTHS[period.month - 1]} {period.year}
                    </h1>
                    <span className={`mt-1 inline-block rounded px-2 py-0.5 text-xs font-medium ${st.cls}`}>{st.label}</span>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link to={`/paie/periodes/${id}/charges`} className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">
                        Charges &amp; engagements
                    </Link>
                    <Link to={`/paie/periodes/${id}/variables`} className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">
                        Éléments variables
                    </Link>
                    {payslips.length > 0 && (
                        <Link to={`/paie/periodes/${id}/etats`} className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">
                            États &amp; exports
                        </Link>
                    )}
                    {(period.status === 'ouverte' || period.status === 'calculee') && (
                        <Button onClick={() => action('calculate', 'Calculer la paie')} disabled={busy}>
                            {period.status === 'calculee' ? 'Recalculer' : 'Calculer la paie'}
                        </Button>
                    )}
                    {period.status === 'calculee' && (
                        <Button onClick={() => action('validate', 'Valider la masse salariale')} disabled={busy} variant="success">
                            Valider
                        </Button>
                    )}
                    {period.status === 'validee' && (
                        <Button onClick={() => action('close', 'Clôturer la période')} disabled={busy} variant="secondary">
                            Clôturer
                        </Button>
                    )}
                </div>
            </div>

            <Alert type="success">{message}</Alert>
            <Alert>{error}</Alert>

            {/* Synthèse */}
            {payslips.length > 0 && (
                <div className="grid grid-cols-3 gap-4">
                    {[
                        ['Masse salariale brute', totalBrut],
                        ['Total net à payer', totalNet],
                        ['Coût total employeur', totalCout],
                    ].map(([label, val]) => (
                        <div key={label} className="rounded-lg border border-slate-200 p-4">
                            <p className="text-xs text-slate-500">{label}</p>
                            <p className="mt-1 text-lg font-semibold">{fmt(val)}</p>
                        </div>
                    ))}
                </div>
            )}

            {/* Liste des bulletins */}
            <div className="overflow-x-auto rounded-lg border border-slate-200">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th className="px-4 py-2 text-left">Matricule</th>
                            <th className="px-4 py-2 text-left">Employé</th>
                            <th className="px-4 py-2 text-right">Brut</th>
                            <th className="px-4 py-2 text-right">CNaPS</th>
                            <th className="px-4 py-2 text-right">OSTIE</th>
                            <th className="px-4 py-2 text-right">IRSA</th>
                            <th className="px-4 py-2 text-right">Net à payer</th>
                            <th className="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {payslips.map((ps) => (
                            <tr key={ps.id}>
                                <td className="px-4 py-2 font-mono text-xs">{ps.employee?.matricule}</td>
                                <td className="px-4 py-2">{ps.employee?.prenom} {ps.employee?.nom}</td>
                                <td className="px-4 py-2 text-right">{fmt(ps.brut_total)}</td>
                                <td className="px-4 py-2 text-right text-red-600">{fmt(ps.cnaps_employee)}</td>
                                <td className="px-4 py-2 text-right text-red-600">{fmt(ps.ostie_employee)}</td>
                                <td className="px-4 py-2 text-right text-red-600">{fmt(ps.irsa)}</td>
                                <td className="px-4 py-2 text-right font-medium">{fmt(ps.net_a_payer)}</td>
                                <td className="px-4 py-2">
                                    <Link to={`/paie/bulletins/${ps.id}`} className="text-xs text-blue-600 hover:underline">Voir</Link>
                                </td>
                            </tr>
                        ))}
                        {payslips.length === 0 && (
                            <tr><td colSpan={8} className="px-4 py-6 text-center text-slate-400">Aucun bulletin. Lancez le calcul.</td></tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
