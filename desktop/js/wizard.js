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

/* Assistant de première configuration : compteur, appareils, contrat, récapitulatif. */

var electrackWizard = {
  step: 1,
  data: null,
  STEPS: ['{{Votre compteur}}', '{{Vos appareils}}', '{{Votre contrat}}', '{{Récapitulatif}}'],
  MAIN_ROLES: ['grid_import', 'grid', 'consumption']
}

function electrackWizardOpen() {
  electrack.ajax('wizardData', {}, function(data) {
    electrackWizard.data = data
    electrackWizard.step = 1
    electrack.roles = data.roles
    electrack.contractTemplates = data.templates
    electrackWizardRender()
    document.getElementById('div_electrackHome').style.display = 'none'
    document.getElementById('div_electrackWizard').style.display = ''
  })
}

function electrackWizardClose() {
  document.getElementById('div_electrackWizard').style.display = 'none'
  document.getElementById('div_electrackWizard').innerHTML = ''
  document.getElementById('div_electrackHome').style.display = ''
}

/* Appareils proposés : actifs et non calculés par un autre plugin. */
function electrackWizardDevices() {
  return electrackWizard.data.devices.filter(d => !d.derived && d.isEnable == 1)
}

function electrackWizardDevice(_eqLogic_id) {
  return electrackWizard.data.devices.find(d => d.eqLogic_id == _eqLogic_id)
}

function electrackWizardDate(_datetime) {
  if (!_datetime) return ''
  let p = _datetime.substr(0, 10).split('-')
  return p[2] + '/' + p[1] + '/' + p[0]
}

/* Plus ancienne date d'historique parmi les commandes choisies d'un appareil. */
function electrackWizardHistory(_device, _cmdIds) {
  let from = null
  for (const cmd of _device.P.concat(_device.E)) {
    if (_cmdIds.indexOf(String(cmd.id)) >= 0 && cmd.historyFrom && (from === null || cmd.historyFrom < from)) {
      from = cmd.historyFrom
    }
  }
  return from
}

function electrackWizardRender() {
  let html = '<legend><i class="fas fa-magic"></i> {{Assistant de configuration}}</legend>'
  html += '<ul class="nav nav-pills" style="margin-bottom:15px;">'
  electrackWizard.STEPS.forEach(function(label, index) {
    html += '<li class="' + (index + 1 == electrackWizard.step ? 'active' : 'disabled') + '"><a>' + (index + 1) + '. ' + label + '</a></li>'
  })
  html += '</ul>'
  html += '<div id="div_electrackWizardStep1" class="electrackWizardStep"></div>'
  html += '<div id="div_electrackWizardStep2" class="electrackWizardStep" style="display:none;"></div>'
  html += '<div id="div_electrackWizardStep3" class="electrackWizardStep" style="display:none;"></div>'
  html += '<div id="div_electrackWizardStep4" class="electrackWizardStep" style="display:none;"></div>'
  html += '<div style="margin-top:15px;">'
  html += '<a class="btn btn-default" id="bt_electrackWizardCancel"><i class="fas fa-times"></i> {{Annuler}}</a> '
  html += '<a class="btn btn-default" id="bt_electrackWizardPrev"><i class="fas fa-arrow-left"></i> {{Précédent}}</a> '
  html += '<a class="btn btn-primary" id="bt_electrackWizardNext">{{Suivant}} <i class="fas fa-arrow-right"></i></a>'
  html += '<a class="btn btn-success" id="bt_electrackWizardCreate" style="display:none;"><i class="fas fa-check"></i> {{Créer le compteur}}</a>'
  html += '</div>'
  let container = document.getElementById('div_electrackWizard')
  container.innerHTML = html
  electrackWizardStep1()
  electrackWizardStep2()
  electrackWizardStep3()
  electrackWizardShow()
}

