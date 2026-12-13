# Groupir — repères pour agents

## Exécution et vérification

- Plugin Jeedom `groupir`, minimum Jeedom 4.2 (`plugin_info/info.json`). Le dépôt n'embarque pas le core Jeedom : pour les tests fonctionnels, utiliser une instance de test avec le plugin dans `plugins/groupir/` et des équipements/scénarios disponibles.
- Aucun gestionnaire de dépendances, build ou CI n'est fourni. Vérifications depuis la racine :
  - Test PHP isolé avec doubles Jeedom : `php tests/subcommands.php`.
  - Un fichier PHP : `php -l core/class/groupir.class.php` ; tous : `find core desktop plugin_info tests -type f -name '*.php' -print0 | xargs -0 -n1 php -l`.
  - JavaScript : `node --check desktop/js/groupir.js`.
  - JSON : `for f in plugin_info/info.json core/i18n/*.json; do python3 -m json.tool "$f" > /dev/null || exit 1; done`.
- Ces contrôles ne testent pas les API Jeedom. En instance de test, vérifier sauvegarde/réouverture, exécution des actions, actualisation des infos, widgets dashboard/mobile et, selon le changement, cron et scénarios. Éviter les équipements de production : les actions sont réellement exécutées.

## Contrats à préserver

- `core/class/groupir.class.php` contient `groupir` (`eqLogic`) et `groupirCmd` (`cmd`). L'éditeur `desktop/js/groupir.js` utilise les hooks Jeedom `printEqLogic`, `saveEqLogic` et `addCmdToTable` ; ses requêtes passent par `core/ajax/groupir.ajax.php`, réservé aux administrateurs.
- Les correspondances sont persistées dans `configuration.commands` : synchroniser lecture/écriture JS (`grCollectState`) et validation/normalisation PHP (`preSave`, `normalizeMembers`). Préserver la lecture des anciens membres action avec `action_id`/`actionValue` directs et les valeurs par défaut historiques de `subType`/`aggregate`.
- Les IDs de commandes sont stables : `postSave` associe `status::<id>` et `action::<id>` aux commandes Jeedom et supprime celles qui ne sont plus attendues. Changer un ID ou le type peut donc supprimer la commande existante et ses liens/historique ; désactiver une commande la conserve.
- `postSave` recalcule l'état et reconstruit le listener ; `pull` recalcule les commandes concernées si l'état est en cache. `cron` tourne chaque minute pour les infos de scénarios ou la fraîcheur ; le serveur publie `groupir::update` pour l'éditeur et les widgets si l'état change et qu'un état précédent existe. Garder cohérents ces chemins et le payload.
- `plugin_info/install.php` sauvegarde tous les groupes lors d'une mise à jour et retire les listeners à la suppression : une validation ou migration modifiée affecte donc aussi les groupes existants lors de l'update.
- La comparaison et les choix de sous-type/calcul existent en PHP et en JS : maintenir les deux côtés cohérents. Les templates `core/template/dashboard/groupir.html` et `core/template/mobile/groupir.html` sont presque identiques ; reporter les changements communs dans les deux sans effacer leurs différences de racine.
- Les libellés français utilisent `{{...}}` ou `__(..., __FILE__)` ; les traductions sont dans les quatre JSON `core/i18n/`, indexés par chemin de fichier source. Mettre à jour chaque langue et les deux clés de template si nécessaire ; documentation utilisateur dans `docs/<locale>/`.
