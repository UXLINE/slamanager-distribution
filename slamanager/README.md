# <img src="logo.png" width="48" height="48" alt=""> SLA/OLA Manager pour GLPI

Version de préproduction 2.0.3-rc.1 | GPL-3.0-or-later | Interface française

Le plugin transforme des référentiels SLA et OLA en règles métier GLPI. Chaque entité dispose de ses propres référentiels, brouillons, publications, paramètres de pilotage et couleurs. Les calculs d’échéances et l’affectation des engagements sur les tickets restent gérés par GLPI.

## Installation en préproduction

Utiliser l’archive `slamanager-2.0.3-rc.1.zip` ou `glpi-slamanager-2.0.3-rc.1.tar.bz2`. Les deux archives contiennent le même dossier `slamanager/`. Suivre la procédure de mise à niveau ci-dessous. La [version publique 2.0.2](https://github.com/UXLINE/slamanager-distribution/releases/tag/2.0.2) reste disponible.

GLPI 11 et 12, interface centrale, version de PHP compatible avec le cœur GLPI (minimum du plugin 8.2). Aucun paquet Composer à installer en production. L’extension Fields reste facultative pour l’indicateur de qualification.

## Intitulés visibles dans les tickets

Les nouveaux SLA et OLA reçoivent un intitulé métier. Pour la priorité standard, un ticket affiche par exemple **Standard · Prise en charge sous 30 min** et **Standard · Résolution sous 4 h**. Les durées et unités proviennent de l’objectif publié. Les références techniques et la révision restent dans le plugin.

Pour les engagements déjà actifs, ouvrez **Mise en place**, choisissez la base publiée et cliquez sur **Intitulés des tickets**. Comparez les anciens et nouveaux noms, cochez la confirmation, puis cliquez sur **Appliquer les intitulés**. Répétez si nécessaire pour les autres bases et entités. Le plugin renomme les objets de la publication active sans republier le brouillon. Tous les tickets partageant ces objets affichent leur nouveau nom. Les identifiants, les délais, les échéances et les affectations sont conservés.

Le profil doit détenir les droits de déploiement et les droits natifs GLPI. Une modification manuelle des objets suivis bloque l’opération. Aucun renommage n’est effectué lors de l’installation. Le retour arrière d’un lot conserve le nom des engagements réutilisés.

## Installer et reprendre la version 1.x

1. Sauvegarder la base GLPI, les fichiers de configuration et le répertoire du plugin. Pour une mise à niveau, désactiver la version précédente. La désinstallation supprimerait ses données.
2. Remplacer le répertoire de code complet par le dossier `slamanager/` de l’archive. Installer une seule copie dans `plugins/` ou `marketplace/`. Une superposition de fichiers conserverait des points d’entrée de l’ancienne version.
3. Depuis **Configuration > Plugins**, installer ou mettre à jour, puis activer. En ligne de commande, utiliser les commandes ci-dessous depuis la racine GLPI, en remplaçant le compte par le nom de l’administrateur habilité.

```sh
php bin/console plugin:install -u NOM_ADMIN slamanager
php bin/console plugin:activate slamanager
```

4. Dans **Administration > Profils > SLA/OLA Manager**, contrôler les habilitations. Un administrateur disposant des droits GLPI de configuration et de gestion du profil peut initialiser les droits après une installation en ligne de commande. Recharger la session du profil modifié.
5. Ouvrir **Outils > SLA/OLA Manager > Bibliothèque**. Utiliser **Reprendre la base historique** pour copier les modèles 1.x de l’entité ou sélectionner les modèles fournis dans **SLA et OLA récurrents**. L’import crée un brouillon. Une mise à jour conserve les données du plugin.
6. Revoir les critères, les groupes et les calendriers avant activation des politiques. Les références numériques d’un export historique, les niveaux d’escalade et les motifs de suspension demandent une revue métier. Les tables historiques restent disponibles pour cette revue. Les noms identiques ou commentaires d’anciennes règles ne confèrent aucun droit de gestion au nouveau plugin.

## Échanges JSON et CSV

Le profil doit détenir la lecture de base du plugin et les droits de la fonction utilisée. Les habilitations se règlent dans **Administration > Profils > SLA/OLA Manager**.

| Opération | Droits à cocher |
| --- | --- |
| Lire la bibliothèque | Référentiels et imports, lecture |
| Créer une base par import | Référentiels et imports, lecture et modification |
| Réimporter dans un brouillon existant | Droits d’import et modification des brouillons |
| Télécharger le brouillon | Lecture de la bibliothèque et lecture du droit Exporter les brouillons JSON |
| Ouvrir l’éditeur JSON complet | Import, modification des brouillons et export JSON |
| Déployer | Droits du déploiement et autorisations natives GLPI, après simulation et confirmation |

Un import ne déploie rien. Le fichier est limité à 512 Kio en UTF-8. La structure version 2 accepte de 1 à 100 règles et de 1 à 16 objectifs par règle. Une propriété répétée, un type incorrect, des balises dans un libellé ou un contenu non conforme entraînent un refus. Le plugin traite le fichier temporaire, puis conserve les données normalisées. Il ne propose aucun téléchargement du fichier d’origine.

Dans **Bibliothèque > Mes bases > Gérer la base**, le bouton **Exporter le JSON** télécharge les règles de la révision affichée. L’historique journalise l’utilisateur, l’entité, la révision et la date. La génération n’ajoute au journal aucune copie du fichier. Le document peut contenir des libellés de clients, de groupes, de catégories et de calendriers. Ne pas saisir de secrets dans ces libellés. Relire le contenu avant partage externe. Le droit d’export encadre le téléchargement, sans empêcher la transcription de libellés déjà visibles à l’écran.

## Première mise en place

1. Choisir l’entité GLPI et ouvrir **Bibliothèque**. Cocher les engagements utiles. Chaque ligne de la bibliothèque récurrente peut couvrir plusieurs priorités. La sélection comprend 11 références SLA et 5 OLA. La suspension et l’expertise sont des variantes à contrôler en cas de recouvrement.
2. Saisir une clé unique, par exemple support-incidents. Sélectionner le calendrier et préparer les règles. Utiliser le nom exact du calendrier GLPI pour les heures ouvrées. Le choix ticket reprend le calendrier du ticket. Le choix 24x7 compte en continu.
3. Dans **Mise en place**, cocher les règles à inclure. Le calendrier commun et le groupe OLA commun sont facultatifs. Enregistrer ces choix avant d’ouvrir **Modifier** sur une ligne. Pour ajouter un objectif, sélectionner son type et enregistrer. L’éditeur se rouvre pour préciser le délai, initialisé à une heure.
4. Choisir **Enregistrer et vérifier**. Contrôler les avertissements et les règles existantes. Tester les critères sur un ticket fictif. La publication requiert la confirmation du lot et les droits natifs. **Historique et retour arrière** permet de restaurer le lot précédent.
5. Pour reprendre une base déjà créée, utiliser **Mes bases > Ouvrir**. Pour actualiser un import, utiliser **Exporter ou réimporter** sur la base concernée.

## Incidents par sévérité

| Sévérité | Priorité GLPI proposée | GTI, prise en charge | GTR, résolution |
| --- | --- | --- | --- |
| S1 · Bloquant avec impact business | 5 · Très haute | 20 min | 4 h |
| S2 · Bloquant sans impact business | 4 · Haute | 1 h | 8 h |
| S3 · Majeur non bloquant | 3 · Moyenne | 2 h | 16 h |
| S4 · Mineur non bloquant | 2 · Basse | Best effort | 48 h |

Les règles du modèle utilisent le type Incident et la priorité, à la création et à la modification. Les sources mail et portail sont couvertes, ainsi que toute autre origine satisfaisant ces critères. Aucun objectif chiffré de GTI n’est créé en S4. Vérifier la priorité produite par chaque flux et le calendrier ouvré de l’entité. Le plugin ne crée aucun calendrier.

La requalification automatique vise les règles par sévérité complètes publiées à partir de cette version. Elle suit un changement explicite de priorité d’un incident ouvert dans l’entité active par un utilisateur habilité à modifier les tickets et la priorité. Elle vérifie les empreintes des règles, les SLA de départ et d’arrivée et leurs identifiants. Elle respecte une autre affectation ou une échéance différente transmise dans la même mise à jour. Les règles personnalisées avec critères supplémentaires, la priorité recalculée sans saisie explicite, les actions automatiques et les publications plus anciennes demandent une recette spécifique. Le calcul du nouveau délai repart de la date de création du ticket selon le moteur GLPI.

## Importer puis publier

- **Bibliothèque** accepte le JSON version 2, le CSV UTF-8 séparé par des points-virgules et le JSON historique `format_version: "1.0"`. Une clé technique stable identifie chaque base dans son entité. L’export JSON contient le brouillon portable.
- **Règles** permet de modifier le nom, l’état, l’ordre dans le lot, les événements, les critères et les objectifs. Le mode JSON permet aussi d’ajouter ou de retirer des règles et des cibles. Les clés assurent la continuité d’identité au réimport. La comparaison à trois versions préserve les champs modifiés localement. Un conflit signale le chemin concerné. Le choix de résolution au réimport vaut pour tous les conflits de cet import.
- **Vérifier avant publication** résout les correspondances dans l’entité, y compris les objets récursifs visibles des parents. Il bloque les correspondances ambiguës, les objectifs incompatibles et les règles actives sans critère. Il liste les chevauchements possibles avec les règles GLPI existantes. L’essai sur ticket fictif porte sur les critères du brouillon. Une recette sur les tickets types de l’instance permet de tester l’ensemble de la chaîne GLPI, y compris ses autres règles et ses gabarits.
- La confirmation publie un lot en transaction, sous verrou d’entité. Le serveur vérifie la révision, le contexte de session, les droits natifs et les empreintes des objets gérés. En cas de changement, relancer la simulation. Les nouvelles règles sont ajoutées en fin de collection, triées par ordre du brouillon puis par clé à ordre égal. Une publication qui modifie le lot renouvelle les règles du lot. Les objectifs inchangés de la publication active sont réutilisés.
- Les objectifs dont les paramètres changent reçoivent un nouvel identifiant natif. Le retour arrière remet en service le lot précédent et conserve les engagements déjà affectés aux tickets. Il concerne la dernière publication active et requiert les droits de déploiement. La journalisation identifie l’utilisateur, l’entité, la révision et l’opération.

### Format portable

Les fichiers du répertoire `examples/` sont directement importables. Le JSON contient `version` et un dictionnaire `rules`. Chaque règle possède un dictionnaire `targets`. La matrice CSV `examples/matrice.csv` accepte une ligne par règle. Une cellule d’objectif vide omet l’affectation. Le format détaillé reprend les en-têtes de `examples/support.csv`, une ligne par objectif. Les colonnes d’une même règle doivent être identiques sur chaque ligne. Les clés acceptent les minuscules ASCII, les chiffres, le point, le tiret court et le souligné. Taille maximale de 512 Kio, 100 règles par référentiel et 16 objectifs par règle.

| Champ | Valeurs |
| --- | --- |
| enabled, order | 0 ou 1 pour l’état, ordre de 1 à 99999 |
| event | 1 à la création, 2 à la modification, 3 pour les deux |
| type | 0 pour tous, 1 pour incident, 2 pour demande |
| priority | 0 pour toutes, 1 à 6 dans l’ordre des priorités GLPI |
| status | JSON, matrice ou éditeur. 0 pour tous, 1 à 6 pour les statuts des tickets GLPI |
| category | Chemin complet d’une catégorie ITIL, chaîne vide pour toutes |
| kind, metric | SLA ou OLA, TTO ou TTR |
| duration, unit | Entier de 1 à 10000. Unité minute, hour, day ou month |
| calendar | 24x7, ticket ou nom exact d’un calendrier autorisé |
| group | Chemin complet du groupe affectable pour une OLA GLPI 12 |

### Différences entre GLPI 11 et 12

| Engagement | GLPI 11 | GLPI 12 |
| --- | --- | --- |
| SLA client | TTO et TTR du ticket | TTO et TTR du ticket |
| OLA interne | Une cible par type sur le ticket | Plusieurs OLA sur le même ticket, identifiées par leur groupe et leur type |
| Règle native | Affectation du champ TTO ou TTR correspondant | Une action d’ajout par OLA |
| Vue ticket du pilotage | Échéance interne du ticket | Groupe, type, échéance et résultat propres à chaque OLA accessible |

Pour un passage du cœur GLPI 11 vers 12, exporter les référentiels avant migration. Pour chaque OLA, renseigner le groupe cible dans le brouillon de la version 12 puis simuler et publier la variante. Une règle de version 11 comportant une OLA ne constitue pas une cible de retour arrière valide pour la version 12.

## Droits et visibilité

Les droits s’attribuent dans les profils GLPI. Un profil de l’interface centrale doit disposer de la lecture de base, puis de la lecture de chaque espace nécessaire. Les opérations d’écriture exigent aussi son droit de modification.

| Espace | Lecture | Modification |
| --- | --- | --- |
| Pilotage | Compteurs, graphiques et tickets autorisés | Aucun privilège de publication |
| Mise en place et bibliothèque | Liste et téléchargement des exemples | Import, reprise historique et réimport |
| Export JSON | Téléchargement du brouillon avec lecture de la bibliothèque | Sans objet |
| Règles | Consultation des brouillons | Édition de règles et d’objectifs |
| Vérification et historique | Historique, simulation avec lecture native des règles de tickets et niveaux de service | Publication et retour arrière avec droits natifs de modification des règles, de création et modification des niveaux de service |
| Paramètres | Consultation de la configuration | Couleurs des graphiques, niveaux des groupes et seuils KPI |

Le périmètre du plugin est l’entité active affichée dans l’en-tête. Les règles produites sont non récursives. Le pilotage vérifie la lecture GLPI de chaque ticket avant les compteurs, les séries et la liste. La vue détaillée des OLA vérifie aussi la lecture de l’engagement et du groupe. Les départs, retours et escalades sont construits à partir des affectations observées et, lorsque disponibles, des événements historiques de l’entité. Le N1 est éligible lorsque tous les groupes du parcours sont configurés. Les parcours inconnus sont exclus de ce dénominateur.

## Lire le pilotage

Le pilotage porte sur les tickets résolus ou clos, visibles et non supprimés, pour la période choisie. Les tuiles reprennent les objectifs associés aux règles métier actives de l’entité, sous réserve de lecture des niveaux de service et des groupes concernés. Cliquer sur une tuile ouvre les tickets filtrés sur l’identifiant exact. Cliquer sur un ticket ouvre sa fiche GLPI. Le filtre de groupe concerne le groupe actuellement affecté. Le parcours liste les affectations observées par le plugin, avec le nombre de groupes distincts. Aucune chronologie antérieure à la collecte ne peut être garantie.

La prise en charge utilise la date de prise en compte et la résolution utilise la date de solution. Sous GLPI 12, chaque période OLA utilise sa propre fin et sa propre échéance. Une seule occurrence par couple ticket et engagement est comptée. Un dépassement prime sur une période incomplète. Les absences de mesure sont exclues du taux de respect.

Dans **Paramètres**, les seuils communs sont 90 %, 75 % et 50 %. Un taux égal à un seuil appartient à la tranche supérieure. Les quatre états sont conforme, sous cible, alerte et critique. Ces alertes sont visuelles. Les notifications par courriel relèvent des niveaux d’escalade GLPI. Trois valeurs personnalisent un engagement. Effacer les trois valeurs rétablit les seuils communs. Un nouvel identifiant natif hérite des seuils communs.

- **FCR confirmé**. Le numérateur compte les solutions uniques explicitement acceptées par un demandeur distinct de l’auteur, sans autre réponse publique, refus ou réouverture observée. Le dénominateur est le nombre de tickets résolus visibles. En l’absence de tout cas interprétable, le taux reste indisponible. Les tickets sans confirmation et ceux avec échanges ou réouverture sont consultables séparément. La mesure concerne les échanges tracés dans GLPI. Aucun champ FCR à saisir.
- **Taux d’escalade erronée**. Le plugin recherche un seul champ actif de type Oui/Non portant le libellé Erreur de qualification dans un bloc Fields de Ticket visible pour le profil et l’entité. Il divise le nombre de Oui par le nombre de Oui et de Non parmi les tickets transférés entre groupes distincts. Une valeur par défaut Non enregistrée par Fields compte comme Non. Une valeur absente reste à qualifier. Sans droit de lecture, en cas d’ambiguïté ou sans Fields, le taux reste indisponible. Vérifier la configuration et le type du champ existant avant la recette.
- **Groupes N1, N2 et N3**. Dans **Paramètres > Groupes support**, rechercher les groupes attribuables par nom ou par identifiant GLPI. Choisir les groupes de chaque niveau, puis cliquer sur **Enregistrer les paramètres**. Le classement est propre à l’entité active. Le numéro affiché distingue les groupes homonymes et permet de conserver le classement après un renommage. Les parcours simultanés ou incomplets sont exclus des calculs de transfert. Le retour au groupe initial constitue un indicateur séparé.

## Graphiques

Les menus, boutons, onglets et tableaux emploient les composants natifs de GLPI. Les couleurs de série proviennent initialement du thème GLPI. Dans **Paramètres > Couleurs des graphiques**, renseigner une couleur par série. Effacer la valeur et enregistrer rétablit le thème de l’entité. Le camembert et les barres journalières partagent cette palette. Les valeurs et les libellés restent accessibles dans la légende et les tableaux. Les cartes des tableaux de bord natifs GLPI utilisent les options de leur widget.

## Désactivation et désinstallation

La désactivation arrête l’interface et la collecte des événements par le plugin. Les règles et objectifs déjà publiés dans GLPI continuent de fonctionner. Avant une désinstallation, exporter les brouillons et réaliser les retours arrière souhaités. La désinstallation supprime les tables et droits du plugin, y compris les tables historiques, et conserve les objets natifs et les tickets.

## Vérifier le paquet

La fiche QUALIFICATION.md du dossier source décrit les commandes de reproduction et le périmètre des essais. Le rapport accompagne les archives de distribution. Le standard de style retenu est PSR-12.

## Licence

Ce logiciel est distribué sous la licence publique générale GNU version 3 ou toute version ultérieure, au choix de l’utilisateur. Le texte de la version 3 figure dans [LICENSE](LICENSE).
