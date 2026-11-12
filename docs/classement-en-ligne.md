# Classement en ligne (Vercel)

La compétition tourne sur le Mac, en réseau local, comme d'habitude. En plus,
le Mac envoie le classement à une page publique hébergée sur Vercel, que le
public consulte sur son téléphone.

```
Mac (régie, TV, chargeurs…) ──classement──▶ Vercel (page publique) ◀── spectateurs
```

- Le Mac envoie le classement dès qu'il change (vérification toutes les 5 s),
  et au moins une fois par minute pour signaler qu'il est en vie.
- Sans internet dans la salle, la compétition continue normalement ; l'envoi
  réessaie tout seul et la page en ligne indique depuis quand elle n'a pas été
  mise à jour.
- La page ne reçoit que ce qu'une feuille de résultats publiée contient : noms,
  clubs, catégories, répétitions. Jamais de date de naissance ni de poids.

Le projet Vercel est dans le dossier voisin `../classement-en-ligne` (son
propre dépôt Git).

## Mise en place (une seule fois)

1. **Dépôt GitHub** : créer un dépôt privé (par ex. `classement-force-occitane`)
   et y pousser le dossier `classement-en-ligne`.
2. **Vercel** : *Add New → Project*, importer ce dépôt. Préréglage
   *Other*, aucune commande de build. Déployer.
3. **Base Redis** : dans le projet Vercel, onglet *Storage* → *Upstash Redis*
   (offre gratuite) → la connecter au projet. Les variables `KV_REST_API_URL`
   et `KV_REST_API_TOKEN` (ou `UPSTASH_REDIS_REST_*`) sont ajoutées seules.
4. **Clé secrète** : générer une clé longue, par exemple dans un terminal :
   ```bash
   openssl rand -hex 32
   ```
   La mettre dans le projet Vercel (*Settings → Environment Variables*) sous le
   nom `CLASSEMENT_TOKEN`, puis redéployer (*Deployments → Redeploy*).
5. **Sur le Mac**, dans `.env` (jamais commité) :
   ```
   CLASSEMENT_EN_LIGNE_URL=https://<ton-projet>.vercel.app/api/classement
   CLASSEMENT_EN_LIGNE_TOKEN=<la même clé>
   ```
6. **Essai** :
   ```bash
   php artisan fo:publier-classement
   ```
   « Classement : publie. » = c'est en ligne. « Clé refusée » = les deux clés
   diffèrent.

Ensuite, « Lancer la compétition » démarre l'envoi automatiquement (service
Docker « en-ligne » ; journal : `docker compose logs -f en-ligne`). Chaque `git push` sur le dépôt de la
page la redéploie.

## Commandes

| Commande | Effet |
|---|---|
| `php artisan fo:publier-classement` | Envoie le classement une fois |
| `php artisan fo:publier-classement --boucle` | Envoie en continu (lancé par le script de démarrage) |
| `php artisan fo:publier-classement --vider` | Vide la page en ligne |

`php artisan fo:purger-donnees` vide aussi la page en ligne.

## Bon à savoir

- L'offre gratuite *Hobby* de Vercel est réservée à un usage non commercial :
  à vérifier pour le club.
- La page est mise en cache 2 s par Vercel : même avec des centaines de
  spectateurs, la base Redis n'est lue qu'une fois toutes les 2 s.
- Aperçu sans compte Vercel : dans `../classement-en-ligne`,
  `CLASSEMENT_TOKEN=essai npm run local`, puis
  `CLASSEMENT_EN_LIGNE_URL=http://localhost:3100/api/classement` et
  `CLASSEMENT_EN_LIGNE_TOKEN=essai` côté Mac.
