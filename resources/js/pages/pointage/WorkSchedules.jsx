import { useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import EmployeePicker from '../../components/EmployeePicker';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const emptySchedule = { name: '', morning_start: '08:00', morning_end: '12:00', afternoon_start: '15:00', afternoon_end: '17:30', late_tolerance_minutes: 10, is_default: false };

function hoursLabel(schedule) {
    const morning = `${schedule.morning_start} – ${schedule.morning_end}`;

    return schedule.afternoon_start ? `${morning} / ${schedule.afternoon_start} – ${schedule.afternoon_end}` : `${morning} (journée continue)`;
}

function ScheduleForm({ initial, onSaved, onCancel }) {
    const [form, setForm] = useState({ ...initial, continuous: initial.id ? !initial.afternoon_start : false });
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');

    function set(field, value) {
        setForm({ ...form, [field]: value });
    }

    async function submit(event) {
        event.preventDefault();
        setErrors({});
        setMessage('');
        const payload = {
            name: form.name,
            morning_start: form.morning_start,
            morning_end: form.morning_end,
            afternoon_start: form.continuous ? null : form.afternoon_start,
            afternoon_end: form.continuous ? null : form.afternoon_end,
            late_tolerance_minutes: Number(form.late_tolerance_minutes),
            is_default: form.is_default,
        };
        try {
            if (form.id) {
                await api.put(`/pointage/work-schedules/${form.id}`, payload);
            } else {
                await api.post('/pointage/work-schedules', payload);
            }
            onSaved();
        } catch (error) {
            setErrors(validationErrors(error));
            if (error.response?.status !== 422) {
                setMessage(errorMessage(error));
            }
        }
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-4 rounded-lg border border-slate-200 bg-white p-4">
            <Alert>{message}</Alert>
            <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
                <Field label="Nom du profil" name="name" required value={form.name} onChange={(e) => set('name', e.target.value)} error={errors.name} />
                <Field label="Tolérance de retard (min)" name="late_tolerance_minutes" type="number" min="0" max="120" required value={form.late_tolerance_minutes} onChange={(e) => set('late_tolerance_minutes', e.target.value)} error={errors.late_tolerance_minutes} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={form.continuous ? 'Entrée' : 'Entrée du matin'} name="morning_start" type="time" required value={form.morning_start} onChange={(e) => set('morning_start', e.target.value)} error={errors.morning_start} />
                <Field label={form.continuous ? 'Sortie' : 'Sortie de midi'} name="morning_end" type="time" required value={form.morning_end} onChange={(e) => set('morning_end', e.target.value)} error={errors.morning_end} />
                {!form.continuous && (
                    <>
                        <Field label="Entrée de l'après-midi" name="afternoon_start" type="time" required value={form.afternoon_start ?? ''} onChange={(e) => set('afternoon_start', e.target.value)} error={errors.afternoon_start} />
                        <Field label="Sortie du soir" name="afternoon_end" type="time" required value={form.afternoon_end ?? ''} onChange={(e) => set('afternoon_end', e.target.value)} error={errors.afternoon_end} />
                    </>
                )}
            </div>
            <div className="flex flex-wrap gap-6 text-sm">
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.continuous} onChange={(e) => setForm({ ...form, continuous: e.target.checked, afternoon_start: form.afternoon_start || '15:00', afternoon_end: form.afternoon_end || '17:30' })} />
                    Journée continue (deux pointages par jour)
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.is_default} disabled={initial.is_default} onChange={(e) => set('is_default', e.target.checked)} />
                    Profil par défaut (agents sans profil affecté)
                </label>
            </div>
            <div className="flex justify-end gap-2">
                <Button variant="secondary" onClick={onCancel}>
                    Annuler
                </Button>
                <Button type="submit">Enregistrer</Button>
            </div>
        </form>
    );
}

