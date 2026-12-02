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
 * Données du panel : graphiques par période et indicateurs de suivi.
 * Lecture uniquement dans les agrégats (pas de 30 min, jours, mois).
 */
class electrackPanel {

	const TOP = 5;
	const DJU_BASE = 18;
	// En dessous (mois d'été), le ratio kWh / degré-jour n'a pas de sens : quelques degrés-jours,
	// et une consommation qui ne vient pas du froid.
	const DJU_MIN = 30;

	/*     * ***********************Périodes*************************** */

	/* Bornes [début, fin[ (timestamps) et pas du graphique pour un type de période et une date. */
	public static function period($_type, $_date) {
		$t = strtotime($_date);
		if ($t === false) {
			$t = time();
		}
		switch ($_type) {
			case 'week':
				$start = strtotime('monday this week', $t);
				$end = strtotime('+7 days', $start);
				$step = 'day';
				break;
			case 'month':
				$start = strtotime(date('Y-m-01', $t));
				$end = strtotime('+1 month', $start);
				$step = 'day';
				break;
			case 'year':
				$start = strtotime(date('Y-01-01', $t));
				$end = strtotime('+1 year', $start);
				$step = 'month';
				break;
			default:
				$_type = 'day';
				$start = strtotime(date('Y-m-d', $t));
				$end = strtotime('+1 day', $start);
				$step = 'slot';
		}
		return array('type' => $_type, 'start' => $start, 'end' => $end, 'step' => $step);
	}

	private static function shift($_period, $_direction, $_years = 0) {
		$unit = array('day' => 'day', 'week' => 'week', 'month' => 'month', 'year' => 'year')[$_period['type']];
		$date = date('Y-m-d', strtotime(($_direction >= 0 ? '+' : '-') . abs($_direction) . ' ' . $unit, $_period['start']));
		if ($_years != 0) {
			$shifted = strtotime($_years . ' year', strtotime($date));
			// 29 février : le 28 de l'année visée, pas le 1er mars.
			if (date('m-d', $shifted) != substr($date, 5)) {
				$shifted = strtotime(date('Y-m-01', $shifted) . ' -1 day');
			}
			$date = date('Y-m-d', $shifted);
		}
		return self::period($_period['type'], $date);
	}

	/*     * ***********************Lecture des agrégats*************************** */

	/* Énergie et coût par source, par flux et par pas du graphique. */
	private static function buckets($_eqLogic_id, $_period) {
		$params = array('id' => $_eqLogic_id, 'from' => '', 'to' => '');
		switch ($_period['step']) {
			case 'slot':
				$sql = 'SELECT e.source_id, e.flow, e.slot b, e.energy, e.cost FROM electrack_energy e JOIN electrack_source s ON s.id=e.source_id
					WHERE s.eqLogic_id=:id AND e.slot >= :from AND e.slot < :to';
				$params['from'] = date('Y-m-d H:i:s', $_period['start']);
				$params['to'] = date('Y-m-d H:i:s', $_period['end']);
				break;
			case 'day':
				$sql = 'SELECT d.source_id, d.flow, d.day b, d.energy, d.cost FROM electrack_day d JOIN electrack_source s ON s.id=d.source_id
					WHERE s.eqLogic_id=:id AND d.day >= :from AND d.day < :to';
				$params['from'] = date('Y-m-d', $_period['start']);
				$params['to'] = date('Y-m-d', $_period['end']);
				break;
			default:
				$sql = 'SELECT m.source_id, m.flow, m.month b, m.energy, m.cost FROM electrack_month m JOIN electrack_source s ON s.id=m.source_id
					WHERE s.eqLogic_id=:id AND m.month >= :from AND m.month < :to';
				$params['from'] = date('Y-m-d', $_period['start']);
				$params['to'] = date('Y-m-d', $_period['end']);
		}
		$result = array();
		foreach (DB::Prepare($sql, $params, DB::FETCH_TYPE_ALL) as $row) {
			$key = strtotime($row['b']) * 1000; // millisecondes pour Highcharts
			$result[$key][$row['source_id']][$row['flow']] = array((float) $row['energy'], ($row['cost'] === null) ? null : (float) $row['cost']);
		}
		ksort($result);
		return $result;
	}

