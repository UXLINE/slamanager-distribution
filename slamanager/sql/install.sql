CREATE TABLE IF NOT EXISTS `glpi_plugin_slamanager_catalogs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `entities_id` int unsigned NOT NULL,
  `catalog_key` varchar(64) NOT NULL,
  `revision` int unsigned NOT NULL DEFAULT 1,
  `source` mediumtext NOT NULL,
  `draft` mediumtext NOT NULL,
  `live` mediumtext NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `scope` (`entities_id`,`catalog_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_slamanager_batches` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `entities_id` int unsigned NOT NULL,
  `catalogs_id` int unsigned NOT NULL, `revision` int unsigned NOT NULL,
  `event` varchar(16) NOT NULL, `users_id` int unsigned NOT NULL,
  `snapshot` mediumtext NOT NULL, `date_creation` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), KEY `scope` (`entities_id`,`catalogs_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_slamanager_preferences` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `entities_id` int unsigned NOT NULL, `settings` text NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `scope` (`entities_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_slamanager_actors` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `entities_id` int unsigned NOT NULL,
  `tickets_id` int unsigned NOT NULL, `groups_id` int unsigned NOT NULL, `event` varchar(8) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), KEY `ticket` (`entities_id`,`tickets_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
