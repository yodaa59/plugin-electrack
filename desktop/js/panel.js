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

var electrackP = {
  type: 'day',
  date: null,
  escape: function(_text) {
    let div = document.createElement('div')
    div.textContent = (_text === null || _text === undefined) ? '' : _text
    return div.innerHTML
  },
  kwh: function(_wh) {
    if (_wh === null || _wh === undefined) return '-'
    let kwh = _wh / 1000
    return kwh.toLocaleString(undefined, { maximumFractionDigits: (Math.abs(kwh) < 10) ? 2 : 1 }) + ' kWh'
  },
  euro: function(_value) {
    if (_value === null || _value === undefined) return '-'
    return Number(_value).toLocaleString(undefined, { style: 'currency', currency: 'EUR' })
  },
  percent: function(_value) {
    if (_value === null || _value === undefined) return ''
    let color = (_value > 0) ? 'var(--al-danger-color)' : 'var(--al-success-color)'
    return '<span style="color:' + color + ';">' + (_value > 0 ? '+' : '') + _value + ' %</span>'
  }
}

function electrackPanelLoad() {
  if (!electrackPanel.eqLogic_id) {
    return
  }
  document.querySelectorAll('#div_electrackPeriodType a').forEach(a => {
    a.classList.toggle('btn-success', a.getAttribute('data-type') == electrackP.type)
    a.classList.toggle('btn-default', a.getAttribute('data-type') != electrackP.type)
  })
  domUtils.ajax({
    type: 'POST',
    url: 'plugins/electrack/core/ajax/electrack.ajax.php',
    data: { action: 'panel', eqLogic_id: electrackPanel.eqLogic_id, type: electrackP.type, date: electrackP.date || '' },
    dataType: 'json',
    global: false,
    error: function(error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' })
    },
    success: function(data) {
      if (data.state != 'ok') {
        jeedomUtils.showAlert({ message: data.result, level: 'danger' })
        return
      }
      electrackPanelRender(data.result)
    }
  })
}

