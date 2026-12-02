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

/* Permet la réorganisation des commandes dans l'équipement */
$("#table_cmd").sortable({
  axis: "y",
  cursor: "move",
  items: ".cmd",
  placeholder: "ui-state-highlight",
  tolerance: "intersect",
  forcePlaceholderSize: true
})

/* Fonction permettant l'affichage des commandes dans l'équipement */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">'
  tr += '<option value="">{{Aucune}}</option>'
  tr += '</select>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '<div style="margin-top:7px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="Unité" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i></td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  jeedom.eqLogic.buildSelectCmd({
    id: $('.eqLogicAttr[data-l1key=id]').value(),
    filter: { type: 'info' },
    error: function (error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' })
    },
    success: function (result) {
      tr.find('.cmdAttr[data-l1key=value]').append(result)
      tr.setValues(_cmd, '.cmdAttr')
      jeedom.cmd.changeType(tr, init(_cmd.subType))
    }
  })
}

/* ************************************************************************
 * Sources et santé du compteur
 * ************************************************************************/

var electrack = {
  roles: {},
  taxonomy: { types: [], groups: [], categories: {}, objects: [] },
  discovered: [],
  ajax: function(_action, _data, _success, _async, _error) {
    _data = _data || {}
    _data.action = _action
    domUtils.ajax({
      type: 'POST',
      url: 'plugins/electrack/core/ajax/electrack.ajax.php',
      data: _data,
      dataType: 'json',
      async: (_async !== false),
      global: false,
      error: function(error) {
        jeedomUtils.showAlert({ message: error.message, level: 'danger' })
        if (typeof _error === 'function') _error()
      },
      success: function(data) {
        if (data.state != 'ok') {
          jeedomUtils.showAlert({ message: data.result, level: 'danger' })
          if (typeof _error === 'function') _error()
          return
        }
        if (typeof _success === 'function') {
          _success(data.result)
        }
      }
    })
  },
  eqLogicId: function() {
    return document.querySelector('.eqLogicAttr[data-l1key="id"]').value
  },
  escape: function(_text) {
    let div = document.createElement('div')
    div.textContent = (_text === null || _text === undefined) ? '' : _text
    return div.innerHTML
  },
  roleOptions: function() {
    let html = ''
    for (let key in electrack.roles) {
      html += '<option value="' + key + '">' + electrack.escape(electrack.roles[key].name) + '</option>'
    }
    return html
  }
}

/* Appelé par le core à l'ouverture d'un compteur */
function printEqLogic(_eqLogic) {
  document.querySelector('#table_electrackSources tbody').innerHTML = ''
  document.querySelector('#table_electrackHealth tbody').innerHTML = ''
  document.querySelector('#table_electrackEnergy tbody').innerHTML = ''
  document.getElementById('div_electrackBalance').innerHTML = ''
  document.getElementById('div_electrackDiscover').style.display = 'none'
  // Rien ne doit passer d'un équipement à l'autre (Jeedom ne recharge pas la page entre deux).
  electrack.contractDirty = false
  electrack.contractInfo = null
  for (const id of ['div_electrackTariffs', 'div_electrackOfferForm', 'div_electrackCompare', 'div_electrackOffers', 'div_electrackHints', 'div_electrackContractSummary']) {
    document.getElementById(id).innerHTML = ''
  }
  document.getElementById('sel_electrackContractKind').value = ''
  const isNew = (_eqLogic.id == undefined || _eqLogic.id == '')
  const isLevel = (_eqLogic.configuration && _eqLogic.configuration.level && _eqLogic.configuration.level != '')
  // Le niveau n'est pas un champ du formulaire : retenu pour la sauvegarde.
  electrack.level = isLevel ? _eqLogic.configuration.level : ''
  document.querySelector('.electrackNeedSave').style.display = (isNew && !isLevel) ? '' : 'none'
  document.querySelector('.electrackIsLevel').style.display = 'none'
  document.querySelector('.electrackSources').style.display = (isNew || isLevel) ? 'none' : ''
  document.querySelectorAll('.electrackMeterOnly').forEach(el => el.style.display = isLevel ? 'none' : '')
  // Compteur : Mes appareils, Mon contrat, Suivi ; onglets techniques en mode avancé.
  // Équipement de niveau : seulement les onglets Équipement et Commandes.
  for (const id of ['bt_electrackSourcesTab', 'bt_electrackContractTab', 'bt_electrackEnergyTab']) {
    document.getElementById(id).closest('li').style.display = isLevel ? 'none' : ''
  }
  // Dupliquer un équipement de niveau n'a pas de sens (il suivrait la même pièce ou le même groupe).
  document.querySelectorAll('.eqLogicAction[data-action="copy"]').forEach(el => el.style.display = isLevel ? 'none' : '')
  // Onglet Commandes : équipements de niveau et mode avancé.
  document.querySelectorAll('.electrackTechTab').forEach(li => li.style.display = (isLevel || electrackAdvanced) ? '' : 'none')
  // Jeedom ouvre ensuite le premier onglet de la liste (« Mes appareils », masqué pour un
  // équipement de niveau) : on corrige juste après, si l'onglet ouvert est masqué.
  setTimeout(function() {
    let active = document.querySelector('.eqLogic .nav-tabs li.active')
    if (!active || active.style.display == 'none') {
      document.getElementById('bt_electrackEqLogicTab').click()
    }
  }, 0)
  electrackGroupLoadMembers(_eqLogic)
  if (isNew || isLevel) {
    return
  }
  electrackLoadSources()
  // Après un rafraîchissement, Jeedom rouvre le dernier onglet sans clic : on charge son contenu.
  setTimeout(electrackLoadActiveTab, 100)
}

function electrackLoadActiveTab() {
  const loaders = { contracttab: electrackLoadContract, energytab: electrackLoadEnergy }
  for (const id in loaders) {
    let pane = document.getElementById(id)
    if (pane && pane.classList.contains('active')) {
      loaders[id]()
    }
  }
}

/* Appelé par le core à la sauvegarde : enregistre aussi les appareils */
function saveEqLogic(_eqLogic) {
  if (_eqLogic.id == undefined || _eqLogic.id == '') {
    return _eqLogic
  }
  if (electrack.level) {
    if (electrack.level == 'group') electrackGroupSaveMembers(_eqLogic)
    return _eqLogic
  }
  let sources = []
  document.querySelectorAll('#table_electrackSources tbody tr.electrackSource').forEach(function(tr) {
    sources.push(tr.getJeeValues('.sourceAttr')[0])
  })
  // En cas d'échec, la sauvegarde s'arrête là : le message reste affiché et rien n'est perdu.
  let failed = false
  electrack.ajax('saveSources', { eqLogic_id: _eqLogic.id, sources: JSON.stringify(sources) }, null, false, () => failed = true)
  if (failed || electrackSaveContractNow() === false) {
    jeeFrontEnd.modifyWithoutSave = true
    throw new Error('electrack : sauvegarde interrompue')
  }
  return _eqLogic
}

/* Au premier affichage, le formulaire est propre ; après une suggestion appliquée, une saisie en cours reste signalée. */
function electrackLoadSources(_keepModified) {
  let modified = _keepModified ? jeeFrontEnd.modifyWithoutSave : false
  electrack.ajax('getSources', { eqLogic_id: electrack.eqLogicId() }, function(result) {
    electrack.roles = result.roles
    electrack.taxonomy = result.taxonomy
    electrackGroupsDatalist()
    document.querySelector('#table_electrackSources tbody').innerHTML = ''
    result.sources.forEach(source => electrackAddSourceRow(source))
    electrackSortSources()
    electrackApplyPendingInverts(result.invertPending)
    electrackRenderHints(result.hints)
    // Une saisie faite pendant le chargement (autre onglet) reste signalée.
    jeeFrontEnd.modifyWithoutSave = modified
  })
}

/* Inversion acceptée, pas encore faite (prochain passage, 5 minutes) : case fixée. */
function electrackApplyPendingInverts(_pending) {
  for (const id in (_pending || {})) {
    let tr = Array.from(document.querySelectorAll('#table_electrackSources tr.electrackSource')).find(t => t.querySelector('.sourceAttr[data-l1key="id"]').value == id)
    if (!tr) continue
    let box = tr.querySelector('.sourceAttr[data-l1key="invert"]')
    box.checked = (_pending[id] == 1)
    box.disabled = true
    box.closest('label').title = '{{Correction en cours : elle sera faite dans les 5 minutes.}}'
  }
}

/* Réglages à vérifier, détectés sur les mesures */
function electrackRenderHints(_hints) {
  let div = document.getElementById('div_electrackHints')
  div.innerHTML = ''
  ;(_hints || []).forEach(function(hint) {
    let action = (hint.type == 'invert') ? '{{Corriger le signe}}' : '{{Le brancher dessus}}'
    div.insertAdjacentHTML('beforeend', '<div class="alert alert-warning" style="margin-bottom:6px;" data-key="' + electrack.escape(hint.key) + '">'
      + '<i class="fas fa-lightbulb"></i> ' + electrack.escape(hint.text)
      + ' <a class="btn btn-xs btn-success bt_electrackHintApply" style="margin-left:6px;">' + action + '</a>'
      + ' <a class="btn btn-xs btn-default bt_electrackHintDismiss">{{Ce n\'est pas le cas}}</a></div>')
  })
}

document.getElementById('div_electrackHints').addEventListener('click', function(event) {
  let button = event.target.closest('.bt_electrackHintApply, .bt_electrackHintDismiss')
  if (!button) return
  let key = button.closest('.alert').getAttribute('data-key')
  if (button.classList.contains('bt_electrackHintDismiss')) {
    electrack.ajax('dismissHint', { key: key }, () => button.closest('.alert').remove())
    return
  }
  if (jeeFrontEnd.modifyWithoutSave) {
    jeedomUtils.showAlert({ message: '{{Sauvegardez d\'abord vos modifications en cours.}}', level: 'warning' })
    return
  }
  electrack.ajax('applyHint', { eqLogic_id: electrack.eqLogicId(), key: key }, function(result) {
    jeedomUtils.showAlert({ message: (result.type == 'invert')
      ? '{{C\'est noté : le signe sera corrigé dans les 5 minutes, et l\'énergie des derniers jours recalculée.}}'
      : '{{C\'est fait : l\'appareil est maintenant branché sur ce circuit.}}', level: 'success' })
    electrackLoadSources(true)
  })
})

