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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal">
  <fieldset>
    <legend><i class="fas fa-sliders-h"></i> {{Affichage}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Afficher les options avancées}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Pour les utilisateurs expérimentés : choix des commandes de mesure, rôles réseau et batterie, imbrication des appareils, contrôle des valeurs, onglets Équipement et Commandes. Sans cette option, le plugin choisit tout seul les bons réglages.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey" data-l1key="advancedMode" type="checkbox"/>
      </div>
    </div>
    <legend><i class="fas fa-database"></i> {{Données}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Conservation des mesures brutes (jours)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Chaque valeur reçue est gardée ce nombre de jours, puis supprimée. Les totaux calculés sont conservés bien plus longtemps. Par défaut : 7 jours.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="rawRetention" type="number" min="1" max="90" placeholder="7"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Conservation du détail par demi-heure (mois)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Sert au recalcul des coûts et au comparateur de contrats. Les totaux par jour et par mois sont conservés sans limite. Par défaut : 24 mois.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="slotRetention" type="number" min="12" max="120" placeholder="24"/>
      </div>
    </div>
    <legend><i class="fas fa-shield-alt"></i> {{Contrôle des valeurs}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Trou de mesure maximal (secondes)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Pour une source sans index, la dernière puissance reçue est prolongée au plus ce délai. Au-delà, le temps sans mesure est compté comme un trou, pour ne pas compter une valeur figée pendant des heures. Par défaut : 1 200 secondes (20 minutes).}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="defaultMaxGap" type="number" min="60" placeholder="1200"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Puissance maximale possible (W)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Une valeur au-delà est jugée impossible et écartée (ex. pic à 999 999 W). Modifiable source par source. Par défaut : 36 000 W, le maximum d'un abonnement domestique.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="defaultMaxPower" type="number" min="100" placeholder="36000"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Source muette après (secondes)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Une source qui n'a rien envoyé depuis ce délai est signalée dans l'onglet Santé. Par défaut : 3 600 secondes (1 heure).}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="muteDelay" type="number" min="60" placeholder="3600"/>
      </div>
    </div>
  </fieldset>
</form>
