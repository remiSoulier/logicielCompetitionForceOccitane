# Force Occitane — Logiciel de compétition de développé couché

Application web qui gère en temps réel une compétition de développé couché
« aux répétitions » du club Force Occitane :

- **préparation** : compétition, catégories, barres, athlètes, import des inscriptions, ordre de passage ;
- **jour J** : pesée, régie de comptage, pause entre les groupes ;
- **écrans** : écran de la salle, scènes OBS pour la diffusion, écran des chargeurs-pareurs, ordre de passage de la salle de chauffe, classement en direct, classement public en ligne.

Elle tourne sur un poste serveur dans la salle, sous **Docker** (Mac ou PC
Windows). Tablettes, écrans et OBS s'y connectent par le réseau local.

## Sommaire

- [Le jour J en bref](#le-jour-j-en-bref)
- [Fonctionnement](#fonctionnement)
- [Interfaces](#interfaces)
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

## Interfaces

**Administration** (connexion requise) :

| Menu | Pages |
|---|---|
| Préparation | Compétition (date, lieu, barre à vide et colliers) · Catégories et barres · Athlètes · **Importer les inscriptions** (CSV de la plateforme, aperçu avant import, sans doublons) · Ordre de passage (groupes) |
| Écrans | **Connecter un appareil** (`/appareils`) : QR code de chaque adresse (régie, écrans, classement, administration, page publique), à scanner ou à imprimer |
| Jour J | **Pesée** (poids de corps, hauteur du rack et des sécurités, saisie rapide au clavier) · **Régie** (démarrer / compter / terminer, + bloc **pause** : durée, ± minutes, arrêter / reprendre, terminer) |

**Écrans** (publics, sans connexion) :

| Écran | Adresse | Contenu |
|---|---|---|
| Écran salle | `/live` | Change seul : athlète en préparation → passage en cours (répétitions géantes) → pause (« Retour dans mm:ss ») |
| Scène OBS « Préparation » | `/ecran/preparation` | Toujours le prochain athlète et sa charge |
| Scène OBS « Passage » | `/ecran/passage` | **Bandeau bas d'écran** (format large ~5,5:1) : athlète, charge, répétitions, prochain ; entre deux passages, le dernier résultat |
| Scène OBS « Pause » | `/ecran/pause` | Compte à rebours de la pause |
| Chargeurs-pareurs | `/chargeurs` | Charge, **disques par côté** aux couleurs IPF, hauteur du rack et des sécurités, athlète suivant et alerte « Changement de charge » |
| Salle de chauffe | `/chauffe` | **Ordre de passage** en direct : l'athlète sur le banc, puis les 12 prochains avec leur rang (1 = le prochain), leur barre et leur groupe ; suit aussitôt les passages, forfaits et changements d'ordre. `/chauffe?n=15` pour en afficher plus |
| Classement | `/classement` | Par catégorie (barre × poids × âge) ou **général** (indice e1RM × GL), filtres |
| Classement en ligne | page Vercel | Le même classement pour le public, sur téléphone, mis à jour par le serveur ([docs/classement-en-ligne.md](docs/classement-en-ligne.md)) |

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
docker compose exec app php artisan fo:compte   # créer un compte, changer un mot de passe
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

- `php artisan migrate --seed` crée la compétition de démonstration :
  - la grille IPF, Junior / Senior / Master, les barres ;
  - 90 athlètes des Championnats de France de développé couché FFForce
    2026, publiés par OpenPowerlifting, en 5 groupes ;
  - les comptes de démonstration.
- `php artisan db:seed --class=TestCompetitionSeeder` ajoute une
  **compétition de test** sur une base existante :
  - 30 athlètes fictifs en 2 groupes ;
  - quelques athlètes non pesés ou sans réglages de banc.

## Comptes et rôles

| Rôle | Accès |
|---|---|
| `admin` | Tout : préparation, pesée, régie, écrans |
| `regie` | Régie (avec la pause) et écrans ; toute page `/admin` renvoie vers la régie |

Créer un compte, ou changer le rôle ou le mot de passe d'un compte :
`php artisan fo:compte` (sous Docker : `docker compose exec app php artisan
fo:compte`).

- Le mot de passe se saisit masqué. Il faut au moins 12 caractères, avec
  majuscules, minuscules, chiffres et symboles.
- Il n'est jamais passé en option de la commande, pour ne pas rester dans
  l'historique du terminal.

Pas d'inscription libre, de suppression de compte ni de réinitialisation par
e-mail : c'est un outil fermé pour le staff du club. Chacun change son mot de
passe dans « Mon compte ».

Comptes de **démonstration** du seeder, à n'utiliser qu'en local :
`admin@force-occitane.test` et `regie@force-occitane.test`, mot de passe
`password`. ⚠️ À supprimer ou à changer avant une vraie compétition.

## Données personnelles

- Le **dépôt est privé** : les données de démonstration contiennent des
  résultats réels publiés.
- L'**import** des inscriptions ne garde ni l'e-mail ni le paiement.
- La **page en ligne** ne reçoit ni date de naissance ni poids.

Une fois la compétition clôturée :

```bash
php artisan fo:purger-donnees              # anonymise ; les résultats sont conservés
php artisan fo:purger-donnees --supprimer  # efface athlètes et passages
```

La commande vide aussi la page de classement en ligne. Elle refuse une
compétition qui n'est pas terminée et demande confirmation.

## Tests

```bash
php artisan test                    # 164 tests (SQLite en mémoire)
./scripts/tests-navigateur.sh       # 3 tests dans un vrai Chrome (Laravel Dusk)
./scripts/couverture.sh             # couverture de code (PCOV), voir docs/couverture.md
cd ../classement-en-ligne && npm test   # API du classement en ligne
```

- **La suite couvre** :
  - catégories et âge, classement et ex æquo, ordre de passage par groupes ;
  - comptage concurrent, compteur jamais négatif ;
  - pesée, import CSV (doublons, réimport, encodage Excel) ;
  - calcul des disques, minuteur de pause, publication en ligne ;
  - rôles et accès publics.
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
├── Console/Commands/      fo:compte, fo:publier-classement, fo:purger-donnees
├── Events/                PassageStarted, RepetitionUpdated, PassageFinished,
│                          CompetitionUpdated, RankingUpdated (diffusés par Reverb)
├── Http/Controllers/
│   ├── Admin/             Compétitions, catégories, barres, athlètes, import CSV,
│   │                      ordre de passage, pesée
│   ├── Api/               État en direct et classement (lecture publique)
│   ├── Regie/             Régie et actions (démarrer, +1, −1, terminer)
│   ├── LiveController     Écran salle, scènes OBS, chargeurs, salle de chauffe
│   └── PauseController    Pilotage de la pause
├── Models/                Competition, WeightCategory, AgeCategory, Bar, Athlete,
│                          PassageGroup, PassageGroupCategory, Passage, RepetitionEvent, User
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
    └── CurrentCompetitionService  Compétition active

resources/js/              regie, live (écran salle et scènes), bandeau (OBS passage),
                           chargeurs, chauffe, classement, pause-gestion, pause-clock
docker/, Dockerfile, docker-compose.yml   Déploiement
scripts/                   Lanceurs (.sh / .ps1), tests navigateur, couverture
../classement-en-ligne/    Page publique et API Vercel (dépôt séparé)
```

Les contrôleurs restent fins : toute la logique métier (transactions, verrous,
calculs) vit dans `app/Services`.

## Modèle de données

- `competitions` : nom, date, lieu, statut, athlète en cours, poids de la
  barre à vide et des colliers, état de la pause (fin, temps restant,
  message).
- `weight_categories` et `age_categories` : bornes configurables par
  compétition.
- `bars` : barres proposées par compétition et par sexe, en `DECIMAL(6,2)`.
  Une barre choisie par un athlète ne peut pas être supprimée, et sa charge
  est verrouillée dès qu'elle a servi.
- `athletes` :
  - identité, sexe, date de naissance, club ;
  - poids de corps (vide avant la pesée), hauteur du rack et des sécurités ;
  - catégories (avec un indicateur « corrigée à la main ») et barre ;
  - groupe individuel, ordre, statut ;
  - référence d'inscription (pour le réimport).
- `passage_groups` et `passage_group_categories` : groupes de passage et
  catégories qui leur sont affectées.
- `passages` : le passage d'un athlète (répétitions, statut, horodatage).
- `repetition_events` : l'historique de chaque modification du compteur.

## Documentation

| Fichier | Contenu |
|---|---|
| [docs/jour-j.md](docs/jour-j.md) | Check-list de la veille à la clôture |
| [docs/docker.md](docs/docker.md) | Installation et déploiement sous Docker (Mac, Windows), données, réseau |
| [docs/classement-en-ligne.md](docs/classement-en-ligne.md) | Mise en place du classement public sur Vercel |
| [docs/couverture.md](docs/couverture.md) | Mesure de la couverture de code |
