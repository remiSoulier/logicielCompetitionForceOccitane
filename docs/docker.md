# Déployer la compétition avec Docker (Mac ou PC Windows)

Le même paquet tourne à l'identique sur le Mac et sur le PC Windows : il suffit
de **Docker Desktop**. Pas de PHP, de MySQL ni de MAMP à installer.

```
docker compose
├── mysql       base de données (volume Docker « mysql-data », conservé)
├── app         le site (port 8000) ; applique les migrations au démarrage
├── reverb      le temps réel (port REVERB_PORT du .env)
├── sauvegarde  copie de la base toutes les 15 min dans le dossier « sauvegardes »
└── en-ligne    envoi du classement en ligne (seulement si configuré)
```

Les conteneurs redémarrent seuls : après une coupure de courant, il suffit que
Docker Desktop se relance (réglage « Start Docker Desktop when you sign in »).

## 1. Installation (une fois par machine)

1. **Docker Desktop** : <https://www.docker.com/products/docker-desktop/>.
   Sous Windows, accepter l'installation de WSL 2 quand il la propose. Dans
   les réglages : cocher **« Start Docker Desktop when you sign in »**.
2. **Le projet** : `git clone https://github.com/remiSoulier/logicielCompetitionForceOccitane.git`, ou
   copie du dossier depuis le Mac.
3. **Le fichier `.env`** : copier `.env.example` en `.env`, puis :
   - `APP_KEY` : reprendre celui du Mac (ou `docker compose run --rm app php artisan key:generate --show`) ;
   - `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_PORT` :
     reprendre ceux du Mac ;
   - `DOCKER_DB_PASSWORD` et `DOCKER_DB_ROOT_PASSWORD` : **laisser vides**, le
     lanceur les génère au premier démarrage (longs, aléatoires, écrits dans
     `.env` seulement). Ne plus jamais les changer ensuite : la base ne
     s'ouvrirait plus. Aucun mot de passe n'est écrit dans le dépôt ;
   - sur le PC : `ECRAN_SALLE` et `ECRAN_CHARGEURS` (voir plus bas).
   Les lignes `DB_*` du `.env` ne servent pas sous Docker.
4. **Premier lancement** (il faut internet, quelques minutes) : double-clic
   sur **« Lancer la compétition »** (`.command` sur Mac, `.bat` sur Windows).

## 2. Récupérer les données

Depuis la base MAMP du Mac (ancienne installation) :

```bash
/Applications/MAMP/Library/bin/mysql80/bin/mysqldump -h127.0.0.1 -P8889 -uroot -p --single-transaction --no-tablespaces force_occitane > force_occitane.sql
```

Depuis une autre installation Docker (Mac → PC par exemple), dans le dossier
du projet :

```bash
docker compose exec mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --no-tablespaces force_occitane' > force_occitane.sql
```

Puis, sur la machine qui reçoit (la compétition lancée), dans le dossier du
projet (mêmes commandes sous Mac et sous Windows) :

```bash
docker compose cp force_occitane.sql mysql:/tmp/import.sql
docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" force_occitane < /tmp/import.sql'
docker compose exec app php artisan migrate --force
```

Comptes et mots de passe viennent avec la base. Pour en créer ou changer un :

```bash
docker compose exec app php artisan fo:compte
```

## 3. Le jour J

- **Lancer** : double-clic sur « Lancer la compétition ». Il démarre Docker
  Desktop si besoin, reconstruit l'application si le code a changé (sans
  internet, il garde la version déjà installée), attend que le site réponde,
  affiche les adresses et ouvre l'administration. Sur Windows, il ouvre aussi
  l'écran salle et l'écran chargeurs en plein écran (ci-dessous).
- **Fermer la fenêtre n'arrête pas le site.** Pour l'arrêter : double-clic sur
  « Arrêter la compétition ». Les données sont conservées.
- **Sauvegardes** : une copie de la base toutes les 15 minutes dans le dossier
  `sauvegardes` du projet. Les recopier sur une clé USB de temps en temps.
  Restaurer une sauvegarde = les commandes de la section 2 avec ce fichier.

### Écrans plein écran sur le PC Windows

Au lancement, la fenêtre liste les écrans détectés :

```
Écrans détectés :
  1 : 1920×1080 à (0, 0) (principal)
  2 : 3840×2160 à (1920, 0)
  3 : 1920×1080 à (5760, 0)
```

Mettre dans `.env` les numéros voulus, par exemple `ECRAN_SALLE=2` et
`ECRAN_CHARGEURS=3`, puis relancer. Alt+F4 ferme un écran ; relancer le
fichier le rouvre. Si un écran à mise à l'échelle (125 %, 150 %…) s'ouvre au
mauvais endroit : mettre sa mise à l'échelle à 100 %, ou déplacer la fenêtre
à la main puis F11.

## 4. Réseau

- **IP fixe** : réserver l'adresse du serveur sur le routeur (bail DHCP
  réservé) ; tablettes, Mac de pesée et OBS l'utilisent toute la journée.
- **Windows** : réseau en profil **« Privé »** ; au premier lancement,
  autoriser Docker Desktop dans le pare-feu sur les réseaux privés. Si les
  tablettes n'arrivent pas au site, ouvrir les ports en PowerShell
  **administrateur** (remplacer 8090 par `REVERB_PORT`) :
  ```powershell
  New-NetFirewallRule -DisplayName "Force Occitane" -Direction Inbound -Protocol TCP -LocalPort 8000,8090 -Action Allow -Profile Private
  ```
- **Veille** désactivée sur secteur, **mises à jour** Windows suspendues la
  semaine de la compétition.

## À répéter avant le jour J

- Deux tablettes comptent en même temps : le compteur tombe juste, l'écran
  salle suit.
- Débrancher le Wi-Fi d'une tablette puis le rebrancher : elle se resynchronise.
- Redémarrer le PC : Docker Desktop se relance, la compétition revient seule.

## Commandes utiles (dans le dossier du projet)

| Commande | Effet |
|---|---|
| `docker compose ps` | État des services |
| `docker compose logs -f app` | Journal du site |
| `docker compose up -d --build` | Relancer en reconstruisant |
| `docker compose --profile en-ligne stop` | Tout arrêter (données conservées) |
| `docker compose down -v` | **Tout supprimer, base comprise** (irréversible) |
