import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field from '../../components/Field';
import api, { errorMessage, validationErrors } from '../../services/api';

const emptyForm = {
    salaire_de_base: '',
    categorie_professionnelle: '',
    echelon: '',
    taux_horaire: '',
    nb_personnes_charge: 0,
    numero_ostie: '',
    nif: '',
    payment_mode: 'especes',
    bank_name: '',
    bank_account: '',
    mobile_money_number: '',
    ind_fonction: '',
    ind_risque: '',
    ind_logement: '',
    ind_deplacement: '',
    ind_garde: '',
    ind_jour_ferie: '',
};

export default function PayDossierForm() {
    const { id } = useParams();
    const [employee, setEmployee] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        api.get(`/employees/${id}`).then(({ data }) => setEmployee(data.data));
        api.get(`/paie/employees/${id}/dossier`).then(({ data }) => {
            if (data.data) {
                setForm({
                    salaire_de_base: data.data.salaire_de_base ?? '',
                    categorie_professionnelle: data.data.categorie_professionnelle ?? '',
                    echelon: data.data.echelon ?? '',
                    taux_horaire: data.data.taux_horaire ?? '',
                    nb_personnes_charge: data.data.nb_personnes_charge ?? 0,
                    numero_ostie: data.data.numero_ostie ?? '',
                    nif: data.data.nif ?? '',
                    payment_mode: data.data.payment_mode ?? 'especes',
                    bank_name: data.data.bank_name ?? '',
                    bank_account: data.data.bank_account ?? '',
                    mobile_money_number: data.data.mobile_money_number ?? '',
                    ind_fonction: data.data.ind_fonction ?? '',
                    ind_risque: data.data.ind_risque ?? '',
                    ind_logement: data.data.ind_logement ?? '',
                    ind_deplacement: data.data.ind_deplacement ?? '',
                    ind_garde: data.data.ind_garde ?? '',
                    ind_jour_ferie: data.data.ind_jour_ferie ?? '',
                });
            }
        });
    }, [id]);

    async function handleSubmit(e) {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        setError('');
        try {
            await api.put(`/paie/employees/${id}/dossier`, form);
            setMessage('Dossier de paie enregistré.');
        } catch (err) {
            const ve = validationErrors(err);
            if (ve) { setErrors(ve); } else { setError(errorMessage(err)); }
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="flex flex-col gap-6">
            <div>
                <h1 className="text-xl font-semibold">Dossier de paie</h1>
                {employee && (
                    <p className="mt-1 text-sm text-slate-500">
                        {employee.prenom} {employee.nom} — {employee.matricule}
                    </p>
                )}
            </div>

            <Alert type="success">{message}</Alert>
            <Alert>{error}</Alert>

            <form onSubmit={handleSubmit} className="grid gap-5 sm:grid-cols-2">
                <Field label="Salaire de base (Ar)" name="salaire_de_base" type="number" min={0}
                    value={form.salaire_de_base} onChange={(e) => setForm({ ...form, salaire_de_base: e.target.value })}
                    required error={errors.salaire_de_base} />
                <Field label="Catégorie professionnelle" name="categorie_professionnelle"
                    value={form.categorie_professionnelle}
                    onChange={(e) => setForm({ ...form, categorie_professionnelle: e.target.value })}
                    error={errors.categorie_professionnelle} />
                <Field label="Échelon / Indice" name="echelon" value={form.echelon}
                    onChange={(e) => setForm({ ...form, echelon: e.target.value })}
                    error={errors.echelon} />
                <Field label="Taux horaire (Ar, optionnel)" name="taux_horaire" type="number" min={0} step="0.01"
                    value={form.taux_horaire} onChange={(e) => setForm({ ...form, taux_horaire: e.target.value })}
                    error={errors.taux_horaire} />
                <Field label="Personnes à charge (réduction IRSA)" name="nb_personnes_charge" type="number" min={0} max={20}
                    value={form.nb_personnes_charge} onChange={(e) => setForm({ ...form, nb_personnes_charge: +e.target.value })}
                    required error={errors.nb_personnes_charge} />
                <Field label="N° OSTIE" name="numero_ostie" value={form.numero_ostie}
                    onChange={(e) => setForm({ ...form, numero_ostie: e.target.value })}
                    error={errors.numero_ostie} />
                <Field label="NIF" name="nif" value={form.nif}
                    onChange={(e) => setForm({ ...form, nif: e.target.value })}
                    error={errors.nif} />

                <Field as="select" label="Mode de paiement" name="payment_mode" value={form.payment_mode}
                    onChange={(e) => setForm({ ...form, payment_mode: e.target.value })} error={errors.payment_mode}>
                    <option value="especes">Espèces</option>
                    <option value="virement">Virement bancaire</option>
                    <option value="mobile_money">Mobile Money</option>
                </Field>

                {form.payment_mode === 'virement' && (
                    <>
                        <Field label="Banque" name="bank_name" value={form.bank_name}
                            onChange={(e) => setForm({ ...form, bank_name: e.target.value })}
                            required error={errors.bank_name} />
                        <Field label="N° de compte" name="bank_account" value={form.bank_account}
                            onChange={(e) => setForm({ ...form, bank_account: e.target.value })}
                            required error={errors.bank_account} />
                    </>
                )}
                {form.payment_mode === 'mobile_money' && (
                    <Field label="N° Mobile Money" name="mobile_money_number" value={form.mobile_money_number}
                        onChange={(e) => setForm({ ...form, mobile_money_number: e.target.value })}
                        required error={errors.mobile_money_number} />
                )}

                <div className="col-span-full border-t border-slate-200 pt-4">
                    <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">
                        Avantages et indemnités (Ar/mois, 0 = non applicable)
                    </h2>
                </div>

                <Field label="Indemnité de fonction" name="ind_fonction" type="number" min={0}
                    value={form.ind_fonction} onChange={(e) => setForm({ ...form, ind_fonction: e.target.value })}
                    error={errors.ind_fonction} />
                <Field label="Indemnité de risque" name="ind_risque" type="number" min={0}
                    value={form.ind_risque} onChange={(e) => setForm({ ...form, ind_risque: e.target.value })}
                    error={errors.ind_risque} />
                <Field label="Indemnité de logement" name="ind_logement" type="number" min={0}
                    value={form.ind_logement} onChange={(e) => setForm({ ...form, ind_logement: e.target.value })}
                    error={errors.ind_logement} />
                <Field label="Indemnité de déplacement" name="ind_deplacement" type="number" min={0}
                    value={form.ind_deplacement} onChange={(e) => setForm({ ...form, ind_deplacement: e.target.value })}
                    error={errors.ind_deplacement} />
                <Field label="Indemnité de garde" name="ind_garde" type="number" min={0}
                    value={form.ind_garde} onChange={(e) => setForm({ ...form, ind_garde: e.target.value })}
                    error={errors.ind_garde} />
                <Field label="Indemnité de jour férié" name="ind_jour_ferie" type="number" min={0}
                    value={form.ind_jour_ferie} onChange={(e) => setForm({ ...form, ind_jour_ferie: e.target.value })}
                    error={errors.ind_jour_ferie} />

                <div className="col-span-full">
                    <Button type="submit" disabled={busy}>Enregistrer</Button>
                </div>
            </form>
        </div>
    );
}
