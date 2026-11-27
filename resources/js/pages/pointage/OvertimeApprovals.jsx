import { useCallback, useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import api, { errorMessage } from '../../services/api';
import { formatMinutes, isoDate, overtimeStatusLabels } from '../../services/pointage';

function defaultFrom() {
    const date = new Date();
    date.setDate(date.getDate() - 30);

    return isoDate(date);
}

/**
 * Heures supplémentaires des agents dont le compte est le supérieur hiérarchique (responsable de service ou Médecin-Chef).
 */
export default function OvertimeApprovals() {
    const today = isoDate(new Date());
    const [from, setFrom] = useState(defaultFrom());
    const [to, setTo] = useState(today);
    const [days, setDays] = useState([]);
    const [onlyPending, setOnlyPending] = useState(true);
    const [message, setMessage] = useState({ type: 'error', text: '' });

    const load = useCallback(() => {
        api.get('/pointage/overtime', { params: { from, to } })
            .then(({ data }) => setDays(data.data))
            .catch((error) => setMessage({ type: 'error', text: errorMessage(error) }));
    }, [from, to]);

    useEffect(load, [load]);

    async function decide(day, status) {
        const comment = status === 'refusee' ? window.prompt('Motif du refus (facultatif) :') : null;
        if (comment === null && status === 'refusee') {
            return;
        }
        try {
            const { data } = await api.post('/pointage/overtime', { employee_id: day.employee.id, work_date: day.date, status, comment: comment || null });
            setMessage({ type: 'success', text: data.message });
            load();
        } catch (error) {
            setMessage({ type: 'error', text: errorMessage(error) });
        }
    }

    const shown = onlyPending ? days.filter((day) => day.overtime_status === 'en_attente') : days;

    return (
        <div className="flex flex-col gap-4">
            <h1 className="text-xl font-semibold">Heures supplémentaires à valider</h1>
            <Alert type={message.type}>{message.text}</Alert>
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <label className="flex items-center gap-2">
                    Du <input type="date" value={from} max={to} onChange={(event) => event.target.value && setFrom(event.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2" />
                </label>
                <label className="flex items-center gap-2">
                    au <input type="date" value={to} min={from} max={today} onChange={(event) => event.target.value && setTo(event.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2" />
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={onlyPending} onChange={(event) => setOnlyPending(event.target.checked)} />
                    Seulement à valider
                </label>
            </div>

            <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
                {shown.length === 0 && <li className="px-4 py-6 text-center text-sm text-slate-500">Aucune heure supplémentaire sur la période.</li>}
                {shown.map((day) => (
                    <li key={`${day.employee.id}-${day.date}`} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div>
                            <p className="font-medium">
                                <span className="uppercase">{day.employee.nom}</span> {day.employee.prenom} · {day.employee.department?.name}
                            </p>
                            <p className="text-slate-600">
                                {new Date(`${day.date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })} : sortie à {day.last_exit}, soit <strong>{formatMinutes(day.overtime_minutes)}</strong> au-delà de l'horaire
                            </p>
                        </div>
                        {day.overtime_status === 'en_attente' ? (
                            <div className="flex gap-2">
                                <Button variant="secondary" onClick={() => decide(day, 'refusee')}>
                                    Refuser
                                </Button>
                                <Button onClick={() => decide(day, 'validee')}>Valider</Button>
                            </div>
                        ) : (
                            <span className="text-slate-600">{overtimeStatusLabels[day.overtime_status]}</span>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
