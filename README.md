<p align="center">
  <img src="public/images/logo-force-occitane.png" alt="Force Occitane" width="160">
</p>

<h1 align="center">Force Occitane — Logiciel de compétition</h1>

<p align="center">
  <a href="https://github.com/remiSoulier/logicielCompetitionForceOccitane/releases/tag/v1.0"><img src="https://img.shields.io/badge/version-1.0-D71920" alt="Version 1.0"></a>
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white" alt="MySQL 8">
  <img src="https://img.shields.io/badge/Reverb-WebSocket-FF2D20?logo=laravel&logoColor=white" alt="Laravel Reverb">
  <img src="https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white" alt="Tailwind CSS 3">
  <img src="https://img.shields.io/badge/Alpine.js-3-8BC0D0?logo=alpinedotjs&logoColor=white" alt="Alpine.js 3">
  <img src="https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white" alt="Vite 7">
  <img src="https://img.shields.io/badge/Docker-Mac_%7C_Windows-2496ED?logo=docker&logoColor=white" alt="Docker">
  <img src="https://img.shields.io/badge/tests-349_%2B_13_navigateur-2EA44F" alt="349 tests et 13 tests navigateur">
</p>

Application web qui gère en temps réel les compétitions du club Force
Occitane, dans trois formats :

- **max reps** : le plus de répétitions possible à une charge fixe, sur un
  mouvement (développé couché, squat, soulevé de terre ou mouvement libre) ;
- **force athlétique IPF** : squat, développé couché, soulevé de terre, 3 essais
  chacun, jugés par 1 à 3 arbitres sur tablette ;
- **bench only IPF** : développé couché, 3 essais.

Elle couvre :

