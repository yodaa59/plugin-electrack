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
 * Source de mesure : une commande d'index et/ou une commande de puissance,
 * rattachée à un compteur général (équipement electrack).
 */
class electrackSource {

	/* Rôles : les rôles signés produisent deux flux (positif / négatif). */
	const ROLES = array(
		'consumption' => array('signed' => false, 'name' => 'Consommation d\'un appareil ou d\'un circuit'),
		'grid_import' => array('signed' => false, 'name' => 'Électricité achetée au réseau'),
		'grid_export' => array('signed' => false, 'name' => 'Électricité renvoyée au réseau'),
		'grid' => array('signed' => true, 'name' => 'Réseau, valeur signée (+ achat / − renvoi)'),
		'production' => array('signed' => false, 'name' => 'Ce que je produis'),
		'battery_charge' => array('signed' => false, 'name' => 'Charge de la batterie'),
		'battery_discharge' => array('signed' => false, 'name' => 'Décharge de la batterie'),
		'battery' => array('signed' => true, 'name' => 'Batterie, valeur signée (+ décharge / − charge)'),
	);

	/* Mesures brutes : statut */
	const STATUS_OK = 0;
	const STATUS_ABERRANT = 1;
	const STATUS_RESET = 2;

	/*     * *************************Attributs****************************** */

	protected $id;
	protected $eqLogic_id;
	protected $parent_id;
	protected $name;
	protected $role = 'consumption';
	protected $energy_cmd_id;
	protected $power_cmd_id;
	protected $invert = 0;
	protected $max_gap;
	protected $max_power;
	protected $isEnable = 1;
	protected $type_id;
	protected $category;
	protected $object_id;
	protected $_changed = false;

	/*     * ***********************Méthodes statiques*************************** */

	public static function byId($_id) {
		$sql = 'SELECT ' . DB::buildField(__CLASS__) . ' FROM electrack_source WHERE id=:id';
		return DB::Prepare($sql, array('id' => $_id), DB::FETCH_TYPE_ROW, PDO::FETCH_CLASS, __CLASS__);
	}

	public static function byEqLogicId($_eqLogic_id) {
		$sql = 'SELECT ' . DB::buildField(__CLASS__) . ' FROM electrack_source WHERE eqLogic_id=:eqLogic_id ORDER BY id';
		return DB::Prepare($sql, array('eqLogic_id' => $_eqLogic_id), DB::FETCH_TYPE_ALL, PDO::FETCH_CLASS, __CLASS__);
	}

	public static function all($_onlyEnable = false) {
		$sql = 'SELECT ' . DB::buildField(__CLASS__) . ' FROM electrack_source';
		if ($_onlyEnable) {
			$sql .= ' WHERE isEnable=1';
		}
		return DB::Prepare($sql . ' ORDER BY id', array(), DB::FETCH_TYPE_ALL, PDO::FETCH_CLASS, __CLASS__);
	}

	/* Enregistre une liste de sources d'un compteur (formulaire Sources ou assistant). Sans transaction. */
	public static function saveList($_eqLogic_id, $_sources) {
		foreach ($_sources as $data) {
			$source = (isset($data['id']) && $data['id'] != '') ? self::byId($data['id']) : new self();
			if (!is_object($source) || ($source->getId() != '' && $source->getEqLogic_id() != $_eqLogic_id)) {
				throw new Exception(__('Appareil introuvable', __FILE__));
			}
			$source->setEqLogic_id($_eqLogic_id);
			foreach (array('name', 'role', 'parent_id', 'max_gap', 'max_power', 'type_id', 'category', 'object_id') as $field) {
				if (isset($data[$field])) {
					$source->{'set' . ucfirst($field)}(trim((string) $data[$field]));
				}
			}
			foreach (array('energy_cmd_id', 'power_cmd_id') as $field) {
				if (isset($data[$field])) {
					// Accepte « #123# » ou le nom lisible « #[Objet][Équipement][Commande]# »
					$source->{'set' . ucfirst($field)}(trim(str_replace('#', '', cmd::humanReadableToCmd(trim((string) $data[$field])))));
				}
			}
			// Une inversion demandée et pas encore faite garde sa valeur (voir electrackHints).
			$pending = electrackHints::pendingInverts();
			foreach (array('invert', 'isEnable') as $field) {
				if ($field == 'invert' && $source->getId() != '' && isset($pending[$source->getId()])) {
					continue;
				}
				if (isset($data[$field])) {
					$source->{'set' . ucfirst($field)}(($data[$field] == 1) ? 1 : 0);
				}
			}
			$source->save();
			if (isset($data['groups'])) {
				$source->setGroupNames(explode(',', (string) $data['groups']));
			}
		}
	}