function electrackWizardShow() {
  let step = electrackWizard.step
  let container = document.getElementById('div_electrackWizard')
  container.querySelectorAll('.nav-pills li').forEach(function(li, index) {
    li.className = (index + 1 == step) ? 'active' : ((index + 1 < step) ? '' : 'disabled')
  })
  for (let i = 1; i <= 4; i++) {
    document.getElementById('div_electrackWizardStep' + i).style.display = (i == step) ? '' : 'none'
  }
  document.getElementById('bt_electrackWizardPrev').style.display = (step > 1) ? '' : 'none'
  document.getElementById('bt_electrackWizardNext').style.display = (step < 4) ? '' : 'none'
  document.getElementById('bt_electrackWizardCreate').style.display = (step == 4) ? '' : 'none'
  if (step == 4) {
    electrackWizardStep4()
  }
}

/* Étape 1 : nom, objet, appareil qui mesure toute la maison */
function electrackWizardStep1() {
  let data = electrackWizard.data
  let html = '<form class="form-horizontal"><fieldset>'
  html += '<div class="form-group"><label class="col-sm-3 control-label">{{Nom du compteur}}</label>'
  html += '<div class="col-sm-4"><input class="form-control" id="in_electrackWizardName" value="' + (data.meters == 0 ? '{{Maison}}' : '') + '" placeholder="{{ex. Maison}}"></div></div>'
  html += '<div class="form-group"><label class="col-sm-3 control-label">{{Objet parent}} <sup><i class="fas fa-question-circle tooltips" title="{{Où afficher le compteur sur le dashboard.}}"></i></sup></label>'
  html += '<div class="col-sm-4"><select class="form-control" id="sel_electrackWizardObject"><option value="">{{Aucun}}</option>'
  data.objects.forEach(o => html += '<option value="' + o.id + '">' + electrack.escape(o.name) + '</option>')
  html += '</select></div></div>'
  html += '<div class="form-group"><label class="col-sm-3 control-label">{{Appareil qui mesure toute la maison}} <sup><i class="fas fa-question-circle tooltips" title="{{En général la téléinfo du Linky, ou une pince sur l\'arrivée générale. C\'est la référence : ce qui n\'est mesuré par aucun autre appareil apparaît en « non mesuré ».}}"></i></sup></label>'
  html += '<div class="col-sm-6"><select class="form-control" id="sel_electrackWizardMain"><option value="">{{Aucun : je n\'ai que des appareils séparés}}</option>'
  let devices = electrackWizardDevices().filter(d => d.P.length > 0 || d.E.length > 0)
  devices.sort((a, b) => (b.eqLogic_id == data.suggestedMain) - (a.eqLogic_id == data.suggestedMain))
  devices.forEach(function(d) {
    let live = electrackLiveText(d.P[0]) || electrackLiveText(d.E[0])
    html += '<option value="' + d.eqLogic_id + '"' + (d.eqLogic_id == data.suggestedMain ? ' selected' : '') + '>' + electrack.escape(d.name) + (live ? ' — ' + electrack.escape(live) : '') + (d.used ? ' ({{déjà suivi}})' : '') + '</option>'
  })
  html += '</select>'
  if (data.suggestedMain) {
    html += '<span class="help-block">{{Proposé d\'après son nom : vérifiez que c\'est bien lui.}}</span>'
  }
  html += '</div></div>'
  html += '<div id="div_electrackWizardMainCmds"></div>'
  html += '</fieldset></form>'
  document.getElementById('div_electrackWizardStep1').innerHTML = html
  electrackWizardMainCmds()
}