/* Appareils de consommation proposés comme « branché sur » */
function electrackParentOptions(_self_id) {
  let html = '<option value="">{{Directement sur le compteur}}</option>'
  document.querySelectorAll('#table_electrackSources tr.electrackSource').forEach(function(tr) {
    let id = tr.querySelector('.sourceAttr[data-l1key="id"]').value
    if (id != '' && id != _self_id && tr.querySelector('.sourceAttr[data-l1key="role"]').value == 'consumption') {
      html += '<option value="' + id + '">' + electrack.escape(electrackSourceName(tr)) + '</option>'
    }
  })
  return html
}

function electrackSourceName(_editor) {
  let input = _editor.querySelector('.sourceAttr[data-l1key="name"]')
  return (input.value.trim() != '') ? input.value.trim() : (input.getAttribute('data-auto') || '{{Nouvel appareil}}')
}

electrack.uid = 0

function electrackAddSourceRow(_source) {
  _source = _source || { role: 'consumption', isEnable: 1, invert: 0 }
  let key = 'src' + (++electrack.uid)
  let tbody = document.querySelector('#table_electrackSources tbody')
  // Résumé
  let summary = document.createElement('tr')
  summary.className = 'electrackSourceSummary cursor'
  summary.setAttribute('data-key', key)
  summary.innerHTML = '<td class="electrackSummaryName"></td><td class="electrackSummaryRole"></td><td class="electrackLive"></td><td class="electrackSummaryDate"></td><td><i class="fas fa-chevron-down"></i></td>'
  // Éditeur
  let editor = document.createElement('tr')
  editor.className = 'electrackSource'
  editor.setAttribute('data-key', key)
  editor.style.display = 'none'
  let auto = _source.autoObject ? '{{Comme dans Jeedom}} (' + electrack.escape(_source.autoObject) + ')' : '{{Comme dans Jeedom}}'
  let objects = '<option value="">' + auto + '</option>'
  electrack.taxonomy.objects.forEach(o => objects += '<option value="' + o.id + '">' + '&nbsp;&nbsp;'.repeat(o.depth) + electrack.escape(o.name) + '</option>')
  let jeedomCats = _source.jeedomCategories || []
  let categories = '<option value="">' + ((jeedomCats.length == 1) ? '{{Comme dans Jeedom}} (' + electrack.escape(electrack.taxonomy.categories[jeedomCats[0]] || jeedomCats[0]) + ')' : '{{À choisir}}') + '</option>'
  for (const k in electrack.taxonomy.categories) categories += '<option value="' + k + '">' + electrack.escape(electrack.taxonomy.categories[k]) + '</option>'
  let html = '<td colspan="5" style="background:var(--bg-modal-color, rgba(128,128,128,0.06));padding:10px 15px;">'
  html += '<input class="sourceAttr" data-l1key="id" style="display:none;">'
  html += '<div class="row">'
  html += '<div class="col-sm-3"><label>{{Nom}}</label><input class="sourceAttr form-control input-sm" data-l1key="name" data-auto="' + electrack.escape(_source.displayName || '') + '" placeholder="' + electrack.escape(_source.displayName || '{{Nom de l\'appareil}}') + '"></div>'
  html += '<div class="col-sm-3"><label>{{C\'est…}}</label>' + electrackRoleSelect('sourceAttr', _source.role, 'data-l1key="role"') + '</div>'
  html += '<div class="col-sm-3"><label>{{Pièce}}</label><select class="sourceAttr form-control input-sm" data-l1key="object_id">' + objects + '</select></div>'
  html += '<div class="col-sm-3"><label>{{Type d\'appareil}} <sup><i class="fas fa-question-circle tooltips" title="{{Sert aux totaux par type (chauffage, électroménager…) de la page d\'accueil.}}"></i></sup></label><select class="sourceAttr form-control input-sm electrackTypeSelect" data-l1key="type_id">' + electrackTypeOptions() + '</select></div>'
  html += '</div><div class="row" style="margin-top:6px;">'
  html += '<div class="col-sm-6"><label>{{Groupes}} <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Regroupements libres (ex. Serveurs, Noël), séparés par des virgules. Un groupe inconnu est créé.}}"></i></sup></label><input class="sourceAttr form-control input-sm" data-l1key="groups" list="dl_electrackGroups" placeholder="{{ex. Serveurs, Noël}}"></div>'
  html += '<div class="col-sm-3 electrackAdvanced"><label>{{Catégorie}}</label><select class="sourceAttr form-control input-sm" data-l1key="category">' + categories + '</select></div>'
  html += '<div class="col-sm-3 electrackAdvanced"><label>{{Branché sur}} <sup><i class="fas fa-question-circle tooltips" title="{{Seulement si cet appareil est déjà mesuré par un autre (ex. une prise sur un circuit mesuré par un module). Sinon : directement sur le compteur.}}"></i></sup></label><select class="sourceAttr form-control input-sm" data-l1key="parent_id">' + electrackParentOptions(_source.id) + '</select></div>'
  html += '</div>'
  html += '<div class="electrackAdvanced" style="margin-top:8px;border-top:1px dashed rgba(128,128,128,0.4);padding-top:8px;"><div class="row">'
  for (const kind of ['power', 'energy']) {
    let label = (kind == 'power') ? '{{Mesure de puissance (W)}}' : '{{Compteur kWh}}'
    html += '<div class="col-sm-4"><label>' + label + '</label><div class="input-group">'
    html += '<input class="sourceAttr form-control input-sm roundedLeft" data-l1key="' + kind + '_cmd_id" placeholder="{{Aucune}}">'
    html += '<span class="input-group-btn"><a class="btn btn-default btn-sm roundedRight bt_electrackSelectCmd" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a></span></div></div>'
  }
  html += '<div class="col-sm-4"><label>{{Contrôles}}</label><div>'
  html += '<label class="checkbox-inline"><input type="checkbox" class="sourceAttr" data-l1key="isEnable">{{Suivi actif}}</label> '
  html += '<label class="checkbox-inline"><input type="checkbox" class="sourceAttr" data-l1key="invert">{{Valeurs à l\'envers}} <sup><i class="fas fa-question-circle tooltips" title="{{À cocher si l\'appareil donne en négatif ce qui devrait être positif (module monté à l\'envers, onduleur…).}}"></i></sup></label></div>'
  html += '<input class="sourceAttr form-control input-sm" data-l1key="max_power" placeholder="{{Puissance max (W)}}" title="{{Au-delà, une valeur est jugée impossible et écartée. Vide = 36 000 W.}}" style="width:48%;display:inline-block;"> '
  html += '<input class="sourceAttr form-control input-sm" data-l1key="max_gap" placeholder="{{Éteint après (s)}}" title="{{Sans nouvelle valeur pendant ce délai, l\'appareil est considéré comme sans mesure. Vide = 20 minutes.}}" style="width:48%;display:inline-block;">'
  html += '</div></div></div>'
  html += '<div style="margin-top:8px;"><a class="btn btn-default btn-xs bt_electrackCloseSource"><i class="fas fa-chevron-up"></i> {{Fermer}}</a> '
  html += '<a class="btn btn-danger btn-xs bt_electrackRemoveSource"><i class="fas fa-trash"></i> {{Retirer cet appareil}}</a></div>'
  html += '</td>'
  editor.innerHTML = html
  tbody.appendChild(summary)
  tbody.appendChild(editor)
  let values = Object.assign({}, _source)
  values.energy_cmd_id = _source.energy_cmd || _source.energy_cmd_id || ''
  values.power_cmd_id = _source.power_cmd || _source.power_cmd_id || ''
  values.parent_id = _source.parent_id || ''
  // Avant setJeeValues : ses événements « change » redessinent déjà le résumé.
  electrack.sourceData = electrack.sourceData || {}
  electrack.sourceData[key] = _source
  editor.setJeeValues(values, '.sourceAttr')
  electrackRenderSummary(key)
  if (!_source.id) {
    jeeFrontEnd.modifyWithoutSave = true
  }
  return key
}

/* Temps écoulé lisible : « il y a 3 min » */
function electrackAgo(_date) {
  if (!_date) return ''
  let seconds = (Date.now() - new Date(_date.replace(' ', 'T')).getTime()) / 1000
  if (seconds < 90) return '{{à l\'instant}}'
  if (seconds < 5400) return '{{il y a %s}}'.replace('%s', Math.round(seconds / 60) + ' min')
  if (seconds < 172800) return '{{il y a %s}}'.replace('%s', Math.round(seconds / 3600) + ' h')
  return '{{il y a %s}}'.replace('%s', Math.round(seconds / 86400) + ' {{jours}}')
}