	/* Liste des pas de la période (millisecondes). */
	private static function steps($_period) {
		$steps = array();
		$t = $_period['start'];
		while ($t < $_period['end']) {
			$steps[] = $t * 1000;
			$t = ($_period['step'] == 'slot') ? $t + electrackEnergy::SLOT : strtotime('+1 ' . $_period['step'], $t);
		}
		return $steps;
	}

	/* Consommation d'un compteur (Wh) dans un pas : formule du bilan, sinon somme des appareils racines. */
	private static function bucketConsumption($_sources, $_bucket) {
		$site = false;
		$sum = 0;
		$roots = 0;
		foreach ($_sources as $source) {
			$flows = $_bucket[$source->getId()] ?? array();
			if ($source->getRole() == 'consumption') {
				if ($source->getParent_id() === null) {
					$roots += $flows['consumption'][0] ?? 0;
				}
				continue;
			}
			$site = true;
			$sum += ($flows['grid_import'][0] ?? 0) + ($flows['production'][0] ?? 0) + ($flows['battery_discharge'][0] ?? 0)
				- ($flows['grid_export'][0] ?? 0) - ($flows['battery_charge'][0] ?? 0);
		}
		return $site ? $sum : $roots;
	}

	private static function sumFlow($_sources, $_bucket, $_flow, $_index = 0) {
		$sum = null;
		foreach ($_sources as $source) {
			$value = $_bucket[$source->getId()][$_flow][$_index] ?? null;
			if ($value !== null) {
				$sum = ($sum ?? 0) + $value;
			}
		}
		return $sum;
	}

	/*     * ***********************Données du panel*************************** */