function electrackWizardMainCmds() {
  let div = document.getElementById('div_electrackWizardMainCmds')
  let device = electrackWizardDevice(document.getElementById('sel_electrackWizardMain').value)
  if (!device) {
    div.innerHTML = '<div class="alert alert-info col-sm-offset-3 col-sm-6">{{Pas de problème : le compteur additionnera vos appareils. Il n\'y aura simplement pas de « non mesuré ».}}</div><div class="clearfix"></div>'
    return
  }
  let html = '<div class="form-group"><label class="col-sm-3 control-label">{{En ce moment}}</label><div class="col-sm-6"><p class="form-control-static electrackLiveMain"></p>'
  html += '<span class="help-block">{{Ces valeurs doivent correspondre à ce qu\'affiche votre compteur.}}</span></div></div>'
  html += '<div class="form-group electrackAdvanced"><label class="col-sm-3 control-label">{{Ce qu\'il mesure}}</label><div class="col-sm-6"><select class="form-control" id="sel_electrackWizardMainRole">'
  electrackWizard.MAIN_ROLES.forEach(function(role) {
    let label = { grid_import: '{{L\'électricité achetée au réseau (cas habituel)}}', grid: '{{Le réseau, en valeur signée : + achat, − renvoi (pince, compteur bidirectionnel)}}', consumption: '{{La consommation totale de la maison}}' }[role]
    html += '<option value="' + role + '">' + label + '</option>'
  })
  html += '</select></div></div>'
  html += '<div class="form-group electrackAdvanced"><label class="col-sm-3 control-label">{{Mesure de puissance}}</label><div class="col-sm-6">' + electrackCmdSelect(device.P, 'P') + '</div></div>'
  html += '<div class="form-group electrackAdvanced"><label class="col-sm-3 control-label">{{Compteur kWh}} <sup><i class="fas fa-question-circle tooltips" title="{{L\'énergie cumulée (kWh), comme l\'index du compteur. Plus fiable que la puissance : rien n\'est perdu après une coupure.}}"></i></sup></label><div class="col-sm-6">' + electrackCmdSelect(device.E, 'E') + '</div></div>'
  html += '<div class="col-sm-offset-3 col-sm-6" id="div_electrackWizardMainHistory"></div><div class="clearfix"></div>'
  div.innerHTML = html
  electrackWizardMainHistory()
}

/* Valeur actuelle d'une commande, lisible : « 180 W », « 1 234 kWh ». */
function electrackLiveText(_cmd) {
  if (!_cmd || _cmd.value === null || _cmd.value === undefined || _cmd.value === '') return ''
  let value = Number(_cmd.value)
  let text = isNaN(value) ? String(_cmd.value) : value.toLocaleString(undefined, { maximumFractionDigits: (Math.abs(value) >= 100 ? 0 : 2) })
  return text + ' ' + (_cmd.unit || '')
}

/* Valeurs actuelles des mesures choisies dans une ligne (ou un bloc) d'appareil. */
function electrackLiveHtml(_device, _scope) {
  let parts = []
  _scope.querySelectorAll('.electrackDiscoverCmd').forEach(function(select) {
    let cmd = _device[select.getAttribute('data-kind')].find(c => String(c.id) == select.value)
    let text = electrackLiveText(cmd)
    if (text != '') parts.push(text)
  })
  return (parts.length > 0) ? parts.join(' · ') : '<span class="text-muted">{{aucune valeur}}</span>'
}

function electrackWizardMainHistory() {
  let device = electrackWizardDevice(document.getElementById('sel_electrackWizardMain').value)
  let div = document.getElementById('div_electrackWizardMainHistory')
  if (!device || !div) return
  let scope = document.getElementById('div_electrackWizardMainCmds')
  scope.querySelector('.electrackLiveMain').innerHTML = electrackLiveHtml(device, scope)
  let ids = Array.from(scope.querySelectorAll('.electrackDiscoverCmd')).map(s => s.value).filter(v => v != '')
  let from = electrackWizardHistory(device, ids)
  div.innerHTML = from ? '<span class="help-block"><i class="fas fa-history"></i> {{Historique Jeedom disponible depuis le}} ' + electrackWizardDate(from) + '</span>' : ''
}

/* Nom lisible d'un appareil : « Prise Serveurs » et, dessous, la pièce et le plugin. */
function electrackDeviceHtml(_device) {
  let match = /^\[(.*)\]\[(.*)\]$/.exec(_device.name)
  let name = match ? match[2] : _device.name
  let place = match ? match[1] : ''
  return '<strong>' + electrack.escape(name) + '</strong><small class="text-muted">' + electrack.escape(place) + ' · ' + electrack.escape(_device.plugin) + '</small>'
}

function electrackRoleLabel(_role) {
  const labels = { consumption: '{{Un appareil ou un circuit}}', production: '{{Ma production (solaire…)}}', grid_import: '{{Ce que j\'achète au réseau}}', grid_export: '{{Ce que je renvoie au réseau}}' }
  return labels[_role] || (electrack.roles[_role] || {}).name || _role
}

