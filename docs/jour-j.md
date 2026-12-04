# Check-list du jour J

À suivre dans l'ordre. Un poste fait serveur sous Docker (PC fixe Windows ou
Mac, voir [docker.md](docker.md)) : tablettes de régie, écrans et OBS s'y
connectent par le réseau local, avec l'IP fixe du serveur.

## La veille

- [ ] **Comptes** : un compte `admin` pour la table de marque
      (`docker compose exec app php artisan fo:compte`). Mot de passe de démo
      changé ou compte démo supprimé.
- [ ] **Codes d'accès** : dans la compétition, Jour J → « Accès régie et
      arbitres » : un code par tablette de régie et, en IPF, « Codes des
      arbitres ». Imprimer la page ou la garder ouverte : chaque code (ou son
      QR code) ne sert qu'une fois.
- [ ] **Données** : compétition « en préparation », athlètes, barres, catégories
      et groupes de passage vérifiés dans l'administration.
- [ ] **Chargement** : dans la fiche de la compétition, poids de la barre à vide
      et d'un collier (0 sans colliers lestés). Peser une barre chargée selon
      l'écran « Chargeurs » pour vérifier.
- [ ] **Sauvegarde** de la base (dans le dossier du projet) :
      ```bash
      docker compose exec mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --no-tablespaces force_occitane' > sauvegarde-veille.sql
      ```
      Pendant la compétition, une copie part seule toutes les 15 minutes dans
      le dossier `sauvegardes`.
- [ ] **Réseau** : le Wi-Fi de la salle (ou un routeur dédié) accepte que les
      appareils se voient entre eux. Pas de « réseau invité » isolé.
- [ ] **Énergie** : serveur sur secteur (onduleur si possible), mise en veille
      désactivée, mises à jour suspendues.

## Avant l'ouverture des portes

- [ ] Brancher le serveur sur secteur et en câble sur le routeur.
- [ ] Double-cliquer sur **« Lancer la compétition »** (`.bat` sur Windows,
      `.command` sur Mac). Il démarre Docker Desktop si besoin, lance base,
      site, temps réel et sauvegardes, affiche les adresses à ouvrir (avec
      l'IP du serveur) et ouvre l'administration ; sur Windows, l'écran salle
      et l'écran chargeurs s'ouvrent en plein écran. Fermer la fenêtre
      n'arrête pas le site.
- [ ] **Appareils** : menu Écrans → « Connecter un appareil » (ou l'adresse
      « QR codes » du lanceur) ; scanner les QR codes avec les tablettes et les
      téléphones, ou imprimer la page pour la table de marque.
      Les écrans de chaque compétition ont leur adresse propre
      (`…/c/{code}/live`) : régler OBS et les écrans avec ces adresses-là. Les
      adresses courtes du lanceur (`/live`…) mènent à la compétition en cours.
- [ ] **Pesée** : dans l'administration, page « Pesée » : poids de corps de
      chaque athlète, case **hors match** si besoin (Entrée passe à la case
      suivante, chaque ligne s'enregistre seule). Le compteur en haut indique
      combien d'athlètes sont pesés.
- [ ] **Racks** : page « Racks » (Jour J), à part de la pesée : hauteur du
      rack et des sécurités (pas de sécurités au squat). Compteur « racks
      réglés ».
- [ ] **Classement en ligne** (si configuré) : `docker compose logs en-ligne`
      affiche « Classement en ligne mis à jour » ; ouvrir la page
      publique sur un téléphone pour vérifier.
- [ ] **Écran salle** : ouvrir l'adresse « Écran salle » en plein écran (il
      passe seul de la préparation au passage et à la pause).
- [ ] **OBS** (si diffusion) : une source navigateur par scène,
      `/ecran/preparation`, `/ecran/passage`, `/ecran/pause`, en 1920 × 1080.
- [ ] **Chargeurs-pareurs** : ouvrir l'adresse « Chargeurs » sur l'écran (ou la
      tablette) placé près du banc.
- [ ] **Salle de chauffe** : ouvrir l'adresse « Salle de chauffe » sur l'écran
      de la zone d'échauffement (ordre de passage des prochains athlètes).
- [ ] **Classement** : ouvrir l'adresse « Classement » sur l'écran prévu.
- [ ] **Tablettes** : scanner un code « Régie » (ou ouvrir `…/acces` et le
      saisir), puis « Se connecter avec ce code » : la tablette arrive sur la
      régie. En cas de panne : « Remplacer » sur la page Accès.
      En IPF, la table peut se partager : un code « Feuille de match » (annonces)
      et un code « Régie passage » (plateau), chacun sur sa tablette.
      Le jury a son code « Jury » : page des lampes et cartons, corrections et
      essais à refaire.
- [ ] **Plusieurs plateaux** : Ordre de passage → bloc « Plateaux » (ajouter,
      puis choisir le plateau de chaque groupe). Créer les codes d'accès en
      choisissant le plateau ; les écrans de chaque plateau sont dans
      Connecter un appareil (`/c/{code}/p/2/live`…).
- [ ] Dans l'administration, **entrer dans la compétition** (flèche → sur
      « Mes compétitions ») puis **la démarrer** depuis son tableau de bord.
