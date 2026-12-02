# Plugin Electrack

Suivi de la consommation et de la production d'électricité d'une installation Jeedom,
décomposée par compteur, pièce, groupe, type d'appareil et catégorie, et chiffrée en euros.

> Le plugin est en cours de développement : cette page décrit les fonctions déjà disponibles.

## Démarrage rapide

1. **Plugins → Gestion des plugins** : activez Electrack.
2. **Plugins → Énergie → Electrack → Ajouter un compteur** : l'assistant propose l'appareil qui
   mesure toute la maison (téléinfo du Linky en général), puis vos appareils mesurés.
3. Choisissez votre contrat et recopiez les prix de votre facture (vous pouvez le faire plus tard).
4. Au récapitulatif, laissez coché **Importer l'historique Jeedom** : les statistiques et le
   comparateur sont exploitables tout de suite.
5. Les premiers chiffres arrivent dans les 10 minutes : onglet **Suivi** du compteur, et menu
   **Accueil → Electrack** pour le panel d'analyse.

Ensuite, rangez vos appareils par pièce, type ou groupe dans l'onglet **Mes appareils**, et regardez
si des **réglages à vérifier** y sont signalés.

## Principe

Le plugin s'appuie sur les appareils que vous avez déjà dans Jeedom : compteur Linky (téléinfo),
prises connectées, pinces ampèremétriques, onduleur solaire, batterie… Il n'a besoin d'aucun
matériel particulier, ni d'activer l'historique Jeedom sur vos commandes.

- Un **compteur** correspond à un compteur électrique général (la maison, le garage…).
- Une **source** est un appareil qui mesure l'électricité, rattaché à un compteur.

## Configuration

### Première configuration : l'assistant

![Assistant](../images/electrack_assistant.png)

Dans **Plugins → Énergie → Electrack**, cliquez sur **Ajouter un compteur** : un assistant
vous guide en trois étapes :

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

### Mes appareils

![Mes appareils](../images/electrack_mes-appareils.png)

L'onglet **Mes appareils** d'un compteur liste ce qui est mesuré, avec la valeur **en ce moment** et
l'heure de la dernière valeur reçue (un triangle orange signale un appareil qui n'envoie plus rien).
Les appareils branchés derrière un autre sont décalés en dessous de lui.

- **Ajouter des appareils** : même liste que dans l'assistant, avec la valeur actuelle de chacun pour
  le reconnaître.
- **Cliquez sur un appareil** pour le modifier : nom, ce que c'est, pièce, type d'appareil, groupes.
  Par défaut, la pièce et la catégorie sont celles de l'équipement dans Jeedom.
- **Retirer cet appareil** supprime aussi ses mesures enregistrées.
- Pensez à **Sauvegarder** (bouton vert en haut).

Le nom du compteur, son objet parent et son activation sont dans l'onglet **Équipement**, comme pour
tout équipement Jeedom.

**Réglages à vérifier** : le plugin examine les mesures et signale en haut de l'onglet (et une fois
dans le centre de messages de Jeedom) deux erreurs fréquentes :

- **une mesure à l'envers** : une consommation ou une production presque toujours négative sur les
  dernières 48 heures (pince montée à l'envers, par exemple). Elle serait comptée à zéro.
  **Corriger le signe** coche « Valeurs à l'envers » et recalcule l'énergie des mesures encore
  conservées (7 jours par défaut), dans les 5 minutes ;
- **un appareil branché sur un circuit déjà mesuré** : sur les 14 derniers jours, sa consommation ne
  dépasse jamais celle du circuit, et le circuit augmente quand l'appareil s'allume. Sans réglage, il
  serait compté deux fois dans les totaux par pièce, type ou catégorie. **Le brancher dessus** règle
  « Branché sur ».

Rien n'est modifié sans votre accord. **Ce n'est pas le cas** écarte la suggestion pour de bon.

### Options avancées

Pour garder les écrans simples, certains réglages n'apparaissent que si **Afficher les options
avancées** est coché dans la configuration du plugin :

- choix des **mesures** utilisées pour chaque appareil (puissance, compteur kWh) ; sans l'option, le
  plugin prend celles déclarées par l'équipement (types génériques) ;
- rôles **réseau** et **batterie** (achat, renvoi, valeurs signées) en plus de « appareil » et
  « production » ;
- **Branché sur** : seulement si l'appareil est déjà mesuré par un autre, par exemple une prise
  branchée sur un circuit mesuré par un module. Sinon, il est directement sur le compteur ;
- **Valeurs à l'envers** (module monté à l'envers, onduleur), **puissance max** (au-delà, une valeur
  est jugée impossible) et **éteint après** (délai sans valeur au-delà duquel l'appareil n'est plus
  compté) ;
