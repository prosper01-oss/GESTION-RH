import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import api from '../../services/api';

const MONTHS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

function ExportRow({ label, description, pdfUrl, csvUrl }) {
    return (
        <div className="flex items-center justify-between gap-4 rounded-lg border border-slate-200 p-4">
            <div>
                <p className="font-medium text-sm">{label}</p>
                <p className="text-xs text-slate-500 mt-0.5">{description}</p>
            </div>
            <div className="flex gap-2 shrink-0">
                <a
                    href={pdfUrl}
                    className="rounded-md bg-ink px-3 py-1.5 text-xs font-medium text-gold-light ring-1 ring-gold/60 hover:bg-black"
                >
                    PDF
                </a>
                {csvUrl && (
                    <a
                        href={csvUrl}
                        className="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50"
                    >
                        CSV
                    </a>
                )}
            </div>
        </div>
    );
}

export default function PayDeclarationsPage() {
    const { id } = useParams();
    const [period, setPeriod] = useState(null);

    useEffect(() => {
        api.get(`/paie/periods/${id}`).then(({ data }) => setPeriod(data.data));
    }, [id]);

    if (!period) { return <p className="p-6 text-slate-400">Chargement…</p>; }

    const base = `/api/v1/paie/periods/${id}`;
    const monthLabel = `${MONTHS[period.month - 1]} ${period.year}`;

    return (
        <div className="flex flex-col gap-6 max-w-2xl">
            <div className="flex items-center gap-3">
                <Link to={`/paie/periodes/${id}`} className="text-sm text-slate-500 hover:text-slate-700">
                    ← Retour
                </Link>
                <div>
                    <h1 className="text-xl font-semibold">États &amp; exports</h1>
                    <p className="text-sm text-slate-500">Paie de {monthLabel}</p>
                </div>
            </div>

            <section className="flex flex-col gap-3">
                <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-500">Journal de paie</h2>
                <ExportRow
                    label="Journal de paie"
                    description="Récapitulatif de la masse salariale par service et en totalité"
                    pdfUrl={`${base}/journal?format=pdf`}
                    csvUrl={`${base}/journal?format=csv`}
                />
            </section>

            <section className="flex flex-col gap-3">
                <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-500">Déclarations sociales</h2>
                <ExportRow
                    label="Déclaration CNaPS"
                    description="Liste nominative des cotisations CNaPS (salariales 2 % + patronales 13 %)"
                    pdfUrl={`${base}/declarations/cnaps?format=pdf`}
                    csvUrl={`${base}/declarations/cnaps?format=csv`}
                />
                <ExportRow
                    label="Déclaration OSTIE"
                    description="Liste nominative des cotisations OSTIE (salariales 1 % + patronales 5 %)"
                    pdfUrl={`${base}/declarations/ostie?format=pdf`}
                    csvUrl={`${base}/declarations/ostie?format=csv`}
                />
                <ExportRow
                    label="IRSA — État de reversement DGI"
                    description="IRSA collecté par employé à reverser à la Direction Générale des Impôts"
                    pdfUrl={`${base}/declarations/irsa?format=pdf`}
                    csvUrl={`${base}/declarations/irsa?format=csv`}
                />
            </section>

            <section className="flex flex-col gap-3">
                <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-500">Paiements</h2>
                <ExportRow
                    label="État des virements et paiements"
                    description="Liste des agents avec leurs coordonnées bancaires et montants nets"
                    pdfUrl={`${base}/virements?format=pdf`}
                    csvUrl={`${base}/virements?format=csv`}
                />
            </section>
        </div>
    );
}
