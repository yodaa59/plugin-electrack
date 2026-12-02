# Electrack plugin

Tracks the electricity consumption and production of a Jeedom installation, broken down by meter,
room, group, device type and category, and costed in euros.

> The plugin is under development: this page describes the features already available.
>
> Tariffs and taxes (Base, Peak/Off-peak, Tempo, excise, CTA, VAT) follow French electricity
> contracts.

> Screenshots show the French interface.

## Quick start

1. **Plugins → Plugin management**: enable Electrack.
2. **Plugins → Energy → Electrack → Add a meter**: the wizard suggests the device measuring the whole
   house (usually the Linky teleinfo), then your measured devices.
3. Choose your contract and copy the prices from your bill (you can do it later).
4. In the summary, keep **Import the Jeedom history** ticked: statistics and the comparator can be
   used right away.
5. The first figures arrive within 10 minutes: the meter's **Tracking** tab, and the
   **Home → Electrack** menu for the analysis panel.

Then, arrange your devices by room, type or group in the **My devices** tab, and check whether
**settings to check** are flagged there.

## Principle

The plugin relies on the devices you already have in Jeedom: Linky meter (teleinfo), smart plugs,
current clamps, solar inverter, battery… It needs no specific hardware, and you do not have to
enable Jeedom history on your commands.

- A **meter** is a main electricity meter (the house, the garage…).
- A **source** is a device that measures electricity, attached to a meter.

## Configuration

### First setup: the wizard

![Wizard](../images/electrack_assistant.png)

In **Plugins → Energy → Electrack**, click **Add a meter**: a wizard guides you through
three steps:

1. **Your meter**: its name and the device measuring the whole house (usually the Linky teleinfo;
   the plugin suggests one from its name, check it). Without such a device, choose « None »: the
   meter will add up your devices.
2. **Your devices**: tick the plugs, clamps or inverters to track. Do not tick totals that are
   already calculated (summaries, virtual devices adding up other devices).
3. **Your contract**: Base, Peak/Off-peak or Tempo, with the prices from your bill. Optional.

The summary shows, for each device, since when Jeedom has kept its history, and offers to import it:
statistics and the comparator can then be used right away. The meter can be used as soon as the
wizard ends; the first figures appear within 10 minutes.

### My devices

![My devices](../images/electrack_mes-appareils.png)

The **My devices** tab of a meter lists what is measured, with the value **right now** and the time
of the last value received (an orange triangle flags a device that no longer sends anything). Devices
connected behind another one are indented below it.

- **Add devices**: same list as in the wizard, with the current value of each one to recognize it.
- **Click on a device** to edit it: name, what it is, room, device type, groups. By default, the
  room and the category are those of the equipment in Jeedom.
- **Remove this device** also deletes its recorded measurements.
- Remember to **Save** (green button at the top).

The meter's name, parent object and activation are in the **Equipment** tab, as for any Jeedom
equipment.

**Settings to check**: the plugin examines the measurements and flags at the top of the tab (and
once in the Jeedom message center) two common mistakes:

- **a reversed measurement**: a consumption or a production that is almost always negative over the
  last 48 hours (clamp mounted backwards, for example). It would be counted as zero. **Fix the sign**
  ticks « Reversed values » and recalculates the energy of the measurements still kept (7 days by
  default), within 5 minutes;
- **a device connected to a circuit already measured**: over the last 14 days, its consumption never
  exceeds that of the circuit, and the circuit rises when the device switches on. Without this
  setting, it would be counted twice in the totals by room, type or category. **Connect it there**
  sets « Connected to ».

Nothing is changed without your agreement. **That is not the case** dismisses the suggestion for
good.

### Advanced options

To keep the screens simple, some settings only appear when **Show advanced options** is ticked in
the plugin configuration:

- choice of the **measurements** used for each device (power, kWh meter); without the option, the
  plugin takes those declared by the equipment (generic types);
- **grid** and **battery** roles (purchase, export, signed values) in addition to « device » and
  « production »;
