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

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

  /* Fonction permettant l'envoi de l'entête 'Content-Type: application/json'
    En V3 : indiquer l'argument 'true' pour contrôler le token d'accès Jeedom
    En V4 : autoriser l'exécution d'une méthode 'action' en GET en indiquant le(s) nom(s) de(s) action(s) dans un tableau en argument
  */
    ajax::init();
    require_once __DIR__ . '/../class/electrack.class.php';

    $eqLogic_id = init('eqLogic_id');
    $meter = ($eqLogic_id === '') ? null : eqLogic::byId($eqLogic_id);
    if ($eqLogic_id !== '' && (!is_object($meter) || $meter->getEqType_name() != 'electrack')) {
        throw new Exception(__('Compteur général introuvable', __FILE__));
    }
    if (in_array(init('action'), array('saveSources', 'getSources', 'tree', 'getContract', 'saveContract', 'getOffers', 'saveOffer', 'removeOffer', 'compare')) && is_object($meter) && $meter->isLevel()) {
        throw new Exception(__('Cet équipement suit un niveau, pas un compteur', __FILE__));
    }

    if (init('action') == 'getSources') {
        $return = array();
        foreach (electrackSource::byEqLogicId($eqLogic_id) as $source) {
            $item = utils::o2a($source);
            $item['displayName'] = $source->getDisplayName();
            $item['groups'] = implode(', ', $source->getGroupNames());
            $eqLogic = $source->getSourceEqLogic();
            $object = is_object($eqLogic) ? $eqLogic->getObject() : null;
            $item['autoObject'] = is_object($object) ? $object->getName() : '';
            $item['jeedomCategories'] = $source->getJeedomCategories();
            foreach (array('E' => 'energy', 'P' => 'power') as $kind => $prefix) {
                $cmd = $source->getCmd($kind);
                $item[$prefix . '_cmd'] = is_object($cmd) ? '#' . $cmd->getHumanName() . '#' : '';
                $item[$prefix . '_unit'] = is_object($cmd) ? $cmd->getUnite() : '';
            }
            $return[] = $item;
        }
        ajax::success(array('sources' => $return, 'roles' => electrackSource::ROLES, 'taxonomy' => electrackLevel::taxonomy()));
    }

    if (init('action') == 'saveSources') {
        $sources = json_decode(init('sources'), true);
        if (!is_array($sources)) {
            throw new Exception(__('Données invalides', __FILE__));
        }
        DB::beginTransaction();
        try {
        foreach ($sources as $data) {
            $source = (isset($data['id']) && $data['id'] != '') ? electrackSource::byId($data['id']) : new electrackSource();
            if (!is_object($source) || ($source->getId() != '' && $source->getEqLogic_id() != $eqLogic_id)) {
                throw new Exception(__('Source introuvable', __FILE__));
            }
            $source->setEqLogic_id($eqLogic_id);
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
            foreach (array('invert', 'isEnable') as $field) {
                if (isset($data[$field])) {
                    $source->{'set' . ucfirst($field)}(($data[$field] == 1) ? 1 : 0);
                }
            }
            $source->save();
            if (isset($data['groups'])) {
                $source->setGroupNames(explode(',', (string) $data['groups']));
            }
        }
        DB::commit();
        electrackLevel::ensureCommands($meter);
        } catch (Throwable $e) {
            DB::rollBack();
            electrack::updateListener();
            throw new Exception($e->getMessage());
        }
        ajax::success();
    }

    if (init('action') == 'removeSource') {
        $source = electrackSource::byId(init('id'));
        if (!is_object($source)) {
            throw new Exception(__('Source introuvable', __FILE__));
        }
        $source->remove();
        ajax::success();
    }

    if (init('action') == 'discover') {
        ajax::success(electrack::discover());
    }

    if (init('action') == 'tree') {
        $periods = array(
            'today' => array('today', 'tomorrow'),
            'yesterday' => array('yesterday', 'today'),
            '7d' => array('-6 days midnight', 'tomorrow'),
            'month' => array('first day of this month midnight', 'tomorrow'),
            'lastmonth' => array('first day of last month midnight', 'first day of this month midnight'),
        );
        $period = $periods[init('period', 'today')] ?? $periods['today'];
        ajax::success(electrackEnergy::tree($meter, date('Y-m-d', strtotime($period[0])), date('Y-m-d', strtotime($period[1]))));
    }

    if (init('action') == 'breakdown') {
        $periods = array(
            'today' => array('today', 'tomorrow'),
            'yesterday' => array('yesterday', 'today'),
            '7d' => array('-6 days midnight', 'tomorrow'),
            'month' => array('first day of this month midnight', 'tomorrow'),
            'lastmonth' => array('first day of last month midnight', 'first day of this month midnight'),
            'year' => array('first day of january this year midnight', 'tomorrow'),
        );
        $period = $periods[init('period', 'today')] ?? $periods['today'];
        ajax::success(electrackLevel::breakdown(init('level', 'object'), date('Y-m-d', strtotime($period[0])), date('Y-m-d', strtotime($period[1]))));
    }

    if (init('action') == 'createLevelEqLogic') {
        $eqLogic = electrackLevel::createLevelEqLogic(init('level'), init('key'));
        ajax::success(array('id' => $eqLogic->getId()));
    }

    if (init('action') == 'addType') {
        ajax::success(array('id' => electrackLevel::addType(init('name'), init('parent_id', null)), 'taxonomy' => electrackLevel::taxonomy()));
    }

    if (init('action') == 'getContract') {
        $contract = electrackContract::byEqLogicId($eqLogic_id);
        if (is_array($contract) && $contract['tempo_cmd_id'] != '') {
            $cmd = cmd::byId($contract['tempo_cmd_id']);
            $contract['tempo_cmd'] = is_object($cmd) ? '#' . $cmd->getHumanName() . '#' : '';
        }
        $recalc = config::byKey('recalc', 'electrack', array());
        ajax::success(array(
            'contract' => $contract,
            'templates' => electrackContract::templates(),
            'tempo' => DB::Prepare('SELECT day, color, origin FROM electrack_tempo WHERE day >= :from ORDER BY day DESC', array('from' => date('Y-m-d', strtotime('-14 days'))), DB::FETCH_TYPE_ALL),
            'recalc' => (is_array($recalc) && isset($recalc[$eqLogic_id])) ? $recalc[$eqLogic_id] : null,
        ));
    }

    if (init('action') == 'saveContract') {
        $data = json_decode(init('contract'), true);
        if (!is_array($data)) {
            throw new Exception(__('Données invalides', __FILE__));
        }
        if (($data['kind'] ?? '') === '') {
            // Plus de contrat : les coûts déjà calculés sont effacés par un recalcul complet.
            electrackContract::removeByEqLogicId($eqLogic_id);
            electrackContract::scheduleRecalc($eqLogic_id, '2000-01-01');
            $from = null;
        } else {
            $from = electrackContract::save($eqLogic_id, $data);
        }
        electrackLevel::ensureCommands($meter);
        foreach (eqLogic::byType('electrack') as $eqLogic) {
            if ($eqLogic->isLevel()) {
                electrackLevel::ensureCommands($eqLogic);
            }
        }
        ajax::success(array('recalcFrom' => $from));
    }

    if (init('action') == 'setTempo') {
        $day = init('day');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            throw new Exception(__('Date invalide', __FILE__));
        }
        electrackContract::setTempoColor($day, init('color'), 'manuel');
        ajax::success();
    }

    if (init('action') == 'panel') {
        if (!is_object($meter) || $meter->isLevel()) {
            throw new Exception(__('Compteur général introuvable', __FILE__));
        }
        ajax::success(electrackPanel::data($meter, init('type', 'day'), init('date', date('Y-m-d'))));
    }

    if (init('action') == 'importHistory') {
        $source = electrackSource::byId(init('id'));
        if (!is_object($source)) {
            throw new Exception(__('Source introuvable', __FILE__));
        }
        electrackHistory::start($source);
        ajax::success();
    }

    if (init('action') == 'getOffers') {
        ajax::success(electrackComparator::offers($eqLogic_id));
    }

    if (init('action') == 'saveOffer') {
        $data = json_decode(init('offer'), true);
        if (!is_array($data)) {
            throw new Exception(__('Données invalides', __FILE__));
        }
        electrackComparator::saveOffer($eqLogic_id, $data);
        ajax::success();
    }

    if (init('action') == 'removeOffer') {
        electrackComparator::removeOffer($eqLogic_id, init('id'));
        ajax::success();
    }

    if (init('action') == 'compare') {
        ajax::success(electrackComparator::compare($eqLogic_id));
    }

    if (init('action') == 'health') {
        ajax::success(electrack::health(($eqLogic_id === '') ? null : $eqLogic_id));
    }

    throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
    /*     * *********Catch exeption*************** */
}
catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
