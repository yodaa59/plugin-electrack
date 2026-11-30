<?php
if (!isConnect()) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
$meters = array_values(array_filter(eqLogic::byType('electrack', true), function ($eqLogic) {
	return !$eqLogic->isLevel() && $eqLogic->hasRight('r');
}));
$current = null;
foreach ($meters as $meter) {
	if ($meter->getId() == init('eqLogic_id')) {
		$current = $meter;
	}
}
if ($current === null && count($meters) > 0) {
	$current = $meters[0];
}
sendVarToJS('electrackPanel', array('eqLogic_id' => is_object($current) ? $current->getId() : null));
?>
<div class="row row-overflow" id="div_electrackPanel">
	<div class="col-lg-2 col-md-3 reportModeHidden">
		<div class="bs-sidebar">
			<ul class="nav nav-list bs-sidenav">
				<li class="nav-header">{{Compteurs}}</li>
				<?php
				foreach ($meters as $meter) {
					$active = ($meter->getId() == $current->getId()) ? ' active' : '';
					echo '<li class="cursor' . $active . '"><a href="index.php?v=d&m=electrack&p=panel&eqLogic_id=' . $meter->getId() . '" style="padding:2px 0;">' . $meter->getHumanName(true) . '</a></li>';
				}
				?>
			</ul>
		</div>
	</div>
	<div class="col-lg-10 col-md-9">
		<?php if ($current === null) { ?>
			<div class="alert alert-info">{{Aucun compteur actif. Créez-en un dans Plugins → Énergie → Suivi électrique.}}</div>
		<?php } else { ?>
			<div style="margin-bottom:10px;text-align:center;">
				<div class="btn-group" id="div_electrackPeriodType">
					<a class="btn btn-default btn-sm" data-type="day">{{Jour}}</a>
					<a class="btn btn-default btn-sm" data-type="week">{{Semaine}}</a>
					<a class="btn btn-default btn-sm" data-type="month">{{Mois}}</a>
					<a class="btn btn-default btn-sm" data-type="year">{{Année}}</a>
				</div>
				&nbsp;
				<a class="btn btn-default btn-sm" id="bt_electrackPrev"><i class="fas fa-chevron-left"></i></a>
				<strong id="span_electrackPeriodLabel" style="display:inline-block;min-width:220px;"></strong>
				<a class="btn btn-default btn-sm" id="bt_electrackNext"><i class="fas fa-chevron-right"></i></a>
				<a class="btn btn-default btn-sm" id="bt_electrackToday">{{Aujourd'hui}}</a>
			</div>
			<div class="row" id="div_electrackTiles"></div>
			<div class="row">
				<div class="col-lg-8">
					<legend><i class="fas fa-chart-bar"></i> {{Consommation}}</legend>
					<div id="div_electrackChart" style="height:380px;"></div>
				</div>
				<div class="col-lg-4">
					<legend><i class="fas fa-trophy"></i> {{Les plus gourmands}}</legend>
					<div id="div_electrackTop"></div>
				</div>
			</div>
			<div class="row" id="div_electrackProductionRow" style="display:none;">
				<div class="col-lg-12">
					<legend><i class="fas fa-solar-panel"></i> {{Production}}</legend>
					<div id="div_electrackProduction"></div>
				</div>
			</div>
			<div class="row" id="div_electrackHeatingRow" style="display:none;">
				<div class="col-lg-12">
					<legend><i class="fas fa-fire"></i> {{Chauffage corrigé de la météo}}
						<sup><i class="fas fa-question-circle tooltips" title="{{Consommation des appareils de type Chauffage divisée par les degrés-jours (somme, jour par jour, de l'écart entre 18 °C et la température extérieure moyenne). Permet de comparer deux hivers plus ou moins froids.}}"></i></sup>
					</legend>
					<div id="div_electrackHeating" style="height:280px;"></div>
				</div>
			</div>
		<?php } ?>
	</div>
</div>
<?php include_file('desktop', 'panel', 'js', 'electrack'); ?>
