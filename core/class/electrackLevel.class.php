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
 * Classement des sources (emplacement, type, catégorie, groupe), totaux par niveau
 * sans double comptage, puissance actuelle et commandes pour le dashboard.
 */
class electrackLevel {

	const LEVELS = array('object', 'type', 'category', 'group');

	/* Types d'appareil fournis : clé => [nom, clé du parent] */
	const BUILTIN_TYPES = array(
		'appliance' => array('Électroménager', null),
		'fridge' => array('Réfrigérateur, congélateur', 'appliance'),
		'washing' => array('Lave-linge, sèche-linge', 'appliance'),
		'dishwasher' => array('Lave-vaisselle', 'appliance'),
		'cooking' => array('Cuisson (four, plaques)', 'appliance'),
		'heating' => array('Chauffage et climatisation', null),
		'heater' => array('Radiateurs', 'heating'),
		'heatpump' => array('Pompe à chaleur, climatisation', 'heating'),
		'waterheater' => array('Chauffe-eau', 'heating'),
		'it' => array('Informatique et réseau', null),
		'computer' => array('Ordinateurs', 'it'),
		'server' => array('Serveurs, box, réseau', 'it'),
		'multimedia' => array('Multimédia (TV, son)', null),
		'lighting' => array('Éclairage', null),
		'ev' => array('Recharge de véhicule', null),
		'outdoor' => array('Extérieur, piscine', null),
		'other' => array('Autre', null),
	);

	/* Commandes info du dashboard : logicalId => [nom, unité, compteurs seulement] */
	const COMMANDS = array(
		'power' => array('Puissance', 'W', false),
		'energy_day' => array('Énergie du jour', 'kWh', false),
		'energy_month' => array('Énergie du mois', 'kWh', false),
		'energy_year' => array('Énergie de l\'année', 'kWh', false),
		'unmeasured_day' => array('Non mesuré du jour', 'kWh', true),
		'cost_day' => array('Coût du jour', '€', 'contract'),
		'cost_month' => array('Coût du mois', '€', 'contract'),
		'cost_year' => array('Coût de l\'année', '€', 'contract'),
		'production_day' => array('Production du jour', 'kWh', 'production'),
		'export_day' => array('Injection du jour', 'kWh', 'production'),
		'autoconsumption_day' => array('Autoconsommation du jour', '%', 'production'),
		'selfsufficiency_day' => array('Autoproduction du jour', '%', 'production'),
		'battery_charge_day' => array('Charge batterie du jour', 'kWh', 'battery'),
		'battery_discharge_day' => array('Décharge batterie du jour', 'kWh', 'battery'),
		'tempo_today' => array('Couleur Tempo du jour', '', 'tempo'),
		'tempo_tomorrow' => array('Couleur Tempo de demain', '', 'tempo'),
	);

	/* Ce que possède un compteur : production, batterie. */
	public static function meterFeatures($_eqLogic) {
		$contract = electrackContract::byEqLogicId($_eqLogic->getId());
		$features = array('production' => false, 'battery' => false, 'contract' => $contract !== null, 'tempo' => $contract !== null && $contract['kind'] == 'tempo');
		foreach (electrackSource::byEqLogicId($_eqLogic->getId()) as $source) {
			if ($source->getRole() == 'production') {
				$features['production'] = true;
			}
			if (in_array($source->getRole(), array('battery', 'battery_charge', 'battery_discharge'))) {
				$features['battery'] = true;
			}
		}
		return $features;
	}

	/*     * ***********************Types et groupes*************************** */

	public static function seedTypes() {
		foreach (self::BUILTIN_TYPES as $key => $def) {
			$parent = null;
			if ($def[1] !== null) {
				$row = DB::Prepare('SELECT id FROM electrack_type WHERE builtin=:b', array('b' => $def[1]), DB::FETCH_TYPE_ROW);
				$parent = is_array($row) ? $row['id'] : null;
			}
			DB::Prepare('INSERT IGNORE INTO electrack_type (name, parent_id, builtin) VALUES (:name, :parent, :builtin)',
				array('name' => $def[0], 'parent' => $parent, 'builtin' => $key), DB::FETCH_TYPE_ROW);
		}
	}

