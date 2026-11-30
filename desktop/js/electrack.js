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
      $('#div_alert').showAlert({ message: error.message, level: 'danger' })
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
  ajax: function(_action, _data, _success, _async) {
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
      },
      success: function(data) {
        if (data.state != 'ok') {
          jeedomUtils.showAlert({ message: data.result, level: 'danger' })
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
  const isNew = (_eqLogic.id == undefined || _eqLogic.id == '')
  const isLevel = (_eqLogic.configuration && _eqLogic.configuration.level && _eqLogic.configuration.level != '')
  document.querySelector('.electrackNeedSave').style.display = (isNew && !isLevel) ? '' : 'none'
  document.querySelector('.electrackIsLevel').style.display = isLevel ? '' : 'none'
  document.querySelector('.electrackSources').style.display = (isNew || isLevel) ? 'none' : ''
  document.querySelectorAll('.electrackMeterOnly').forEach(el => el.style.display = isLevel ? 'none' : '')
  for (const id of ['bt_electrackContractTab', 'bt_electrackEnergyTab', 'bt_electrackHealthTab']) {
    document.getElementById(id).closest('li').style.display = isLevel ? 'none' : ''
  }
  if (isNew || isLevel) {
    return
  }
  electrackLoadSources()
  // Après un rafraîchissement, Jeedom rouvre le dernier onglet sans clic : on charge son contenu.
  setTimeout(electrackLoadActiveTab, 100)
}

function electrackLoadActiveTab() {
  const loaders = { contracttab: electrackLoadContract, energytab: electrackLoadEnergy, healthtab: electrackLoadHealth }
  for (const id in loaders) {
    let pane = document.getElementById(id)
    if (pane && pane.classList.contains('active')) {
      loaders[id]()
    }
  }
}

/* Appelé par le core à la sauvegarde : enregistre aussi les sources */
function saveEqLogic(_eqLogic) {
  if (_eqLogic.id == undefined || _eqLogic.id == '') {
    return _eqLogic
  }
  let sources = []
  document.querySelectorAll('#table_electrackSources tbody tr.electrackSource').forEach(function(tr) {
    sources.push(tr.getJeeValues('.sourceAttr')[0])
  })
  electrack.ajax('saveSources', { eqLogic_id: _eqLogic.id, sources: JSON.stringify(sources) }, null, false)
  return _eqLogic
}

function electrackLoadSources() {
  electrack.ajax('getSources', { eqLogic_id: electrack.eqLogicId() }, function(result) {
    electrack.roles = result.roles
    electrack.taxonomy = result.taxonomy
    electrackGroupsDatalist()
    let tbody = document.querySelector('#table_electrackSources tbody')
    tbody.innerHTML = ''
    result.sources.forEach(function(source) {
      electrackAddSourceRow(source, result.sources)
    })
    jeeFrontEnd.modifyWithoutSave = false
  })
}

function electrackParentOptions(_sources, _self_id) {
  let html = '<option value="">{{Compteur général}}</option>'
  _sources.forEach(function(source) {
    if (source.id && source.id != _self_id && source.role == 'consumption') {
      html += '<option value="' + source.id + '">' + electrack.escape(source.displayName) + '</option>'
    }
  })
  return html
}

function electrackAddSourceRow(_source, _sources) {
  _source = _source || { role: 'consumption', isEnable: 1, invert: 0 }
  let tr = document.createElement('tr')
  tr.classList.add('electrackSource')
  let html = '<td>'
  html += '<input class="sourceAttr" data-l1key="id" style="display:none;">'
  html += '<input class="sourceAttr form-control input-sm" data-l1key="name" placeholder="' + electrack.escape(_source.displayName || '{{Nom de l\'appareil}}') + '">'
  html += '</td>'
  html += '<td><select class="sourceAttr form-control input-sm" data-l1key="role">' + electrack.roleOptions() + '</select></td>'
  for (const kind of ['power', 'energy']) {
    html += '<td><div class="input-group">'
    html += '<input class="sourceAttr form-control input-sm roundedLeft" data-l1key="' + kind + '_cmd_id" placeholder="{{Aucune}}">'
    html += '<span class="input-group-btn"><a class="btn btn-default btn-sm roundedRight bt_electrackSelectCmd" data-kind="' + kind + '" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a></span>'
    html += '</div></td>'
  }
  html += '<td><select class="sourceAttr form-control input-sm" data-l1key="parent_id">' + electrackParentOptions(_sources || [], _source.id) + '</select></td>'
  html += '<td>' + electrackClassCell(_source) + '</td>'
  html += '<td>'
  html += '<label class="checkbox-inline"><input type="checkbox" class="sourceAttr" data-l1key="isEnable">{{Active}}</label> '
  html += '<label class="checkbox-inline"><input type="checkbox" class="sourceAttr" data-l1key="invert">{{Inverser le signe}} <sup><i class="fas fa-question-circle tooltips" title="{{À cocher si l\'appareil compte en négatif ce qui devrait être positif (pince montée à l\'envers, onduleur…).}}"></i></sup></label>'
  html += '<div style="margin-top:4px;">'
  html += '<input class="sourceAttr form-control input-sm" data-l1key="max_power" placeholder="{{Puissance max (W)}}" title="{{Au-delà, une valeur est considérée comme impossible et écartée. Vide = 36 000 W.}}" style="width:48%;display:inline-block;"> '
  html += '<input class="sourceAttr form-control input-sm" data-l1key="max_gap" placeholder="{{Trou max (s)}}" title="{{Durée maximale pendant laquelle une puissance sans nouvelle valeur est prolongée. Vide = valeur par défaut.}}" style="width:48%;display:inline-block;">'
  html += '</div>'
  html += '</td>'
  html += '<td><i class="fas fa-minus-circle cursor bt_electrackRemoveSource" title="{{Retirer cette source}}" style="color:var(--al-danger-color);"></i></td>'
  tr.innerHTML = html
  document.querySelector('#table_electrackSources tbody').appendChild(tr)
  let values = Object.assign({}, _source)
  values.energy_cmd_id = _source.energy_cmd || _source.energy_cmd_id || ''
  values.power_cmd_id = _source.power_cmd || _source.power_cmd_id || ''
  values.parent_id = _source.parent_id || ''
  tr.setJeeValues(values, '.sourceAttr')
  jeeFrontEnd.modifyWithoutSave = true
}

/* Événements de l'onglet Sources */
document.getElementById('sourcestab').addEventListener('click', function(event) {
  let target
  if (target = event.target.closest('#bt_electrackAddSource')) {
    electrackAddSourceRow(null, [])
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
    let tr = target.closest('tr')
    let id = tr.querySelector('.sourceAttr[data-l1key="id"]').value
    if (id == '') {
      tr.remove()
      return
    }
    jeeDialog.confirm('{{Retirer cette source ? Ses mesures enregistrées seront supprimées.}}', function(result) {
      if (result) {
        electrack.ajax('removeSource', { id: id }, function() {
          tr.remove()
        })
      }
    })
    return
  }
  if (target = event.target.closest('#bt_electrackDiscover')) {
    electrack.ajax('discover', {}, function(result) {
      electrack.discovered = result
      electrackRenderDiscover()
      document.getElementById('div_electrackDiscover').style.display = ''
    })
    return
  }
  if (target = event.target.closest('#bt_electrackDiscoverClose')) {
    document.getElementById('div_electrackDiscover').style.display = 'none'
    return
  }
  if (target = event.target.closest('#bt_electrackDiscoverAdd')) {
    electrackAddDiscovered()
    return
  }
})

document.getElementById('in_electrackDiscoverFilter').addEventListener('input', electrackRenderDiscover)
document.getElementById('cb_electrackShowAll').addEventListener('change', electrackRenderDiscover)

function electrackCmdSelect(_cmds, _kind) {
  if (_cmds.length == 0) {
    return '<span class="text-muted">-</span>'
  }
  let html = '<select class="form-control input-sm electrackDiscoverCmd" data-kind="' + _kind + '">'
  html += '<option value="">{{Ne pas utiliser}}</option>'
  _cmds.forEach(function(cmd, index) {
    let label = cmd.name + ' (' + (cmd.unit || '?') + ')'
    if (cmd.apparent) {
      label += ' - {{puissance apparente}}'
    }
    if (cmd.used) {
      label += ' - {{déjà utilisée}}'
    }
    html += '<option value="' + cmd.id + '"' + ((index == 0 && !cmd.used) ? ' selected' : '') + '>' + electrack.escape(label) + '</option>'
  })
  return html + '</select>'
}

function electrackRenderDiscover() {
  let filter = document.getElementById('in_electrackDiscoverFilter').value.toLowerCase()
  let showAll = document.getElementById('cb_electrackShowAll').checked
  let tbody = document.querySelector('#table_electrackDiscover tbody')
  let html = ''
  electrack.discovered.forEach(function(item, index) {
    if (!showAll && (item.derived || item.isEnable != 1)) {
      return
    }
    if (filter != '' && item.name.toLowerCase().indexOf(filter) < 0) {
      return
    }
    let notes = []
    if (item.used) notes.push('{{déjà suivi}}')
    if (item.derived) notes.push('{{calcul d\'un autre plugin}}')
    if (item.isEnable != 1) notes.push('{{désactivé}}')
    if (item.P.some(c => c.apparent)) notes.push('{{puissance apparente (VA) : approximation de la puissance réelle}}')
    html += '<tr data-index="' + index + '">'
    html += '<td><input type="checkbox" class="electrackDiscoverCheck"></td>'
    html += '<td>' + electrack.escape(item.name) + ' <span class="label label-default">' + electrack.escape(item.plugin) + '</span>'
    if (notes.length > 0) html += '<br><small class="text-muted">' + notes.join(', ') + '</small>'
    html += '</td>'
    html += '<td>' + electrackCmdSelect(item.P, 'P') + '</td>'
    html += '<td>' + electrackCmdSelect(item.E, 'E') + '</td>'
    html += '<td><select class="form-control input-sm electrackDiscoverRole">' + electrack.roleOptions() + '</select></td>'
    html += '</tr>'
  })
  tbody.innerHTML = (html == '') ? '<tr><td colspan="5" class="text-center">{{Aucun appareil trouvé}}</td></tr>' : html
  tbody.querySelectorAll('tr[data-index]').forEach(function(tr) {
    tr.querySelector('.electrackDiscoverRole').value = electrack.discovered[tr.getAttribute('data-index')].role
  })
}

function electrackAddDiscovered() {
  let added = 0
  document.querySelectorAll('#table_electrackDiscover tbody tr[data-index]').forEach(function(tr) {
    if (!tr.querySelector('.electrackDiscoverCheck').checked) {
      return
    }
    let source = { role: tr.querySelector('.electrackDiscoverRole').value, isEnable: 1, invert: 0 }
    tr.querySelectorAll('.electrackDiscoverCmd').forEach(function(select) {
      if (select.value != '') {
        source[(select.getAttribute('data-kind') == 'P') ? 'power_cmd_id' : 'energy_cmd_id'] = '#' + select.value + '#'
      }
    })
    if (!source.power_cmd_id && !source.energy_cmd_id) {
      return
    }
    source.displayName = electrack.discovered[tr.getAttribute('data-index')].name
    electrackAddSourceRow(source, [])
    added++
  })
  if (added == 0) {
    jeedomUtils.showAlert({ message: '{{Cochez au moins un appareil avec une commande choisie.}}', level: 'warning' })
    return
  }
  document.getElementById('div_electrackDiscover').style.display = 'none'
  jeedomUtils.showAlert({ message: added + ' {{source(s) ajoutée(s). Pensez à sauvegarder.}}', level: 'success' })
}

/* Onglet Santé */
document.getElementById('bt_electrackHealthTab').addEventListener('click', electrackLoadHealth)
document.getElementById('bt_electrackHealthRefresh').addEventListener('click', electrackLoadHealth)

function electrackLoadHealth() {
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
        html += '<td>' + (kind == 'P' ? '{{Puissance}}' : '{{Index}}') + '</td>'
        if (!info.exists) {
          html += '<td colspan="4"><span class="label label-danger">{{Commande supprimée}} (#' + info.cmd_id + ')</span></td>'
        } else {
          html += '<td>' + electrack.escape(info.value) + ' ' + electrack.escape(info.unit) + ' <small class="text-muted">' + electrack.escape(info.collectDate) + '</small>'
          if (info.mute) html += ' <span class="label label-warning">{{muette}}</span>'
          html += '</td>'
          if (info.lastRaw) {
            html += '<td>' + electrack.escape(info.lastRaw.value) + (kind == 'P' ? ' W' : ' Wh') + ' <small class="text-muted">' + electrack.escape(info.lastRaw.datetime) + '</small></td>'
          } else {
            html += '<td><span class="text-muted">{{pas encore}}</span></td>'
          }
          html += '<td>' + electrackHistoryCell(source, kind) + '</td>'
          html += '<td>' + (info.anomalies24h > 0 ? '<span class="label label-warning">' + info.anomalies24h + '</span>' : '0') + '</td>'
        }
        html += '</tr>'
      }
    })
    document.querySelector('#table_electrackHealth tbody').innerHTML = (html == '') ? '<tr><td colspan="6" class="text-center">{{Aucune source}}</td></tr>' : html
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
      balance += '<span class="label label-success" style="font-size:1em;margin-right:8px;" title="{{Part de ma production consommée sur place}}">{{Autoconsommation}} : ' + (ind.autoconsumption === null ? '-' : ind.autoconsumption + ' %') + '</span>'
      balance += '<span class="label label-success" style="font-size:1em;margin-right:8px;" title="{{Part de ma consommation que je produis moi-même}}">{{Autoproduction}} : ' + (ind.selfsufficiency === null ? '-' : ind.selfsufficiency + ' %') + '</span>'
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

