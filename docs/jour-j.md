# Check-list du jour J

À suivre dans l'ordre. Le Mac fait serveur : tablettes de régie, écran TV et
écran de classement s'y connectent par le Wi-Fi.

## La veille

- [ ] **Comptes** : un compte `regie` par tablette, un compte `admin` pour la
      table de marque (`php artisan fo:compte`). Mot de passe de démo changé ou
      compte démo supprimé.
- [ ] **Données** : compétition « en préparation », athlètes, barres, catégories
      et groupes de passage vérifiés dans l'administration.
- [ ] **Sauvegarde** de la base :
      ```bash
      /Applications/MAMP/Library/bin/mysql80/bin/mysqldump -h127.0.0.1 -P8889 -uroot -p --single-transaction force_occitane > sauvegarde-veille.sql
      ```
- [ ] **Réseau** : le Wi-Fi de la salle (ou un routeur dédié) accepte que les
      appareils se voient entre eux. Pas de « réseau invité » isolé.
- [ ] **Énergie** : Mac sur secteur, mise en veille désactivée pendant la
      compétition (Réglages → Écran → ne jamais éteindre sur secteur).

## Avant l'ouverture des portes

- [ ] Brancher le Mac sur secteur et le Wi-Fi de la salle.
- [ ] Démarrer **MAMP** (MySQL).
- [ ] Lancer, depuis le dossier du projet :
      ```bash
      ./scripts/demarrer-competition.sh
      ```
      Le script vérifie la base, les migrations et les ports, puis affiche les
      adresses à ouvrir (avec l'IP du Mac). Accepter les connexions entrantes
      pour « php » si macOS le demande.
- [ ] **Écran TV** : ouvrir l'adresse « Écran TV » en plein écran.
- [ ] **Classement** : ouvrir l'adresse « Classement » sur l'écran prévu.
- [ ] **Tablettes** : ouvrir l'adresse « Régie » et se connecter avec un
      compte `regie`.
- [ ] Dans l'administration, **démarrer la compétition**.
- [ ] **Test à blanc** sur le premier athlète : démarrer le passage, +1, −1 sur
      une tablette ; vérifier que l'écran TV suit immédiatement ; terminer le
      passage puis le corriger si besoin (ou recharger la base de la veille).

## Pendant la compétition

- **L'écran TV ne bouge plus mais la régie compte** : le temps réel est coupé.
  Le comptage reste enregistré ; l'écran TV se resynchronise seul toutes les
  30 s. Relancer le script (Ctrl+C puis la même commande) quand c'est possible.
- **Une tablette affiche une erreur** : recharger la page ; la valeur affichée
  est toujours celle de la base.
- **Le Mac redémarre** : relancer MAMP puis le script ; rien n'est perdu.

## Après

- [ ] Clôturer la compétition dans l'administration.
- [ ] Sauvegarde finale de la base (même commande que la veille, autre nom de
      fichier).
- [ ] Ctrl+C dans le terminal du script pour tout arrêter.
- [ ] **Données personnelles** : une fois les résultats publiés, anonymiser les
      athlètes (noms, clubs, jour et mois de naissance ; résultats conservés) :
      ```bash
      php artisan fo:purger-donnees
      ```
      Ajouter `--supprimer` pour tout effacer à la place.