	public static function addType($_name, $_parent_id = null) {
		$_name = trim((string) $_name);
		if ($_name == '') {
			throw new Exception(__('Le nom du type est obligatoire', __FILE__));
		}
		if ($_parent_id !== null && $_parent_id !== '' && !is_array(DB::Prepare('SELECT id FROM electrack_type WHERE id=:id', array('id' => $_parent_id), DB::FETCH_TYPE_ROW))) {
			throw new Exception(__('Type parent introuvable', __FILE__));
		}
		DB::Prepare('INSERT INTO electrack_type (name, parent_id) VALUES (:name, :parent)',
			array('name' => mb_substr($_name, 0, 127), 'parent' => ($_parent_id === '') ? null : $_parent_id), DB::FETCH_TYPE_ROW);
		return DB::Prepare('SELECT MAX(id) id FROM electrack_type', array(), DB::FETCH_TYPE_ROW)['id'];
	}

	/* Listes de choix : types, groupes, catégories et objets Jeedom. */
	public static function taxonomy() {
		$categories = array();
		foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
			$categories[$key] = $value['name'];
		}
		$objects = array();
		foreach (jeeObject::buildTree(null, false) as $object) {
			$objects[] = array('id' => $object->getId(), 'name' => $object->getName(), 'depth' => (int) $object->getConfiguration('parentNumber'));
		}
		return array(
			'types' => self::sortTree(DB::Prepare('SELECT id, name, parent_id, builtin FROM electrack_type', array(), DB::FETCH_TYPE_ALL)),
			'groups' => DB::Prepare('SELECT id, name FROM electrack_group ORDER BY name', array(), DB::FETCH_TYPE_ALL),
			'categories' => $categories,
			'objects' => $objects,
		);
	}

	/* Trie une liste [id, name, parent_id] en ordre d'arbre, avec la profondeur. */
	private static function sortTree($_rows, $_parent = null, $_depth = 0) {
		$result = array();
		$children = array_filter($_rows, function ($r) use ($_parent) {
			return $r['parent_id'] == $_parent;
		});
		usort($children, function ($a, $b) {
			if (($a['builtin'] ?? '') == 'other') return 1;
			if (($b['builtin'] ?? '') == 'other') return -1;
			return strnatcasecmp($a['name'], $b['name']);
		});
		foreach ($children as $child) {
			$child['depth'] = $_depth;
			$result[] = $child;
			$result = array_merge($result, self::sortTree($_rows, $child['id'], $_depth + 1));
		}
		return $result;
	}

	/*     * ***********************Totaux par niveau*************************** */

	/* Clés de classement d'une source pour un niveau (plusieurs pour un groupe). */
	public static function keysOf($_source, $_level) {
		switch ($_level) {
			case 'object':
				$key = $_source->getEffectiveObject_id();
				return ($key === null) ? array() : array($key);
			case 'type':
				return ($_source->getType_id() === null) ? array() : array($_source->getType_id());
			case 'category':
				$key = $_source->getEffectiveCategory();
				return ($key === null) ? array() : array($key);
			case 'group':
				return array_column(DB::Prepare('SELECT group_id FROM electrack_source_group WHERE source_id=:id',
					array('id' => $_source->getId()), DB::FETCH_TYPE_ALL), 'group_id');
		}
		return array();
	}

	/* Parent d'une clé dans la hiérarchie du niveau (objets et types), null sinon. */
	private static function parentKey($_level, $_key) {
		if ($_level == 'object') {
			$object = jeeObject::byId($_key);
			return (is_object($object) && $object->getFather_id() != '') ? $object->getFather_id() : null;
		}
		if ($_level == 'type') {
			$row = DB::Prepare('SELECT parent_id FROM electrack_type WHERE id=:id', array('id' => $_key), DB::FETCH_TYPE_ROW);
			return is_array($row) ? $row['parent_id'] : null;
		}
		return null;
	}

	private static function keyName($_level, $_key) {
		switch ($_level) {
			case 'object':
				$object = jeeObject::byId($_key);
				return is_object($object) ? $object->getName() : '#' . $_key;
			case 'type':
				$row = DB::Prepare('SELECT name FROM electrack_type WHERE id=:id', array('id' => $_key), DB::FETCH_TYPE_ROW);
				return is_array($row) ? $row['name'] : '#' . $_key;
			case 'category':
				$categories = jeedom::getConfiguration('eqLogic:category');
				return $categories[$_key]['name'] ?? $_key;
			case 'group':
				$row = DB::Prepare('SELECT name FROM electrack_group WHERE id=:id', array('id' => $_key), DB::FETCH_TYPE_ROW);
				return is_array($row) ? $row['name'] : '#' . $_key;
		}
		return $_key;
	}

	/*
	 * Valeur par source (énergie en Wh ou puissance en W) des sources de consommation,
	 * et valeur « propre » : la valeur moins celle des sources branchées dessus.
	 */
	private static function ownValues($_sources, $_values) {
		$own = array();
		foreach ($_sources as $source) {
			$own[$source->getId()] = $_values[$source->getId()] ?? 0;
		}
		foreach ($_sources as $source) {
			$parent = $source->getParent_id();
			if ($parent !== null && isset($own[$parent])) {
				$own[$parent] -= $_values[$source->getId()] ?? 0;
			}
		}
		return $own;
	}

	/*
	 * Répartition d'un niveau à partir de valeurs par source (Wh ou W).
	 * Partitions (emplacement, type, catégorie) : valeurs propres, remontées dans la hiérarchie.
	 * Groupes : valeurs totales, sans compter un membre dont un parent est déjà membre.
	 */
	public static function breakdownValues($_level, $_values) {
		$sources = array_filter(electrackSource::all(), function ($s) {
			return $s->getRole() == 'consumption';
		});
		$byId = array();
		foreach ($sources as $source) {
			$byId[$source->getId()] = $source;
		}
		$items = array();
		$unassigned = 0;
		$total = 0;
		$add = function ($key, $value, $direct) use (&$items, $_level) {
			$guard = 0;
			while ($key !== null && $guard++ < 50) {
				if (!isset($items[$key])) {
					$items[$key] = array('key' => $key, 'value' => 0, 'direct' => 0, 'parent' => self::parentKey($_level, $key));
				}
				$items[$key]['value'] += $value;
				if ($direct) {
					$items[$key]['direct'] += $value;
					$direct = false;
				}
				$key = $items[$key]['parent'];
			}
		};

		if ($_level == 'group') {
			$memberships = array();
			foreach ($sources as $source) {
				$memberships[$source->getId()] = self::keysOf($source, 'group');
				if ($source->getParent_id() === null || !isset($byId[$source->getParent_id()])) {
					$total += $_values[$source->getId()] ?? 0;
				}
			}
			foreach ($sources as $source) {
				foreach ($memberships[$source->getId()] as $group) {
					// Un parent déjà membre du groupe compte déjà cette source.
					$parent = $source->getParent_id();
					$counted = false;
					for ($i = 0; $parent !== null && isset($byId[$parent]) && $i < 50; $i++) {
						if (in_array($group, $memberships[$parent])) {
							$counted = true;
							break;
						}
						$parent = $byId[$parent]->getParent_id();
					}
					if (!$counted) {
						$add($group, $_values[$source->getId()] ?? 0, true);
					}
				}
			}
		} else {
			foreach (self::ownValues($sources, $_values) as $source_id => $value) {
				$total += $value;
				$keys = self::keysOf($byId[$source_id], $_level);
				if (count($keys) == 0) {
					$unassigned += $value;
				} else {
					$add($keys[0], $value, true);
				}
			}
		}
		foreach ($items as &$item) {
			$item['name'] = self::keyName($_level, $item['key']);
		}
		unset($item);
		return array('items' => self::sortItems($items), 'unassigned' => $unassigned, 'total' => $total);
	}

	/* Ordre d'arbre, les plus gros en premier à chaque niveau. */
	private static function sortItems($_items, $_parent = null, $_depth = 0) {
		$result = array();
		$children = array_filter($_items, function ($i) use ($_parent, $_items) {
			$parent = (isset($i['parent']) && isset($_items[$i['parent']])) ? $i['parent'] : null;
			return $parent == $_parent;
		});
		usort($children, function ($a, $b) {
			return $b['value'] <=> $a['value'];
		});
		foreach ($children as $child) {
			$child['depth'] = $_depth;
			$result[] = $child;
			$result = array_merge($result, self::sortItems($_items, $child['key'], $_depth + 1));
		}
		return $result;
	}

	/* Énergie de consommation (Wh) par source sur [$_from, $_to[ (dates Y-m-d). */
	public static function energyBySource($_from, $_to, $_column = 'energy') {
		$column = ($_column == 'cost') ? 'cost' : 'energy';
		$rows = DB::Prepare('SELECT source_id, SUM(' . $column . ') e FROM electrack_day WHERE flow="consumption" AND day >= :from AND day < :to GROUP BY source_id',
			array('from' => $_from, 'to' => $_to), DB::FETCH_TYPE_ALL);
		$result = array();
		foreach ($rows as $row) {
			$result[$row['source_id']] = (float) $row['e'];
		}
		return $result;
	}

	public static function breakdown($_level, $_from, $_to) {
		if (!in_array($_level, self::LEVELS)) {
			throw new Exception(__('Niveau inconnu', __FILE__));
		}
		$result = self::breakdownValues($_level, self::energyBySource($_from, $_to));
		$costs = self::indexItems(self::breakdownValues($_level, self::energyBySource($_from, $_to, 'cost')));
		foreach ($result['items'] as &$item) {
			$item['cost'] = $costs[$item['key']] ?? null;
		}
		unset($item);
		$result['level'] = $_level;
		// Non mesuré des compteurs généraux : hors classement.
		$result['meterUnmeasured'] = 0;
		foreach (eqLogic::byType('electrack') as $meter) {
			if ($meter->getConfiguration('level') != '') {
				continue;
			}
			$tree = electrackEnergy::tree($meter, $_from, $_to);
			$result['meterUnmeasured'] += (float) ($tree['unmeasured'] ?? 0);
		}
		$result['levelEqLogics'] = array();
		foreach (eqLogic::byType('electrack') as $eqLogic) {
			if ($eqLogic->getConfiguration('level') == $_level) {
				$result['levelEqLogics'][$eqLogic->getConfiguration('level_key')] = $eqLogic->getId();
			}
		}
		return $result;
	}

	/*     * ***********************Puissance actuelle*************************** */

	/*
	 * Puissance actuelle par source et par flux (W). Avec une commande de puissance : sa valeur si
	 * elle est récente, 0 au-delà du trou maximal (comme pour le calcul de l'énergie). Sans commande
	 * de puissance (index seul) : puissance moyenne du dernier pas de 30 minutes (cache du cron5).
	 */
	public static function currentFlows() {
		$sources = electrackSource::all(true);
		$cmdIds = array();
		foreach ($sources as $source) {
			if ($source->getPower_cmd_id() !== null) {
				$cmdIds[] = $source->getPower_cmd_id();
			}
		}
		$cmds = array();
		if (count($cmdIds) > 0) {
			foreach (cmd::byIds($cmdIds) as $cmd) {
				$cmds[$cmd->getId()] = $cmd;
			}
		}
		$slotPower = cache::byKey('electrack::slotPower')->getValue(array());
		$result = array();
		foreach ($sources as $source) {
			$flows = electrackEnergy::FLOWS[$source->getRole()] ?? array('consumption', null);
			$maxGap = ($source->getMax_gap() !== null) ? (int) $source->getMax_gap() : (int) electrack::getParam('defaultMaxGap');
			$cmd = $cmds[$source->getPower_cmd_id()] ?? null;
			$flowValues = array_fill_keys(array_filter($flows), 0);
			if (is_object($cmd)) {
				$value = $cmd->execCmd();
				$age = time() - strtotime($cmd->getCollectDate());
				if (is_numeric($value) && $age <= $maxGap) {
					$value = $value * electrackSource::unitFactor($cmd->getUnite()) * (($source->getInvert() == 1) ? -1 : 1);
					if ($value >= 0) {
						$flowValues[$flows[0]] = $value;
					} elseif ($flows[1] !== null) {
						$flowValues[$flows[1]] = -$value;
					}
				}
			} else {
				foreach ($slotPower[$source->getId()] ?? array() as $flow => $value) {
					$flowValues[$flow] = $value;
				}
			}
			$result[$source->getId()] = $flowValues;
		}
		return $result;
	}

	/* Puissance moyenne du dernier pas calculé, par source et par flux (appelé par le cron5). */
	public static function cacheSlotPower() {
		$rows = DB::Prepare('SELECT e.source_id, e.flow, e.energy FROM electrack_energy e
			JOIN (SELECT source_id, flow, MAX(slot) slot FROM electrack_energy WHERE slot >= :since GROUP BY source_id, flow) last
			ON last.source_id=e.source_id AND last.flow=e.flow AND last.slot=e.slot',
			array('since' => date('Y-m-d H:i:s', time() - 3 * 3600)), DB::FETCH_TYPE_ALL);
		$result = array();
		foreach ($rows as $row) {
			$result[$row['source_id']][$row['flow']] = round((float) $row['energy'] * 3600 / electrackEnergy::SLOT);
		}
		cache::set('electrack::slotPower', $result);
	}

	/* Puissance de consommation d'un compteur : soutirage + production + décharge − injection − charge. */
	public static function meterPower($_meter, $_flows) {
		$site = false;
		$sum = 0;
		$measured = 0;
		foreach (electrackSource::byEqLogicId($_meter->getId()) as $source) {
			$flows = $_flows[$source->getId()] ?? array();
			if ($source->getRole() == 'consumption') {
				if ($source->getParent_id() === null) {
					$measured += $flows['consumption'] ?? 0;
				}
				continue;
			}
			$site = true;
			$sum += ($flows['grid_import'] ?? 0) + ($flows['production'] ?? 0) + ($flows['battery_discharge'] ?? 0)
				- ($flows['grid_export'] ?? 0) - ($flows['battery_charge'] ?? 0);
		}
		return $site ? $sum : $measured;
	}

	/*     * ***********************Dashboard*************************** */

	/* Crée les commandes info du dashboard d'un équipement electrack. */
	public static function ensureCommands($_eqLogic) {
		$isMeter = ($_eqLogic->getConfiguration('level') == '');
		// Les équipements de niveau ont un coût dès qu'un compteur a un contrat.
		$features = $isMeter ? self::meterFeatures($_eqLogic) : array('contract' => is_array(DB::Prepare('SELECT 1 FROM electrack_contract LIMIT 1', array(), DB::FETCH_TYPE_ROW)));
		$order = 0;
		foreach (self::COMMANDS as $logicalId => $def) {
			// true = compteurs seulement ; 'production' / 'battery' = compteurs qui en ont.
			$wanted = ($def[2] === false) || ($def[2] === true && $isMeter) || (is_string($def[2]) && !empty($features[$def[2]]));
			if (!$wanted) {
				$cmd = $_eqLogic->getCmd('info', $logicalId);
				if (is_object($cmd)) {
					$cmd->remove();
				}
				continue;
			}
			$cmd = $_eqLogic->getCmd('info', $logicalId);
			if (!is_object($cmd)) {
				$cmd = new electrackCmd();
				$cmd->setEqLogic_id($_eqLogic->getId());
				$cmd->setLogicalId($logicalId);
				$cmd->setType('info');
				$cmd->setSubType(($def[1] === '') ? 'string' : 'numeric');
				$cmd->setName(__($def[0], __FILE__));
				$cmd->setUnite($def[1]);
				$cmd->setIsHistorized(($def[1] === '') ? 0 : 1);
				$cmd->setOrder($order);
				$cmd->setConfiguration('historizeRound', ($def[1] == 'kWh') ? 3 : ((in_array($def[1], array('%', '€'))) ? 2 : 0));
				if ($logicalId == 'power') {
					$cmd->setGeneric_type('POWER');
				} elseif ($logicalId == 'energy_day') {
					$cmd->setGeneric_type('DAILY_CONSUMPTION');
				}
				$cmd->save();
			}
			$order++;
		}
	}

	/* Créé à la demande : un équipement pour une pièce, un groupe, un type ou une catégorie. */
	public static function createLevelEqLogic($_level, $_key) {
		if (!in_array($_level, self::LEVELS)) {
			throw new Exception(__('Niveau inconnu', __FILE__));
		}
		$exists = array(
			'object' => function ($k) { return is_object(jeeObject::byId($k)); },
			'type' => function ($k) { return is_array(DB::Prepare('SELECT id FROM electrack_type WHERE id=:id', array('id' => $k), DB::FETCH_TYPE_ROW)); },
			'category' => function ($k) { return isset(jeedom::getConfiguration('eqLogic:category')[$k]); },
			'group' => function ($k) { return is_array(DB::Prepare('SELECT id FROM electrack_group WHERE id=:id', array('id' => $k), DB::FETCH_TYPE_ROW)); },
		);
		if (!$exists[$_level]($_key)) {
			throw new Exception(__('Pièce, type, catégorie ou groupe introuvable', __FILE__));
		}
		foreach (eqLogic::byType('electrack') as $eqLogic) {
			if ($eqLogic->getConfiguration('level') == $_level && $eqLogic->getConfiguration('level_key') == $_key) {
				return $eqLogic;
			}
		}
		$eqLogic = new electrack();
		$eqLogic->setEqType_name('electrack');
		$eqLogic->setName(self::keyName($_level, $_key));
		$eqLogic->setConfiguration('level', $_level);
		$eqLogic->setConfiguration('level_key', $_key);
		if ($_level == 'object') {
			$eqLogic->setObject_id($_key);
		}
		$eqLogic->setIsEnable(1);
		$eqLogic->setIsVisible(1);
		$eqLogic->save();
		self::updateEnergyCommands();
		self::updatePowerCommands();
		return $eqLogic;
	}

	/*     * ***********************Groupes créés depuis l'accueil*************************** */

	/* Appareils des compteurs à cocher pour un groupe, avec leur puissance actuelle. */
	public static function groupChoices($_group_id = null) {
		$members = array();
		if ($_group_id !== null && $_group_id !== '') {
			$members = array_column(DB::Prepare('SELECT source_id FROM electrack_source_group WHERE group_id=:id',
				array('id' => $_group_id), DB::FETCH_TYPE_ALL), 'source_id');
		}
		$flows = self::currentFlows();
		$result = array();
		foreach (eqLogic::byType('electrack') as $meter) {
			if ($meter->isLevel()) {
				continue;
			}
			$sources = array();
			foreach (electrackSource::byEqLogicId($meter->getId()) as $source) {
				if ($source->getRole() != 'consumption') {
					continue;
				}
				$sources[] = array(
					'id' => $source->getId(),
					'name' => $source->getDisplayName(),
					'parent_id' => $source->getParent_id(),
					'power' => ($source->getIsEnable() == 1 && $source->getPower_cmd_id() !== null) ? ($flows[$source->getId()]['consumption'] ?? null) : null,
					'checked' => in_array($source->getId(), $members),
				);
			}
			if (count($sources) > 0) {
				$result[] = array('id' => $meter->getId(), 'name' => $meter->getName(), 'sources' => $sources);
			}
		}
		return $result;
	}

	/* Crée un groupe et son équipement pour le dashboard. */
	public static function createGroup($_name, $_source_ids) {
		$name = mb_substr(trim((string) $_name), 0, 127);
		if ($name === '') {
			throw new Exception(__('Donnez un nom au groupe', __FILE__));
		}
		if (is_array(DB::Prepare('SELECT id FROM electrack_group WHERE name=:name', array('name' => $name), DB::FETCH_TYPE_ROW))) {
			throw new Exception(__('Un groupe porte déjà ce nom', __FILE__));
		}
		if (!is_array($_source_ids) || count($_source_ids) == 0) {
			throw new Exception(__('Cochez au moins un appareil', __FILE__));
		}
		DB::Prepare('INSERT INTO electrack_group (name) VALUES (:name)', array('name' => $name), DB::FETCH_TYPE_ROW);
		$group_id = DB::Prepare('SELECT id FROM electrack_group WHERE name=:name', array('name' => $name), DB::FETCH_TYPE_ROW)['id'];
		try {
			self::setGroupMembers($group_id, $_source_ids, false);
			return self::createLevelEqLogic('group', $group_id);
		} catch (Throwable $e) {
			self::removeGroup($group_id);
			throw new Exception($e->getMessage());
		}
	}

	/* Remplace les appareils d'un groupe (seulement des consommations). */
	public static function setGroupMembers($_group_id, $_source_ids, $_update = true) {
		if (!is_array(DB::Prepare('SELECT id FROM electrack_group WHERE id=:id', array('id' => $_group_id), DB::FETCH_TYPE_ROW))) {
			throw new Exception(__('Groupe introuvable', __FILE__));
		}
		DB::Prepare('DELETE FROM electrack_source_group WHERE group_id=:id', array('id' => $_group_id), DB::FETCH_TYPE_ROW);
		foreach (array_unique(array_map('intval', is_array($_source_ids) ? $_source_ids : array())) as $source_id) {
			$source = electrackSource::byId($source_id);
			if (!is_object($source) || $source->getRole() != 'consumption') {
				continue;
			}
			DB::Prepare('INSERT IGNORE INTO electrack_source_group (source_id, group_id) VALUES (:source, :group)',
				array('source' => $source_id, 'group' => $_group_id), DB::FETCH_TYPE_ROW);
		}
		if ($_update) {
			self::updateEnergyCommands();
			self::updatePowerCommands();
		}
	}

	/* Le nom du groupe suit celui de son équipement (s'il n'est pas déjà pris). */
	public static function syncGroupName($_eqLogic) {
		if ($_eqLogic->getConfiguration('level') != 'group') {
			return;
		}
		$name = mb_substr(trim($_eqLogic->getName()), 0, 127);
		$other = DB::Prepare('SELECT id FROM electrack_group WHERE name=:name', array('name' => $name), DB::FETCH_TYPE_ROW);
		if ($name !== '' && !is_array($other)) {
			DB::Prepare('UPDATE electrack_group SET name=:name WHERE id=:id', array('name' => $name, 'id' => $_eqLogic->getConfiguration('level_key')), DB::FETCH_TYPE_ROW);
		}
	}

	/* Supprimer l'équipement d'un groupe supprime le groupe. */
	public static function removeGroup($_group_id) {
		DB::Prepare('DELETE FROM electrack_source_group WHERE group_id=:id', array('id' => $_group_id), DB::FETCH_TYPE_ROW);
		DB::Prepare('DELETE FROM electrack_group WHERE id=:id', array('id' => $_group_id), DB::FETCH_TYPE_ROW);
	}

	/* Met à jour les puissances (chaque minute, sans écriture en base hors commandes). */
	public static function updatePowerCommands() {
		$eqLogics = eqLogic::byType('electrack', true);
		if (count($eqLogics) == 0) {
			return;
		}
		$flows = self::currentFlows();
		$consumption = array();
		foreach ($flows as $source_id => $values) {
			if (isset($values['consumption'])) {
				$consumption[$source_id] = $values['consumption'];
			}
		}
		$levels = array();
		foreach ($eqLogics as $eqLogic) {
			$level = $eqLogic->getConfiguration('level');
			if ($level == '') {
				$eqLogic->checkAndUpdateCmd('power', round(self::meterPower($eqLogic, $flows)));
				continue;
			}
			if (!isset($levels[$level])) {
				$levels[$level] = self::indexItems(self::breakdownValues($level, $consumption));
			}
			$eqLogic->checkAndUpdateCmd('power', round($levels[$level][$eqLogic->getConfiguration('level_key')] ?? 0));
		}
	}

	/* Met à jour les énergies du jour, du mois et de l'année (cron5). */
	public static function updateEnergyCommands() {
		$eqLogics = eqLogic::byType('electrack', true);
		if (count($eqLogics) == 0) {
			return;
		}
		$periods = array(
			'energy_day' => array(date('Y-m-d'), date('Y-m-d', strtotime('tomorrow'))),
			'energy_month' => array(date('Y-m-01'), date('Y-m-d', strtotime('tomorrow'))),
			'energy_year' => array(date('Y-01-01'), date('Y-m-d', strtotime('tomorrow'))),
		);
		$costIds = array('energy_day' => 'cost_day', 'energy_month' => 'cost_month', 'energy_year' => 'cost_year');
		$levels = array();
		foreach ($eqLogics as $eqLogic) {
			$level = $eqLogic->getConfiguration('level');
			foreach ($periods as $logicalId => $period) {
				if ($level == '') {
					$tree = electrackEnergy::tree($eqLogic, $period[0], $period[1]);
					$value = ($tree['consumption'] !== null) ? $tree['consumption'] : $tree['measured'];
					$eqLogic->checkAndUpdateCmd($logicalId, round($value / 1000, 3));
					if ($tree['cost'] !== null) {
						// Avec compteur réseau : coût total abonnement compris ; sinon somme des appareils.
						$cost = ($tree['cost']['total'] !== null) ? $tree['cost']['total']
							: array_sum(array_map(function ($n) {
								return (float) $n['cost'];
							}, $tree['children'])) + $tree['cost']['subscription'];
						$eqLogic->checkAndUpdateCmd($costIds[$logicalId], round($cost, 2));
					}
					if ($logicalId == 'energy_day') {
						$eqLogic->checkAndUpdateCmd('unmeasured_day', round(($tree['unmeasured'] ?? 0) / 1000, 3));
						if ($tree['indicators'] !== null) {
							$eqLogic->checkAndUpdateCmd('production_day', round($tree['indicators']['production'] / 1000, 3));
							$eqLogic->checkAndUpdateCmd('export_day', round($tree['indicators']['export'] / 1000, 3));
							$eqLogic->checkAndUpdateCmd('autoconsumption_day', $tree['indicators']['autoconsumption'] ?? 0);
							$eqLogic->checkAndUpdateCmd('selfsufficiency_day', $tree['indicators']['selfsufficiency'] ?? 0);
						}
						if ($tree['balance']['battery_charge'] !== null || $tree['balance']['battery_discharge'] !== null) {
							$eqLogic->checkAndUpdateCmd('battery_charge_day', round(($tree['balance']['battery_charge'] ?? 0) / 1000, 3));
							$eqLogic->checkAndUpdateCmd('battery_discharge_day', round(($tree['balance']['battery_discharge'] ?? 0) / 1000, 3));
						}
					}
					continue;
				}
				if (!isset($levels[$level][$logicalId])) {
					$levels[$level][$logicalId] = self::indexItems(self::breakdownValues($level, self::energyBySource($period[0], $period[1])));
				}
				$eqLogic->checkAndUpdateCmd($logicalId, round(($levels[$level][$logicalId][$eqLogic->getConfiguration('level_key')] ?? 0) / 1000, 3));
				if (!isset($levels[$level][$costIds[$logicalId]])) {
					$levels[$level][$costIds[$logicalId]] = self::indexItems(self::breakdownValues($level, self::energyBySource($period[0], $period[1], 'cost')));
				}
				$eqLogic->checkAndUpdateCmd($costIds[$logicalId], round($levels[$level][$costIds[$logicalId]][$eqLogic->getConfiguration('level_key')] ?? 0, 2));
			}
		}
	}

	private static function indexItems($_breakdown) {
		$result = array();
		foreach ($_breakdown['items'] as $item) {
			$result[$item['key']] = $item['value'];
		}
		return $result;
	}
}
