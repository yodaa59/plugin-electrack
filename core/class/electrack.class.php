<?php
/* This file is part of the electrack plugin for Jeedom.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/electrackSource.class.php';
require_once __DIR__ . '/electrackEnergy.class.php';
require_once __DIR__ . '/electrackLevel.class.php';
require_once __DIR__ . '/electrackContract.class.php';
require_once __DIR__ . '/electrackPanel.class.php';
require_once __DIR__ . '/electrackHistory.class.php';
require_once __DIR__ . '/electrackComparator.class.php';
require_once __DIR__ . '/electrackWizard.class.php';
require_once __DIR__ . '/electrackTempo.class.php';
require_once __DIR__ . '/electrackHints.class.php';

/**
 * Équipement electrack = compteur général.
 */
class electrack extends eqLogic {

	/* Version du schéma de base de données */
	const DB_VERSION = 9;

	/* Durée d'une tranche du tampon de collecte, en secondes */
	const BUCKET = 300;

	/* Délai avant de considérer une tranche comme terminée, en secondes */
	const BUCKET_GRACE = 30;

	/* Rattrapage maximal après un arrêt, en tranches (24 h) */
	const BUCKET_CATCHUP = 288;

	/* Plugins dont les commandes sont déjà des calculs : masquées à la découverte */
	const DERIVED_PLUGINS = array('conso', 'consoWidget', 'energy3', 'ElectricityCost', 'electrack');

	/* Types génériques Jeedom reconnus et grandeur associée (P = puissance, E = énergie) */
	const GENERIC_TYPES = array(
		'POWER' => 'P',
		'CONSUMPTION' => 'E',
		'DAILY_CONSUMPTION' => 'E',
		'PRODUCTION' => 'E',
		'DAILY_PRODUCTION' => 'E',
	);

	/* Unités reconnues et grandeur associée */
	const UNITS = array('w' => 'P', 'kw' => 'P', 'va' => 'P', 'wh' => 'E', 'kwh' => 'E');

	/* Valeurs par défaut de la configuration */
	const DEFAULTS = array(
		'rawRetention' => 7,        // jours
		'defaultMaxPower' => 36000, // W
		'muteDelay' => 3600,        // s
		'defaultMaxGap' => 1200,    // s
		'slotRetention' => 24,      // mois
	);

	/*     * ***********************Configuration*************************** */

	/*
	 * Les mesures brutes sont datées en UTC : en heure locale, l'heure répétée du passage à
	 * l'heure d'hiver (deux fois 2 h 30) serait ambiguë. Tranches, jours et mois restent locaux.
	 */
	public static function rawDate($_ts) {
		return gmdate('Y-m-d H:i:s', $_ts);
	}

	public static function rawTs($_datetime) {
		return strtotime($_datetime . ' UTC');
	}

