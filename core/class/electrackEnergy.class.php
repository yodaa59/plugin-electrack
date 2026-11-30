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
 * Calcul de l'énergie par pas de 30 minutes à partir des mesures brutes,
 * agrégats jour et mois, arbre des compteurs et non mesuré.
 */
class electrackEnergy {

	const SLOT = 1800;

	/* Flux élémentaires d'un rôle : [flux si valeur >= 0, flux si valeur < 0 (null = compte 0)] */
	const FLOWS = array(
		'consumption' => array('consumption', null),
		'grid_import' => array('grid_import', null),
		'grid_export' => array('grid_export', null),
		'grid' => array('grid_import', 'grid_export'),
		'production' => array('production', null),
		'battery_charge' => array('battery_charge', null),
		'battery_discharge' => array('battery_discharge', null),
		'battery' => array('battery_discharge', 'battery_charge'),
	);

	/*     * ***********************Calcul*************************** */

	/*
	 * Traite les mesures brutes enregistrées depuis le dernier passage, source par source.
	 * Seules les mesures antérieures à la dernière tranche enregistrée sont traitées,
	 * pour ne jamais recevoir une mesure plus ancienne qu'une mesure déjà traitée.
	 */
	public static function process() {
		$start = microtime(true);
		$limit = ((int) config::byKey('lastBucket', 'electrack', 0) + 1) * electrack::BUCKET;
		if ($limit <= electrack::BUCKET) {
			return;
		}
		$days = array();
		$stats = array('sources' => 0, 'points' => 0);
		foreach (electrackSource::all() as $source) {
			$kind = ($source->getEnergy_cmd_id() !== null) ? 'E' : 'P';
			$n = self::processSource($source, $kind, $limit, $days);
			if ($n > 0) {
				$stats['sources']++;
				$stats['points'] += $n;
			}
		}
		foreach (array_keys($days) as $day) {
			self::rebuildDay($day);
		}
		foreach (array_unique(array_map(function ($day) {
			return substr($day, 0, 7) . '-01';
		}, array_keys($days))) as $month) {
			self::rebuildMonth($month);
		}
		$stats['days'] = count($days);
		$stats['duration'] = round(microtime(true) - $start, 3);
		$stats['time'] = date('Y-m-d H:i:s');
		config::save('lastProcess', $stats, 'electrack');
		log::add('electrack', 'debug', 'Calcul : ' . json_encode($stats));
	}

	public static function getState($_source_id, $_kind) {
		return DB::Prepare('SELECT last_ts, last_value FROM electrack_state WHERE source_id=:id AND kind=:kind',
			array('id' => $_source_id, 'kind' => $_kind), DB::FETCH_TYPE_ROW);
	}