- [ ] **Test à blanc** sur le premier athlète : démarrer le passage, +1, −1 sur
      une tablette ; vérifier que l'écran TV suit immédiatement ; terminer le
      passage puis le corriger si besoin (ou recharger la base de la veille).

## Pendant la compétition

- **Pause entre deux groupes** : en bas de la page Régie. Choisir la durée,
  « Démarrer la pause » ; l'écran de la salle et la scène « pause » affichent
  « Retour dans mm:ss ». Démarrer le passage suivant termine la pause.
- **L'écran TV ne bouge plus mais la régie compte** : le temps réel est coupé.
  Le comptage reste enregistré ; l'écran TV se resynchronise seul toutes les
  30 s. Relancer « Lancer la compétition » quand c'est possible (rien n'est perdu).
- **Une tablette affiche une erreur** : recharger la page ; la valeur affichée
  est toujours celle de la base.
- **Le serveur redémarre** : Docker Desktop relance la compétition seul ; sinon
  double-clic sur « Lancer la compétition ». Rien n'est perdu.

## Après

- [ ] Clôturer la compétition dans l'administration.
- [ ] Sauvegarde finale de la base (même commande que la veille, autre nom de
      fichier).
- [ ] Double-clic sur « Arrêter la compétition » pour tout arrêter.
- [ ] **Données personnelles** : une fois les résultats publiés, anonymiser les
      athlètes (noms, clubs, jour et mois de naissance ; résultats conservés) :
      ```bash
      php artisan fo:purger-donnees
      ```
      Ajouter `--supprimer` pour tout effacer à la place.

## Compétition IPF (force athlétique, bench only) : en plus

Même déroulé que ci-dessus, avec ces différences. Pour une compétition de
test : `php artisan db:seed --class=IpfTestCompetitionSeeder` (deux
compétitions fictives, 3 mouvements et bench only, laissées en préparation).
Il se lance depuis une installation de développement (l'image Docker n'a pas
Faker) ; pour la base Docker, ajouter `DB_HOST=127.0.0.1 DB_PORT=3307
DB_USERNAME=force_occitane DB_PASSWORD=…` (le mot de passe `DOCKER_DB_PASSWORD`
du `.env`) devant la commande.

**La veille**

- [ ] **Format** : dans la fiche de la compétition, « Force athlétique IPF » ou
      « Bench only IPF », et le **nombre d'arbitres** (1, 2 ou 3). Verrouillé
      une fois la compétition démarrée.
- [ ] **Vagues** : page Ordre de passage, une vague par groupe de catégories
      (poids × âge, sans barre). Chaque vague fait ses 3 essais d'un mouvement
      avant la suivante, puis on passe au mouvement suivant.
- [ ] **Arbitres** : prévoir une tablette ou un téléphone par arbitre. Pas de
      compte : chacun reçoit le **code de son poste** (page Accès régie et
      arbitres, « Codes des arbitres »).

**À la pesée** (page Pesée)

- [ ] Pesée : poids de corps, **n° de tirage** (bouton « Tirer au sort les
      numéros manquants », relançable après une inscription tardive),
      **premières barres** de chaque mouvement (multiples de 2,5 kg), hors
      match. « ✓ Pesé » quand tout est saisi.
- [ ] Racks (page à part) : **rack squat**, **rack et sécurités bench**.
      « ✓ Réglé » quand tout est saisi.

**Avant le début**

- [ ] Chaque arbitre scanne le QR code de son code et valide : il arrive
      directement sur son poste. Tablette en panne : « Remplacer » sur la page
      Accès, puis le nouveau code sur l'autre appareil.
- [ ] La page **Régie** montre les postes connectés.

**Pendant la compétition** (page Régie)

- **Barre chargée : lancer l'essai** démarre le chrono d'une minute (écran
  salle, bandeau OBS).
- Les arbitres votent : lampe **blanche** ou **rouge** avec un ou plusieurs
  **cartons**. Les lampes apparaissent ensemble sur les écrans une fois tous
  les votes reçus (3 arbitres : 2 blanches sur 3 ; 2 arbitres : au moins
  une blanche ; 1 arbitre : sa lampe).
- **Sans tablettes** (ou si une tablette tombe) : la table clique **Valide** ou
  **Refusé**.
- **Annonces** : feuille de vague, case « Annoncer » sur le prochain essai de
  chaque athlète, dans la minute qui suit son essai. Sans annonce : +2,5 kg
  après un essai réussi, même charge après un échec. Seuls la 1re barre (avant
  le début du mouvement pour la vague) et le 3e essai de soulevé de terre
  peuvent changer une fois annoncés.
- **Correction du jury** : « Corriger en valide / refusé » sur le dernier essai.
- **Classement** : par catégorie sur le total, et meilleur athlète en points
  IPF GL ; provisoire pendant la compétition, en ligne comme en salle.