function electrackClassCell(_source) {
  let auto = _source.autoObject ? '{{Pièce auto}} : ' + electrack.escape(_source.autoObject) : '{{Pièce : celle de l\'équipement}}'
  let objects = '<option value="">' + auto + '</option>'
  electrack.taxonomy.objects.forEach(function(object) {
    objects += '<option value="' + object.id + '">' + '&nbsp;&nbsp;'.repeat(object.depth) + electrack.escape(object.name) + '</option>'
  })
  let jeedomCats = _source.jeedomCategories || []
  let autoCat = (jeedomCats.length == 1) ? '{{Catégorie auto}} : ' + electrack.escape(electrack.taxonomy.categories[jeedomCats[0]] || jeedomCats[0]) : '{{Catégorie : à choisir}}'
  let categories = '<option value="">' + autoCat + '</option>'
  for (const key in electrack.taxonomy.categories) {
    categories += '<option value="' + key + '">' + electrack.escape(electrack.taxonomy.categories[key]) + '</option>'
  }
  let html = '<div style="display:flex;flex-wrap:wrap;gap:3px;">'
  html += '<select class="sourceAttr form-control input-sm" data-l1key="object_id" style="width:49%;">' + objects + '</select>'
  html += '<select class="sourceAttr form-control input-sm" data-l1key="category" style="width:49%;' + ((jeedomCats.length != 1 && !_source.category) ? 'border-color:var(--al-warning-color);' : '') + '">' + categories + '</select>'
  html += '<select class="sourceAttr form-control input-sm electrackTypeSelect" data-l1key="type_id" style="width:49%;">' + electrackTypeOptions() + '</select>'
  html += '<input class="sourceAttr form-control input-sm" data-l1key="groups" list="dl_electrackGroups" placeholder="{{Groupes (ex. Serveurs, Noël)}}" title="{{Séparez les groupes par des virgules. Un groupe inconnu est créé.}}" style="width:49%;">'
  html += '</div>'
  return html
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
  electrack.ajax('getContract', { eqLogic_id: electrack.eqLogicId() }, function(result) {
    electrack.contractTemplates = result.templates
    let contract = result.contract
    document.getElementById('sel_electrackContractKind').value = contract ? contract.kind : ''
    document.getElementById('in_electrackKva').value = (contract && contract.kva !== null) ? contract.kva : ''
    document.getElementById('in_electrackTempoCmd').value = (contract && contract.tempo_cmd) ? contract.tempo_cmd : ''
    document.getElementById('div_electrackTariffs').innerHTML = ''
    if (contract) {
      contract.tariffs.forEach(t => electrackAddTariffCard(t))
    }
    electrackSortTariffs()
    let recalc = document.getElementById('div_electrackRecalc')
    recalc.style.display = result.recalc ? '' : 'none'
    recalc.innerHTML = result.recalc ? '<i class="fas fa-sync fa-spin"></i> {{Recalcul des coûts en cours depuis le}} ' + result.recalc.substr(0, 10) + ' {{(par petits lots, toutes les 5 minutes)}}' : ''
    electrackRenderTempoDays(result.tempo)
    electrackRenderTempoOnline(result.tempoOnline)
    electrackContractVisibility()
    electrackLoadOffers()
  })
}