	public static function isSignedRole($_role) {
		return isset(self::ROLES[$_role]) && self::ROLES[$_role]['signed'];
	}

	/*
	 * Classe une suite d'index [ts, valeur] (triée) à partir de la référence ($_baseTs, $_baseValue).
	 * Un recul ou un saut impossible n'est pas tranché seul : la valeur suivante décide.
	 * - elle reprend l'ancienne série : la valeur était parasite (ex. index à 0 une minute) -> aberrante ;
	 * - elle prolonge la nouvelle : remise à zéro ou changement de compteur -> nouvelle référence ;
	 * - pas encore de valeur suivante : la valeur reste en attente (retournée dans 'pending').
	 * Retourne array('rows' => [[ts, valeur, statut]], 'pending' => [ts, valeur] ou null).
	 */
	public static function classifyIndex($_points, $_baseTs, $_baseValue, $_maxPower) {
		$plausible = function ($fromTs, $fromValue, $ts, $value) use ($_maxPower) {
			return $value >= $fromValue - 0.5 && ($ts <= $fromTs || ($value - $fromValue) * 3600 / ($ts - $fromTs) <= $_maxPower);
		};
		$rows = array();
		$pending = null;
		$n = count($_points);
		for ($i = 0; $i < $n; $i++) {
			list($ts, $value) = $_points[$i];
			if ($_baseTs === null) {
				$rows[] = array($ts, $value, self::STATUS_OK);
				$_baseTs = $ts;
				$_baseValue = $value;
				continue;
			}
			if ($ts <= $_baseTs) {
				continue;
			}
			if ($plausible($_baseTs, $_baseValue, $ts, $value)) {
				$rows[] = array($ts, $value, self::STATUS_OK);
				$_baseTs = $ts;
				$_baseValue = $value;
				continue;
			}
			if ($i + 1 >= $n) {
				$pending = array($ts, $value);
				break;
			}
			list($nextTs, $nextValue) = $_points[$i + 1];
			if (!$plausible($_baseTs, $_baseValue, $nextTs, $nextValue) && $plausible($ts, $value, $nextTs, $nextValue)) {
				$rows[] = array($ts, $value, self::STATUS_RESET);
				$_baseTs = $ts;
				$_baseValue = $value;
			} else {
				$rows[] = array($ts, $value, self::STATUS_ABERRANT);
			}
		}
		return array('rows' => $rows, 'pending' => $pending);
	}

	/* Facteur de conversion d'une unité Jeedom vers W (puissance) ou Wh (énergie). */
	public static function unitFactor($_unit) {
		switch (strtolower(trim((string) $_unit))) {
			case 'kw':
			case 'kwh':
				return 1000;
			default:
				return 1;
		}
	}

	/*     * *********************Méthodes d'instance************************* */

	public function getTableName() {
		return 'electrack_source';
	}

