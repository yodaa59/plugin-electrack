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

/**
 * Import de l'historique Jeedom d'une source, en tâche de fond, sur la période antérieure
 * au premier point déjà traité par le plugin.
 */
class electrackHistory {

	const BATCH_DAYS = 7;

	/* Grandeur utilisée pour l'énergie d'une source : index s'il existe, sinon puissance. */
	private static function kindOf($_source) {
		return ($_source->getEnergy_cmd_id() !== null) ? 'E' : 'P';
	}

	/*
	 * Limite haute de l'import : premier point traité de la source, toutes mesures confondues
	 * (une puissance déjà comptée avant l'ajout d'un index ne doit pas l'être une seconde fois).
	 * La valeur n'est connue que si ce premier point est de la mesure importée ; null sinon.
	 */
	private static function firstPoint($_source, $_kind) {
		$result = null;
		foreach (DB::Prepare('SELECT kind, first_ts, first_value FROM electrack_state WHERE source_id=:id AND first_ts IS NOT NULL',
			array('id' => $_source->getId()), DB::FETCH_TYPE_ALL) as $state) {
			if ($result === null || (int) $state['first_ts'] < $result[0] || ((int) $state['first_ts'] == $result[0] && $state['kind'] == $_kind)) {
				$result = array((int) $state['first_ts'], ($state['kind'] == $_kind) ? (float) $state['first_value'] : null);
			}
		}
		return $result;
	}

