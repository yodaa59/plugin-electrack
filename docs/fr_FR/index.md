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

### Créer un compteur

Dans **Plugins → Énergie → Suivi électrique**, cliquez sur **Ajouter un compteur**, donnez-lui un nom
(par exemple « Maison ») et sauvegardez.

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
Avec une production, s'ajoutent la production, l'injection, l'autoconsommation et l'autoproduction
du jour ; avec une batterie, sa charge et sa décharge du jour.

Depuis la Répartition, **Créer l'équipement** ajoute un équipement pour une pièce, un groupe, un type
ou une catégorie, avec sa puissance actuelle et son énergie du jour, du mois et de l'année. Il
apparaît dans **Suivis pour le dashboard**. La puissance est mise à jour chaque minute, les énergies
toutes les 5 minutes.

## Santé

L'onglet **Santé** d'un compteur indique, pour chaque source, la dernière valeur reçue par Jeedom,
la dernière valeur enregistrée par le plugin et le nombre de valeurs écartées sur 24 heures.
Une source qui n'envoie plus rien est signalée « muette ».

Les valeurs reçues sont regroupées en mémoire et enregistrées toutes les 5 minutes, pour limiter
les écritures sur la carte SD ou la mémoire eMMC de la box.
