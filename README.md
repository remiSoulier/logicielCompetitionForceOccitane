# Force Occitane — Challenge Développé Couché

Application web de gestion en temps réel d'une compétition de développé couché
(force athlétique) : administration de la compétition, régie du comptage de
répétitions, écran TV public et classement en direct.

## Sommaire

- [Fonctionnement](#fonctionnement)
- [Architecture](#architecture)
- [Installation](#installation)
- [Comptes de démonstration](#comptes-de-démonstration)
- [Lancer l'application](#lancer-lapplication)
- [Tests](#tests)
- [Modèle de données](#modèle-de-données)

## Fonctionnement

Chaque athlète est défini par trois informations indépendantes :

1. une **catégorie de poids de corps** (ex. `+100 kg`), propre à chaque sexe ;
2. une **catégorie d'âge** (ex. `Junior`), selon la règle FFForce : l'**âge
   atteint dans l'année civile de la compétition**, quelle que soit la date
   d'anniversaire ;
3. une **barre** : la charge choisie par l'athlète à l'inscription parmi les
   barres proposées à son sexe (ex. Hommes 60 / 80 / 100 / 120 kg), **quelle
   que soit sa catégorie**.

Ces dimensions sont stockées séparément en base (`weight_categories`,
`age_categories`, `bars`) et jamais concaténées en texte libre. Les catégories
de poids et d'âge sont **détectées automatiquement** à partir du poids et de la
date de naissance, avec possibilité de correction manuelle par
l'administrateur. Si aucune catégorie ne correspond (ou si plusieurs
correspondent à cause d'un chevauchement de bornes), l'application le signale
clairement plutôt que d'affecter une catégorie au hasard.

Les inscriptions arrivent d'un formulaire externe : l'administrateur saisit
chaque athlète avec la barre choisie, et peut la corriger à tout moment.

Le **classement** compare uniquement les athlètes ayant poussé la même barre
dans les mêmes catégories : un podium par combinaison barre × catégorie de
poids × catégorie d'âge.

Quatre interfaces :

| Interface | URL | Accès |
|---|---|---|
| Administration | `/admin` | Authentifié |
| Régie (comptage) | `/regie` | Authentifié |
| Écran TV | `/live` | Public |
| Classement | `/classement` | Public |

Le workflow d'un passage :

```
Athlète à venir → Préparation de la charge → Démarrer le passage
→ Comptage (+1 / -1) → Terminer le passage → Résultat enregistré
→ Athlète suivant affiché avec sa charge
```

Le compteur de répétitions est **entièrement piloté par le serveur** : chaque
clic +1/-1 déclenche une requête HTTP qui exécute une transaction SQL
(`SELECT ... FOR UPDATE`), et c'est la valeur renvoyée par la base de données
qui est affichée — jamais un simple `compteur++` côté JavaScript. La base de
données reste la seule source de vérité ; le WebSocket (Reverb) ne sert qu'à
pousser les mises à jour plus vite. Au chargement (ou à la reconnexion), les
écrans `/live`, `/classement` et `/regie` refont toujours un `GET` sur l'API
avant d'écouter le WebSocket, pour ne jamais rester bloqués sur un état
obsolète.

Toute modification du compteur (incrément, décrément, correction) est tracée
dans la table `repetition_events`, qui permet de retrouver l'historique exact
d'un passage en cas de doute pendant la compétition — sans jamais remplacer
`passages.repetitions`, qui reste la valeur officielle.

## Architecture

```
app/
├── Events/                 PassageStarted, RepetitionUpdated, PassageFinished,
│                           CompetitionUpdated, RankingUpdated (diffusés via Reverb)
├── Exceptions/             DomainActionException (erreurs métier, jamais de stack trace)
├── Http/
│   ├── Controllers/
│   │   ├── Admin/          Dashboard, Competition, Athlete, catégories, ordre de passage
│   │   ├── Api/            État live + classement (lecture publique)
│   │   └── Regie/          Écran régie + actions (start/finish/increment/decrement)
│   └── Requests/Admin/     Validation serveur de tous les formulaires admin
├── Models/                 Competition, WeightCategory, AgeCategory,
│                           CompetitionCategory, Athlete, Passage, RepetitionEvent
└── Services/
    ├── CategoryService.php        Détection des catégories de poids et d'âge
    ├── CompetitionService.php     Démarrage / clôture / athlète courant-suivant
    ├── PassageService.php         Démarrage / +1 / -1 / fin de passage (transactionnel)
    ├── RankingService.php         Classement par barre × catégorie, gestion des égalités
    ├── LiveStateService.php       Sérialisation de l'état partagée par l'API et les events
    └── CurrentCompetitionService.php  Résout la compétition « active » (session)

resources/
├── css/app.css              Thème Force Occitane (rouge/noir, Montserrat + Inter)
├── js/{app,bootstrap,regie,live,classement}.js
└── views/{admin,regie,live,classement,layouts}/

database/
├── migrations/
├── factories/
└── seeders/CompetitionSeeder.php   Compétition de démo + catégories + 20 athlètes

routes/web.php               Toutes les routes (web + API interne), voir la liste complète
                              avec `php artisan route:list`
```

Les contrôleurs restent volontairement fins : toute la logique métier
(transactions, verrous, calculs de catégorie/classement) vit dans
`app/Services`.

## Installation

Prérequis : PHP 8.3+, Composer, Node.js 18+ (20+ recommandé), MariaDB/MySQL.

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
```

Générez les identifiants Reverb (WebSocket) dans `.env` :

```bash
php artisan reverb:install
```

Configurez la base de données dans `.env` :

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=force_occitane
DB_USERNAME=force_occitane
DB_PASSWORD=un_mot_de_passe_dev
```

Puis :

```bash
php artisan migrate --seed
npm run build
```

`--seed` crée une compétition de démonstration complète : catégories de poids
IPF par sexe, catégories d'âge Junior (subjuniors inclus), Senior et Master
(Masters 1 à 4), barres 40 / 50 / 100 kg pour les femmes et 80 / 100 / 150 /
200 kg pour les hommes, **90 athlètes réels** dont les 16 champions Open,
répartis en 5 groupes de passage, ainsi que le compte administrateur ci-dessous.

Les athlètes proviennent des résultats des Championnats de France de
développé couché FFForce (Le Crès, 26/02/2026) publiés par OpenPowerlifting
(`database/seeders/data/ffforce_2616_dc.csv`, colonnes réduites au strict
nécessaire). La barre de chaque athlète est la plus lourde de son sexe ne
dépassant pas 70 % de son record au développé couché.

## Données personnelles

Les athlètes (noms, dates de naissance, poids) ne sont utiles que le temps de
la compétition. Une fois celle-ci clôturée :

```bash
php artisan fo:purger-donnees              # anonymise, résultats conservés
php artisan fo:purger-donnees --supprimer  # efface athlètes et passages
```

La commande refuse une compétition qui n'est pas terminée et demande
confirmation.

## Comptes et rôles

Deux niveaux d'accès :

| Rôle | Accès |
|---|---|
| `admin` | Tout : compétitions, athlètes, catégories, barres, ordre de passage, régie |
| `regie` | Comptage uniquement : régie, classement et écran TV (toute page `/admin` renvoie vers la régie) |

Créer un compte ou changer le rôle / le mot de passe d'un compte existant :

```bash
php artisan fo:compte
```

Le mot de passe se saisit en masqué et doit compter au moins 12 caractères,
avec majuscules, minuscules, chiffres et symboles (en production, il est aussi
refusé s'il figure dans une fuite de données connue). Il n'est jamais passé en
option de la commande, pour ne pas rester dans l'historique du terminal.

Comptes de **démonstration** créés par le seeder, pour le développement local
uniquement :

| Email | Rôle | Mot de passe |
|---|---|---|
| `admin@force-occitane.test` | admin | `password` |
| `regie@force-occitane.test` | regie | `password` |

⚠️ Ne jamais utiliser ces comptes en conditions réelles : créer de vrais
comptes avec `php artisan fo:compte`, puis supprimer ou changer ceux de démo.

L'inscription libre, la suppression de compte et la réinitialisation du mot
de passe par e-mail sont désactivées : c'est un outil fermé pour le staff du
club. Un mot de passe oublié se réinitialise par un administrateur avec
`php artisan fo:compte` ; chacun peut changer le sien dans « Mon compte ».

## Lancer l'application

**Le jour de la compétition**, une seule commande (après avoir démarré MySQL) :

```bash
./scripts/demarrer-competition.sh      # ou : composer competition
```

Le script vérifie la base, les migrations et les ports, puis lance le site et
le serveur temps réel accessibles depuis le réseau local, et affiche les
adresses à ouvrir sur les tablettes et la TV (avec l'IP du Mac). Le
déroulé complet, de la veille à la clôture, est dans
[`docs/jour-j.md`](docs/jour-j.md).

**En développement**, trois process séparés :

```bash
php artisan serve            # application web
php artisan reverb:start     # serveur WebSocket temps réel
npm run dev                  # Vite (assets, à la place de `npm run build` en dev)
```

Puis ouvrez :

- `http://localhost:8000/admin` — préparation de la compétition (connectez-vous d'abord) ;
- `http://localhost:8000/regie` — comptage (tablette recommandée) ;
- `http://localhost:8000/live` — à projeter sur l'écran TV (16:9, aucune authentification) ;
- `http://localhost:8000/classement` — écran public de résultats.

## Tests

```bash
php artisan test
```

Par défaut la suite tourne sur SQLite en mémoire. Pour l'éprouver sur MySQL
(verrous de ligne réels), sur une base de test dédiée :

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=8889 DB_DATABASE=force_occitane_test \
DB_USERNAME=root DB_PASSWORD=root php artisan test
```

La suite couvre notamment : calcul de l'âge dans l'année civile de la compétition,
détection des catégories de poids/âge/complète, absence de catégorie
correspondante, démarrage/clôture de compétition, impossibilité de démarrer
deux passages simultanément, +1/-1, impossibilité de compteur négatif, fin de
passage, exclusion des forfaits de l'ordre de passage, classement et égalités,
permissions de la régie, accès public de `/live` et `/classement`.

### Tests navigateur (Laravel Dusk)

Un vrai Chrome clique dans les écrans qui reposent sur JavaScript : comptage
de la régie (boutons et barre d'espace), déplacement d'un groupe dans l'ordre
de passage sans rechargement, barres du formulaire athlète filtrées par sexe.

```bash
./scripts/tests-navigateur.sh
```

Le script lance son propre serveur (port 8127) sur une base SQLite dédiée,
`database/dusk.sqlite` : la base MAMP n'est jamais touchée, et les tests
s'arrêtent d'eux-mêmes s'ils visent une autre base. Ne pas utiliser
`php artisan dusk`, qui s'appuie sur `.env`. Après une mise à jour de Chrome :
`php artisan dusk:chrome-driver --detect`.

Couverture de code (PCOV) : `./scripts/couverture.sh`, voir `docs/couverture.md`.

## Modèle de données

- `competitions` — une compétition (nom, date, lieu, statut, athlète en cours).
- `weight_categories` / `age_categories` — bornes configurables par compétition
  (jamais codées en dur).
- `bars` — les barres proposées par compétition et par sexe
  (`DECIMAL(6,2)` pour autoriser des charges comme `102.5`), uniques par
  compétition et sexe. Une barre choisie par un athlète ne peut pas être
  supprimée.
- `athletes` — un athlète inscrit à une compétition, avec sa catégorie de
  poids, sa catégorie d'âge (nullables si aucune ne correspond) et la barre
  choisie.
- `passages` — le passage d'un athlète (répétitions, statut, horodatage).
  Séparé de `athletes` pour permettre plus tard plusieurs manches.
- `repetition_events` — historique de chaque modification du compteur, à des
  fins d'audit uniquement.

## Évolutions prévues (hors périmètre V1)

L'architecture (une table `passages` distincte, un `RankingService` isolé,
des catégories entièrement configurables) est pensée pour absorber sans
réécriture : plusieurs compétitions/manches, chronomètre, poids de barre
personnalisé, records, coefficients, classement relatif au poids de corps,
imports/exports CSV/XLSX/PDF, photos/logos, podiums, historique et
statistiques.