	public static function data($_eqLogic, $_type, $_date) {
		$period = self::period($_type, $_date);
		$sources = electrackSource::byEqLogicId($_eqLogic->getId());
		$buckets = self::buckets($_eqLogic->getId(), $period);
		$steps = self::steps($period);
		$features = electrackLevel::meterFeatures($_eqLogic);
		$hasSite = count(array_filter($sources, function ($s) {
			return $s->getRole() != 'consumption';
		})) > 0;

		// Appareils racines classés par énergie sur la période
		$totals = array();
		foreach ($buckets as $bucket) {
			foreach ($sources as $source) {
				if ($source->getRole() == 'consumption' && $source->getParent_id() === null) {
					$totals[$source->getId()] = ($totals[$source->getId()] ?? 0) + ($bucket[$source->getId()]['consumption'][0] ?? 0);
				}
			}
		}
		arsort($totals);
		$top = array_slice(array_keys($totals), 0, self::TOP, true);
		$others = array_slice(array_keys($totals), self::TOP);

		$series = array();
		$names = array();
		foreach ($sources as $source) {
			$names[$source->getId()] = $source->getName() ?: (is_object($source->getSourceEqLogic()) ? $source->getSourceEqLogic()->getName() : '#' . $source->getId());
		}
		foreach ($top as $id) {
			$series['s' . $id] = array('name' => $names[$id], 'data' => array());
		}
		if (count($others) > 0) {
			$series['others'] = array('name' => __('Autres appareils', __FILE__), 'data' => array());
		}
		if ($hasSite) {
			$series['unmeasured'] = array('name' => __('Non mesuré', __FILE__), 'data' => array());
		}
		$production = array();
		$cost = array();
		$consumptionLine = array();
		$hasCost = electrackContract::byEqLogicId($_eqLogic->getId()) !== null;
		$prodBalance = array('production' => 0, 'export' => 0);
		$total = 0;
		foreach ($steps as $step) {
			$bucket = $buckets[$step] ?? array();
			$conso = self::bucketConsumption($sources, $bucket);
			$total += $conso;
			$measured = 0;
			foreach ($top as $id) {
				$value = $bucket[$id]['consumption'][0] ?? 0;
				$measured += $value;
				$series['s' . $id]['data'][] = array($step, round($value / 1000, 3));
			}
			if (count($others) > 0) {
				$value = 0;
				foreach ($others as $id) {
					$value += $bucket[$id]['consumption'][0] ?? 0;
				}
				$measured += $value;
				$series['others']['data'][] = array($step, round($value / 1000, 3));
			}
			if ($hasSite) {
				$series['unmeasured']['data'][] = array($step, round(($conso - $measured) / 1000, 3));
			}
			$consumptionLine[] = array($step, round($conso / 1000, 3));
			if ($features['production']) {
				$prod = self::sumFlow($sources, $bucket, 'production') ?? 0;
				$export = self::sumFlow($sources, $bucket, 'grid_export') ?? 0;
				$prodBalance['production'] += $prod;
				$prodBalance['export'] += $export;
				$production[] = array($step, round($prod / 1000, 3));
			}
			if ($hasCost) {
				$value = (self::sumFlow($sources, $bucket, 'grid_import', 1) ?? 0) + (self::sumFlow($sources, $bucket, 'grid_export', 1) ?? 0);
				if (!$hasSite) {
					$value = self::sumFlow($sources, $bucket, 'consumption', 1) ?? 0;
				}
				$cost[] = array($step, round($value, 2));
			}
		}

		$from = date('Y-m-d', $period['start']);
		$to = date('Y-m-d', $period['end']);
		$tree = electrackEnergy::tree($_eqLogic, $from, $to);
		return array(
			'period' => array('type' => $period['type'], 'step' => $period['step'], 'start' => $period['start'] * 1000, 'end' => $period['end'] * 1000,
				'prev' => date('Y-m-d', self::shift($period, -1)['start']), 'next' => date('Y-m-d', self::shift($period, 1)['start']),
				'isCurrent' => time() >= $period['start'] && time() < $period['end']),
			'series' => array_values($series),
			'consumption' => $consumptionLine,
			'production' => $features['production'] ? $production : null,
			'cost' => $hasCost ? $cost : null,
			'total' => $total,
			'tree' => $tree,
			'indicators' => self::indicators($_eqLogic, $period, $sources, $total, $tree),
		);
	}

	/*     * ***********************Indicateurs*************************** */

	private static function periodConsumption($_eqLogic, $_period) {
		$tree = electrackEnergy::tree($_eqLogic, date('Y-m-d', $_period['start']), date('Y-m-d', $_period['end']));
		return ($tree['consumption'] !== null) ? $tree['consumption'] : $tree['measured'];
	}