- catégorie, contrat personnalisé (plusieurs plages, week-end), accise et TVA saisies à la main ;
- onglet **Commandes** du compteur, et création d'un compteur vide.

**Valeurs signées** : une pince réseau ou une batterie qui envoie une seule valeur, positive ou
négative, se déclare avec « Réseau, valeur signée » ou « Batterie, valeur signée ». Le plugin sépare
lui-même les deux sens.

### Réglages généraux

Dans la configuration du plugin :

- **Afficher les options avancées** : voir ci-dessus.
- **Conservation des mesures brutes** : 7 jours par défaut.
- **Conservation du détail par demi-heure** : 24 mois par défaut (recalcul des coûts et comparateur).
- **Puissance maximale possible** : 36 000 W par défaut.
- **Source muette après** : 1 heure par défaut.

## Mon contrat

![Mon contrat](../images/electrack_mon-contrat.png)

L'onglet **Mon contrat** d'un compteur décrit votre offre d'électricité, pour chiffrer la
consommation en euros. En haut, un résumé indique le prix du kWh et l'abonnement d'aujourd'hui, taxes
comprises. Dessous, deux sous-onglets : **Mes prix** et **Comparatif**. Choisissez un modèle : le plugin pré-remplit sa structure, vous n'avez qu'à recopier les
prix de votre facture. Le contrat est enregistré avec le bouton **Sauvegarder** du compteur.

- **Base** : un seul prix du kWh.
- **Heures pleines / heures creuses** : prix des heures pleines, et horaires et prix des heures
  creuses (22:00-06:00 par défaut, à adapter : plusieurs plages possibles, séparées par des virgules).
- **Tempo** : horaires des heures creuses et prix pour chaque couleur de jour. La couleur du jour est
  lue chaque heure dans une commande Jeedom (téléinfo du Linky, autre plugin) et enregistrée. Le jour
  Tempo va de 6 h à 6 h le lendemain. Une couleur peut être corrigée à la main.
  **La couleur du jour vient** : d'un appareil Jeedom (les commandes trouvées sont proposées), d'internet,
  ou de votre saisie. Avec **internet**, le plugin interroge chaque
  heure le service gratuit api-couleur-tempo.fr (couleur du jour et du lendemain) et, à l'activation,
  récupère les couleurs passées, pour chiffrer l'historique et le comparateur. Aucune donnée n'est
  envoyée. Une couleur lue dans une commande ou saisie à la main reste prioritaire. Le compteur a
  alors deux commandes, **Couleur Tempo du jour** et **Couleur Tempo de demain** (BLEU, BLANC, ROUGE,
  vide si inconnue), utilisables dans les scénarios.
- **Personnalisé** (options avancées) : autant de plages que nécessaire, avec des jours (6,7 pour le
  week-end).

Indiquez aussi l'abonnement (€ par mois), la puissance souscrite et, si vous produisez et revendez,
le prix de revente du kWh renvoyé au réseau.

**Mes prix sont TTC ou HT** (une fois pour tout le contrat) : par défaut **TTC**, comme sur la grille
tarifaire du fournisseur. Si vous recopiez le détail d'une facture (prix hors taxes), choisissez
**HT** : le plugin ajoute alors les taxes. Seule la CTA est à saisir ; l'accise et la TVA sont
automatiques (modifiables en options avancées).

- **Accise** (€/kWh) : laissée vide, elle suit le barème national des ménages, à sa date (0,02100 au
  01/02/2024, 0,03370 au 01/02/2025, 0,02998 au 01/08/2025, 0,03085 au 01/02/2026, 0,03062 au
  01/08/2026). Avant février 2024, saisissez-la. Le barème est mis à jour avec le plugin.
- **CTA** (€/mois, HT) : contribution tarifaire d'acheminement. La facture la donne en montant :
  divisez-le par le nombre de mois facturés (ex. 18,26 € sur 9 mois = 2,03 €/mois).
- **TVA sur l'énergie** : laissée vide, 20 %. L'abonnement et la CTA suivent toujours le taux national (5,5 % avant le 1er août 2025, 20 % ensuite).

Coût TTC = (kWh × (prix HT + accise) + abonnement + CTA) × (1 + TVA). La revente du surplus reste
hors taxes.