function electrackContractVisibility() {
  let kind = document.getElementById('sel_electrackContractKind').value
  document.querySelectorAll('.electrackContractField').forEach(el => el.style.display = (kind == '') ? 'none' : '')
  document.querySelectorAll('.electrackContractTempo').forEach(el => el.style.display = (kind == 'tempo') ? '' : 'none')
  document.getElementById('bt_electrackSaveContract').style.display = ''
  if (kind == '') {
    // Le bouton reste accessible pour supprimer un contrat existant.
    document.getElementById('bt_electrackSaveContract').closest('.electrackContractField').style.display = ''
    document.getElementById('div_electrackTariffs').innerHTML = ''
  }
}

document.getElementById('sel_electrackContractKind').addEventListener('change', function() {
  document.getElementById('div_electrackTariffs').innerHTML = ''
  if (this.value != '') {
    let today = new Date()
    electrackAddTariffCard({ start_date: today.getFullYear() + '-01-01', periods: (electrack.contractTemplates[this.value] || {}).periods || [] })
    electrackSortTariffs()
  }
  electrackContractVisibility()
})

document.getElementById('bt_electrackTempoCmd').addEventListener('click', function() {
  jeedom.cmd.getSelectModal({ cmd: { type: 'info' } }, function(result) {
    document.getElementById('in_electrackTempoCmd').value = result.human
  })
})