	public static function indicators($_eqLogic, $_period, $_sources, $_total, $_tree) {
		$result = array();
		$ids = array_map(function ($s) {
			return $s->getId();
		}, $_sources);
		if (count($ids) == 0) {
			return $result;
		}
		$in = implode(',', array_map('intval', $ids));

		// Comparaison : période précédente (à durée égale) et même période l'an dernier.
		// Pour la période en cours, on compare à date (même nombre de jours écoulés).
		// Les totaux sont par jour : on compare en jours entiers (comptés en jours, pas en secondes,
		// à cause des changements d'heure). La journée en cours, partielle, n'est pas comparée.
		$current = $_period['isCurrent'] ?? (time() >= $_period['start'] && time() < $_period['end']);
		$days = 0;
		for ($t = $_period['start']; $t < strtotime('tomorrow') && $days < 400; $t = strtotime('+1 day', $t)) {
			$days++;
		}
		$cut = function ($p) use ($current, $days) {
			if ($current) {
				$p['end'] = min($p['end'], strtotime('+' . $days . ' days', $p['start']));
			}
			return $p;
		};
		$comparable = !($current && $_period['type'] == 'day');
		$prev = $comparable ? self::periodConsumption($_eqLogic, $cut(self::shift($_period, -1))) : null;
		$lastYear = $comparable ? self::periodConsumption($_eqLogic, $cut(self::shift($_period, 0, -1))) : null;
		$result['comparison'] = array(
			'current' => $_total,
			'previous' => $prev,
			'lastYear' => $lastYear,
			'vsPrevious' => ($prev > 0) ? round(($_total - $prev) / $prev * 100) : null,
			'vsLastYear' => ($lastYear > 0) ? round(($_total - $lastYear) / $lastYear * 100) : null,
		);

		// Consommation de fond : moyenne des minimums quotidiens de puissance sur 30 minutes.
		$slotRows = DB::Prepare('SELECT e.slot, e.flow, SUM(e.energy) energy, MIN(e.coverage) coverage FROM electrack_energy e
			WHERE e.source_id IN (' . $in . ') AND e.slot >= :from AND e.slot < :to GROUP BY e.slot, e.flow',
			array('from' => date('Y-m-d H:i:s', $_period['start']), 'to' => date('Y-m-d H:i:s', $_period['end'])), DB::FETCH_TYPE_ALL);
		$hasSite = $_tree['consumption'] !== null;
		// Sans compteur général, seuls les appareils branchés directement comptent : un appareil
		// branché sur un autre est déjà dans sa consommation.
		$children = array();
		foreach ($_sources as $source) {
			if ($source->getParent_id() !== null) {
				$children[] = (int) $source->getId();
			}
		}
		if (!$hasSite && count($children) > 0) {
			$slotRows = DB::Prepare('SELECT e.slot, e.flow, SUM(e.energy) energy, MIN(e.coverage) coverage FROM electrack_energy e
				WHERE e.source_id IN (' . $in . ') AND e.source_id NOT IN (' . implode(',', $children) . ') AND e.slot >= :from AND e.slot < :to GROUP BY e.slot, e.flow',
				array('from' => date('Y-m-d H:i:s', $_period['start']), 'to' => date('Y-m-d H:i:s', $_period['end'])), DB::FETCH_TYPE_ALL);
		}
		$slots = array();
		foreach ($slotRows as $row) {
			$slots[$row['slot']][$row['flow']] = array((float) $row['energy'], (int) $row['coverage']);
		}
		$minByDay = array();
		foreach ($slots as $slot => $flows) {
			// Pas complet : les flux qui servent au calcul (réseau, production, batterie pour un compteur
			// général ; appareils sinon) doivent être mesurés sur au moins 90 % de la demi-heure.
			$complete = true;
			foreach ($flows as $flow => $f) {
				if ($hasSite == ($flow == 'consumption')) {
					continue;
				}
				$complete = $complete && $f[1] >= electrackEnergy::SLOT * 0.9;
			}
			// Avec compteur général, une demi-heure sans aucune mesure du réseau n'est pas exploitable.
			if (!$complete || ($hasSite && !isset($flows['grid_import']) && !isset($flows['grid_export']))) {
				continue;
			}
			if ($hasSite) {
				$wh = ($flows['grid_import'][0] ?? 0) + ($flows['production'][0] ?? 0) + ($flows['battery_discharge'][0] ?? 0)
					- ($flows['grid_export'][0] ?? 0) - ($flows['battery_charge'][0] ?? 0);
			} else {
				$wh = $flows['consumption'][0] ?? 0;
			}
			$day = substr($slot, 0, 10);
			$power = $wh * 3600 / electrackEnergy::SLOT;
			if (!isset($minByDay[$day]) || $power < $minByDay[$day]) {
				$minByDay[$day] = $power;
			}
		}
		if (count($minByDay) > 0) {
			$base = array_sum($minByDay) / count($minByDay);
			$result['baseload'] = array('power' => round($base), 'days' => count($minByDay), 'yearlyKwh' => round($base * 8760 / 1000));
		}

		// Pic de puissance de soutirage
		$peak = DB::Prepare('SELECT p.peak, p.`at` FROM electrack_peak p WHERE p.source_id IN (' . $in . ') AND p.flow="grid_import"
			AND p.day >= :from AND p.day < :to ORDER BY p.peak DESC LIMIT 1',
			array('from' => date('Y-m-d', $_period['start']), 'to' => date('Y-m-d', $_period['end'])), DB::FETCH_TYPE_ROW);
		if (is_array($peak)) {
			$contract = electrackContract::byEqLogicId($_eqLogic->getId());
			$kva = (is_array($contract) && $contract['kva'] !== null) ? (float) $contract['kva'] : null;
			$result['peak'] = array('power' => (float) $peak['peak'], 'at' => $peak['at'], 'kva' => $kva,
				'ratio' => ($kva > 0) ? round($peak['peak'] / ($kva * 1000) * 100) : null);
		}

		// Projection du coût (mois et année en cours) : seulement quand la période affichée est en cours.
		if (electrackContract::byEqLogicId($_eqLogic->getId()) !== null && $_period['start'] <= time() && time() < $_period['end']) {
			$recent = electrackEnergy::tree($_eqLogic, date('Y-m-d', strtotime('-14 days')), date('Y-m-d'));
			$recentCost = self::treeCost($recent);
			if ($recentCost !== null) {
				$daily = $recentCost / 14;
				$month = self::treeCost(electrackEnergy::tree($_eqLogic, date('Y-m-01'), date('Y-m-d', strtotime('tomorrow'))));
				$year = self::treeCost(electrackEnergy::tree($_eqLogic, date('Y-01-01'), date('Y-m-d', strtotime('tomorrow'))));
				// Fin de la journée en cours comprise (fraction restante, juste aux changements d'heure)
				$todayLeft = (strtotime('tomorrow') - time()) / (strtotime('tomorrow') - strtotime('today'));
				$daysLeftMonth = (int) date('t') - (int) date('j') + $todayLeft;
				$daysLeftYear = (int) date('z', strtotime(date('Y-12-31'))) - (int) date('z') + $todayLeft;
				$history = (int) DB::Prepare('SELECT DATEDIFF(CURDATE(), MIN(day)) n FROM electrack_day WHERE source_id IN (' . $in . ')', array(), DB::FETCH_TYPE_ROW)['n'];
				$result['projection'] = array(
					'month' => round($month + $daily * $daysLeftMonth, 2),
					'year' => round($year + $daily * $daysLeftYear, 2),
					'dailyAverage' => round($daily, 2),
					'reliable' => $history >= 14,
				);
			}
		}

		// Top des appareils (toutes profondeurs)
		$top = array();
		$walk = function ($nodes) use (&$walk, &$top) {
			foreach ($nodes as $node) {
				$top[] = array('name' => $node['name'], 'energy' => $node['energy'], 'cost' => $node['cost'] ?? null);
				$walk($node['children']);
			}
		};
		$walk($_tree['children']);
		usort($top, function ($a, $b) {
			return $b['energy'] <=> $a['energy'];
		});
		if (count($top) > 0) {
			$result['top'] = array_slice($top, 0, 10);
		}

		// Anomalies : 7 derniers jours comparés aux 28 jours précédents
		$anomalies = array();
		$today = date('Y-m-d');
		foreach ($_sources as $source) {
			if ($source->getRole() != 'consumption') {
				continue;
			}
			$row = DB::Prepare('SELECT
				SUM(IF(day >= :recent, energy, 0)) recent, SUM(IF(day < :recent, energy, 0)) before_, MIN(day) first
				FROM electrack_day WHERE source_id=:id AND flow="consumption" AND day >= :from AND day < :today',
				array('id' => $source->getId(), 'recent' => date('Y-m-d', strtotime('-7 days')), 'from' => date('Y-m-d', strtotime('-35 days')), 'today' => $today),
				DB::FETCH_TYPE_ROW);
			if (!is_array($row) || $row['first'] === null || $row['first'] > date('Y-m-d', strtotime('-21 days'))) {
				continue; // moins de 14 jours d'historique avant la semaine observée
			}
			$recent = (float) $row['recent'] / 7;
			$days = max(1, (strtotime(date('Y-m-d', strtotime('-7 days'))) - max(strtotime($row['first']), strtotime('-35 days midnight'))) / 86400);
			$before = (float) $row['before_'] / $days;
			if ($before > 0 && $recent > 1.5 * $before && $recent - $before > 300) {
				$anomalies[] = array('name' => $source->getDisplayName(), 'recent' => round($recent), 'usual' => round($before), 'ratio' => round($recent / $before, 1));
			}
		}
		$result['anomalies'] = $anomalies;

		// Chauffage corrigé de la météo
		$heating = self::heatingByDju($_eqLogic, $_sources);
		if ($heating !== null) {
			$result['heating'] = $heating;
		}
		return $result;
	}