	/* Migration 9 : dates des mesures brutes de l'heure locale vers UTC (copie, puis échange des tables). */
	private static function migrateRawToUtc() {
		$range = DB::Prepare('SELECT MIN(`datetime`) mi, MAX(`datetime`) ma FROM electrack_raw', array(), DB::FETCH_TYPE_ROW);
		if (!is_array($range) || $range['mi'] === null) {
			return;
		}
		DB::Prepare('DROP TABLE IF EXISTS electrack_raw_utc', array(), DB::FETCH_TYPE_ROW);
		DB::Prepare('CREATE TABLE electrack_raw_utc LIKE electrack_raw', array(), DB::FETCH_TYPE_ROW);
		// Une copie par période de décalage constant (entre deux changements d'heure).
		$from = strtotime($range['mi']);
		$to = strtotime($range['ma']) + 1;
		$zone = new DateTimeZone(date_default_timezone_get());
		$bounds = array($from);
		foreach ($zone->getTransitions($from, $to) as $i => $transition) {
			if ($i > 0) {
				$bounds[] = $transition['ts'];
			}
		}
		$bounds[] = $to;
		for ($i = 0; $i + 1 < count($bounds); $i++) {
			$offset = $zone->getOffset(new DateTime('@' . $bounds[$i]));
			DB::Prepare('INSERT IGNORE INTO electrack_raw_utc (source_id, kind, `datetime`, `value`, status)
				SELECT source_id, kind, `datetime` - INTERVAL :offset SECOND, `value`, status FROM electrack_raw
				WHERE `datetime` >= :from AND `datetime` < :to', array(
				'offset' => $offset, 'from' => date('Y-m-d H:i:s', $bounds[$i]), 'to' => date('Y-m-d H:i:s', $bounds[$i + 1]),
			), DB::FETCH_TYPE_ROW);
		}
		DB::Prepare('RENAME TABLE electrack_raw TO electrack_raw_old, electrack_raw_utc TO electrack_raw', array(), DB::FETCH_TYPE_ROW);
		DB::Prepare('DROP TABLE electrack_raw_old', array(), DB::FETCH_TYPE_ROW);
	}

	public static function getParam($_key) {
		$value = config::byKey($_key, __CLASS__, '');
		return ($value === '' || $value === null) ? self::DEFAULTS[$_key] : $value;
	}

	/*     * ***********************Base de données*************************** */

	/* Crée ou met à jour les tables selon la version de schéma enregistrée. */
	public static function migrate() {
		$version = (int) config::byKey('dbVersion', __CLASS__, 0);
		if ($version < 1) {
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_source` (
				`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
				`eqLogic_id` INT NOT NULL,
				`parent_id` INT UNSIGNED NULL,
				`name` VARCHAR(127) NULL,
				`role` VARCHAR(32) NOT NULL DEFAULT "consumption",
				`energy_cmd_id` INT NULL,
				`power_cmd_id` INT NULL,
				`invert` TINYINT(1) NOT NULL DEFAULT 0,
				`max_gap` INT UNSIGNED NULL,
				`max_power` INT UNSIGNED NULL,
				`isEnable` TINYINT(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `eqLogic_id` (`eqLogic_id`),
				KEY `parent_id` (`parent_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_raw` (
				`source_id` INT UNSIGNED NOT NULL,
				`kind` CHAR(1) NOT NULL,
				`datetime` DATETIME NOT NULL,
				`value` DOUBLE NOT NULL,
				`status` TINYINT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`source_id`, `kind`, `datetime`),
				KEY `datetime` (`datetime`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			config::save('dbVersion', 1, __CLASS__);
		}
		if ($version < 2) {
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_energy` (
				`source_id` INT UNSIGNED NOT NULL,
				`flow` VARCHAR(20) NOT NULL,
				`slot` DATETIME NOT NULL,
				`energy` DOUBLE NOT NULL DEFAULT 0,
				`coverage` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`source_id`, `flow`, `slot`),
				KEY `slot` (`slot`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_day` (
				`source_id` INT UNSIGNED NOT NULL,
				`flow` VARCHAR(20) NOT NULL,
				`day` DATE NOT NULL,
				`energy` DOUBLE NOT NULL DEFAULT 0,
				`coverage` INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`source_id`, `flow`, `day`),
				KEY `day` (`day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_month` (
				`source_id` INT UNSIGNED NOT NULL,
				`flow` VARCHAR(20) NOT NULL,
				`month` DATE NOT NULL,
				`energy` DOUBLE NOT NULL DEFAULT 0,
				`coverage` INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`source_id`, `flow`, `month`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_state` (
				`source_id` INT UNSIGNED NOT NULL,
				`kind` CHAR(1) NOT NULL,
				`last_ts` INT UNSIGNED NOT NULL,
				`last_value` DOUBLE NOT NULL,
				PRIMARY KEY (`source_id`, `kind`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			config::save('dbVersion', 2, __CLASS__);
		}
		if ($version < 3) {
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_type` (
				`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
				`name` VARCHAR(127) NOT NULL,
				`parent_id` INT UNSIGNED NULL,
				`builtin` VARCHAR(32) NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `builtin` (`builtin`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_group` (
				`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
				`name` VARCHAR(127) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `name` (`name`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_source_group` (
				`source_id` INT UNSIGNED NOT NULL,
				`group_id` INT UNSIGNED NOT NULL,
				PRIMARY KEY (`source_id`, `group_id`),
				KEY `group_id` (`group_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			$columns = array_column(DB::Prepare('SHOW COLUMNS FROM `electrack_source`', array(), DB::FETCH_TYPE_ALL), 'Field');
			if (!in_array('type_id', $columns)) {
				DB::Prepare('ALTER TABLE `electrack_source` ADD `type_id` INT UNSIGNED NULL, ADD `category` VARCHAR(32) NULL, ADD `object_id` INT NULL', array(), DB::FETCH_TYPE_ROW);
			}
			electrackLevel::seedTypes();
			config::save('dbVersion', 3, __CLASS__);
		}
		if ($version < 4) {
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_contract` (
				`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
				`eqLogic_id` INT NOT NULL,
				`kind` VARCHAR(16) NOT NULL DEFAULT "base",
				`kva` DOUBLE NULL,
				`tempo_cmd_id` INT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `eqLogic_id` (`eqLogic_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_tariff` (
				`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
				`contract_id` INT UNSIGNED NOT NULL,
				`start_date` DATE NOT NULL,
				`subscription` DOUBLE NOT NULL DEFAULT 0,
				`resale` DOUBLE NOT NULL DEFAULT 0,
				`default_price` DOUBLE NULL,
				`periods` TEXT NULL,
				`tempo` TEXT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `contract_start` (`contract_id`, `start_date`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_tempo` (
				`day` DATE NOT NULL,
				`color` VARCHAR(8) NOT NULL,
				`origin` VARCHAR(32) NULL,
				PRIMARY KEY (`day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			foreach (array('electrack_energy', 'electrack_day', 'electrack_month') as $table) {
				$columns = array_column(DB::Prepare('SHOW COLUMNS FROM `' . $table . '`', array(), DB::FETCH_TYPE_ALL), 'Field');
				if (!in_array('cost', $columns)) {
					DB::Prepare('ALTER TABLE `' . $table . '` ADD `cost` DOUBLE NULL', array(), DB::FETCH_TYPE_ROW);
				}
			}
			config::save('dbVersion', 4, __CLASS__);
		}
		if ($version < 5) {
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_peak` (
				`source_id` INT UNSIGNED NOT NULL,
				`flow` VARCHAR(20) NOT NULL,
				`day` DATE NOT NULL,
				`peak` DOUBLE NOT NULL,
				`at` DATETIME NOT NULL,
				PRIMARY KEY (`source_id`, `flow`, `day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_weather` (
				`eqLogic_id` INT NOT NULL,
				`day` DATE NOT NULL,
				`sum` DOUBLE NOT NULL DEFAULT 0,
				`count` INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`eqLogic_id`, `day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			config::save('dbVersion', 5, __CLASS__);
		}
		if ($version < 6) {
			$columns = array_column(DB::Prepare('SHOW COLUMNS FROM `electrack_state`', array(), DB::FETCH_TYPE_ALL), 'Field');
			if (!in_array('first_ts', $columns)) {
				DB::Prepare('ALTER TABLE `electrack_state` ADD `first_ts` INT UNSIGNED NULL, ADD `first_value` DOUBLE NULL', array(), DB::FETCH_TYPE_ROW);
			}
			// Premier point traité des sources existantes : la plus ancienne mesure brute encore présente.
			foreach (DB::Prepare('SELECT source_id, kind FROM electrack_state WHERE first_ts IS NULL', array(), DB::FETCH_TYPE_ALL) as $row) {
				$first = DB::Prepare('SELECT `datetime`, `value` FROM electrack_raw WHERE source_id=:id AND kind=:kind AND status<>1 ORDER BY `datetime` LIMIT 1',
					array('id' => $row['source_id'], 'kind' => $row['kind']), DB::FETCH_TYPE_ROW);
				if (is_array($first)) {
					DB::Prepare('UPDATE electrack_state SET first_ts=:ts, first_value=:v WHERE source_id=:id AND kind=:kind',
						array('ts' => strtotime($first['datetime']), 'v' => $first['value'], 'id' => $row['source_id'], 'kind' => $row['kind']), DB::FETCH_TYPE_ROW);
				}
			}
			config::save('dbVersion', 6, __CLASS__);
		}
		if ($version < 7) {
			DB::Prepare('CREATE TABLE IF NOT EXISTS `electrack_offer` (
				`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
				`eqLogic_id` INT NOT NULL,
				`name` VARCHAR(127) NOT NULL,
				`kind` VARCHAR(16) NOT NULL,
				`tariff` TEXT NOT NULL,
				PRIMARY KEY (`id`),
				KEY `eqLogic_id` (`eqLogic_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', array(), DB::FETCH_TYPE_ROW);
			config::save('dbVersion', 7, __CLASS__);
		}
		if ($version < 8) {
			$columns = array_column(DB::Prepare('SHOW COLUMNS FROM `electrack_tariff`', array(), DB::FETCH_TYPE_ALL), 'Field');
			if (!in_array('taxes', $columns)) {
				DB::Prepare('ALTER TABLE `electrack_tariff` ADD `taxes` TEXT NULL', array(), DB::FETCH_TYPE_ROW);
			}
			config::save('dbVersion', 8, __CLASS__);
		}
		if ($version < 9) {
			self::migrateRawToUtc();
			config::save('dbVersion', 9, __CLASS__);
		}
	}

	/* Supprime toutes les données du plugin (désinstallation). */
	public static function uninstall() {
		$listener = listener::byClassAndFunction(__CLASS__, 'onEvent');
		if (is_object($listener)) {
			$listener->remove();
		}
		foreach (array('electrack_raw', 'electrack_energy', 'electrack_day', 'electrack_month', 'electrack_state', 'electrack_type', 'electrack_group', 'electrack_source_group', 'electrack_contract', 'electrack_tariff', 'electrack_tempo', 'electrack_peak', 'electrack_weather', 'electrack_offer') as $table) {
			DB::Prepare('DROP TABLE IF EXISTS `' . $table . '`', array(), DB::FETCH_TYPE_ROW);
		}
		DB::Prepare('DROP TABLE IF EXISTS `electrack_source`', array(), DB::FETCH_TYPE_ROW);
		cache::delete('electrack::map');
		config::remove('dbVersion', __CLASS__);
		config::remove('lastBucket', __CLASS__);
		config::remove('lastFlush', __CLASS__);
		config::remove('lastProcess', __CLASS__);
		config::remove('recalc', __CLASS__);
		config::remove('imports', __CLASS__);
		config::remove('autoImport', __CLASS__);
		config::remove('tempoOnline', __CLASS__);
		config::remove('tempoBackfill', __CLASS__);
		config::remove('tempoLastFetch', __CLASS__);
		foreach (array('hintsDismissed', 'hintsNotified', 'invertPending') as $key) {
			config::remove($key, __CLASS__);
		}
	}

	/*     * ***********************Collecte*************************** */

	/*
	 * Reconstruit la table de correspondance commande -> sources (en cache)
	 * et l'unique listener du plugin.
	 */
	public static function updateListener() {
		$map = array();
		foreach (electrackSource::all(true) as $source) {
			$eqLogic = eqLogic::byId($source->getEqLogic_id());
			if (!is_object($eqLogic) || $eqLogic->getIsEnable() != 1) {
				continue;
			}
			foreach (array('E', 'P') as $kind) {
				$cmd = $source->getCmd($kind);
				if (!is_object($cmd)) {
					continue;
				}
				$map[$cmd->getId()][] = array(
					'source_id' => (int) $source->getId(),
					'kind' => $kind,
					'factor' => electrackSource::unitFactor($cmd->getUnite()),
				);
			}
		}
		cache::set('electrack::map', $map);

		$listener = listener::byClassAndFunction(__CLASS__, 'onEvent');
		if (count($map) == 0) {
			if (is_object($listener)) {
				$listener->remove();
			}
			return;
		}
		if (!is_object($listener)) {
			$listener = new listener();
			$listener->setClass(__CLASS__);
			$listener->setFunction('onEvent');
		}
		// Exécution dans le processus émetteur : aucun processus PHP lancé par valeur reçue.
		$listener->setOption(array('background' => false));
		$listener->emptyEvent();
		foreach (array_keys($map) as $cmd_id) {
			$listener->addEvent($cmd_id);
		}
		$listener->save();
	}

	public static function getMap() {
		$map = cache::byKey('electrack::map')->getValue(null);
		if (!is_array($map)) {
			self::updateListener();
			$map = cache::byKey('electrack::map')->getValue(array());
		}
		return $map;
	}

	public static function bufferKey($_cmd_id, $_bucket) {
		return 'electrack::buf::' . $_cmd_id . '::' . $_bucket;
	}

	/*
	 * Réception d'une valeur. Exécuté dans le processus du plugin qui émet la valeur :
	 * doit rester minimal, sans accès base, et ne jamais lever d'erreur.
	 */
	public static function onEvent($_options) {
		try {
			$value = $_options['value'] ?? null;
			if (!is_numeric($value)) {
				return;
			}
			$now = time();
			$ts = (!empty($_options['datetime'])) ? strtotime($_options['datetime']) : false;
			// Date absente ou dans le futur (horloge d'un module fausse) : l'heure de réception.
			if ($ts === false || $ts > $now) {
				$ts = $now;
			}
			$key = self::bufferKey((int) $_options['event_id'], intdiv($now, self::BUCKET));
			$buffer = cache::byKey($key)->getValue(array());
			if (!is_array($buffer)) {
				$buffer = array();
			}
			$buffer[] = array($ts, (float) $value);
			cache::set($key, $buffer, 2 * 86400);
		} catch (Throwable $e) {
			// Ne jamais perturber le plugin émetteur.
		}
	}

	/*     * ***********************Crons*************************** */

	/* Base en retard sur le code (mise à jour incomplète) : migration avant tout traitement. */
	public static function ensureSchema() {
		if ((int) config::byKey('dbVersion', __CLASS__, 0) < self::DB_VERSION) {
			self::migrate();
		}
	}

	public static function cron() {
		try {
			self::ensureSchema();
			electrackLevel::updatePowerCommands();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de la mise à jour des puissances :', __FILE__) . ' ' . $e->getMessage());
		}
	}

	public static function cron5() {
		try {
			self::ensureSchema();
			// Inversions demandées : avant l'enregistrement des nouvelles mesures.
			electrackHints::applyPending();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de l\'inversion d\'une mesure :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			self::flush();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de l\'enregistrement des mesures :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackEnergy::process();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors du calcul de l\'énergie :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackHistory::step();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de l\'import de l\'historique :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackTempo::backfillStep();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de la récupération des couleurs Tempo :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackContract::recalcStep();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors du recalcul des coûts :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackLevel::cacheSlotPower();
			electrackLevel::updateEnergyCommands();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de la mise à jour des commandes :', __FILE__) . ' ' . $e->getMessage());
		}
	}

	public static function cronHourly() {
		try {
			electrackContract::readTempoCommands();
			electrackTempo::refresh();
			electrackTempo::updateCommands();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors du relevé de la couleur Tempo :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackPanel::readTemperatures();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors du relevé de la température :', __FILE__) . ' ' . $e->getMessage());
		}
	}

	public static function cronDaily() {
		try {
			self::updateListener();
			self::purge();
			electrackEnergy::purge();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de la purge :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			self::purgeOrphans();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de la purge :', __FILE__) . ' ' . $e->getMessage());
		}
		try {
			electrackHints::notify();
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Erreur lors de la recherche de réglages à corriger :', __FILE__) . ' ' . $e->getMessage());
		}
	}

	/* Données d'une source supprimée pendant un calcul (le calcul a pu les réécrire après la suppression). */
	public static function purgeOrphans() {
		$ids = array_map('intval', array_column(DB::Prepare('SELECT id FROM electrack_source', array(), DB::FETCH_TYPE_ALL), 'id'));
		foreach (array('electrack_raw', 'electrack_energy', 'electrack_day', 'electrack_month', 'electrack_state', 'electrack_peak', 'electrack_source_group') as $table) {
			foreach (DB::Prepare('SELECT DISTINCT source_id FROM ' . $table, array(), DB::FETCH_TYPE_ALL) as $row) {
				if (!in_array((int) $row['source_id'], $ids)) {
					DB::Prepare('DELETE FROM ' . $table . ' WHERE source_id=:id', array('id' => $row['source_id']), DB::FETCH_TYPE_ROW);
				}
			}
		}
	}

	/* Vide les tranches terminées du tampon vers la table des mesures brutes. */
	public static function flush() {
		$start = microtime(true);
		$lastComplete = intdiv(time() - self::BUCKET_GRACE, self::BUCKET) - 1;
		$lastBucket = (int) config::byKey('lastBucket', __CLASS__, 0);
		if ($lastBucket <= 0) {
			$lastBucket = $lastComplete - 12;
		}
		$first = max($lastBucket + 1, $lastComplete - self::BUCKET_CATCHUP + 1);
		if ($first > $lastComplete) {
			return;
		}

		// Lecture des tranches terminées, regroupées par source et par grandeur.
		$values = array();
		$keys = array();
		foreach (self::getMap() as $cmd_id => $targets) {
			for ($bucket = $first; $bucket <= $lastComplete; $bucket++) {
				$key = self::bufferKey($cmd_id, $bucket);
				$buffer = cache::byKey($key)->getValue(null);
				if (!is_array($buffer)) {
					continue;
				}
				$keys[] = $key;
				foreach ($targets as $target) {
					foreach ($buffer as $point) {
						$values[$target['source_id']][$target['kind']][] = array($point[0], $point[1] * $target['factor']);
					}
				}
			}
		}

		// Jeedom ne déclenche pas les listeners quand une valeur se répète : une puissance stable
		// (radiateur à 2000 W pendant 3 h) ou un index immobile (solaire la nuit) ne produirait
		// aucune mesure. La date de collecte, elle, est mise à jour à chaque relevé : on ajoute
		// donc la valeur courante à cette date.
		$windowStart = $first * self::BUCKET;
		foreach (self::getMap() as $cmd_id => $targets) {
			$cmd = null;
			foreach ($targets as $target) {
				if ($cmd === null) {
					$cmd = cmd::byId($cmd_id);
				}
				if (!is_object($cmd)) {
					break;
				}
				$ts = strtotime($cmd->getCollectDate());
				$value = $cmd->execCmd();
				if ($ts === false || $ts < $windowStart || !is_numeric($value)) {
					break;
				}
				$values[$target['source_id']][$target['kind']][] = array($ts, $value * $target['factor']);
			}
		}

		$rows = array();
		$stats = array('rows' => 0, 'aberrant' => 0, 'reset' => 0);
		foreach ($values as $source_id => $kinds) {
			$source = electrackSource::byId($source_id);
			if (!is_object($source)) {
				continue;
			}
			foreach ($kinds as $kind => $points) {
				foreach (self::filterPoints($source, $kind, $points) as $row) {
					$rows[] = $row;
					if ($row[4] == electrackSource::STATUS_ABERRANT) {
						$stats['aberrant']++;
					} elseif ($row[4] == electrackSource::STATUS_RESET) {
						$stats['reset']++;
					}
				}
			}
		}
		self::insertRaw($rows);
		$stats['rows'] = count($rows);

		foreach ($keys as $key) {
			cache::delete($key);
		}
		config::save('lastBucket', $lastComplete, __CLASS__);
		$stats['time'] = date('Y-m-d H:i:s');
		$stats['duration'] = round(microtime(true) - $start, 3);
		config::save('lastFlush', $stats, __CLASS__);
		log::add(__CLASS__, 'debug', 'Enregistrement : ' . json_encode($stats));
	}

	/*
	 * Normalise et qualifie les points d'une source (tri, dédoublonnage à la seconde,
	 * inversion du signe, valeurs aberrantes, index qui recule).
	 * Retourne des lignes [source_id, kind, datetime, value, status].
	 */
	public static function filterPoints($_source, $_kind, $_points) {
		usort($_points, function ($a, $b) {
			return $a[0] <=> $b[0];
		});
		$bySecond = array();
		foreach ($_points as $point) {
			$bySecond[(int) $point[0]] = $point[1]; // la dernière valeur de la seconde l'emporte
		}
		$maxPower = ($_source->getMax_power() !== null) ? (float) $_source->getMax_power() : (float) self::getParam('defaultMaxPower');
		$name = $_source->getDisplayName();
		$rows = array();

		if ($_kind == 'P') {
			$sign = ($_source->getInvert() == 1) ? -1 : 1;
			foreach ($bySecond as $ts => $value) {
				$value = $value * $sign;
				$status = electrackSource::STATUS_OK;
				if (abs($value) > $maxPower) {
					$status = electrackSource::STATUS_ABERRANT;
					log::add(__CLASS__, 'warning', $name . ' : ' . __('puissance aberrante ignorée', __FILE__) . ' (' . $value . ' W, ' . date('Y-m-d H:i:s', $ts) . ')');
				}
				$rows[] = array((int) $_source->getId(), 'P', self::rawDate($ts), $value, $status);
			}
			return $rows;
		}

		// Index : classement à partir de la dernière référence connue ; une valeur douteuse en fin
		// de lot attend la valeur suivante (tampon « pending ») avant d'être tranchée.
		$last = DB::Prepare('SELECT `datetime`, `value` FROM electrack_raw
			WHERE source_id=:source_id AND kind="E" AND status<>:aberrant ORDER BY `datetime` DESC LIMIT 1',
			array('source_id' => $_source->getId(), 'aberrant' => electrackSource::STATUS_ABERRANT), DB::FETCH_TYPE_ROW);
		$prevTs = is_array($last) ? self::rawTs($last['datetime']) : null;
		$prevValue = is_array($last) ? (float) $last['value'] : null;
		$pendingKey = 'electrack::pendingE::' . $_source->getId();
		$pending = cache::byKey($pendingKey)->getValue(null);
		if (is_array($pending) && !isset($bySecond[(int) $pending[0]])) {
			$bySecond[(int) $pending[0]] = $pending[1];
			ksort($bySecond);
		}
		$points = array();
		foreach ($bySecond as $ts => $value) {
			$points[] = array($ts, $value);
		}
		$result = electrackSource::classifyIndex($points, $prevTs, $prevValue, $maxPower);
		if ($result['pending'] === null) {
			cache::delete($pendingKey);
		} else {
			cache::set($pendingKey, $result['pending'], 7 * 86400);
		}
		foreach ($result['rows'] as $row) {
			list($ts, $value, $status) = $row;
			if ($status == electrackSource::STATUS_RESET) {
				log::add(__CLASS__, 'warning', $name . ' : ' . __('index en recul ou en saut confirmé, remise à zéro ou changement de compteur', __FILE__) . ' (' . $value . ' Wh, ' . date('Y-m-d H:i:s', $ts) . ')');
			} elseif ($status == electrackSource::STATUS_ABERRANT) {
				log::add(__CLASS__, 'warning', $name . ' : ' . __('index aberrant ignoré', __FILE__) . ' (' . $value . ' Wh, ' . date('Y-m-d H:i:s', $ts) . ')');
			}
			$rows[] = array((int) $_source->getId(), 'E', self::rawDate($ts), $value, $status);
		}
		return $rows;
	}

	/* Écriture des mesures brutes par lots. */
	public static function insertRaw($_rows) {
		foreach (array_chunk($_rows, 500) as $chunk) {
			$sql = array();
			$params = array();
			foreach ($chunk as $i => $row) {
				$sql[] = "(:s$i, :k$i, :d$i, :v$i, :t$i)";
				$params["s$i"] = $row[0];
				$params["k$i"] = $row[1];
				$params["d$i"] = $row[2];
				$params["v$i"] = $row[3];
				$params["t$i"] = $row[4];
			}
			DB::Prepare('INSERT INTO electrack_raw (source_id, kind, `datetime`, `value`, status) VALUES ' . implode(',', $sql)
				. ' ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), status=VALUES(status)', $params, DB::FETCH_TYPE_ROW);
		}
	}

	/* Purge des mesures brutes au-delà de la durée de conservation, par petits lots. */
	public static function purge() {
		$limit = self::rawDate(strtotime('-' . (int) self::getParam('rawRetention') . ' days'));
		for ($i = 0; $i < 200; $i++) {
			DB::Prepare('DELETE FROM electrack_raw WHERE `datetime` < :limit LIMIT 5000', array('limit' => $limit), DB::FETCH_TYPE_ROW);
			$left = DB::Prepare('SELECT 1 FROM electrack_raw WHERE `datetime` < :limit LIMIT 1', array('limit' => $limit), DB::FETCH_TYPE_ROW);
			if (!is_array($left)) {
				break;
			}
		}
	}

	/*     * ***********************Découverte*************************** */

	/*
	 * Liste les équipements Jeedom qui portent des commandes de puissance ou d'énergie.
	 * Un équipement = une source proposée, avec ses commandes de puissance et d'index.
	 */
	public static function discover() {
		$generic = '"' . implode('","', array_keys(self::GENERIC_TYPES)) . '"';
		$units = '"' . implode('","', array_keys(self::UNITS)) . '"';
		$sql = 'SELECT c.id, c.name, c.unite, c.generic_type, c.eqLogic_id, c.configuration
			FROM cmd c JOIN eqLogic e ON e.id=c.eqLogic_id
			WHERE c.type="info" AND c.subType="numeric"
			AND (c.generic_type IN (' . $generic . ') OR LOWER(TRIM(c.unite)) IN (' . $units . '))
			ORDER BY e.name, c.name';
		$used = array();
		foreach (electrackSource::all() as $source) {
			foreach (array($source->getEnergy_cmd_id(), $source->getPower_cmd_id()) as $cmd_id) {
				if ($cmd_id !== null) {
					$used[$cmd_id] = true;
				}
			}
		}
		$result = array();
		foreach (DB::Prepare($sql, array(), DB::FETCH_TYPE_ALL) as $row) {
			$unit = strtolower(trim((string) $row['unite']));
			if (isset(self::UNITS[$unit])) {
				$kind = self::UNITS[$unit];
			} elseif ($unit == '' && isset(self::GENERIC_TYPES[$row['generic_type']])) {
				$kind = self::GENERIC_TYPES[$row['generic_type']];
			} else {
				continue; // ampères ou unité incompatible
			}
			$eqLogic_id = $row['eqLogic_id'];
			if (!isset($result[$eqLogic_id])) {
				$eqLogic = eqLogic::byId($eqLogic_id);
				if (!is_object($eqLogic)) {
					continue;
				}
				$result[$eqLogic_id] = array(
					'eqLogic_id' => $eqLogic_id,
					'name' => $eqLogic->getHumanName(),
					'plugin' => $eqLogic->getEqType_name(),
					'isEnable' => $eqLogic->getIsEnable(),
					'derived' => in_array($eqLogic->getEqType_name(), self::DERIVED_PLUGINS),
					'P' => array(),
					'E' => array(),
					'role' => 'consumption',
				);
			}
			// Commande calculée à partir d'autres commandes (ex. virtuel) : déjà un agrégat.
			$configuration = json_decode((string) $row['configuration'], true);
			$calculated = is_array($configuration) && isset($configuration['calcul']) && strpos((string) $configuration['calcul'], '#') !== false;
			$result[$eqLogic_id][$kind][] = array(
				'id' => $row['id'],
				'calculated' => $calculated,
				'name' => $row['name'],
				'unit' => $row['unite'],
				'generic_type' => $row['generic_type'],
				'apparent' => ($unit == 'va'),
				'used' => isset($used[$row['id']]),
			);
			if (in_array($row['generic_type'], array('PRODUCTION', 'DAILY_PRODUCTION'))) {
				$result[$eqLogic_id]['role'] = 'production';
			}
		}
		// Les commandes typées passent en tête (choix par défaut).
		foreach ($result as &$item) {
			foreach (array('P', 'E') as $kind) {
				usort($item[$kind], function ($a, $b) {
					return ((int) ($b['generic_type'] != '')) <=> ((int) ($a['generic_type'] != ''));
				});
			}
			$item['used'] = false;
			$allCalculated = true;
			foreach (array_merge($item['P'], $item['E']) as $cmd) {
				$item['used'] = $item['used'] || $cmd['used'];
				$allCalculated = $allCalculated && $cmd['calculated'];
			}
			$item['derived'] = $item['derived'] || $allCalculated;
		}
		unset($item);
		usort($result, function ($a, $b) {
			return strnatcasecmp($a['name'], $b['name']);
		});
		return $result;
	}

	/*     * ***********************Santé*************************** */

	public static function health($_eqLogic_id = null) {
		$muteDelay = (int) self::getParam('muteDelay');
		$sources = ($_eqLogic_id === null) ? electrackSource::all() : electrackSource::byEqLogicId($_eqLogic_id);
		$result = array('sources' => array(), 'cron' => array());
		foreach ($sources as $source) {
			$item = array(
				'id' => $source->getId(),
				'name' => $source->getDisplayName(),
				'role' => $source->getRole(),
				'isEnable' => $source->getIsEnable(),
				'kinds' => array(),
			);
			foreach (array('P', 'E') as $kind) {
				$cmd_id = ($kind == 'E') ? $source->getEnergy_cmd_id() : $source->getPower_cmd_id();
				if ($cmd_id === null) {
					continue;
				}
				$cmd = cmd::byId($cmd_id);
				$info = array('cmd_id' => $cmd_id, 'exists' => is_object($cmd));
				if (is_object($cmd)) {
					$info['cmd'] = $cmd->getHumanName();
					$info['unit'] = $cmd->getUnite();
					$info['value'] = $cmd->execCmd();
					$info['collectDate'] = $cmd->getCollectDate();
					$age = time() - strtotime($cmd->getCollectDate());
					$info['mute'] = ($cmd->getCollectDate() == '' || $age > $muteDelay);
				}
				$last = DB::Prepare('SELECT `datetime`, `value`, status FROM electrack_raw WHERE source_id=:id AND kind=:kind ORDER BY `datetime` DESC LIMIT 1',
					array('id' => $source->getId(), 'kind' => $kind), DB::FETCH_TYPE_ROW);
				if (is_array($last)) {
					$last['datetime'] = date('Y-m-d H:i:s', self::rawTs($last['datetime']));
				}
				$info['lastRaw'] = is_array($last) ? $last : null;
				$info['anomalies24h'] = (int) DB::Prepare('SELECT COUNT(*) n FROM electrack_raw WHERE source_id=:id AND kind=:kind AND status<>0 AND `datetime` > :since',
					array('id' => $source->getId(), 'kind' => $kind, 'since' => self::rawDate(time() - 86400)), DB::FETCH_TYPE_ROW)['n'];
				$item['kinds'][$kind] = $info;
			}
			$item['history'] = electrackHistory::available($source);
			$result['sources'][] = $item;
		}
		$lastFlush = config::byKey('lastFlush', __CLASS__, null);
		$lastProcess = config::byKey('lastProcess', __CLASS__, null);
		$result['cron'] = array(
			'lastProcess' => is_array($lastProcess) ? $lastProcess : null,
			'lastFlush' => is_array($lastFlush) ? $lastFlush : null,
			'late' => !is_array($lastFlush) || (time() - strtotime($lastFlush['time'])) > 3 * self::BUCKET,
		);
		return $result;
	}

	/*     * *********************Méthodes d'instance************************* */

	public function preRemove() {
		if ($this->getConfiguration('level') == 'group') {
			// Le groupe n'est supprimé que si aucun autre équipement ne le suit (copie d'un équipement).
			$others = array_filter(eqLogic::byType('electrack'), function ($eqLogic) {
				return $eqLogic->getId() != $this->getId() && $eqLogic->getConfiguration('level') == 'group'
					&& $eqLogic->getConfiguration('level_key') == $this->getConfiguration('level_key');
			});
			if (count($others) == 0) {
				electrackLevel::removeGroup($this->getConfiguration('level_key'));
			}
		}
		$sources = electrackSource::byEqLogicId($this->getId());
		foreach ($sources as $source) {
			DB::Prepare('DELETE FROM electrack_source_group WHERE source_id=:id', array('id' => $source->getId()), DB::FETCH_TYPE_ROW);
			DB::Prepare('DELETE FROM electrack_raw WHERE source_id=:id', array('id' => $source->getId()), DB::FETCH_TYPE_ROW);
			electrackEnergy::removeSource($source->getId());
		}
		DB::Prepare('DELETE FROM electrack_source WHERE eqLogic_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
		electrackContract::removeByEqLogicId($this->getId());
		DB::Prepare('DELETE FROM electrack_weather WHERE eqLogic_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
		DB::Prepare('DELETE FROM electrack_offer WHERE eqLogic_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
	}

	public function postRemove() {
		self::updateListener();
	}

	public function postSave() {
		// L'activation ou la désactivation du compteur change les sources écoutées.
		self::updateListener();
		electrackLevel::ensureCommands($this);
		electrackLevel::syncGroupName($this);
	}

	/* Widget : puissance, énergie et coût du jour, mini graphique de la journée. */
	public function toHtml($_version = 'dashboard') {
		// Widget dédié sur le dashboard ; affichage standard du core ailleurs (mobile…).
		if (jeedom::versionAlias($_version) != 'dashboard') {
			return parent::toHtml($_version);
		}
		$replace = $this->preToHtml($_version);
		if (!is_array($replace)) {
			return $replace;
		}
		$version = jeedom::versionAlias($_version);
		$decimals = array('power' => 0, 'energy_day' => 2, 'cost_day' => 2, 'selfsufficiency_day' => 0);
		foreach ($decimals as $logicalId => $n) {
			$cmd = $this->getCmd('info', $logicalId);
			$replace['#' . $logicalId . '_id#'] = is_object($cmd) ? $cmd->getId() : '';
			$replace['#' . $logicalId . '_state#'] = is_object($cmd) ? number_format((float) $cmd->execCmd(), $n, ',', ' ') : '';
		}
		$replace['#cost_display#'] = ($replace['#cost_day_id#'] == '') ? 'hidden' : '';
		$replace['#selfsufficiency_display#'] = ($replace['#selfsufficiency_day_id#'] == '') ? 'hidden' : '';
		$replace['#sparkline#'] = ($_version == 'dashboard') ? electrackPanel::sparkline($this) : '';
		// getTemplate ne traduit pas les textes entre doubles accolades du modèle.
		$template = translate::exec(getTemplate('core', $version, 'eqLogic', __CLASS__), 'plugins/electrack/core/template/' . $version . '/eqLogic.html');
		return $this->postToHtml($_version, template_replace($replace, $template));
	}

	/* Équipement de suivi d'un niveau (pièce, groupe, type, catégorie) plutôt qu'un compteur. */
	public function isLevel() {
		return $this->getConfiguration('level') != '';
	}
}

class electrackCmd extends cmd {

	public function execute($_options = array()) {
	}
}