/* Ce que c'est : choix simples, les rôles réseau et batterie en mode avancé. */
function electrackRoleSelect(_cls) {
  const simple = { consumption: '{{Un appareil ou un circuit}}', production: '{{Ma production (solaire…)}}' }
  let html = '<select class="form-control input-sm ' + _cls + '">'
  for (const key in electrack.roles) {
    if (simple[key]) {
      html += '<option value="' + key + '">' + simple[key] + '</option>'
    } else if (electrackAdvanced) {
      html += '<option value="' + key + '">' + electrack.escape(electrack.roles[key].name) + '</option>'
    }
  }
  return html + '</select>'
}

/* Étape 2 : appareils mesurés */
function electrackWizardStep2() {
  let html = '<p>{{Cochez les appareils dont vous voulez suivre la consommation : prises connectées, modules sur un circuit, onduleur solaire… Vous pourrez en ajouter ou en retirer plus tard.}}</p>'
  html += '<div class="alert alert-warning">{{Ne cochez pas les « résumés » ni les totaux qui additionnent déjà d\'autres appareils : la même consommation serait comptée deux fois.}}</div>'
  html += '<div style="margin-bottom:8px;"><input class="form-control input-sm" id="in_electrackWizardFilter" placeholder="{{Rechercher un appareil}}" style="width:250px;display:inline-block;"> '
  html += '<span id="span_electrackWizardCount" class="text-muted" style="margin-left:10px;"></span></div>'
  html += '<div class="table-responsive" style="max-height:450px;overflow:auto;"><table class="table table-condensed" id="table_electrackWizardDevices"><thead><tr>'
  html += '<th style="width:30px;"></th><th>{{Appareil}}</th><th>{{En ce moment}}</th>'
  html += '<th class="electrackAdvanced">{{Mesure de puissance}}</th><th class="electrackAdvanced">{{Compteur kWh}}</th><th style="width:230px;">{{C\'est…}}</th></tr></thead><tbody>'
  electrackWizardDevices().forEach(function(d) {
    let notes = []
    if (d.used) notes.push('{{déjà suivi}}')
    if (d.P.some(c => c.apparent)) notes.push('{{puissance apparente (VA) : valeur approchée}}')
    html += '<tr data-id="' + d.eqLogic_id + '"><td><input type="checkbox" class="electrackWizardCheck"></td>'
    html += '<td class="electrackDevice">' + electrackDeviceHtml(d) + (notes.length > 0 ? '<small class="text-warning">' + notes.join(', ') + '</small>' : '') + '</td>'
    html += '<td class="electrackLive"></td>'
    html += '<td class="electrackAdvanced">' + electrackCmdSelect(d.P, 'P') + '</td><td class="electrackAdvanced">' + electrackCmdSelect(d.E, 'E') + '</td>'
    html += '<td>' + electrackRoleSelect('electrackDiscoverRole') + '</td></tr>'
  })
  html += '</tbody></table></div>'
  let div = document.getElementById('div_electrackWizardStep2')
  div.innerHTML = html
  div.querySelectorAll('tr[data-id]').forEach(function(tr) {
    let device = electrackWizardDevice(tr.getAttribute('data-id'))
    let select = tr.querySelector('.electrackDiscoverRole')
    select.value = device.role
    if (select.value == '') select.value = 'consumption'
    tr.querySelector('.electrackLive').innerHTML = electrackLiveHtml(device, tr)
  })
  electrackWizardCount()
}

function electrackWizardCount() {
  let n = document.querySelectorAll('#table_electrackWizardDevices .electrackWizardCheck:checked').length
  document.getElementById('span_electrackWizardCount').textContent = n + ' {{appareil(s) coché(s)}}'
}

