# Plugin Eco Deebot

Le plugin **Eco Deebot** permet de piloter depuis Jeedom les robots aspirateurs **Ecovacs Deebot** (OZMO 920/930/950, T8, T9, T10, N8, X1… ) via le cloud Ecovacs.

Il prend en charge la **nouvelle connexion Ecovacs** (2025) : chiffrement du mot de passe et validation de l'appareil par **code reçu par e-mail**. Le mot de passe ne sert qu'à la première connexion ; ensuite le plugin conserve une session.

## Prérequis

- Jeedom 4.4 ou plus récent ;
- Debian 11 ou 12 ;
- un compte Ecovacs (celui de l'application *Ecovacs Home*) avec au moins un robot associé ;
- accès Internet depuis Jeedom (le plugin passe par le cloud Ecovacs).

## Installation

1. Installez le plugin depuis le Market puis activez-le.
2. Lancez l'installation des **dépendances** (Node.js 20 ou plus est requis ; la librairie [ecovacs-deebot.js](https://github.com/mrbungle64/ecovacs-deebot.js) est installée dans le dossier du plugin).
3. Attendez que le statut des dépendances passe à **OK**.

## Configuration du compte

Dans *Plugins → Gestion des plugins → Eco Deebot* :

1. saisissez l'**e-mail** et le **mot de passe** de votre compte Ecovacs, ainsi que votre **pays** ;
2. cliquez sur **Connecter le compte** ;
3. si Ecovacs demande une vérification, un **code est envoyé par e-mail** : saisissez-le dans le champ *Code reçu par e-mail* puis cliquez sur **Valider le code** ;
4. une fois connecté, les robots du compte sont créés automatiquement.

Le mot de passe est stocké chiffré dans Jeedom et n'est jamais passé en ligne de commande.

Le paramètre **Rafraîchissement** définit la fréquence de lecture automatique de l'état des robots (5, 10, 15 ou 30 minutes, ou jamais). Pensez que chaque lecture réveille la connexion du robot au cloud : 15 minutes est un bon compromis.

## Équipements

Le bouton **Synchroniser les robots** de la page du plugin (re)crée un équipement par robot du compte. Le bouton **Rafraîchir les états** lit immédiatement l'état de tous les robots.

### Commandes action

| Commande | Effet |
|---|---|
| Nettoyer | lance un nettoyage automatique |
| Pause / Reprendre | met en pause ou reprend le nettoyage |
| Stop | arrête le nettoyage |
| Retour base | renvoie le robot sur sa base |
| Localiser (son) | fait émettre un son au robot |
| Vider le bac | vide le bac dans la station (modèles avec station d'auto-vidage) |
| Rafraîchir | relit l'état du robot |

### Commandes info

| Commande | Description |
|---|---|
| Etat | synthèse lisible : Nettoyage, En charge, Retour base, En pause, Vidage, Erreur, Inactif |
| Batterie | niveau de batterie en % |
| En charge | 1 si le robot est en charge |
| Erreur | dernière erreur signalée par le robot (vide si aucune) |
| Puissance aspiration / Débit eau | réglages actuels |
| Dernière surface / Dernière durée | dernier nettoyage |
| Surface totale / Nombre de nettoyages | statistiques cumulées |
| Vie restante brosse principale / brosses latérales / filtre | durée de vie restante des consommables en % (0 % = à remplacer) |
| Signal Wifi | qualité du signal en dBm |
| Joignable | 1 si le robot a répondu à la dernière lecture |

Toutes les commandes sont utilisables dans les scénarios.

## Dépannage

- **« Code reçu par e-mail » demandé à nouveau** : Ecovacs a invalidé la session (changement de mot de passe, connexion depuis un nouvel appareil…). Recommencez la connexion depuis la configuration du plugin.
- **Le robot n'apparaît pas** : vérifiez qu'il est visible dans l'application Ecovacs Home avec le même compte, puis cliquez sur *Synchroniser les robots*.
- **Pas de réponse du robot** : vérifiez qu'il est allumé et connecté au Wifi (commande *Localiser*).
- **Logs** : passez le log `ecodeebot` en niveau *Debug* dans *Analyse → Logs* pour voir les échanges.

## Confidentialité

Les identifiants et la session ne sont envoyés qu'aux serveurs Ecovacs. Ils restent sur votre Jeedom, dans la configuration chiffrée et dans le dossier `data/` du plugin (inaccessible depuis le web).