	public function preSave() {
		if (!isset(self::ROLES[$this->getRole()])) {
			throw new Exception(__('Rôle de source inconnu :', __FILE__) . ' ' . $this->getRole());
		}
		if (!is_object(eqLogic::byId($this->getEqLogic_id()))) {
			throw new Exception(__('Compteur introuvable', __FILE__));
		}
		if ($this->getEnergy_cmd_id() == '' && $this->getPower_cmd_id() == '') {
			throw new Exception(__('Choisissez pour chaque appareil une mesure de puissance ou un compteur de kWh', __FILE__));
		}
		foreach (array('energy_cmd_id', 'power_cmd_id', 'parent_id', 'max_gap', 'max_power', 'type_id', 'category', 'object_id') as $field) {
			if ($this->$field === '') {
				$this->$field = null;
			}
		}
		foreach (array($this->getEnergy_cmd_id(), $this->getPower_cmd_id()) as $cmd_id) {
			if ($cmd_id === null) {
				continue;
			}
			$cmd = cmd::byId($cmd_id);
			if (!is_object($cmd) || $cmd->getType() != 'info' || $cmd->getSubType() != 'numeric') {
				throw new Exception(__('Mesure invalide : choisissez une commande info numérique (W, kW, Wh ou kWh) :', __FILE__) . ' ' . (is_object($cmd) ? $cmd->getHumanName() : $cmd_id));
			}
		}
		if ($this->getCategory() !== null && !isset(jeedom::getConfiguration('eqLogic:category')[$this->getCategory()])) {
			throw new Exception(__('Catégorie inconnue :', __FILE__) . ' ' . $this->getCategory());
		}
		if ($this->getObject_id() !== null && !is_object(jeeObject::byId($this->getObject_id()))) {
			throw new Exception(__('Pièce introuvable', __FILE__));
		}
		if ($this->getType_id() !== null && !is_array(DB::Prepare('SELECT id FROM electrack_type WHERE id=:id', array('id' => $this->getType_id()), DB::FETCH_TYPE_ROW))) {
			throw new Exception(__('Type d\'appareil introuvable', __FILE__));
		}
		if ($this->getParent_id() !== null) {
			if ($this->getParent_id() == $this->getId()) {
				throw new Exception(__('Un appareil ne peut pas être branché sur lui-même', __FILE__));
			}
			$parent = self::byId($this->getParent_id());
			if (!is_object($parent) || $parent->getEqLogic_id() != $this->getEqLogic_id()) {
				throw new Exception(__('Un appareil ne peut être branché que sur un appareil du même compteur', __FILE__));
			}
			// Pas de boucle : en remontant les parents, on ne doit jamais retomber sur cette source.
			for ($i = 0; is_object($parent) && $i < 100; $i++) {
				if ($this->getId() !== null && $parent->getId() == $this->getId()) {
					throw new Exception(__('Branchement impossible : un appareil ne peut pas être branché sur un appareil qui dépend de lui', __FILE__));
				}
				$parent = ($parent->getParent_id() === null) ? null : self::byId($parent->getParent_id());
			}
		}
	}

	public function save() {
		DB::save($this);
		electrack::updateListener();
		return $this;
	}

