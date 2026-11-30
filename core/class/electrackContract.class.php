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
 * Contrat d'un compteur général : versions de tarifs datées, prix à un instant,
 * abonnement, couleur Tempo et recalcul des coûts.
 */
class electrackContract {

	const KINDS = array('base', 'hphc', 'tempo', 'custom');
	const COLORS = array('BLEU', 'BLANC', 'ROUGE');
	const RECALC_BATCH = 5000;

	/*
	 * Barème national de l'accise sur l'électricité (ménages et assimilés, 36 kVA au plus), €/kWh HT,
	 * par date d'effet. Utilisé quand l'accise d'un tarif HT est laissée vide.
	 */
	const EXCISE = array(
		'2024-02-01' => 0.02100,
		'2025-02-01' => 0.03370,
		'2025-08-01' => 0.02998,
		'2026-02-01' => 0.03085,
		'2026-08-01' => 0.03062,
	);

	/* TVA nationale (%) : énergie et accise ; abonnement et CTA (taux réduit jusqu'au 31/07/2025). */
	const VAT_ENERGY = 20;
	const VAT_SUBSCRIPTION = array('2000-01-01' => 5.5, '2025-08-01' => 20);

	/* Flux valorisés : achat (+) ou revente (−) */
	const BUY_FLOWS = array('consumption', 'grid_import');
	const SELL_FLOWS = array('grid_export');

	private static $_cache = array();

	/* Modèles proposés à la création : structure pré-remplie, prix à saisir. */
	public static function templates() {
		return array(
			'base' => array('periods' => array()),
			'hphc' => array('periods' => array(array('name' => 'HC', 'windows' => '22:00-06:00', 'days' => '', 'price' => ''))),
			'tempo' => array('periods' => array(array('name' => 'HC', 'windows' => '22:00-06:00', 'days' => '', 'price' => ''))),
			'custom' => array('periods' => array()),
		);
	}

	/*     * ***********************Lecture et enregistrement*************************** */

	public static function byEqLogicId($_eqLogic_id) {
		$contract = DB::Prepare('SELECT * FROM electrack_contract WHERE eqLogic_id=:id', array('id' => $_eqLogic_id), DB::FETCH_TYPE_ROW);
		if (!is_array($contract)) {
			return null;
		}
		$contract['tariffs'] = array();
		foreach (DB::Prepare('SELECT * FROM electrack_tariff WHERE contract_id=:id ORDER BY start_date', array('id' => $contract['id']), DB::FETCH_TYPE_ALL) as $tariff) {
			$tariff['periods'] = json_decode($tariff['periods'], true) ?: array();
			$tariff['tempo'] = json_decode($tariff['tempo'], true) ?: array();
			$tariff['taxes'] = json_decode((string) ($tariff['taxes'] ?? ''), true) ?: null;
			$contract['tariffs'][] = $tariff;
		}
		return $contract;
	}

	private static function number($_value, $_label, $_required = true) {
		$value = str_replace(',', '.', trim((string) $_value));
		if ($value === '') {
			if ($_required) {
				throw new Exception(__('Valeur obligatoire :', __FILE__) . ' ' . $_label);
			}
			return null;
		}
		if (!is_numeric($value) || $value < 0) {
			throw new Exception(__('Nombre positif attendu :', __FILE__) . ' ' . $_label);
		}
		return (float) $value;
	}

	/* « 22:00-06:00, 12:00-14:00 » -> [[1320, 360], [720, 840]] (minutes) */
	public static function parseWindows($_text) {
		$windows = array();
		foreach (explode(',', (string) $_text) as $part) {
			$part = trim($part);
			if ($part == '') {
				continue;
			}
			if (!preg_match('/^(\d{1,2})[:h](\d{2})\s*-\s*(\d{1,2})[:h](\d{2})$/', $part, $m) || $m[1] > 24 || $m[3] > 24 || $m[2] > 59 || $m[4] > 59) {
				throw new Exception(__('Horaire invalide (attendu : 22:00-06:00) :', __FILE__) . ' ' . $part);
			}
			$windows[] = array($m[1] * 60 + $m[2], $m[3] * 60 + $m[4]);
		}
		return $windows;
	}