**Mes prix ont changé** : le plugin demande d'abord **la date** à partir de laquelle les nouveaux prix
s'appliquent (elle figure sur la facture ou le courrier du fournisseur), puis reprend les prix
précédents : modifiez seulement ceux qui ont changé. Chaque kWh reste compté au prix de son époque.
Des prix ajoutés ou corrigés après coup déclenchent le recalcul des coûts depuis leur date, en
tâche de fond. Les périodes de prix sont listées de la plus récente à la plus ancienne, chacune
résumée sur une ligne (**Modifier** pour la détailler) ; celle qui s'applique aujourd'hui porte
l'étiquette « en vigueur ».

Le coût d'un appareil est son énergie au prix du moment (sans tenir compte de la part couverte par
une production solaire). Le coût du compteur comprend l'abonnement, au prorata des jours.

### Comparer avec d'autres offres

![Comparatif](../images/electrack_comparatif.png)

Dans le sous-onglet **Comparatif** de **Mon contrat**, saisissez les offres qui vous intéressent à partir de leur grille
tarifaire (le plugin ne tient pas de catalogue), puis cliquez sur **Comparer**. Le plugin rejoue
votre consommation réelle des 12 derniers mois, demi-heure par demi-heure, avec chaque offre et avec
votre contrat actuel, revente comprise, et classe les offres de la moins chère à la plus chère.

Tant que les données couvrent moins d'un an, les montants annuels sont extrapolés : le résultat
l'indique. Pour Tempo, la part de la consommation tombée des jours dont la couleur n'est pas connue
est signalée (ces jours sont comptés en bleu). Les jours sans aucune mesure (panne, appareil muet)
sont aussi signalés : leur consommation manque, les montants sont un peu bas, mais les écarts entre
offres restent valables.

## Suivi

L'onglet **Suivi** regroupe l'énergie du compteur et l'état des mesures.

### Énergie

![Suivi](../images/electrack_suivi.png)

L'onglet **Suivi** d'un compteur montre, pour aujourd'hui, hier, les 7 derniers jours, ce mois ou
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

### État des mesures

Sous l'énergie, l'état des mesures indique pour chaque appareil la dernière valeur reçue. Un appareil
qui n'envoie plus rien est signalé « plus de nouvelles ». En options avancées s'affichent aussi la
dernière valeur enregistrée par le plugin, les valeurs écartées sur 24 heures et l'état de
l'enregistrement.

**Passé à importer** : si Jeedom a gardé l'historique d'un appareil, la colonne indique depuis quand.
**Importer** l'ajoute aux statistiques, en tâche de fond (7 jours d'historique toutes les 5 minutes) :
les graphiques et le comparateur sont alors exploitables tout de suite. Les valeurs parasites de
l'historique (index tombé à 0 un instant, par exemple) sont écartées comme pendant la collecte.

Les valeurs reçues sont regroupées en mémoire et enregistrées toutes les 5 minutes, pour limiter
les écritures sur la carte SD ou la mémoire eMMC de la box.

## Classement

Chaque source peut être rangée de quatre façons, en cliquant dessus dans l'onglet **Mes appareils** :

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

### Groupes

Un groupe additionne plusieurs appareils, même s'ils dépendent de compteurs différents (Serveurs,
Chauffage du bas…). Sur la page d'accueil du plugin, **Créer un groupe** : donnez-lui un nom et cochez
ses appareils (leur puissance du moment aide à les reconnaître). Le groupe devient un équipement, dans
**Suivis pour le dashboard**, avec sa puissance, son énergie et son coût du jour, du mois et de
l'année. Un appareil branché sur un circuit déjà coché n'est pas compté deux fois (c'est indiqué
dans la liste).

Pour modifier un groupe, ouvrez son équipement : ses appareils sont dans l'onglet **Équipement**,
à cocher ou décocher, puis **Sauvegarder**. Renommer l'équipement renomme le groupe. Supprimer
l'équipement supprime le groupe (les appareils ne sont pas touchés). Le champ **Groupes** de chaque
appareil, dans **Mes appareils**, reste utilisable.

Depuis la Répartition, **Créer l'équipement** ajoute un équipement pour une pièce, un groupe, un type
ou une catégorie, avec sa puissance actuelle et son énergie du jour, du mois et de l'année. Il
apparaît dans **Suivis pour le dashboard**. La puissance est mise à jour chaque minute, les énergies
toutes les 5 minutes.

## Panel d'analyse

![Panel](../images/electrack_panel.png)

Le panel (menu **Accueil → Electrack**) affiche, pour chaque compteur et pour un jour, une
semaine, un mois ou une année (flèches pour naviguer) :

