# Sécurité et exploitation

Réserver la publication aux gestionnaires habilités à administrer les règles et les niveaux de service dans GLPI. Séparer lecture, édition, échange des référentiels, publication et administration du pilotage. Réviser ces accès après chaque changement de profil. Vérifier l’entité active.

Les documents JSON et CSV sont traités comme des données. La taille est limitée à 512 Kio. Les imports produisent un brouillon. Une validation de structure ne peut pas déterminer si les critères sont appropriés à l’organisation. Examiner les chevauchements avant publication. Le fichier exporté peut contenir des libellés, chemins de groupes et calendriers internes. Limiter sa conservation et le transmettre par un canal autorisé.

Le plugin stocke des données liées aux tickets, aux groupes et aux utilisateurs dans la base GLPI. Appliquer aux tables du plugin les règles locales de sauvegarde et de conservation. Ne jamais placer de secrets dans les libellés ou dans les exemples.

Signaler les problèmes de sécurité à UXLINE par le canal de support privé de votre organisation avec les versions installées, les profils concernés, le périmètre et une description anonymisée. Ne pas publier de sauvegarde, jeton, journal nominatif ou export réel dans un ticket public.