/* Étape 3 : contrat */
function electrackWizardStep3() {
  let html = '<p>{{Le contrat sert à calculer vos coûts. Choisissez un modèle et recopiez les prix de votre facture (TTC). Vous pourrez ajouter un changement de prix ou un autre type de contrat plus tard, dans l\'onglet Contrat.}}</p>'
  html += '<form class="form-horizontal"><fieldset>'
  html += '<div class="form-group"><label class="col-sm-3 control-label">{{Type de contrat}}</label><div class="col-sm-4"><select class="form-control" id="sel_electrackWizardKind">'
  html += '<option value="">{{Pas de contrat pour l\'instant}}</option><option value="base">{{Base : un seul prix}}</option>'
  html += '<option value="hphc">{{Heures pleines / heures creuses}}</option><option value="tempo">{{Tempo}}</option></select></div></div>'
  html += '<div class="form-group electrackWizardContract"><label class="col-sm-3 control-label">{{Puissance souscrite (kVA)}}</label><div class="col-sm-2"><input class="form-control" id="in_electrackWizardKva" placeholder="9"></div></div>'
  html += '<div class="form-group electrackWizardTempo"><label class="col-sm-3 control-label">{{Couleur du jour Tempo}} <sup><i class="fas fa-question-circle tooltips" title="{{Commande Jeedom qui donne la couleur du jour, relevée chaque heure. Sans commande, la couleur se saisit à la main dans l\'onglet Contrat (les jours inconnus sont comptés en bleu).}}"></i></sup></label><div class="col-sm-6"><select class="form-control" id="sel_electrackWizardTempoCmd">'
  html += '<option value="">{{Aucune}}</option>'
  electrackWizard.data.tempoCmds.forEach(c => html += '<option value="' + electrack.escape(c.human) + '">' + electrack.escape(c.human) + ' ({{aujourd\'hui}} : ' + c.color + ')</option>')
  html += '</select>'
  if (electrackWizard.data.tempoCmds.length == 0) {
    html += '<span class="help-block">{{Aucune commande donnant la couleur du jour n\'a été trouvée.}}</span>'
  }
  html += '<div class="checkbox"><label><input type="checkbox" id="cb_electrackWizardTempoOnline"' + (electrackWizard.data.tempoOnline ? ' checked' : '') + '> {{Récupérer la couleur sur internet}}</label>'
  html += '<span class="help-block">{{Service gratuit api-couleur-tempo.fr : couleur du jour, du lendemain et des jours passés. Aucune donnée n\'est envoyée. Une commande Jeedom choisie au-dessus reste prioritaire.}}</span></div>'
  html += '</div></div>'
  html += '</fieldset></form>'
  html += '<div id="div_electrackWizardTariff" class="electrackWizardContract" style="max-width:800px;"></div>'
  document.getElementById('div_electrackWizardStep3').innerHTML = html
  electrackWizardKind()
}

function electrackWizardKind() {
  let kind = document.getElementById('sel_electrackWizardKind').value
  document.querySelectorAll('.electrackWizardContract').forEach(el => el.style.display = (kind == '') ? 'none' : '')
  document.querySelectorAll('.electrackWizardTempo').forEach(el => el.style.display = (kind == 'tempo') ? '' : 'none')
  let container = document.getElementById('div_electrackWizardTariff')
  container.innerHTML = ''
  if (kind != '') {
    electrackAddTariffCard({ start_date: electrackWizardTariffStart(), periods: (electrack.contractTemplates[kind] || {}).periods || [] }, false, kind, container)
    container.querySelectorAll('.bt_electrackRemoveTariff').forEach(el => el.remove())
  }
}

/* Date d'effet proposée : début de l'année du plus ancien historique, pour chiffrer l'import. */
function electrackWizardTariffStart() {
  let from = null
  electrackWizardSources().forEach(function(source) {
    if (source.historyFrom && (from === null || source.historyFrom < from)) from = source.historyFrom
  })
  let year = from ? from.substr(0, 4) : String(new Date().getFullYear())
  return year + '-01-01'
}

/* Sources choisies aux étapes 1 et 2 */
function electrackWizardSources() {
  let sources = []
  let taken = {}
  let main = electrackWizardDevice(document.getElementById('sel_electrackWizardMain').value)
  let add = function(device, scope, role) {
    let source = { role: role, displayName: device.name, power_cmd_id: '', energy_cmd_id: '' }
    let ids = []
    scope.querySelectorAll('.electrackDiscoverCmd').forEach(function(select) {
      // Une commande déjà prise (ex. compteur de l'étape 1 recoché) n'est pas comptée deux fois.
      if (select.value != '' && !taken[select.value]) {
        taken[select.value] = true
        source[(select.getAttribute('data-kind') == 'P') ? 'power_cmd_id' : 'energy_cmd_id'] = '#' + select.value + '#'
        ids.push(select.value)
      }
    })
    if (ids.length == 0) return
    source.historyFrom = electrackWizardHistory(device, ids)
    sources.push(source)
  }
  if (main) {
    add(main, document.getElementById('div_electrackWizardMainCmds'), document.getElementById('sel_electrackWizardMainRole').value)
  }
  document.querySelectorAll('#table_electrackWizardDevices tr[data-id]').forEach(function(tr) {
    if (tr.querySelector('.electrackWizardCheck').checked) {
      add(electrackWizardDevice(tr.getAttribute('data-id')), tr, tr.querySelector('.electrackDiscoverRole').value)
    }
  })
  return sources
}