- **préparation** : compétition, catégories (grilles IPF / FFForce et WRPF), barres, athlètes (classique ou équipé), import des inscriptions, ordre de passage (groupes ou vagues), **un ou plusieurs plateaux** en parallèle ;
- **jour J** : pesée, régie (comptage ou essais IPF, éventuellement partagée entre feuille de match et régie passage), arbitres sur tablette, jury (corrections, essais à refaire), pause entre les groupes, codes d'accès à usage unique pour les tablettes ;
- **écrans** : écran de la salle, scènes OBS pour la diffusion, écran des chargeurs-pareurs, ordre de passage de la salle de chauffe (par plateau), classement en direct, classement public en ligne ;
- **après** : records (détectés en direct, validés par l'organisateur), feuille de résultats PDF / CSV, export OpenPowerlifting.

Chaque organisateur a ses compétitions, son apparence (nom, couleur, logo du
club) et ses tables de records.

Elle tourne sur un poste serveur dans la salle, sous **Docker** (Mac ou PC
Windows). Tablettes, écrans et OBS s'y connectent par le réseau local.

## Sommaire

- [Le jour J en bref](#le-jour-j-en-bref)
- [Fonctionnement](#fonctionnement)
- [Compétitions IPF](#compétitions-ipf)
- [Records (IPF)](#records-ipf)
- [Feuille de résultats](#feuille-de-résultats)
- [Interfaces](#interfaces)
- [Apparence de l'organisateur](#apparence-de-lorganisateur)
- [Charte graphique](#charte-graphique)
- [Temps réel et fiabilité](#temps-réel-et-fiabilité)
- [Déploiement (Docker)](#déploiement-docker)
- [Développement](#développement)
- [Comptes et rôles](#comptes-et-rôles)
- [Données personnelles](#données-personnelles)
- [Tests](#tests)
- [Architecture](#architecture)
- [Modèle de données](#modèle-de-données)
- [Documentation](#documentation)

## Le jour J en bref

1. Sur le poste serveur, double-clic sur **`Lancer la compétition`**
   (`.bat` sur Windows, `.command` sur Mac). Le lanceur :
   - démarre Docker Desktop si besoin ;
   - lance la base, le site, le temps réel et les sauvegardes automatiques ;
   - affiche les adresses à ouvrir sur les tablettes et les écrans ;
   - ouvre l'administration ;
   - sur Windows, ouvre l'écran salle et l'écran chargeurs en plein écran
     sur leurs sorties vidéo.
2. Fermer la fenêtre **n'arrête pas** le site. Pour l'arrêter :
   **`Arrêter la compétition`** (les données sont conservées).
3. La base est sauvegardée toutes les 15 minutes dans le dossier
   `sauvegardes/`.

Le déroulé complet, de la veille à la clôture : [docs/jour-j.md](docs/jour-j.md).

## Fonctionnement

Cette partie décrit le format **max reps** (le challenge historique du club) ;
les formats IPF sont décrits dans [Compétitions IPF](#compétitions-ipf). Le
format et le mouvement se choisissent dans la fiche de la compétition et sont
verrouillés une fois la compétition démarrée.

**L'épreuve** : chaque athlète choisit à l'inscription une **barre** à charge
fixe parmi celles proposées à son sexe, par exemple femmes 40 / 50 / 100 kg et
hommes 80 / 100 / 150 / 200 kg. Il pousse ensuite cette barre le plus de fois
possible. Le choix de la barre est indépendant de ses catégories.

**Les catégories**, détectées automatiquement et corrigeables à la main :

- **poids de corps** : grille IPF par sexe, calculée au poids mesuré à la
  pesée. Avant la pesée, la catégorie déclarée à l'inscription reste
  provisoire ;
- **âge** : Junior, Senior, Master, selon la règle FFForce (âge atteint dans
  l'année civile de la compétition).

Si aucune catégorie ne correspond, ou si plusieurs se chevauchent,
l'application le signale au lieu d'en choisir une au hasard. Toutes les bornes
se règlent par compétition ; rien n'est codé en dur.

**Grilles de fédération** : à la création d'une compétition (« Grille de
catégories ») ou depuis la page Catégories (« Importer une grille de
fédération »), les catégories de poids et d'âge d'une fédération s'ajoutent à
celles déjà là (une catégorie du même nom est gardée), puis les athlètes sont
recatégorisés (sauf corrections à la main). Grilles disponibles :

- **IPF / FFForce** (règlement technique IPF 2026, règlement sportif FFForce
  2026) : femmes -43 à +84 kg, hommes -53 à +120 kg ; Subjunior (14-18 ans),
  Junior (19-23), Senior (24-39), Master 1 à 4 (40-49, 50-59, 60-69, 70+) ;
  âge atteint dans l'année civile.
- **WRPF** (règles techniques WRPF, révision du 5 octobre 2026) : femmes -44 à
  +90 kg, hommes -52 à +140 kg (dont -67,5 et -82,5 kg) ; Jeunes 14-16 et
  17-19, Junior (20-23), Open (24-39), Master 1 à 5 (40-49 … 80+) ; **âge au
  jour de la compétition**.

Le mode de calcul de l'âge suit la grille importée et se change dans la fiche
de la compétition (« Âge au jour de la compétition »).

Une catégorie de poids peut être **réservée jusqu'à un âge** (colonne
« Jusqu'à (ans) ») : les -53 kg hommes et -43 kg femmes IPF sont réservés aux
Subjuniors et Juniors ; un Senior de 50 kg va en -59 kg.

**Le classement** compare uniquement les athlètes qui ont poussé la même barre
dans la même catégorie de poids de corps : un podium par combinaison
barre × poids de corps, tous âges confondus, femmes puis hommes. Les ex æquo
partagent le même rang.

**Le classement général** compare les athlètes toutes barres et catégories
confondues, grâce à un **indice**. Il se lit en sections :

- chaque groupe de passage marqué **« Classement à part »** (le Prime Time) a
  son propre classement, femmes et hommes ensemble ;
- les athlètes des autres groupes sont classés **femmes** d'un côté et
  **hommes** de l'autre.

Le réglage se fait sur la page Ordre de passage, avec le bouton « Classement à
part » de chaque groupe. Les groupes nommés « Prime Time » l'ont déjà.

L'indice se calcule ainsi :

```
1RM estimé (Wathan) : e1RM   = 100 × charge / (48,8 + 53,8 × e^(−0,075 × reps))
Indice (IPF GL)     : indice = 100 × e1RM / (A − B × e^(−C × poids de corps))
```

| | A | B | C |
|---|---|---|---|
| Hommes | 320,98041 | 281,40258 | 0,01008 |
| Femmes | 142,40398 | 442,52671 | 0,04724 |

- **Les termes** : la charge est celle de la barre, les reps celles validées,
  le poids de corps celui de la pesée.
- **Les coefficients** sont ceux de la formule IPF GL pour le développé couché
  classique (table en vigueur depuis 2020). Ils sont vérifiés sur le cas de
  référence : une femme de 70,5 kg qui pousse 122,5 kg obtient 96,78 points.
- **Exemple** : un homme de 95 kg fait 37 reps à 100 kg, soit un 1RM estimé de
  191,7 kg et un indice de 90,03.
- **Les règles** :
  - 0 rep donne un indice de 0 ;
  - un athlète pas encore pesé apparaît sans rang ;
  - deux indices égaux au centième partagent le rang ;
  - le rang se compte à l'intérieur de chaque section (Prime Time, Femmes,
    Hommes).
- **Où le voir** : page Classement, onglet **« Général »**, et sur la page
  publique en ligne. La page en ligne a aussi un onglet **« Par groupe »** :
  un classement à l'indice par groupe de passage, femmes et hommes ensemble.
- **Où c'est calculé** : `app/Services/GeneralRankingService.php`.

**L'ordre de passage** se fait par **groupes** d'une vingtaine d'athlètes.
On affecte des catégories entières à un groupe, ou un athlète seul
(« prime time », prioritaire). Dans un groupe, on passe par barre croissante,
puis dans un ordre réglable.

**Un passage** :

```
Pesée (poids, rack, sécurités) → Athlète à préparer (écran chargeurs : disques)
→ Démarrer le passage → Comptage +1 / −1 → Terminer → Résultat et classement
→ Pause entre deux groupes (compte à rebours) → Groupe suivant
```

## Compétitions IPF

**Format** : « Force athlétique IPF » (squat, développé couché, soulevé de
terre) ou « Bench only IPF », règles classiques. Pas de barre à
l'inscription : chaque athlète annonce ses charges.

**Pesée** : poids de corps, n° de tirage (saisi ou tiré au sort), première
barre de chaque mouvement (multiple de 2,5 kg), hauteurs de rack et de
sécurités du squat et du bench.

**Ordre de passage** : mouvement par mouvement ; pour chaque mouvement, vague
par vague (groupes de passage, catégories poids × âge sans barre) ; dans une
vague, tour par tour (1er essai de tous, puis 2e, puis 3e). Dans un tour : la
charge la plus légère d'abord, puis le plus petit n° de tirage.

**Annonces** (régie, feuille de vague) :

- dans la minute qui suit l'essai ; sans annonce, +2,5 kg après un essai
  réussi, la même charge après un échec ;
- au moins +2,5 kg après un essai réussi, pas de baisse après un échec ;
  dans un tour, la barre ne redescend pas ;
- changements : 1re barre deux fois jusqu'au début du mouvement pour la vague,
  3e essai de soulevé de terre deux fois ; les autres essais sont figés.

**Décision** : 1, 2 ou 3 arbitres votent sur tablette ou téléphone (page
`/arbitre`, ouverte avec un code d'accès d'arbitre, sans compte) d'un seul
geste sur **quatre ronds** : blanc (valide), rouge, bleu ou jaune (refusé avec
ce carton IPF, motif du mouvement affiché sous chaque rond) ; un autre carton
s'ajoute ensuite d'une touche, et le vote reste modifiable jusqu'au dernier.
Essai valide avec 2 blanches sur 3 (3 arbitres), au moins une blanche (2
arbitres, un partage est valide) ou la blanche (1 arbitre). Les lampes apparaissent ensemble ; la
table peut décider à la place des tablettes et le jury corriger une décision.

**Jury** (`/jury`, menu Jour J, ou code d'accès « Jury ») : chaque essai jugé
avec les lampes et les cartons des arbitres, en direct, et l'essai sur le
plateau (qui a voté). Le jury **corrige une décision** ou **accorde un essai à
refaire** ; chaque décision est tracée dans l'historique du jury, avec son
auteur (compte organisateur ou code Jury). Ces actions ne sont plus sur la
régie.

**Essai à refaire** (règlement technique IPF 2026, § 3.2 h et 6.3.5) : barre
mal chargée, erreur de pareur ou de chargeur, incident matériel, erreur
d'annonce ou d'arbitrage. Sur la page du jury, « À refaire… » annule le résultat (gardé dans l'historique `essais_rejoues` avec
le motif) et l'essai repasse à la charge correcte : à la **fin du tour**, ou
**tout de suite avec 4 minutes** pour une tentative de record et le dernier
essai du dernier mouvement (la table peut choisir l'un ou l'autre). Votes des
arbitres et record signalé sont retirés.

**Hors match** : une case de la pesée (motif : nationalité, pesée, autre).
L'athlète passe normalement, figure aux classements avec son résultat mais
sans rang (« HM »), sans décaler les autres, n'entre pas au meilleur athlète
ni au classement général et ne peut pas battre de record. Feuille de
résultats : « HM » ; export OpenPowerlifting : `G`.

**Classements** :

- par catégorie poids × âge sur le **total** (meilleur essai réussi de chaque
  mouvement ; bench only : meilleur bench). À égalité, le plus léger devant,
  puis celui qui a réalisé son total le premier. Aucun essai réussi dans un
  mouvement : « sans total » ;
- **abandon** : un athlète déclaré forfait après un premier essai jugé
  (bouton « Abandon » de la liste des athlètes) reste classé avec ce qu'il a
  réalisé ; ses essais restants ne sont pas tentés. Avec un total complet, il
  garde son rang ; sinon il apparaît « Abandon ». Un forfait avant le premier
  essai n'apparaît pas ;
- **classique et équipé** : chaque athlète a sa division (fiche athlète,
  colonne facultative « Equipement » de l'import). Les deux sont classés à
  part (« … · Équipé »), chacun avec ses coefficients GL, ses records (colonne
  « equipement » des records) et son équipement dans l'export
  OpenPowerlifting (« Raw » ou « Single-ply ») ;
- **meilleur athlète**, femmes et hommes (et équipé à part), en points IPF GL :

| Points GL | A | B | C |
|---|---|---|---|
| Total, hommes | 1199,72839 | 1025,18162 | 0,00921 |
| Total, femmes | 610,32796 | 1045,59282 | 0,03048 |
| Bench, hommes | 320,98041 | 281,40258 | 0,01008 |
| Bench, femmes | 142,40398 | 442,52671 | 0,04724 |
| Équipé : total, hommes | 1236,25115 | 1449,21864 | 0,01644 |
| Équipé : total, femmes | 758,63878 | 949,31382 | 0,02435 |
| Équipé : bench, hommes | 381,22073 | 733,79378 | 0,02398 |
| Équipé : bench, femmes | 221,82209 | 357,00377 | 0,02937 |

`points = 100 × résultat / (A − B × e^(−C × poids de corps))`. Calculs dans
`app/Services/AttemptService.php` (règles et ordre), `RefereeService.php`
(arbitres) et `IpfRankingService.php` (classements). À relire avec le
règlement technique IPF / FFForce en vigueur.

## Records (IPF)

Chaque organisateur tient ses tables de records dans **Records** (en haut à
droite de l'administration) : niveaux **régional**, **national** (Record de
France) et **international**, par sexe, catégorie de poids, catégorie d'âge
(« Open » vaut pour tous les âges) et mouvement (squat, développé couché,
soulevé de terre, total). Saisie une par une ou **import CSV** (« ; » ou
« , ») :

```
niveau;sexe;categorie_poids;categorie_age;mouvement;charge;detenteur;club;date;lieu
national;F;-63 kg;Open;squat;180;Jeanne Exemple;Club A;12/05/2025;Lyon
```

Une ligne remplace le record existant de mêmes niveau, sexe, catégories et
mouvement. Les catégories s'écrivent comme dans les compétitions.

- **Avant l'essai** : une barre plus lourde qu'un record est annoncée sur
  l'écran salle, le bandeau OBS et la régie (« Tentative de record de
  France »). Le total est vérifié sur le soulevé de terre.
- **Après un essai valide** : le record battu est signalé (« Record de
  France battu ») et attend la validation de l'organisateur dans **Records ›
  À valider**. Valider met la table à jour (charge, athlète, club, date,
  compétition) ; rejeter la laisse telle quelle. Une correction du jury en
  « non valide » retire le signalement.
- **Niveau de la compétition** (fiche compétition, IPF) : un record d'un
  niveau supérieur, par exemple un Record de France en compétition
  régionale, est annoncé **« non officiel »** et n'est jamais homologué ; il
  apparaît pour information sous la liste à valider.

## Feuille de résultats

Le tableau de bord de la compétition propose **Résultats PDF** et
**Résultats CSV**, à tout moment : « Résultats provisoires » tant que la
compétition n'est pas clôturée, « Résultats officiels » ensuite.

- **Max reps** : une table par barre et catégorie de poids (rang,
  répétitions), puis le classement général à l'indice s'il existe.
- **IPF** : une table par catégorie poids × âge (rang, poids de corps, les
  trois essais de chaque mouvement, total, points GL), puis le meilleur
  athlète femmes et hommes. Dans le PDF, essai réussi en vert, raté barré en
  rouge ; dans le CSV, un essai raté s'écrit « -130 ».
- Le PDF (A4, paysage en 3 mouvements) reprend le nom, la couleur et le logo
  de l'organisateur (PNG ou JPEG). Le CSV (« ; », UTF-8) s'ouvre dans Excel.
- **Export OpenPowerlifting** (IPF seulement) : un zip avec `meet.csv` et
  `entries.csv` au format des compétitions d'OpenPowerlifting (dépôt
  opl-data), la fédération au choix (FFForce, IPF, WRPF). Essai raté en
  négatif (`-72.5`), essai non tenté vide, « DQ » sans total, catégorie
  « 63 » ou « 84+ », division = catégorie d'âge, équipement « Raw ». Seule
  l'année de naissance est exportée (pas la date).

## Interfaces

**Administration** (connexion requise) :

| Menu | Pages |
|---|---|
| Préparation | Compétition (date, lieu, barre à vide et colliers) · Catégories et barres · Athlètes · **Importer les inscriptions** (CSV de la plateforme, aperçu avant import, sans doublons ; barre obligatoire en max reps, division classique / équipé facultative en IPF) · Ordre de passage (groupes) |
| Écrans | **Connecter un appareil** (`/appareils`) : QR code de chaque adresse (régie, écrans, classement, administration, page publique), à scanner ou à imprimer |
| Jour J | **Pesée** (poids de corps, case **hors match** avec son motif, saisie rapide au clavier ; en IPF : n° de tirage, premières barres) · **Racks**, page à part (hauteur du rack et des sécurités, pas de sécurités au squat ; en IPF : rack squat, rack et sécurités bench) · **Régie** (max reps : démarrer / compter / terminer ; IPF : barre chargée et chrono, décision de secours, ordre du tour, feuille de vague et annonces ; + bloc **pause**) · **Jury** (IPF : lampes et cartons, corrections, essais à refaire, historique) |

**Écrans** (publics, sans connexion). Chaque compétition a ses propres
adresses, avec son code public de 6 caractères : `/c/{code}/live`,
`/c/{code}/chargeurs`… Les adresses courtes ci-dessous (`/live`…) mènent à la
compétition en cours ; la page **Connecter un appareil** donne les adresses
exactes et leurs QR codes.

**Plusieurs plateaux** (page **Ordre de passage**, bloc « Plateaux ») :
« Ajouter un plateau », renommer, supprimer (pas le premier, ni un plateau
occupé : ses groupes reviennent au premier, ses codes d'accès sont
déconnectés), et le plateau de chaque groupe dans son en-tête. Chaque plateau
déroule ses groupes en parallèle ; les athlètes sans groupe passent sur le
premier. Le tableau de bord montre ce qui se passe sur chaque plateau.
`/c/{code}/…` est le plateau 1 ; les écrans des
autres plateaux sont à `/c/{code}/p/{n}/live`, `/p/{n}/chargeurs`,
`/p/{n}/chauffe` et `/p/{n}/ecran/…` (OBS), n = numéro du plateau. Le
classement reste commun à la compétition. Connecter un appareil et les
lanceurs listent les écrans de chaque plateau ; la régie, la feuille de
match, la régie passage, le jury et les arbitres travaillent sur le plateau de
leur code d'accès (l'organisateur choisit par des onglets).

| Écran | Adresse | Contenu |
|---|---|---|
| Écran salle | `/live` | Change seul : athlète en préparation → passage en cours (répétitions géantes) → pause (« Retour dans mm:ss ») |
| Scène OBS « Préparation » | `/ecran/preparation` | Toujours le prochain athlète et sa charge |
| Scène OBS « Passage » | `/ecran/passage` | **Bandeau bas d'écran** (format large ~5,5:1) : athlète, charge, répétitions, prochain ; entre deux passages, le dernier résultat |
| Scène OBS « Pause » | `/ecran/pause` | Compte à rebours de la pause |
| Chargeurs-pareurs | `/chargeurs` | Charge, **disques par côté** aux couleurs IPF, hauteur du rack et des sécurités (hauteur seule au squat), athlète suivant et alerte « Changement de charge » |
| Salle de chauffe | `/chauffe` | **Ordre de passage** en direct : l'athlète sur le banc (en IPF avec le **chrono de l'essai**), **compte à rebours de la pause**, puis les 12 prochains avec leur rang (1 = le prochain), leur barre et leur groupe ; suit aussitôt les passages, forfaits et changements d'ordre. `/chauffe?n=15` pour en afficher plus |
| Classement | `/classement` | Par catégorie (barre × poids × âge) ou **général** (indice e1RM × GL), filtres |
| Classement en ligne | page Vercel `/c/{code}` | Le même classement pour le public, sur téléphone, mis à jour par le serveur ; une page par compétition publiée (bouton « Publier en ligne » du tableau de bord) ([docs/classement-en-ligne.md](docs/classement-en-ligne.md)) |
| Arbitre (IPF) | `/arbitre` | Tablette ou téléphone d'un arbitre, ouvert avec le code d'accès de son poste : quatre ronds (blanc, rouge, bleu, jaune) pour voter d'un geste, ajout d'un carton, lampes de la décision |

En IPF, les mêmes adresses passent seules en version IPF : écran salle avec
chrono, lampes et cartons, et feuille de la vague ; bandeau OBS avec chrono
puis lampes ; chargeurs avec le rack du mouvement et les 3 essais suivants ;
salle de chauffe avec l'ordre du tour ; classement par catégorie et meilleur
athlète.

## Apparence de l'organisateur

Chaque organisateur règle, dans **Apparence** (en haut à droite de
l'administration), le **nom du club**, la **couleur principale** et le
**logo** (PNG, JPEG ou WebP, 400 Ko au plus, gardé dans la base). Ils
s'appliquent à toutes ses compétitions : administration, écran salle,
chargeurs, salle de chauffe, bandeau OBS, classements, régie et arbitres ; la
page en ligne reprend le nom et la couleur. Les couleurs officielles IPF
(lampes, cartons, disques) ne changent pas. Sans réglage : la charte Force
Occitane ci-dessous.

## Charte graphique

Toutes les pages suivent la charte du club Force Occitane : **noir, blanc,
rouge**. Le rendu doit être sportif, puissant, sobre et premium, jamais
« affiche amateur », « template » ou « gaming ».

### Couleurs

| Couleur | Hex | Nom Tailwind | Usage |
|---|---|---|---|
| Rouge | `#D71920` | `force-red` | Accent : NOM de l'athlète, chiffres clés, bandeaux, podium |
| Rouge foncé | `#9E1117` | `force-red-dark` | Dégradés des bandeaux, survol des boutons rouges |
| Noir | `#0A0A0A` | `force-black` | Titres, texte principal, blocs de statut |
| Anthracite | `#1C1C1C` | `force-charcoal` | Fonds sombres : bandeau « Prochain », en-têtes de groupes |
| Gris clair | `#E8E8E8` | `force-gray` | Fond « papier » des pages |
| Blanc | `#FFFFFF` | `white` | Cartes, texte sur fond sombre ou rouge |

Équilibre visé : environ **60 % de gris clair et de blanc, 25 % de noir, 15 %
de rouge au maximum**. Le rouge est un accent, jamais un fond de page.

### Typographies (deux au maximum)

- **Anton** pour les titres et les chiffres : capitales, condensé, épais.
  Italique simulée (inclinaison de −8°) pour le NOM et les titres d'annonce.
  Classe Tailwind : `font-display`.
- **Montserrat** pour tout le reste. Les sous-titres sont en capitales avec un
  large interlettrage. Classe : `font-sans`, la police par défaut.
- Les deux polices sont **servies par l'application** (paquets Fontsource) :
  l'affichage reste correct sans internet dans la salle.

**Hiérarchie** : le prénom en noir, le **NOM en rouge et plus grand**. Les
chiffres de performance sont très gros, avec une unité « KG » plus petite.

### Éléments graphiques

Ces composants sont prêts à l'emploi, définis dans `resources/css/app.css` :

| Classe | Élément |
|---|---|
| `fo-paper` | Fond « papier » gris clair à fines diagonales |
| `fo-kicker` | Petit titre en Montserrat gras, en capitales, très espacé |
| `fo-skew` | Italique simulée (NOM, titres d'annonce) |
| `fo-band`, `fo-band-black` | Bandeau incliné rouge (dégradé) ou noir, texte redressé |
| `fo-rank`, `fo-rank-podium` | Carré de rang : noir, ou rouge pour le podium |
| `fo-corner` | Coin rouge coupé, **un seul par écran** au maximum |

Les angles sont francs (arrondis de 2 à 4 px au plus).

### Logo

- Toujours présent, jamais déformé, recoloré, rogné ni recouvert.
- Il est placé sur fond clair (silhouette noire) : c'est pourquoi l'en-tête de
  l'administration est blanc, souligné de rouge.
- Il garde un espace libre autour de lui.

### Couleurs fonctionnelles (hors charte, pour la lisibilité)

- **Disques** de l'écran chargeurs : les couleurs IPF (rouge 25, bleu 20,
  jaune 15, vert 10, blanc 5 kg, noir 2,5, chrome 1,25), indispensables aux
  chargeurs.
- **Pastille du sexe** : rose pour les femmes, bleu pour les hommes.
- **Badges des catégories d'âge** : couleurs pastel dans les listes de
  l'administration.

Ces couleurs restent petites et ne servent qu'à repérer une information.

### À éviter

Trophées, médailles dessinées, éclairs, flammes, néon, 3D appuyée,
pictogrammes décoratifs, accumulation de formes rouges, textures fortes. Le
vide fait partie du design : on ne remplit pas un espace pour éviter qu'il
soit vide.

Les couleurs sont définies dans `tailwind.config.js` et les composants dans
`resources/css/app.css`. La page publique du classement en ligne reprend les
mêmes couleurs et les mêmes polices.

## Temps réel et fiabilité

- **La base de données est la seule source de vérité.**
  - Chaque +1 / −1 est une requête HTTP qui fait une transaction SQL
    verrouillée (`SELECT … FOR UPDATE`).
  - L'écran affiche la valeur renvoyée par la base. Deux tablettes peuvent
    compter en même temps sans erreur, et le compteur ne passe jamais sous
    zéro.
- **Le WebSocket (Laravel Reverb) ne sert qu'à aller plus vite.**
  - Au chargement, à la reconnexion et toutes les 30 s, les écrans relisent
    l'état complet sur `/api/competition/live`.
  - Si le temps réel tombe, le comptage continue et les écrans se rattrapent
    seuls.
- **Chaque modification du compteur est tracée** dans `repetition_events`, pour
  retrouver l'historique d'un passage en cas de doute.
- **Le compte à rebours de la pause** part de l'heure de fin donnée par le
  serveur. Chaque écran corrige l'écart de sa propre horloge.

## Déploiement (Docker)

Le même paquet tourne à l'identique sur Mac et sur PC Windows, avec seulement
**Docker Desktop** à installer (ni PHP, ni MySQL, ni MAMP). Installation,
fichier `.env`, import des données, réseau et pare-feu :
[docs/docker.md](docs/docker.md).

| Service | Rôle |
|---|---|
| `mysql` | MySQL 8, données dans un volume Docker conservé |
| `app` | Le site (port 8000), migrations appliquées au démarrage |
| `reverb` | Le temps réel (port `REVERB_PORT`) |
| `sauvegarde` | Copie de la base toutes les 15 min dans `sauvegardes/` |
| `en-ligne` | Envoi du classement en ligne (seulement si configuré) |

Les services redémarrent seuls : après une coupure de courant, il suffit que
Docker Desktop se relance.

Commandes utiles, à lancer dans le dossier du projet :

```bash
docker compose ps                               # état des services
docker compose logs -f app                      # journal du site
docker compose exec app php artisan fo:compte   # créer un compte organisateur, changer un mot de passe
docker compose --profile en-ligne stop          # tout arrêter (données conservées)
```

## Développement

Prérequis : PHP 8.2 ou plus, Composer, Node.js 20 ou plus, MySQL ou MariaDB.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan reverb:install      # identifiants du temps réel dans .env
npm install
php artisan migrate --seed
```

Puis, dans trois terminaux :

```bash
php artisan serve               # le site (http://localhost:8000)
php artisan reverb:start        # le temps réel
npm run dev                     # styles et scripts (Vite)
```

**Jeux de données** :

Toutes les données de démonstration sont **fictives** : aucune personne
réelle.

- `php artisan migrate --seed` crée les comptes de démonstration et une
  compétition de test (max reps, développé couché).
- `php artisan db:seed --class=TestCompetitionSeeder` ajoute une
  **compétition de test** max reps sur une base existante :
  - la grille IPF, Junior / Senior / Master, les barres ;
  - 30 athlètes fictifs en groupes de passage ;
  - quelques athlètes non pesés ou sans réglages de banc.
- `php artisan db:seed --class=IpfTestCompetitionSeeder` ajoute deux
  **compétitions IPF de test** (3 mouvements et bench only), athlètes
  fictifs pesés, en deux vagues.

## Comptes et rôles

Chaque compétition appartient à l'admin qui l'a créée : un admin ne voit et
ne modifie que ses compétitions (les données de démonstration, sans
propriétaire, restent ouvertes à tous). Après la connexion, l'admin arrive
sur **Mes compétitions** ; la flèche **→** fait entrer dans une compétition
(le menu Préparation / Jour J / Écrans travaille alors sur elle), **← Sortir**
ramène à la liste. Démarrer, clôturer, régler ou supprimer se fait depuis le
tableau de bord de la compétition.

**Régie et arbitres : codes d'accès.** Dans une compétition, Jour J →
**Accès régie et arbitres** crée des codes à usage unique (`K7Q-4MZ`, avec QR
code) : régie complète ; en IPF, feuille de match, régie passage, jury, et un
code par poste d'arbitre. Avec plusieurs plateaux, chaque code est celui d'un
plateau. La tablette ou le téléphone saisit le code sur `…/acces` (bouton
« J'ai un code » de la page de connexion) ou scanne son QR code puis valide :
il est connecté à cette compétition seulement, avec ce rôle et sur ce plateau,
jusqu'à la clôture ou jusqu'à « Déconnecter ». Un code ne sert qu'une
fois ; « Remplacer » en donne un nouveau (tablette en panne). Pas de compte à
créer.

**IPF : la table sur deux appareils.** Au lieu d'une « Régie complète », la
table peut se partager entre deux codes : la **Feuille de match**
(`/regie/feuille` : feuille de vague et annonces des essais suivants) et la
**Régie passage** (`/regie/passage` : barre à charger, lancement et chrono,
décision de secours, ordre du tour, pause). Chaque code ne
voit et ne fait que sa partie (le serveur refuse le reste). L'organisateur et
la régie complète passent d'une page à l'autre par des onglets.

| Accès | Pour qui | Ce qu'il ouvre |
|---|---|---|
| Compte organisateur (admin) | Toi et les organisateurs que tu crées | Ses compétitions : préparation, pesée, régie, écrans, codes d'accès |
| Code « Régie » | Tablette de la table | La régie (avec la pause) d'une seule compétition ; rien d'autre |
| Code « Arbitre » | Téléphone ou tablette d'un arbitre | La page arbitre de son poste, pour une seule compétition |

Il n'y a plus de comptes `regie` : ils ont été remplacés par les codes.

Créer un compte organisateur, ou changer le mot de passe d'un compte :
`php artisan fo:compte` (sous Docker : `docker compose exec app php artisan
fo:compte`).

- Le mot de passe se saisit masqué. Il faut au moins 12 caractères, avec
  majuscules, minuscules, chiffres et symboles.
- Il n'est jamais passé en option de la commande, pour ne pas rester dans
  l'historique du terminal.

Pas d'inscription libre, de suppression de compte ni de réinitialisation par
e-mail : les comptes organisateurs se créent avec `fo:compte`. Chacun change
son mot de passe dans « Mon compte ».

Comptes de **démonstration** du seeder, à n'utiliser qu'en local :
`admin@force-occitane.test`, mot de passe `password`. ⚠️ À supprimer ou à changer avant une vraie compétition.

## Données personnelles

- Le **dépôt est public** : il ne contient aucune donnée réelle (athlètes de
  démonstration fictifs) ni aucun secret (`.env` n'est jamais commité, les
  mots de passe de la base sont générés par les lanceurs).
- L'**import** des inscriptions ne garde ni l'e-mail ni le paiement.
- La **page en ligne** ne reçoit pas les dates de naissance. Elle ne reçoit
  pas le poids de corps en max reps ; en IPF, il est publié, comme sur une
  feuille de résultats (il départage les égalités).

Une fois la compétition clôturée :

```bash
php artisan fo:purger-donnees              # anonymise ; les résultats sont conservés
php artisan fo:purger-donnees --supprimer  # efface athlètes et passages
```

La commande retire aussi la page de la compétition du classement en ligne. Elle refuse une
compétition qui n'est pas terminée et demande confirmation.

## Tests

```bash
php artisan test                    # 349 tests (SQLite en mémoire)
./scripts/tests-navigateur.sh       # 13 tests dans un vrai Chrome (Laravel Dusk)
./scripts/couverture.sh             # couverture de code (PCOV), voir docs/couverture.md
cd ../classement-en-ligne && npm test   # API du classement en ligne
```

- **La suite couvre** :
  - catégories et âge, classement et ex æquo, ordre de passage par groupes ;
  - comptage concurrent, compteur jamais négatif ;
  - pesée, import CSV (doublons, réimport, encodage Excel) ;
  - calcul des disques, minuteur de pause, publication en ligne ;
  - IPF : pesée, ordre par vague et par tour, règles d'annonce et de
    changement, délai d'une minute, arbitres (1 à 3, cartons), correction
    jury, totaux, classements et points GL, une compétition entière
    simulée de bout en bout ;
  - IPF, suite : abandon, essai à refaire, page du jury, feuille de match et
    régie passage, divisions classique / équipé, records (détection, non
    officiels, validation, import) ;
  - plusieurs plateaux : moteur en parallèle, régie, arbitres, jury, écrans
    et gestion par plateau ;
  - grilles de catégories, feuille de résultats PDF / CSV, export
    OpenPowerlifting, apparence de l'organisateur ;
  - rôles, codes d'accès et accès publics.
- **Sur MySQL** (verrous de ligne réels), avec une base de test dédiée :
  `DB_CONNECTION=mysql DB_DATABASE=force_occitane_test … php artisan test`.
- **Tests navigateur** :
  - le script lance son propre serveur sur `database/dusk.sqlite` et ne
    touche jamais la base de travail ;
  - ne pas utiliser `php artisan dusk` ;
  - après une mise à jour de Chrome : `php artisan dusk:chrome-driver --detect`.

## Architecture

**Stack** :

- serveur : Laravel 12 (PHP 8.4), MySQL 8, Laravel Reverb (WebSocket) ;
- interface : Blade, Tailwind CSS, Alpine.js et JavaScript sans framework,
  Laravel Echo, Vite ; polices Anton et Montserrat servies localement ;
- outils et déploiement : PHPUnit, Laravel Dusk, Pint, Docker.

```
app/
├── Console/Commands/      fo:compte, fo:publier-classement, fo:purger-donnees, fo:code-ecrans
├── Events/                PassageStarted, RepetitionUpdated, PassageFinished,
│                          CompetitionUpdated, RankingUpdated (diffusés par Reverb)
├── Http/Controllers/
│   ├── Admin/             Compétitions, catégories et grilles, barres, athlètes, import
│   │                      CSV, ordre de passage et plateaux, pesée, codes d'accès,
│   │                      records, feuille de résultats et exports
│   ├── Api/               État en direct et classement (lecture publique)
│   ├── Regie/             Régie et actions (démarrer, +1, −1, terminer) ; régie IPF,
│   │                      feuille de match, régie passage
│   ├── Jury/              Page du jury : corrections, essais à refaire, historique
│   ├── AccesController    Saisie d'un code d'accès
│   ├── ArbitreController  Page arbitre, postes et votes
│   ├── AppareilsController  QR codes des adresses (Connecter un appareil)
│   ├── LiveController     Écran salle, scènes OBS, chargeurs, salle de chauffe
│   ├── ThemeController    Apparence de l'organisateur, logo
│   └── PauseController    Pilotage de la pause
├── Models/                Competition, Platform, WeightCategory, AgeCategory, Bar, Athlete,
│                          PassageGroup, PassageGroupCategory, Passage, RepetitionEvent,
│                          Attempt (essais IPF), RefereeDecision, Reattempt,
│                          JuryCorrection, Record, BrokenRecord, AccessCode, User
└── Services/
    ├── PassageService           Démarrer / +1 / −1 / terminer (transactions verrouillées)
    ├── RankingService           Classement par barre × catégorie, ex æquo
    ├── PassageOrderService      Ordre de passage par groupes
    ├── CategoryService          Détection des catégories de poids et d'âge
    ├── PlateLoadingService      Disques par côté (couleurs IPF)
    ├── PauseService             Minuteur de pause
    ├── AthleteImportService     Import du CSV des inscriptions
    ├── LiveStateService         État complet envoyé aux écrans
    ├── OnlineRankingPublisher   Envoi du classement en ligne
    ├── CompetitionService       Démarrage, clôture, athlètes courant et suivants
    ├── WeighInService           IPF : n° de tirage, premières barres
    ├── AttemptService           IPF : ordre des essais, annonces, décisions, totaux
    ├── RefereeService           IPF : postes et votes des arbitres, cartons
    ├── IpfStateService          IPF : état envoyé à la régie et aux écrans
    ├── IpfRankingService        IPF : classements par catégorie et points GL
    ├── GeneralRankingService    Max reps : classement général à l'indice
    ├── RecordService            IPF : records menacés, battus, validés
    ├── RecordImportService      Import CSV des records
    ├── ResultSheetService       Feuille de résultats (PDF, CSV)
    ├── OpenPowerliftingExportService  Export meet.csv / entries.csv
    ├── CategoryGridService      Grilles de catégories des fédérations
    ├── AccessCodeService        Codes d'accès à usage unique
    ├── ThemeService             Apparence de l'organisateur
    ├── QrCodeService            QR codes, adresse du serveur sur le réseau
    ├── CurrentPlatformService   Plateau de la requête (code, onglet, adresse /p/{n})
    └── CurrentCompetitionService  Compétition active

resources/js/              regie, live (écran salle et scènes), bandeau (OBS passage),
                           chargeurs, chauffe, classement, pause-gestion, pause-clock ;
                           IPF : regie-ipf, arbitre, jury, ecrans-ipf, classement-ipf
docker/, Dockerfile, docker-compose.yml   Déploiement
scripts/                   Lanceurs (.sh / .ps1), tests navigateur, couverture
../classement-en-ligne/    Page publique et API Vercel (dépôt séparé)
```

Les contrôleurs restent fins : toute la logique métier (transactions, verrous,
calculs) vit dans `app/Services`.

## Modèle de données

- `competitions` : nom, date, lieu, statut, **format** (max reps, IPF 3
  mouvements, bench only) et mouvement, poids de la barre à vide et des
  colliers, publication en ligne ; en IPF : nombre d'arbitres, niveau des
  records, calcul de l'âge.
- `plateaux` : le ou les plateaux de la compétition (au moins « Plateau 1 »)
  et ce qui s'y passe : athlète en cours, état de la pause (fin, temps
  restant, message) ; en IPF, essai en cours et fin du chrono.
- `weight_categories` et `age_categories` : bornes configurables par
  compétition.
- `bars` : barres proposées par compétition et par sexe, en `DECIMAL(6,2)`.
  Une barre choisie par un athlète ne peut pas être supprimée, et sa charge
  est verrouillée dès qu'elle a servi.
- `athletes` :
  - identité, sexe, date de naissance, club ;
  - poids de corps (vide avant la pesée), hauteur du rack et des sécurités
    (et, en IPF, celles du squat), n° de tirage ;
  - catégories (avec un indicateur « corrigée à la main ») et barre ;
  - groupe individuel, ordre, statut ;
  - référence d'inscription (pour le réimport).
- `passage_groups` et `passage_group_categories` : groupes de passage (chacun
  sur un plateau) et catégories qui leur sont affectées.
- `passages` : le passage d'un athlète (répétitions, statut, horodatage).
- `repetition_events` : l'historique de chaque modification du compteur.
- `essais` (IPF) : les 3 essais de chaque mouvement (charge annoncée, statut,
  changements, délai d'annonce, décision, qui a décidé, correction jury).
- `decisions_arbitre` (IPF) : la lampe et les cartons de chaque arbitre pour
  chaque essai.
- `essais_rejoues` et `corrections_jury` (IPF) : historique du jury (essais à
  refaire avec leur motif, décisions corrigées, et qui a décidé).
- `records` et `records_battus` (IPF) : tables de records de l'organisateur
  (niveau, division, catégories, mouvement) et records battus à valider.
- `codes_acces` : codes à usage unique (rôle, poste d'arbitre, plateau).
- `users` : comptes organisateurs, avec leur apparence (nom, couleur, logo).

## Documentation

| Fichier | Contenu |
|---|---|
| [docs/jour-j.md](docs/jour-j.md) | Check-list de la veille à la clôture (avec la partie IPF) |
| [docs/plan-formats-competition.md](docs/plan-formats-competition.md) | Plan et choix des formats max reps et IPF |
| [docs/plan-espace-competitions.md](docs/plan-espace-competitions.md) | Plan : compétitions par admin, codes d'accès, adresses par compétition |
| [docs/docker.md](docs/docker.md) | Installation et déploiement sous Docker (Mac, Windows), données, réseau |
| [docs/classement-en-ligne.md](docs/classement-en-ligne.md) | Mise en place du classement public sur Vercel |
| [docs/couverture.md](docs/couverture.md) | Mesure de la couverture de code |
