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

/* Groupes : plusieurs appareils additionnés, créés depuis l'accueil, modifiés dans l'onglet Équipement. */

/* Liste à cocher des appareils, compteur par compteur. */
function electrackGroupListHtml(_meters) {
  if (_meters.length == 0) {
    return '<div class="alert alert-warning">{{Aucun appareil suivi pour l\'instant : ajoutez d\'abord un compteur et ses appareils.}}</div>'
  }
  let html = '<div style="margin-bottom:8px;"><input class="form-control input-sm electrackGroupFilter" placeholder="{{Rechercher un appareil}}" style="width:250px;display:inline-block;"> '
  html += '<span class="text-muted electrackGroupCount" style="margin-left:10px;"></span></div>'
  html += '<div class="table-responsive" style="max-height:450px;overflow:auto;"><table class="table table-condensed electrackGroupTable" style="max-width:700px;"><thead><tr>'
  html += '<th style="width:30px;"></th><th>{{Appareil}}</th><th style="width:120px;">{{En ce moment}}</th></tr></thead><tbody>'
  _meters.forEach(function(meter) {
    if (_meters.length > 1) {
      html += '<tr class="active"><td colspan="3"><strong><i class="fas fa-tachometer-alt"></i> ' + electrack.escape(meter.name) + '</strong></td></tr>'
    }
    let depth = function(source) {
      let d = 0
      let parent = source.parent_id
      while (parent && d < 10) {
        let p = meter.sources.find(s => s.id == parent)
        if (!p) break
        parent = p.parent_id
        d++
      }
      return d
    }
    electrackGroupTreeOrder(meter.sources).forEach(function(source) {
      let power = (source.power === null || source.power === undefined) ? '<span class="text-muted">-</span>' : Math.round(source.power).toLocaleString() + ' W'
      html += '<tr data-id="' + source.id + '" data-parent="' + (source.parent_id || '') + '">'
      html += '<td><input type="checkbox" class="electrackGroupCheck"' + (source.checked ? ' checked' : '') + '></td>'
      html += '<td class="electrackGroupName" style="padding-left:' + (8 + 20 * depth(source)) + 'px;">' + electrackGroupLabel(source.name) + '<small class="text-muted electrackGroupNote" style="display:block;"></small></td>'
      html += '<td class="electrackLive">' + power + '</td></tr>'
    })
  })
  return html + '</tbody></table></div>'
}

/* « [Pièce][Prise frigo] » : le nom, et la pièce dessous. */
function electrackGroupLabel(_name) {
  let match = /^\[(.*)\]\[(.*)\]$/.exec(_name)
  if (!match) return '<strong class="electrackGroupLabel">' + electrack.escape(_name) + '</strong>'
  return '<strong class="electrackGroupLabel">' + electrack.escape(match[2]) + '</strong> <small class="text-muted">' + electrack.escape(match[1]) + '</small>'
}

/* Appareils dans l'ordre de leur branchement (un appareil sous le circuit qui l'alimente). */
function electrackGroupTreeOrder(_sources, _parent, _depth) {
  let result = []
  if ((_depth || 0) > 10) return result
  _sources.filter(s => (_parent === undefined) ? (!s.parent_id || !_sources.some(p => p.id == s.parent_id)) : s.parent_id == _parent)
    .sort((a, b) => a.name.localeCompare(b.name))
    .forEach(function(source) {
      result.push(source)
      result = result.concat(electrackGroupTreeOrder(_sources, source.id, (_depth || 0) + 1))
    })
  return result
}

/* Compteur d'appareils cochés ; signale ceux déjà comptés avec le circuit qui les alimente. */
function electrackGroupRefresh(_container) {
  let table = _container.querySelector('.electrackGroupTable')
  if (!table) return
  let checked = {}
  table.querySelectorAll('tr[data-id]').forEach(tr => checked[tr.getAttribute('data-id')] = tr.querySelector('.electrackGroupCheck').checked)
  table.querySelectorAll('tr[data-id]').forEach(function(tr) {
    let note = ''
    let parent = tr.getAttribute('data-parent')
    for (let i = 0; parent && i < 10; i++) {
      let row = table.querySelector('tr[data-id="' + parent + '"]')
      if (!row) break
      if (checked[parent]) {
        note = '{{déjà compté avec}} ' + row.querySelector('.electrackGroupLabel').textContent
        break
      }
      parent = row.getAttribute('data-parent')
    }
    tr.querySelector('.electrackGroupNote').textContent = (checked[tr.getAttribute('data-id')] && note) ? note : ''
  })
  let n = Object.values(checked).filter(v => v).length
  _container.querySelector('.electrackGroupCount').textContent = n + ' {{appareil(s) coché(s)}}'
}

