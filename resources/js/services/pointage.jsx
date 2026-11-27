/**
 * Libellés et mise en forme partagés par les écrans du module Admin de sécurité.
 */
export const dayStatusStyles = {
    present: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    retard: 'bg-amber-50 text-amber-800 ring-amber-600/30',
    incomplet: 'bg-orange-50 text-orange-800 ring-orange-600/30',
    absent: 'bg-red-50 text-red-700 ring-red-600/20',
    conge: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    permission: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    repos: 'bg-slate-100 text-slate-500 ring-slate-500/20',
    a_venir: 'bg-slate-100 text-slate-600 ring-slate-500/20',
};

export const dayStatusOptions = [
    ['', 'Tous'],
    ['present', 'Présents'],
    ['retard', 'En retard'],
    ['incomplet', 'Incomplets'],
    ['absent', 'Absents'],
    ['conge', 'En congé'],
    ['permission', 'En permission'],
    ['a_venir', 'Pas encore arrivés'],
];

export const overtimeStatusLabels = {
    en_attente: 'À valider',
    validee: 'Validées',
    refusee: 'Refusées',
};

export function DayStatusPill({ day }) {
    return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset ${dayStatusStyles[day.status]}`}>{day.status_label}</span>;
}

/**
 * 95 → « 1 h 35 », 40 → « 40 min ».
 */
export function formatMinutes(minutes) {
    if (!minutes) {
        return '—';
    }
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return hours ? `${hours} h${rest ? ` ${String(rest).padStart(2, '0')}` : ''}` : `${rest} min`;
}

/**
 * Date locale au format AAAA-MM-JJ (sans décalage de fuseau).
 */
export function isoDate(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