	/* Retourne le nombre de mesures traitées ; complète $_days avec les jours modifiés. */
	public static function processSource($_source, $_kind, $_limit, &$_days) {
		$state = self::getState($_source->getId(), $_kind);
		$prevTs = is_array($state) ? (int) $state['last_ts'] : null;
		$prevValue = is_array($state) ? (float) $state['last_value'] : null;
		$rows = DB::Prepare('SELECT `datetime`, `value`, status FROM electrack_raw
			WHERE source_id=:id AND kind=:kind AND status<>:aberrant
			AND `datetime` > :from AND `datetime` < :limit
			ORDER BY `datetime`', array(
			'id' => $_source->getId(),
			'kind' => $_kind,
			'aberrant' => electrackSource::STATUS_ABERRANT,
			'from' => electrack::rawDate(($prevTs === null) ? 0 : $prevTs),
			'limit' => electrack::rawDate($_limit),
		), DB::FETCH_TYPE_ALL);
		if (!is_array($rows) || count($rows) == 0) {
			return 0;
		}
		$first = ($prevTs === null) ? array(electrack::rawTs($rows[0]['datetime']), (float) $rows[0]['value']) : null;
		list($acc, $peaks) = self::integrate($_source, $_kind, $rows, $prevTs, $prevValue);
		DB::beginTransaction();
		try {
			self::writeSlots($_source, $acc, $peaks, $_days, $_kind);
			DB::Prepare('INSERT INTO electrack_state (source_id, kind, last_ts, last_value, first_ts, first_value) VALUES (:id, :kind, :ts, :value, :fts, :fvalue)
				ON DUPLICATE KEY UPDATE last_ts=VALUES(last_ts), last_value=VALUES(last_value), first_ts=IFNULL(first_ts, VALUES(first_ts)), first_value=IFNULL(first_value, VALUES(first_value))', array(
				'id' => $_source->getId(),
				'kind' => $_kind,
				'ts' => $prevTs,
				'value' => $prevValue,
				'fts' => ($first === null) ? null : $first[0],
				'fvalue' => ($first === null) ? null : $first[1],
			), DB::FETCH_TYPE_ROW);
			DB::commit();
		} catch (Throwable $e) {
			DB::rollBack();
			throw $e;
		}
		// Couleur Tempo encore inconnue : valorisé en « bleu » ; l'enregistrement de la
		// couleur programme le recalcul du jour (electrackContract::setTempoColor).
		return count($rows);
	}

	/*
	 * Intègre une suite de points [datetime, value, status] à partir du point précédent
	 * ($_prevTs, $_prevValue, mis à jour). Retourne array(énergie par flux et par pas, pics).
	 */
	public static function integrate($_source, $_kind, $_rows, &$_prevTs, &$_prevValue) {
		$maxPower = ($_source->getMax_power() !== null) ? (float) $_source->getMax_power() : (float) electrack::getParam('defaultMaxPower');
		$maxGap = ($_source->getMax_gap() !== null) ? (int) $_source->getMax_gap() : (int) electrack::getParam('defaultMaxGap');
		$flows = self::FLOWS[$_source->getRole()] ?? array('consumption', null);
		$acc = array();
		$peaks = array(); // [flux][jour] => [puissance W, instant]
		foreach ($_rows as $row) {
			$ts = electrack::rawTs($row['datetime']);
			$value = (float) $row['value'];
			if ($_prevTs === null) {
				$_prevTs = $ts;
				$_prevValue = $value;
				continue;
			}
			$dt = $ts - $_prevTs;
			if ($dt <= 0) {
				continue;
			}
			if ($_kind == 'E') {
				// Un léger recul (≤ 0,5 Wh, arrondi de l'appareil) est toléré : énergie nulle, pas une remise à zéro.
				if (($row['status'] ?? 0) != electrackSource::STATUS_RESET && $value < $_prevValue && $value >= $_prevValue - 0.5) {
					$energy = 0;
				} elseif (($row['status'] ?? 0) == electrackSource::STATUS_RESET || $value < $_prevValue) {
					// Remise à zéro : la nouvelle valeur est l'énergie depuis la remise à zéro,
					// sauf si elle est impossible (changement de compteur : nouvelle base).
					$energy = ($value * 3600 / $dt <= $maxPower) ? $value : 0;
				} else {
					$energy = $value - $_prevValue;
				}
				self::spread($acc, $flows[0], $_prevTs, $ts, $energy, $dt);
			} else {
				$held = min($dt, $maxGap);
				$flow = ($_prevValue >= 0) ? $flows[0] : $flows[1];
				if ($flow !== null) {
					$day = date('Y-m-d', $_prevTs);
					if (!isset($peaks[$flow][$day]) || abs($_prevValue) > $peaks[$flow][$day][0]) {
						$peaks[$flow][$day] = array(abs($_prevValue), $_prevTs);
					}
				}
				$energy = ($flow === null) ? 0 : abs($_prevValue) * $held / 3600;
				self::spread($acc, ($flow === null) ? $flows[0] : $flow, $_prevTs, $_prevTs + $held, $energy, $held);
			}
			$_prevTs = $ts;
			$_prevValue = $value;
		}
		// Index seul : pics calculés à l'enregistrement (writeSlots), sur les demi-heures complètes.
		return array($acc, $peaks);
	}

	/* Ajoute énergies, coûts et pics aux tables ; complète $_days avec les jours modifiés. */
	public static function writeSlots($_source, $_acc, $_peaks, &$_days, $_kind = 'P') {
		foreach ($_peaks as $flow => $days) {
			foreach ($days as $day => $peak) {
				DB::Prepare('INSERT INTO electrack_peak (source_id, flow, day, peak, `at`) VALUES (:id, :flow, :day, :peak, :at)
					ON DUPLICATE KEY UPDATE `at` = IF(VALUES(peak) > peak, VALUES(`at`), `at`), peak = GREATEST(peak, VALUES(peak))', array(
					'id' => $_source->getId(), 'flow' => $flow, 'day' => $day, 'peak' => round($peak[0]), 'at' => date('Y-m-d H:i:s', $peak[1]),
				), DB::FETCH_TYPE_ROW);
			}
		}
		foreach ($_acc as $flow => $slots) {
			foreach ($slots as $slot => $data) {
				$cost = electrackContract::costOf($_source->getEqLogic_id(), $flow, $slot, $data[0]);
				DB::Prepare('INSERT INTO electrack_energy (source_id, flow, slot, energy, coverage, cost)
					VALUES (:id, :flow, :slot, :energy, :coverage, :cost)
					ON DUPLICATE KEY UPDATE energy = energy + VALUES(energy), coverage = LEAST(:max, coverage + VALUES(coverage)),
					cost = IF(VALUES(cost) IS NULL, cost, IFNULL(cost, 0) + VALUES(cost))', array(
					'cost' => $cost,
					'id' => $_source->getId(),
					'flow' => $flow,
					'slot' => date('Y-m-d H:i:s', $slot),
					'energy' => $data[0],
					'coverage' => min(self::SLOT, (int) round($data[1])),
					'max' => self::SLOT,
				), DB::FETCH_TYPE_ROW);
				$_days[date('Y-m-d', $slot)] = true;
			}
		}
		if ($_kind == 'E') {
			self::indexPeaks($_source, $_acc);
		}
	}

	/*
	 * Index seul : le pic est la plus forte moyenne sur 30 minutes. Un passage du cron ne couvre
	 * que quelques minutes d'une demi-heure : le calcul se fait sur les demi-heures enregistrées.
	 */
	private static function indexPeaks($_source, $_acc) {
		foreach ($_acc as $flow => $slots) {
			foreach (array_keys($slots) as $slot) {
				$row = DB::Prepare('SELECT energy, coverage FROM electrack_energy WHERE source_id=:id AND flow=:flow AND slot=:slot',
					array('id' => $_source->getId(), 'flow' => $flow, 'slot' => date('Y-m-d H:i:s', $slot)), DB::FETCH_TYPE_ROW);
				if (!is_array($row) || $row['coverage'] < self::SLOT / 2) {
					continue; // trop partielle pour être représentative
				}
				DB::Prepare('INSERT INTO electrack_peak (source_id, flow, day, peak, `at`) VALUES (:id, :flow, :day, :peak, :at)
					ON DUPLICATE KEY UPDATE `at` = IF(VALUES(peak) > peak, VALUES(`at`), `at`), peak = GREATEST(peak, VALUES(peak))', array(
					'id' => $_source->getId(), 'flow' => $flow, 'day' => date('Y-m-d', $slot),
					'peak' => round($row['energy'] * 3600 / $row['coverage']), 'at' => date('Y-m-d H:i:s', $slot),
				), DB::FETCH_TYPE_ROW);
			}
		}
	}

	/*
	 * Répartit une énergie et un temps couvert sur les pas de 30 minutes de [t0, t1],
	 * au prorata du temps passé dans chaque pas.
	 */
	public static function spread(&$_acc, $_flow, $_t0, $_t1, $_energy, $_covered) {
		$duration = $_t1 - $_t0;
		if ($duration <= 0) {
			return;
		}
		$t = $_t0;
		while ($t < $_t1) {
			$slot = $t - ($t % self::SLOT);
			$end = min($_t1, $slot + self::SLOT);
			$ratio = ($end - $t) / $duration;
			if (!isset($_acc[$_flow][$slot])) {
				$_acc[$_flow][$slot] = array(0, 0);
			}
			$_acc[$_flow][$slot][0] += $_energy * $ratio;
			$_acc[$_flow][$slot][1] += $_covered * $ratio;
			$t = $end;
		}
	}

	public static function rebuildDay($_day) {
		DB::Prepare('DELETE FROM electrack_day WHERE day=:day', array('day' => $_day), DB::FETCH_TYPE_ROW);
		DB::Prepare('INSERT INTO electrack_day (source_id, flow, day, energy, coverage, cost)
			SELECT source_id, flow, DATE(slot), SUM(energy), SUM(coverage), SUM(cost) FROM electrack_energy
			WHERE slot >= :day AND slot < :dayEnd GROUP BY source_id, flow, DATE(slot)',
			array('day' => $_day, 'dayEnd' => date('Y-m-d', strtotime($_day . ' +1 day'))), DB::FETCH_TYPE_ROW);
	}

	public static function rebuildMonth($_month) {
		DB::Prepare('DELETE FROM electrack_month WHERE month=:month', array('month' => $_month), DB::FETCH_TYPE_ROW);
		DB::Prepare('INSERT INTO electrack_month (source_id, flow, month, energy, coverage, cost)
			SELECT source_id, flow, :month, SUM(energy), SUM(coverage), SUM(cost) FROM electrack_day
			WHERE day >= :monthStart AND day < :monthEnd GROUP BY source_id, flow',
			array('month' => $_month, 'monthStart' => $_month, 'monthEnd' => date('Y-m-d', strtotime($_month . ' +1 month'))), DB::FETCH_TYPE_ROW);
	}

	/* Purge des pas de 30 minutes au-delà de la durée de conservation. */
	public static function purge() {
		$limit = date('Y-m-d H:i:s', strtotime('-' . (int) electrack::getParam('slotRetention') . ' months'));
		for ($i = 0; $i < 200; $i++) {
			DB::Prepare('DELETE FROM electrack_energy WHERE slot < :limit LIMIT 5000', array('limit' => $limit), DB::FETCH_TYPE_ROW);
			if (!is_array(DB::Prepare('SELECT 1 FROM electrack_energy WHERE slot < :limit LIMIT 1', array('limit' => $limit), DB::FETCH_TYPE_ROW))) {
				break;
			}
		}
	}

	public static function removeSource($_source_id) {
		foreach (array('electrack_energy', 'electrack_day', 'electrack_month', 'electrack_state', 'electrack_peak') as $table) {
			DB::Prepare('DELETE FROM ' . $table . ' WHERE source_id=:id', array('id' => $_source_id), DB::FETCH_TYPE_ROW);
		}
	}

	/*     * ***********************Lecture*************************** */

	/* Énergie (Wh) et couverture (s) par source et par flux sur [$_from, $_to[ (dates Y-m-d). */
	public static function totals($_eqLogic_id, $_from, $_to) {
		$rows = DB::Prepare('SELECT d.source_id, d.flow, SUM(d.energy) energy, SUM(d.coverage) coverage, SUM(d.cost) cost
			FROM electrack_day d JOIN electrack_source s ON s.id=d.source_id
			WHERE s.eqLogic_id=:id AND d.day >= :from AND d.day < :to GROUP BY d.source_id, d.flow',
			array('id' => $_eqLogic_id, 'from' => $_from, 'to' => $_to), DB::FETCH_TYPE_ALL);
		$result = array();
		foreach ($rows as $row) {
			$result[$row['source_id']][$row['flow']] = array('energy' => (float) $row['energy'], 'coverage' => (int) $row['coverage'], 'cost' => ($row['cost'] === null) ? null : (float) $row['cost']);
		}
		return $result;
	}

	/*
	 * Arbre d'un compteur général sur une période [$_from, $_to[ (dates Y-m-d) :
	 * bilan du compteur, sources de consommation imbriquées, non mesuré à chaque niveau.
	 */
	public static function tree($_eqLogic, $_from, $_to) {
		$totals = self::totals($_eqLogic->getId(), $_from, $_to);
		$expected = max(1, min(time(), strtotime($_to)) - strtotime($_from)); // secondes attendues
		$sources = electrackSource::byEqLogicId($_eqLogic->getId());

		// Bilan du compteur : somme des flux réseau, production et batterie.
		$balance = array_fill_keys(array('grid_import', 'grid_export', 'production', 'battery_charge', 'battery_discharge'), null);
		$balanceCost = array('grid_import' => null, 'grid_export' => null);
		$hasSite = false;
		foreach ($sources as $source) {
			if ($source->getRole() == 'consumption') {
				continue;
			}
			$hasSite = $hasSite || in_array($source->getRole(), array('grid_import', 'grid'));
			foreach ($totals[$source->getId()] ?? array() as $flow => $data) {
				if (array_key_exists($flow, $balance)) {
					$balance[$flow] = ($balance[$flow] ?? 0) + $data['energy'];
				}
				if (array_key_exists($flow, $balanceCost) && $data['cost'] !== null) {
					$balanceCost[$flow] = ($balanceCost[$flow] ?? 0) + $data['cost'];
				}
			}
		}

		// Nœuds de consommation
		$nodes = array();
		foreach ($sources as $source) {
			if ($source->getRole() != 'consumption') {
				continue;
			}
			$data = $totals[$source->getId()]['consumption'] ?? array('energy' => 0, 'coverage' => 0, 'cost' => null);
			$nodes[$source->getId()] = array(
				'id' => $source->getId(),
				'name' => $source->getDisplayName(),
				'parent_id' => $source->getParent_id(),
				'isEnable' => $source->getIsEnable(),
				'energy' => $data['energy'],
				'cost' => $data['cost'],
				'coverage' => min(1, $data['coverage'] / $expected),
				'children' => array(),
			);
		}
		$roots = array();
		foreach ($nodes as $id => &$node) {
			if ($node['parent_id'] !== null && isset($nodes[$node['parent_id']])) {
				$nodes[$node['parent_id']]['children'][] = &$node;
			} else {
				$roots[] = &$node;
			}
		}
		unset($node);
		foreach ($roots as &$root) {
			self::unmeasured($root);
		}
		unset($root);

		$sumRoots = array_sum(array_map(function ($n) {
			return $n['energy'];
		}, $roots));
		$consumption = null;
		if ($hasSite || $balance['production'] !== null) {
			$consumption = ($balance['grid_import'] ?? 0) + ($balance['production'] ?? 0) + ($balance['battery_discharge'] ?? 0)
				- ($balance['grid_export'] ?? 0) - ($balance['battery_charge'] ?? 0);
		}
		return array(
			'from' => $_from,
			'to' => $_to,
			'name' => $_eqLogic->getName(),
			'indicators' => self::indicators($balance, $consumption),
			'cost' => self::meterCost($_eqLogic->getId(), $balanceCost, $_from, $_to),
			'balance' => $balance,
			'consumption' => $consumption,
			'measured' => $sumRoots,
			'unmeasured' => ($consumption === null || count($roots) == 0) ? null : $consumption - $sumRoots,
			'children' => $roots,
		);
	}

	/*
	 * Indicateurs de production : null si le compteur n'a pas de production.
	 * Autoconsommation = (Production − Injection) / Production ;
	 * Autoproduction = (Production − Injection) / Conso.
	 */
	public static function indicators($_balance, $_consumption) {
		if ($_balance['production'] === null) {
			return null;
		}
		$production = (float) $_balance['production'];
		$export = (float) ($_balance['grid_export'] ?? 0);
		$self = max(0, $production - $export);
		return array(
			'production' => $production,
			'export' => $export,
			'selfConsumed' => $self,
			'autoconsumption' => ($production > 0) ? min(100, round($self / $production * 100, 1)) : null,
			'selfsufficiency' => ($_consumption !== null && $_consumption > 0) ? min(100, round($self / $_consumption * 100, 1)) : null,
		);
	}

	/*
	 * Coût d'un compteur : soutirage au prix d'achat − injection au prix de revente + abonnement.
	 * Sans compteur réseau, somme des appareils. Null sans contrat.
	 */
	public static function meterCost($_eqLogic_id, $_balanceCost, $_from, $_to) {
		if (electrackContract::byEqLogicId($_eqLogic_id) === null) {
			return null;
		}
		$subscription = electrackContract::subscription($_eqLogic_id, $_from, $_to);
		$energy = null;
		if ($_balanceCost['grid_import'] !== null || $_balanceCost['grid_export'] !== null) {
			$energy = ($_balanceCost['grid_import'] ?? 0) + ($_balanceCost['grid_export'] ?? 0);
		}
		return array(
			'energy' => $energy,
			'import' => $_balanceCost['grid_import'],
			'resale' => ($_balanceCost['grid_export'] === null) ? null : -$_balanceCost['grid_export'],
			'subscription' => $subscription,
			'total' => ($energy === null) ? null : $energy + $subscription,
		);
	}

	private static function unmeasured(&$_node) {
		if (count($_node['children']) == 0) {
			$_node['unmeasured'] = null;
			return;
		}
		$sum = 0;
		foreach ($_node['children'] as &$child) {
			self::unmeasured($child);
			$sum += $child['energy'];
		}
		unset($child);
		$_node['unmeasured'] = $_node['energy'] - $sum;
	}
}
