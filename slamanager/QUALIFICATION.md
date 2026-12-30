# Qualification de SLA/OLA Manager 2.0.3

Version du 30 décembre 2026. Licence GPL-3.0-or-later. Les empreintes des archives figurent dans le fichier SHA256SUMS de la publication.

## Reproduire les contrôles

Depuis la racine des sources, vérifier le manifeste avant toute installation de dépendances. Dans l’archive installable, le manifeste porte uniquement sur les fichiers distribués. Les outils de développement sont externes au paquet distribué.

~~~sh
sha256sum -c MANIFEST.sha256
find . -type f -name '*.php' -exec php -l {} \;
phpcs --standard=PSR12 --extensions=php --basepath=. --report=json -s .
node --check public/js/slamanager.js
php tests/policy.php
GLPI_ROOT_TEST=/chemin/vers/glpi phpstan analyse -c phpstan.neon --level=1
~~~

Le standard retenu est PSR-12, conformément à la [documentation de développement GLPI](https://glpi-developer-documentation.readthedocs.io/en/master/codingstandards.html). Les outils de développement sont verrouillés par Composer. Avec les dépendances de développement installées, les commandes `composer cs`, `composer test` et `composer analyse` permettent de reproduire les contrôles correspondants.

Depuis une extraction des sources, `python3 build.py` produit les deux archives installables dans un répertoire de sortie neuf. Le script vérifie les empreintes des fichiers avant assemblage et compare les deux contenus. Les outils de test et les captures restent en dehors du répertoire installable.

## Recette sur base jetable

Utiliser une installation de test GLPI, un compte glpi disposant des droits d’administration et une base jetable. Les scripts créent des entités, des engagements et des tickets. Ils refusent de démarrer sans la correspondance exacte du nom de la base. Ne jamais les lancer en production. La variable SLAMANAGER_TEST_FIELDS=1 ajoute la création d’un bloc et d’un champ de test à la recette lorsque Fields est installé, actif et compatible.

~~~sh
export GLPI_ROOT_TEST=/chemin/vers/glpi
export SLAMANAGER_DISPOSABLE_DB=nom_de_la_base_jetable
php tests/integration.php
php tests/severity.php
~~~

| Scénario | Contrôle attendu |
| --- | --- |
| Import, simulation et confirmation | Un profil lecteur ou sans droits natifs ne peut pas publier. Une simulation périmée est refusée. |
| JSON et CSV | Rejet des propriétés répétées, des types invalides, des formats ambigus et des volumes hors limites. Export sous droit dédié, journal sans copie des données et réimport sous droit d’édition. |
| Entités et tickets | Une base d’une autre entité reste inaccessible. Les tickets invisibles sont exclus des compteurs et du détail. |
| Retour arrière | Les SLA attachés aux tickets existants sont conservés. Une modification native est détectée. |
| GLPI 11 et 12 | OLA portée par le ticket en 11. Deux OLA sur deux groupes du même ticket en 12. |
| Incidents par sévérité | Quatre sévérités pour les origines mail et portail, sept objectifs, exclusion des demandes, changement S1 vers S4 et inverse. |
| Intitulés | Vérifier les délais et unités d’un nouvel engagement. Pour la reprise, utiliser une base publiée en 2.0.0, vérifier les échéances du ticket et les identifiants avant et après confirmation et rejouer le retour arrière. |
| Tuiles et seuils | Vérification de l’identifiant, de l’origine, des tickets filtrés et du rejet des seuils inversés. |
| Groupes support | Enregistrer deux homonymes dans des niveaux différents, puis rouvrir les paramètres après reconnexion et changement d’entité. Vérifier la reprise des identifiants de la 2.0.2 et le maintien du niveau après renommage. |
| Qualité | Cas FCR sur données de test, affectation simultanée, transfert ordonné et lecture Fields selon le profil. |

## Avant validation

Valider sur la préproduction cible le calendrier et les jours fériés, les priorités issues des collecteurs et formulaires, la coexistence des autres règles, les droits des profils réels, le comportement des réouvertures, les éventuels transferts simultanés et les performances sur le volume réel. Contrôler la reprise des modèles historiques et le retour arrière sur une sauvegarde restaurée avant déploiement.

Vérifier que la balise `<logo>` de `slamanager.xml` donne accès sans authentification à la même image que `slamanager/logo.png` dans les deux archives. Vérifier le visuel avant installation dans le catalogue puis dans la liste des plugins installés. Une inscription au catalogue public exige des URL accessibles et une démarche distincte auprès de GLPI.

[Documentation de développement GLPI](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/requirements.html) · [Publication](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html#publishing-your-plugin)