	/* « 6,7 » -> [6, 7] (1 = lundi … 7 = dimanche), vide = tous les jours */
	public static function parseDays($_text) {
		$days = array();
		foreach (explode(',', (string) $_text) as $part) {
			$part = trim($part);
			if ($part === '') {
				continue;
			}
			if (!ctype_digit($part) || $part < 1 || $part > 7) {
				throw new Exception(__('Jour invalide (1 = lundi … 7 = dimanche) :', __FILE__) . ' ' . $part);
			}
			$days[] = (int) $part;
		}
		return $days;
	}

	/*
	 * Enregistre le contrat et ses versions, puis programme le recalcul des coûts
	 * depuis la plus ancienne date d'effet modifiée.
	 */
	public static function save($_eqLogic_id, $_data) {
		$kind = $_data['kind'] ?? 'base';
		if (!in_array($kind, self::KINDS)) {
			throw new Exception(__('Type de contrat inconnu', __FILE__));
		}
		$kva = self::number($_data['kva'] ?? '', __('puissance souscrite', __FILE__), false);
		$tempoCmd = trim(str_replace('#', '', cmd::humanReadableToCmd(trim((string) ($_data['tempo_cmd_id'] ?? '')))));
		if ($tempoCmd !== '' && !is_object(cmd::byId($tempoCmd))) {
			throw new Exception(__('Commande de couleur Tempo introuvable', __FILE__));
		}
		$tariffs = array();
		foreach ($_data['tariffs'] ?? array() as $i => $data) {
			$date = trim((string) ($data['start_date'] ?? ''));
			if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
				throw new Exception(__('Date d\'effet invalide (AAAA-MM-JJ) :', __FILE__) . ' ' . $date);
			}
			$tariff = array('start_date' => $date) + self::validateTariff($kind, $data, $date);
			if (isset($tariffs[$date])) {
				throw new Exception(__('Deux versions ont la même date d\'effet :', __FILE__) . ' ' . $date);
			}
			$tariffs[$date] = $tariff;
		}
		ksort($tariffs);

		// Comparaison avec l'existant pour savoir depuis quand recalculer.
		$old = self::byEqLogicId($_eqLogic_id);
		$oldTariffs = array();
		foreach ($old['tariffs'] ?? array() as $tariff) {
			$oldTariffs[$tariff['start_date']] = self::signature($tariff);
		}
		$recalcFrom = null;
		$kindChanged = is_array($old) && $old['kind'] != $kind;
		foreach (array_unique(array_merge(array_keys($oldTariffs), array_keys($tariffs))) as $date) {
			$new = isset($tariffs[$date]) ? self::signature($tariffs[$date]) : null;
			if ($kindChanged || ($oldTariffs[$date] ?? null) !== $new) {
				$recalcFrom = ($recalcFrom === null) ? $date : min($recalcFrom, $date);
			}
		}

