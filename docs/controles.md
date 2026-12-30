# Contrôles de la distribution 2.0.3

Les sélecteurs de la version stable reprennent le code de la préversion 2.0.3-rc.1. Sur GLPI 11.0.11, la recette de cette préversion a vérifié la mise à niveau depuis la 2.0.2, la conservation des seuils et des couleurs, puis la présélection des trois niveaux dans une nouvelle session. Les tests d’intégration sur GLPI 11.0.11 et 12.0.2 ont couvert les homonymes, le renommage, les changements d’entité et la conservation des classements déjà enregistrés.

Le constructeur de la 2.0.3 vérifie la concordance du numéro de version dans le plugin et dans les deux manifestes XML, ainsi que l’identité des fichiers du ZIP et du TAR.BZ2. Les empreintes des archives figurent dans le fichier `SHA256SUMS` joint à la publication.

## Historique de la version 2.0.2

Le correctif du 23 décembre 2026 ajoute le logo de la Marketplace et celui des plugins installés. Dans le code PHP, seuls le numéro de version et le lien vers le dépôt public ont changé.

| Contrôle | Résultat |
| --- | --- |
| Syntaxe PHP 8.2.32 et 8.4.27 | 45 fichiers valides sur chaque version |
| PHPCS 3.13.6, PSR-12 | 0 erreur et 0 avertissement sur chaque version |
| Règles, formats et intitulés | 38 assertions réussies sur chaque version |
| ZIP et TAR.BZ2 | 63 fichiers identiques, empreintes vérifiées, dont `slamanager/logo.png` |
| Fiche Marketplace | XML identiques, lien HTTPS vers le PNG de 256 × 256 pixels |
| Choix du logo | Vérifié en isolation avec le code de GLPI 11.0.11, 11.0.14, 12.0.1 et 12.0.3 |

Les tests isolés vérifient le choix entre l’adresse du catalogue et le fichier local, le format de l’image et le chemin de la réponse HTTP. L’affichage sur une instance Cloud reste à confirmer après actualisation du catalogue.

## Historique de la version 2.0.1

Les contrôles ci-dessous ont été exécutés sur des bases de test isolées. Les résultats correspondent au code de la version 2.0.1 du 15 décembre 2026. La publication du 18 décembre réutilise les archives d’installation à l’identique et fournit un manifeste de diffusion public.

### Contrôles du code

| Contrôle | Résultat |
| --- | --- |
| Syntaxe PHP 8.2 et 8.4 | 45 fichiers valides sur chaque version |
| PHPCS 3.13.6, PSR-12 | 0 erreur et 0 avertissement |
| PHPStan 2.4.0, niveau 1 | Aucun diagnostic sur les quatre versions testées |
| JavaScript, Composer, JSON, XML | Syntaxe et formats vérifiés |
| Règles, formats et intitulés | 38 assertions réussies |

### Intégration dans GLPI

| GLPI | Mise à niveau et installation à neuf | Tests dans le navigateur | Extension Fields |
| --- | --- | --- | --- |
| 11.0.11 | Réussis | Réussis | 1.24.5 |
| 11.0.14 | Réussis | Non exécutés | Désactivée |
| 12.0.1 | Réussis | Réussis | 1.25.1 |
| 12.0.3 | Réussis | Non exécutés | Désactivée |

Les scénarios couvrent la simulation, la publication, la séparation des entités, les profils, la visibilité des tickets, les OLA par groupe sur GLPI 12 et la conservation des échéances lors du renommage. Les essais web incluent l’import et l’export JSON et le refus de fichiers trop volumineux ou contenant une propriété répétée.

Les tests ne mesurent pas la capacité sous charge. Les canaux de création ont été simulés dans GLPI. Avant un déploiement, vérifier les collecteurs, le portail, les calendriers, les règles et les droits des profils utilisés sur l’instance cible.

[Procédure de qualification](../slamanager/QUALIFICATION.md) · [Manifeste public](../slamanager.xml)