function electrackRenderSummary(_key) {
  let summary = document.querySelector('tr.electrackSourceSummary[data-key="' + _key + '"]')
  let editor = document.querySelector('tr.electrackSource[data-key="' + _key + '"]')
  let source = electrack.sourceData[_key] || {}
  let role = editor.querySelector('.sourceAttr[data-l1key="role"]').value
  const icons = { consumption: 'fa-plug', production: 'fa-solar-panel', grid_import: 'fa-bolt', grid_export: 'fa-bolt', grid: 'fa-bolt', battery: 'fa-car-battery', battery_charge: 'fa-car-battery', battery_discharge: 'fa-car-battery' }
  let depth = 0
  for (let parent = editor.querySelector('.sourceAttr[data-l1key="parent_id"]').value, i = 0; parent != '' && i < 10; i++) {
    let parentEditor = Array.from(document.querySelectorAll('#table_electrackSources tr.electrackSource')).find(tr => tr.querySelector('.sourceAttr[data-l1key="id"]').value == parent)
    if (!parentEditor) break
    depth++
    parent = parentEditor.querySelector('.sourceAttr[data-l1key="parent_id"]').value
  }
  let enabled = editor.querySelector('.sourceAttr[data-l1key="isEnable"]').checked
  summary.querySelector('.electrackSummaryName').innerHTML = '<span style="padding-left:' + (depth * 25) + 'px;">' + (depth > 0 ? '<i class="fas fa-level-up-alt fa-rotate-90 text-muted"></i> ' : '') + '<i class="fas ' + (icons[role] || 'fa-plug') + '"></i> ' + electrack.escape(electrackSourceName(editor)) + '</span>' + (enabled ? '' : ' <span class="label label-default">{{suivi désactivé}}</span>')
  summary.querySelector('.electrackSummaryRole').textContent = electrackRoleLabel(role)
  let parts = []
  for (const kind of ['power', 'energy']) {
    if (source[kind + '_value'] !== null && source[kind + '_value'] !== undefined && source[kind + '_value'] !== '' && editor.querySelector('.sourceAttr[data-l1key="' + kind + '_cmd_id"]').value != '') {
      parts.push(electrack.escape(electrackLiveText({ value: source[kind + '_value'], unit: source[kind + '_unit'] })))
    }
  }
  summary.querySelector('.electrackLive').innerHTML = (parts.length > 0) ? parts.join(' · ') : '<span class="text-muted">-</span>'
  let date = [source.power_date, source.energy_date].filter(d => d).sort().pop()
  let old = date && (Date.now() - new Date(date.replace(' ', 'T')).getTime()) > 3600000
  summary.querySelector('.electrackSummaryDate').innerHTML = !date ? (source.id ? '' : '<span class="text-info">{{à sauvegarder}}</span>') : (old ? '<span class="text-warning"><i class="fas fa-exclamation-triangle"></i> ' + electrackAgo(date) + '</span>' : '<span class="text-success"><i class="fas fa-check"></i> ' + electrackAgo(date) + '</span>')
}

/* Ordre : arrivée réseau, production et batterie, puis appareils sous leur parent. */
function electrackSortSources() {
  let tbody = document.querySelector('#table_electrackSources tbody')
  let editors = Array.from(tbody.querySelectorAll('tr.electrackSource'))
  let info = editors.map(tr => ({ tr: tr, key: tr.getAttribute('data-key'), id: tr.querySelector('.sourceAttr[data-l1key="id"]').value, parent: tr.querySelector('.sourceAttr[data-l1key="parent_id"]').value, role: tr.querySelector('.sourceAttr[data-l1key="role"]').value }))
  let ordered = []
  const rank = r => (r == 'consumption') ? 2 : ((r.indexOf('grid') == 0) ? 0 : 1)
  info.filter(i => i.role != 'consumption').sort((a, b) => rank(a.role) - rank(b.role)).forEach(i => ordered.push(i))
  let visit = function(parent) {
    info.filter(i => i.role == 'consumption' && i.parent == parent && ordered.indexOf(i) < 0).forEach(function(i) {
      ordered.push(i)
      if (i.id != '') visit(i.id)
    })
  }
  visit('')
  info.filter(i => ordered.indexOf(i) < 0).forEach(i => ordered.push(i))
  ordered.forEach(function(i) {
    tbody.appendChild(tbody.querySelector('tr.electrackSourceSummary[data-key="' + i.key + '"]'))
    tbody.appendChild(i.tr)
    electrackRenderSummary(i.key)
  })
}

/* Événements de l'onglet Mes appareils */
document.getElementById('sourcestab').addEventListener('click', function(event) {
  let target
  if (target = event.target.closest('tr.electrackSourceSummary')) {
    let editor = document.querySelector('tr.electrackSource[data-key="' + target.getAttribute('data-key') + '"]')
    let open = editor.style.display == 'none'
    editor.style.display = open ? '' : 'none'
    target.querySelector('.fa-chevron-down, .fa-chevron-up').className = 'fas ' + (open ? 'fa-chevron-up' : 'fa-chevron-down')
    if (open) {
      // Liste « branché sur » à jour (appareils ajoutés ou renommés entre-temps).
      let select = editor.querySelector('.sourceAttr[data-l1key="parent_id"]')
      let value = select.value
      select.innerHTML = electrackParentOptions(editor.querySelector('.sourceAttr[data-l1key="id"]').value)
      select.value = value
    }
    return
  }
  if (target = event.target.closest('.bt_electrackCloseSource')) {
    let key = target.closest('tr').getAttribute('data-key')
    document.querySelector('tr.electrackSourceSummary[data-key="' + key + '"]').click()
    return
  }
  if (target = event.target.closest('#bt_electrackAddSource')) {
    let key = electrackAddSourceRow(null)
    document.querySelector('tr.electrackSourceSummary[data-key="' + key + '"]').click()
    return
  }
  if (target = event.target.closest('.bt_electrackSelectCmd')) {
    let input = target.closest('.input-group').querySelector('input')
    jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'numeric' } }, function(result) {
      input.value = result.human
      jeeFrontEnd.modifyWithoutSave = true
    })
    return
  }
  if (target = event.target.closest('.bt_electrackRemoveSource')) {
    let editor = target.closest('tr')
    let key = editor.getAttribute('data-key')
    let id = editor.querySelector('.sourceAttr[data-l1key="id"]').value
    let remove = function() {
      document.querySelector('tr.electrackSourceSummary[data-key="' + key + '"]').remove()
      editor.remove()
    }
    if (id == '') {
      remove()
      return
    }
    jeeDialog.confirm('{{Retirer cet appareil ? Ses mesures enregistrées seront supprimées.}}', function(result) {
      if (result) {
        electrack.ajax('removeSource', { eqLogic_id: electrack.eqLogicId(), id: id }, remove)
      }
    })
    return
  }
  if (target = event.target.closest('#bt_electrackDiscover')) {
    electrack.ajax('wizardData', {}, function(data) {
      electrack.picker = data.devices.filter(d => !d.derived && d.isEnable == 1)
      document.getElementById('div_electrackPicker').innerHTML = electrackPickerHtml(electrack.picker, 'table_electrackPicker')
      electrackPickerInit('table_electrackPicker', electrack.picker)
      document.getElementById('div_electrackDiscover').style.display = ''
    })
    return
  }
  if (target = event.target.closest('#bt_electrackDiscoverClose')) {
    document.getElementById('div_electrackDiscover').style.display = 'none'
    return
  }
  if (target = event.target.closest('#bt_electrackDiscoverAdd')) {
    electrackAddPicked()
    return
  }
})

document.getElementById('sourcestab').addEventListener('change', function(event) {
  let editor = event.target.closest('tr.electrackSource')
  if (editor && event.target.classList.contains('sourceAttr')) {
    let key = editor.getAttribute('data-key')
    if (['role', 'parent_id'].indexOf(event.target.getAttribute('data-l1key')) >= 0) {
      electrackSortSources()
    } else {
      electrackRenderSummary(key)
    }
  }
})

document.getElementById('sourcestab').addEventListener('input', function(event) {
  let editor = event.target.closest('tr.electrackSource')
  if (editor && event.target.getAttribute('data-l1key') == 'name') {
    electrackRenderSummary(editor.getAttribute('data-key'))
  }
})

function electrackAddPicked() {
  let picked = electrackPickerSources('table_electrackPicker', electrack.picker)
  if (picked.length == 0) {
    jeedomUtils.showAlert({ message: '{{Cochez au moins un appareil.}}', level: 'warning' })
    return
  }
  picked.forEach(function(source) {
    electrackAddSourceRow(source)
  })
  electrackSortSources()
  document.getElementById('div_electrackDiscover').style.display = 'none'
  jeedomUtils.showAlert({ message: picked.length + ' {{appareil(s) ajouté(s). Pensez à sauvegarder.}}', level: 'success' })
}

/* Suivi (énergie et état des mesures) */
document.getElementById('bt_electrackHealthRefresh').addEventListener('click', electrackLoadHealth)

function electrackLoadHealth() {
  if (electrack.eqLogicId() == '') return // équipement pas encore affiché
  electrack.ajax('health', { eqLogic_id: electrack.eqLogicId() }, function(result) {
    let cron = result.cron
    let span = document.getElementById('span_electrackCron')
    if (cron.lastFlush == null) {
      span.innerHTML = '<span class="label label-warning">{{Aucun enregistrement pour l\'instant (toutes les 5 minutes)}}</span>'
    } else {
      span.innerHTML = '<span class="label label-' + (cron.late ? 'danger' : 'success') + '">{{Dernier enregistrement}} : ' + cron.lastFlush.time + '</span> '
        + '<small class="text-muted">' + cron.lastFlush.rows + ' {{mesures en}} ' + cron.lastFlush.duration + ' s</small>'
    }
    if (cron.lastProcess) {
      span.innerHTML += ' <small class="text-muted">- {{calcul de l\'énergie}} : ' + cron.lastProcess.points + ' {{mesures en}} ' + cron.lastProcess.duration + ' s</small>'
    }
    let html = ''
    result.sources.forEach(function(source) {
      for (const kind in source.kinds) {
        let info = source.kinds[kind]
        html += '<tr>'
        html += '<td>' + electrack.escape(source.name) + (source.isEnable == 1 ? '' : ' <span class="label label-default">{{inactive}}</span>') + '</td>'
        html += '<td>' + (kind == 'P' ? '{{Puissance}}' : '{{Compteur kWh}}') + '</td>'
        if (!info.exists) {
          html += '<td colspan="4"><span class="label label-danger">{{Commande supprimée}} (#' + info.cmd_id + ')</span></td>'
        } else {
          html += '<td>' + electrack.escape(info.value) + ' ' + electrack.escape(info.unit) + ' <small class="text-muted">' + electrack.escape(info.collectDate) + '</small>'
          if (info.mute) html += ' <span class="label label-warning">{{plus de nouvelles}}</span>'
          html += '</td>'
          if (info.lastRaw) {
            html += '<td class="electrackAdvanced">' + electrack.escape(info.lastRaw.value) + (kind == 'P' ? ' W' : ' Wh') + ' <small class="text-muted">' + electrack.escape(info.lastRaw.datetime) + '</small></td>'
          } else {
            html += '<td class="electrackAdvanced"><span class="text-muted">{{pas encore}}</span></td>'
          }
          html += '<td>' + electrackHistoryCell(source, kind) + '</td>'
          html += '<td class="electrackAdvanced">' + (info.anomalies24h > 0 ? '<span class="label label-warning">' + info.anomalies24h + '</span>' : '0') + '</td>'
        }
        html += '</tr>'
      }
    })
    document.querySelector('#table_electrackHealth tbody').innerHTML = (html == '') ? '<tr><td colspan="6" class="text-center">{{Aucun appareil}}</td></tr>' : html
  })
}

