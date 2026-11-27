import { useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const CONFIG_LABELS = {
    cnaps_employee_rate: 'Part salariale CNaPS',
    cnaps_employer_rate: 'Part patronale CNaPS',
    ostie_employee_rate: 'Part salariale OSTIE',
    ostie_employer_rate: 'Part patronale OSTIE',
    fmfp_employer_rate: 'Part patronale FMFP',
    cotisation_ceiling_coeff: 'Plafond cotisation (× SMIG)',
    salary_minimum: 'SMIG mensuel (Ar)',
    irsa_minimum: 'IRSA minimum de perception (Ar/mois)',
    irsa_charge_reduction: 'Réduction IRSA par personne à charge (Ar/mois)',
};

const RATE_KEYS = ['cnaps_employee_rate', 'cnaps_employer_rate', 'ostie_employee_rate', 'ostie_employer_rate', 'fmfp_employer_rate'];

function formatValue(key, value) {
    if (RATE_KEYS.includes(key)) {
        return `${(parseFloat(value) * 100).toFixed(2)} %`;
    }
    return new Intl.NumberFormat('fr-MG').format(value) + ' Ar';
}

export default function PayTaxSettings() {
    const [configs, setConfigs] = useState({});
    const [brackets, setBrackets] = useState({});
    const [configForm, setConfigForm] = useState({ key: '', label: '', value: '', effective_from: '' });
    const [irsaForm, setIrsaForm] = useState({ effective_from: '', brackets: [{ min_amount: 0, max_amount: '', rate: '' }] });
    const [configErrors, setConfigErrors] = useState({});
    const [irsaErrors, setIrsaErrors] = useState({});
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        loadConfigs();
        loadBrackets();
    }, []);

    function loadConfigs() {
        api.get('/paie/configs').then(({ data }) => setConfigs(data.data));
    }

    function loadBrackets() {
        api.get('/paie/irsa-brackets').then(({ data }) => setBrackets(data.data));
    }

    async function handleConfigSubmit(e) {
        e.preventDefault();
        setBusy(true);
        setConfigErrors({});
        setError('');
        try {
            await api.post('/paie/configs', configForm);
            setMessage('Paramètre enregistré.');
            setConfigForm({ key: '', label: '', value: '', effective_from: '' });
            loadConfigs();
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setConfigErrors(ve); } else { setError(errorMessage(err)); }
        } finally {
            setBusy(false);
        }
    }

    async function handleIrsaSubmit(e) {
        e.preventDefault();
        setBusy(true);
        setIrsaErrors({});
        setError('');
        try {
            const payload = {
                effective_from: irsaForm.effective_from,
                brackets: irsaForm.brackets.map((b) => ({
                    min_amount: parseInt(b.min_amount, 10),
                    max_amount: b.max_amount !== '' ? parseInt(b.max_amount, 10) : null,
                    rate: parseFloat(b.rate),
                })),
            };
            await api.post('/paie/irsa-brackets', payload);
            setMessage('Barème IRSA enregistré.');
            setIrsaForm({ effective_from: '', brackets: [{ min_amount: 0, max_amount: '', rate: '' }] });
            loadBrackets();
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setIrsaErrors(ve); } else { setError(errorMessage(err)); }
        } finally {
            setBusy(false);
        }
    }

    function addBracket() {
        setIrsaForm((f) => ({ ...f, brackets: [...f.brackets, { min_amount: '', max_amount: '', rate: '' }] }));
    }

    function removeBracket(i) {
        setIrsaForm((f) => ({ ...f, brackets: f.brackets.filter((_, idx) => idx !== i) }));
    }

    function updateBracket(i, field, value) {
        setIrsaForm((f) => {
            const brackets = [...f.brackets];
            brackets[i] = { ...brackets[i], [field]: value };
            return { ...f, brackets };
        });
    }

    const bracketDates = Object.keys(brackets).sort().reverse();

    return (
        <div className="flex flex-col gap-8">
            <h1 className="text-xl font-semibold">Taux légaux et barème IRSA</h1>

            <Alert type="success">{message}</Alert>
            <Alert>{error}</Alert>

            {/* Taux en vigueur */}
            <section>
                <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Paramètres en vigueur</h2>
                <div className="overflow-x-auto rounded-lg border border-slate-200">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-4 py-2 text-left">Paramètre</th>
                                <th className="px-4 py-2 text-left">Valeur actuelle</th>
                                <th className="px-4 py-2 text-left">Depuis</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {Object.entries(configs).map(([key, versions]) => {
                                const current = versions[0];
                                return (
                                    <tr key={key}>
                                        <td className="px-4 py-2">{current?.label ?? CONFIG_LABELS[key] ?? key}</td>
                                        <td className="px-4 py-2 font-medium">{current ? formatValue(key, current.value) : '—'}</td>
                                        <td className="px-4 py-2 text-slate-500">{current?.effective_from ?? '—'}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Nouveau paramètre */}
            <section className="rounded-lg border border-slate-200 p-4">
                <h2 className="mb-4 font-semibold">Nouveau taux / paramètre (avec date d'effet)</h2>
                <form onSubmit={handleConfigSubmit} className="grid gap-4 sm:grid-cols-2">
                    <Field as="select" label="Paramètre" name="key" value={configForm.key}
                        onChange={(e) => {
                            const key = e.target.value;
                            setConfigForm({ ...configForm, key, label: CONFIG_LABELS[key] ?? '' });
                        }} error={configErrors.key}>
                        <option value="">— Choisir —</option>
                        {Object.entries(CONFIG_LABELS).map(([k, l]) => (
                            <option key={k} value={k}>{l}</option>
                        ))}
                    </Field>
                    <Field label="Valeur (taux en décimal : 0.01 = 1 %, montant en Ar)" name="value"
                        type="number" step="any" value={configForm.value}
                        onChange={(e) => setConfigForm({ ...configForm, value: e.target.value })} required error={configErrors.value} />
                    <Field label="Date d'effet" name="effective_from_config" type="date" value={configForm.effective_from}
                        onChange={(e) => setConfigForm({ ...configForm, effective_from: e.target.value })} required error={configErrors.effective_from} />
                    <div className="flex items-end">
                        <Button type="submit" disabled={busy || !configForm.key}>Enregistrer</Button>
                    </div>
                </form>
            </section>

            {/* Barème IRSA en vigueur */}
            {bracketDates.length > 0 && (
                <section>
                    <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">
                        Barème IRSA — {bracketDates[0]}
                    </h2>
                    <div className="overflow-x-auto rounded-lg border border-slate-200">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-2 text-right">De (Ar)</th>
                                    <th className="px-4 py-2 text-right">À (Ar)</th>
                                    <th className="px-4 py-2 text-right">Taux</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {(brackets[bracketDates[0]] ?? []).map((b) => (
                                    <tr key={b.id}>
                                        <td className="px-4 py-2 text-right">{new Intl.NumberFormat('fr-MG').format(b.min_amount)}</td>
                                        <td className="px-4 py-2 text-right">{b.max_amount ? new Intl.NumberFormat('fr-MG').format(b.max_amount) : 'Sans limite'}</td>
                                        <td className="px-4 py-2 text-right font-medium">{(parseFloat(b.rate) * 100).toFixed(0)} %</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {/* Nouveau barème IRSA */}
            <section className="rounded-lg border border-slate-200 p-4">
                <h2 className="mb-4 font-semibold">Nouveau barème IRSA (avec date d'effet)</h2>
                <form onSubmit={handleIrsaSubmit} className="flex flex-col gap-4">
                    <Field label="Date d'effet" name="effective_from_irsa" type="date" value={irsaForm.effective_from}
                        onChange={(e) => setIrsaForm({ ...irsaForm, effective_from: e.target.value })} required error={irsaErrors.effective_from} />

                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-3 py-2 text-left">De (Ar)</th>
                                    <th className="px-3 py-2 text-left">À (Ar, vide = sans limite)</th>
                                    <th className="px-3 py-2 text-left">Taux (ex: 0.05)</th>
                                    <th className="px-3 py-2"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {irsaForm.brackets.map((b, i) => (
                                    <tr key={i}>
                                        <td className="px-2 py-1">
                                            <input type="number" className="input w-32" min={0} value={b.min_amount}
                                                onChange={(e) => updateBracket(i, 'min_amount', e.target.value)} required />
                                        </td>
                                        <td className="px-2 py-1">
                                            <input type="number" className="input w-32" min={0} value={b.max_amount}
                                                onChange={(e) => updateBracket(i, 'max_amount', e.target.value)} />
                                        </td>
                                        <td className="px-2 py-1">
                                            <input type="number" className="input w-24" step="0.01" min={0} max={1} value={b.rate}
                                                onChange={(e) => updateBracket(i, 'rate', e.target.value)} required />
                                        </td>
                                        <td className="px-2 py-1">
                                            {irsaForm.brackets.length > 1 && (
                                                <button type="button" onClick={() => removeBracket(i)} className="text-red-500 hover:text-red-700 text-xs">Suppr.</button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="secondary" onClick={addBracket}>+ Tranche</Button>
                        <Button type="submit" disabled={busy}>Enregistrer le barème</Button>
                    </div>
                </form>
            </section>
        </div>
    );
}
