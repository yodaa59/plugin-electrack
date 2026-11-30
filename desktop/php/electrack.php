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
<div id="div_electrackRoot" class="row row-overflow<?php echo $advanced ? '' : ' electrackSimple'; ?>">
	<!-- Page d'accueil du plugin -->
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<!-- Boutons de gestion du plugin -->
		<div class="eqLogicThumbnailContainer">
			<div class="cursor logoPrimary" id="bt_electrackWizard">
				<i class="fas fa-plus-circle"></i>
				<br>
				<span>{{Ajouter un compteur}}</span>
			</div>
			<div class="cursor logoSecondary" id="bt_electrackGroupNew">
				<i class="fas fa-object-group"></i>
				<br>
				<span>{{Créer un groupe}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary electrackAdvanced" data-action="add">
				<i class="fas fa-pen"></i>
				<br>
				<span>{{Compteur vide}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>
		</div>
		<div id="div_electrackWizard" style="display:none;"></div>
		<div id="div_electrackGroupNew" style="display:none;">
			<legend><i class="fas fa-object-group"></i> {{Créer un groupe}}</legend>
			<p class="text-muted">{{Un groupe additionne plusieurs appareils, même s'ils dépendent de compteurs différents (ex. « Serveurs », « Chauffage du bas »). Il devient un équipement avec sa puissance, son énergie et son coût, pour le dashboard et les scénarios.}}</p>
			<div class="form-inline" style="margin-bottom:10px;">
				<label>{{Nom du groupe}}</label>
				<input class="form-control" id="in_electrackGroupName" placeholder="{{ex. Serveurs}}" style="width:250px;">
			</div>
			<div id="div_electrackGroupNewList"></div>
			<div style="margin-top:10px;">
				<a class="btn btn-success" id="bt_electrackGroupCreate"><i class="fas fa-check"></i> {{Créer le groupe}}</a>
				<a class="btn btn-default" id="bt_electrackGroupCancel">{{Annuler}}</a>
			</div>
		</div>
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
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackEqLogicTab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
			<li role="presentation"><a href="#sourcestab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackSourcesTab"><i class="fas fa-plug"></i> {{Mes appareils}}</a></li>
			<li role="presentation"><a href="#contracttab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackContractTab"><i class="fas fa-euro-sign"></i> {{Mon contrat}}</a></li>
			<li role="presentation"><a href="#energytab" aria-controls="home" role="tab" data-toggle="tab" id="bt_electrackEnergyTab"><i class="fas fa-chart-bar"></i> {{Suivi}}</a></li>
			<li role="presentation" class="electrackTechTab"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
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
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{ex. Maison}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											echo '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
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
				<div class="col-xs-12" id="div_electrackGroupMembers" style="display:none;">
					<legend><i class="fas fa-object-group"></i> {{Appareils du groupe}}</legend>
					<p class="text-muted">{{Cochez les appareils à additionner, puis sauvegardez. Supprimer cet équipement supprime le groupe (les appareils ne sont pas touchés).}}</p>
					<div id="div_electrackGroupMembersList"></div>
				</div>
			</div><!-- /.tabpanel #eqlogictab-->

			<!-- Onglet des sources de mesure -->
			<div role="tabpanel" class="tab-pane" id="sourcestab">
				<div class="alert alert-info electrackIsLevel" style="display:none;margin-top:10px;">{{Cet équipement suit une pièce, un groupe, un type ou une catégorie. Ses valeurs sont calculées à partir des sources des compteurs : il n'a pas de source propre. Voir la page d'accueil du plugin, partie Répartition.}}</div>
				<div class="alert alert-info electrackNeedSave" style="display:none;margin-top:10px;">{{Sauvegardez d'abord le compteur pour pouvoir lui ajouter des sources.}}</div>
				<div class="electrackSources">
					<div id="div_electrackHints" style="margin-top:10px;"></div>
					<div style="margin:10px 0;">
						<a class="btn btn-primary btn-sm" id="bt_electrackDiscover"><i class="fas fa-plus-circle"></i> {{Ajouter des appareils}}</a>
						<a class="btn btn-default btn-sm electrackAdvanced" id="bt_electrackAddSource"><i class="fas fa-pen"></i> {{Ajouter une mesure à la main}}</a>
						<span class="help-block" style="display:inline;margin-left:10px;">{{Cliquez sur un appareil pour le modifier. Pensez à sauvegarder.}}</span>
					</div>

					<!-- Ajout d'appareils détectés -->
					<div id="div_electrackDiscover" class="panel panel-primary" style="display:none;">
						<div class="panel-heading">
							<h3 class="panel-title"><i class="fas fa-search"></i> {{Appareils trouvés dans Jeedom}}</h3>
						</div>
						<div class="panel-body">
							<div id="div_electrackPicker"></div>
							<a class="btn btn-success btn-sm" id="bt_electrackDiscoverAdd"><i class="fas fa-check"></i> {{Ajouter la sélection}}</a>
							<a class="btn btn-default btn-sm" id="bt_electrackDiscoverClose"><i class="fas fa-times"></i> {{Fermer}}</a>
						</div>
					</div>

					<!-- Appareils du compteur : une ligne de résumé, un éditeur replié -->
					<div class="table-responsive">
						<table id="table_electrackSources" class="table table-condensed">
							<thead>
								<tr>
									<th>{{Appareil}}</th>
									<th style="width:220px;">{{C'est…}}</th>
									<th style="width:180px;">{{En ce moment}}</th>
									<th style="width:200px;">{{Dernière valeur}}</th>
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
				<div id="div_electrackContractSummary" style="margin-top:10px;"></div>
				<ul class="nav nav-pills electrackContractField" style="margin-top:10px;">
					<li class="active"><a href="#electrackPricesPane" data-toggle="pill" id="bt_electrackPricesPane"><i class="fas fa-euro-sign"></i> {{Mes prix}}</a></li>
					<li><a href="#electrackComparePane" data-toggle="pill" id="bt_electrackComparePane"><i class="fas fa-balance-scale"></i> {{Comparatif}}</a></li>
				</ul>
				<div class="tab-content">
				<div class="tab-pane active" id="electrackPricesPane">
				<form class="form-horizontal" style="margin-top:10px;" onsubmit="return false;">
					<fieldset>
						<div class="form-group">
							<label class="col-sm-3 control-label">{{Type de contrat}}</label>
							<div class="col-sm-4">
								<select class="form-control" id="sel_electrackContractKind">
									<option value="">{{Pas de contrat (pas de calcul de coût)}}</option>
									<option value="base">{{Base : un seul prix}}</option>
									<option value="hphc">{{Heures pleines / heures creuses}}</option>
									<option value="tempo">{{Tempo}}</option>
									<option value="custom" class="electrackAdvanced">{{Personnalisé (plusieurs plages, week-end…)}}</option>
								</select>
							</div>
						</div>
						<div class="form-group electrackContractField">
							<label class="col-sm-3 control-label">{{Puissance souscrite (kVA)}}
								<sup><i class="fas fa-question-circle tooltips" title="{{Indiquée sur votre facture (ex. 6, 9, 12). Sert à comparer vos pics de puissance.}}"></i></sup>
							</label>
							<div class="col-sm-2"><input class="form-control" id="in_electrackKva" placeholder="9"></div>
						</div>
						<div class="form-group electrackContractField">
							<label class="col-sm-3 control-label">{{Mes prix sont}}</label>
							<div class="col-sm-6">
								<select class="form-control" id="sel_electrackTaxMode">
									<option value="ttc">{{Taxes comprises (TTC), comme sur la grille tarifaire du fournisseur}}</option>
									<option value="ht">{{Hors taxes (HT), comme sur le détail de ma facture}}</option>
								</select>
								<span class="help-block electrackTaxHelp">{{Hors taxes : le plugin ajoute l'accise et la TVA tout seul. Seule la CTA est à recopier de la facture.}}</span>
							</div>
						</div>
						<div class="form-group electrackContractTempo">
							<label class="col-sm-3 control-label">{{La couleur du jour vient}}</label>
							<div class="col-sm-6">
								<select class="form-control" id="sel_electrackTempoSource">
									<option value="cmd">{{d'un appareil Jeedom (téléinfo du compteur, autre plugin)}}</option>
									<option value="online">{{d'internet (service gratuit, aucune donnée envoyée)}}</option>
									<option value="manual">{{je la saisis moi-même}}</option>
								</select>
								<div class="electrackTempoCmd" style="margin-top:5px;">
									<div class="input-group">
										<input class="form-control roundedLeft" id="in_electrackTempoCmd" placeholder="{{Choisissez la commande qui donne la couleur}}">
										<span class="input-group-btn"><a class="btn btn-default roundedRight" id="bt_electrackTempoCmd"><i class="fas fa-list-alt"></i></a></span>
									</div>
									<span class="help-block" id="span_electrackTempoCandidates"></span>
								</div>
								<span class="help-block" id="span_electrackTempoOnline"></span>
							</div>
						</div>
					</fieldset>
				</form>
				<div class="electrackContractField">
					<legend><i class="fas fa-history"></i> {{Mes prix}}
						<sup><i class="fas fa-question-circle tooltips" title="{{Quand les prix changent, ajoutez-les avec leur date plutôt que de modifier les anciens : chaque kWh reste compté au prix de son époque.}}"></i></sup>
					</legend>
					<div style="margin-bottom:8px;">
						<a class="btn btn-default btn-sm" id="bt_electrackAddTariff"><i class="fas fa-plus-circle"></i> {{Mes prix ont changé}}</a>
						<span class="help-block" style="display:inline;margin-left:10px;">{{Les plus récents en premier. Pensez à sauvegarder (bouton vert en haut).}}</span>
					</div>
					<div id="div_electrackNewVersion" style="display:none;margin:8px 0;" class="form-inline">
						<label>{{À partir de quelle date ?}}</label>
						<input type="date" class="form-control input-sm" id="in_electrackNewVersionDate">
						<a class="btn btn-primary btn-sm" id="bt_electrackNewVersionOk">{{Continuer}}</a>
						<a class="btn btn-default btn-sm" id="bt_electrackNewVersionCancel">{{Annuler}}</a>
						<span class="help-block" style="display:inline;margin-left:8px;">{{La date d'effet figure sur la facture ou le courrier du fournisseur.}}</span>
					</div>
					<div id="div_electrackTariffs"></div>
				</div>
				<div class="electrackContractTempo" style="margin-top:15px;">
					<legend><i class="fas fa-palette"></i> {{Couleurs Tempo}}</legend>
					<div id="div_electrackTempoDays"></div>
				</div>
				</div><!-- /#electrackPricesPane -->
				<div class="tab-pane" id="electrackComparePane">
					<div id="div_electrackComparator" style="margin-top:10px;">
						<p class="text-muted">{{Le plugin rejoue votre consommation réelle des 12 derniers mois, demi-heure par demi-heure, avec chaque offre, et indique la moins chère pour vous. Saisissez les offres à partir de leur grille tarifaire.}}</p>
						<div id="div_electrackOffers"></div>
						<div style="margin:8px 0;">
							<select class="form-control input-sm" id="sel_electrackOfferKind" style="width:220px;display:inline-block;">
								<option value="base">{{Base}}</option>
								<option value="hphc">{{Heures pleines / creuses}}</option>
								<option value="tempo">{{Tempo}}</option>
								<option value="custom" class="electrackAdvanced">{{Personnalisée}}</option>
							</select>
							<a class="btn btn-default btn-sm" id="bt_electrackAddOffer"><i class="fas fa-plus-circle"></i> {{Ajouter une offre}}</a>
							<a class="btn btn-primary btn-sm" id="bt_electrackCompare"><i class="fas fa-balance-scale"></i> {{Comparer}}</a>
						</div>
						<div id="div_electrackOfferForm"></div>
						<div id="div_electrackCompare"></div>
					</div>
				</div><!-- /#electrackComparePane -->
				</div><!-- /.tab-content -->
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
				<legend style="margin-top:20px;"><i class="fas fa-heartbeat"></i> {{État des mesures}}</legend>
				<div id="healthtab">
				<div style="margin:10px 0;">
					<a class="btn btn-default btn-sm" id="bt_electrackHealthRefresh"><i class="fas fa-sync"></i> {{Actualiser}}</a>
					<span id="span_electrackCron" class="electrackAdvanced" style="margin-left:10px;"></span>
				</div>
				<div class="table-responsive">
					<table id="table_electrackHealth" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th>{{Appareil}}</th>
								<th>{{Mesure}}</th>
								<th>{{Dernière valeur reçue}}</th>
								<th class="electrackAdvanced">{{Dernière valeur enregistrée}}</th>
								<th>{{Passé à importer}} <sup><i class="fas fa-question-circle tooltips" title="{{Si Jeedom a gardé l'historique de cet appareil, il peut être importé : vos statistiques et le comparateur sont alors exploitables tout de suite. L'import se fait en tâche de fond, en quelques dizaines de minutes.}}"></i></sup></th>
								<th class="electrackAdvanced">{{Anomalies (24 h)}} <sup><i class="fas fa-question-circle tooltips" title="{{Valeurs écartées car impossibles, ou index qui recule (remise à zéro, changement de compteur). Le détail est dans le log du plugin.}}"></i></sup></th>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
				</div>
				</div>
			</div><!-- /.tabpanel #energytab-->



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
<?php include_file('desktop', 'group', 'js', 'electrack'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