- **Connected to**: only if the device is already measured by another one, for example a plug on a
  circuit measured by a module. Otherwise, it is directly on the meter;
- **Reversed values** (module mounted backwards, inverter), **max power** (above it, a value is
  considered impossible) and **off after** (delay without a value after which the device is no
  longer counted);
- category, custom contract (several periods, weekend), excise and VAT entered by hand;
- the meter's **Commands** tab, and creation of an empty meter.

**Signed values**: a grid clamp or a battery that sends a single value, positive or negative, is
declared with the signed grid or signed battery role. The plugin separates both directions by
itself.

### General settings

In the plugin configuration:

- **Show advanced options**: see above.
- **Raw measurement retention**: 7 days by default.
- **Half-hour detail retention**: 24 months by default (used to recalculate costs and by the
  comparator).
- **Maximum possible power**: 36,000 W by default.
- **Silent source after**: 1 hour by default.

## My contract

![My contract](../images/electrack_mon-contrat.png)

The **My contract** tab of a meter describes your electricity offer, to cost the consumption in
euros. At the top, a summary shows today's kWh price and subscription, taxes included. Below, two
sub-tabs: **My prices** and **Comparison**. Choose a model: the plugin pre-fills its structure, you
only have to copy the prices from your bill. The contract is recorded with the meter's **Save**
button.

- **Base**: a single kWh price.
- **Peak hours / off-peak hours**: peak-hour price, and off-peak hours and price (22:00-06:00 by
  default, to adapt: several periods possible, separated by commas).
- **Tempo**: off-peak hours and prices for each day color. **The day's color comes** from a Jeedom
  device (meter teleinfo, other plugin; the commands found are suggested), from the internet, or
  from your own input. The Tempo day runs from 6 am to 6 am the next day. A color can be corrected
  by hand. With **the internet**, the plugin queries the free service api-couleur-tempo.fr every
  hour (today's and tomorrow's color) and, when enabled, fetches past colors, to cost the history and
  the comparator. No data is sent. A color read from a command or entered by hand takes priority.
  The meter then has two commands, **Tempo color today** and **Tempo color tomorrow** (BLEU, BLANC,
  ROUGE, empty if unknown), usable in scenarios.
- **Custom** (advanced options): as many periods as needed, with days (6,7 for the weekend).

Also enter the subscription (€ per month), the subscribed power and, if you produce and sell, the
resale price of the kWh sent to the grid.

**My prices are taxes included or excluding taxes** (once for the whole contract): **taxes
included** by default, as on the supplier's price list. If you copy the details of a bill (prices
excluding taxes), choose **excluding taxes**: the plugin then adds the taxes. Only the CTA must be
entered; excise and VAT are automatic (editable in advanced options).

- **Excise** (€/kWh): left empty, it follows the national household scale, at its date (0.02100 on
  01/02/2024, 0.03370 on 01/02/2025, 0.02998 on 01/08/2025, 0.03085 on 01/02/2026, 0.03062 on
  01/08/2026). Before February 2024, enter it. The scale is updated with the plugin.
- **CTA** (€/month, excluding taxes): transmission tariff contribution. The bill gives it as an
  amount: divide it by the number of months billed (e.g. 18.26 € over 9 months = 2.03 €/month).
- **VAT on energy**: left empty, 20 %. The subscription and the CTA always follow the national rate
  (5.5 % before 1 August 2025, 20 % after).

Cost taxes included = (kWh × (price excluding taxes + excise) + subscription + CTA) × (1 + VAT).
The resale of the surplus stays excluding taxes.

