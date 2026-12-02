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
 * Comparateur de contrats : rejoue la consommation réelle des 12 derniers mois,
 * demi-heure par demi-heure, avec chaque offre saisie et le contrat actuel.
 */
class electrackComparator {

	/*     * ***********************Offres*************************** */

	public static function offers($_eqLogic_id) {
		$offers = DB::Prepare('SELECT * FROM electrack_offer WHERE eqLogic_id=:id ORDER BY name', array('id' => $_eqLogic_id), DB::FETCH_TYPE_ALL);
		foreach ($offers as &$offer) {
			$offer['tariff'] = json_decode($offer['tariff'], true) ?: array();
		}
		return $offers;
	}

	public static function saveOffer($_eqLogic_id, $_data) {
		$name = mb_substr(trim((string) ($_data['name'] ?? '')), 0, 127);
		if ($name === '') {
			throw new Exception(__('Le nom de l\'offre est obligatoire', __FILE__));
		}
		$kind = $_data['kind'] ?? '';
		if (!in_array($kind, electrackContract::KINDS)) {
			throw new Exception(__('Type d\'offre inconnu', __FILE__));
		}
		$tariff = electrackContract::validateTariff($kind, $_data['tariff'] ?? array(), $name);
		$params = array('eq' => $_eqLogic_id, 'name' => $name, 'kind' => $kind, 'tariff' => json_encode($tariff));
		if (!empty($_data['id'])) {
			$params['id'] = $_data['id'];
			DB::Prepare('UPDATE electrack_offer SET name=:name, kind=:kind, tariff=:tariff WHERE id=:id AND eqLogic_id=:eq', $params, DB::FETCH_TYPE_ROW);
		} else {
			DB::Prepare('INSERT INTO electrack_offer (eqLogic_id, name, kind, tariff) VALUES (:eq, :name, :kind, :tariff)', $params, DB::FETCH_TYPE_ROW);
		}
	}

	public static function removeOffer($_eqLogic_id, $_id) {
		DB::Prepare('DELETE FROM electrack_offer WHERE id=:id AND eqLogic_id=:eq', array('id' => $_id, 'eq' => $_eqLogic_id), DB::FETCH_TYPE_ROW);
	}

	/*     * ***********************Comparaison*************************** */

	/*
	 * Énergie achetée et revendue par demi-heure sur les 12 derniers mois complets en jours.
	 * Sans source réseau, l'achat est la somme des appareils non imbriqués.
	 */
	private static function profile($_eqLogic_id) {
		$sources = electrackSource::byEqLogicId($_eqLogic_id);
		$grid = array();
		$roots = array();
		foreach ($sources as $source) {
			if (in_array($source->getRole(), array('grid', 'grid_import', 'grid_export'))) {
				$grid[] = (int) $source->getId();
			} elseif ($source->getRole() == 'consumption' && $source->getParent_id() === null) {
				$roots[] = (int) $source->getId();
			}
		}
		$ids = (count($grid) > 0) ? $grid : $roots;
		if (count($ids) == 0) {
			return null;
		}
		$to = date('Y-m-d 00:00:00');
		$from = date('Y-m-d 00:00:00', strtotime('-365 days'));
		$buy = (count($grid) > 0) ? 'grid_import' : 'consumption';
		$rows = DB::Prepare('SELECT slot, flow, SUM(energy) e FROM electrack_energy WHERE source_id IN (' . implode(',', $ids) . ')
			AND flow IN ("' . $buy . '", "grid_export") AND slot >= :from AND slot < :to GROUP BY slot, flow ORDER BY slot',
			array('from' => $from, 'to' => $to), DB::FETCH_TYPE_ALL);
		$profile = array();
		foreach ($rows as $row) {
			$ts = strtotime($row['slot']);
			if (!isset($profile[$ts])) {
				$profile[$ts] = array(0, 0);
			}
			$profile[$ts][($row['flow'] == 'grid_export') ? 1 : 0] += (float) $row['e'];
		}
		return $profile;
	}