export default function WorkSchedules() {
    const [schedules, setSchedules] = useState([]);
    const [departments, setDepartments] = useState([]);
    const [editing, setEditing] = useState(null);
    const [assign, setAssign] = useState({ scheduleId: '', departmentId: '', employee: null });
    const [message, setMessage] = useState({ type: 'error', text: '' });

    function load() {
        api.get('/pointage/work-schedules')
            .then(({ data }) => setSchedules(data.data))
            .catch((error) => setMessage({ type: 'error', text: errorMessage(error) }));
    }

    useEffect(() => {
        load();
        api.get('/departments').then(({ data }) => setDepartments(data.data));
    }, []);

    async function submitAssign(event) {
        event.preventDefault();
        if (!assign.scheduleId || (!assign.departmentId && !assign.employee)) {
            setMessage({ type: 'error', text: 'Choisissez un profil, puis un service ou un agent.' });
            return;
        }
        try {
            const payload = assign.employee ? { employee_ids: [assign.employee.id] } : { department_id: Number(assign.departmentId) };
            const { data } = await api.post(`/pointage/work-schedules/${assign.scheduleId}/assign`, payload);
            setMessage({ type: 'success', text: data.message });
            setAssign({ ...assign, departmentId: '', employee: null });
            load();
        } catch (error) {
            setMessage({ type: 'error', text: errorMessage(error) });
        }
    }

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Profils d'horaire</h1>
                {!editing && <Button onClick={() => setEditing(emptySchedule)}>Nouveau profil</Button>}
            </div>
            <Alert type={message.type}>{message.text}</Alert>

            {editing && (
                <ScheduleForm
                    key={editing.id ?? 'new'}
                    initial={editing}
                    onCancel={() => setEditing(null)}
                    onSaved={() => {
                        setEditing(null);
                        setMessage({ type: 'success', text: 'Profil enregistré.' });
                        load();
                    }}
                />
            )}

            <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
                {schedules.map((schedule) => (
                    <li key={schedule.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div>
                            <p className="font-medium">
                                {schedule.name}
                                {schedule.is_default && <span className="ml-2 rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700 ring-1 ring-sky-600/20 ring-inset">par défaut</span>}
                            </p>
                            <p className="text-slate-600">{hoursLabel(schedule)}</p>
                            <p className="text-xs text-slate-500">
                                Tolérance {schedule.late_tolerance_minutes} min · {schedule.employees_count} agent(s) affecté(s)
                            </p>
                        </div>
                        <button type="button" className="text-sky-700 hover:underline" onClick={() => setEditing(schedule)}>
                            Modifier
                        </button>
                    </li>
                ))}
            </ul>

            <form onSubmit={submitAssign} className="flex flex-col gap-4 rounded-lg border border-slate-200 bg-white p-4">
                <h2 className="font-semibold">Affecter un profil</h2>
                <p className="text-sm text-slate-600">Affectez un profil à tout un service (ex. : Laboratoire), ou à un agent précis selon sa fonction.</p>
                <div className="grid gap-4 md:grid-cols-3 md:items-end">
                    <Field label="Profil" name="schedule" as="select" value={assign.scheduleId} onChange={(e) => setAssign({ ...assign, scheduleId: e.target.value })}>
                        <option value="">Choisir…</option>
                        {schedules.map((schedule) => (
                            <option key={schedule.id} value={schedule.id}>
                                {schedule.name}
                            </option>
                        ))}
                    </Field>
                    <Field label="Tout un service" name="department" as="select" value={assign.departmentId} disabled={assign.employee !== null} onChange={(e) => setAssign({ ...assign, departmentId: e.target.value })}>
                        <option value="">—</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </Field>
                    <EmployeePicker label="Ou un agent" required={false} endpoint="/pointage/employees" value={assign.employee} onChange={(employee) => setAssign({ ...assign, employee, departmentId: '' })} />
                </div>
                <div className="flex justify-end">
                    <Button type="submit">Affecter</Button>
                </div>
            </form>
        </div>
    );
}
