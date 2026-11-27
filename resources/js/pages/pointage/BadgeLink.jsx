import { useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { errorMessage } from '../../services/api';

/**
 * Lien contenu dans le QR du badge, ouvert par l'appli de scan du téléphone de l'agent de sécurité.
 * Le badge est enregistré comme au lecteur USB, puis le résultat s'affiche au Poste d'accueil.
 * Le jeton est lu après « # » ; l'adresse est aussitôt remplacée, pour qu'un rechargement ne pointe pas une seconde fois.
 */
export default function BadgeLink() {
    const navigate = useNavigate();
    const started = useRef(false);

    useEffect(() => {
        if (started.current) {
            return;
        }
        started.current = true;
        const code = window.location.href;

        api.post('/pointage/scans', { code })
            .then(({ data }) => navigate('/pointage/accueil', { replace: true, state: { scanResult: data } }))
            .catch((error) => navigate('/pointage/accueil', { replace: true, state: { scanResult: { ok: false, message: errorMessage(error) } } }));
    }, [navigate]);

    return <p className="p-6 text-center text-lg text-slate-600">Pointage en cours…</p>;
}
