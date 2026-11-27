import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field from '../../components/Field';
import Modal from '../../components/Modal';
import StatTile from '../../components/StatTile';
import { useAuth } from '../../hooks/useAuth';
import api, { errorMessage, validationErrors } from '../../services/api';
import { formatDateTime } from '../../services/labels';
import { DayStatusPill, formatMinutes, isoDate } from '../../services/pointage';

function monthRange(month) {
    const [year, monthIndex] = month.split('-').map(Number);
    const first = new Date(year, monthIndex - 1, 1);
    const last = new Date(year, monthIndex, 0);
    const today = new Date();

    return { from: isoDate(first), to: isoDate(last > today ? today : last) };
}

function weekday(date) {
    return new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'short', day: '2-digit', month: '2-digit' });
}

function correctionDetail(correction) {
    const describe = (values) => (values ? `${values.type === 'entree' ? 'Entrée' : 'Sortie'} ${values.recorded_at}` : '');
    if (correction.action === 'modification') {
        return `${describe(correction.old_values)} → ${describe(correction.new_values)}`;
    }

    return describe(correction.new_values ?? correction.old_values);
}

export default function EmployeeAttendance() {
    const { id } = useParams();
    const { can } = useAuth();
    const canCorrect = can('pointage.corriger');
    const [month, setMonth] = useState(isoDate(new Date()).slice(0, 7));
    const [result, setResult] = useState(null);
    const [corrections, setCorrections] = useState([]);
    const [message, setMessage] = useState({ type: 'error', text: '' });
    const [editing, setEditing] = useState(null);
    const [errors, setErrors] = useState({});

    const load = useCallback(() => {
        api.get(`/pointage/employees/${id}/days`, { params: monthRange(month) })
            .then(({ data }) => setResult(data))
            .catch((error) => setMessage({ type: 'error', text: errorMessage(error) }));
        api.get(`/pointage/employees/${id}/corrections`).then(({ data }) => setCorrections(data.data));
    }, [id, month]);

    useEffect(load, [load]);

    async function submit(event) {
        event.preventDefault();
        setErrors({});
        try {
            if (editing.mode === 'cancel') {
                await api.delete(`/pointage/attendances/${editing.attendance.id}`, { data: { reason: editing.reason } });
            } else if (editing.mode === 'edit') {
                await api.put(`/pointage/attendances/${editing.attendance.id}`, { recorded_at: editing.recorded_at, type: editing.type, reason: editing.reason });
            } else {
                await api.post('/pointage/attendances', { employee_id: Number(id), recorded_at: editing.recorded_at, type: editing.type, reason: editing.reason });
            }
            setEditing(null);
            setMessage({ type: 'success', text: 'Correction enregistrée.' });
            load();
        } catch (error) {
            setErrors(validationErrors(error));
            if (error.response?.status !== 422) {
                setMessage({ type: 'error', text: errorMessage(error) });
                setEditing(null);
            }
        }
    }

    const totals = result?.totals;
    const employee = result?.employee;
    const titles = { edit: 'Corriger le pointage', cancel: 'Annuler le pointage', add: 'Ajouter un pointage oublié' };

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <Link to="/pointage/presences" className="text-sm text-sky-700 hover:underline">
                        ← Présence journalière
                    </Link>
                    <h1 className="text-xl font-semibold">{employee ? `${employee.nom.toUpperCase()} ${employee.prenom}` : 'Agent'}</h1>
                    {employee && <p className="text-sm text-slate-500">Matricule {employee.matricule}</p>}
                </div>
                <input type="month" aria-label="Mois" value={month} max={isoDate(new Date()).slice(0, 7)} onChange={(event) => event.target.value && setMonth(event.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" />
            </div>
            <Alert type={message.type}>{message.text}</Alert>

            {totals && (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <StatTile label="Heures travaillées" value={formatMinutes(totals.worked_minutes)} hint={`prévues : ${formatMinutes(totals.expected_minutes)}`} />
                    <StatTile label="Retards" value={totals.late_days} hint={formatMinutes(totals.late_minutes)} />
                    <StatTile label="Absences" value={totals.absent_days} hint="jour(s)" />
                    <StatTile label="Incomplets" value={totals.incomplete_days} hint="jour(s)" />
                    <StatTile label="Départs anticipés" value={formatMinutes(totals.early_departure_minutes)} />
                    <StatTile label="Heures sup." value={formatMinutes(totals.overtime_minutes)} />
                </div>
            )}

            <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="px-3 py-2">Jour</th>
                            <th className="px-3 py-2">Pointages</th>
                            <th className="px-3 py-2">Retard</th>
                            <th className="px-3 py-2">Départ anticipé</th>
                            <th className="px-3 py-2">Heures sup.</th>
                            <th className="px-3 py-2">Travaillé</th>
                            <th className="px-3 py-2">Situation</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {result?.data
                            .slice()
                            .reverse()
                            .map((day) => (
                                <tr key={day.date} className={day.is_working_day ? '' : 'bg-slate-50 text-slate-500'}>
                                    <td className="px-3 py-2 whitespace-nowrap capitalize">{weekday(day.date)}</td>
                                    <td className="px-3 py-2">
                                        <div className="flex flex-wrap items-center gap-1">
                                            {day.attendances.map((attendance) =>
                                                canCorrect ? (
                                                    <button
                                                        key={attendance.id}
                                                        type="button"
                                                        title="Corriger ou annuler ce pointage"
                                                        onClick={() => setEditing({ mode: 'edit', attendance, recorded_at: attendance.recorded_at, type: attendance.type, reason: '' })}
                                                        className={`rounded px-1.5 py-0.5 font-mono text-xs ring-1 ring-inset hover:bg-slate-100 ${attendance.type === 'entree' ? 'text-emerald-700 ring-emerald-600/30' : 'text-sky-700 ring-sky-600/30'}`}
                                                    >
                                                        {attendance.type === 'entree' ? '↓' : '↑'}
                                                        {attendance.time}
                                                        {attendance.mode === 'manuel' && '*'}
                                                        {attendance.corrected && '✎'}
                                                    </button>
                                                ) : (
                                                    <span key={attendance.id} className={`font-mono text-xs ${attendance.type === 'entree' ? 'text-emerald-700' : 'text-sky-700'}`}>
                                                        {attendance.type === 'entree' ? '↓' : '↑'}
                                                        {attendance.time}
                                                        {attendance.mode === 'manuel' && '*'}
                                                    </span>
                                                ),
                                            )}
                                            {canCorrect && (
                                                <button type="button" title="Ajouter un pointage oublié" onClick={() => setEditing({ mode: 'add', recorded_at: `${day.date}T08:00`, type: 'entree', reason: '' })} className="rounded px-1.5 py-0.5 text-xs text-slate-500 ring-1 ring-slate-300 ring-inset hover:bg-slate-100">
                                                    + ajouter
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                    <td className="px-3 py-2">{formatMinutes(day.late_minutes)}</td>
                                    <td className="px-3 py-2">{formatMinutes(day.early_departure_minutes)}</td>
                                    <td className="px-3 py-2">
                                        {formatMinutes(day.overtime_minutes)}
                                        {day.overtime_status && <span className="ml-1 text-xs text-slate-500">({day.overtime_status === 'en_attente' ? 'à valider' : day.overtime_status === 'validee' ? 'validées' : 'refusées'})</span>}
                                    </td>
                                    <td className="px-3 py-2">{formatMinutes(day.worked_minutes)}</td>
                                    <td className="px-3 py-2">
                                        <DayStatusPill day={day} />
                                        {day.justification && <p className="mt-1 text-xs text-slate-500">{day.justification}</p>}
                                    </td>
                                </tr>
                            ))}
                    </tbody>
                </table>
            </div>
            <p className="text-xs text-slate-500">↓ entrée · ↑ sortie · * saisie manuelle · ✎ corrigé</p>

            {corrections.length > 0 && (
                <section className="rounded-lg border border-slate-200 bg-white">
                    <h2 className="border-b border-slate-200 px-4 py-3 text-sm font-semibold">Historique des corrections</h2>
                    <ul className="divide-y divide-slate-100 text-sm">
                        {corrections.map((correction) => (
                            <li key={correction.id} className="px-4 py-2">
                                <p>
                                    <strong>{correction.action_label}</strong> · <span className="font-mono text-xs">{correctionDetail(correction)}</span>
                                </p>
                                <p className="text-xs text-slate-500">
                                    {formatDateTime(correction.created_at)} par {correction.author ?? '—'} · Motif : {correction.reason}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <Modal
                open={editing !== null}
                onClose={() => setEditing(null)}
                title={editing ? titles[editing.mode] : ''}
                footer={
                    <>
                        {editing?.mode === 'edit' && (
                            <Button variant="danger" className="mr-auto" onClick={() => setEditing({ ...editing, mode: 'cancel' })}>
                                Annuler ce pointage…
                            </Button>
                        )}
                        <Button variant="secondary" onClick={() => setEditing(null)}>
                            Fermer
                        </Button>
                        <Button type="submit" form="correction-form" variant={editing?.mode === 'cancel' ? 'danger' : 'primary'}>
                            {editing?.mode === 'cancel' ? "Confirmer l'annulation" : 'Enregistrer'}
                        </Button>
                    </>
                }
            >
                {editing && (
                    <form id="correction-form" onSubmit={submit} className="flex flex-col gap-4">
                        {editing.mode === 'cancel' ? (
                            <Alert type="warning">Le pointage sera écarté des calculs mais restera visible dans l'historique des corrections.</Alert>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label="Date et heure" name="recorded_at" type="datetime-local" required value={editing.recorded_at} onChange={(event) => setEditing({ ...editing, recorded_at: event.target.value })} error={errors.recorded_at} />
                                <Field label="Type" name="type" as="select" value={editing.type} onChange={(event) => setEditing({ ...editing, type: event.target.value })} error={errors.type}>
                                    <option value="entree">Entrée</option>
                                    <option value="sortie">Sortie</option>
                                </Field>
                            </div>
                        )}
                        <Field label="Motif de la correction *" name="reason" value={editing.reason} onChange={(event) => setEditing({ ...editing, reason: event.target.value })} error={errors.reason} placeholder="Lecteur en panne, oubli constaté par le chef de poste…" />
                    </form>
                )}
            </Modal>
        </div>
    );
}