/* Onglet Énergie */
document.getElementById('bt_electrackEnergyTab').addEventListener('click', electrackLoadEnergy)
document.getElementById('bt_electrackEnergyRefresh').addEventListener('click', electrackLoadEnergy)
document.getElementById('sel_electrackPeriod').addEventListener('change', electrackLoadEnergy)

function electrackKwh(_wh) {
  if (_wh === null || _wh === undefined) {
    return '-'
  }
  let kwh = _wh / 1000
  return kwh.toLocaleString(undefined, { minimumFractionDigits: (Math.abs(kwh) < 10) ? 2 : 1, maximumFractionDigits: (Math.abs(kwh) < 10) ? 2 : 1 }) + ' kWh'
}

function electrackEuro(_value) {
  if (_value === null || _value === undefined) {
    return '-'
  }
  return Number(_value).toLocaleString(undefined, { style: 'currency', currency: 'EUR' })
}

function electrackLoadEnergy() {
  if (electrack.eqLogicId() == '') return // équipement pas encore affiché
  electrackLoadHealth()
  electrack.ajax('tree', { eqLogic_id: electrack.eqLogicId(), period: document.getElementById('sel_electrackPeriod').value }, function(tree) {
    // Bilan du compteur : n'affiche que ce qui existe
    let labels = {
      grid_import: '{{Acheté au réseau}}',
      grid_export: '{{Renvoyé au réseau}}',
      production: '{{Produit}}',
      battery_charge: '{{Mis en batterie}}',
      battery_discharge: '{{Repris de la batterie}}'
    }
    let balance = ''
    for (const flow in labels) {
      if (tree.balance[flow] !== null) {
        balance += '<span class="label label-default" style="font-size:1em;margin-right:8px;">' + labels[flow] + ' : ' + electrackKwh(tree.balance[flow]) + '</span>'
      }
    }
    let ind = tree.indicators
    if (ind) {
      balance += '<div style="margin-top:8px;">'
      balance += '<span class="label label-success" style="font-size:1em;margin-right:8px;" title="{{Part de ma production consommée sur place}}">{{Autoconsommation}} : ' + (ind.autoconsumption === null ? '-' : Number(ind.autoconsumption).toLocaleString() + ' %') + '</span>'
      balance += '<span class="label label-success" style="font-size:1em;margin-right:8px;" title="{{Part de ma consommation que je produis moi-même}}">{{Autoproduction}} : ' + (ind.selfsufficiency === null ? '-' : Number(ind.selfsufficiency).toLocaleString() + ' %') + '</span>'
      balance += '</div>'
    }
    if (tree.cost && tree.cost.total !== null) {
      balance += '<div style="margin-top:8px;"><span class="label label-primary" style="font-size:1em;margin-right:8px;">{{Coût}} : ' + electrackEuro(tree.cost.total) + '</span>'
      balance += '<small class="text-muted">{{dont abonnement}} ' + electrackEuro(tree.cost.subscription)
      if (tree.cost.resale) balance += ', {{revente déduite}} ' + electrackEuro(tree.cost.resale)
      balance += '</small></div>'
    }
    document.getElementById('div_electrackBalance').innerHTML = (balance == '') ? '' : '<div style="margin-bottom:10px;">' + balance + '</div>'

    let total = (tree.consumption !== null) ? tree.consumption : tree.measured
    let rows = ''
    let row = function(_name, _energy, _depth, _coverage, _cls, _cost) {
      let part = (total > 0 && _energy !== null) ? Math.round(_energy / total * 100) + ' %' : ''
      let data = ''
      if (_coverage !== undefined && _coverage !== null) {
        let pct = Math.round(_coverage * 100)
        data = (pct >= 95) ? '<span class="label label-success">' + pct + ' %</span>' : '<span class="label label-warning">' + pct + ' %</span>'
      }
      let cost = (_cost !== undefined && _cost !== null) ? ' <small class="text-muted">' + electrackEuro(_cost) + '</small>' : ''
      return '<tr class="' + (_cls || '') + '"><td style="padding-left:' + (8 + _depth * 25) + 'px;">' + _name + '</td><td>' + electrackKwh(_energy) + cost + '</td><td>' + part + '</td><td>' + data + '</td></tr>'
    }
    let unmeasured = function(_value, _depth, _label) {
      if (_value === null || _value === undefined) {
        return ''
      }
      if (_value < -1) {
        return row('<i class="fas fa-exclamation-triangle" style="color:var(--al-danger-color);"></i> <em>' + _label + '</em> <small>{{négatif : vérifiez les sources et leur imbrication}}</small>', _value, _depth, null, 'danger')
      }
      return row('<em>' + _label + '</em>', _value, _depth, null, '')
    }
    let walk = function(_nodes, _depth) {
      _nodes.sort((a, b) => b.energy - a.energy)
      _nodes.forEach(function(node) {
        rows += row(electrack.escape(node.name) + (node.isEnable == 1 ? '' : ' <span class="label label-default">{{inactive}}</span>'), node.energy, _depth, node.coverage, '', node.cost)
        walk(node.children, _depth + 1)
        rows += unmeasured(node.unmeasured, _depth + 1, '{{Non mesuré}}')
      })
    }
    if (tree.consumption !== null) {
      rows += row('<strong>' + electrack.escape(tree.name) + '</strong> <small class="text-muted">{{consommation totale}}</small>', tree.consumption, 0, null)
    } else {
      rows += row('<strong>' + electrack.escape(tree.name) + '</strong> <small class="text-muted">{{total des appareils (pas de compteur réseau)}}</small>', tree.measured, 0, null)
    }
    walk(tree.children, 1)
    rows += unmeasured(tree.unmeasured, 1, '{{Non mesuré (reste de la maison)}}')
    document.querySelector('#table_electrackEnergy tbody').innerHTML = rows
  })
}

/* ************************************************************************
 * Classement des sources
 * ************************************************************************/

function electrackGroupsDatalist() {
  let list = document.getElementById('dl_electrackGroups')
  if (!list) {
    list = document.createElement('datalist')
    list.id = 'dl_electrackGroups'
    document.body.appendChild(list)
  }
  list.innerHTML = electrack.taxonomy.groups.map(g => '<option value="' + electrack.escape(g.name) + '">').join('')
}

function electrackTypeOptions() {
  let html = '<option value="">{{Type : non précisé}}</option>'
  electrack.taxonomy.types.forEach(function(type) {
    html += '<option value="' + type.id + '">' + '&nbsp;&nbsp;'.repeat(type.depth) + electrack.escape(type.name) + '</option>'
  })
  return html + '<option value="__new__">{{+ Nouveau type…}}</option>'
}

document.getElementById('sourcestab').addEventListener('change', function(event) {
  let select = event.target.closest('.electrackTypeSelect')
  if (!select || select.value != '__new__') {
    return
  }
  select.value = ''
  jeeDialog.prompt('{{Nom du nouveau type d\'appareil (il sera rangé sous le type choisi avant, s\'il y en a un) :}}', function(name) {
    if (name === null || name.trim() == '') {
      return
    }
    electrack.ajax('addType', { name: name, parent_id: '' }, function(result) {
      electrack.taxonomy = result.taxonomy
      document.querySelectorAll('.electrackTypeSelect').forEach(function(other) {
        let value = other.value
        other.innerHTML = electrackTypeOptions()
        other.value = value
      })
      select.value = result.id
      jeeFrontEnd.modifyWithoutSave = true
    })
  })
})

/* ************************************************************************
 * Répartition (page d'accueil du plugin)
 * ************************************************************************/

function electrackLoadBreakdown() {
  let level = document.getElementById('sel_electrackLevel').value
  electrack.ajax('breakdown', { level: level, period: document.getElementById('sel_electrackLevelPeriod').value }, function(result) {
    let total = result.total
    let info = '<p class="text-muted">{{Total mesuré par les appareils}} : <strong>' + electrackKwh(total) + '</strong>'
    if (result.meterUnmeasured > 0) {
      info += ' - {{non mesuré par les compteurs généraux}} : ' + electrackKwh(result.meterUnmeasured)
    }
    info += '</p>'
    if (level == 'group') {
      let sum = result.items.filter(i => i.depth == 0).reduce((a, i) => a + i.value, 0)
      if (sum > total + 1) {
        info += '<div class="alert alert-info">{{Un appareil peut appartenir à plusieurs groupes : la somme des groupes}} (' + electrackKwh(sum) + ') {{dépasse le total.}}</div>'
      }
    }
    document.getElementById('div_electrackLevelInfo').innerHTML = info
    let rows = ''
    result.items.forEach(function(item) {
      let part = (total > 0) ? Math.round(item.value / total * 100) + ' %' : ''
      let eqLogicId = result.levelEqLogics[item.key]
      let button = eqLogicId
        ? '<a class="btn btn-default btn-xs" href="index.php?v=d&m=electrack&p=electrack&id=' + eqLogicId + '"><i class="fas fa-external-link-alt"></i> {{Voir l\'équipement}}</a>'
        : '<a class="btn btn-success btn-xs bt_electrackCreateLevel" data-key="' + electrack.escape(item.key) + '"><i class="fas fa-plus"></i> {{Créer l\'équipement}}</a>'
      let cost = (item.cost !== null && item.cost !== undefined && item.cost != 0) ? ' <small class="text-muted">' + electrackEuro(item.cost) + '</small>' : ''
      rows += '<tr><td style="padding-left:' + (8 + item.depth * 25) + 'px;">' + electrack.escape(item.name) + '</td><td>' + electrackKwh(item.value) + cost + '</td><td>' + part + '</td><td>' + button + '</td></tr>'
    })
    if (level != 'group' && result.unassigned != 0) {
      rows += '<tr><td><em>{{Non classé}}</em></td><td>' + electrackKwh(result.unassigned) + '</td><td>' + ((total > 0) ? Math.round(result.unassigned / total * 100) + ' %' : '') + '</td><td></td></tr>'
    }
    document.querySelector('#table_electrackLevel tbody').innerHTML = (rows == '') ? '<tr><td colspan="4" class="text-center">{{Rien à afficher pour l\'instant}}</td></tr>' : rows
  })
}

