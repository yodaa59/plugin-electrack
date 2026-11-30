<?php
if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
// Déclaration des variables obligatoires
$plugin = plugin::byId('electrack');
sendVarToJS('eqType', $plugin->getId());
$advanced = (config::byKey('advancedMode', 'electrack', 0) == 1);
sendVarToJS('electrackAdvanced', $advanced);
$eqLogics = eqLogic::byType($plugin->getId());
?>

<style>
	.electrackSimple .electrackAdvanced { display: none !important; }
	.electrackLive { white-space: nowrap; font-weight: bold; }
	.electrackDevice small { display: block; }
</style>
<div class="row row-overflow<?php echo $advanced ? '' : ' electrackSimple'; ?>">
	<!-- Page d'accueil du plugin -->
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<!-- Boutons de gestion du plugin -->
		<div class="eqLogicThumbnailContainer">
			<div class="cursor eqLogicAction logoPrimary" data-action="add">
				<i class="fas fa-plus-circle"></i>
				<br>
				<span>{{Ajouter un compteur}}</span>
			</div>
			<div class="cursor logoSecondary" id="bt_electrackWizard">
				<i class="fas fa-magic"></i>
				<br>
				<span>{{Assistant}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>
		</div>
		<div id="div_electrackWizard" style="display:none;"></div>
		<div id="div_electrackHome">
		<legend><i class="fas fa-table"></i> {{Mes compteurs}}</legend>
		<?php
		if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun compteur pour l\'instant.}}</div>';
			echo '<div class="text-center" style="margin:10px 0 20px 0;"><a class="btn btn-primary" id="bt_electrackWizardStart"><i class="fas fa-magic"></i> {{Lancer l\'assistant de configuration}}</a>';
			echo '<br><small class="text-muted">{{Trois étapes : l\'appareil qui mesure toute la maison, vos appareils mesurés, votre contrat.}}</small></div>';
		} else {
			// Champ de recherche
			echo '<div class="input-group" style="margin:5px;">';
			echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
			echo '<div class="input-group-btn">';
			echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
			echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
			echo '</div>';
			echo '</div>';
			// Liste des équipements du plugin : compteurs, puis suivis créés pour le dashboard
			$levelNames = array('object' => '{{Pièce}}', 'group' => '{{Groupe}}', 'type' => '{{Type d\'appareil}}', 'category' => '{{Catégorie}}');
			foreach (array(false, true) as $levels) {
				$list = array_filter($eqLogics, function ($eqLogic) use ($levels) {
					return $eqLogic->isLevel() == $levels;
				});
				if (count($list) == 0) {
					continue;
				}
				if ($levels) {
					echo '<legend><i class="fas fa-th-large"></i> {{Suivis pour le dashboard}}</legend>';
				}
				echo '<div class="eqLogicThumbnailContainer">';
				foreach ($list as $eqLogic) {
					$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
					echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
					echo '<img src="' . $eqLogic->getImage() . '"/>';
					echo '<br>';
					echo '<span class="name">' . $eqLogic->getHumanName(true, true);
					if ($levels) {
						echo '<br><small class="text-muted">' . ($levelNames[$eqLogic->getConfiguration('level')] ?? '') . '</small>';
					}
					echo '</span>';
					echo '<span class="hiddenAsCard displayTableRight hidden">';
					echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
					echo '</span>';
					echo '</div>';
				}
				echo '</div>';
			}
		}
		?>
		<!-- Répartition par niveau -->
		<legend><i class="fas fa-chart-pie"></i> {{Répartition}}</legend>
		<div style="margin-bottom:10px;">
			<select class="form-control input-sm" id="sel_electrackLevel" style="width:200px;display:inline-block;">
				<option value="object">{{Par pièce}}</option>
				<option value="type">{{Par type d'appareil}}</option>
				<option value="category">{{Par catégorie}}</option>
				<option value="group">{{Par groupe}}</option>
			</select>
			<select class="form-control input-sm" id="sel_electrackLevelPeriod" style="width:200px;display:inline-block;">
				<option value="today">{{Aujourd'hui}}</option>
				<option value="yesterday">{{Hier}}</option>
				<option value="7d">{{7 derniers jours}}</option>
				<option value="month">{{Ce mois-ci}}</option>
				<option value="lastmonth">{{Le mois dernier}}</option>
				<option value="year">{{Cette année}}</option>
			</select>
			<a class="btn btn-default btn-sm" id="bt_electrackLevelRefresh"><i class="fas fa-sync"></i> {{Afficher}}</a>
		</div>
		<div id="div_electrackLevelInfo"></div>
		<div class="table-responsive">
			<table id="table_electrackLevel" class="table table-bordered table-condensed" style="max-width:900px;">
				<thead>
					<tr>
						<th>{{Nom}}</th>
						<th style="width:140px;">{{Énergie}}</th>
						<th style="width:90px;">{{Part}}</th>
						<th style="width:220px;">{{Dashboard}} <sup><i class="fas fa-question-circle tooltips" title="{{Crée un équipement Jeedom avec la puissance et l'énergie du jour, du mois et de l'année, utilisable sur le dashboard et dans les scénarios.}}"></i></sup></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
		</div> <!-- /#div_electrackHome -->
	</div> <!-- /.eqLogicThumbnailDisplay -->

	<!-- Page de présentation de l'équipement -->
	<div class="col-xs-12 eqLogic" style="display: none;">
		<!-- barre de gestion de l'équipement -->
		<div class="input-group pull-right" style="display:inline-flex;">
			<span class="input-group-btn">
				<!-- Les balises <a></a> sont volontairement fermées à la ligne suivante pour éviter les espaces entre les boutons. Ne pas modifier -->
				<a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
				</a><a class="btn btn-sm btn-default eqLogicAction" data-action="copy"><i class="fas fa-copy"></i><span class="hidden-xs"> {{Dupliquer}}</span>
				</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
				</a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
				</a>
			</span>
		</div>
		<!-- Onglets -->
		<ul class="nav nav-tabs" role="tablist">
			<li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
			<li role="presentation"><a href="#sourcestab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-plug"></i> {{Sources}}</a></li>
			<li role="presentation"><a href="#contracttab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackContractTab"><i class="fas fa-euro-sign"></i> {{Contrat}}</a></li>
			<li role="presentation"><a href="#energytab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackEnergyTab"><i class="fas fa-bolt"></i> {{Énergie}}</a></li>
			<li role="presentation"><a href="#healthtab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackHealthTab"><i class="fas fa-heartbeat"></i> {{Santé}}</a></li>
			<li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
		</ul>
		<div class="tab-content">
			<!-- Onglet de configuration de l'équipement -->
			<div role="tabpanel" class="tab-pane active" id="eqlogictab">
				<!-- Partie gauche de l'onglet "Equipements" -->
				<!-- Paramètres généraux et spécifiques de l'équipement -->
				<form class="form-horizontal">
					<fieldset>
						<div class="col-lg-6">
							<legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										$options = '';
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											$options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
										echo $options;
										?>
									</select>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Catégorie}}</label>
								<div class="col-sm-6">
									<?php
									foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
										echo '<label class="checkbox-inline">';
										echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
										echo '</label>';
									}
									?>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Options}}</label>
								<div class="col-sm-6">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
								</div>
							</div>

							<div class="electrackMeterOnly">
								<legend><i class="fas fa-thermometer-half"></i> {{Météo}}</legend>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Température extérieure}}
										<sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Commande de température extérieure, relevée chaque heure par le plugin. Permet de comparer le chauffage de deux hivers en tenant compte du froid (degrés-jours).}}"></i></sup>
									</label>
									<div class="col-sm-6">
										<div class="input-group">
											<input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="temperature_cmd" placeholder="{{Aucune}}">
											<span class="input-group-btn"><a class="btn btn-default roundedRight" id="bt_electrackTemperatureCmd"><i class="fas fa-list-alt"></i></a></span>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Partie droite de l'onglet "Équipement" -->
						<!-- Affiche un champ de commentaire par défaut mais vous pouvez y mettre ce que vous voulez -->
						<div class="col-lg-6">
							<legend><i class="fas fa-info"></i> {{Informations}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Description}}</label>
								<div class="col-sm-6">
									<textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
								</div>
							</div>
						</div>
					</fieldset>
				</form>
			</div><!-- /.tabpanel #eqlogictab-->

			<!-- Onglet des sources de mesure -->
			<div role="tabpanel" class="tab-pane" id="sourcestab">
				<div class="alert alert-info electrackIsLevel" style="display:none;margin-top:10px;">{{Cet équipement suit une pièce, un groupe, un type ou une catégorie. Ses valeurs sont calculées à partir des sources des compteurs : il n'a pas de source propre. Voir la page d'accueil du plugin, partie Répartition.}}</div>
				<div class="alert alert-info electrackNeedSave" style="display:none;margin-top:10px;">{{Sauvegardez d'abord le compteur pour pouvoir lui ajouter des sources.}}</div>
				<div class="electrackSources">
					<div style="margin:10px 0;">
						<a class="btn btn-primary btn-sm" id="bt_electrackDiscover"><i class="fas fa-search"></i> {{Rechercher mes appareils}}</a>
						<a class="btn btn-default btn-sm" id="bt_electrackAddSource"><i class="fas fa-plus-circle"></i> {{Ajouter une source à la main}}</a>
						<span class="help-block" style="display:inline;margin-left:10px;">{{Une source est un appareil qui mesure l'électricité : compteur, prise connectée, pince, onduleur…}}</span>
					</div>

					<!-- Découverte -->
					<div id="div_electrackDiscover" class="panel panel-primary" style="display:none;">
						<div class="panel-heading">
							<h3 class="panel-title"><i class="fas fa-search"></i> {{Appareils trouvés dans Jeedom}}</h3>
						</div>
						<div class="panel-body">
							<div style="margin-bottom:8px;">
								<input class="form-control input-sm" id="in_electrackDiscoverFilter" placeholder="{{Filtrer par nom}}" style="width:250px;display:inline-block;">
								<label class="checkbox-inline" style="margin-left:15px;"><input type="checkbox" id="cb_electrackShowAll">{{Afficher aussi les appareils désactivés et les calculs d'autres plugins}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Les commandes déjà calculées par d'autres plugins (Suivi Conso, Énergie, virtuels calculés…) sont masquées : les ajouter compterait deux fois la même énergie.}}"></i></sup>
								</label>
							</div>
							<div class="table-responsive" style="max-height:400px;overflow:auto;">
								<table class="table table-condensed table-bordered" id="table_electrackDiscover">
									<thead>
										<tr>
											<th style="width:30px;"></th>
											<th>{{Appareil}}</th>
											<th>{{Puissance (W)}}</th>
											<th>{{Index (kWh)}}</th>
											<th>{{Ce que c'est}}</th>
										</tr>
									</thead>
									<tbody></tbody>
								</table>
							</div>
							<a class="btn btn-success btn-sm" id="bt_electrackDiscoverAdd"><i class="fas fa-check"></i> {{Ajouter la sélection}}</a>
							<a class="btn btn-default btn-sm" id="bt_electrackDiscoverClose"><i class="fas fa-times"></i> {{Fermer}}</a>
						</div>
					</div>

					<!-- Sources du compteur -->
					<div class="table-responsive">
						<table id="table_electrackSources" class="table table-bordered table-condensed">
							<thead>
								<tr>
									<th style="min-width:160px;">{{Nom}}</th>
									<th style="min-width:200px;">{{Ce que c'est}}</th>
									<th style="min-width:220px;">{{Puissance}} <sup><i class="fas fa-question-circle tooltips" title="{{Commande en W ou kW. Facultative si un index est renseigné.}}"></i></sup></th>
									<th style="min-width:220px;">{{Index}} <sup><i class="fas fa-question-circle tooltips" title="{{Commande d'énergie cumulée en Wh ou kWh (ex. index du Linky). Plus fiable que la puissance : rien n'est perdu après une coupure.}}"></i></sup></th>
									<th style="min-width:140px;">{{Branché sur}} <sup><i class="fas fa-question-circle tooltips" title="{{À renseigner seulement si cet appareil est déjà mesuré par une autre source (ex. une prise sur un circuit mesuré par une pince). Sinon, il est rangé sous le compteur général.}}"></i></sup></th>
									<th style="min-width:260px;">{{Classement}} <sup><i class="fas fa-question-circle tooltips" title="{{Pièce et catégorie sont reprises de Jeedom : ne les changez que si elles sont fausses. Le type et les groupes servent aux totaux de la page d'accueil.}}"></i></sup></th>
									<th style="min-width:150px;">{{Options}}</th>
									<th style="width:40px;"></th>
								</tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
				</div>
			</div><!-- /.tabpanel #sourcestab-->

			<!-- Onglet contrat -->
			<div role="tabpanel" class="tab-pane" id="contracttab">
				<div id="div_electrackRecalc" class="alert alert-info" style="display:none;margin-top:10px;"></div>
				<form class="form-horizontal" style="margin-top:10px;">
					<fieldset>
						<div class="form-group">
							<label class="col-sm-3 control-label">{{Type de contrat}}</label>
							<div class="col-sm-4">
								<select class="form-control" id="sel_electrackContractKind">
									<option value="">{{Aucun contrat (pas de calcul de coût)}}</option>
									<option value="base">{{Base : un seul prix}}</option>
									<option value="hphc">{{Heures pleines / heures creuses}}</option>
									<option value="tempo">{{Tempo}}</option>
									<option value="custom">{{Personnalisé (plusieurs plages, week-end…)}}</option>
								</select>
							</div>
						</div>
						<div class="form-group electrackContractField">
							<label class="col-sm-3 control-label">{{Puissance souscrite (kVA)}}
								<sup><i class="fas fa-question-circle tooltips" title="{{Indiquée sur votre facture (ex. 6, 9, 12). Sert à comparer vos pics de puissance.}}"></i></sup>
							</label>
							<div class="col-sm-2"><input class="form-control" id="in_electrackKva" placeholder="9"></div>
						</div>
						<div class="form-group electrackContractTempo">
							<label class="col-sm-3 control-label">{{Couleur du jour Tempo}}
								<sup><i class="fas fa-question-circle tooltips" title="{{Commande Jeedom qui donne la couleur du jour (téléinfo du Linky, autre plugin). Relevée chaque heure.}}"></i></sup>
							</label>
							<div class="col-sm-4">
								<div class="input-group">
									<input class="form-control roundedLeft" id="in_electrackTempoCmd" placeholder="{{Aucune}}">
									<span class="input-group-btn"><a class="btn btn-default roundedRight" id="bt_electrackTempoCmd"><i class="fas fa-list-alt"></i></a></span>
								</div>
							</div>
						</div>
					</fieldset>
				</form>
				<div class="electrackContractField">
					<legend><i class="fas fa-history"></i> {{Tarifs}}
						<sup><i class="fas fa-question-circle tooltips" title="{{Quand les prix changent, ajoutez une version avec sa date d'effet plutôt que de modifier l'ancienne : l'historique reste juste. Une version ajoutée après coup recalcule les coûts depuis sa date.}}"></i></sup>
					</legend>
					<div id="div_electrackTariffs"></div>
					<a class="btn btn-default btn-sm" id="bt_electrackAddTariff" style="margin-bottom:10px;"><i class="fas fa-plus-circle"></i> {{Ajouter une version (changement de prix)}}</a><br>
					<a class="btn btn-success" id="bt_electrackSaveContract"><i class="fas fa-check-circle"></i> {{Enregistrer le contrat}}</a>
				</div>
				<div class="electrackContractField" style="margin-top:15px;">
					<legend><i class="fas fa-balance-scale"></i> {{Comparer avec d'autres offres}}
						<sup><i class="fas fa-question-circle tooltips" title="{{Le plugin rejoue votre consommation réelle des 12 derniers mois, demi-heure par demi-heure, avec chaque offre, et indique la moins chère pour votre profil. Saisissez les offres à partir de leur grille tarifaire : le plugin ne tient pas de catalogue.}}"></i></sup>
					</legend>
					<div id="div_electrackOffers"></div>
					<div style="margin:8px 0;">
						<select class="form-control input-sm" id="sel_electrackOfferKind" style="width:220px;display:inline-block;">
							<option value="base">{{Base}}</option>
							<option value="hphc">{{Heures pleines / creuses}}</option>
							<option value="tempo">{{Tempo}}</option>
							<option value="custom">{{Personnalisée}}</option>
						</select>
						<a class="btn btn-default btn-sm" id="bt_electrackAddOffer"><i class="fas fa-plus-circle"></i> {{Ajouter une offre}}</a>
						<a class="btn btn-primary btn-sm" id="bt_electrackCompare"><i class="fas fa-balance-scale"></i> {{Comparer}}</a>
					</div>
					<div id="div_electrackOfferForm"></div>
					<div id="div_electrackCompare"></div>
				</div>
				<div class="electrackContractTempo" style="margin-top:15px;">
					<legend><i class="fas fa-palette"></i> {{Couleurs Tempo enregistrées}}</legend>
					<div class="checkbox">
						<label><input type="checkbox" id="cb_electrackTempoOnline"> {{Récupérer la couleur sur internet}}</label>
						<sup><i class="fas fa-question-circle tooltips" title="{{Utile si aucune commande Jeedom ne donne la couleur. Le plugin interroge chaque heure le service gratuit api-couleur-tempo.fr (couleur du jour et du lendemain) et, à l'activation, récupère les couleurs passées pour chiffrer l'historique. Aucune donnée n'est envoyée. Une couleur lue dans une commande Jeedom ou saisie à la main reste prioritaire.}}"></i></sup>
						<span id="span_electrackTempoOnline" class="text-muted" style="margin-left:10px;"></span>
					</div>
					<div id="div_electrackTempoDays"></div>
				</div>
			</div><!-- /.tabpanel #contracttab-->

			<!-- Onglet énergie -->
			<div role="tabpanel" class="tab-pane" id="energytab">
				<div style="margin:10px 0;">
					<select class="form-control input-sm" id="sel_electrackPeriod" style="width:200px;display:inline-block;">
						<option value="today">{{Aujourd'hui}}</option>
						<option value="yesterday">{{Hier}}</option>
						<option value="7d">{{7 derniers jours}}</option>
						<option value="month">{{Ce mois-ci}}</option>
						<option value="lastmonth">{{Le mois dernier}}</option>
					</select>
					<a class="btn btn-default btn-sm" id="bt_electrackEnergyRefresh"><i class="fas fa-sync"></i> {{Actualiser}}</a>
					<span class="help-block" style="display:inline;margin-left:10px;">{{Les chiffres sont mis à jour toutes les 5 minutes, avec 5 à 10 minutes de décalage.}}</span>
				</div>
				<div id="div_electrackBalance"></div>
				<div class="table-responsive">
					<table id="table_electrackEnergy" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th>{{Appareil}}</th>
								<th style="width:140px;">{{Énergie}}</th>
								<th style="width:100px;">{{Part}}</th>
								<th style="width:140px;">{{Données}} <sup><i class="fas fa-question-circle tooltips" title="{{Part du temps réellement mesurée sur la période. En dessous de 95 %, une partie de l'énergie peut manquer (appareil éteint, coupure, source muette).}}"></i></sup></th>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #energytab-->

			<!-- Onglet santé -->
			<div role="tabpanel" class="tab-pane" id="healthtab">
				<div style="margin:10px 0;">
					<a class="btn btn-default btn-sm" id="bt_electrackHealthRefresh"><i class="fas fa-sync"></i> {{Actualiser}}</a>
					<span id="span_electrackCron" style="margin-left:10px;"></span>
				</div>
				<div class="table-responsive">
					<table id="table_electrackHealth" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th>{{Source}}</th>
								<th>{{Mesure}}</th>
								<th>{{Dernière valeur reçue}}</th>
								<th>{{Dernière valeur enregistrée}}</th>
								<th>{{Historique Jeedom}} <sup><i class="fas fa-question-circle tooltips" title="{{Si la commande est historisée dans Jeedom, ses valeurs antérieures au suivi peuvent être importées : les statistiques et le comparateur sont alors exploitables tout de suite. L'import tourne en tâche de fond, 7 jours d'historique toutes les 5 minutes.}}"></i></sup></th>
								<th>{{Anomalies (24 h)}} <sup><i class="fas fa-question-circle tooltips" title="{{Valeurs écartées car impossibles, ou index qui recule (remise à zéro, changement de compteur). Le détail est dans le log du plugin.}}"></i></sup></th>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #healthtab-->

			<!-- Onglet des commandes de l'équipement -->
			<div role="tabpanel" class="tab-pane" id="commandtab">
				<a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a>
				<br><br>
				<div class="table-responsive">
					<table id="table_cmd" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
								<th style="min-width:200px;width:350px;">{{Nom}}</th>
								<th>{{Type}}</th>
								<th style="min-width:260px;">{{Options}}</th>
								<th>{{Etat}}</th>
								<th style="min-width:80px;width:200px;">{{Actions}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #commandtab-->

		</div><!-- /.tab-content -->
	</div><!-- /.eqLogic -->
</div><!-- /.row row-overflow -->

<!-- Inclusion du fichier javascript du plugin (dossier, nom_du_fichier, extension_du_fichier, id_du_plugin) -->
<?php include_file('desktop', 'electrack', 'js', 'electrack'); ?>
<?php include_file('desktop', 'wizard', 'js', 'electrack'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
