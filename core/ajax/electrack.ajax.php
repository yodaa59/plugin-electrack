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

    // Le panel d'analyse est consultable par tout utilisateur ayant le droit de voir le compteur ;
    // tout le reste est réservé aux administrateurs.
    if (!isConnect('admin') && !(init('action') == 'panel' && isConnect())) {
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
        throw new Exception(__('Compteur introuvable', __FILE__));
    }
    $meterActions = array('removeSource', 'importHistory', 'saveSources', 'getSources', 'applyHint', 'tree', 'getContract', 'saveContract', 'getOffers', 'saveOffer', 'removeOffer', 'compare');
    if (in_array(init('action'), $meterActions) && !is_object($meter)) {
        throw new Exception(__('Compteur introuvable', __FILE__));
    }
    if (in_array(init('action'), $meterActions) && $meter->isLevel()) {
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
                $item[$prefix . '_value'] = is_object($cmd) ? $cmd->execCmd() : null;
                $item[$prefix . '_date'] = is_object($cmd) ? $cmd->getValueDate() : null;
            }
            $return[] = $item;
        }
        $pending = config::byKey('invertPending', 'electrack', array());
        ajax::success(array('sources' => $return, 'roles' => electrackSource::ROLES, 'taxonomy' => electrackLevel::taxonomy(),
            'hints' => electrackHints::forMeter($eqLogic_id), 'invertPending' => is_array($pending) ? $pending : array()));
    }

    if (init('action') == 'applyHint') {
        if (!is_object($meter)) {
            throw new Exception(__('Compteur introuvable', __FILE__));
        }
        ajax::success(electrackHints::apply($eqLogic_id, init('key')));
    }

    if (init('action') == 'dismissHint') {
        electrackHints::dismiss(init('key'));
        ajax::success();
    }

    if (init('action') == 'saveSources') {
        $sources = json_decode(init('sources'), true);
        if (!is_array($sources)) {
            throw new Exception(__('Données invalides', __FILE__));
        }
        DB::beginTransaction();
        try {
            electrackSource::saveList($eqLogic_id, $sources);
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
        if (!is_object($source) || $source->getEqLogic_id() != $eqLogic_id) {
            throw new Exception(__('Appareil introuvable', __FILE__));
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

    if (init('action') == 'groupChoices') {
        $group_id = null;
        if (is_object($meter)) {
            if ($meter->getConfiguration('level') != 'group') {
                throw new Exception(__('Cet équipement n\'est pas un groupe', __FILE__));
            }
            $group_id = $meter->getConfiguration('level_key');
        }
        ajax::success(electrackLevel::groupChoices($group_id));
    }

    if (init('action') == 'createGroup') {
        $eqLogic = electrackLevel::createGroup(init('name'), json_decode(init('sources'), true));
        ajax::success(array('id' => $eqLogic->getId()));
    }

    if (init('action') == 'saveGroupMembers') {
        if (!is_object($meter) || $meter->getConfiguration('level') != 'group') {
            throw new Exception(__('Cet équipement n\'est pas un groupe', __FILE__));
        }
        electrackLevel::setGroupMembers($meter->getConfiguration('level_key'), json_decode(init('sources'), true));
        ajax::success();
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
            'tempoOnline' => electrackTempo::status(),
            'tempoCmds' => electrackWizard::tempoCandidates(),
            'features' => electrackLevel::meterFeatures($meter),
            'now' => electrackContract::currentSummary($eqLogic_id),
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

    if (init('action') == 'setTempoOnline') {
        electrackTempo::setEnabled(init('enabled') == 1);
        electrackTempo::updateCommands();
        ajax::success(electrackTempo::status());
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
        if (!is_object($meter) || $meter->isLevel() || !$meter->hasRight('r')) {
            throw new Exception(__('Compteur introuvable', __FILE__));
        }
        ajax::success(electrackPanel::data($meter, init('type', 'day'), init('date', date('Y-m-d'))));
    }

    if (init('action') == 'importHistory') {
        $source = electrackSource::byId(init('id'));
        if (!is_object($source) || $source->getEqLogic_id() != $eqLogic_id) {
            throw new Exception(__('Appareil introuvable', __FILE__));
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

    if (init('action') == 'wizardData') {
        ajax::success(electrackWizard::data());
    }

    if (init('action') == 'wizardCreate') {
        $data = json_decode(init('data'), true);
        if (!is_array($data)) {
            throw new Exception(__('Données invalides', __FILE__));
        }
        $meter = electrackWizard::create($data);
        ajax::success(array('id' => $meter->getId()));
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