document.getElementById('bt_electrackLevelRefresh').addEventListener('click', electrackLoadBreakdown)
document.getElementById('sel_electrackLevel').addEventListener('change', electrackLoadBreakdown)
document.getElementById('sel_electrackLevelPeriod').addEventListener('change', electrackLoadBreakdown)
document.getElementById('table_electrackLevel').addEventListener('click', function(event) {
  let button = event.target.closest('.bt_electrackCreateLevel')
  if (!button) {
    return
  }
  electrack.ajax('createLevelEqLogic', { level: document.getElementById('sel_electrackLevel').value, key: button.getAttribute('data-key') }, function(result) {
    jeedomUtils.showAlert({ message: '{{Équipement créé. Il apparaît dans « Suivis pour le dashboard ».}}', level: 'success' })
    electrackLoadBreakdown()
  })
})
electrackLoadBreakdown()

/* ************************************************************************
 * Contrat
 * ************************************************************************/

electrack.contractTemplates = {}

document.getElementById('bt_electrackContractTab').addEventListener('click', electrackLoadContract)

function electrackLoadContract() {
  if (electrack.eqLogicId() == '') return // équipement pas encore affiché
  electrack.ajax('getContract', { eqLogic_id: electrack.eqLogicId() }, function(result) {
    electrack.contractTemplates = result.templates
    electrack.contractInfo = result
    let contract = result.contract
    document.getElementById('sel_electrackContractKind').value = contract ? contract.kind : ''
    document.getElementById('in_electrackKva').value = (contract && contract.kva !== null) ? contract.kva : ''
    document.getElementById('in_electrackTempoCmd').value = (contract && contract.tempo_cmd) ? contract.tempo_cmd : ''
    let ht = contract && contract.tariffs.some(t => t.taxes && t.taxes.mode == 'ht')
    document.getElementById('sel_electrackTaxMode').value = ht ? 'ht' : 'ttc'
    let source = (contract && contract.tempo_cmd) ? 'cmd' : (result.tempoOnline.enabled ? 'online' : ((result.tempoCmds.length > 0 && !contract) ? 'cmd' : 'manual'))
    document.getElementById('sel_electrackTempoSource').value = source
    document.getElementById('div_electrackTariffs').innerHTML = ''
    if (contract) {
      contract.tariffs.forEach(t => electrackAddTariffCard(t))
    }
    electrackSortTariffs()
    let recalc = document.getElementById('div_electrackRecalc')
    recalc.style.display = result.recalc ? '' : 'none'
    recalc.innerHTML = result.recalc ? '<i class="fas fa-sync fa-spin"></i> {{Les coûts sont en cours de recalcul depuis le}} ' + electrackWizardDate(result.recalc) + ' {{(quelques minutes)}}' : ''
    electrackRenderSummaryContract()
    electrackRenderTempoDays(result.tempo)
    electrackRenderTempoOnline(result.tempoOnline)
    electrackContractVisibility()
    electrackLoadOffers()
    electrack.contractDirty = false
  })
}

/* Résumé en haut de l'onglet : contrat et prix actuels TTC */
function electrackRenderSummaryContract() {
  let info = electrack.contractInfo
  let div = document.getElementById('div_electrackContractSummary')
  if (!info || !info.contract) {
    div.innerHTML = '<div class="alert alert-info">{{Pas encore de contrat : choisissez votre type de contrat ci-dessous et recopiez les prix de votre facture pour voir vos dépenses en euros.}}</div>'
    return
  }
  let kind = document.querySelector('#sel_electrackContractKind option[value="' + info.contract.kind + '"]').textContent
  let html = '<div class="alert alert-success"><strong><i class="fas fa-file-invoice"></i> ' + electrack.escape(kind) + '</strong>'
  if (info.contract.kva) html += ' · ' + info.contract.kva + ' kVA'
  if (info.now) {
    html += '<br>{{Aujourd\'hui}} : <strong>' + electrackPrice(info.now.price) + ' €/kWh</strong> ' + (info.contract.kind == 'base' ? '' : '(' + electrack.escape(info.now.label) + ') ') + '{{taxes comprises}}'
    html += ' · {{abonnement}} <strong>' + electrackPrice(info.now.subscription, 2) + ' €/{{mois}}</strong> ({{prix du}} ' + electrackWizardDate(info.now.start_date) + ')'
  } else {
    html += '<br><span class="text-warning">{{Aucun prix ne s\'applique aujourd\'hui : vérifiez les dates ci-dessous.}}</span>'
  }
  div.innerHTML = html + '</div>'
}

function electrackPrice(_value, _decimals) {
  return Number(_value).toLocaleString(undefined, { minimumFractionDigits: _decimals || 4, maximumFractionDigits: _decimals || 4 })
}

function electrackContractVisibility() {
  let kind = document.getElementById('sel_electrackContractKind').value
  let features = (electrack.contractInfo || {}).features || {}
  document.querySelectorAll('.electrackContractField').forEach(el => el.style.display = (kind == '') ? 'none' : '')
  // Sans contrat, pas de comparatif : retour sur « Mes prix ».
  if (kind == '' && document.getElementById('electrackComparePane').classList.contains('active')) {
    document.getElementById('bt_electrackPricesPane').click()
  }
  document.querySelectorAll('.electrackContractTempo').forEach(el => el.style.display = (kind == 'tempo') ? '' : 'none')
  let ht = document.getElementById('sel_electrackTaxMode').value == 'ht'
  document.querySelector('.electrackTaxHelp').style.display = ht ? '' : 'none'
  document.querySelectorAll('#div_electrackTariffs .electrackTariff').forEach(function(card) {
    card.querySelector('.electrackTaxMode').value = ht ? 'ht' : 'ttc'
    card.querySelector('.electrackTaxes').style.display = ht ? '' : 'none'
    card.querySelectorAll('.electrackResale').forEach(el => el.style.display = (features.production || electrackAdvanced) ? '' : 'none')
  })
  let source = document.getElementById('sel_electrackTempoSource').value
  document.querySelector('.electrackTempoCmd').style.display = (source == 'cmd') ? '' : 'none'
  document.getElementById('span_electrackTempoOnline').style.display = (source == 'online') ? '' : 'none'
  let candidates = ((electrack.contractInfo || {}).tempoCmds || []).filter(c => c.human != document.getElementById('in_electrackTempoCmd').value)
  document.getElementById('span_electrackTempoCandidates').innerHTML = candidates.map(c => '{{Trouvée}} : <a class="cursor bt_electrackUseTempoCmd" data-human="' + electrack.escape(c.human) + '">' + electrack.escape(c.human) + '</a> ({{aujourd\'hui}} ' + electrack.escape(c.color) + ')').join('<br>')
}

/* Toute modification de l'onglet sera enregistrée avec le bouton Sauvegarder du compteur. */
document.getElementById('contracttab').addEventListener('change', function(event) {
  if (event.target.closest('#div_electrackComparator') || event.target.closest('#div_electrackNewVersion') || event.target.closest('#div_electrackTempoDays')) return
  electrack.contractDirty = true
  jeeFrontEnd.modifyWithoutSave = true
  if (['sel_electrackTaxMode', 'sel_electrackTempoSource'].indexOf(event.target.id) >= 0) {
    electrackContractVisibility()
  }
})

document.getElementById('contracttab').addEventListener('click', function(event) {
  let target
  if (target = event.target.closest('.bt_electrackUseTempoCmd')) {
    document.getElementById('in_electrackTempoCmd').value = target.getAttribute('data-human')
    electrack.contractDirty = true
    jeeFrontEnd.modifyWithoutSave = true
    electrackContractVisibility()
  } else if (target = event.target.closest('.bt_electrackEditTariff')) {
    let body = target.closest('.electrackTariff').querySelector('.electrackTariffBody')
    body.style.display = (body.style.display == 'none') ? '' : 'none'
  }
})

/* Changer de type de contrat repart de zéro : confirmation si des prix sont déjà saisis. */
document.getElementById('sel_electrackContractKind').addEventListener('focus', function() {
  this.setAttribute('data-previous', this.value)
})

document.getElementById('sel_electrackContractKind').addEventListener('change', function() {
  let select = this
  let previous = select.getAttribute('data-previous') || ''
  if (previous == '' || document.querySelectorAll('#div_electrackTariffs .electrackTariff').length == 0) {
    electrackChangeContractKind(select)
    return
  }
  let message = (select.value == '')
    ? '{{Sans contrat, tous vos prix seront supprimés à la sauvegarde, et les coûts effacés. Continuer ?}}'
    : '{{Changer de type de contrat remplace tous vos prix enregistrés, anciens compris. Si seuls vos prix ont changé, utilisez plutôt « Mes prix ont changé ». Continuer ?}}'
  jeeDialog.confirm(message, function(result) {
    if (result) {
      select.setAttribute('data-previous', select.value)
      electrackChangeContractKind(select)
    } else {
      select.value = previous
      electrackContractVisibility()
    }
  })
})

function electrackChangeContractKind(_select) {
  document.getElementById('div_electrackTariffs').innerHTML = ''
  if (_select.value != '') {
    let today = new Date()
    electrackAddTariffCard({ start_date: today.getFullYear() + '-01-01', periods: (electrack.contractTemplates[_select.value] || {}).periods || [] })
    electrackSortTariffs()
    document.querySelector('#div_electrackTariffs .electrackTariffBody').style.display = ''
  }
  electrackContractVisibility()
}