- le graphique de la consommation, par demi-heure, par jour ou par mois, découpée entre les appareils
  les plus gourmands, les autres et le non mesuré ; la production et le coût s'y ajoutent s'il y a lieu ;
- les appareils les plus gourmands de la période ;
- les indicateurs, chacun seulement si ses données existent :
  - **comparaison** avec la période précédente et la même période l'an dernier (à date pour la
    période en cours) ;
  - **consommation de fond** : ce que la maison consomme en permanence, même la nuit ;
  - **pic de puissance**, comparé à la puissance souscrite ;
  - **projection** du coût à la fin du mois et de l'année : coût à date, plus le coût moyen par jour
    des 14 derniers jours pour le reste de la période ;
  - **appareils inhabituels** : ceux qui consomment nettement plus que d'habitude ces 7 derniers jours ;
  - **chauffage corrigé de la météo** : la consommation des appareils de type Chauffage par
    degré-jour, pour comparer deux hivers. Il faut choisir une commande de température extérieure
    dans l'onglet Équipement du compteur ; le plugin la relève chaque heure.

## Widget

![Widget](../images/electrack_dashboard.png)

Sur le dashboard, un compteur affiche sa puissance actuelle, son énergie et son coût du jour, et un
petit graphique de la consommation de la journée par demi-heure.

## Questions fréquentes

**Le « non mesuré » est négatif.**
Les appareils mesurés dépassent le compteur général : un appareil est sans doute compté deux fois.
Regardez en haut de **Mes appareils** si un réglage est signalé. Sinon, vérifiez qu'une prise
branchée sur un circuit déjà mesuré a bien **Branché sur** renseigné (options avancées), et
qu'aucun total (résumé, virtuel qui additionne d'autres appareils) n'a été ajouté comme appareil.

**Un appareil est marqué « plus de nouvelles ».**
Il n'a rien envoyé depuis 1 heure (réglable). Le problème vient de l'appareil ou de son plugin
(prise débranchée, module hors de portée, plugin arrêté), pas d'Electrack. Le temps sans mesure est
compté comme un trou, sans inventer de consommation.

**Les coûts restent à zéro.**
Il faut un contrat avec des prix (onglet **Mon contrat**). Si le résumé indique qu'aucun prix ne
s'applique aujourd'hui, la date de vos prix est dans le futur : corrigez-la. Après un changement de
prix, les coûts sont recalculés en tâche de fond, en quelques minutes.

**Le total diffère de ma facture.**
Comparez avec un appareil qui mesure toute la maison (téléinfo du Linky) : sans lui, le plugin ne
connaît que la somme de vos appareils. Vérifiez ensuite la colonne **Données** de l'onglet Suivi
(sous 95 %, des mesures manquent), le choix **TTC ou HT** et la CTA. Sur une facture réelle de
plusieurs mois, l'écart constaté est d'un centime.

**Des jours Tempo sont comptés en bleu.**
Leur couleur n'est pas connue. Choisissez d'où elle vient dans **Mon contrat** (commande Jeedom ou
internet) : avec internet, les couleurs passées sont récupérées et les coûts recalculés. Une couleur
peut aussi être corrigée à la main.

**L'import de l'historique ne démarre pas.**
Il démarre après la première mesure enregistrée, une dizaine de minutes après la création, puis
avance de 7 jours toutes les 5 minutes (onglet **Suivi**, colonne **Passé à importer**). Si la
colonne indique que Jeedom n'a gardé aucune donnée passée, il n'y a rien à importer : l'historique
de la commande n'était pas activé dans Jeedom.

**Je n'ai pas de Linky ni de pince générale.**
Le plugin fonctionne : choisissez « Aucun » dans l'assistant, et le compteur additionne vos
appareils. Il n'y aura simplement pas de « non mesuré », ni de comparaison avec la facture.

**J'ai changé de fournisseur ou de tarif.**
Si seuls vos prix changent, utilisez **Mes prix ont changé** avec la date d'effet : le passé garde
ses anciens prix. Changer de type de contrat (par exemple de Base à Tempo) remplace tous les prix
enregistrés, anciens compris, et recalcule le passé avec le nouveau contrat.

**Quelle place prend le plugin ?**
Environ 4 Mo par appareil pour 2 ans de détail par demi-heure, plus 7 jours de mesures brutes. Les
totaux par jour et par mois sont gardés sans limite et pèsent très peu. Les deux durées se règlent
dans la configuration du plugin.

**Mes données sortent-elles de ma box ?**
Non. Seule la couleur Tempo par internet, si vous l'activez, interroge le service gratuit
api-couleur-tempo.fr, qui ne reçoit aucune donnée.
