# Plugin Suivi électrique

Suivi de la consommation et de la production d'électricité d'une installation Jeedom,
décomposée par compteur, pièce, groupe, type d'appareil et catégorie, et chiffrée en euros.

> Le plugin est en cours de développement : cette page décrit les fonctions déjà disponibles.

## Principe

Le plugin s'appuie sur les appareils que vous avez déjà dans Jeedom : compteur Linky (téléinfo),
prises connectées, pinces ampèremétriques, onduleur solaire, batterie… Il n'a besoin d'aucun
matériel particulier, ni d'activer l'historique Jeedom sur vos commandes.

- Un **compteur** correspond à un compteur électrique général (la maison, le garage…).
- Une **source** est un appareil qui mesure l'électricité, rattaché à un compteur.

## Configuration

### Première configuration : l'assistant

Dans **Plugins → Énergie → Suivi électrique**, cliquez sur **Assistant**. En trois étapes :

1. **Votre compteur** : son nom et l'appareil qui mesure toute la maison (en général la téléinfo du
   Linky ; le plugin le propose d'après son nom, vérifiez-le). Sans un tel appareil, choisissez
   « Aucun » : le compteur additionnera vos appareils.
2. **Vos appareils** : cochez les prises, pinces ou onduleurs à suivre. Ne cochez pas les totaux déjà
   calculés (résumés, virtuels qui additionnent d'autres appareils).
3. **Votre contrat** : Base, HP/HC ou Tempo, avec les prix de votre facture. Facultatif.

Le récapitulatif indique, pour chaque appareil, depuis quand Jeedom a gardé son historique, et
propose de l'importer : les statistiques et le comparateur sont alors exploitables tout de suite.
Le compteur est utilisable dès la fin de l'assistant ; les premiers chiffres apparaissent dans les
10 minutes.

### Créer un compteur à la main

Cliquez sur **Ajouter un compteur**, donnez-lui un nom (par exemple « Maison ») et sauvegardez, puis
ajoutez ses sources.

### Ajouter les sources

Dans l'onglet **Sources** du compteur :

1. Cliquez sur **Rechercher mes appareils** : le plugin liste les équipements Jeedom qui mesurent
   une puissance (W) ou une énergie (kWh).
2. Cochez ceux à suivre, vérifiez les commandes proposées et indiquez **ce que c'est**
   (consommation d'un appareil, électricité achetée au réseau, production…).
3. Cliquez sur **Ajouter la sélection**, puis sur **Sauvegarder**.

Une source peut avoir une commande de **puissance**, une commande d'**index** (énergie cumulée), ou
les deux. L'index est le plus fiable : si Jeedom redémarre, l'énergie consommée pendant l'arrêt est
retrouvée au relevé suivant.

Les commandes déjà calculées par d'autres plugins (Suivi Conso, Énergie, virtuels calculés…) sont
masquées par défaut : les ajouter compterait deux fois la même énergie.

**Options d'une source**

- **Branché sur** : seulement si l'appareil est déjà mesuré par une autre source, par exemple une
  prise branchée sur un circuit mesuré par une pince. Sinon, laissez « Compteur général ».
- **Inverser le signe** : pour un appareil qui compte en négatif ce qui devrait être positif.
- **Puissance max** : au-delà, une valeur est jugée impossible et écartée.

**Valeurs signées** : une pince réseau ou une batterie qui envoie une seule valeur, positive ou
négative, se déclare avec « Réseau, valeur signée » ou « Batterie, valeur signée ». Le plugin sépare
lui-même les deux sens.

### Réglages généraux

Dans la configuration du plugin :

- **Conservation des mesures brutes** : 7 jours par défaut.
- **Puissance maximale possible** : 36 000 W par défaut.
- **Source muette après** : 1 heure par défaut.

## Contrat

L'onglet **Contrat** d'un compteur décrit votre offre d'électricité, pour chiffrer la consommation
en euros. Choisissez un modèle : le plugin pré-remplit sa structure, vous n'avez qu'à recopier les
prix de votre facture.

- **Base** : un seul prix du kWh.
- **Heures pleines / heures creuses** : prix des heures pleines, et horaires et prix des heures
  creuses (22:00-06:00 par défaut, à adapter : plusieurs plages possibles, séparées par des virgules).
- **Tempo** : horaires des heures creuses et prix pour chaque couleur de jour. La couleur du jour est
  lue chaque heure dans une commande Jeedom (téléinfo du Linky, autre plugin) et enregistrée. Le jour
  Tempo va de 6 h à 6 h le lendemain. Une couleur peut être corrigée à la main.
  Sans commande Jeedom, cochez **Récupérer la couleur sur internet** : le plugin interroge chaque
  heure le service gratuit api-couleur-tempo.fr (couleur du jour et du lendemain) et, à l'activation,
  récupère les couleurs passées, pour chiffrer l'historique et le comparateur. Aucune donnée n'est
  envoyée. Une couleur lue dans une commande ou saisie à la main reste prioritaire. Le compteur a
  alors deux commandes, **Couleur Tempo du jour** et **Couleur Tempo de demain** (BLEU, BLANC, ROUGE,
  vide si inconnue), utilisables dans les scénarios.
- **Personnalisé** : autant de plages que nécessaire, avec des jours (6,7 pour le week-end).

Indiquez aussi l'abonnement (€ par mois), la puissance souscrite et, si vous revendez votre production,
le prix de revente du kWh injecté.

**Prix TTC ou HT** : par défaut, les prix sont saisis **TTC**, comme sur la grille tarifaire du
fournisseur. Si vous recopiez le détail d'une facture (prix hors taxes), choisissez **HT** : le plugin
ajoute alors les taxes.

- **Accise** (€/kWh) : laissée vide, elle suit le barème national des ménages, à sa date (0,02100 au
  01/02/2024, 0,03370 au 01/02/2025, 0,02998 au 01/08/2025, 0,03085 au 01/02/2026, 0,03062 au
  01/08/2026). Avant février 2024, saisissez-la. Le barème est mis à jour avec le plugin.
- **CTA** (€/mois, HT) : contribution tarifaire d'acheminement. La facture la donne en montant :
  divisez-le par le nombre de mois facturés (ex. 18,26 € sur 9 mois = 2,03 €/mois).
- **TVA** : laissée vide, 20 % (et 5,5 % sur l'abonnement et la CTA avant le 1er août 2025).

Coût TTC = (kWh × (prix HT + accise) + abonnement + CTA) × (1 + TVA). La revente du surplus reste
hors taxes.

**Changement de prix** : ajoutez une **version** avec sa date d'effet, plutôt que de modifier
l'ancienne. Chaque kWh est valorisé au prix en vigueur au moment où il a été consommé. Une version
ajoutée ou modifiée après coup déclenche le recalcul des coûts depuis sa date, en tâche de fond.
Les versions sont classées par date ; celle qui s'applique aujourd'hui porte l'étiquette
« en vigueur ». Une nouvelle version est proposée au 1er du mois qui suit la plus récente : vérifiez
la date d'effet sur votre facture.

Le coût d'un appareil est son énergie au prix du moment (sans tenir compte de la part couverte par
une production solaire). Le coût du compteur comprend l'abonnement, au prorata des jours.

### Comparer avec d'autres offres

En bas de l'onglet **Contrat**, saisissez les offres qui vous intéressent à partir de leur grille
tarifaire (le plugin ne tient pas de catalogue), puis cliquez sur **Comparer**. Le plugin rejoue
votre consommation réelle des 12 derniers mois, demi-heure par demi-heure, avec chaque offre et avec
votre contrat actuel, revente comprise, et classe les offres de la moins chère à la plus chère.

Tant que les données couvrent moins d'un an, les montants annuels sont extrapolés : le résultat
l'indique. Pour Tempo, la part de la consommation tombée des jours dont la couleur n'est pas connue
est signalée (ces jours sont comptés en bleu).

## Énergie

L'onglet **Énergie** d'un compteur montre, pour aujourd'hui, hier, les 7 derniers jours, ce mois ou
le mois dernier :

- le **bilan du compteur** : électricité achetée au réseau, renvoyée au réseau, produite, mise en
  batterie et reprise de la batterie (seulement ce qui existe chez vous) ;
- la **consommation totale**, calculée ainsi : achetée + produite + reprise de la batterie − renvoyée
  − mise en batterie ;
- la consommation de chaque appareil, rangée selon l'option « Branché sur » ;
- le **non mesuré** : ce qui reste quand on retire des totaux les appareils mesurés. S'il est négatif,
  une source est sans doute mal déclarée ou comptée deux fois.

Si le compteur a une production (panneaux solaires, éolienne…), deux taux s'ajoutent :

- **Autoconsommation** : la part de ce que vous produisez que vous consommez sur place,
  (production − renvoyé au réseau) / production ;
- **Autoproduction** : la part de votre consommation que vous produisez vous-même,
  (production − renvoyé au réseau) / consommation.

L'énergie mise en batterie à partir de votre production compte comme consommée sur place.

La colonne **Données** indique la part du temps réellement mesurée. Pour un appareil sans index,
la dernière puissance reçue est prolongée au plus 20 minutes (réglable) : au-delà, le temps sans
mesure est compté comme un trou plutôt que d'inventer une consommation.

## Classement

Chaque source peut être rangée de quatre façons, dans la colonne **Classement** de l'onglet Sources :

- **Pièce** : reprise automatiquement de l'objet Jeedom de l'appareil. Les totaux remontent aux pièces
  parentes (Bureau → Sous-sol → Maison).
- **Catégorie** : reprise de la catégorie Jeedom de l'appareil. À choisir seulement s'il en a
  plusieurs ou aucune (le champ est alors signalé).
- **Type d'appareil** : à choisir dans une liste (électroménager, chauffage, informatique…), que vous
  pouvez compléter avec **+ Nouveau type…**.
- **Groupes** : regroupements libres (Serveurs, Noël…), séparés par des virgules. Un appareil peut
  être dans plusieurs groupes.

La partie **Répartition** de la page d'accueil du plugin affiche les totaux par pièce, type,
catégorie ou groupe. Rien n'est compté deux fois : une prise branchée sur un circuit déjà mesuré est
retirée du circuit. Seuls les groupes, qui peuvent se recouper, peuvent dépasser le total (c'est
alors indiqué).

## Dashboard

Chaque compteur dispose de commandes utilisables sur le dashboard et dans les scénarios :
puissance actuelle, énergie du jour, du mois et de l'année, non mesuré du jour.
Avec un contrat, s'ajoutent le coût du jour, du mois et de l'année (abonnement compris pour les
compteurs). Avec une production, s'ajoutent la production, l'injection, l'autoconsommation et l'autoproduction
du jour ; avec une batterie, sa charge et sa décharge du jour.

Depuis la Répartition, **Créer l'équipement** ajoute un équipement pour une pièce, un groupe, un type
ou une catégorie, avec sa puissance actuelle et son énergie du jour, du mois et de l'année. Il
apparaît dans **Suivis pour le dashboard**. La puissance est mise à jour chaque minute, les énergies
toutes les 5 minutes.

## Panel d'analyse

Le panel (menu **Accueil → Suivi électrique**) affiche, pour chaque compteur et pour un jour, une
semaine, un mois ou une année (flèches pour naviguer) :

- le graphique de la consommation, par demi-heure, par jour ou par mois, découpée entre les appareils
  les plus gourmands, les autres et le non mesuré ; la production et le coût s'y ajoutent s'il y a lieu ;
- les appareils les plus gourmands de la période ;
- les indicateurs, chacun seulement si ses données existent :
  - **comparaison** avec la période précédente et la même période l'an dernier (à date pour la
    période en cours) ;
  - **consommation de fond** : ce que la maison consomme en permanence, même la nuit ;
  - **pic de puissance**, comparé à la puissance souscrite ;
  - **projection** du coût à la fin du mois et de l'année ;
  - **appareils inhabituels** : ceux qui consomment nettement plus que d'habitude ces 7 derniers jours ;
  - **chauffage corrigé de la météo** : la consommation des appareils de type Chauffage par
    degré-jour, pour comparer deux hivers. Il faut choisir une commande de température extérieure
    dans l'onglet Équipement du compteur ; le plugin la relève chaque heure.

## Widget

Sur le dashboard, un compteur affiche sa puissance actuelle, son énergie et son coût du jour, et un
petit graphique de la consommation de la journée par demi-heure.

## Santé

L'onglet **Santé** d'un compteur indique, pour chaque source, la dernière valeur reçue par Jeedom,
la dernière valeur enregistrée par le plugin et le nombre de valeurs écartées sur 24 heures.
Une source qui n'envoie plus rien est signalée « muette ».

**Historique Jeedom** : si la commande d'une source est historisée dans Jeedom, la colonne du même
nom indique la période disponible avant le début du suivi. **Importer** l'ajoute aux statistiques,
en tâche de fond (7 jours d'historique toutes les 5 minutes) : les graphiques et le comparateur sont
alors exploitables tout de suite. Les valeurs parasites de l'historique (index tombé à 0 un instant,
par exemple) sont écartées comme pendant la collecte.

Les valeurs reçues sont regroupées en mémoire et enregistrées toutes les 5 minutes, pour limiter
les écritures sur la carte SD ou la mémoire eMMC de la box.
