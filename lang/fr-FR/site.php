<?php

/*
 * Resume App — public site strings (fr-FR, Français), shared by all themes.
 * Draft translation: to be reviewed by a native speaker. Every string can be overridden from the admin
 * (Site languages → Custom site strings).
 */

return [
    'sections' => [
        'about' => 'Profil',
        'highlights' => 'En chiffres',
        'experience' => 'Expérience professionnelle',
        'volunteering' => 'Bénévolat',
        'projects' => 'Projets',
        'education' => 'Formation',
        'certifications' => 'Certifications',
        'languages' => 'Langues',
        'publications' => 'Publications et interventions',
        'interests' => 'Centres d\'intérêt',
        'blog' => 'Blog',
    ],

    'actions' => [
        'download_cv' => 'Télécharger le CV',
        'download_cv_lang' => 'Télécharger le CV en :language (PDF)',
        'contact' => 'Me contacter',
        'call' => 'Appeler',
        'details' => 'Détails',
        'read_more' => 'Lire la suite',
        'back_to_cv' => 'Retour au CV',
        'all_articles' => 'Tous les articles',
        'verify' => 'Vérifier',
        'open_link' => 'Ouvrir le lien',
        'print' => 'Imprimer',
    ],

    'contact' => [
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'location' => 'Lieu',
        'birthdate' => 'Date de naissance',
        'reveal_hint' => 'Activez JavaScript pour afficher les coordonnées complètes',
        'website' => 'Site web',
    ],

    'time' => [
        'present' => 'aujourd\'hui',
        'in_progress' => 'en cours',
        'years' => '{1} :count an|[2,*] :count ans',
        'months' => '{1} :count mois|[2,*] :count mois',
        'and' => 'et',
        'less_than_a_month' => 'moins d\'un mois',
    ],

    'experience' => [
        'skills' => 'Compétences',
        'related_projects' => 'Projets dans ce poste',
        'client' => 'Client',
        'sector' => 'Secteur',
        'role' => 'Rôle',
    ],

    'education' => [
        'grade' => 'Note',
        'cum_laude' => 'avec félicitations du jury',
        'thesis' => 'Mémoire',
    ],

    'certifications' => [
        'issued' => 'Délivrée',
        'expires' => 'Expiration',
        'no_expiration' => 'Sans date d\'expiration',
        'credential_id' => 'Identifiant',
        'issuer' => 'Organisme',
        'types' => [
            'certification' => 'Certification',
            'accreditation' => 'Accréditation',
            'course' => 'Cours',
            'workshop' => 'Atelier',
            'training_path' => 'Parcours de formation',
            'exam' => 'Examen',
            'badge' => 'Badge',
        ],
    ],

    'languages' => [
        'native' => 'Langue maternelle',
        'oral' => 'Oral',
        'written' => 'Écrit',
        'comprehension' => 'Compréhension',
        'cefr' => 'Cadre européen commun de référence (CECRL)',
        'levels' => [
            'A1' => 'A1 - Débutant',
            'A2' => 'A2 - Élémentaire',
            'B1' => 'B1 - Intermédiaire',
            'B2' => 'B2 - Intermédiaire avancé',
            'C1' => 'C1 - Avancé',
            'C2' => 'C2 - Maîtrise',
        ],
    ],

    'featured' => [
        'label' => 'À la une',
        'key_skills' => 'Compétences clés',
    ],

    'publications' => [
        'types' => [
            'article' => 'Article',
            'paper' => 'Publication scientifique',
            'thesis' => 'Mémoire',
            'book' => 'Livre ou chapitre',
            'talk' => 'Intervention',
            'webinar' => 'Webinaire',
            'presentation' => 'Présentation',
            'podcast' => 'Podcast',
        ],
        'with' => 'avec :authors',
    ],

    'highlights' => [
        'years_experience' => 'ans d\'expérience',
        'projects_count' => 'projets',
        'certifications_count' => 'certifications',
        'publications_count' => 'publications et interventions',
        'articles_count' => 'articles',
    ],

    'blog' => [
        'published_on' => 'Publié le :date',
        'updated_on' => 'Mis à jour le :date',
        'reading_time' => '{1} :count minute de lecture|[2,*] :count minutes de lecture',
        'no_articles' => 'Aucun article publié pour le moment.',
        'feed' => 'Flux RSS',
        'description' => 'Articles et notes de :name.',
        'page' => 'Page :page',
        'newer' => 'Articles plus récents',
        'older' => 'Articles plus anciens',
        'back_to_blog' => 'Retour au blog',
        'pagination' => 'Pages du blog',
        'latest' => 'Derniers articles',
    ],

    'privacy' => [
        'title' => 'Confidentialité',
        'link' => 'Confidentialité',
        'intro_title' => 'Qui gère les données',
        'intro' => 'Ce site est le CV en ligne de {name}, responsable du traitement des données personnelles. Pour toute question sur la confidentialité, vous pouvez écrire à {email}.',
        'cookies_title' => 'Aucun cookie',
        'cookies' => 'Le site n\'utilise ni cookies ni autres outils qui enregistrent ou lisent des informations sur votre appareil, et ne charge rien depuis d\'autres sites (polices, scripts, vidéos, cartes) : personne d\'autre ne reçoit de données sur votre visite.',
        'logs_title' => 'Journaux du serveur',
        'logs' => 'Comme pour tout site, le serveur qui l\'héberge enregistre les requêtes reçues (adresse IP, date et heure, page, navigateur) pour la sécurité et le bon fonctionnement. Ces journaux sont gérés par l\'hébergeur et supprimés après la durée prévue par celui-ci.',
        'contact_title' => 'Si vous m\'écrivez',
        'contact' => 'J\'utilise votre adresse et votre message uniquement pour vous répondre, et je ne les transmets à personne.',
        'rights_title' => 'Vos droits',
        'rights' => 'Vous pouvez demander à accéder aux données qui vous concernent, à les corriger ou à les effacer, et vous opposer à leur traitement en écrivant à l\'adresse ci-dessus. Vous pouvez aussi saisir l\'autorité de protection des données (en France, la CNIL).',
        'stats_title' => 'Statistiques de visite',
        'stats' => 'Pour savoir combien de personnes visitent le site et quelles pages elles lisent, j\'enregistre quelques informations sur chaque visite : date et heure, page, site d\'origine et éventuels paramètres de campagne (UTM), type d\'appareil, système d\'exploitation et navigateur.',
        'stats_zone' => 'À partir de l\'adresse IP, je déduis aussi la provenance (pays, ville approximative et réseau) avec une base de données installée sur le serveur : l\'adresse n\'est envoyée à personne.',
        'stats_ip' => 'L\'adresse IP n\'est pas enregistrée en entier : elle est raccourcie immédiatement (par exemple 93.44.12.x). Je n\'utilise pas de cookies. Pour compter combien de personnes différentes visitent le site et combien de pages elles lisent à la suite, je calcule à partir de l\'adresse IP et du navigateur un code chiffré avec une clé aléatoire qui change chaque jour : il sert uniquement à relier les pages vues dans les 24 heures, puis il est supprimé avec la clé, et les visiteurs qui reviennent plus tard ne sont pas reconnus.',
        'stats_basis' => 'Je le fais sur la base de l\'intérêt légitime à comprendre comment le site est utilisé. Les données de chaque visite sont supprimées après :months mois ; il ne reste que les totaux, comme les visites par jour.',
        'stats_credit' => 'La provenance est déterminée avec les données GeoLite2 créées par MaxMind, disponibles sur https://www.maxmind.com.',
        'contact_fallback' => 'les coordonnées indiquées sur le site',
    ],

    'footer' => [
        'last_updated' => 'CV mis à jour le :date',
        'images_owners' => 'Les images et logos appartiennent à leurs propriétaires respectifs.',
        'made_with' => 'Réalisé avec Resume App',
    ],

    'a11y' => [
        'skip_to_content' => 'Aller au contenu',
        'main_menu' => 'Menu principal',
        'social_links' => 'Profils sociaux',
        'language_switcher' => 'Langue du site',
        'back_to_top' => 'Retour en haut',
        'opens_new_tab' => '(s\'ouvre dans un nouvel onglet)',
    ],

    'errors' => [
        'not_found_title' => 'Page introuvable',
        'not_found_text' => 'La page que vous cherchez n\'existe pas ou a été déplacée.',
        'maintenance_title' => 'Site en cours de mise à jour',
        'maintenance_text' => 'Le site est en cours de mise à jour : revenez dans quelques minutes.',
    ],
];
