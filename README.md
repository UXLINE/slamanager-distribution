# SLA/OLA Manager pour GLPI

**Version 2.0.1** · GLPI 11 et 12 · UXLINE · GPL-3.0-or-later

SLA/OLA Manager aide les équipes de support à préparer les engagements de service, à vérifier les règles d’affectation et à suivre le respect des délais. GLPI calcule les échéances des tickets.

[Télécharger le ZIP installable](https://github.com/UXLINE/slamanager-distribution/releases/download/2.0.1/slamanager-2.0.1.zip) · [Archive pour la Marketplace](https://github.com/UXLINE/slamanager-distribution/releases/download/2.0.1/glpi-slamanager-2.0.1.tar.bz2) · [XML brut](https://raw.githubusercontent.com/UXLINE/slamanager-distribution/refs/heads/main/slamanager.xml) · [Guide illustré](https://github.com/UXLINE/slamanager-distribution/wiki)

## Prendre en main le plugin

1. Dans **Mise en place**, choisir un modèle ou importer un référentiel JSON ou CSV. Ajuster les règles et les calendriers, puis examiner la simulation avant toute publication.
2. Dans **Pilotage**, sélectionner un engagement pour retrouver les tickets visibles et comprendre le résultat. Les alertes et les couleurs se règlent dans **Paramètres**.
3. Pour les engagements déjà publiés, ouvrir **Intitulés des tickets** et vérifier la correspondance avant confirmation. Le renommage conserve les identifiants et les échéances.

![Engagements par sévérité sur des tickets fictifs](docs/images/tuiles.png)

### Exemple sur un ticket

![Prise en charge sous 30 minutes et résolution sous quatre heures](docs/images/ticket.png)

## Installer ou mettre à jour

Utiliser l’une des deux archives installables de la [version 2.0.1](https://github.com/UXLINE/slamanager-distribution/releases/tag/2.0.1). Les deux contiennent le même dossier `slamanager/`. Les archives automatiques « Source code » de GitHub contiennent aussi les outils de développement.

Sauvegarder le code et la base. Pour une mise à niveau, désactiver le plugin, remplacer son dossier complet, puis le mettre à jour et le réactiver sans désinstallation. Vérifier les profils, les entités, les règles existantes et les calendriers en préproduction. L’extension Fields est facultative pour l’indicateur de qualification.

## Distribution et vérification

Le [manifeste de diffusion](slamanager.xml) à la racine est la référence pour la Marketplace. L’apparition du plugin dans une Marketplace GLPI Cloud dépend de l’autorisation de l’éditeur pour l’instance concernée.

| Fichier | SHA-256 |
| --- | --- |
| glpi-slamanager-2.0.1.tar.bz2 | `5e28fa9edc5f797745eae70bed44a557c127c7cf80262cabe36e632c696bcbb2` |
| slamanager-2.0.1.zip | `4cfc2b1ce3dad6506a4fb26561de73154a988cb507461920760c71d4949781ff` |

Les [sources de la 2.0.1](slamanager/) reprennent les fichiers de la distribution initiale. Les liens de développement présents dans l’archive peuvent nécessiter une autorisation. Les liens de cette page et du manifeste racine donnent accès aux fichiers publics.

Pour reproduire les deux archives, exécuter `python3 build.py` depuis le dossier `slamanager/` avec un répertoire de sortie neuf. Les contrôles internes couvrent GLPI 11.0.11, 11.0.14, 12.0.1 et 12.0.3. Les tests qui modifient une base sont réservés aux instances jetables.

[Contrôles techniques](docs/controles.md) · [Sécurité](SECURITY.md) · [Licence](LICENSE)
