import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const STATUS_LABELS = {
    ouverte: { label: 'Ouverte', cls: 'bg-blue-100 text-blue-800' },
    calculee: { label: 'Calculée', cls: 'bg-yellow-100 text-yellow-800' },
    validee: { label: 'Validée', cls: 'bg-green-100 text-green-800' },
    cloturee: { label: 'Clôturée', cls: 'bg-slate-100 text-slate-700' },
};

const MONTHS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

export default function PayPeriodList() {
    const [periods, setPeriods] = useState([]);
    const [form, setForm] = useState({ year: new Date().getFullYear(), month: new Date().getMonth() + 1, notes: '' });
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [showForm, setShowForm] = useState(false);

    useEffect(() => { load(); }, []);

    function load() {
        api.get('/paie/periods').then(({ data }) => setPeriods(data.data));
    }

    async function handleOpen(e) {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        setError('');
        try {
            await api.post('/paie/periods', form);
            setMessage('Période ouverte.');
            setShowForm(false);
            load();
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setErrors(ve); } else { setError(errorMessage(err)); }
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="flex flex-col gap-6">
            <div className="flex items-center justify-between">
                <h1 className="text-xl font-semibold">Périodes de paie</h1>
                <Button onClick={() => setShowForm((v) => !v)}>
                    {showForm ? 'Annuler' : '+ Ouvrir une période'}
                </Button>
            </div>

            <Alert type="success">{message}</Alert>
            <Alert>{error}</Alert>

            {showForm && (
                <form onSubmit={handleOpen} className="rounded-lg border border-slate-200 p-4 grid gap-4 sm:grid-cols-3">
                    <Field label="Année" name="year" type="number" min={2020} max={2100} value={form.year}
                        onChange={(e) => setForm({ ...form, year: +e.target.value })} required error={errors.year} />
                    <Field as="select" label="Mois" name="month" value={form.month}
                        onChange={(e) => setForm({ ...form, month: +e.target.value })} error={errors.month}>
                        {MONTHS.map((m, i) => <option key={i + 1} value={i + 1}>{m}</option>)}
                    </Field>
                    <div className="flex items-end">
                        <Button type="submit" disabled={busy}>Ouvrir</Button>
                    </div>
                </form>
            )}

            <div className="overflow-x-auto rounded-lg border border-slate-200">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th className="px-4 py-2 text-left">Période</th>
                            <th className="px-4 py-2 text-left">Statut</th>
                            <th className="px-4 py-2 text-right">Bulletins</th>
                            <th className="px-4 py-2 text-left">Calculée le</th>
                            <th className="px-4 py-2 text-left">Validée le</th>
                            <th className="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {periods.map((p) => {
                            const st = STATUS_LABELS[p.status] ?? { label: p.status, cls: '' };
                            return (
                                <tr key={p.id}>
                                    <td className="px-4 py-2 font-medium">
                                        {MONTHS[p.month - 1]} {p.year}
                                    </td>
                                    <td className="px-4 py-2">
                                        <span className={`rounded px-2 py-0.5 text-xs font-medium ${st.cls}`}>{st.label}</span>
                                    </td>
                                    <td className="px-4 py-2 text-right">{p.payslips_count}</td>
                                    <td className="px-4 py-2 text-slate-500">{p.calculated_at ? new Date(p.calculated_at).toLocaleDateString('fr-FR') : '—'}</td>
                                    <td className="px-4 py-2 text-slate-500">{p.validated_at ? new Date(p.validated_at).toLocaleDateString('fr-FR') : '—'}</td>
                                    <td className="px-4 py-2">
                                        <Link to={`/paie/periodes/${p.id}`} className="text-sm text-blue-600 hover:underline">
                                            Ouvrir →
                                        </Link>
                                    </td>
                                </tr>
                            );
                        })}
                        {periods.length === 0 && (
                            <tr><td colSpan={6} className="px-4 py-6 text-center text-slate-400">Aucune période créée.</td></tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
