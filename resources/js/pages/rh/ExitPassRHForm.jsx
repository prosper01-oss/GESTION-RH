import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import EmployeePicker from '../../components/EmployeePicker';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const emptyForm = { departure_at: '', expected_return_at: '', destination: '', reason: '' };

/**
 * Formulaire RH : créer un billet de sortie pour n'importe quel agent.
 */
export default function ExitPassRHForm() {
    const navigate = useNavigate();
    const [employee, setEmployee] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');
    const [submitting, setSubmitting] = useState(false);

    async function handleSubmit(event) {
        event.preventDefault();
        if (!employee) {
            setErrors({ employee_id: 'Veuillez sélectionner un agent.' });
            return;
        }
        setSubmitting(true);
        setErrors({});
        setMessage('');
        try {
            const { data } = await api.post('/exit-passes', { ...form, employee_id: employee.id });
            const requestId = data.data.id;
            await api.post(`/requests/${requestId}/submit`);
            navigate(`/demandes/${requestId}`);
        } catch (error) {
            const fieldErrors = validationErrors(error);
            setErrors(fieldErrors);
            setMessage(Object.values(fieldErrors)[0] ?? errorMessage(error));
        } finally {
            setSubmitting(false);
        }
    }

    const update = (event) => setForm({ ...form, [event.target.name]: event.target.value });

    return (
        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
            <Link to="/rh/demandes" className="text-sm text-sky-700 hover:underline">
                ← Demandes RH
            </Link>
            <h1 className="text-xl font-semibold">Nouveau billet de sortie — RH</h1>
            <Alert>{message}</Alert>

            <section className="grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-2">
                <div className="sm:col-span-2">
                    <EmployeePicker
                        label="Agent"
                        value={employee}
                        onChange={(emp) => { setEmployee(emp); setErrors((prev) => ({ ...prev, employee_id: undefined })); }}
                        error={errors.employee_id}
                    />
                </div>
                <Field label="Départ" name="departure_at" type="datetime-local" required value={form.departure_at} onChange={update} error={errors.departure_at} />
                <Field label="Retour prévu" name="expected_return_at" type="datetime-local" required min={form.departure_at || undefined} value={form.expected_return_at} onChange={update} error={errors.expected_return_at} />
                <div className="sm:col-span-2">
                    <Field label="Destination" name="destination" required value={form.destination} onChange={update} error={errors.destination} />
                </div>
                <div className="sm:col-span-2">
                    <Field label="Motif" name="reason" as="textarea" rows={3} required value={form.reason} onChange={update} error={errors.reason} />
                </div>
            </section>

            <div className="flex gap-3">
                <Button type="submit" disabled={submitting || !employee}>
                    {submitting ? 'Enregistrement…' : 'Soumettre la demande'}
                </Button>
                <Button variant="secondary" onClick={() => navigate('/rh/demandes')}>
                    Annuler
                </Button>
            </div>
            <p className="text-xs text-slate-500">La demande est directement soumise au nom de l'agent sélectionné.</p>
        </form>
    );
}
