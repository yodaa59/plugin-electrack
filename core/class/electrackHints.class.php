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
 * Suggestions de réglage détectées sur les mesures : signe inversé (pince montée à l'envers),
 * appareil branché sur un circuit déjà mesuré. Rien n'est appliqué sans l'accord de l'utilisateur.
 */
class electrackHints {

	/* Signe inversé : au moins tant de valeurs négatives significatives, et cette part des valeurs */
	const INVERT_MIN_POINTS = 20;
	const INVERT_SHARE = 0.9;
	const INVERT_MIN_W = 5;
	const INVERT_HOURS = 48;

	/* Branchement : jours étudiés, demi-heures complètes minimum, tolérances */
	const NEST_DAYS = 14;
	const NEST_MIN_SLOTS = 144;
	const NEST_CONTAINED = 0.98;
	const NEST_SLOPE_MIN = 0.7;
	const NEST_SLOPE_MAX = 1.4;
	const NEST_MIN_T = 3;
	const NEST_MIN_STD_WH = 10;

	/* Rôles à valeur positive, pour lesquels une valeur négative est anormale */
	const UNSIGNED = array('consumption', 'production', 'grid_import', 'grid_export', 'battery_charge', 'battery_discharge');

	private static function dismissed() {
		$list = config::byKey('hintsDismissed', 'electrack', array());
		return is_array($list) ? $list : array();
	}

	/* Inversions demandées, pas encore faites : [source_id => valeur voulue de « inverser »] */
	public static function pendingInverts() {
		$list = config::byKey('invertPending', 'electrack', array());
		return is_array($list) ? $list : array();
	}

	/* Suggestions d'un compteur, sans celles écartées par l'utilisateur. */
	public static function forMeter($_eqLogic_id) {
		$sources = electrackSource::byEqLogicId($_eqLogic_id);
		$hints = array_merge(self::invertCandidates($sources), self::nestCandidates($sources));
		$dismissed = self::dismissed();
		return array_values(array_filter($hints, function ($hint) use ($dismissed) {
			return !in_array($hint['key'], $dismissed);
		}));
	}

	/* Mesures de puissance presque toujours négatives alors que le rôle attend des valeurs positives. */
	public static function invertCandidates($_sources) {
		$pending = self::pendingInverts();
		$result = array();
		foreach ($_sources as $source) {
			if ($source->getIsEnable() != 1 || $source->getPower_cmd_id() === null || !in_array($source->getRole(), self::UNSIGNED) || isset($pending[$source->getId()])) {
				continue;
			}
			$row = DB::Prepare('SELECT SUM(value < -:min1) neg, SUM(value > :min2) pos FROM electrack_raw
				WHERE source_id=:id AND kind="P" AND status<>:aberrant AND `datetime` > :from', array(
				'id' => $source->getId(), 'min1' => self::INVERT_MIN_W, 'min2' => self::INVERT_MIN_W,
				'aberrant' => electrackSource::STATUS_ABERRANT,
				'from' => electrack::rawDate(time() - self::INVERT_HOURS * 3600),
			), DB::FETCH_TYPE_ROW);
			$neg = (int) ($row['neg'] ?? 0);
			$pos = (int) ($row['pos'] ?? 0);
			if ($neg >= self::INVERT_MIN_POINTS && $neg >= self::INVERT_SHARE * ($neg + $pos)) {
				$result[] = array(
					'key' => 'invert:' . $source->getId(),
					'type' => 'invert',
					'source_id' => (int) $source->getId(),
					'text' => sprintf(__('« %s » mesure presque toujours une valeur négative : la mesure est sans doute inversée (pince montée à l\'envers, par exemple). Tant que ce n\'est pas corrigé, son énergie est comptée à zéro.', __FILE__), $source->getDisplayName()),
				);
			}
		}
		return $result;
	}

	/*
	 * Appareil B branché sur un circuit A : B ne dépasse jamais A, et A varie comme B
	 * (pente de A par rapport à B proche de 1). Deux appareils indépendants ne vérifient pas
	 * les deux à la fois. Seules les consommations sans « branché sur » sont étudiées.
	 */
	public static function nestCandidates($_sources) {
		$byId = array();
		foreach ($_sources as $source) {
			if ($source->getIsEnable() == 1 && $source->getRole() == 'consumption') {
				$byId[(int) $source->getId()] = $source;
			}
		}
		if (count($byId) < 2) {
			return array();
		}
		// Demi-heures complètes (couverture ≥ 90 %) des 14 derniers jours.
		$rows = DB::Prepare('SELECT source_id, slot, energy FROM electrack_energy
			WHERE source_id IN (' . implode(',', array_keys($byId)) . ') AND flow="consumption" AND slot >= :from AND coverage >= :cov',
			array('from' => date('Y-m-d H:i:s', strtotime('-' . self::NEST_DAYS . ' days')), 'cov' => round(electrackEnergy::SLOT * 0.9)), DB::FETCH_TYPE_ALL);
		$series = array();
		foreach ($rows as $row) {
			$series[(int) $row['source_id']][$row['slot']] = (float) $row['energy'];
		}
		$ancestors = function ($id) use ($byId) {
			$list = array();
			$parent = $byId[$id]->getParent_id();
			for ($i = 0; $parent !== null && isset($byId[(int) $parent]) && $i < 50; $i++) {
				$list[] = (int) $parent;
				$parent = $byId[(int) $parent]->getParent_id();
			}
			return $list;
		};
		$result = array();
		foreach ($byId as $childId => $child) {
			if ($child->getParent_id() !== null || !isset($series[$childId])) {
				continue;
			}
			$best = null;
			foreach ($byId as $parentId => $parent) {
				if ($parentId == $childId || !isset($series[$parentId]) || in_array($childId, $ancestors($parentId))) {
					continue;
				}
				$fit = self::nestFit($series[$childId], $series[$parentId]);
				// Le circuit le plus petit qui contient l'appareil : le plus proche.
				if ($fit !== null && ($best === null || $fit['parentTotal'] < $best['fit']['parentTotal'])) {
					$best = array('id' => $parentId, 'fit' => $fit);
				}
			}
			if ($best !== null) {
				$result[] = array(
					'key' => 'nest:' . $childId . ':' . $best['id'],
					'type' => 'nest',
					'source_id' => $childId,
					'parent_id' => $best['id'],
					'text' => sprintf(__('« %s » semble branché sur « %s » : sa consommation se retrouve dans celle de « %s ». Sans ce réglage, elle est comptée deux fois dans les totaux par pièce, type ou catégorie.', __FILE__),
						$child->getDisplayName(), $byId[$best['id']]->getDisplayName(), $byId[$best['id']]->getDisplayName()),
				);
			}
		}
		return $result;
	}

	/* Mesure de l'inclusion de la série $_child dans $_parent, ou null si elle n'est pas établie. */
	public static function nestFit($_child, $_parent) {
		$n = 0;
		$contained = 0;
		$sumC = $sumP = $sumCC = $sumCP = $sumPP = 0.0;
		foreach ($_child as $slot => $c) {
			if (!isset($_parent[$slot])) {
				continue;
			}
			$p = $_parent[$slot];
			$n++;
			if ($c <= $p * 1.05 + 5) {
				$contained++;
			}
			$sumC += $c;
			$sumP += $p;
			$sumCC += $c * $c;
			$sumCP += $c * $p;
			$sumPP += $p * $p;
		}
		if ($n < self::NEST_MIN_SLOTS || $contained < self::NEST_CONTAINED * $n) {
			return null;
		}
		$varC = $sumCC / $n - ($sumC / $n) ** 2;
		// Un appareil qui consomme toujours pareil ne permet pas de conclure.
		if ($varC <= 0 || sqrt($varC) < self::NEST_MIN_STD_WH) {
			return null;
		}
		// Pente de A par rapport à B, avec son incertitude : le reste du circuit, indépendant de
		// l'appareil, la rend bruitée. Il faut une pente nettement non nulle et compatible avec 1.
		$cov = $sumCP / $n - ($sumC / $n) * ($sumP / $n);
		$varP = $sumPP / $n - ($sumP / $n) ** 2;
		$slope = $cov / $varC;
		$residual = max(0, $varP - $slope * $cov);
		$se = sqrt($residual / ($n * $varC));
		if ($se > 0 && $slope / $se < self::NEST_MIN_T) {
			return null;
		}
		if ($slope + 2 * $se < self::NEST_SLOPE_MIN || $slope - 2 * $se > self::NEST_SLOPE_MAX) {
			return null;
		}
		return array('slots' => $n, 'slope' => round($slope, 2), 'se' => round($se, 2), 'parentTotal' => $sumP);
	}

	/* Applique une suggestion. L'inversion est faite par le prochain passage du cron5. */
	public static function apply($_eqLogic_id, $_key) {
		foreach (self::forMeter($_eqLogic_id) as $hint) {
			if ($hint['key'] != $_key) {
				continue;
			}
			if ($hint['type'] == 'nest') {
				$source = electrackSource::byId($hint['source_id']);
				$source->setParent_id($hint['parent_id']);
				$source->save();
				return array('type' => 'nest');
			}
			$source = electrackSource::byId($hint['source_id']);
			$pending = self::pendingInverts();
			$pending[$hint['source_id']] = ($source->getInvert() == 1) ? 0 : 1;
			config::save('invertPending', $pending, 'electrack');
			return array('type' => 'invert', 'source_id' => $hint['source_id'], 'invert' => $pending[$hint['source_id']]);
		}
		throw new Exception(__('Cette suggestion n\'est plus d\'actualité', __FILE__));
	}

	public static function dismiss($_key) {
		$list = self::dismissed();
		$list[] = (string) $_key;
		config::save('hintsDismissed', array_values(array_unique($list)), 'electrack');
	}

	/*
	 * Inversions demandées (cron5, avant l'enregistrement des nouvelles mesures) : la source est
	 * inversée, ses mesures brutes conservées aussi, et l'énergie recalculée sur leur période.
	 */
	public static function applyPending() {
		$pending = self::pendingInverts();
		if (count($pending) == 0) {
			return;
		}
		foreach ($pending as $source_id => $invert) {
			$source = electrackSource::byId($source_id);
			if (is_object($source)) {
				$since = self::invertSource($source, $invert);
			}
			// Retirée seulement une fois faite : jusque-là, le formulaire ne peut pas changer « inverser ».
			$left = self::pendingInverts();
			unset($left[$source_id]);
			count($left) ? config::save('invertPending', $left, 'electrack') : config::remove('invertPending', 'electrack');
			if (!is_object($source)) {
				continue;
			}
			log::add('electrack', 'info', $source->getDisplayName() . ' : ' . __('mesure inversée', __FILE__) . (($since !== null) ? ', ' . __('énergie recalculée depuis le', __FILE__) . ' ' . date('d/m/Y H:i', $since) : ''));
		}
	}

	/*
	 * Les mesures brutes enregistrées ont toutes l'ancien signe (les nouvelles ne sont enregistrées
	 * qu'après) : elles changent de signe, et « inverser » prend la valeur voulue.
	 * Retourne le début de la période recalculée (timestamp) ou null.
	 */
	public static function invertSource($_source, $_invert) {
		$id = $_source->getId();
		$_source->setInvert($_invert ? 1 : 0);
		$_source->save();
		DB::Prepare('UPDATE electrack_raw SET value=-value WHERE source_id=:id AND kind="P"', array('id' => $id), DB::FETCH_TYPE_ROW);
		if ($_source->getEnergy_cmd_id() !== null) {
			return null; // énergie calculée à partir de l'index : seule la puissance change
		}
		$first = DB::Prepare('SELECT MIN(`datetime`) d FROM electrack_raw WHERE source_id=:id AND kind="P" AND status<>:aberrant',
			array('id' => $id, 'aberrant' => electrackSource::STATUS_ABERRANT), DB::FETCH_TYPE_ROW);
		$state = electrackEnergy::getState($id, 'P');
		if (!is_array($first) || $first['d'] === null || !is_array($state)) {
			return null;
		}
		// Recalcul à partir de la première demi-heure entière couverte par les mesures conservées.
		$slot = electrackEnergy::SLOT;
		$from = (intdiv(electrack::rawTs($first['d']), $slot) + 1) * $slot;
		$before = DB::Prepare('SELECT `datetime`, value FROM electrack_raw WHERE source_id=:id AND kind="P" AND status<>:aberrant AND `datetime` < :from ORDER BY `datetime` DESC LIMIT 1',
			array('id' => $id, 'aberrant' => electrackSource::STATUS_ABERRANT, 'from' => electrack::rawDate($from)), DB::FETCH_TYPE_ROW);
		if ((int) $state['last_ts'] < $from) {
			// Rien de traité dans la période : seule la dernière valeur de référence change de signe.
			DB::Prepare('UPDATE electrack_state SET last_value=-last_value WHERE source_id=:id AND kind="P"', array('id' => $id), DB::FETCH_TYPE_ROW);
			return null;
		}
		DB::beginTransaction();
		try {
			DB::Prepare('DELETE FROM electrack_energy WHERE source_id=:id AND slot >= :from', array('id' => $id, 'from' => date('Y-m-d H:i:s', $from)), DB::FETCH_TYPE_ROW);
			DB::Prepare('DELETE FROM electrack_peak WHERE source_id=:id AND day >= :day', array('id' => $id, 'day' => date('Y-m-d', $from)), DB::FETCH_TYPE_ROW);
			DB::Prepare('UPDATE electrack_state SET last_ts=:ts, last_value=:value WHERE source_id=:id AND kind="P"',
				array('id' => $id, 'ts' => electrack::rawTs($before['datetime']), 'value' => $before['value']), DB::FETCH_TYPE_ROW);
			DB::commit();
		} catch (Throwable $e) {
			DB::rollBack();
			throw $e;
		}
		for ($day = date('Y-m-d', $from); $day <= date('Y-m-d'); $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
			electrackEnergy::rebuildDay($day);
		}
		for ($month = date('Y-m-01', $from); $month <= date('Y-m-01'); $month = date('Y-m-01', strtotime($month . ' +1 month'))) {
			electrackEnergy::rebuildMonth($month);
		}
		return $from;
	}

	/* Une fois par jour : message Jeedom pour chaque nouvelle suggestion. */
	public static function notify() {
		$notified = config::byKey('hintsNotified', 'electrack', array());
		$notified = is_array($notified) ? $notified : array();
		$current = array();
		foreach (eqLogic::byType('electrack', true) as $eqLogic) {
			if ($eqLogic->isLevel()) {
				continue;
			}
			foreach (self::forMeter($eqLogic->getId()) as $hint) {
				$current[] = $hint['key'];
				if (!in_array($hint['key'], $notified)) {
					message::add('electrack', $eqLogic->getName() . ' : ' . $hint['text'] . ' ' . __('Voir l\'onglet « Mes appareils » du compteur.', __FILE__), '', 'electrack::hint::' . $hint['key']);
				}
			}
		}
		// Seules les suggestions encore présentes sont retenues : une qui revient sera signalée à nouveau.
		config::save('hintsNotified', $current, 'electrack');
	}
}
