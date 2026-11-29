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
require_once dirname(__FILE__) . '/../core/class/electrack.class.php';

// Fonction exécutée automatiquement après l'installation du plugin
function electrack_install() {
  electrack::migrate();
  electrack::updateListener();
}

// Fonction exécutée automatiquement après la mise à jour du plugin
function electrack_update() {
  electrack::migrate();
  electrack::updateListener();
}

// Fonction exécutée automatiquement après la suppression du plugin
function electrack_remove() {
  electrack::uninstall();
}