	private static function treeCost($_tree) {
		if ($_tree['cost'] === null) {
			return null;
		}
		if ($_tree['cost']['total'] !== null) {
			return $_tree['cost']['total'];
		}
		return array_sum(array_map(function ($n) {
			return (float) $n['cost'];
		}, $_tree['children'])) + $_tree['cost']['subscription'];
	}

	/*     * ***********************Météo*************************** */

	/* Relevé horaire de la température extérieure choisie sur chaque compteur (cronHourly). */
	public static function readTemperatures() {
		foreach (eqLogic::byType('electrack', true) as $eqLogic) {
			$cmd_id = str_replace('#', '', (string) $eqLogic->getConfiguration('temperature_cmd'));
			if ($cmd_id === '' || $eqLogic->isLevel()) {
				continue;
			}
			$cmd = cmd::byId($cmd_id);
			if (!is_object($cmd)) {
				continue;
			}
			$value = $cmd->execCmd();
			if (!is_numeric($value) || $value < -60 || $value > 60) {
				continue;
			}
			DB::Prepare('INSERT INTO electrack_weather (eqLogic_id, day, `sum`, `count`) VALUES (:id, :day, :v, 1)
				ON DUPLICATE KEY UPDATE `sum` = `sum` + VALUES(`sum`), `count` = `count` + 1',
				array('id' => $eqLogic->getId(), 'day' => date('Y-m-d'), 'v' => (float) $value), DB::FETCH_TYPE_ROW);
		}
	}

