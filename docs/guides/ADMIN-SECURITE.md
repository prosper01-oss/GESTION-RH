# Guide de l'Admin de sécurité

Ce guide couvre le pointage du personnel par badge QR : badges, horaires, présence, corrections et rapports. Le travail au poste d'accueil est décrit dans le [guide de l'agent d'accueil](AGENT-ACCUEIL.md), à lire aussi : vous pouvez tenir le poste vous-même.

Vos menus se trouvent dans la section **Sécurité** de la barre de gauche.

## Mise en service

À faire une fois, dans cet ordre :

1. **Couleurs des services.** Les RH choisissent une couleur pour chaque service dans le menu **Services** (champ « Couleur du badge »). Elle apparaît en bande sur le badge et au poste d'accueil. Par exemple : Laboratoire en vert, Urgences en rouge, Administration en bleu.
2. **Photos.** Les RH ajoutent la photo d'identité (format 3 × 4, fond uni) dans la fiche de chaque agent. Un badge sans photo affiche un cadre vide : la page **Badges** signale « sans photo ».
3. **Profils d'horaire.** Vérifiez les heures, puis affectez le profil **Laboratoire** au service concerné (voir plus bas).
4. **Badges.** Émettez puis imprimez les badges de tout le personnel (voir plus bas).
5. **Poste d'accueil.** Branchez le lecteur USB, connectez l'agent d'accueil et faites un essai avec votre propre badge.
6. **Pointage par téléphone (facultatif).** Un écran fixé au mur peut afficher, en plein écran, un QR code que le personnel scanne avec son téléphone (menu **QR mural**) : chaque agent concerné doit avoir un compte relié à sa fiche (menu **Comptes**, voir l'Administrateur).

## Profils d'horaire

Menu **Profils d'horaire**. Deux profils sont fournis :

| Profil | Horaires | Pointages attendus |
|---|---|---|
| Standard (par défaut) | 08h00 – 12h00 et 15h00 – 17h30 | 4 par jour |
| Laboratoire | 07h00 – 15h00, journée continue | 2 par jour |

- **Modifier un profil** : bouton **Modifier**. Vous pouvez changer les heures et la **tolérance de retard** (10 minutes par défaut). Cochez **Journée continue** pour un profil sans pause de midi.
- **Nouveau profil** : pour un autre rythme de travail. Le profil **par défaut** s'applique à tout agent sans profil affecté.
- **Affecter un profil** : en bas de la page, choisissez le profil puis **tout un service** ou **un agent**, et cliquez sur **Affecter**.

Un changement d'horaire s'applique aussi au calcul des journées passées. Prévenez les RH avant de modifier un profil en cours de mois.

## Badges

Menu **Badges**. La liste montre chaque agent actif, son service, son profil d'horaire et l'état de son badge. Filtrez par service ou par état : sans badge, actif, à renouveler, expiré.

- **Émettre** : bouton **Émettre le badge**. Le badge est valable **2 ans** et actif tout de suite.
- **Imprimer** :
  - un badge : bouton **Imprimer** sur sa ligne ;
  - une sélection : cochez les badges, puis **Imprimer la sélection** ;
  - tout un service : choisissez le service dans le filtre, puis **Imprimer tout le service**.

  Le PDF est au format carte (85,6 × 54 mm), recto puis verso pour chaque agent, prêt pour une imprimante de cartes PVC ou un imprimeur.
- **Aperçu** : affiche le QR code et l'historique de tous les badges de l'agent.
- **Renouveler** : proposé pour un badge expiré ou proche de l'expiration (30 jours avant). L'ancien badge est remplacé et n'est plus accepté.
- **Badge perdu ou volé** : bouton **Perte / désactivation**, saisissez le motif et laissez cochée la case « émettre un nouveau badge ». L'ancien badge est **refusé au scanner immédiatement**. Un nouveau badge, avec un nouveau QR code, est créé : imprimez-le.
- **Départ d'un agent** : même bouton, en **décochant** la case. Le badge est désactivé sans remplacement.

Le QR code contient un lien vers l'application (par exemple `http://192.168.0.132/badge#…`) : l'appli de scan d'un téléphone l'ouvre directement. L'adresse vient du réglage `OMIT_BADGE_URL` : si l'adresse du serveur change, réimprimez les badges (les lecteurs USB continuent de les accepter). Le QR code ne contient aucune donnée personnelle : un badge trouvé ne révèle rien de l'agent. Un badge photocopié ne fonctionne plus dès que l'original est déclaré perdu.

Si un badge perdu ou désactivé est présenté au scanner, vous recevez une **alerte** dans la cloche de notifications, et par email si vous l'avez activé dans vos préférences.

## Tableau de bord sécurité

Menu **Tableau de bord sécurité**, mis à jour toutes les 30 secondes :

- présents, en retard, absents, en congé ou en permission aujourd'hui ;
- agents **actuellement dans l'établissement** (entrés et pas encore sortis) ;
- **tentatives refusées** du jour : badge inconnu, désactivé ou expiré ;
- **pointages incomplets** des 7 derniers jours, à régulariser ;
- badges expirés, à renouveler, et agents sans badge.

## Présence journalière

Menu **Présence journalière**. Pour un jour donné, chaque agent apparaît avec ses pointages (↓ entrée, ↑ sortie, * saisie manuelle), son retard, son départ anticipé, ses heures supplémentaires et sa situation.

Les règles de calcul sont les suivantes :

| Situation | Règle |
|---|---|
| En retard | Arrivée après l'heure prévue + la tolérance. Le retard est compté depuis l'heure prévue : arrivé à 08h15, l'agent a 15 minutes de retard. |
| Départ anticipé | Sortie avant l'heure prévue |
| Heures supplémentaires | Sortie du soir au moins 15 minutes après l'heure prévue. Elles restent **à valider** par la hiérarchie. |
| Incomplet | Une entrée sans sortie (ou l'inverse) : sortie de midi oubliée, départ non scanné… |
| Absent | Aucun pointage un jour travaillé, sans congé ni permission accordés |
| En congé / en permission | Congé ou permission **approuvé** dans le module Gestion du personnel |

Les week-ends et les jours fériés ne comptent jamais comme absence. Une permission couvrant le début de matinée annule le retard de cette matinée. Pour une **mission**, les RH créent une catégorie de permission « Mission » : une mission approuvée justifie alors l'absence.

Un pointage par téléphone, via le QR mural, est noté « QR mural (téléphone) ». Le QR change toutes les 30 secondes ; l'agent dispose ensuite de 5 minutes pour se connecter. Un QR périmé ou un compte sans fiche agent apparaît comme tentative refusée dans le journal des accès.

Cliquez sur le nom d'un agent pour ouvrir son **mois jour par jour**, avec ses totaux.

## Corriger un pointage

Vous êtes la seule personne autorisée à corriger un pointage. Dans le mois d'un agent :

- **Modifier** : cliquez sur un pointage, changez l'heure ou le sens (entrée ou sortie), saisissez le **motif**, puis **Enregistrer**.
- **Ajouter un pointage oublié** : bouton **+ ajouter** sur la journée.
- **Annuler un pointage erroné**, par exemple le badge d'un collègue scanné par erreur : cliquez sur le pointage, puis **Annuler ce pointage…**.

Le motif est toujours obligatoire. La valeur d'origine, l'auteur et la date de chaque correction sont conservés dans l'**historique des corrections**, en bas de la page. Un pointage annulé n'est jamais effacé : il est seulement écarté des calculs. Les pointages corrigés portent le signe ✎.

## Rapports

Menu **Rapports de présence**. Choisissez le rapport, réglez les filtres (période, service, agent), puis **Exporter en PDF** ou **Exporter en Excel**.

| Rapport | Contenu | Période maximale |
|---|---|---|
| Présence journalière | Entrées et sorties de chaque agent, par service | Un jour |
| Retards et absences | Cumul par agent, avec le détail des journées concernées | 93 jours |
| Heures travaillées | Heures prévues, travaillées, écart, heures supplémentaires | 93 jours |
| Journal des accès | Tous les scans, acceptés et refusés, avec l'opérateur du poste | Un an |
| État des badges | Actifs, à renouveler, expirés, perdus, désactivés, agents sans badge | — |

Les RH et le Médecin-Chef consultent les mêmes rapports. Chaque export est enregistré dans le journal d'audit.

## Heures supplémentaires

Elles sont validées par le **responsable du service** de l'agent, ou par le Médecin-Chef si le service n'a pas de responsable, dans le menu **Heures supplémentaires**. Vous ne les validez pas vous-même. Les heures validées apparaissent dans le rapport « Heures travaillées ».

## En cas de panne

- **Lecteur ou réseau en panne** : l'agent d'accueil passe en **saisie manuelle**, ou note les arrivées sur papier. Vous les ajoutez ensuite avec **+ ajouter**, en indiquant « panne du lecteur » comme motif.
- **Pointages incomplets en série un même jour** : vérifiez d'abord le journal des accès de ce jour-là, pour voir si les scans ont été refusés ou s'ils n'ont pas eu lieu.
