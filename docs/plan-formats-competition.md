# Plan : plusieurs formats de compétition

Statut : **réalisé** (8 étapes sur la branche `formats-competition`).

## Les trois formats

| Format | Ce qui est jugé | Validation | Classement |
|---|---|---|---|
| **Max reps** (actuel, généralisé) | Nombre de répétitions à une charge fixe, sur **un** mouvement : squat, développé couché, soulevé de terre ou mouvement libre (nom saisi : tractions, dips…) | Compteur de la régie (comme aujourd'hui) | Par barre × catégorie de poids + classement général (formule actuelle, voir *Questions ouvertes*) |
| **Force athlétique IPF** (3 mouvements) | Squat, développé couché, soulevé de terre : 3 essais chacun, total = meilleur essai réussi de chaque mouvement | **3 arbitres sur tablettes** (lampe blanche / rouge) | Par catégorie poids × âge sur le total + meilleur athlète en points IPF GL (hommes / femmes) |
| **Bench only IPF** | Développé couché : 3 essais | 3 arbitres sur tablettes | Par catégorie sur le meilleur bench + points IPF GL bench |

Le format est choisi à la création de la compétition et **verrouillé une fois la compétition démarrée**. Les compétitions existantes deviennent « Max reps — Développé couché » : rien ne change pour les 100 kg de Force Occitane.

## Règles IPF retenues (règles complètes)

À relire avec le règlement technique IPF / FFForce en vigueur avant la première compétition.

- **Pesée** : poids de corps, **n° de tirage** (lot), **premières barres** des mouvements, hauteurs de rack (squat ; bench : rack + sécurités).
- **Ordre de passage** : par vague (groupe de passage) et par mouvement. Dans une vague, tour par tour (1er essai de tous, puis 2e, puis 3e), **charge croissante**, à charge égale **n° de tirage croissant**. Avec plusieurs vagues : vague A fait ses 3 essais de squat, puis vague B, etc.
- **Annonce de l'essai suivant** dans la **minute** qui suit l'essai, avec un minuteur. Sans annonce : +2,5 kg automatique si l'essai est réussi, même charge s'il est raté.
- **Charges** : multiples de 2,5 kg, au moins +2,5 kg d'un essai au suivant ; charge identique autorisée après un échec.
- **Changements** :
  - 1re barre : 2 changements au plus, jusqu'au début de la vague ;
  - 2e et 3e essais de squat et de bench : pas de changement ;
  - 3e essai de soulevé de terre : 2 changements au plus, tant que l'athlète n'est pas appelé.
- **Minuteur d'essai** : 1 minute dès que la barre est annoncée chargée.
- **Décision** : 3 arbitres (gauche, centre, droit) ; essai valide si au moins 2 lampes blanches. Les 3 lampes s'affichent ensemble, une fois les 3 votes reçus.
- **Jury / table** : la régie peut corriger une décision (tracé dans l'historique, comme les répétitions aujourd'hui).
- **Zéro** : aucun essai réussi dans un mouvement = pas de total, classé à part (« sans total »).
- **Égalité** de total (ou de bench) : l'athlète le plus léger passe devant ; à poids égal, celui qui a réalisé le total le premier.
- **Points IPF GL** (classic) :
  - total hommes 1199,72839 / 1025,18162 / 0,00921 ; total femmes 610,32796 / 1045,59282 / 0,03048 ;
  - bench : coefficients déjà dans le code.

**Hors périmètre au départ** : 4e essai de record, catégories équipées, tirage au sort automatique (le lot est saisi ou tiré au clic).

## Modèle de données

- `competitions` :
  - `format` (`max_reps` | `force_3` | `force_bench`) ;
  - `mouvement` (`squat` | `bench` | `deadlift` | `libre`) et `mouvement_libelle`, pour le max reps ;
  - pendant la compétition : `mouvement_en_cours`, `vague_en_cours_id`, `essai_en_cours_id`, `horloge_fin` (minuteur d'essai).
- `athletes` : `numero_tirage`, `hauteur_rack_squat`. Les colonnes actuelles `hauteur_rack` / `hauteur_securites` restent celles du bench.
- **`essais`** (nouvelle table) : `athlete_id`, `mouvement`, `numero` (1 à 3), `charge`, `changements`, `statut` (`a_venir` | `en_cours` | `valide` | `refuse` | `non_tente`), `annonce_avant` (fin de la minute d'annonce), horodatages.
- **`decisions_arbitre`** (nouvelle table) : `essai_id`, `poste` (`gauche` | `centre` | `droit`), `blanche` (oui / non), `user_id`, `created_at`. Une seule décision par poste et par essai.
- `users` : nouveau rôle `arbitre`. La tablette choisit son poste au début de la vague, et le serveur refuse deux tablettes sur le même poste.

Le format max reps garde ses tables `passages` / `repetition_events` telles quelles.

## Écrans et pages

| Page | Max reps | IPF |
|---|---|---|
| Régie | Inchangée (compteur) | Liste de la vague dans l'ordre calculé, essai en cours, « Barre chargée » (lance le minuteur), saisie de l'essai suivant avec contrôle des règles, correction jury |
| **Arbitre** (nouvelle) `/arbitre` | — | Deux gros boutons blanc / rouge, poste affiché, verrouillé après le vote. QR code sur `/appareils` |
| Écran salle `/live` | Inchangé | Athlète, mouvement, n° d'essai, charge, minuteur, **3 lampes**, tableau de la vague (essais verts / rouges) |
| Bandeau OBS | Inchangé | Nom, catégorie, mouvement + essai + charge, lampes, meilleur total provisoire |
| Chargeurs | Inchangé | Charge et disques par côté, hauteur de rack du mouvement, essais suivants (2 ou 3 à l'avance) |
| Salle de chauffe | Inchangé | Ordre des prochains essais avec leurs charges |
| Classement (local et en ligne) | Inchangé | Par catégorie : 9 essais (ou 3), total, rang ; onglet « Meilleur athlète » en points GL |

## Découpage en étapes

Chaque étape est livrable et testée seule.

1. **Socle des formats** — *fait (branche `formats-competition`)* : `format` et `mouvement` sur la compétition (verrouillés une fois démarrée), max reps sur squat / soulevé de terre / libre. Rack et sécurités demandés à la pesée et affichés aux chargeurs pour le squat et le bench seulement ; classement général (GL bench) réservé au développé couché, onglets masqués sinon (local et en ligne). Les formats IPF apparaissent « bientôt » dans le formulaire.
2. **Pesée IPF** — *fait* : formats IPF créables (préparation seulement, démarrage bloqué), athlètes sans barre, n° de tirage (saisi ou tiré au sort), premières barres (multiples de 2,5 kg, au moins barre + colliers) enregistrées comme 1er essai dans la table `essais`, racks squat et bench ; import CSV sans colonne barre. Reste pour l'étape 3 : groupes de passage (vagues) par catégorie sans barre.
3. **Moteur d'essais** — *fait* (`AttemptService`, sans écran) : vagues par catégorie poids × âge sans barre ; ordre mouvement → vague → tour → charge → n° de tirage ; charge par défaut (+2,5 kg réussi, même charge raté) ; règles d'annonce (multiple de 2,5, minimum selon l'essai précédent, barre qui ne redescend pas dans un tour) ; changements (1re barre ×2 jusqu'au début du mouvement pour la vague, 3e essai de terre ×2, autres figés) ; lancement d'un seul essai à la fois, décision, correction jury, total et zéro. Le minuteur d'annonce d'une minute arrive avec la régie (étape 4).
4. **Régie IPF** — *fait* : les compétitions IPF démarrent ; page Régie IPF (mouvement, vague, tour ; plateau avec « Barre chargée » qui lance le chrono d'une minute ; décision Valide / Refusé saisie par la table ; ordre du tour ; feuille de vague avec annonces et délai d'une minute, après lequel la charge par défaut s'applique ; correction jury du dernier essai). Les écrans salle, chargeurs et bandeau restent ceux du max reps jusqu'à l'étape 6.
5. **Tablettes arbitres** — *fait* : 1, 2 ou 3 arbitres par compétition (3 : 2 blanches sur 3 ; 2 : les deux blanches ; 1 : sa lampe). Page `/arbitre` sans compte, ouverte par le QR code « Arbitres » (lien secret) de Connecter un appareil ; un appareil par poste (« prendre quand même » si une tablette tombe) ; lampe blanche ou rouge avec cartons IPF (rouge, bleu, jaune, motifs par mouvement), modifiable jusqu'au dernier vote ; lampes révélées ensemble ; la régie voit qui a voté et les lampes du dernier essai, et garde la décision de secours.
6. **Écrans IPF** — *fait* : pour une compétition IPF, `/live`, `/ecran/preparation|pause`, `/ecran/passage` (bandeau OBS), `/chargeurs` et `/chauffe` passent en version IPF (API publique `/api/competition/ipf`) : essai sur le plateau avec chrono, puis lampes et cartons pendant 10 s (30 s sur le bandeau) ; feuille de la vague avec essais colorés et total provisoire (« — » rouge pour un sans total) ; chargeurs avec disques par côté, rack du mouvement et 3 essais suivants ; salle de chauffe avec l'ordre du tour et les charges.
7. **Classements IPF** — *fait* (`IpfRankingService`) : par catégorie poids × âge sur le total (bench only : meilleur bench), égalité départagée par le poids de corps puis par l'antériorité, provisoire pendant la compétition, « sans total » à part ; meilleur athlète femmes / hommes en points IPF GL (total classique ; bench classique en bench only). Page `/classement`, API et page en ligne Vercel (onglets « Par catégorie » et « Meilleur athlète », essais sous chaque nom). Le poids de corps est publié, comme sur une feuille de résultats IPF.
8. **Finitions** — *fait* : compétitions de test IPF (`IpfTestCompetitionSeeder` : 3 mouvements et bench only), compétition IPF entière simulée de bout en bout, test navigateur d'un essai sur trois appareils (régie, arbitre, écran salle), README et check-list du jour J.

## Questions ouvertes

1. **Classement général du max reps sur squat / soulevé de terre** : la formule actuelle (Wathan, puis GL bench) n'a pas d'équivalent officiel. Proposition :
   - même e1RM de Wathan, puis points GL du **total** divisés par 3 ;
   - ou pas de classement général pour ces mouvements ;
   - en mouvement libre : classement aux répétitions seulement.
2. ~~Nombre d'arbitres~~ : 1, 2 ou 3, réglé sur la compétition.
3. ~~Motifs de refus~~ : cartons IPF affichés.