function electrackPeriodLabel(_period) {
  let start = new Date(_period.start)
  let options = {
    day: { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' },
    week: { day: 'numeric', month: 'long', year: 'numeric' },
    month: { month: 'long', year: 'numeric' },
    year: { year: 'numeric' }
  }[_period.type]
  let label = start.toLocaleDateString(undefined, options)
  if (_period.type == 'week') {
    label = '{{Semaine du}} ' + label
  }
  return label
}

function electrackPanelRender(_data) {
  electrackP.prev = _data.period.prev
  electrackP.next = _data.period.next
  document.getElementById('span_electrackPeriodLabel').textContent = electrackPeriodLabel(_data.period)
  document.getElementById('bt_electrackNext').classList.toggle('disabled', _data.period.isCurrent)
  electrackPanelTiles(_data)
  electrackPanelChart(_data)
  electrackPanelTop(_data)
  electrackPanelProduction(_data)
  electrackPanelHeating(_data)
}

function electrackTile(_title, _value, _detail, _help) {
  return '<div class="col-lg-2 col-md-4 col-sm-6"><div class="panel panel-default" style="min-height:105px;"><div class="panel-body" style="padding:8px 10px;">'
    + '<div class="text-muted" style="font-size:0.9em;">' + _title + (_help ? ' <sup><i class="fas fa-question-circle tooltips" title="' + _help + '"></i></sup>' : '') + '</div>'
    + '<div style="font-size:1.5em;font-weight:bold;margin:3px 0;">' + _value + '</div>'
    + '<div style="font-size:0.85em;">' + (_detail || '') + '</div>'
    + '</div></div></div>'
}

function electrackPanelTiles(_data) {
  let ind = _data.indicators
  let tree = _data.tree
  let html = ''
  let comparison = ind.comparison || {}
  let detail = ''
  if (comparison.vsPrevious !== null && comparison.vsPrevious !== undefined) detail += electrackP.percent(comparison.vsPrevious) + ' {{vs période précédente}}<br>'
  if (comparison.vsLastYear !== null && comparison.vsLastYear !== undefined) detail += electrackP.percent(comparison.vsLastYear) + ' {{vs l\'an dernier}}'
  html += electrackTile('{{Consommation}}', electrackP.kwh(_data.total), detail, _data.period.isCurrent ? '{{Période en cours : comparée à date, au même nombre de jours.}}' : '')
  if (tree.cost && tree.cost.total !== null) {
    html += electrackTile('{{Coût}}', electrackP.euro(tree.cost.total), '{{dont abonnement}} ' + electrackP.euro(tree.cost.subscription))
  }
  if (ind.projection) {
    html += electrackTile('{{Projection}}', electrackP.euro(ind.projection.month), '{{fin du mois}}<br>' + electrackP.euro(ind.projection.year) + ' {{fin d\'année}}' + (ind.projection.reliable ? '' : '<br><small class="text-warning">{{moins de 14 jours de données}}</small>'),
      '{{Coût à date + coût moyen par jour des 14 derniers jours × jours restants.}}')
  }
  if (ind.baseload) {
    html += electrackTile('{{Consommation de fond}}', ind.baseload.power.toLocaleString() + ' W', '{{soit environ}} ' + ind.baseload.yearlyKwh.toLocaleString() + ' kWh/{{an}}',
      '{{Ce que le site consomme en permanence, même la nuit : moyenne, sur les jours de la période, de la plus faible puissance sur 30 minutes.}}')
  }
  if (ind.peak) {
    let detail = new Date(ind.peak.at.replace(' ', 'T')).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    if (ind.peak.ratio !== null) {
      let color = (ind.peak.ratio >= 90) ? 'var(--al-danger-color)' : ((ind.peak.ratio >= 75) ? 'var(--al-warning-color)' : 'inherit')
      detail += '<br><span style="color:' + color + ';">' + ind.peak.ratio + ' % {{de}} ' + ind.peak.kva + ' kVA</span>'
    }
    html += electrackTile('{{Pic de puissance}}', Math.round(ind.peak.power).toLocaleString() + ' W', detail, '{{Puissance maximale soutirée au réseau, comparée à la puissance souscrite du contrat.}}')
  }
  if (tree.indicators) {
    html += electrackTile('{{Autoproduction}}', (tree.indicators.selfsufficiency === null ? '-' : Number(tree.indicators.selfsufficiency).toLocaleString() + ' %'),
      '{{Autoconsommation}} : ' + (tree.indicators.autoconsumption === null ? '-' : Number(tree.indicators.autoconsumption).toLocaleString() + ' %'),
      '{{Autoproduction : part de ma consommation que je produis. Autoconsommation : part de ma production consommée sur place.}}')
  }
  if (ind.anomalies && ind.anomalies.length > 0) {
    let list = ind.anomalies.map(a => electrackP.escape(a.name) + ' : ×' + a.ratio).join('<br>')
    html += electrackTile('<i class="fas fa-exclamation-triangle" style="color:var(--al-warning-color);"></i> {{Inhabituel}}', ind.anomalies.length, list,
      '{{Appareils qui consomment nettement plus que d\'habitude : moyenne des 7 derniers jours supérieure à 1,5 fois celle des 4 semaines précédentes.}}')
  }
  document.getElementById('div_electrackTiles').innerHTML = html
}

function electrackPanelChart(_data) {
  let stepLabels = { slot: '%H:%M', day: '%e %b', month: '%b %Y' }
  let series = _data.series.map(s => ({ type: 'column', name: s.name, data: s.data, stack: 'conso' }))
  if (_data.series.length == 0) {
    series.push({ type: 'column', name: '{{Consommation}}', data: _data.consumption })
  }
  if (_data.production) {
    series.push({ type: 'spline', name: '{{Production}}', data: _data.production, color: '#f5b400', marker: { enabled: false } })
  }
  if (_data.cost) {
    series.push({ type: 'line', name: '{{Coût}}', data: _data.cost, yAxis: 1, color: '#888', dashStyle: 'ShortDot', marker: { enabled: false }, tooltip: { valueSuffix: ' €', valueDecimals: 2 } })
  }
  Highcharts.chart('div_electrackChart', {
    time: { useUTC: false },
    chart: { backgroundColor: 'transparent', style: { fontFamily: 'inherit' } },
    title: { text: null },
    credits: { enabled: false },
    xAxis: { type: 'datetime', labels: { format: '{value:' + stepLabels[_data.period.step] + '}' } },
    yAxis: [
      { title: { text: 'kWh' }, min: 0, stackLabels: { enabled: false } },
      { title: { text: '€' }, opposite: true, min: 0, visible: !!_data.cost }
    ],
    legend: { enabled: true },
    tooltip: { shared: true, valueSuffix: ' kWh', valueDecimals: 3, xDateFormat: { slot: '%A %e %b %H:%M', day: '%A %e %B', month: '%B %Y' }[_data.period.step] },
    plotOptions: { column: { stacking: 'normal', borderWidth: 0, pointPadding: 0.05, groupPadding: 0.05 } },
    series: series
  })
}

function electrackPanelTop(_data) {
  let top = _data.indicators.top || []
  if (top.length == 0) {
    document.getElementById('div_electrackTop').innerHTML = '<p class="text-muted">{{Aucun appareil suivi sur ce compteur.}}</p>'
    return
  }
  let max = Math.max(...top.map(t => t.energy), 1)
  let html = '<table class="table table-condensed">'
  top.forEach(function(item) {
    let width = Math.max(1, Math.round(item.energy / max * 100))
    html += '<tr><td style="width:45%;">' + electrackP.escape(item.name) + '</td><td><div style="background:var(--al-info-color);opacity:0.6;height:10px;width:' + width + '%;"></div></td>'
      + '<td style="white-space:nowrap;text-align:right;">' + electrackP.kwh(item.energy) + (item.cost !== null ? '<br><small class="text-muted">' + electrackP.euro(item.cost) + '</small>' : '') + '</td></tr>'
  })
  let tree = _data.tree
  if (tree.unmeasured !== null && tree.unmeasured !== undefined) {
    html += '<tr><td><em>{{Non mesuré}}</em></td><td></td><td style="text-align:right;">' + electrackP.kwh(tree.unmeasured) + '</td></tr>'
  }
  document.getElementById('div_electrackTop').innerHTML = html + '</table>'
}

function electrackPanelProduction(_data) {
  let ind = _data.tree.indicators
  document.getElementById('div_electrackProductionRow').style.display = ind ? '' : 'none'
  if (!ind) return
  let html = '<div class="row">'
  html += electrackTile('{{Produit}}', electrackP.kwh(ind.production), '')
  html += electrackTile('{{Consommé sur place}}', electrackP.kwh(ind.selfConsumed), (ind.autoconsumption === null ? '' : Number(ind.autoconsumption).toLocaleString() + ' % {{de la production}}'))
  html += electrackTile('{{Renvoyé au réseau}}', electrackP.kwh(ind.export), (_data.tree.cost && _data.tree.cost.resale ? electrackP.euro(_data.tree.cost.resale) + ' {{de revente}}' : ''))
  let balance = _data.tree.balance
  if (balance.battery_charge !== null || balance.battery_discharge !== null) {
    html += electrackTile('{{Batterie}}', electrackP.kwh(balance.battery_discharge), '{{restitués}}, ' + electrackP.kwh(balance.battery_charge) + ' {{stockés}}')
  }
  document.getElementById('div_electrackProduction').innerHTML = html + '</div>'
}

function electrackPanelHeating(_data) {
  let heating = _data.indicators.heating
  let months = heating ? heating.months.filter(m => m.kwhPerDju !== null) : []
  document.getElementById('div_electrackHeatingRow').style.display = (months.length > 0) ? '' : 'none'
  if (months.length == 0) return
  // Deux séries alignées par mois de l'année : 12 derniers mois et les 12 précédents
  let all = heating.months
  let categories = all.slice(12).map(m => new Date(m.month + '-01T00:00:00').toLocaleDateString(undefined, { month: 'short' }))
  Highcharts.chart('div_electrackHeating', {
    chart: { type: 'column', backgroundColor: 'transparent' },
    title: { text: null },
    credits: { enabled: false },
    xAxis: { categories: categories },
    yAxis: { title: { text: 'kWh / {{degré-jour}}' }, min: 0 },
    tooltip: { shared: true, valueDecimals: 2, valueSuffix: ' kWh/DJ' },
    series: [
      { name: '{{12 mois précédents}}', data: all.slice(0, 12).map(m => m.kwhPerDju), color: '#aaaaaa' },
      { name: '{{12 derniers mois}}', data: all.slice(12).map(m => m.kwhPerDju), color: '#e4572e' }
    ]
  })
}

document.getElementById('div_electrackPanel').addEventListener('click', function(event) {
  let target
  if (target = event.target.closest('#div_electrackPeriodType a')) {
    electrackP.type = target.getAttribute('data-type')
    electrackPanelLoad()
  } else if (target = event.target.closest('#bt_electrackPrev')) {
    electrackP.date = electrackP.prev
    electrackPanelLoad()
  } else if (target = event.target.closest('#bt_electrackNext')) {
    if (!target.classList.contains('disabled')) {
      electrackP.date = electrackP.next
      electrackPanelLoad()
    }
  } else if (target = event.target.closest('#bt_electrackToday')) {
    electrackP.date = null
    electrackPanelLoad()
  }
})

electrackPanelLoad()
