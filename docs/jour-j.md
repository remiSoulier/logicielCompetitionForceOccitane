# Check-list du jour J

À suivre dans l'ordre. Un poste fait serveur sous Docker (PC fixe Windows ou
Mac, voir [docker.md](docker.md)) : tablettes de régie, écrans et OBS s'y
connectent par le réseau local, avec l'IP fixe du serveur.

## La veille

- [ ] **Comptes** : un compte `regie` par tablette, un compte `admin` pour la
      table de marque (`docker compose exec app php artisan fo:compte`). Mot de passe de démo changé ou
      compte démo supprimé.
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
- [ ] **Pesée** : dans l'administration, page « Pesée » : poids de corps,
      hauteur du rack et des sécurités de chaque athlète (Entrée passe à la case
      suivante, chaque ligne s'enregistre seule). Le compteur en haut indique
      combien d'athlètes ont leurs réglages.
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
- [ ] **Tablettes** : ouvrir l'adresse « Régie » et se connecter avec un
      compte `regie`.
- [ ] Dans l'administration, **démarrer la compétition**.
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
