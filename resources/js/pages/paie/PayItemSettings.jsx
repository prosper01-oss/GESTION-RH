import { useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import { EditButton } from '../../components/IconButton';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const emptyForm = {
    code: '',
    name: '',
    type: 'gain',
    is_cnaps_base: true,
    is_irsa_base: true,
    is_capped: false,
    is_active: true,
    display_order: 0,
};

export default function PayItemSettings() {
    const [items, setItems] = useState([]);
    const [form, setForm] = useState(emptyForm);
    const [editing, setEditing] = useState(null);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [showAll, setShowAll] = useState(false);

    useEffect(() => {
        load();
    }, [showAll]);

    function load() {
        api.get('/paie/items', { params: { all: showAll ? 1 : 0 } }).then(({ data }) => setItems(data.data));
    }

    function startEdit(item) {
        setEditing(item.id);
        setForm({
            code: item.code,
            name: item.name,
            type: item.type,
            is_cnaps_base: item.is_cnaps_base,
            is_irsa_base: item.is_irsa_base,
            is_capped: item.is_capped,
            is_active: item.is_active,
            display_order: item.display_order,
        });
        setErrors({});
        setMessage('');
        setError('');
    }

    function reset() {
        setEditing(null);
        setForm(emptyForm);
        setErrors({});
    }

    async function handleSubmit(e) {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        setError('');
        try {
            if (editing) {
                await api.put(`/paie/items/${editing}`, form);
                setMessage('Rubrique mise à jour.');
            } else {
                await api.post('/paie/items', form);
                setMessage('Rubrique créée.');
            }
            reset();
            load();
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) {
                setErrors(ve);
            } else {
                setError(errorMessage(err));
            }
        } finally {
            setBusy(false);
        }
    }

    const gains = items.filter((i) => i.type === 'gain');
    const retenues = items.filter((i) => i.type === 'retenue');

    return (
        <div className="flex flex-col gap-6">
            <div className="flex items-center justify-between">
                <h1 className="text-xl font-semibold">Rubriques de paie</h1>
                <label className="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" checked={showAll} onChange={(e) => setShowAll(e.target.checked)} />
                    Afficher les inactives
                </label>
            </div>

            <Alert type="success">{message}</Alert>
            <Alert>{error}</Alert>

            {['gain', 'retenue'].map((type) => (
                <section key={type}>
                    <h2 className="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">
                        {type === 'gain' ? 'Gains' : 'Retenues'}
                    </h2>
                    <div className="overflow-x-auto rounded-lg border border-slate-200">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-2 text-left">Code</th>
                                    <th className="px-4 py-2 text-left">Nom</th>
                                    <th className="px-3 py-2 text-center">Base CNaPS</th>
                                    <th className="px-3 py-2 text-center">Base IRSA</th>
                                    <th className="px-3 py-2 text-center">Plafonnée</th>
                                    <th className="px-3 py-2 text-center">Ordre</th>
                                    <th className="px-3 py-2 text-center">Actif</th>
                                    <th className="px-3 py-2"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {(type === 'gain' ? gains : retenues).map((item) => (
                                    <tr key={item.id} className={item.is_active ? '' : 'opacity-50'}>
                                        <td className="px-4 py-2 font-mono text-xs">{item.code}</td>
                                        <td className="px-4 py-2">
                                            {item.name}
                                            {item.is_system && <span className="ml-1 text-xs text-slate-400">(système)</span>}
                                        </td>
                                        <td className="px-3 py-2 text-center">{item.is_cnaps_base ? '✓' : '—'}</td>
                                        <td className="px-3 py-2 text-center">{item.is_irsa_base ? '✓' : '—'}</td>
                                        <td className="px-3 py-2 text-center">{item.is_capped ? '✓' : '—'}</td>
                                        <td className="px-3 py-2 text-center">{item.display_order}</td>
                                        <td className="px-3 py-2 text-center">{item.is_active ? '✓' : '✗'}</td>
                                        <td className="px-3 py-2">
                                            {!item.is_system && (
                                                <EditButton onClick={() => startEdit(item)} />
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            ))}

            <section className="rounded-lg border border-slate-200 p-4">
                <h2 className="mb-4 font-semibold">{editing ? 'Modifier la rubrique' : 'Nouvelle rubrique'}</h2>
                <form onSubmit={handleSubmit} className="grid gap-4 sm:grid-cols-2">
                    <Field label="Code (majuscules, sans espace)" name="code" value={form.code}
                        onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase().replace(/[^A-Z0-9_]/g, '') })}
                        placeholder="EX: PRIME_ASSIDUITÉ → PRIME_ASSIDUITE" required error={errors.code} />
                    <Field label="Nom" name="name" value={form.name}
                        onChange={(e) => setForm({ ...form, name: e.target.value })} required error={errors.name} />
                    <Field as="select" label="Type" name="type" value={form.type}
                        onChange={(e) => setForm({ ...form, type: e.target.value })} error={errors.type}>
                        <option value="gain">Gain</option>
                        <option value="retenue">Retenue</option>
                    </Field>
                    <Field label="Ordre d'affichage" name="display_order" type="number" min={0}
                        value={form.display_order} onChange={(e) => setForm({ ...form, display_order: +e.target.value })}
                        error={errors.display_order} />

                    <div className="col-span-full flex flex-wrap gap-4 text-sm">
                        {[
                            ['is_cnaps_base', 'Base cotisation CNaPS/OSTIE'],
                            ['is_irsa_base', 'Imposable IRSA'],
                            ['is_capped', 'Soumise au plafond'],
                            ['is_active', 'Active'],
                        ].map(([key, label]) => (
                            <label key={key} className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={form[key]}
                                    onChange={(e) => setForm({ ...form, [key]: e.target.checked })}
                                />
                                {label}
                            </label>
                        ))}
                    </div>

                    <div className="col-span-full flex gap-2">
                        <Button type="submit" disabled={busy}>{editing ? 'Enregistrer' : 'Créer'}</Button>
                        {editing && <Button type="button" variant="secondary" onClick={reset}>Annuler</Button>}
                    </div>
                </form>
            </section>
        </div>
    );
}