document.getElementById('bt_electrackAddTariff').addEventListener('click', function() {
  // Nouvelle version : copie de la plus récente, à la date du jour, ajoutée à la fin.
  let cards = document.querySelectorAll('#div_electrackTariffs .electrackTariff')
  let base = cards.length > 0 ? electrackReadTariff(cards[cards.length - 1]) : { periods: (electrack.contractTemplates[document.getElementById('sel_electrackContractKind').value] || {}).periods || [] }
  // Date proposée : le 1er du mois qui suit la version la plus récente (à corriger d'après la facture).
  base.start_date = electrackToday()
  if (cards.length > 0 && base.start_date != '' && cards[cards.length - 1].querySelector('.electrackTariffDate').value != '') {
    let last = new Date(cards[cards.length - 1].querySelector('.electrackTariffDate').value + 'T12:00:00')
    let next = new Date(last.getFullYear(), last.getMonth() + 1, 1, 12)
    base.start_date = next.getFullYear() + '-' + String(next.getMonth() + 1).padStart(2, '0') + '-01'
  }
  electrackAddTariffCard(base)
  electrackSortTariffs()
})

function electrackToday() {
  let today = new Date()
  return today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0')
}

/* Versions dans l'ordre chronologique ; repère celle en vigueur aujourd'hui. */
function electrackSortTariffs() {
  let container = document.getElementById('div_electrackTariffs')
  let cards = Array.from(container.querySelectorAll('.electrackTariff'))
  cards.sort((a, b) => a.querySelector('.electrackTariffDate').value.localeCompare(b.querySelector('.electrackTariffDate').value))
  cards.forEach(card => container.appendChild(card))
  let today = electrackToday()
  let current = null
  cards.forEach(function(card) {
    let date = card.querySelector('.electrackTariffDate').value
    if (date != '' && date <= today) current = card
  })
  cards.forEach(function(card) {
    let label = card.querySelector('.electrackTariffCurrent')
    if (label) label.remove()
    if (card === current) {
      card.querySelector('.electrackTariffDate').insertAdjacentHTML('afterend', ' <span class="label label-success electrackTariffCurrent">{{en vigueur}}</span>')
    } else if (card.querySelector('.electrackTariffDate').value > today) {
      card.querySelector('.electrackTariffDate').insertAdjacentHTML('afterend', ' <span class="label label-info electrackTariffCurrent">{{à venir}}</span>')
    }
  })
}

