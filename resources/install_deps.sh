#!/bin/bash
# Installs the Node dependencies of the plugin. Called by Jeedom (dependancy_install).
PROGRESS_FILE=/tmp/jeedom/ecodeebot/dependance
DIR="$(cd "$(dirname "$0")" && pwd)"
mkdir -p "$(dirname "$PROGRESS_FILE")"
echo 0 > "$PROGRESS_FILE"
echo "*** Eco Deebot : installation des dépendances ($(date)) ***"

NODE_MAJOR=$(node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/')
if [ -z "$NODE_MAJOR" ] || [ "$NODE_MAJOR" -lt 20 ]; then
  echo "Node.js >= 20 introuvable (version actuelle : $(node -v 2>/dev/null || echo aucune))."
  echo "Installez Node.js 20 ou plus récent (Jeedom 4.4+ le fournit), puis relancez les dépendances."
  echo 100 > "$PROGRESS_FILE"
  rm -f "$PROGRESS_FILE"
  exit 1
fi
echo "Node.js $(node -v), npm $(npm -v)"
echo 20 > "$PROGRESS_FILE"

cd "$DIR" || exit 1
rm -rf node_modules
echo 40 > "$PROGRESS_FILE"
npm install --omit=dev --no-audit --no-fund 2>&1
RES=$?
echo 90 > "$PROGRESS_FILE"
chown -R www-data:www-data "$DIR"
node -e "console.log('ecovacs-deebot', require('ecovacs-deebot').EcoVacsAPI.version())" 2>&1
echo 100 > "$PROGRESS_FILE"
rm -f "$PROGRESS_FILE"
echo "*** Fin de l'installation (code $RES) ***"
exit $RES