		DB::beginTransaction();
		try {
			DB::Prepare('INSERT INTO electrack_contract (eqLogic_id, kind, kva, tempo_cmd_id) VALUES (:id, :kind, :kva, :tempo)
				ON DUPLICATE KEY UPDATE kind=VALUES(kind), kva=VALUES(kva), tempo_cmd_id=VALUES(tempo_cmd_id)', array(
				'id' => $_eqLogic_id, 'kind' => $kind, 'kva' => $kva, 'tempo' => ($tempoCmd === '') ? null : $tempoCmd,
			), DB::FETCH_TYPE_ROW);
			$contract = DB::Prepare('SELECT id FROM electrack_contract WHERE eqLogic_id=:id', array('id' => $_eqLogic_id), DB::FETCH_TYPE_ROW);
			DB::Prepare('DELETE FROM electrack_tariff WHERE contract_id=:id', array('id' => $contract['id']), DB::FETCH_TYPE_ROW);
			foreach ($tariffs as $tariff) {
				DB::Prepare('INSERT INTO electrack_tariff (contract_id, start_date, subscription, resale, default_price, periods, tempo, taxes)
					VALUES (:contract, :start, :subscription, :resale, :default, :periods, :tempo, :taxes)', array(
					'contract' => $contract['id'],
					'start' => $tariff['start_date'],
					'subscription' => $tariff['subscription'],
					'resale' => $tariff['resale'],
					'default' => $tariff['default_price'],
					'periods' => json_encode($tariff['periods']),
					'tempo' => json_encode($tariff['tempo']),
					'taxes' => ($tariff['taxes'] === null) ? null : json_encode($tariff['taxes']),
				), DB::FETCH_TYPE_ROW);
			}
			DB::commit();
		} catch (Throwable $e) {
			DB::rollBack();
			throw $e;
		}
		self::$_cache = array();
		if ($recalcFrom !== null) {
			self::scheduleRecalc($_eqLogic_id, $recalcFrom);
		}
		return $recalcFrom;
	}

	/* Vérifie et normalise un tarif (une version de contrat ou une offre comparée). */
	public static function validateTariff($_kind, $_data, $_label) {
		$tariff = array(
			'subscription' => self::number($_data['subscription'] ?? '', __('abonnement', __FILE__) . ' (' . $_label . ')', false) ?? 0,
			'resale' => self::number($_data['resale'] ?? '', __('prix de revente', __FILE__) . ' (' . $_label . ')', false) ?? 0,
			'default_price' => null,
			'periods' => array(),
			'tempo' => array(),
			'taxes' => null,
		);
		if (($_data['taxes']['mode'] ?? 'ttc') == 'ht') {
			$tariff['taxes'] = array(
				'mode' => 'ht',
				'excise' => self::number($_data['taxes']['excise'] ?? '', __('accise', __FILE__) . ' (' . $_label . ')', false),
				'cta' => self::number($_data['taxes']['cta'] ?? '', __('CTA', __FILE__) . ' (' . $_label . ')', false) ?? 0,
				'vat' => self::number($_data['taxes']['vat'] ?? '', __('TVA', __FILE__) . ' (' . $_label . ')', false),
			);
		}
		if ($_kind == 'tempo') {
			foreach (self::COLORS as $color) {
				foreach (array('HP', 'HC') as $slot) {
					$tariff['tempo'][$color][$slot] = self::number($_data['tempo'][$color][$slot] ?? '', 'Tempo ' . $color . ' ' . $slot . ' (' . $_label . ')');
				}
			}
			$windows = $_data['periods'][0]['windows'] ?? '22:00-06:00';
			self::parseWindows($windows);
			$tariff['periods'] = array(array('name' => 'HC', 'windows' => $windows, 'days' => '', 'price' => null));
		} else {
			$tariff['default_price'] = self::number($_data['default_price'] ?? '', __('prix du kWh', __FILE__) . ' (' . $_label . ')');
			foreach ($_data['periods'] ?? array() as $period) {
				self::parseWindows($period['windows'] ?? '');
				self::parseDays($period['days'] ?? '');
				$tariff['periods'][] = array(
					'name' => mb_substr(trim((string) ($period['name'] ?? '')), 0, 32) ?: 'HC',
					'windows' => trim((string) ($period['windows'] ?? '')),
					'days' => trim((string) ($period['days'] ?? '')),
					'price' => self::number($period['price'] ?? '', __('prix de la plage', __FILE__) . ' ' . ($period['name'] ?? '') . ' (' . $_label . ')'),
				);
			}
		}
		return $tariff;
	}

	private static function signature($_tariff) {
		return json_encode(array(
			(float) $_tariff['subscription'], (float) $_tariff['resale'],
			($_tariff['default_price'] === null) ? null : (float) $_tariff['default_price'],
			$_tariff['periods'], $_tariff['tempo'], $_tariff['taxes'] ?? null,
		));
	}

	public static function removeByEqLogicId($_eqLogic_id) {
		$contract = DB::Prepare('SELECT id FROM electrack_contract WHERE eqLogic_id=:id', array('id' => $_eqLogic_id), DB::FETCH_TYPE_ROW);
		if (is_array($contract)) {
			DB::Prepare('DELETE FROM electrack_tariff WHERE contract_id=:id', array('id' => $contract['id']), DB::FETCH_TYPE_ROW);
			DB::Prepare('DELETE FROM electrack_contract WHERE id=:id', array('id' => $contract['id']), DB::FETCH_TYPE_ROW);
		}
		$recalc = config::byKey('recalc', 'electrack', array());
		if (is_array($recalc) && isset($recalc[$_eqLogic_id])) {
			unset($recalc[$_eqLogic_id]);
			config::save('recalc', $recalc, 'electrack');
		}
	}

	/*     * ***********************Prix*************************** */

	private static function contract($_eqLogic_id) {
		if (!array_key_exists($_eqLogic_id, self::$_cache)) {
			self::$_cache[$_eqLogic_id] = self::byEqLogicId($_eqLogic_id);
		}
		return self::$_cache[$_eqLogic_id];
	}

	public static function clearCache() {
		self::$_cache = array();
	}

	/* Version de tarif en vigueur à l'instant $_ts, ou null. */
	public static function tariffAt($_eqLogic_id, $_ts) {
		$contract = self::contract($_eqLogic_id);
		if ($contract === null) {
			return null;
		}
		$day = date('Y-m-d', $_ts);
		$current = null;
		foreach ($contract['tariffs'] as $tariff) {
			if ($tariff['start_date'] <= $day) {
				$current = $tariff;
			}
		}
		return $current;
	}

	private static $_parsed = array();

	private static function inPeriod($_period, $_ts) {
		$key = ($_period['windows'] ?? '') . '|' . ($_period['days'] ?? '');
		if (!isset(self::$_parsed[$key])) {
			self::$_parsed[$key] = array(self::parseDays($_period['days'] ?? ''), self::parseWindows($_period['windows'] ?? ''));
		}
		list($days, $windows) = self::$_parsed[$key];
		if (count($days) > 0 && !in_array((int) date('N', $_ts), $days)) {
			return false;
		}
		$minute = (int) date('G', $_ts) * 60 + (int) date('i', $_ts);
		foreach ($windows as $w) {
			$in = ($w[0] < $w[1]) ? ($minute >= $w[0] && $minute < $w[1]) : ($minute >= $w[0] || $minute < $w[1]);
			if ($in) {
				return true;
			}
		}
		return false;
	}

	/* Jour Tempo d'un instant : de 6 h à 6 h le lendemain. */
	/* Jour Tempo (de 6 h à 6 h, heure locale, y compris les jours de changement d'heure). */
	public static function tempoDay($_ts) {
		$day = date('Y-m-d', $_ts);
		return ((int) date('G', $_ts) < 6) ? date('Y-m-d', strtotime($day . ' -1 day')) : $day;
	}

	public static function tempoColor($_day) {
		$key = 'tempo:' . $_day;
		if (!array_key_exists($key, self::$_cache)) {
			$row = DB::Prepare('SELECT color FROM electrack_tempo WHERE day=:day', array('day' => $_day), DB::FETCH_TYPE_ROW);
			self::$_cache[$key] = is_array($row) ? $row['color'] : null;
		}
		return self::$_cache[$key];
	}

	/*
	 * Prix d'achat du kWh à l'instant $_ts pour un compteur :
	 * array('price' => €/kWh, 'resale' => €/kWh, 'label' => plage, 'provisional' => couleur Tempo inconnue)
	 * ou null s'il n'y a pas de tarif.
	 */
	public static function priceAt($_eqLogic_id, $_ts) {
		$tariff = self::tariffAt($_eqLogic_id, $_ts);
		if ($tariff === null) {
			return null;
		}
		$contract = self::contract($_eqLogic_id);
		return self::priceFor($contract['kind'], $tariff, $_ts);
	}

	/* Prix d'un tarif à l'instant $_ts (voir priceAt). */
	public static function priceFor($_kind, $_tariff, $_ts) {
		$tariff = $_tariff;
		$label = null;
		$price = null;
		foreach ($tariff['periods'] as $period) {
			if (self::inPeriod($period, $_ts)) {
				$label = $period['name'];
				$price = $period['price'];
				break;
			}
		}
		$result = array('resale' => (float) $tariff['resale'], 'provisional' => false);
		if ($_kind == 'tempo') {
			$color = self::tempoColor(self::tempoDay($_ts));
			if ($color === null) {
				$color = 'BLEU';
				$result['provisional'] = true;
			}
			$slot = ($label === null) ? 'HP' : 'HC';
			$result['price'] = self::withTaxes($tariff, (float) ($tariff['tempo'][$color][$slot] ?? 0), $_ts);
			$result['label'] = $color . ' ' . $slot;
			return $result;
		}
		$result['price'] = self::withTaxes($tariff, (float) (($price === null) ? $tariff['default_price'] : $price), $_ts);
		$result['label'] = $label ?? (($_kind == 'base') ? 'Base' : 'HP');
		return $result;
	}

	/* Valeur d'un barème daté à l'instant $_ts (null avant la première date). */
	private static function scaleAt($_scale, $_ts) {
		$day = date('Y-m-d', $_ts);
		$value = null;
		foreach ($_scale as $date => $v) {
			if ($date <= $day) {
				$value = $v;
			}
		}
		return $value;
	}

	/* Accise nationale (€/kWh) à l'instant $_ts ; 0 avant le début du barème intégré. */
	public static function nationalExcise($_ts) {
		return self::scaleAt(self::EXCISE, $_ts) ?? 0.0;
	}

	/* Prix TTC du kWh : un prix HT reçoit l'accise puis la TVA. */
	public static function withTaxes($_tariff, $_price, $_ts) {
		$taxes = $_tariff['taxes'] ?? null;
		if (!is_array($taxes) || ($taxes['mode'] ?? '') != 'ht') {
			return $_price;
		}
		$excise = ($taxes['excise'] === null) ? self::nationalExcise($_ts) : (float) $taxes['excise'];
		$vat = ($taxes['vat'] === null) ? self::VAT_ENERGY : (float) $taxes['vat'];
		return ($_price + $excise) * (1 + $vat / 100);
	}

	/* Abonnement mensuel TTC d'un tarif à l'instant $_ts (abonnement + CTA, puis TVA si HT). */
	public static function monthlySubscription($_tariff, $_ts) {
		$subscription = (float) $_tariff['subscription'];
		$taxes = $_tariff['taxes'] ?? null;
		if (!is_array($taxes) || ($taxes['mode'] ?? '') != 'ht') {
			return $subscription;
		}
		// La TVA saisie est celle de l'énergie ; l'abonnement et la CTA suivent toujours le taux
		// national (5,5 % avant le 01/08/2025, 20 % ensuite).
		$vat = self::scaleAt(self::VAT_SUBSCRIPTION, $_ts);
		return ($subscription + (float) $taxes['cta']) * (1 + $vat / 100);
	}

	/* Coût (€) d'une énergie (Wh) d'un flux à l'instant $_ts ; null si non valorisé. */
	public static function costOf($_eqLogic_id, $_flow, $_ts, $_energy, &$_provisional = false) {
		if (!in_array($_flow, self::BUY_FLOWS) && !in_array($_flow, self::SELL_FLOWS)) {
			return null;
		}
		$price = self::priceAt($_eqLogic_id, $_ts);
		if ($price === null) {
			return null;
		}
		if ($price['provisional']) {
			$_provisional = true;
		}
		return in_array($_flow, self::SELL_FLOWS) ? -$_energy / 1000 * $price['resale'] : $_energy / 1000 * $price['price'];
	}

	/* Prix et abonnement TTC en vigueur maintenant, pour le résumé du contrat. */
	public static function currentSummary($_eqLogic_id) {
		self::clearCache();
		$tariff = self::tariffAt($_eqLogic_id, time());
		if ($tariff === null) {
			return null;
		}
		$price = self::priceAt($_eqLogic_id, time());
		return array(
			'start_date' => $tariff['start_date'],
			'price' => round($price['price'], 4),
			'label' => $price['label'],
			'subscription' => round(self::monthlySubscription($tariff, time()), 2),
		);
	}

	/* Abonnement (€) d'un compteur sur [$_from, $_to[ (dates), au prorata des jours, jusqu'à aujourd'hui inclus. */
	public static function subscription($_eqLogic_id, $_from, $_to) {
		$total = 0;
		$end = min(strtotime($_to), strtotime('tomorrow'));
		for ($t = strtotime($_from); $t < $end; $t = strtotime('+1 day', $t)) {
			$tariff = self::tariffAt($_eqLogic_id, $t + 43200);
			if ($tariff !== null) {
				$total += self::monthlySubscription($tariff, $t + 43200) / (int) date('t', $t);
			}
		}
		return $total;
	}

	/*     * ***********************Couleur Tempo*************************** */

	/* Ramène une valeur de commande à BLEU, BLANC ou ROUGE (null si inconnue). */
	public static function normalizeColor($_value) {
		$value = strtoupper(trim((string) $_value));
		if ($value === '') {
			return null;
		}
		if (preg_match('/BLEU|BLUE|JB$|HCJB|HPJB|^1$/', $value)) {
			return 'BLEU';
		}
		if (preg_match('/BLANC|WHITE|JW$|HCJW|HPJW|^2$/', $value)) {
			return 'BLANC';
		}
		if (preg_match('/ROUGE|RED|JR$|HCJR|HPJR|^3$/', $value)) {
			return 'ROUGE';
		}
		return null;
	}

	/* Enregistre la couleur d'un jour ; programme un recalcul si elle change un jour déjà calculé. */
	public static function setTempoColor($_day, $_color, $_origin) {
		$color = self::normalizeColor($_color);
		if ($color === null) {
			throw new Exception(__('Couleur Tempo inconnue :', __FILE__) . ' ' . $_color);
		}
		$old = DB::Prepare('SELECT color FROM electrack_tempo WHERE day=:day', array('day' => $_day), DB::FETCH_TYPE_ROW);
		if (is_array($old) && $old['color'] == $color) {
			return false;
		}
		DB::Prepare('INSERT INTO electrack_tempo (day, color, origin) VALUES (:day, :color, :origin)
			ON DUPLICATE KEY UPDATE color=VALUES(color), origin=VALUES(origin)',
			array('day' => $_day, 'color' => $color, 'origin' => mb_substr($_origin, 0, 32)), DB::FETCH_TYPE_ROW);
		unset(self::$_cache['tempo:' . $_day]);
		// Les pas de ce jour Tempo ont pu être valorisés en « bleu » provisoire.
		foreach (DB::Prepare('SELECT eqLogic_id FROM electrack_contract WHERE kind="tempo"', array(), DB::FETCH_TYPE_ALL) as $row) {
			if ($_day < date('Y-m-d', strtotime(self::tempoDay(time()) . ' +1 day'))) {
				self::scheduleRecalc($row['eqLogic_id'], $_day);
			}
		}
		return true;
	}

	/* Relevé de la couleur du jour dans les commandes Jeedom configurées (cronHourly). */
	public static function readTempoCommands() {
		// Avant 6 h, le jour Tempo est encore la veille, alors que certaines commandes affichent
		// déjà la couleur du jour calendaire : relevé à partir de 6 h seulement.
		if ((int) date('G') < 6) {
			return;
		}
		foreach (DB::Prepare('SELECT eqLogic_id, tempo_cmd_id FROM electrack_contract WHERE kind="tempo" AND tempo_cmd_id IS NOT NULL', array(), DB::FETCH_TYPE_ALL) as $row) {
			$cmd = cmd::byId($row['tempo_cmd_id']);
			if (!is_object($cmd)) {
				continue;
			}
			$color = self::normalizeColor($cmd->execCmd());
			if ($color !== null) {
				self::setTempoColor(self::tempoDay(time()), $color, 'cmd:' . $cmd->getId());
			}
		}
	}

	/*     * ***********************Recalcul*************************** */

	public static function scheduleRecalc($_eqLogic_id, $_from) {
		$recalc = config::byKey('recalc', 'electrack', array());
		if (!is_array($recalc)) {
			$recalc = array();
		}
		if (!isset($recalc[$_eqLogic_id]) || $_from < $recalc[$_eqLogic_id]) {
			$recalc[$_eqLogic_id] = $_from . ' 00:00:00';
		}
		config::save('recalc', $recalc, 'electrack');
	}

	/*
	 * Un lot de recalcul (cron5) : revalorise jusqu'à RECALC_BATCH pas par compteur, puis
	 * reconstruit les jours et mois touchés. Retourne le nombre de pas traités.
	 */
	public static function recalcStep() {
		$recalc = config::byKey('recalc', 'electrack', array());
		if (!is_array($recalc) || count($recalc) == 0) {
			return 0;
		}
		$started = $recalc;
		self::clearCache();
		$done = 0;
		$days = array();
		foreach ($recalc as $eqLogic_id => $from) {
			$rows = DB::Prepare('SELECT e.source_id, e.flow, e.slot, e.energy FROM electrack_energy e JOIN electrack_source s ON s.id=e.source_id
				WHERE s.eqLogic_id=:id AND e.slot >= :from ORDER BY e.slot LIMIT ' . self::RECALC_BATCH,
				array('id' => $eqLogic_id, 'from' => $from), DB::FETCH_TYPE_ALL);
			$last = null;
			DB::beginTransaction();
			try {
				foreach ($rows as $row) {
					$ts = strtotime($row['slot']);
					$cost = self::costOf($eqLogic_id, $row['flow'], $ts, (float) $row['energy']);
					DB::Prepare('UPDATE electrack_energy SET cost=:cost WHERE source_id=:s AND flow=:f AND slot=:slot',
						array('cost' => $cost, 's' => $row['source_id'], 'f' => $row['flow'], 'slot' => $row['slot']), DB::FETCH_TYPE_ROW);
					$days[date('Y-m-d', $ts)] = true;
					$last = $row['slot'];
				}
				DB::commit();
			} catch (Throwable $e) {
				DB::rollBack();
				throw $e;
			}
			$done += count($rows);
			if (count($rows) < self::RECALC_BATCH) {
				unset($recalc[$eqLogic_id]);
			} else {
				// Reprise au pas suivant (tous les pas d'un même instant sont dans le lot ou après).
				$recalc[$eqLogic_id] = date('Y-m-d H:i:s', strtotime($last));
			}
		}
		// Une demande arrivée pendant ce lot (prix modifié, couleur Tempo) est conservée.
		$fresh = config::byKey('recalc', 'electrack', array());
		$fresh = is_array($fresh) ? $fresh : array();
		foreach ($started as $eqLogic_id => $from) {
			if (isset($fresh[$eqLogic_id]) && $fresh[$eqLogic_id] != $from) {
				continue;
			}
			if (isset($recalc[$eqLogic_id])) {
				$fresh[$eqLogic_id] = $recalc[$eqLogic_id];
			} else {
				unset($fresh[$eqLogic_id]);
			}
		}
		config::save('recalc', $fresh, 'electrack');
		foreach (array_keys($days) as $day) {
			electrackEnergy::rebuildDay($day);
		}
		foreach (array_unique(array_map(function ($day) {
			return substr($day, 0, 7) . '-01';
		}, array_keys($days))) as $month) {
			electrackEnergy::rebuildMonth($month);
		}
		if ($done > 0) {
			log::add('electrack', 'debug', 'Recalcul des coûts : ' . $done . ' pas');
		}
		return $done;
	}
}