	/* Historique Jeedom disponible avant le premier point traité. */
	public static function available($_source) {
		$kind = self::kindOf($_source);
		$cmd = $_source->getCmd($kind);
		if (!is_object($cmd)) {
			return null;
		}
		$first = self::firstPoint($_source, $kind);
		if ($first === null) {
			return array('kind' => $kind, 'historized' => $cmd->getIsHistorized() == 1, 'from' => null, 'to' => null, 'count' => 0, 'waiting' => true);
		}
		$limit = date('Y-m-d H:i:s', $first[0]);
		$range = DB::Prepare('SELECT MIN(d) mi, MAX(d) ma, SUM(n) n FROM (
			SELECT MIN(`datetime`) d, COUNT(*) n FROM history WHERE cmd_id=:id AND `datetime` < :limit
			UNION ALL SELECT MAX(`datetime`) d, 0 n FROM history WHERE cmd_id=:id2 AND `datetime` < :limit2
			UNION ALL SELECT MIN(`datetime`) d, COUNT(*) n FROM historyArch WHERE cmd_id=:id3 AND `datetime` < :limit3
			UNION ALL SELECT MAX(`datetime`) d, 0 n FROM historyArch WHERE cmd_id=:id4 AND `datetime` < :limit4) t',
			array('id' => $cmd->getId(), 'id2' => $cmd->getId(), 'id3' => $cmd->getId(), 'id4' => $cmd->getId(),
				'limit' => $limit, 'limit2' => $limit, 'limit3' => $limit, 'limit4' => $limit), DB::FETCH_TYPE_ROW);
		$jobs = config::byKey('imports', 'electrack', array());
		return array(
			'kind' => $kind,
			'historized' => $cmd->getIsHistorized() == 1,
			'from' => $range['mi'],
			'to' => $range['ma'],
			'count' => (int) $range['n'],
			'running' => is_array($jobs) && isset($jobs[$_source->getId()]),
			'progress' => (is_array($jobs) && isset($jobs[$_source->getId()])) ? date('Y-m-d', $jobs[$_source->getId()]['cursor']) : null,
		);
	}

	public static function start($_source) {
		$info = self::available($_source);
		if ($info === null || $info['count'] == 0) {
			throw new Exception(__('Aucun historique Jeedom à importer pour cet appareil', __FILE__));
		}
		$jobs = config::byKey('imports', 'electrack', array());
		if (!is_array($jobs)) {
			$jobs = array();
		}
		// Relancer un import en cours ajouterait une seconde fois les semaines déjà importées.
		if (isset($jobs[$_source->getId()])) {
			throw new Exception(__('L\'import de l\'historique de cet appareil est déjà en cours', __FILE__));
		}
		$first = self::firstPoint($_source, $info['kind']);
		$jobs[$_source->getId()] = array(
			'kind' => $info['kind'],
			'cursor' => strtotime($info['from']),
			'end' => $first[0],
			'endValue' => $first[1],
			'prevTs' => null,
			'prevValue' => null,
			'startTs' => null,
			'startValue' => null,
			'baseTs' => null,
			'baseValue' => null,
			'pending' => null,
		);
		config::save('imports', $jobs, 'electrack');
	}

	/*
	 * Import demandé à la création (assistant) : il démarre dès que la collecte a traité un
	 * premier point, qui sert de limite haute.
	 */
	public static function requestAuto($_source_ids) {
		$auto = config::byKey('autoImport', 'electrack', array());
		if (!is_array($auto)) {
			$auto = array();
		}
		foreach ($_source_ids as $id) {
			$auto[$id] = time();
		}
		config::save('autoImport', $auto, 'electrack');
	}

	private static function autoStart() {
		$auto = config::byKey('autoImport', 'electrack', array());
		if (!is_array($auto) || count($auto) == 0) {
			return;
		}
		foreach ($auto as $id => $since) {
			$source = electrackSource::byId($id);
			$info = is_object($source) ? self::available($source) : null;
			if ($info !== null && !empty($info['waiting']) && time() - $since < 86400) {
				continue; // pas encore de premier point : on attend (24 h au plus)
			}
			unset($auto[$id]);
			if ($info !== null && empty($info['waiting']) && $info['count'] > 0 && empty($info['running'])) {
				self::start($source);
				log::add('electrack', 'info', $source->getDisplayName() . ' : ' . __('import de l\'historique Jeedom lancé', __FILE__) . ' (' . $info['count'] . ' ' . __('valeurs', __FILE__) . ')');
			}
		}
		config::save('autoImport', $auto, 'electrack');
	}

	/* Un lot d'import (cron5) : BATCH_DAYS jours d'historique par source en cours d'import. */
	public static function step() {
		self::autoStart();
		$jobs = config::byKey('imports', 'electrack', array());
		if (!is_array($jobs) || count($jobs) == 0) {
			return 0;
		}
		$total = 0;
		$days = array();
		foreach ($jobs as $source_id => $job) {
			$source = electrackSource::byId($source_id);
			$cmd = is_object($source) ? $source->getCmd($job['kind']) : null;
			if (!is_object($cmd)) {
				unset($jobs[$source_id]);
				continue;
			}
			$to = min($job['end'], $job['cursor'] + self::BATCH_DAYS * 86400);
			$params = array('id' => $cmd->getId(), 'id2' => $cmd->getId(), 'from' => date('Y-m-d H:i:s', $job['cursor']), 'from2' => date('Y-m-d H:i:s', $job['cursor']),
				'to' => date('Y-m-d H:i:s', $to), 'to2' => date('Y-m-d H:i:s', $to));
			$raw = DB::Prepare('SELECT `datetime`, `value` FROM (
				SELECT `datetime`, `value` FROM history WHERE cmd_id=:id AND `datetime` >= :from AND `datetime` < :to
				UNION ALL SELECT `datetime`, `value` FROM historyArch WHERE cmd_id=:id2 AND `datetime` >= :from2 AND `datetime` < :to2) t
				ORDER BY `datetime`', $params, DB::FETCH_TYPE_ALL);
			$final = ($to >= $job['end']);
			$rows = self::filter($source, $job, $cmd, $raw, $final, $jobs[$source_id]);
			if ($job['startTs'] === null && count($rows) > 0) {
				$job['startTs'] = electrack::rawTs($rows[0]['datetime']);
				$job['startValue'] = $rows[0]['value'];
				$jobs[$source_id]['startTs'] = $job['startTs'];
				$jobs[$source_id]['startValue'] = $job['startValue'];
			}
			$prevTs = $job['prevTs'];
			$prevValue = $job['prevValue'];
			list($acc, $peaks) = electrackEnergy::integrate($source, $job['kind'], $rows, $prevTs, $prevValue);
			DB::beginTransaction();
			try {
				electrackEnergy::writeSlots($source, $acc, $peaks, $days, $job['kind']);
				if ($final && $job['startTs'] !== null) {
					// Le premier point traité recule : un nouvel import ne reprendra pas cette période.
					DB::Prepare('UPDATE electrack_state SET first_ts=:ts, first_value=:v WHERE source_id=:id AND kind=:kind',
						array('ts' => $job['startTs'], 'v' => $job['startValue'], 'id' => $source_id, 'kind' => $job['kind']), DB::FETCH_TYPE_ROW);
				}
				DB::commit();
			} catch (Throwable $e) {
				DB::rollBack();
				throw $e;
			}
			$total += count($rows);
			if ($final) {
				unset($jobs[$source_id]);
				log::add('electrack', 'info', $source->getDisplayName() . ' : ' . __('import de l\'historique terminé', __FILE__));
			} else {
				$jobs[$source_id]['cursor'] = $to;
				$jobs[$source_id]['prevTs'] = $prevTs;
				$jobs[$source_id]['prevValue'] = $prevValue;
			}
			// Progression enregistrée source par source : un arrêt en cours de passage ne fait
			// pas réimporter (et compter deux fois) un lot déjà écrit.
			config::save('imports', $jobs, 'electrack');
		}
		config::save('imports', $jobs, 'electrack');
		foreach (array_keys($days) as $day) {
			electrackEnergy::rebuildDay($day);
		}
		foreach (array_unique(array_map(function ($day) {
			return substr($day, 0, 7) . '-01';
		}, array_keys($days))) as $month) {
			electrackEnergy::rebuildMonth($month);
		}
		return $total;
	}

	/*
	 * Normalise les valeurs d'historique comme la collecte : unité, inversion du signe, valeurs
	 * impossibles écartées ; pour un index, valeur douteuse tranchée par la suivante (gardée en
	 * attente d'un lot à l'autre dans $_jobOut). Au dernier lot, la jonction avec le premier point de
	 * la collecte est toujours ajoutée.
	 */
	private static function filter($_source, $_job, $_cmd, $_raw, $_final, &$_jobOut) {
		$factor = electrackSource::unitFactor($_cmd->getUnite());
		$sign = ($_job['kind'] == 'P' && $_source->getInvert() == 1) ? -1 : 1;
		$maxPower = ($_source->getMax_power() !== null) ? (float) $_source->getMax_power() : (float) electrack::getParam('defaultMaxPower');
		$points = array();
		if (!empty($_job['pending'])) {
			$points[] = $_job['pending'];
		}
		foreach ($_raw as $row) {
			if (is_numeric($row['value'])) {
				$points[] = array(strtotime($row['datetime']), (float) $row['value'] * $factor * $sign);
			}
		}
		$rows = array();
		if ($_job['kind'] == 'P') {
			foreach ($points as $point) {
				if (abs($point[1]) <= $maxPower) {
					$rows[] = array('datetime' => electrack::rawDate($point[0]), 'value' => $point[1], 'status' => 0);
				}
			}
		} else {
			$baseTs = $_job['baseTs'] ?? null;
			$baseValue = $_job['baseValue'] ?? null;
			$result = electrackSource::classifyIndex($points, $baseTs, $baseValue, $maxPower);
			foreach ($result['rows'] as $row) {
				if ($row[2] == electrackSource::STATUS_ABERRANT) {
					continue;
				}
				$rows[] = array('datetime' => electrack::rawDate($row[0]), 'value' => $row[1], 'status' => $row[2]);
				$baseTs = $row[0];
				$baseValue = $row[1];
			}
			$_jobOut['baseTs'] = $baseTs;
			$_jobOut['baseValue'] = $baseValue;
			$_jobOut['pending'] = $result['pending'];
		}
		if ($_final && $_job['endValue'] !== null) {
			// Jonction avec le premier point déjà traité par la collecte.
			$rows[] = array('datetime' => electrack::rawDate($_job['end']), 'value' => $_job['endValue'], 'status' => 0);
		}
		return $rows;
	}
}