// Tri à la sortie du champ seulement : pendant la frappe de l'année, la date est déjà « valide ».
document.getElementById('div_electrackTariffs').addEventListener('focusout', function(event) {
  if (event.target.classList.contains('electrackTariffDate')) {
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
  let html = '<div class="panel panel-default electrackTariff" data-kind="' + kind + '"><div class="panel-body">'
  if (_offer) {
    html += '<div style="margin-bottom:6px;"><strong>{{Nom de l\'offre}}</strong> <input class="form-control input-sm electrackOfferName" value="' + electrack.escape(_offer.name || '') + '" style="width:250px;display:inline-block;">'
    html += '<input class="electrackOfferId" type="hidden" value="' + electrack.escape(_offer.id || '') + '"></div>'
  } else {
    html += '<div style="margin-bottom:6px;"><strong>{{En vigueur à partir du}}</strong> <input type="date" class="form-control input-sm electrackTariffDate" value="' + electrack.escape(_tariff.start_date || '') + '" style="width:160px;display:inline-block;">'
    html += ' <i class="fas fa-trash cursor bt_electrackRemoveTariff pull-right" title="{{Supprimer cette version}}"></i></div>'
  }
  let taxes = _tariff.taxes || { mode: 'ttc' }
  html += '<div style="margin-bottom:6px;">{{Prix saisis}} <select class="form-control input-sm electrackTaxMode" style="width:auto;display:inline-block;">'
  html += '<option value="ttc"' + (taxes.mode != 'ht' ? ' selected' : '') + '>{{TTC : taxes comprises (grille tarifaire du fournisseur)}}</option>'
  html += '<option value="ht"' + (taxes.mode == 'ht' ? ' selected' : '') + '>{{HT : hors taxes (détail de la facture)}}</option></select></div>'
  html += '<div class="electrackTaxes" style="margin-bottom:6px;' + (taxes.mode == 'ht' ? '' : 'display:none;') + '">'
  html += '{{Accise}} ' + electrackPriceInput('electrackTaxExcise', taxes.excise, '{{auto}}', 'title="{{Vide = barème national (ménages), appliqué à sa date : 0,03062 €/kWh depuis le 01/08/2026.}}"') + ' €/kWh'
  html += ' &nbsp; {{CTA}} ' + electrackPriceInput('electrackTaxCta', taxes.cta, '0', 'title="{{Contribution tarifaire d\'acheminement : montant de la facture divisé par le nombre de mois facturés.}}"') + ' €/{{mois}}'
  html += ' &nbsp; {{TVA}} ' + electrackPriceInput('electrackTaxVat', taxes.vat, '{{auto}}', 'title="{{Vide = taux national : 20 % (5,5 % sur l\'abonnement et la CTA avant le 01/08/2025).}}"') + ' %'
  html += '</div>'
  html += '<div style="margin-bottom:6px;">{{Abonnement}} ' + electrackPriceInput('electrackTariffSubscription', _tariff.subscription, 'ex. 15,65') + ' €/{{mois}}'
  html += ' &nbsp; {{Revente du kWh injecté}} ' + electrackPriceInput('electrackTariffResale', _tariff.resale, '0') + ' €/kWh</div>'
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
    let label = (kind == 'base') ? '{{Prix du kWh}}' : '{{Prix du kWh en dehors des plages (heures pleines)}}'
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
  html += '</div></div>'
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
  } else if (target = event.target.closest('.bt_electrackAddPeriod')) {
    target.closest('.electrackTariff').querySelector('.electrackPeriods').insertAdjacentHTML('beforeend', electrackPeriodRow({ name: 'HC', windows: '', price: '' }, 'custom'))
  } else if (target = event.target.closest('.bt_electrackRemovePeriod')) {
    target.closest('.electrackPeriod').remove()
  }
})

