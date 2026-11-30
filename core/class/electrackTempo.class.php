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
 * Couleur Tempo récupérée en ligne (option, désactivée par défaut) et commandes
 * « couleur du jour » / « couleur de demain ». Une couleur lue dans une commande Jeedom
 * ou saisie à la main n'est jamais remplacée par la couleur en ligne.
 */
class electrackTempo {

	/* Service communautaire gratuit, sans clé */
	const API = 'https://www.api-couleur-tempo.fr/api/';

	const ORIGIN = 'en ligne';

	/* Début des données Tempo disponibles en ligne (saison 2017-2018) */
	const FIRST_SEASON = 2017;

	const CODES = array(1 => 'BLEU', 2 => 'BLANC', 3 => 'ROUGE');

	public static function enabled() {
		return config::byKey('tempoOnline', 'electrack', 0) == 1;
	}

	/* Au moins un compteur a un contrat Tempo. */
	public static function needed() {
		return is_array(DB::Prepare('SELECT 1 FROM electrack_contract WHERE kind="tempo" LIMIT 1', array(), DB::FETCH_TYPE_ROW));
	}

	/* Active ou désactive la récupération en ligne ; à l'activation, l'historique est rattrapé. */
	public static function setEnabled($_enabled) {
		config::save('tempoOnline', $_enabled ? 1 : 0, 'electrack');
		if ($_enabled) {
			config::save('tempoBackfill', self::seasonsToFetch(), 'electrack');
			self::refresh();
			self::backfillStep();
		} else {
			config::remove('tempoBackfill', 'electrack');
		}
	}