/* Étape 4 : récapitulatif */
function electrackWizardStep4() {
  let sources = electrackWizardSources()
  let kind = document.getElementById('sel_electrackWizardKind').value
  let html = '<p><strong>{{Compteur}}</strong> : ' + electrack.escape(document.getElementById('in_electrackWizardName').value) + '</p>'
  html += '<table class="table table-condensed table-bordered" style="max-width:900px;"><thead><tr><th>{{Appareil}}</th><th>{{C\'est…}}</th><th class="electrackAdvanced">{{Mesure}}</th><th>{{Historique Jeedom}}</th></tr></thead><tbody>'
  let withHistory = 0
  sources.forEach(function(source) {
    let measure = []
    if (source.energy_cmd_id) measure.push('{{index}}')
    if (source.power_cmd_id) measure.push('{{puissance}}')
    if (source.historyFrom) withHistory++
    html += '<tr><td>' + electrack.escape(source.displayName) + '</td><td>' + electrack.escape(electrackRoleLabel(source.role)) + '</td>'
    html += '<td class="electrackAdvanced">' + measure.join(' + ') + '</td><td>' + (source.historyFrom ? '{{depuis le}} ' + electrackWizardDate(source.historyFrom) : '-') + '</td></tr>'
  })
  html += '</tbody></table>'
  html += '<p><strong>{{Contrat}}</strong> : ' + (kind == '' ? '{{aucun (pas de calcul de coût)}}' : electrack.escape(document.getElementById('sel_electrackWizardKind').selectedOptions[0].textContent)) + '</p>'
  if (withHistory > 0) {
    html += '<div class="checkbox"><label><input type="checkbox" id="cb_electrackWizardImport" checked> {{Importer l\'historique Jeedom de ces appareils}}</label>'
    html += '<span class="help-block">{{Les statistiques et le comparateur de contrats sont alors exploitables tout de suite. L\'import démarre une dizaine de minutes après la création, en tâche de fond (7 jours d\'historique toutes les 5 minutes). Suivi dans l\'onglet Santé.}}</span></div>'
  }
  html += '<div class="alert alert-info">{{Les premiers chiffres apparaissent dans les 10 minutes. Vous pourrez ensuite ranger les appareils par pièce, type ou groupe dans l\'onglet Sources.}}</div>'
  document.getElementById('div_electrackWizardStep4').innerHTML = html
}

function electrackWizardValidate(_step) {
  if (_step == 1 && document.getElementById('in_electrackWizardName').value.trim() == '') {
    return '{{Donnez un nom au compteur.}}'
  }
  if (_step == 1 && document.getElementById('sel_electrackWizardMain').value != '' && electrackWizardSources().length == 0) {
    return '{{Choisissez au moins une commande (puissance ou index) pour cet appareil.}}'
  }
  if (_step == 2 && electrackWizardSources().length == 0) {
    return '{{Choisissez au moins un appareil, ici ou à l\'étape précédente.}}'
  }
  if (_step == 3 && document.getElementById('sel_electrackWizardKind').value != '') {
    let card = document.querySelector('#div_electrackWizardTariff .electrackTariff')
    let empty = Array.from(card.querySelectorAll('.electrackTariffDefault, .electrackPeriodPrice, .electrackTempoPrice')).some(input => input.value.trim() == '')
    if (empty) {
      return '{{Renseignez tous les prix du kWh, ou choisissez « Pas de contrat pour l\'instant ».}}'
    }
  }
  return null
}