document.getElementById('bt_electrackSaveContract').addEventListener('click', function() {
  let contract = {
    kind: document.getElementById('sel_electrackContractKind').value,
    kva: document.getElementById('in_electrackKva').value,
    tempo_cmd_id: document.getElementById('in_electrackTempoCmd').value,
    tariffs: []
  }
  document.querySelectorAll('#div_electrackTariffs .electrackTariff').forEach(card => contract.tariffs.push(electrackReadTariff(card)))
  if (contract.kind != '' && contract.tariffs.length == 0) {
    jeedomUtils.showAlert({ message: '{{Ajoutez au moins une version de tarif.}}', level: 'warning' })
    return
  }
  // Deux versions aux prix identiques : souvent une date oubliée après « Ajouter une version ».
  let signatures = {}
  let duplicate = null
  contract.tariffs.forEach(function(tariff) {
    let copy = Object.assign({}, tariff)
    delete copy.start_date
    let key = JSON.stringify(copy)
    if (signatures[key]) duplicate = [signatures[key], tariff.start_date]
    signatures[key] = tariff.start_date
  })
  if (duplicate) {
    jeeDialog.confirm('{{Les versions du}} ' + duplicate[0] + ' {{et du}} ' + duplicate[1] + ' {{ont exactement les mêmes prix. Vérifiez les prix et les dates. Enregistrer quand même ?}}', function(result) {
      if (result) electrackSaveContract(contract)
    })
    return
  }
  electrackSaveContract(contract)
})

