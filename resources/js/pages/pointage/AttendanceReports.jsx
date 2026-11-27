import { useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import EmployeePicker from '../../components/EmployeePicker';
import Tabs from '../../components/Tabs';
import { useAuth } from '../../hooks/useAuth';
import api, { errorMessage } from '../../services/api';
import { isoDate } from '../../services/pointage';

const reports = [
    { key: 'presence', label: 'Présence journalière', period: 'day' },
    { key: 'retards', label: 'Retards et absences', period: 'range' },
    { key: 'heures', label: 'Heures travaillées', period: 'range' },
    { key: 'acces', label: 'Journal des accès', period: 'range' },
    { key: 'badges', label: 'État des badges', period: 'none' },
];

const outcomes = [
    ['', 'Tous les résultats'],
    ['accepte', 'Pointages enregistrés'],
    ['refuse', 'Tentatives refusées'],
    ['deja_pointe', 'Doubles scans'],
];

const badgeStates = [
    ['', 'Tous les états'],
    ['actif', 'Actifs'],
    ['a_renouveler', 'À renouveler'],
    ['expire', 'Expirés'],
    ['perdu', 'Perdus ou volés'],
    ['desactive', 'Désactivés'],
    ['sans', 'Agents sans badge'],
];

function firstOfMonth() {
    const date = new Date();

    return isoDate(new Date(date.getFullYear(), date.getMonth(), 1));
}

/**
 * Rapports de présence (section 6.2), filtrables par période, service et agent, exportables en PDF et Excel.
 */
export default function AttendanceReports() {
    const { can } = useAuth();
    const today = isoDate(new Date());
    const [report, setReport] = useState('presence');
    const [filters, setFilters] = useState({ from: firstOfMonth(), to: today, day: today, department_id: '', employee: null, outcome: '', state: '' });
    const [departments, setDepartments] = useState([]);
    const [result, setResult] = useState(null);
    const [loading, setLoading] = useState(false);
    const [message, setMessage] = useState('');
    const current = reports.find((item) => item.key === report);

    useEffect(() => {
        api.get('/departments').then(({ data }) => setDepartments(data.data));
    }, []);

    function params() {
        const values = {
            from: current.period === 'day' ? filters.day : current.period === 'range' ? filters.from : undefined,
            to: current.period === 'range' ? filters.to : undefined,
            department_id: filters.department_id || undefined,
            employee_id: filters.employee?.id,
            outcome: report === 'acces' ? filters.outcome || undefined : undefined,
            state: report === 'badges' ? filters.state || undefined : undefined,
        };

        return Object.fromEntries(Object.entries(values).filter(([, value]) => value !== undefined));
    }

    useEffect(() => {
        setLoading(true);
        const timer = setTimeout(() => {
            api.get(`/pointage/reports/${report}`, { params: params() })
                .then(({ data }) => {
                    setResult(data.data);
                    setMessage('');
                })
                .catch((error) => {
                    setResult(null);
                    setMessage(errorMessage(error));
                })
                .finally(() => setLoading(false));
        }, 300);

        return () => clearTimeout(timer);
    }, [report, filters]); // eslint-disable-line react-hooks/exhaustive-deps

    function exportAs(format) {
        window.open(`/api/v1/pointage/reports/${report}/export?${new URLSearchParams({ ...params(), format }).toString()}`, '_blank');
    }

    const set = (field) => (event) => setFilters({ ...filters, [field]: event.target.value });
    const selectClass = 'rounded-md border border-slate-300 bg-white px-3 py-2 text-sm';

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold">Rapports de présence</h1>
                <div className="flex gap-2">
                    <Button variant="secondary" disabled={!result} onClick={() => exportAs('pdf')}>
                        Exporter en PDF
                    </Button>
                    <Button variant="secondary" disabled={!result} onClick={() => exportAs('xlsx')}>
                        Exporter en Excel
                    </Button>
                </div>
            </div>

            <Tabs tabs={reports} active={report} onChange={setReport} />

            <div className="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 text-sm">
                {current.period === 'day' && (
                    <label className="flex flex-col gap-1">
                        <span className="font-medium text-slate-700">Jour</span>
                        <input type="date" value={filters.day} max={today} onChange={set('day')} className={selectClass} />
                    </label>
                )}
                {current.period === 'range' && (
                    <>
                        <label className="flex flex-col gap-1">
                            <span className="font-medium text-slate-700">Du</span>
                            <input type="date" value={filters.from} max={filters.to} onChange={set('from')} className={selectClass} />
                        </label>
                        <label className="flex flex-col gap-1">
                            <span className="font-medium text-slate-700">Au</span>
                            <input type="date" value={filters.to} min={filters.from} max={today} onChange={set('to')} className={selectClass} />
                        </label>
                    </>
                )}
                <label className="flex flex-col gap-1">
                    <span className="font-medium text-slate-700">Service</span>
                    <select value={filters.department_id} onChange={set('department_id')} className={selectClass}>
                        <option value="">Tous les services</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                </label>
                <div className="min-w-56">
                    <EmployeePicker label="Agent" required={false} endpoint={can('employees.view') ? '/employees' : '/pointage/employees'} value={filters.employee} onChange={(employee) => setFilters({ ...filters, employee })} />
                </div>
                {report === 'acces' && (
                    <label className="flex flex-col gap-1">
                        <span className="font-medium text-slate-700">Résultat</span>
                        <select value={filters.outcome} onChange={set('outcome')} className={selectClass}>
                            {outcomes.map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {report === 'badges' && (
                    <label className="flex flex-col gap-1">
                        <span className="font-medium text-slate-700">État</span>
                        <select value={filters.state} onChange={set('state')} className={selectClass}>
                            {badgeStates.map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
            </div>

            <Alert>{message}</Alert>

            {result && (
                <section className={`rounded-lg border border-slate-200 bg-white ${loading ? 'opacity-60' : ''}`}>
                    <div className="border-b border-slate-200 px-4 py-3">
                        <h2 className="font-semibold">{result.title}</h2>
                        {result.summary.map((line) => (
                            <p key={line} className="text-sm text-slate-600">
                                {line}
                            </p>
                        ))}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-left text-slate-600">
                                <tr>
                                    {result.headers.map((header) => (
                                        <th key={header} className="px-3 py-2 whitespace-nowrap">
                                            {header}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {result.rows.length === 0 && (
                                    <tr>
                                        <td colSpan={result.headers.length} className="px-3 py-6 text-center text-slate-500">
                                            Aucune donnée pour ces critères.
                                        </td>
                                    </tr>
                                )}
                                {result.rows.map((row, index) => (
                                    <tr key={index}>
                                        {row.map((value, column) => (
                                            <td key={column} className="px-3 py-2 align-top">
                                                {value ?? '—'}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </div>
    );
}
