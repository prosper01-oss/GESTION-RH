import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import api, { errorMessage, validationErrors } from '../../services/api';

const MONTHS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

export default function PayVariablesForm() {
    const { id } = useParams();
    const [period, setPeriod] = useState(null);
    const [employees, setEmployees] = useState([]);
    const [items, setItems] = useState([]);
    const [variables, setVariables] = useState([]);
    const [form, setForm] = useState({ employee_id: '', pay_item_id: '', amount: '', notes: '' });
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        api.get(`/paie/periods/${id}`).then(({ data }) => setPeriod(data.data));
        api.get('/employees', { params: { status: 'actif', per_page: 500 } }).then(({ data }) => setEmployees(data.data));
        api.get('/paie/items', { params: { all: 0 } }).then(({ data }) =>
            setItems(data.data.filter((i) => i.code !== 'BASE' && !['CNAPS_EMP', 'OSTIE_EMP', 'IRSA'].includes(i.code)))
        );
        loadVariables();
    }, [id]);

    function loadVariables() {
        api.get(`/paie/periods/${id}/variables`).then(({ data }) => setVariables(data.data));
    }

    async function handleAdd(e) {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        setError('');
        try {
            await api.post(`/paie/periods/${id}/variables`, {
                variables: [{ employee_id: +form.employee_id, pay_item_id: +form.pay_item_id, amount: +form.amount, notes: form.notes || null }],
            });
            setMessage('Élément enregistré.');
            setForm({ employee_id: '', pay_item_id: '', amount: '', notes: '' });
            loadVariables();
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setErrors(ve); } else { setError(errorMessage(err)); }
        } finally {
            setBusy(false);
        }
    }

    async function handleDelete(varId) {
        if (!confirm('Supprimer cet élément ?')) { return; }
        try {
            await api.delete(`/paie/periods/${id}/variables/${varId}`);
            loadVariables();
        } catch (err) {
            setError(errorMessage(err));
        }
    }

    const isLocked = period && !['ouverte', 'calculee'].includes(period.status);

    return (
        <div className="flex flex-col gap-6">
            <div>
                <h1 className="text-xl font-semibold">Éléments variables</h1>
                {period && (
                    <p className="mt-1 text-sm text-slate-500">{MONTHS[period.month - 1]} {period.year}</p>
                )}
            </div>

            <Alert type="success">{message}</Alert>
            <Alert>{error}</Alert>

            {!isLocked && (
                <form onSubmit={handleAdd} className="rounded-lg border border-slate-200 p-4 grid gap-4 sm:grid-cols-4">
                    <div>
                        <label className="label">Employé</label>
                        <select className="input" value={form.employee_id} onChange={(e) => setForm({ ...form, employee_id: e.target.value })} required>
                            <option value="">— Choisir —</option>
                            {employees.map((emp) => (
                                <option key={emp.id} value={emp.id}>{emp.prenom} {emp.nom} ({emp.matricule})</option>
                            ))}
                        </select>
                        {errors['variables.0.employee_id'] && <p className="text-xs text-red-500">{errors['variables.0.employee_id']}</p>}
                    </div>
                    <div>
                        <label className="label">Rubrique</label>
                        <select className="input" value={form.pay_item_id} onChange={(e) => setForm({ ...form, pay_item_id: e.target.value })} required>
                            <option value="">— Choisir —</option>
                            {items.map((item) => (
                                <option key={item.id} value={item.id}>[{item.type === 'gain' ? '+' : '-'}] {item.name}</option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label className="label">Montant (Ar)</label>
                        <input type="number" className="input" min={0} value={form.amount}
                            onChange={(e) => setForm({ ...form, amount: e.target.value })} required />
                    </div>
                    <div className="flex items-end">
                        <Button type="submit" disabled={busy}>Ajouter</Button>
                    </div>
                </form>
            )}

            <div className="overflow-x-auto rounded-lg border border-slate-200">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th className="px-4 py-2 text-left">Employé</th>
                            <th className="px-4 py-2 text-left">Rubrique</th>
                            <th className="px-4 py-2 text-center">Type</th>
                            <th className="px-4 py-2 text-right">Montant</th>
                            <th className="px-4 py-2 text-left">Note</th>
                            {!isLocked && <th className="px-4 py-2"></th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {variables.map((v) => (
                            <tr key={v.id}>
                                <td className="px-4 py-2">{v.employee?.prenom} {v.employee?.nom}</td>
                                <td className="px-4 py-2">{v.item?.name}</td>
                                <td className="px-4 py-2 text-center">
                                    <span className={`rounded px-2 py-0.5 text-xs ${v.item?.type === 'gain' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}>
                                        {v.item?.type === 'gain' ? 'Gain' : 'Retenue'}
                                    </span>
                                </td>
                                <td className="px-4 py-2 text-right font-medium">
                                    {new Intl.NumberFormat('fr-MG').format(v.amount)} Ar
                                </td>
                                <td className="px-4 py-2 text-slate-500">{v.notes ?? '—'}</td>
                                {!isLocked && (
                                    <td className="px-4 py-2">
                                        <button onClick={() => handleDelete(v.id)} className="text-xs text-red-500 hover:text-red-700">Suppr.</button>
                                    </td>
                                )}
                            </tr>
                        ))}
                        {variables.length === 0 && (
                            <tr><td colSpan={6} className="px-4 py-6 text-center text-slate-400">Aucun élément variable.</td></tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
