import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import api from '../../services/api';

const MONTHS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

function fmt(n) {
    return new Intl.NumberFormat('fr-MG').format(Math.round(parseFloat(n ?? 0)));
}

export default function PayslipDetail() {
    const { id } = useParams();
    const [payslip, setPayslip] = useState(null);

    useEffect(() => {
        api.get(`/paie/payslips/${id}`).then(({ data }) => setPayslip(data.data));
    }, [id]);

    if (!payslip) { return <p className="p-6 text-slate-400">Chargement…</p>; }

    const emp = payslip.employee;
    const period = payslip.period;
    const gains = (payslip.lines ?? []).filter((l) => l.type === 'gain');
    const retenues = (payslip.lines ?? []).filter((l) => l.type === 'retenue');

    return (
        <div className="flex flex-col gap-6 max-w-3xl">
            <div className="flex items-start justify-between">
                <div>
                    <h1 className="text-xl font-semibold">Bulletin de paie</h1>
                    <p className="text-sm text-slate-500">{MONTHS[(period?.month ?? 1) - 1]} {period?.year}</p>
                </div>
                <div className="flex gap-2 print:hidden">
                    <a
                        href={`/api/v1/paie/payslips/${id}/pdf`}
                        className="rounded-md bg-ink px-3 py-1.5 text-sm font-medium text-gold-light ring-1 ring-gold/60 hover:bg-black"
                    >
                        Télécharger PDF
                    </a>
                    <button
                        onClick={() => window.print()}
                        className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50"
                    >
                        Imprimer
                    </button>
                </div>
            </div>

            {/* En-tête employé */}
            <div className="rounded-lg border border-slate-200 p-4 grid grid-cols-2 gap-3 text-sm">
                <div>
                    <p className="text-xs text-slate-400">Employé</p>
                    <p className="font-medium">{emp?.prenom} {emp?.nom}</p>
                </div>
                <div>
                    <p className="text-xs text-slate-400">Matricule</p>
                    <p>{emp?.matricule}</p>
                </div>
                <div>
                    <p className="text-xs text-slate-400">Service</p>
                    <p>{emp?.department?.name ?? '—'}</p>
                </div>
                <div>
                    <p className="text-xs text-slate-400">Personnes à charge</p>
                    <p>{payslip.nb_personnes_charge}</p>
                </div>
            </div>

            {/* Gains */}
            <section>
                <h2 className="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Gains</h2>
                <div className="rounded-lg border border-slate-200 overflow-hidden">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-4 py-2 text-left">Rubrique</th>
                                <th className="px-4 py-2 text-right">Montant (Ar)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {gains.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-4 py-2">{l.label}</td>
                                    <td className="px-4 py-2 text-right">{fmt(l.amount)}</td>
                                </tr>
                            ))}
                            <tr className="bg-slate-50 font-semibold">
                                <td className="px-4 py-2">Total brut</td>
                                <td className="px-4 py-2 text-right">{fmt(payslip.brut_total)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Retenues */}
            <section>
                <h2 className="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Retenues</h2>
                <div className="rounded-lg border border-slate-200 overflow-hidden">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-4 py-2 text-left">Rubrique</th>
                                <th className="px-4 py-2 text-right">Base (Ar)</th>
                                <th className="px-4 py-2 text-right">Taux</th>
                                <th className="px-4 py-2 text-right">Montant (Ar)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {retenues.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-4 py-2">{l.label}</td>
                                    <td className="px-4 py-2 text-right">{l.base ? fmt(l.base) : '—'}</td>
                                    <td className="px-4 py-2 text-right">{l.rate ? `${(parseFloat(l.rate) * 100).toFixed(0)} %` : '—'}</td>
                                    <td className="px-4 py-2 text-right text-red-600">{fmt(l.amount)}</td>
                                </tr>
                            ))}
                            <tr className="bg-slate-50 font-semibold">
                                <td colSpan={3} className="px-4 py-2">Total retenues</td>
                                <td className="px-4 py-2 text-right text-red-600">{fmt(payslip.total_retenues)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Net à payer */}
            <div className="rounded-lg bg-ink text-gold-light p-4 flex justify-between items-center">
                <span className="font-semibold">NET À PAYER</span>
                <span className="text-2xl font-bold">{fmt(payslip.net_a_payer)} Ar</span>
            </div>

            {/* Charges patronales */}
            <section>
                <h2 className="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Charges patronales</h2>
                <div className="rounded-lg border border-slate-200 p-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    {[
                        ['CNaPS (13 %)', payslip.cnaps_employer],
                        ['OSTIE (5 %)', payslip.ostie_employer],
                        ['FMFP (0 %)', payslip.fmfp_employer],
                        ['Coût total employeur', payslip.cout_employeur],
                    ].map(([label, val]) => (
                        <div key={label}>
                            <p className="text-xs text-slate-400">{label}</p>
                            <p className="font-medium">{fmt(val)} Ar</p>
                        </div>
                    ))}
                </div>
            </section>
        </div>
    );
}
