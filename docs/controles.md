# Contrôles de la distribution 2.0.1

Les contrôles ci-dessous ont été exécutés sur des bases de test isolées. Les résultats correspondent au code de la version 2.0.1 du 15 décembre 2026. La publication du 18 décembre réutilise les archives d’installation à l’identique et fournit un manifeste de diffusion public.

## Contrôles du code

| Contrôle | Résultat |
| --- | --- |
| Syntaxe PHP 8.2 et 8.4 | 45 fichiers valides sur chaque version |
| PHPCS 3.13.6, PSR-12 | 0 erreur et 0 avertissement |
| PHPStan 2.4.0, niveau 1 | Aucun diagnostic sur les quatre versions testées |
| JavaScript, Composer, JSON, XML | Syntaxe et formats vérifiés |
| Règles, formats et intitulés | 38 assertions réussies |

## Intégration dans GLPI

| GLPI | Mise à niveau et installation à neuf | Tests dans le navigateur | Extension Fields |
| --- | --- | --- | --- |
| 11.0.11 | Réussis | Réussis | 1.24.5 |
| 11.0.14 | Réussis | Non exécutés | Désactivée |
| 12.0.1 | Réussis | Réussis | 1.25.1 |
| 12.0.3 | Réussis | Non exécutés | Désactivée |

Les scénarios couvrent la simulation, la publication, la séparation des entités, les profils, la visibilité des tickets, les OLA par groupe sur GLPI 12 et la conservation des échéances lors du renommage. Les essais web incluent l’import et l’export JSON et le refus de fichiers trop volumineux ou contenant une propriété répétée.

Les tests ne mesurent pas la capacité sous charge. Les canaux de création ont été simulés dans GLPI. Avant un déploiement, vérifier les collecteurs, le portail, les calendriers, les règles et les droits des profils utilisés sur l’instance cible.

[Procédure de qualification](../slamanager/QUALIFICATION.md) · [Manifeste public](../slamanager.xml)