	/* Saisons (1er septembre → 31 août) à rattraper, de la plus ancienne donnée utile à aujourd'hui. */
	private static function seasonsToFetch() {
		$row = DB::Prepare('SELECT MIN(t.start_date) d FROM electrack_tariff t JOIN electrack_contract c ON c.id=t.contract_id WHERE c.kind="tempo"', array(), DB::FETCH_TYPE_ROW);
		$from = (is_array($row) && $row['d'] !== null) ? $row['d'] : date('Y-m-d');
		$row = DB::Prepare('SELECT MIN(e.slot) d FROM electrack_energy e JOIN electrack_source s ON s.id=e.source_id
			JOIN electrack_contract c ON c.eqLogic_id=s.eqLogic_id WHERE c.kind="tempo"', array(), DB::FETCH_TYPE_ROW);
		if (is_array($row) && $row['d'] !== null) {
			$from = min($from, substr($row['d'], 0, 10));
		}
		$first = max(self::FIRST_SEASON, (int) substr($from, 0, 4) - ((int) substr($from, 5, 2) < 9 ? 1 : 0));
		$current = (int) date('Y') - ((int) date('n') < 9 ? 1 : 0);
		$seasons = array();
		for ($year = $first; $year <= $current; $year++) {
			$seasons[] = $year . '-' . ($year + 1);
		}
		return $seasons;
	}

	private static function fetch($_path) {
		$http = new com_http(self::API . $_path);
		$http->setHeader(array('Accept: application/json'));
		$http->setUserAgent('Jeedom electrack');
		$http->setLogError(false);
		$data = json_decode($http->exec(10, 2), true);
		if (!is_array($data)) {
			throw new Exception(__('Réponse invalide du service Tempo', __FILE__));
		}
		return $data;
	}

	/* Enregistre des couleurs [jour => couleur] sans écraser une couleur d'une autre origine. */
	private static function store($_colors) {
		$changed = null;
		foreach ($_colors as $day => $color) {
			$old = DB::Prepare('SELECT color, origin FROM electrack_tempo WHERE day=:day', array('day' => $day), DB::FETCH_TYPE_ROW);
			if (is_array($old) && ($old['origin'] != self::ORIGIN || $old['color'] == $color)) {
				continue;
			}
			DB::Prepare('INSERT INTO electrack_tempo (day, color, origin) VALUES (:day, :color, :origin)
				ON DUPLICATE KEY UPDATE color=VALUES(color), origin=VALUES(origin)',
				array('day' => $day, 'color' => $color, 'origin' => self::ORIGIN), DB::FETCH_TYPE_ROW);
			$changed = ($changed === null) ? $day : min($changed, $day);
		}
		if ($changed !== null) {
			electrackContract::clearCache();
			// Les jours déjà valorisés (en bleu provisoire ou non) sont recalculés.
			if ($changed <= electrackContract::tempoDay(time())) {
				foreach (DB::Prepare('SELECT eqLogic_id FROM electrack_contract WHERE kind="tempo"', array(), DB::FETCH_TYPE_ALL) as $row) {
					electrackContract::scheduleRecalc($row['eqLogic_id'], $changed);
				}
			}
		}
		return $changed;
	}

	/* Couleur du jour et du lendemain (cronHourly). */
	public static function refresh() {
		if (!self::enabled() || !self::needed()) {
			return;
		}
		$colors = array();
		$today = electrackContract::tempoDay(time());
		$tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
		// Entre minuit et 6 h, le jour Tempo est encore celui de la veille : date explicite.
		foreach (array($today => $today, $tomorrow => 'tomorrow') as $day => $path) {
			if (electrackContract::tempoColor($day) !== null) {
				continue;
			}
			if ($path == 'tomorrow' && (int) date('G') < 7) {
				continue; // couleur du lendemain annoncée en fin de matinée
			}
			try {
				$data = self::fetch('jourTempo/' . $path);
			} catch (Throwable $e) {
				log::add('electrack', 'warning', __('Couleur Tempo en ligne indisponible :', __FILE__) . ' ' . $e->getMessage());
				return;
			}
			if (($data['dateJour'] ?? '') == $day && isset(self::CODES[$data['codeJour'] ?? 0])) {
				$colors[$day] = self::CODES[$data['codeJour']];
			}
		}
		if (count($colors) > 0) {
			self::store($colors);
			config::save('tempoLastFetch', date('Y-m-d H:i:s'), 'electrack');
		}
	}

	/* Rattrapage de l'historique : une saison par passage (cron5). */
	public static function backfillStep() {
		$seasons = config::byKey('tempoBackfill', 'electrack', array());
		if (!is_array($seasons) || count($seasons) == 0 || !self::enabled()) {
			return;
		}
		$season = array_shift($seasons);
		try {
			$data = self::fetch('joursTempo?periode=' . urlencode($season));
		} catch (Throwable $e) {
			log::add('electrack', 'warning', __('Historique Tempo en ligne indisponible :', __FILE__) . ' ' . $e->getMessage());
			return; // nouvel essai au prochain passage
		}
		// Une réponse d'erreur est un objet, pas une liste de jours : nouvel essai au prochain passage.
		if (count($data) > 0 && array_keys($data) !== range(0, count($data) - 1)) {
			log::add('electrack', 'warning', __('Historique Tempo en ligne indisponible :', __FILE__) . ' ' . $season . ' ' . json_encode($data));
			return;
		}
		$colors = array();
		foreach ($data as $day) {
			if (isset($day['dateJour'], self::CODES[$day['codeJour'] ?? 0]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day['dateJour'])) {
				$colors[$day['dateJour']] = self::CODES[$day['codeJour']];
			}
		}
		self::store($colors);
		config::save('tempoBackfill', $seasons, 'electrack');
		config::save('tempoLastFetch', date('Y-m-d H:i:s'), 'electrack');
		log::add('electrack', 'info', __('Couleurs Tempo récupérées pour la saison', __FILE__) . ' ' . $season . ' : ' . count($colors));
	}

	/* État affiché dans l'onglet Contrat. */
	public static function status() {
		$seasons = config::byKey('tempoBackfill', 'electrack', array());
		return array(
			'enabled' => self::enabled(),
			'lastFetch' => config::byKey('tempoLastFetch', 'electrack', null),
			'backfillRemaining' => is_array($seasons) ? count($seasons) : 0,
			'known' => (int) DB::Prepare('SELECT COUNT(*) n FROM electrack_tempo', array(), DB::FETCH_TYPE_ROW)['n'],
		);
	}

	/* Commandes « couleur du jour » et « couleur de demain » des compteurs Tempo. */
	public static function updateCommands() {
		$today = electrackContract::tempoDay(time());
		$values = array(
			'tempo_today' => electrackContract::tempoColor($today) ?? '',
			'tempo_tomorrow' => electrackContract::tempoColor(date('Y-m-d', strtotime($today . ' +1 day'))) ?? '',
		);
		foreach (eqLogic::byType('electrack', true) as $eqLogic) {
			foreach ($values as $logicalId => $value) {
				$cmd = $eqLogic->getCmd('info', $logicalId);
				if (is_object($cmd)) {
					$eqLogic->checkAndUpdateCmd($cmd, $value);
				}
			}
		}
	}
}
