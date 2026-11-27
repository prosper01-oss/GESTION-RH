import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Alert from '../../components/Alert';
import SearchInput from '../../components/SearchInput';
import StatTile from '../../components/StatTile';
import { useAuth } from '../../hooks/useAuth';
import api, { errorMessage } from '../../services/api';
import { DayStatusPill, dayStatusOptions, formatMinutes, isoDate } from '../../services/pointage';

export default function DailyAttendance() {
    const { can } = useAuth();
    const seesAllDays = can('pointage.rapports');
    const today = isoDate(new Date());
    const [date, setDate] = useState(today);
    const [departmentId, setDepartmentId] = useState('');
    const [status, setStatus] = useState('');
    const [search, setSearch] = useState('');
    const [departments, setDepartments] = useState([]);
    const [result, setResult] = useState(null);
    const [message, setMessage] = useState('');

    useEffect(() => {
        api.get('/departments').then(({ data }) => setDepartments(data.data));
    }, []);

    useEffect(() => {
        const load = () =>
            api.get('/pointage/days', { params: { date, department_id: departmentId || undefined, status: status || undefined, search: search || undefined } })
                .then(({ data }) => {
                    setResult(data);
                    setMessage('');
                })
                .catch((error) => setMessage(errorMessage(error)));
        const timer = setTimeout(load, 250);
        // La journée en cours se met à jour au fil des arrivées.
        const refresh = date === today ? setInterval(load, 60000) : null;

        return () => {
            clearTimeout(timer);
            clearInterval(refresh);
        };
    }, [date, departmentId, status, search, today]);

    const counts = result?.counts;

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Présence journalière</h1>
                {seesAllDays && <input type="date" aria-label="Date" value={date} max={today} onChange={(event) => setDate(event.target.value || today)} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" />}
            </div>
            <Alert>{message}</Alert>

            {counts && (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <StatTile label="Agents" value={counts.total} />
                    <StatTile label="Présents" value={counts.present} />
                    <StatTile label="En retard" value={counts.retard} />
                    <StatTile label="Incomplets" value={counts.incomplet} />
                    <StatTile label="Absents" value={counts.absent} />
                    <StatTile label="Congé / permission" value={counts.justifie} />
                </div>
            )}

            <div className="flex flex-wrap gap-2">
                <SearchInput value={search} onChange={setSearch} placeholder="Nom ou matricule…" className="min-w-56 flex-1" />
                <select aria-label="Service" value={departmentId} onChange={(event) => setDepartmentId(event.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">Tous les services</option>
                    {departments.map((department) => (
                        <option key={department.id} value={department.id}>
                            {department.name}
                        </option>
                    ))}
                </select>
                <select aria-label="Situation" value={status} onChange={(event) => setStatus(event.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                    {dayStatusOptions.map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </div>

            <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="px-3 py-2">Agent</th>
                            <th className="px-3 py-2">Service</th>
                            <th className="px-3 py-2">Pointages</th>
                            <th className="px-3 py-2">Retard</th>
                            <th className="px-3 py-2">Départ anticipé</th>
                            <th className="px-3 py-2">Heures sup.</th>
                            <th className="px-3 py-2">Situation</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {result?.data.length === 0 && (
                            <tr>
                                <td colSpan={7} className="px-3 py-6 text-center text-slate-500">
                                    Aucun agent.
                                </td>
                            </tr>
                        )}
                        {result?.data.map((day) => (
                            <tr key={day.employee.id}>
                                <td className="px-3 py-2">
                                    {seesAllDays ? (
                                        <Link to={`/pointage/presences/${day.employee.id}`} className="font-medium text-sky-700 hover:underline">
                                            <span className="uppercase">{day.employee.nom}</span> {day.employee.prenom}
                                        </Link>
                                    ) : (
                                        <span className="font-medium">
                                            <span className="uppercase">{day.employee.nom}</span> {day.employee.prenom}
                                        </span>
                                    )}
                                    <p className="text-xs text-slate-500">
                                        {day.employee.matricule} · {day.schedule}
                                    </p>
                                </td>
                                <td className="px-3 py-2">
                                    <span className="inline-flex items-center gap-2">
                                        <span className="h-3 w-3 rounded-full ring-1 ring-black/10" style={{ background: day.employee.department?.color || '#94a3b8' }} aria-hidden="true" />
                                        {day.employee.department?.name}
                                    </span>
                                </td>
                                <td className="px-3 py-2 font-mono text-xs">
                                    {day.attendances.length === 0
                                        ? '—'
                                        : day.attendances.map((attendance) => (
                                              <span key={attendance.id} className={`mr-2 ${attendance.type === 'entree' ? 'text-emerald-700' : 'text-sky-700'}`} title={attendance.type === 'entree' ? 'Entrée' : 'Sortie'}>
                                                  {attendance.type === 'entree' ? '↓' : '↑'}
                                                  {attendance.time}
                                                  {attendance.mode === 'manuel' && '*'}
                                              </span>
                                          ))}
                                </td>
                                <td className="px-3 py-2">{formatMinutes(day.late_minutes)}</td>
                                <td className="px-3 py-2">{formatMinutes(day.early_departure_minutes)}</td>
                                <td className="px-3 py-2">{formatMinutes(day.overtime_minutes)}</td>
                                <td className="px-3 py-2">
                                    <DayStatusPill day={day} />
                                    {day.justification && <p className="mt-1 text-xs text-slate-500">{day.justification}</p>}
                                    {day.missing_periods.length > 0 && day.status !== 'absent' && <p className="mt-1 text-xs text-red-700">Absent : {day.missing_periods.join(', ').toLowerCase()}</p>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="text-xs text-slate-500">↓ entrée · ↑ sortie · * saisie manuelle</p>
        </div>
    );
}
