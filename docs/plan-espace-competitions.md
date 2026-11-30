# Plan : compétitions rattachées à leur admin, accès par codes

Objectif : préparer la publication de l'app (plusieurs organisateurs sur le
même serveur). Une compétition appartient à son admin ; la régie et les
arbitres se connectent avec des codes à usage unique ; chaque compétition a
ses propres adresses d'écrans.

## Étapes

1. **Propriétaire** — *fait* : chaque compétition est rattachée à l'admin qui l'a créée
   (les compétitions existantes à ton compte). Un admin ne voit, n'ouvre et
   ne modifie que les siennes.
2. **Liste, entrer, sortir** — *fait* : la liste des compétitions est l'accueil de
   l'administration (statut Préparation / En cours / Terminée, bouton **→**
   pour entrer). Dans une compétition : bandeau avec son nom, son format, son
   statut et **← Sortir** ; menu Préparation / Jour J / Écrans seulement à
   l'intérieur ; Démarrer, Clôturer, Modifier, Supprimer de l'intérieur.
   Plus de bouton « Activer ».
3. **Codes à usage unique** — *fait* : page « Accès » de la compétition ; codes courts
   avec QR code, un rôle par code : Régie, Arbitre gauche, central ou droit
   (le code fixe le poste). Consommé à la première utilisation ; l'appareil
   reste connecté à cette compétition seulement, avec ce rôle seulement,
   jusqu'à la clôture ou jusqu'à ce que l'admin le déconnecte. Liste des
   appareils connectés, régénération. A remplacé les comptes `regie` (supprimés) et le lien
   arbitres actuel.
4. **Adresses par compétition** — *fait* : chaque compétition a un code public
   de 6 caractères ; ses écrans et leurs données sont sous `/c/{code}/…`
   (`live`, `ecran/preparation|passage|pause`, `chargeurs`, `chauffe`,
   `classement`, `api/…`). Les anciennes adresses (`/live`…) redirigent vers
   la compétition en cours. Le menu Écrans et la page Connecter un appareil
   donnent les adresses de la compétition ouverte.
5. **Publication** (plus tard) : inscription des admins, hébergement,
   classement en ligne propre à chaque compétition, partage d'une compétition
   avec un co-organisateur.