function electrackWizardCreate() {
  let kind = document.getElementById('sel_electrackWizardKind').value
  let contract = null
  if (kind != '') {
    contract = {
      kind: kind,
      kva: document.getElementById('in_electrackWizardKva').value,
      tempo_cmd_id: (kind == 'tempo') ? document.getElementById('sel_electrackWizardTempoCmd').value : '',
      tariffs: [electrackReadTariff(document.querySelector('#div_electrackWizardTariff .electrackTariff'))]
    }
  }
  let importBox = document.getElementById('cb_electrackWizardImport')
  let data = {
    name: document.getElementById('in_electrackWizardName').value.trim(),
    object_id: document.getElementById('sel_electrackWizardObject').value,
    sources: electrackWizardSources().map(s => ({ name: '', role: s.role, power_cmd_id: s.power_cmd_id, energy_cmd_id: s.energy_cmd_id })),
    contract: contract,
    importHistory: importBox ? importBox.checked : false,
    tempoOnline: (kind == 'tempo' && document.getElementById('cb_electrackWizardTempoOnline').checked)
  }
  let button = document.getElementById('bt_electrackWizardCreate')
  button.classList.add('disabled')
  electrack.ajax('wizardCreate', { data: JSON.stringify(data) }, function(result) {
    jeedomUtils.showAlert({ message: '{{Compteur créé.}}', level: 'success' })
    window.location.href = 'index.php?v=d&m=electrack&p=electrack&id=' + result.id
  })
  setTimeout(() => button.classList.remove('disabled'), 2000)
}

/* Événements */
document.querySelector('.eqLogicThumbnailDisplay').addEventListener('click', function(event) {
  let target
  if (event.target.closest('#bt_electrackWizard') || event.target.closest('#bt_electrackWizardStart')) {
    electrackWizardOpen()
    return
  }
  if (event.target.closest('#bt_electrackWizardCancel')) {
    electrackWizardClose()
    return
  }
  if (event.target.closest('#bt_electrackWizardPrev')) {
    electrackWizard.step = Math.max(1, electrackWizard.step - 1)
    electrackWizardShow()
    return
  }
  if (event.target.closest('#bt_electrackWizardNext')) {
    let error = electrackWizardValidate(electrackWizard.step)
    if (error) {
      jeedomUtils.showAlert({ message: error, level: 'warning' })
      return
    }
    if (electrackWizard.step == 2 && document.querySelectorAll('#div_electrackWizardTariff .electrackTariff').length > 0) {
      // Date d'effet recalculée d'après les appareils choisis.
      document.querySelector('#div_electrackWizardTariff .electrackTariffDate').value = electrackWizardTariffStart()
    }
    electrackWizard.step = Math.min(4, electrackWizard.step + 1)
    electrackWizardShow()
    return
  }
  if (target = event.target.closest('#bt_electrackWizardCreate')) {
    if (!target.classList.contains('disabled')) {
      electrackWizardCreate()
    }
  }
})

document.querySelector('.eqLogicThumbnailDisplay').addEventListener('change', function(event) {
  if (event.target.id == 'sel_electrackWizardMain') {
    electrackWizardMainCmds()
  } else if (event.target.closest('#div_electrackWizardMainCmds .electrackDiscoverCmd')) {
    electrackWizardMainHistory()
  } else if (event.target.id == 'sel_electrackWizardKind') {
    electrackWizardKind()
  } else if (event.target.classList.contains('electrackWizardCheck')) {
    electrackWizardCount()
  } else if (event.target.closest('#table_electrackWizardDevices .electrackDiscoverCmd')) {
    // Choisir une mesure coche l'appareil.
    let tr = event.target.closest('tr')
    tr.querySelector('.electrackWizardCheck').checked = true
    tr.querySelector('.electrackLive').innerHTML = electrackLiveHtml(electrackWizardDevice(tr.getAttribute('data-id')), tr)
    electrackWizardCount()
  }
})

document.querySelector('.eqLogicThumbnailDisplay').addEventListener('input', function(event) {
  if (event.target.id != 'in_electrackWizardFilter') return
  let filter = event.target.value.toLowerCase()
  document.querySelectorAll('#table_electrackWizardDevices tr[data-id]').forEach(function(tr) {
    tr.style.display = (filter == '' || electrackWizardDevice(tr.getAttribute('data-id')).name.toLowerCase().indexOf(filter) >= 0) ? '' : 'none'
  })
})
