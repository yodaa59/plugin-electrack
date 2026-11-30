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
 * Assistant de première configuration : compteur général, appareils détectés, contrat.
 */
class electrackWizard {

	/* Noms qui désignent en général le compteur de toute la maison */
	const MAIN_PATTERN = '/linky|t[ée]l[ée]\s*info|teleinfo|compteur|ecodevice|enedis|edf|\btic\b/i';

	/* Données de l'assistant : appareils détectés, suggestion de compteur, historique disponible. */
	public static function data() {
		$devices = electrack::discover();
		$cmd_ids = array();
		foreach ($devices as $device) {
			foreach (array_merge($device['P'], $device['E']) as $cmd) {
				$cmd_ids[] = (int) $cmd['id'];
			}
		}
		$history = self::historyByCmd($cmd_ids);
		$best = null;
		$bestScore = 0;
		foreach ($devices as $index => &$device) {
			foreach (array('P', 'E') as $kind) {
				foreach ($device[$kind] as &$cmd) {
					$cmd['historyFrom'] = $history[$cmd['id']] ?? null;
				}
				unset($cmd);
			}
			if ($device['derived'] || $device['isEnable'] != 1) {
				continue;
			}
			// Valeur actuelle : l'utilisateur reconnaît son appareil sans connaître les commandes.
			foreach (array('P', 'E') as $kind) {
				foreach ($device[$kind] as &$cmd) {
					$object = cmd::byId($cmd['id']);
					$cmd['value'] = is_object($object) ? $object->execCmd() : null;
					$cmd['valueDate'] = is_object($object) ? $object->getValueDate() : null;
				}
				unset($cmd);
			}
			if ($device['used']) {
				continue;
			}
			$score = (count($device['E']) > 0 ? 2 : 0) + (count($device['P']) > 0 ? 1 : 0);
			if (preg_match(self::MAIN_PATTERN, $device['name'] . ' ' . $device['plugin'])) {
				$score += 4;
			}
			if ($score > $bestScore && $score >= 5) {
				$best = $device['eqLogic_id'];
				$bestScore = $score;
			}
		}
		unset($device);
		$objects = array();
		foreach (jeeObject::buildTree(null, false) as $object) {
			$objects[] = array('id' => $object->getId(), 'name' => str_repeat("\u{00a0}\u{00a0}", (int) $object->getConfiguration('parentNumber')) . $object->getName());
		}
		return array(
			'devices' => $devices,
			'suggestedMain' => $best,
			'tempoCmds' => self::tempoCandidates(),
			'objects' => $objects,
			'roles' => electrackSource::ROLES,
			'templates' => electrackContract::templates(),
			'tempoOnline' => electrackTempo::enabled(),
			'meters' => count(array_filter(eqLogic::byType('electrack'), function ($eqLogic) {
				return !$eqLogic->isLevel();
			})),
		);
	}

	/* Date de la plus ancienne valeur historisée par commande (tables history et historyArch). */
	private static function historyByCmd($_cmd_ids) {
		$result = array();
		if (count($_cmd_ids) == 0) {
			return $result;
		}
		$in = implode(',', array_map('intval', array_unique($_cmd_ids)));
		foreach (array('historyArch', 'history') as $table) {
			foreach (DB::Prepare('SELECT cmd_id, MIN(`datetime`) d FROM `' . $table . '` WHERE cmd_id IN (' . $in . ') GROUP BY cmd_id', array(), DB::FETCH_TYPE_ALL) as $row) {
				if (!isset($result[$row['cmd_id']]) || $row['d'] < $result[$row['cmd_id']]) {
					$result[$row['cmd_id']] = $row['d'];
				}
			}
		}
		return $result;
	}