**My prices changed**: the plugin first asks for **the date** from which the new prices apply (it is
on the bill or the supplier's letter), then copies the previous prices: only edit those that
changed. Each kWh stays counted at the price of its time. Prices added or corrected afterwards
trigger the recalculation of costs from their date, in the background. Price periods are listed
from the most recent to the oldest, each summarized on one line (**Edit** to expand it); the one
that applies today is labeled « current ».

The cost of a device is its energy at the price of the moment (without accounting for the share
covered by a solar production). The cost of the meter includes the subscription, prorated by day.

### Compare with other offers

![Comparison](../images/electrack_comparatif.png)

In the **Comparison** sub-tab of **My contract**, enter the offers you are interested in from their
price list (the plugin keeps no catalog), then click **Compare**. The plugin replays your actual
consumption of the last 12 months, half-hour by half-hour, with each offer and with your current
contract, resale included, and ranks the offers from the cheapest to the most expensive.

As long as the data covers less than a year, annual amounts are extrapolated: the result says so.
For Tempo, the share of consumption on days whose color is unknown is flagged (those days are
counted as blue). Days with no measurement at all (outage, silent device) are flagged too: their
consumption is missing, amounts are a little low, but the differences between offers remain valid.

## Tracking

The **Tracking** tab gathers the meter's energy and the measurement status.

### Energy

![Tracking](../images/electrack_suivi.png)

The **Tracking** tab of a meter shows, for today, yesterday, the last 7 days, this month or last
month:

- the **meter balance**: electricity bought from the grid, sent to the grid, produced, stored in the
  battery and taken from the battery (only what exists at your home);
- the **total consumption**, calculated as: bought + produced + taken from the battery − sent
  − stored in the battery;
- the consumption of each device, arranged according to the « Connected to » option;
- the **not measured**: what remains when the measured devices are removed from the totals. If it is
  negative, a source is probably badly declared or counted twice.

If the meter has a production (solar panels, wind turbine…), two rates are added:

- **Self-consumption**: the share of what you produce that you consume on site,
  (production − sent to the grid) / production;
- **Self-sufficiency**: the share of your consumption that you produce yourself,
  (production − sent to the grid) / consumption.

Energy stored in the battery from your production counts as consumed on site.

The **Data** column shows the share of time actually measured. For a device without an index, the
last power received is extended for at most 20 minutes (adjustable): beyond that, the time without
measurement is counted as a gap rather than inventing a consumption.

### Measurement status

Below the energy, the measurement status shows for each device the last value received. A device
that no longer sends anything is flagged « no longer reporting ». In advanced options, the last value
recorded by the plugin, the values discarded over 24 hours and the recording status are also shown.

**Past to import**: if Jeedom has kept the history of a device, the column shows since when.
**Import** adds it to the statistics, in the background (7 days of history every 5 minutes): charts
and the comparator can then be used right away. Spurious values in the history (an index dropping to
0 for an instant, for example) are discarded as during collection.

Received values are grouped in memory and recorded every 5 minutes, to limit writes to the SD card
or eMMC memory of the box.

## Classification

Each source can be classified in four ways, by clicking on it in the **My devices** tab:

- **Room**: taken automatically from the Jeedom object of the device. Totals go up to the parent
  rooms (Office → Basement → House).
- **Category**: taken from the Jeedom category of the device. To choose only if it has several or
  none (the field is then flagged).
- **Device type**: to choose from a list (appliances, heating, computing…), which you can extend
  with **+ New type…**.
- **Groups**: free groupings (Servers, Christmas…), separated by commas. A device can belong to
  several groups.

The **Breakdown** section of the plugin home page shows the totals by room, type, category or group.
Nothing is counted twice: a plug connected to a circuit already measured is removed from the
circuit. Only groups, which can overlap, can exceed the total (this is then indicated).

## Dashboard

Each meter has commands usable on the dashboard and in scenarios: current power, energy of the day,
month and year, not measured of the day. With a contract, the cost of the day, month and year is
added (subscription included for meters). With a production, the day's production, export,
self-consumption and self-sufficiency are added; with a battery, its charge and discharge of the day.

### Groups

A group adds up several devices, even if they belong to different meters (Servers, Downstairs
heating…). On the plugin home page, **Create a group**: give it a name and tick its devices (their
current power helps recognize them). The group becomes an equipment, in **Dashboard tracking**, with
its power, energy and cost of the day, month and year. A device connected to a circuit already ticked
is not counted twice (this is shown in the list).

To edit a group, open its equipment: its devices are in the **Equipment** tab, to tick or untick,
then **Save**. Renaming the equipment renames the group. Deleting the equipment deletes the group
(the devices are not affected). The **Groups** field of each device, in **My devices**, remains
usable.

From the Breakdown, **Create the equipment** adds an equipment for a room, a group, a type or a
category, with its current power and its energy of the day, month and year. It appears in
**Dashboard tracking**. Power is updated every minute, energies every 5 minutes.

## Analysis panel

![Panel](../images/electrack_panel.png)

The panel (menu **Home → Electrack**) shows, for each meter and for a day, a week, a month
or a year (arrows to navigate):

- the consumption chart, per half-hour, per day or per month, split between the biggest consumers,
  the others and the not measured; production and cost are added when relevant;
- the biggest consumers of the period;
- the indicators, each one only if its data exists:
  - **comparison** with the previous period and the same period last year (to date for the current
    period);
  - **base load**: what the house consumes permanently, even at night;
  - **power peak**, compared to the subscribed power;
  - **projection** of the cost at the end of the month and of the year: cost to date, plus the
    average daily cost of the last 14 days for the rest of the period;
  - **unusual** devices: those consuming clearly more than usual over the last 7 days;
  - **weather-corrected heating**: the consumption of Heating-type devices per degree-day, to compare
    two winters. Choose an outdoor temperature command in the meter's Equipment tab; the plugin reads
    it every hour.

## Widget

![Widget](../images/electrack_dashboard.png)

On the dashboard, a meter shows its current power, its energy and cost of the day, and a small chart
of the day's consumption per half-hour.

## Frequently asked questions

**The « not measured » is negative.**
The measured devices exceed the main meter: a device is probably counted twice. Look at the top of
**My devices** for a flagged setting. Otherwise, check that a plug on a circuit already measured has
**Connected to** set (advanced options), and that no total (summary, virtual device adding up other
devices) was added as a device.

**A device is flagged « no longer reporting ».**
It has sent nothing for 1 hour (adjustable). The problem comes from the device or its plugin (plug
unplugged, module out of range, plugin stopped), not from Electrack. The time without measurement is
counted as a gap, without inventing a consumption.

**Costs stay at zero.**
A contract with prices is needed (**My contract** tab). If the summary says that no price applies
today, the date of your prices is in the future: correct it. After a price change, costs are
recalculated in the background, within a few minutes.

**The total differs from my bill.**
Compare with a device measuring the whole house (Linky teleinfo): without it, the plugin only knows
the sum of your devices. Then check the **Data** column of the Tracking tab (below 95 %, measurements
are missing), the **taxes included or excluding taxes** choice and the CTA. On a real bill covering
several months, the difference found is one cent.

**Tempo days are counted as blue.**
Their color is unknown. Choose where it comes from in **My contract** (Jeedom command or the
internet): with the internet, past colors are fetched and costs recalculated. A color can also be
corrected by hand.

**The history import does not start.**
It starts after the first recorded measurement, about ten minutes after creation, then advances by
7 days every 5 minutes (**Tracking** tab, **Past to import** column). If the column says that Jeedom
kept no past data, there is nothing to import: the command's history was not enabled in Jeedom.

**I have no Linky nor main clamp.**
The plugin works: choose « None » in the wizard, and the meter adds up your devices. There will
simply be no « not measured », nor comparison with the bill.

**I changed supplier or tariff.**
If only your prices change, use **My prices changed** with the effective date: the past keeps its
old prices. Changing the contract type (for example from Base to Tempo) replaces all recorded prices,
old ones included, and recalculates the past with the new contract.

**How much space does the plugin take?**
About 4 MB per device for 2 years of half-hour detail, plus 7 days of raw measurements. Daily and
monthly totals are kept without limit and weigh very little. Both durations are set in the plugin
configuration.

**Does my data leave my box?**
No. Only the Tempo color from the internet, if you enable it, queries the free service
api-couleur-tempo.fr, which receives no data.
