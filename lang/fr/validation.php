<?php

/*
 * Messages de validation en français. Couvre toutes les règles utilisées par
 * l'application ; une règle absente d'ici retomberait sur l'anglais.
 */
return [
    'accepted' => 'Le champ :attribute doit être accepté.',
    'array' => 'Le champ :attribute doit être une liste.',
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
    'current_password' => 'Le mot de passe actuel est incorrect.',
    'date' => 'Le champ :attribute doit être une date valide.',
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'exists' => 'La valeur choisie pour :attribute n\'existe pas ou n\'est pas disponible.',
    'gte' => [
        'numeric' => 'Le champ :attribute doit être supérieur ou égal à :value.',
        'string' => 'Le champ :attribute doit contenir au moins :value caractères.',
    ],
    'in' => 'La valeur choisie pour :attribute n\'est pas valide.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'lowercase' => 'Le champ :attribute doit être en minuscules.',
    'lte' => [
        'numeric' => 'Le champ :attribute doit être inférieur ou égal à :value.',
        'string' => 'Le champ :attribute doit contenir au plus :value caractères.',
    ],
    'max' => [
        'array' => 'Le champ :attribute ne doit pas contenir plus de :max éléments.',
        'numeric' => 'Le champ :attribute ne doit pas dépasser :max.',
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
    ],
    'min' => [
        'array' => 'Le champ :attribute doit contenir au moins :min éléments.',
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'numeric' => 'Le champ :attribute doit être un nombre.',
    'password' => [
        'letters' => 'Le mot de passe doit contenir au moins une lettre.',
        'mixed' => 'Le mot de passe doit contenir au moins une majuscule et une minuscule.',
        'numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
        'symbols' => 'Le mot de passe doit contenir au moins un symbole.',
        'uncompromised' => 'Ce mot de passe apparaît dans une fuite de données connue : choisissez-en un autre.',
    ],
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'unique' => 'Cette valeur de :attribute est déjà utilisée.',

    /*
     * Noms des champs tels qu'ils apparaissent dans les messages.
     */
    'attributes' => [
        'age_category_id' => 'catégorie d\'âge',
        'age_max' => 'âge maximum',
        'age_min' => 'âge minimum',
        'assignments' => 'affectations',
        'assignments.*.age_category_id' => 'catégorie d\'âge',
        'assignments.*.bar_id' => 'barre',
        'assignments.*.passage_group_id' => 'groupe',
        'assignments.*.weight_category_id' => 'catégorie de poids',
        'athlete_id' => 'athlète',
        'athlete_ids' => 'athlètes',
        'bar_id' => 'barre',
        'charge' => 'charge',
        'club' => 'club',
        'current_password' => 'mot de passe actuel',
        'date' => 'date',
        'date_naissance' => 'date de naissance',
        'email' => 'e-mail',
        'lieu' => 'lieu',
        'name' => 'nom',
        'nom' => 'nom',
        'ordre' => 'ordre',
        'passage_group_id' => 'groupe',
        'passage_id' => 'passage',
        'password' => 'mot de passe',
        'poids' => 'poids de corps',
        'hauteur_rack' => 'hauteur du rack',
        'poids_barre' => 'poids de la barre à vide',
        'poids_collier' => 'poids d\'un collier',
        'hauteur_securites' => 'hauteur des sécurités',
        'poids_max' => 'poids maximum',
        'poids_min' => 'poids minimum',
        'prenom' => 'prénom',
        'sexe' => 'sexe',
        'transfer_to' => 'barre de transfert',
        'weight_category_id' => 'catégorie de poids',
    ],
];