function electrackSaveContract(contract) {
  electrack.ajax('saveContract', { eqLogic_id: electrack.eqLogicId(), contract: JSON.stringify(contract) }, function(result) {
    let message = '{{Contrat enregistré.}}'
    if (result.recalcFrom) {
      message += ' {{Les coûts sont recalculés depuis le}} ' + result.recalcFrom + '.'
    }
    jeedomUtils.showAlert({ message: message, level: 'success' })
    electrackLoadContract()
  })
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
      html += '<span class="label" style="background-color:' + (colors[day.color] || '#777') + ';margin:2px;display:inline-block;" title="' + electrack.escape(day.origin || '') + '">' + electrack.escape(day.day.substr(5)) + '</span>'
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
    return '<span class="text-muted">{{après la première mesure}}</span>'
  }
  if (h.count == 0) {
    return '<span class="text-muted">' + (h.historized ? '{{rien avant le suivi}}' : '{{commande non historisée}}') + '</span>'
  }
  return '<small>' + electrack.escape(h.from.substr(0, 10)) + ' → ' + electrack.escape(h.to.substr(0, 10)) + '</small> '
    + '<a class="btn btn-default btn-xs bt_electrackImport" data-id="' + _source.id + '"><i class="fas fa-file-import"></i> {{Importer}}</a>'
}

document.getElementById('table_electrackHealth').addEventListener('click', function(event) {
  let button = event.target.closest('.bt_electrackImport')
  if (!button) {
    return
  }
  jeeDialog.confirm('{{Importer l\'historique Jeedom de cette source ? Les valeurs antérieures au suivi seront ajoutées aux statistiques.}}', function(result) {
    if (result) {
      electrack.ajax('importHistory', { id: button.getAttribute('data-id') }, function() {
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
document.addEventListener('change', function(event) {
  if (event.target.classList && event.target.classList.contains('electrackTaxMode')) {
    event.target.closest('.electrackTariff').querySelector('.electrackTaxes').style.display = (event.target.value == 'ht') ? '' : 'none'
  }
})

/* Couleur Tempo en ligne */
function electrackRenderTempoOnline(_status) {
  document.getElementById('cb_electrackTempoOnline').checked = _status.enabled
  let text = ''
  if (_status.enabled) {
    text = _status.known + ' {{jours connus}}'
    if (_status.backfillRemaining > 0) text += ', {{récupération de l\'historique en cours}} (' + _status.backfillRemaining + ' {{saison(s) restante(s)}})'
    if (_status.lastFetch) text += ', {{dernière mise à jour le}} ' + _status.lastFetch
  }
  document.getElementById('span_electrackTempoOnline').textContent = text
}

document.getElementById('cb_electrackTempoOnline').addEventListener('change', function() {
  electrack.ajax('setTempoOnline', { enabled: this.checked ? 1 : 0 }, function() {
    electrackLoadContract()
  })
})
