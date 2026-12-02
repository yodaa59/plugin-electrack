# Electrack

*[English below](#english)*

**Sachez où part votre électricité, et combien elle vous coûte, avec les appareils que vous avez
déjà dans Jeedom.**

Electrack additionne les mesures de votre compteur Linky, de vos prises connectées, pinces
ampèremétriques ou onduleur solaire, et les répartit par compteur, pièce, type d'appareil, catégorie
et groupe. Il chiffre chaque kWh au prix de votre contrat, taxes comprises, et vous dit si une autre
offre vous coûterait moins cher.

## Pourquoi Electrack

- **Rien à acheter, rien à activer** : il utilise les appareils déjà dans Jeedom, sans activer
  l'historique de vos commandes.
- **Pas de double comptage** : une prise branchée sur un circuit déjà mesuré est retirée du circuit.
  Ce qui n'est mesuré par aucun appareil apparaît à part, comme « non mesuré ».
- **Le vrai coût** : Base, heures creuses, Tempo ou offre personnalisée, avec l'abonnement, l'accise,
  la CTA et la TVA. Chaque kWh garde le prix de son époque quand vos tarifs changent.
- **Le bon contrat** : votre consommation réelle des 12 derniers mois, rejouée demi-heure par
  demi-heure avec les offres que vous saisissez.
- **Les erreurs repérées pour vous** : mesure à l'envers, appareil compté deux fois, appareil qui
  n'envoie plus rien.
- **Un assistant** vous guide en trois étapes, et l'historique déjà gardé par Jeedom peut être
  importé : les chiffres sont exploitables tout de suite.

## Aperçu

![Panel d'analyse : consommation du mois par appareil, indicateurs, production](docs/images/electrack_panel.png)

| Mes appareils | Comparateur d'offres |
| --- | --- |
| ![Mes appareils](docs/images/electrack_mes-appareils.png) | ![Comparateur](docs/images/electrack_comparatif.png) |
| **Suivi du jour** | **Widget** |
| ![Suivi](docs/images/electrack_suivi.png) | ![Widget](docs/images/electrack_dashboard.png) |

*Captures réalisées sur une maison de démonstration.*

## Fonctions

- Puissance, énergie et coût par appareil, pièce, type, catégorie et groupe
- Production solaire et batterie : autoconsommation, autoproduction, revente
- Panel d'analyse : graphiques, comparaison avec la période précédente et l'an dernier,
  consommation de fond, pic de puissance, projection du coût, appareils inhabituels, chauffage
  corrigé de la météo
- Commandes pour le dashboard et les scénarios, widget avec la courbe de la journée
- Couleur Tempo lue dans Jeedom ou sur internet, avec les commandes couleur du jour et de demain
- Interface en français et en anglais

## Compatibilité

- Jeedom 4.4 ou plus récent, Debian 11 à 13
- Smart, Luna, Atlas, Raspberry Pi, Docker, installation libre
- Aucun démon, aucune dépendance à installer ; écritures groupées toutes les 5 minutes pour
  ménager la carte SD ou la mémoire eMMC

## Vie privée

Aucune donnée ne quitte votre box. Seule option extérieure, désactivée par défaut : la couleur Tempo
lue sur le service gratuit api-couleur-tempo.fr, qui ne reçoit aucune donnée.

## Documentation

- [Documentation](docs/fr_FR/index.md) : démarrage rapide, réglages, questions fréquentes
- [Changelog](docs/fr_FR/changelog.md)
- [Signaler un problème](https://github.com/yodaa59/plugin-electrack/issues)

Licence AGPL v3.

---

<a id="english"></a>

# Electrack (English)

**Know where your electricity goes, and what it costs, with the devices you already have in
Jeedom.**

Electrack adds up the measurements of your Linky meter, smart plugs, current clamps or solar
inverter, and breaks them down by meter, room, device type, category and group. It costs each kWh
at your contract's price, taxes included, and tells you whether another offer would cost you less.

Tariffs and taxes follow French electricity contracts (Base, Peak/Off-peak, Tempo, excise, CTA, VAT).

## Why Electrack

- **Nothing to buy, nothing to enable**: it uses the devices already in Jeedom, without enabling
  the history of your commands.
- **No double counting**: a plug on a circuit already measured is removed from the circuit. What no
  device measures appears separately, as « not measured ».
- **The real cost**: Base, off-peak hours, Tempo or custom offer, with subscription, excise, CTA
  and VAT. Each kWh keeps the price of its time when your tariffs change.
- **The right contract**: your actual consumption of the last 12 months, replayed half-hour by
  half-hour with the offers you enter.
- **Mistakes spotted for you**: reversed measurement, device counted twice, device that stopped
  reporting.
- **A wizard** guides you in three steps, and the history already kept by Jeedom can be imported:
  figures are usable right away.

## Preview

*Screenshots of the French interface, taken on a demonstration house.*

![Analysis panel](docs/images/electrack_panel.png)

| My devices | Offer comparator |
| --- | --- |
| ![My devices](docs/images/electrack_mes-appareils.png) | ![Comparator](docs/images/electrack_comparatif.png) |

## Features

- Power, energy and cost per device, room, type, category and group
- Solar production and battery: self-consumption, self-sufficiency, resale
- Analysis panel: charts, comparison with the previous period and last year, base load, power peak,
  cost projection, unusual devices, weather-corrected heating
- Commands for the dashboard and scenarios, widget with the day's curve
- Tempo color read in Jeedom or from the internet, with today's and tomorrow's color commands
- French and English interface

## Compatibility

- Jeedom 4.4 or later, Debian 11 to 13
- Smart, Luna, Atlas, Raspberry Pi, Docker, DIY installation
- No daemon, no dependency to install; writes grouped every 5 minutes to spare the SD card or eMMC
  memory

## Privacy

No data leaves your box. Only external option, disabled by default: the Tempo color read from the
free service api-couleur-tempo.fr, which receives no data.

## Documentation

- [Documentation](docs/en_US/index.md): quick start, settings, frequently asked questions
- [Changelog](docs/en_US/changelog.md)
- [Report a problem](https://github.com/yodaa59/plugin-electrack/issues)

AGPL v3 licence.
