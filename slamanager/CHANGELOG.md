# Historique des versions

## 2.0.3 · 30 décembre 2026

La version stable reprend le correctif des groupes support de la préversion 2.0.3-rc.1.

- Trois sélecteurs multiples GLPI permettent de classer les groupes support en N1, N2 et N3. Le chemin du groupe et son identifiant distinguent les homonymes.
- À la réouverture des paramètres, les sélecteurs affichent les groupes enregistrés pour l’entité active, y compris les classements des versions précédentes. Un groupe déjà classé garde son niveau après un renommage dans GLPI.
- Un message précise les deux niveaux concernés si le même groupe est sélectionné deux fois. La saisie peut être corrigée avant enregistrement.

## 2.0.2 · 23 décembre 2026

- Ajout du logo sur la fiche Marketplace et dans les deux archives installables pour GLPI 11 et 12.
- Lien vers le dépôt public dans la fiche du plugin. Vérification du logo et du manifeste lors de la construction des archives.
- Aucun changement des règles, des droits, des données ou des échéances.

## 2.0.1 · 15 décembre 2026

- Intitulés lisibles sur les tickets, avec nature de l’engagement, délai et unité. Les clés et révisions restent internes.
- Aperçu des noms dans la simulation. Les engagements déjà publiés disposent d’un écran de confirmation distinct. Le renommage est journalisé et préserve les identifiants des engagements partagés lors d’un retour arrière.

## 2.0.0 · 15 décembre 2026

- Bibliothèque d’engagements récurrents et modèle d’incidents à quatre sévérités. Les anciennes bases gardent leurs propres noms et identifiants.
- Import JSON ou CSV en brouillon, édition des règles, simulation puis publication. Contrôle du profil, de l’entité et de la révision. Export JSON soumis à une habilitation distincte.
- Pilotage par objectif actif avec accès aux tickets, seuils personnalisables et palette des graphiques par entité.
- Suivi de l’ordre des affectations, de la résolution au premier contact confirmée et des erreurs de qualification disponibles via Fields.
- OLA du ticket dans GLPI 11 et OLA de groupe dans GLPI 12.

### Mise à niveau

Sauvegarder et remplacer le code en conservant la base. Ne pas désinstaller l’ancien plugin. Vérifier les droits de chaque profil et les calendriers. La reprise des modèles historiques reste volontaire. Les règles natives existantes ne sont pas republiées à l’installation.

### Retour arrière

Pour annuler une publication, utiliser l’historique du référentiel. Pour annuler une mise à niveau du logiciel, restaurer ensemble la sauvegarde de la base et la version précédente des fichiers pendant la fenêtre de maintenance. Une désactivation seule laisse les règles métier actives.