	public function remove() {
		DB::Prepare('UPDATE electrack_source SET parent_id=NULL WHERE parent_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
		DB::Prepare('DELETE FROM electrack_raw WHERE source_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
		electrackEnergy::removeSource($this->getId());
		DB::Prepare('DELETE FROM electrack_source_group WHERE source_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
		DB::remove($this);
		electrack::updateListener();
	}

	public function getCmd($_kind) {
		$cmd_id = ($_kind == 'E') ? $this->getEnergy_cmd_id() : $this->getPower_cmd_id();
		return ($cmd_id === null) ? null : cmd::byId($cmd_id);
	}

	/* Équipement Jeedom qui porte la commande (puissance de préférence). */
	public function getSourceEqLogic() {
		foreach (array('P', 'E') as $kind) {
			$cmd = $this->getCmd($kind);
			if (is_object($cmd)) {
				return $cmd->getEqLogic();
			}
		}
		return null;
	}

	/* Emplacement : objet choisi, sinon objet Jeedom de l'équipement. */
	public function getEffectiveObject_id() {
		if ($this->getObject_id() !== null) {
			return $this->getObject_id();
		}
		$eqLogic = $this->getSourceEqLogic();
		return is_object($eqLogic) ? $eqLogic->getObject_id() : null;
	}

	/* Catégories Jeedom cochées sur l'équipement de la commande. */
	public function getJeedomCategories() {
		$eqLogic = $this->getSourceEqLogic();
		if (!is_object($eqLogic)) {
			return array();
		}
		$categories = array();
		foreach ($eqLogic->getCategory() as $key => $value) {
			if ($value == 1) {
				$categories[] = $key;
			}
		}
		return $categories;
	}

	/* Catégorie : celle choisie, sinon la catégorie Jeedom si elle est unique. */
	public function getEffectiveCategory() {
		if ($this->getCategory() !== null) {
			return $this->getCategory();
		}
		$categories = $this->getJeedomCategories();
		return (count($categories) == 1) ? $categories[0] : null;
	}

	public function getGroupNames() {
		$rows = DB::Prepare('SELECT g.name FROM electrack_group g JOIN electrack_source_group sg ON sg.group_id=g.id WHERE sg.source_id=:id ORDER BY g.name',
			array('id' => $this->getId()), DB::FETCH_TYPE_ALL);
		return array_column($rows, 'name');
	}

	/* Remplace les groupes de la source ; les groupes inconnus sont créés. */
	public function setGroupNames($_names) {
		DB::Prepare('DELETE FROM electrack_source_group WHERE source_id=:id', array('id' => $this->getId()), DB::FETCH_TYPE_ROW);
		foreach (array_unique(array_filter(array_map('trim', $_names))) as $name) {
			$name = mb_substr($name, 0, 127);
			DB::Prepare('INSERT IGNORE INTO electrack_group (name) VALUES (:name)', array('name' => $name), DB::FETCH_TYPE_ROW);
			$group = DB::Prepare('SELECT id FROM electrack_group WHERE name=:name', array('name' => $name), DB::FETCH_TYPE_ROW);
			DB::Prepare('INSERT IGNORE INTO electrack_source_group (source_id, group_id) VALUES (:source, :group)',
				array('source' => $this->getId(), 'group' => $group['id']), DB::FETCH_TYPE_ROW);
		}
	}

	/* Nom affiché : nom saisi, sinon nom de l'équipement Jeedom de la commande. */
	public function getDisplayName() {
		if ($this->getName() != '') {
			return $this->getName();
		}
		foreach (array('P', 'E') as $kind) {
			$cmd = $this->getCmd($kind);
			if (is_object($cmd)) {
				return $cmd->getEqLogic()->getHumanName();
			}
		}
		return '#' . $this->getId();
	}

	/*     * **********************Getteurs Setteurs*************************** */

	public function getId() {
		return $this->id;
	}
	public function setId($_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->id, $_id);
		$this->id = $_id;
		return $this;
	}
	public function getEqLogic_id() {
		return $this->eqLogic_id;
	}
	public function setEqLogic_id($_eqLogic_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->eqLogic_id, $_eqLogic_id);
		$this->eqLogic_id = $_eqLogic_id;
		return $this;
	}
	public function getParent_id() {
		return $this->parent_id;
	}
	public function setParent_id($_parent_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->parent_id, $_parent_id);
		$this->parent_id = $_parent_id;
		return $this;
	}
	public function getName() {
		return $this->name;
	}
	public function setName($_name) {
		$this->_changed = utils::attrChanged($this->_changed, $this->name, $_name);
		$this->name = $_name;
		return $this;
	}
	public function getRole() {
		return $this->role;
	}
	public function setRole($_role) {
		$this->_changed = utils::attrChanged($this->_changed, $this->role, $_role);
		$this->role = $_role;
		return $this;
	}
	public function getEnergy_cmd_id() {
		return $this->energy_cmd_id;
	}
	public function setEnergy_cmd_id($_cmd_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->energy_cmd_id, $_cmd_id);
		$this->energy_cmd_id = $_cmd_id;
		return $this;
	}
	public function getPower_cmd_id() {
		return $this->power_cmd_id;
	}
	public function setPower_cmd_id($_cmd_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->power_cmd_id, $_cmd_id);
		$this->power_cmd_id = $_cmd_id;
		return $this;
	}
	public function getInvert() {
		return $this->invert;
	}
	public function setInvert($_invert) {
		$this->_changed = utils::attrChanged($this->_changed, $this->invert, $_invert);
		$this->invert = $_invert;
		return $this;
	}
	public function getMax_gap() {
		return $this->max_gap;
	}
	public function setMax_gap($_max_gap) {
		$this->_changed = utils::attrChanged($this->_changed, $this->max_gap, $_max_gap);
		$this->max_gap = $_max_gap;
		return $this;
	}
	public function getMax_power() {
		return $this->max_power;
	}
	public function setMax_power($_max_power) {
		$this->_changed = utils::attrChanged($this->_changed, $this->max_power, $_max_power);
		$this->max_power = $_max_power;
		return $this;
	}
	public function getIsEnable() {
		return $this->isEnable;
	}
	public function setIsEnable($_isEnable) {
		$this->_changed = utils::attrChanged($this->_changed, $this->isEnable, $_isEnable);
		$this->isEnable = $_isEnable;
		return $this;
	}
	public function getType_id() {
		return $this->type_id;
	}
	public function setType_id($_type_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->type_id, $_type_id);
		$this->type_id = $_type_id;
		return $this;
	}
	public function getCategory() {
		return $this->category;
	}
	public function setCategory($_category) {
		$this->_changed = utils::attrChanged($this->_changed, $this->category, $_category);
		$this->category = $_category;
		return $this;
	}
	public function getObject_id() {
		return $this->object_id;
	}
	public function setObject_id($_object_id) {
		$this->_changed = utils::attrChanged($this->_changed, $this->object_id, $_object_id);
		$this->object_id = $_object_id;
		return $this;
	}
	public function getChanged() {
		return $this->_changed;
	}
	public function setChanged($_changed) {
		$this->_changed = $_changed;
		return $this;
	}
}