document.getElementById('bt_electrackTempoCmd').addEventListener('click', function() {
  jeedom.cmd.getSelectModal({ cmd: { type: 'info' } }, function(result) {
    document.getElementById('in_electrackTempoCmd').value = result.human
    electrack.contractDirty = true
    jeeFrontEnd.modifyWithoutSave = true
  })
})

/* « Mes prix ont changé » : la date d'abord, puis les prix (copie des plus récents). */
document.getElementById('bt_electrackAddTariff').addEventListener('click', function() {
  document.getElementById('in_electrackNewVersionDate').value = ''
  document.getElementById('div_electrackNewVersion').style.display = ''
  document.getElementById('in_electrackNewVersionDate').focus()
})

document.getElementById('bt_electrackNewVersionCancel').addEventListener('click', function() {
  document.getElementById('div_electrackNewVersion').style.display = 'none'
})

document.getElementById('bt_electrackNewVersionOk').addEventListener('click', function() {
  let date = document.getElementById('in_electrackNewVersionDate').value
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) {
    jeedomUtils.showAlert({ message: '{{Indiquez la date à partir de laquelle les nouveaux prix s\'appliquent.}}', level: 'warning' })
    return
  }
  let cards = Array.from(document.querySelectorAll('#div_electrackTariffs .electrackTariff'))
  if (cards.some(card => card.querySelector('.electrackTariffDate').value == date)) {
    jeedomUtils.showAlert({ message: '{{Des prix existent déjà à cette date : modifiez-les plutôt.}}', level: 'warning' })
    return
  }
  // Base : les prix en vigueur juste avant cette date.
  // (cartes de la plus récente à la plus ancienne ; à défaut, la plus ancienne)
  let before = cards.find(card => card.querySelector('.electrackTariffDate').value != '' && card.querySelector('.electrackTariffDate').value < date) || cards[cards.length - 1]
  let base = before ? electrackReadTariff(before) : { periods: (electrack.contractTemplates[document.getElementById('sel_electrackContractKind').value] || {}).periods || [] }
  base.start_date = date
  electrackAddTariffCard(base)
  electrackSortTariffs()
  electrackContractVisibility()
  let card = Array.from(document.querySelectorAll('#div_electrackTariffs .electrackTariff')).find(c => c.querySelector('.electrackTariffDate').value == date)
  card.querySelector('.electrackTariffBody').style.display = ''
  document.getElementById('div_electrackNewVersion').style.display = 'none'
  electrack.contractDirty = true
  jeeFrontEnd.modifyWithoutSave = true
  jeedomUtils.showAlert({ message: '{{Modifiez les prix qui ont changé, puis sauvegardez.}}', level: 'info' })
})

function electrackToday() {
  let today = new Date()
  return today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0')
}

/* Nombre saisi (virgule ou point) affiché à la française ; '?' s'il manque. */
function electrackNum(_value) {
  if (_value === null || _value === undefined || String(_value).trim() === '') return '?'
  let n = Number(String(_value).replace(',', '.'))
  return isNaN(n) ? String(_value) : n.toLocaleString(undefined, { maximumFractionDigits: 5 })
}

/* Versions de la plus récente à la plus ancienne (sans date : en tête), résumées sur une ligne ; repère celle en vigueur. */
function electrackSortTariffs() {
  let container = document.getElementById('div_electrackTariffs')
  let cards = Array.from(container.querySelectorAll('.electrackTariff'))
  let key = card => card.querySelector('.electrackTariffDate').value || '9999'
  cards.sort((a, b) => key(b).localeCompare(key(a)))
  cards.forEach(card => container.appendChild(card))
  let today = electrackToday()
  let current = null
  cards.forEach(function(card) {
    let date = card.querySelector('.electrackTariffDate').value
    if (current === null && date != '' && date <= today) current = card // la plus récente déjà en vigueur
  })
  cards.forEach(function(card) {
    let date = card.querySelector('.electrackTariffDate').value
    let tag = (card === current) ? ' <span class="label label-success">{{en vigueur}}</span>' : ((date > today) ? ' <span class="label label-info">{{à venir}}</span>' : '')
    let header = card.querySelector('.electrackTariffHeader')
    if (header) header.innerHTML = electrackTariffSummary(card) + tag
  })
  if (cards.length == 1) {
    cards[0].querySelector('.electrackTariffBody').style.display = ''
  }
}

function electrackTariffSummary(_card) {
  let t = electrackReadTariff(_card)
  let kind = _card.getAttribute('data-kind')
  let price = (kind == 'tempo') ? '{{prix Tempo}}' : (electrackNum(t.default_price) + ' €/kWh' + (t.periods.length > 0 ? ' (' + t.periods.map(p => p.name + ' ' + electrackNum(p.price)).join(', ') + ')' : ''))
  return '<strong>{{Depuis le}} ' + (t.start_date ? electrackWizardDate(t.start_date) : '?') + '</strong> · {{abonnement}} ' + electrackNum(t.subscription) + ' €/{{mois}} · ' + price
}

// Résumé et tri à la sortie d'un champ : pendant la frappe de l'année, la date est déjà « valide ».
document.getElementById('div_electrackTariffs').addEventListener('focusout', function(event) {
  if (event.target.closest('.electrackTariff')) {
    electrackSortTariffs()
  }
})

function electrackPriceInput(_cls, _value, _placeholder, _attrs) {
  return '<input class="form-control input-sm ' + _cls + '" value="' + electrack.escape(_value === null || _value === undefined ? '' : _value) + '" placeholder="' + _placeholder + '" style="width:110px;display:inline-block;" ' + (_attrs || '') + '>'
}

function electrackPeriodRow(_period, _kind) {
  let html = '<div class="electrackPeriod" style="margin:4px 0;">'
  html += '<input class="form-control input-sm electrackPeriodName" value="' + electrack.escape(_period.name || 'HC') + '" style="width:80px;display:inline-block;" title="{{Nom de la plage}}"> '
  html += '<input class="form-control input-sm electrackPeriodWindows" value="' + electrack.escape(_period.windows || '') + '" placeholder="22:00-06:00" style="width:170px;display:inline-block;" title="{{Horaires, séparés par des virgules (ex. 22:00-06:00, 12:00-14:00)}}"> '
  if (_kind == 'custom') {
    html += '<input class="form-control input-sm electrackPeriodDays" value="' + electrack.escape(_period.days || '') + '" placeholder="{{tous les jours}}" style="width:120px;display:inline-block;" title="{{Jours concernés : 1 = lundi … 7 = dimanche, séparés par des virgules (ex. 6,7 pour le week-end). Vide = tous les jours.}}"> '
  }
  if (_kind != 'tempo') {
    html += electrackPriceInput('electrackPeriodPrice', _period.price, 'ex. 0,1696') + ' €/kWh '
  }
  if (_kind == 'custom') {
    html += '<i class="fas fa-minus-circle cursor bt_electrackRemovePeriod" title="{{Retirer la plage}}"></i>'
  }
  return html + '</div>'
}

