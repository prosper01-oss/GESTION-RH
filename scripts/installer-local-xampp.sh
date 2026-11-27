#!/usr/bin/env bash
# Déploiement local simple sur http://gestion.omit.local, servi par XAMPP avec PHP 8.4-FPM.
# Usage : sudo bash scripts/installer-local-xampp.sh
# Peut être relancé sans risque.
set -euo pipefail

PROJECT="$(cd "$(dirname "$0")/.." && pwd)"
XAMPP=/opt/lampp
VHOST="$XAMPP/etc/extra/omit-local-vhost.conf"
INCLUDE='Include etc/extra/omit-local-vhost.conf'

if [[ $EUID -ne 0 ]]; then
    echo "À lancer avec sudo : sudo bash scripts/installer-local-xampp.sh" >&2
    exit 1
fi

echo "1/5 Droits d'accès au projet (XAMPP : daemon, PHP-FPM : www-data)"
setfacl -m u:daemon:x -m u:www-data:x "$(getent passwd "${SUDO_USER:-prosper}" | cut -d: -f6)"
setfacl -R -m u:www-data:rwX -m d:u:www-data:rwX "$PROJECT/storage" "$PROJECT/bootstrap/cache"

echo "2/5 Accès de XAMPP au socket de PHP 8.4-FPM"
usermod -aG www-data daemon

echo "3/5 Site gestion.omit.local dans XAMPP"
cp "$PROJECT/deploy/xampp-omit-local.conf" "$VHOST"
grep -qxF "$INCLUDE" "$XAMPP/etc/httpd.conf" || echo "$INCLUDE" >> "$XAMPP/etc/httpd.conf"
"$XAMPP/bin/apachectl" -t

echo "4/5 Redémarrage d'Apache (XAMPP)"
"$XAMPP/lampp" restartapache

echo "5/5 Annonce de gestion.omit.local sur le réseau (mDNS)"
cp "$PROJECT/deploy/omit-mdns.service" /etc/systemd/system/omit-mdns.service
systemctl daemon-reload
systemctl enable --now omit-mdns
systemctl restart omit-mdns

# nss-mdns ne résout par défaut que les noms à deux éléments (machine.local) :
# gestion.omit.local (trois éléments) doit être autorisé explicitement.
if [[ ! -f /etc/mdns.allow ]]; then
    printf '.local.\n.local\n' > /etc/mdns.allow
fi

sleep 2
echo
getent hosts gestion.omit.local || echo "ATTENTION : gestion.omit.local n'est pas encore résolu."
curl -s -o /dev/null -w "Réponse de http://gestion.omit.local : %{http_code}\n" --max-time 10 http://gestion.omit.local/ || true