	/*
	 * kWh de chauffage par degré-jour, par mois, sur 24 mois. Null sans température ou sans source
	 * de type Chauffage (ou de ses sous-types).
	 */
	public static function heatingByDju($_eqLogic, $_sources) {
		if (str_replace('#', '', (string) $_eqLogic->getConfiguration('temperature_cmd')) === '') {
			return null;
		}
		$heatingRoot = DB::Prepare('SELECT id FROM electrack_type WHERE builtin="heating"', array(), DB::FETCH_TYPE_ROW);
		if (!is_array($heatingRoot)) {
			return null;
		}
		// Le type Chauffage et tous ses sous-types (fournis ou créés), sauf le chauffe-eau : il chauffe
		// toute l'année, sa consommation ne dépend pas du froid.
		$types = array((int) $heatingRoot['id']);
		$all = DB::Prepare('SELECT id, parent_id, builtin FROM electrack_type', array(), DB::FETCH_TYPE_ALL);
		for ($pass = 0; $pass < 5; $pass++) {
			foreach ($all as $row) {
				if ($row['builtin'] == 'waterheater') {
					continue;
				}
				if ($row['parent_id'] !== null && in_array((int) $row['parent_id'], $types) && !in_array((int) $row['id'], $types)) {
					$types[] = (int) $row['id'];
				}
			}
		}
		$heaters = array_filter($_sources, function ($s) use ($types) {
			return $s->getRole() == 'consumption' && $s->getType_id() !== null && in_array((int) $s->getType_id(), $types);
		});
		// Un radiateur branché sur un circuit chauffage déjà retenu est déjà compté dans ce circuit.
		$heaterIds = array_map(function ($s) {
			return (int) $s->getId();
		}, $heaters);
		$byId = array();
		foreach ($_sources as $source) {
			$byId[(int) $source->getId()] = $source;
		}
		$heaters = array_filter($heaters, function ($s) use ($heaterIds, $byId) {
			$parent = $s->getParent_id();
			for ($i = 0; $parent !== null && $i < 50; $i++) {
				if (in_array((int) $parent, $heaterIds)) {
					return false;
				}
				$parent = isset($byId[(int) $parent]) ? $byId[(int) $parent]->getParent_id() : null;
			}
			return true;
		});
		if (count($heaters) == 0) {
			return null;
		}
		$in = implode(',', array_map(function ($s) {
			return (int) $s->getId();
		}, $heaters));
		$from = date('Y-m-01', strtotime('-23 months'));
		$energy = array();
		foreach (DB::Prepare('SELECT DATE_FORMAT(day, "%Y-%m") m, SUM(energy) e FROM electrack_day WHERE source_id IN (' . $in . ') AND flow="consumption" AND day >= :from GROUP BY m',
			array('from' => $from), DB::FETCH_TYPE_ALL) as $row) {
			$energy[$row['m']] = (float) $row['e'];
		}
		$dju = array();
		foreach (DB::Prepare('SELECT day, `sum` / `count` t FROM electrack_weather WHERE eqLogic_id=:id AND day >= :from AND `count` >= 12',
			array('id' => $_eqLogic->getId(), 'from' => $from), DB::FETCH_TYPE_ALL) as $row) {
			$month = substr($row['day'], 0, 7);
			$dju[$month] = ($dju[$month] ?? 0) + max(0, self::DJU_BASE - (float) $row['t']);
		}
		$months = array();
		for ($i = 23; $i >= 0; $i--) {
			$month = date('Y-m', strtotime(date('Y-m-01') . ' -' . $i . ' months'));
			$months[] = array(
				'month' => $month,
				'energy' => isset($energy[$month]) ? round($energy[$month] / 1000, 1) : null,
				'dju' => isset($dju[$month]) ? round($dju[$month]) : null,
				'kwhPerDju' => (isset($energy[$month]) && ($dju[$month] ?? 0) >= self::DJU_MIN) ? round($energy[$month] / 1000 / $dju[$month], 2) : null,
			);
		}
		return array('base' => self::DJU_BASE, 'months' => $months);
	}