function electrackAddTariffCard(_tariff, _prepend, _kind, _container, _offer) {
  let kind = _kind || document.getElementById('sel_electrackContractKind').value
  // Versions du contrat : résumé sur une ligne, détail replié. Offres et assistant : détail affiché.
  let collapsible = !_container && !_offer
  let html = '<div class="panel panel-default electrackTariff" data-kind="' + kind + '"><div class="panel-body" style="padding:8px 12px;">'
  if (collapsible) {
    html += '<div><span class="electrackTariffHeader"></span>'
    html += ' <a class="btn btn-default btn-xs bt_electrackEditTariff"><i class="fas fa-pen"></i> {{Modifier}}</a>'
    html += ' <a class="btn btn-default btn-xs bt_electrackRemoveTariff" title="{{Supprimer ces prix}}"><i class="fas fa-trash"></i></a></div>'
    html += '<div class="electrackTariffBody" style="display:none;margin-top:8px;">'
  } else {
    html += '<div class="electrackTariffBody">'
  }
  if (_offer) {
    html += '<div style="margin-bottom:6px;"><strong>{{Nom de l\'offre}}</strong> <input class="form-control input-sm electrackOfferName" value="' + electrack.escape(_offer.name || '') + '" style="width:250px;display:inline-block;">'
    html += '<input class="electrackOfferId" type="hidden" value="' + electrack.escape(_offer.id || '') + '"></div>'
  } else {
    html += '<div style="margin-bottom:6px;"><strong>{{À partir du}}</strong> <input type="date" class="form-control input-sm electrackTariffDate" value="' + electrack.escape(_tariff.start_date || '') + '" style="width:160px;display:inline-block;"></div>'
  }
  let taxes = _tariff.taxes || { mode: 'ttc' }
  // Contrat : TTC ou HT se choisit une fois pour tout le contrat (au-dessus des prix).
  html += '<div style="margin-bottom:6px;' + (collapsible ? 'display:none;' : '') + '">{{Prix}} <select class="form-control input-sm electrackTaxMode" style="width:auto;display:inline-block;">'
  html += '<option value="ttc"' + (taxes.mode != 'ht' ? ' selected' : '') + '>{{taxes comprises (TTC)}}</option>'
  html += '<option value="ht"' + (taxes.mode == 'ht' ? ' selected' : '') + '>{{hors taxes (HT), comme sur le détail de la facture}}</option></select></div>'
  html += '<div style="margin-bottom:6px;">{{Abonnement}} ' + electrackPriceInput('electrackTariffSubscription', _tariff.subscription, 'ex. 15,65') + ' €/{{mois}}'
  html += '<span class="electrackResale"> &nbsp; {{Revente du kWh que je renvoie au réseau}} ' + electrackPriceInput('electrackTariffResale', _tariff.resale, '0') + ' €/kWh</span></div>'
  html += '<div class="electrackTaxes" style="margin-bottom:6px;' + (taxes.mode == 'ht' ? '' : 'display:none;') + '">'
  html += '{{CTA}} ' + electrackPriceInput('electrackTaxCta', taxes.cta, '0', 'title="{{Contribution tarifaire d\'acheminement : son montant sur la facture divisé par le nombre de mois facturés (ex. 18,26 € sur 9 mois = 2,03).}}"') + ' €/{{mois}} <sup><i class="fas fa-question-circle tooltips" title="{{Contribution tarifaire d\'acheminement : son montant sur la facture divisé par le nombre de mois facturés (ex. 18,26 € sur 9 mois = 2,03).}}"></i></sup>'
  html += '<span class="electrackAdvanced"> &nbsp; {{Accise}} ' + electrackPriceInput('electrackTaxExcise', taxes.excise, '{{auto}}', 'title="{{Vide = barème national (ménages), appliqué à sa date.}}"') + ' €/kWh'
  html += ' &nbsp; {{TVA sur l\'énergie}} ' + electrackPriceInput('electrackTaxVat', taxes.vat, '{{auto}}', 'title="{{Vide = taux national, 20 %. L\'abonnement et la CTA suivent toujours le taux national (5,5 % avant le 01/08/2025, 20 % ensuite).}}"') + ' %</span>'
  html += '</div>'
  if (kind == 'tempo') {
    let tempo = _tariff.tempo || {}
    html += '<div>{{Heures creuses}} <input class="form-control input-sm electrackPeriodWindows electrackTempoWindows" value="' + electrack.escape(((_tariff.periods || [])[0] || {}).windows || '22:00-06:00') + '" style="width:170px;display:inline-block;"></div>'
    html += '<table class="table table-condensed" style="width:auto;margin-top:6px;"><tr><th></th><th>{{Heures pleines}} (€/kWh)</th><th>{{Heures creuses}} (€/kWh)</th></tr>'
    for (const color of ['BLEU', 'BLANC', 'ROUGE']) {
      let label = { BLEU: '{{Jour bleu}}', BLANC: '{{Jour blanc}}', ROUGE: '{{Jour rouge}}' }[color]
      html += '<tr><td>' + label + '</td>'
      for (const slot of ['HP', 'HC']) {
        html += '<td>' + electrackPriceInput('electrackTempoPrice', (tempo[color] || {})[slot], 'ex. 0,1552', 'data-color="' + color + '" data-slot="' + slot + '"') + '</td>'
      }
      html += '</tr>'
    }
    html += '</table>'
  } else {
    let label = (kind == 'base') ? '{{Prix du kWh}}' : '{{Prix du kWh en heures pleines}}'
    html += '<div style="margin-bottom:6px;">' + label + ' ' + electrackPriceInput('electrackTariffDefault', _tariff.default_price, 'ex. 0,2016') + ' €/kWh</div>'
    if (kind != 'base') {
      html += '<div class="electrackPeriods">'
      ;(_tariff.periods || []).forEach(p => html += electrackPeriodRow(p, kind))
      html += '</div>'
      if (kind == 'custom') {
        html += '<a class="btn btn-default btn-xs bt_electrackAddPeriod"><i class="fas fa-plus"></i> {{Ajouter une plage}}</a>'
      }
    }
  }
  if (_offer) {
    html += '<a class="btn btn-success btn-sm bt_electrackSaveOffer"><i class="fas fa-check"></i> {{Enregistrer l\'offre}}</a> <a class="btn btn-default btn-sm bt_electrackCancelOffer">{{Annuler}}</a>'
  }
  html += '</div></div></div>'
  let container = _container || document.getElementById('div_electrackTariffs')
  container.insertAdjacentHTML(_prepend ? 'afterbegin' : 'beforeend', html)
}

function electrackReadTariff(_card) {
  let kind = _card.getAttribute('data-kind')
  let tariff = {
    start_date: _card.querySelector('.electrackTariffDate') ? _card.querySelector('.electrackTariffDate').value : '',
    subscription: _card.querySelector('.electrackTariffSubscription').value,
    resale: _card.querySelector('.electrackTariffResale').value,
    taxes: { mode: _card.querySelector('.electrackTaxMode').value },
    periods: []
  }
  if (tariff.taxes.mode == 'ht') {
    tariff.taxes.excise = _card.querySelector('.electrackTaxExcise').value
    tariff.taxes.cta = _card.querySelector('.electrackTaxCta').value
    tariff.taxes.vat = _card.querySelector('.electrackTaxVat').value
  }
  if (kind == 'tempo') {
    tariff.periods = [{ name: 'HC', windows: _card.querySelector('.electrackTempoWindows').value }]
    tariff.tempo = { BLEU: {}, BLANC: {}, ROUGE: {} }
    _card.querySelectorAll('.electrackTempoPrice').forEach(function(input) {
      tariff.tempo[input.getAttribute('data-color')][input.getAttribute('data-slot')] = input.value
    })
  } else {
    tariff.default_price = _card.querySelector('.electrackTariffDefault').value
    _card.querySelectorAll('.electrackPeriod').forEach(function(row) {
      tariff.periods.push({
        name: row.querySelector('.electrackPeriodName').value,
        windows: row.querySelector('.electrackPeriodWindows').value,
        days: row.querySelector('.electrackPeriodDays') ? row.querySelector('.electrackPeriodDays').value : '',
        price: row.querySelector('.electrackPeriodPrice') ? row.querySelector('.electrackPeriodPrice').value : ''
      })
    })
  }
  return tariff
}

document.getElementById('div_electrackTariffs').addEventListener('click', function(event) {
  let target
  if (target = event.target.closest('.bt_electrackRemoveTariff')) {
    target.closest('.electrackTariff').remove()
    electrack.contractDirty = true
    jeeFrontEnd.modifyWithoutSave = true
  } else if (target = event.target.closest('.bt_electrackAddPeriod')) {
    target.closest('.electrackTariff').querySelector('.electrackPeriods').insertAdjacentHTML('beforeend', electrackPeriodRow({ name: 'HC', windows: '', price: '' }, 'custom'))
  } else if (target = event.target.closest('.bt_electrackRemovePeriod')) {
    target.closest('.electrackPeriod').remove()
  }
})

/* Contrat saisi dans l'onglet ; enregistré avec le bouton Sauvegarder du compteur. */
function electrackContractFromForm() {
  let source = document.getElementById('sel_electrackTempoSource').value
  let contract = {
    kind: document.getElementById('sel_electrackContractKind').value,
    kva: document.getElementById('in_electrackKva').value,
    tempo_cmd_id: (source == 'cmd') ? document.getElementById('in_electrackTempoCmd').value : '',
    tariffs: []
  }
  let mode = document.getElementById('sel_electrackTaxMode').value
  document.querySelectorAll('#div_electrackTariffs .electrackTariff').forEach(function(card) {
    card.querySelector('.electrackTaxMode').value = mode
    contract.tariffs.push(electrackReadTariff(card))
  })
  return contract
}

function electrackSaveContractNow() {
  if (!electrack.contractDirty) return
  let failed = false
  let contract = electrackContractFromForm()
  if (contract.kind != '' && contract.tariffs.length == 0) {
    jeedomUtils.showAlert({ message: '{{Contrat non enregistré : ajoutez vos prix.}}', level: 'warning' })
    return false
  }
  // Deux versions aux prix identiques : souvent une date mal saisie.
  let signatures = {}
  let duplicate = null
  contract.tariffs.forEach(function(tariff) {
    let copy = Object.assign({}, tariff)
    delete copy.start_date
    let key = JSON.stringify(copy)
    if (signatures[key]) duplicate = [signatures[key], tariff.start_date]
    signatures[key] = tariff.start_date
  })
  electrack.ajax('saveContract', { eqLogic_id: electrack.eqLogicId(), contract: JSON.stringify(contract) }, function(result) {
    electrack.contractDirty = false
    let message = '{{Contrat enregistré.}}'
    if (result.recalcFrom) {
      message += ' {{Les coûts sont recalculés depuis le}} ' + electrackWizardDate(result.recalcFrom) + '.'
    }
    if (duplicate) {
      jeedomUtils.showAlert({ message: '{{Attention : les prix du}} ' + electrackWizardDate(duplicate[0]) + ' {{et du}} ' + electrackWizardDate(duplicate[1]) + ' {{sont identiques. Vérifiez les dates.}}', level: 'warning' })
    } else {
      jeedomUtils.showAlert({ message: message, level: 'success' })
    }
  }, false, () => failed = true)
  if (failed) return false
  // Couleur Tempo en ligne : suit le choix « la couleur vient d'internet ».
  if (contract.kind == 'tempo') {
    let online = document.getElementById('sel_electrackTempoSource').value == 'online'
    if (online != ((electrack.contractInfo || {}).tempoOnline || {}).enabled) {
      electrack.ajax('setTempoOnline', { enabled: online ? 1 : 0 }, null, false)
    }
  }
}

function electrackRenderTempoDays(_days) {
  let colors = { BLEU: '#1e66d0', BLANC: '#9e9e9e', ROUGE: '#d0261e' }
  let html = '<p class="text-muted">{{Le jour Tempo va de 6 h à 6 h le lendemain. Vous pouvez corriger une couleur : les coûts du jour sont alors recalculés.}}</p>'
  html += '<div style="margin-bottom:8px;"><input type="date" class="form-control input-sm" id="in_electrackTempoDay" style="width:160px;display:inline-block;"> '
  html += '<select class="form-control input-sm" id="sel_electrackTempoColor" style="width:120px;display:inline-block;"><option value="BLEU">{{Bleu}}</option><option value="BLANC">{{Blanc}}</option><option value="ROUGE">{{Rouge}}</option></select> '
  html += '<a class="btn btn-default btn-sm" id="bt_electrackSetTempo"><i class="fas fa-check"></i> {{Enregistrer la couleur}}</a></div>'
  if (_days.length == 0) {
    html += '<p>{{Aucune couleur enregistrée pour l\'instant.}}</p>'
  } else {
    _days.forEach(function(day) {
      // Jour blanc : fond clair et texte foncé, lisible dans les deux thèmes.
      let style = (day.color == 'BLANC') ? 'background-color:#f2f2f2;color:#333;' : 'background-color:' + (colors[day.color] || '#777') + ';'
      html += '<span class="label" style="' + style + 'margin:2px;display:inline-block;" title="' + electrack.escape(day.origin || '') + '">' + electrack.escape(day.day.substr(5)) + '</span>'
    })
  }
  let div = document.getElementById('div_electrackTempoDays')
  div.innerHTML = html
  div.querySelector('#bt_electrackSetTempo').addEventListener('click', function() {
    electrack.ajax('setTempo', { eqLogic_id: electrack.eqLogicId(), day: div.querySelector('#in_electrackTempoDay').value, color: div.querySelector('#sel_electrackTempoColor').value }, function() {
      jeedomUtils.showAlert({ message: '{{Couleur enregistrée.}}', level: 'success' })
      electrackLoadContract()
    })
  })
}