function electrackGroupChecked(_container) {
  return Array.from(_container.querySelectorAll('.electrackGroupCheck:checked')).map(cb => cb.closest('tr').getAttribute('data-id'))
}

/* Accueil : création */
function electrackGroupNewOpen() {
  electrack.ajax('groupChoices', {}, function(meters) {
    let list = document.getElementById('div_electrackGroupNewList')
    list.innerHTML = electrackGroupListHtml(meters)
    electrackGroupRefresh(list)
    document.getElementById('in_electrackGroupName').value = ''
    document.getElementById('div_electrackHome').style.display = 'none'
    document.getElementById('div_electrackGroupNew').style.display = ''
    document.getElementById('in_electrackGroupName').focus()
  })
}

function electrackGroupNewClose() {
  document.getElementById('div_electrackGroupNew').style.display = 'none'
  document.getElementById('div_electrackGroupNewList').innerHTML = ''
  document.getElementById('div_electrackHome').style.display = ''
}

function electrackGroupCreate() {
  let name = document.getElementById('in_electrackGroupName').value.trim()
  if (name == '') {
    jeedomUtils.showAlert({ message: '{{Donnez un nom au groupe}}', level: 'warning' })
    return
  }
  let sources = electrackGroupChecked(document.getElementById('div_electrackGroupNewList'))
  if (sources.length == 0) {
    jeedomUtils.showAlert({ message: '{{Cochez au moins un appareil}}', level: 'warning' })
    return
  }
  let button = document.getElementById('bt_electrackGroupCreate')
  if (button.classList.contains('disabled')) return
  button.classList.add('disabled')
  electrack.ajax('createGroup', { name: name, sources: JSON.stringify(sources) }, function(result) {
    window.location.href = 'index.php?v=d&m=electrack&p=electrack&id=' + result.id
  }, true, () => button.classList.remove('disabled'))
}

/* Équipement d'un groupe : appareils modifiables, enregistrés avec l'équipement */
function electrackGroupLoadMembers(_eqLogic) {
  let section = document.getElementById('div_electrackGroupMembers')
  let list = document.getElementById('div_electrackGroupMembersList')
  list.innerHTML = ''
  let isGroup = !!(_eqLogic.id && _eqLogic.configuration && _eqLogic.configuration.level == 'group')
  section.style.display = isGroup ? '' : 'none'
  if (!isGroup) return
  electrack.ajax('groupChoices', { eqLogic_id: _eqLogic.id }, function(meters) {
    list.innerHTML = electrackGroupListHtml(meters)
    electrackGroupRefresh(list)
  })
}

function electrackGroupSaveMembers(_eqLogic) {
  let list = document.getElementById('div_electrackGroupMembersList')
  if (!list.querySelector('.electrackGroupTable')) return
  electrack.ajax('saveGroupMembers', { eqLogic_id: _eqLogic.id, sources: JSON.stringify(electrackGroupChecked(list)) }, null, false)
}

/* Événements */
document.getElementById('div_electrackRoot').addEventListener('click', function(event) {
  if (event.target.closest('#bt_electrackGroupNew')) {
    electrackGroupNewOpen()
  } else if (event.target.closest('#bt_electrackGroupCancel')) {
    electrackGroupNewClose()
  } else if (event.target.closest('#bt_electrackGroupCreate')) {
    electrackGroupCreate()
  }
})

document.getElementById('div_electrackRoot').addEventListener('change', function(event) {
  if (event.target.classList.contains('electrackGroupCheck')) {
    electrackGroupRefresh(event.target.closest('.electrackGroupTable').closest('.table-responsive').parentNode)
  }
})

document.getElementById('div_electrackRoot').addEventListener('input', function(event) {
  if (!event.target.classList.contains('electrackGroupFilter')) return
  let filter = event.target.value.toLowerCase()
  event.target.parentNode.parentNode.querySelectorAll('.electrackGroupTable tr[data-id]').forEach(function(tr) {
    tr.style.display = (filter == '' || tr.querySelector('.electrackGroupName').textContent.toLowerCase().indexOf(filter) >= 0) ? '' : 'none'
  })
})