	/*     * ***********************Widget*************************** */

	/* Mini graphique SVG de la consommation du jour par demi-heure (W moyens), généré côté serveur. */
	public static function sparkline($_eqLogic, $_width = 200, $_height = 40) {
		$values = array_fill(0, 48, 0);
		$start = strtotime('today');
		if ($_eqLogic->isLevel()) {
			return '';
		}
		$sources = electrackSource::byEqLogicId($_eqLogic->getId());
		$period = array('type' => 'day', 'start' => $start, 'end' => $start + 86400, 'step' => 'slot');
		$buckets = self::buckets($_eqLogic->getId(), $period);
		$max = 0;
		$last = -1;
		foreach ($buckets as $ms => $bucket) {
			$i = (int) (($ms / 1000 - $start) / electrackEnergy::SLOT);
			if ($i < 0 || $i > 47) {
				continue;
			}
			$values[$i] = max(0, self::bucketConsumption($sources, $bucket) * 2); // Wh par 30 min -> W moyens
			$max = max($max, $values[$i]);
			$last = max($last, $i);
		}
		if ($last < 0 || $max <= 0) {
			return '';
		}
		$barWidth = $_width / 48;
		$svg = '<svg width="' . $_width . '" height="' . $_height . '" viewBox="0 0 ' . $_width . ' ' . $_height . '" style="display:block;margin:auto;">';
		for ($i = 0; $i <= $last; $i++) {
			$h = round($values[$i] / $max * ($_height - 2), 1);
			$svg .= '<rect x="' . round($i * $barWidth, 2) . '" y="' . round($_height - $h, 1) . '" width="' . round($barWidth - 1, 2) . '" height="' . $h . '" fill="currentColor" opacity="0.6"><title>'
				. date('H:i', $start + $i * electrackEnergy::SLOT) . ' : ' . round($values[$i]) . ' W</title></rect>';
		}
		return $svg . '</svg>';
	}
}