document.getElementById('bt_electrackTemperatureCmd').addEventListener('click', function() {
  jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'numeric' } }, function(result) {
    document.querySelector('.eqLogicAttr[data-l1key="configuration"][data-l2key="temperature_cmd"]').value = result.human
    jeeFrontEnd.modifyWithoutSave = true
  })
})

/* Import de l'historique Jeedom (onglet Santé) */
function electrackHistoryCell(_source, _kind) {
  let h = _source.history
  if (!h || h.kind != _kind) {
    return ''
  }
  if (h.running) {
    return '<span class="label label-info"><i class="fas fa-sync fa-spin"></i> {{import en cours}} : ' + electrack.escape(h.progress) + '</span>'
  }
  if (h.waiting) {
    return '<span class="text-muted">{{possible après la première mesure (10 min)}}</span>'
  }
  if (h.count == 0) {
    return '<span class="text-muted">' + (h.historized ? '{{rien avant le suivi}}' : '{{Jeedom n\'a pas gardé de passé}}') + '</span>'
  }
  return '<small>{{depuis le}} ' + electrackWizardDate(h.from) + '</small> '
    + '<a class="btn btn-default btn-xs bt_electrackImport" data-id="' + _source.id + '"><i class="fas fa-file-import"></i> {{Importer}}</a>'
}

document.getElementById('table_electrackHealth').addEventListener('click', function(event) {
  let button = event.target.closest('.bt_electrackImport')
  if (!button) {
    return
  }
  jeeDialog.confirm('{{Importer l\'historique Jeedom de cette source ? Les valeurs antérieures au suivi seront ajoutées aux statistiques.}}', function(result) {
    if (result) {
      electrack.ajax('importHistory', { eqLogic_id: electrack.eqLogicId(), id: button.getAttribute('data-id') }, function() {
        jeedomUtils.showAlert({ message: '{{Import programmé : il avance de 7 jours toutes les 5 minutes.}}', level: 'success' })
        electrackLoadHealth()
      })
    }
  })
})

/* ************************************************************************
 * Comparateur de contrats
 * ************************************************************************/

electrack.offers = []

function electrackLoadOffers() {
  document.getElementById('div_electrackOfferForm').innerHTML = ''
  electrack.ajax('getOffers', { eqLogic_id: electrack.eqLogicId() }, function(offers) {
    electrack.offers = offers
    let kinds = { base: '{{Base}}', hphc: '{{HP/HC}}', tempo: '{{Tempo}}', custom: '{{Personnalisée}}' }
    let html = (offers.length == 0) ? '<p class="text-muted">{{Aucune offre saisie.}}</p>' : '<ul class="list-unstyled">'
    offers.forEach(function(offer, index) {
      html += '<li style="margin:3px 0;"><strong>' + electrack.escape(offer.name) + '</strong> <span class="label label-default">' + (kinds[offer.kind] || offer.kind) + '</span> '
        + '<a class="btn btn-default btn-xs bt_electrackEditOffer" data-index="' + index + '"><i class="fas fa-pen"></i></a> '
        + '<a class="btn btn-default btn-xs bt_electrackRemoveOffer" data-id="' + offer.id + '"><i class="fas fa-trash"></i></a></li>'
    })
    if (offers.length > 0) html += '</ul>'
    document.getElementById('div_electrackOffers').innerHTML = html
  })
}

document.getElementById('bt_electrackAddOffer').addEventListener('click', function() {
  let kind = document.getElementById('sel_electrackOfferKind').value
  let form = document.getElementById('div_electrackOfferForm')
  form.innerHTML = ''
  electrackAddTariffCard({ periods: (electrack.contractTemplates[kind] || {}).periods || [] }, false, kind, form, { name: '' })
})

document.getElementById('contracttab').addEventListener('click', function(event) {
  let target
  if (target = event.target.closest('.bt_electrackEditOffer')) {
    let offer = electrack.offers[target.getAttribute('data-index')]
    let form = document.getElementById('div_electrackOfferForm')
    form.innerHTML = ''
    electrackAddTariffCard(offer.tariff, false, offer.kind, form, offer)
  } else if (target = event.target.closest('.bt_electrackRemoveOffer')) {
    electrack.ajax('removeOffer', { eqLogic_id: electrack.eqLogicId(), id: target.getAttribute('data-id') }, electrackLoadOffers)
  } else if (target = event.target.closest('.bt_electrackCancelOffer')) {
    document.getElementById('div_electrackOfferForm').innerHTML = ''
  } else if (target = event.target.closest('.bt_electrackSaveOffer')) {
    let card = target.closest('.electrackTariff')
    let offer = {
      id: card.querySelector('.electrackOfferId').value,
      name: card.querySelector('.electrackOfferName').value,
      kind: card.getAttribute('data-kind'),
      tariff: electrackReadTariff(card)
    }
    electrack.ajax('saveOffer', { eqLogic_id: electrack.eqLogicId(), offer: JSON.stringify(offer) }, function() {
      jeedomUtils.showAlert({ message: '{{Offre enregistrée.}}', level: 'success' })
      electrackLoadOffers()
    })
  } else if (target = event.target.closest('#bt_electrackCompare')) {
    electrackCompare()
  } else if ((target = event.target.closest('.bt_electrackAddPeriod')) && target.closest('#div_electrackOfferForm')) {
    target.closest('.electrackTariff').querySelector('.electrackPeriods').insertAdjacentHTML('beforeend', electrackPeriodRow({ name: 'HC', windows: '', price: '' }, 'custom'))
  } else if ((target = event.target.closest('.bt_electrackRemovePeriod')) && target.closest('#div_electrackOfferForm')) {
    target.closest('.electrackPeriod').remove()
  }
})

function electrackCompare() {
  electrack.ajax('compare', { eqLogic_id: electrack.eqLogicId() }, function(result) {
    let html = '<p>{{Consommation rejouée}} : <strong>' + result.energy.toLocaleString() + ' kWh</strong>, {{du}} ' + result.from + ' {{au}} ' + result.to + ' (' + result.days + ' {{jours}}).</p>'
    if (!result.fullYear) {
      html += '<div class="alert alert-warning">{{Les données couvrent moins d\'un an : les montants annuels sont extrapolés à partir de}} ' + result.days + ' {{jours, sans tenir compte des saisons. À prendre avec prudence.}}</div>'
    }
    if (result.missingDays >= 2) {
      html += '<div class="alert alert-warning">' + result.missingDays + ' {{jours sans aucune mesure sur la période (panne, appareil muet) : la consommation de ces jours manque, les montants sont un peu bas. Les écarts entre offres restent valables.}}</div>'
    }
    html += '<table class="table table-bordered table-condensed" style="max-width:900px;"><thead><tr><th>{{Offre}}</th><th>{{Sur la période}}</th><th>{{Par an}}</th><th>{{Écart avec le contrat actuel}}</th></tr></thead><tbody>'
    result.results.forEach(function(r, index) {
      let note = ''
      if (r.tempoUnknownShare !== null && r.tempoUnknownShare > 0) {
        note = '<br><small class="text-warning">' + r.tempoUnknownShare + ' % {{de l\'énergie sur des jours sans couleur Tempo connue (comptés en bleu)}}</small>'
      }
      let diff = (r.difference === null) ? '' : '<span style="color:' + (r.difference < 0 ? 'var(--al-success-color)' : 'var(--al-danger-color)') + ';">' + (r.difference > 0 ? '+' : '') + electrackEuro(r.difference) + '</span>'
      html += '<tr' + (index == 0 ? ' class="success"' : '') + '><td>' + (index == 0 ? '<i class="fas fa-trophy"></i> ' : '') + electrack.escape(r.name) + (r.current ? ' <span class="label label-info">{{actuel}}</span>' : '') + note + '</td>'
        + '<td>' + electrackEuro(r.total) + '<br><small class="text-muted">{{dont abonnement}} ' + electrackEuro(r.subscription) + (r.resale > 0 ? ', {{revente}} ' + electrackEuro(r.resale) : '') + '</small></td>'
        + '<td><strong>' + electrackEuro(r.yearly) + '</strong></td><td>' + diff + '</td></tr>'
    })
    html += '</tbody></table>'
    if (result.results.length == 0) {
      html = '<p class="text-muted">{{Saisissez au moins une offre ou un contrat.}}</p>'
    }
    document.getElementById('div_electrackCompare').innerHTML = html
  })
}

/* Prix HT : affiche les taxes (contrat, offres, assistant) */
document.getElementById('div_electrackRoot').addEventListener('change', function(event) {
  if (event.target.classList && event.target.classList.contains('electrackTaxMode')) {
    event.target.closest('.electrackTariff').querySelector('.electrackTaxes').style.display = (event.target.value == 'ht') ? '' : 'none'
  }
})

/* Couleur Tempo en ligne : état affiché sous le choix « d'internet » */
function electrackRenderTempoOnline(_status) {
  let text = '{{La couleur du jour et du lendemain sera relevée chaque heure, et les couleurs passées récupérées à l\'enregistrement.}}'
  if (_status.enabled) {
    text = _status.known + ' {{jours connus}}'
    if (_status.backfillRemaining > 0) text += ', {{récupération des couleurs passées en cours}}'
    if (_status.lastFetch) text += ', {{dernière mise à jour le}} ' + _status.lastFetch
  }
  document.getElementById('span_electrackTempoOnline').textContent = text
}