	/* Coût d'un tarif sur un profil : achat, revente, abonnement, part sur des jours Tempo sans couleur. */
	private static function replay($_kind, $_tariff, $_profile, $_days) {
		$buy = 0;
		$sell = 0;
		$energy = 0;
		$unknown = 0;
		foreach ($_profile as $ts => $data) {
			$price = electrackContract::priceFor($_kind, $_tariff, $ts);
			$buy += $data[0] / 1000 * $price['price'];
			$sell += $data[1] / 1000 * $price['resale'];
			$energy += $data[0];
			if ($price['provisional']) {
				$unknown += $data[0];
			}
		}
		// Abonnement au prorata des jours rejoués (la TVA de l'abonnement dépend de la date).
		$subscription = 0;
		$end = strtotime(date('Y-m-d'));
		// Comme pour le coût réel : chaque jour paie 1/(jours du mois) de l'abonnement mensuel.
		for ($t = strtotime('-' . $_days . ' days', $end); $t < $end; $t = strtotime('+1 day', $t)) {
			$subscription += electrackContract::monthlySubscription($_tariff, $t + 43200) / (int) date('t', $t);
		}
		$total = $buy - $sell + $subscription;
		return array(
			'energyCost' => round($buy, 2),
			'resale' => round($sell, 2),
			'subscription' => round($subscription, 2),
			'total' => round($total, 2),
			'yearly' => ($_days > 0) ? round($total * 365 / $_days, 2) : null,
			'tempoUnknownShare' => ($_kind == 'tempo' && $energy > 0) ? round($unknown / $energy * 100) : null,
		);
	}

	public static function compare($_eqLogic_id) {
		$start = microtime(true);
		$profile = self::profile($_eqLogic_id);
		if ($profile === null || count($profile) == 0) {
			throw new Exception(__('Pas encore de consommation enregistrée pour ce compteur', __FILE__));
		}
		$first = min(array_keys($profile));
		$firstDay = strtotime(date('Y-m-d', $first));
		$days = max(1, (int) round((strtotime('today') - $firstDay) / 86400));
		$energy = array_sum(array_map(function ($d) {
			return $d[0];
		}, $profile));
		$results = array();
		$contract = electrackContract::byEqLogicId($_eqLogic_id);
		if ($contract !== null && count($contract['tariffs']) > 0) {
			// Les prix en vigueur aujourd'hui (pas une version datée dans le futur).
			$current = $contract['tariffs'][0];
			foreach ($contract['tariffs'] as $tariff) {
				if ($tariff['start_date'] <= date('Y-m-d')) {
					$current = $tariff;
				}
			}
			$results[] = array('id' => null, 'name' => __('Contrat actuel', __FILE__), 'kind' => $contract['kind'], 'current' => true)
				+ self::replay($contract['kind'], $current, $profile, $days);
		}
		foreach (self::offers($_eqLogic_id) as $offer) {
			$results[] = array('id' => $offer['id'], 'name' => $offer['name'], 'kind' => $offer['kind'], 'current' => false)
				+ self::replay($offer['kind'], $offer['tariff'], $profile, $days);
		}
		$reference = null;
		foreach ($results as $result) {
			if ($result['current']) {
				$reference = $result['yearly'];
			}
		}
		foreach ($results as &$result) {
			$result['difference'] = ($reference === null || $result['current']) ? null : round($result['yearly'] - $reference, 2);
		}
		unset($result);
		usort($results, function ($a, $b) {
			return $a['yearly'] <=> $b['yearly'];
		});
		// Jours sans aucune mesure (panne, source muette) : l'extrapolation annuelle serait trop basse.
		$covered = array();
		foreach (array_keys($profile) as $ts) {
			$covered[date('Y-m-d', $ts)] = true;
		}
		$missingDays = max(0, $days - count($covered));
		$tempoDays = (int) DB::Prepare('SELECT COUNT(*) n FROM electrack_tempo WHERE day >= :from', array('from' => date('Y-m-d', $firstDay)), DB::FETCH_TYPE_ROW)['n'];
		return array(
			'from' => date('Y-m-d', $firstDay),
			'to' => date('Y-m-d', strtotime('yesterday')),
			'days' => $days,
			'fullYear' => $days >= 365,
			'energy' => round($energy / 1000, 1),
			'missingDays' => $missingDays,
			'tempoDays' => $tempoDays,
			'results' => $results,
			'duration' => round(microtime(true) - $start, 2),
		);
	}
}