	/* Commandes texte dont la valeur actuelle est une couleur Tempo reconnue. */
	public static function tempoCandidates() {
		$result = array();
		$rows = DB::Prepare('SELECT c.id FROM cmd c JOIN eqLogic e ON e.id=c.eqLogic_id
			WHERE c.type="info" AND c.subType="string" AND e.isEnable=1 AND e.eqType_name<>"electrack"
			AND (LOWER(c.name) REGEXP "tempo|couleur|ptec|tarif" OR LOWER(IFNULL(c.logicalId, "")) REGEXP "tempo|couleur|ptec|tarif")', array(), DB::FETCH_TYPE_ALL);
		foreach ($rows as $row) {
			$cmd = cmd::byId($row['id']);
			if (!is_object($cmd)) {
				continue;
			}
			// La couleur du lendemain n'est pas celle du jour.
			if (preg_match('/demain|tomorrow|j\+1/i', $cmd->getName() . ' ' . $cmd->getLogicalId())) {
				continue;
			}
			$color = electrackContract::normalizeColor($cmd->execCmd());
			if ($color !== null) {
				$result[] = array('id' => $cmd->getId(), 'human' => '#' . $cmd->getHumanName() . '#', 'color' => $color);
			}
		}
		return $result;
	}

	/*
	 * Crée le compteur, ses sources et son contrat. En cas d'erreur, rien n'est gardé.
	 * $_data : name, object_id, sources [{name, role, power_cmd_id, energy_cmd_id}],
	 * contract (null ou format de electrackContract::save), importHistory (bool).
	 */
	public static function create($_data) {
		$name = trim((string) ($_data['name'] ?? ''));
		if ($name === '') {
			throw new Exception(__('Donnez un nom au compteur', __FILE__));
		}
		$sources = $_data['sources'] ?? array();
		if (!is_array($sources) || count($sources) == 0) {
			throw new Exception(__('Choisissez au moins un appareil de mesure', __FILE__));
		}
		$objectId = (($_data['object_id'] ?? '') === '') ? null : $_data['object_id'];
		if ($objectId !== null && !is_object(jeeObject::byId($objectId))) {
			throw new Exception(__('Objet parent introuvable', __FILE__));
		}
		// Le contrat est vérifié avant toute création.
		$contract = $_data['contract'] ?? null;
		if (is_array($contract) && ($contract['kind'] ?? '') !== '') {
			if (!in_array($contract['kind'], electrackContract::KINDS)) {
				throw new Exception(__('Type de contrat inconnu', __FILE__));
			}
			if (!is_array($contract['tariffs'] ?? null) || count($contract['tariffs']) == 0) {
				throw new Exception(__('Saisissez les prix du contrat, ou choisissez « pas de contrat »', __FILE__));
			}
			foreach ($contract['tariffs'] as $tariff) {
				electrackContract::validateTariff($contract['kind'], $tariff, $tariff['start_date'] ?? '');
			}
		} else {
			$contract = null;
		}

		$meter = new electrack();
		$meter->setEqType_name('electrack');
		$meter->setName($name);
		$meter->setObject_id($objectId);
		$meter->setIsEnable(1);
		$meter->setIsVisible(1);
		$meter->setCategory('energy', 1);
		try {
			$meter->save();
			$list = array();
			foreach ($sources as $source) {
				$list[] = array(
					'name' => $source['name'] ?? '',
					'role' => $source['role'] ?? 'consumption',
					'power_cmd_id' => $source['power_cmd_id'] ?? '',
					'energy_cmd_id' => $source['energy_cmd_id'] ?? '',
					'isEnable' => 1,
					'invert' => 0,
				);
			}
			electrackSource::saveList($meter->getId(), $list);
			if ($contract !== null) {
				electrackContract::save($meter->getId(), $contract);
			}
			electrackLevel::ensureCommands($meter);
		} catch (Throwable $e) {
			if ($meter->getId() != '') {
				$meter->remove();
			}
			electrack::updateListener();
			throw new Exception($e->getMessage());
		}
		if (!empty($_data['tempoOnline']) && $contract !== null && $contract['kind'] == 'tempo' && !electrackTempo::enabled()) {
			try {
				electrackTempo::setEnabled(true);
			} catch (Throwable $e) {
				log::add('electrack', 'warning', $e->getMessage());
			}
		}
		if (!empty($_data['importHistory'])) {
			$ids = array();
			foreach (electrackSource::byEqLogicId($meter->getId()) as $source) {
				$cmd = $source->getCmd(($source->getEnergy_cmd_id() !== null) ? 'E' : 'P');
				if (is_object($cmd) && $cmd->getIsHistorized() == 1) {
					$ids[] = $source->getId();
				}
			}
			if (count($ids) > 0) {
				electrackHistory::requestAuto($ids);
			}
		}
		return $meter;
	}
}
