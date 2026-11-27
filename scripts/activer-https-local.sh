#!/usr/bin/env bash
# Active https://192.168.0.132 (et https://gestion.omit.local) dans XAMPP, pour la caméra des téléphones.
# Crée une autorité de certification locale « OMIT local », puis un certificat pour le serveur.
# Le certificat de l'autorité (public) est mis à disposition sur http://192.168.0.132/omit-ca.crt
# pour être installé sur les téléphones et tablettes.
# Usage : sudo bash scripts/activer-https-local.sh
# Peut être relancé sans risque : l'autorité existante est conservée.
set -euo pipefail

PROJECT="$(cd "$(dirname "$0")/.." && pwd)"
XAMPP=/opt/lampp
SSL_DIR="$XAMPP/etc/omit-ssl"
VHOST="$XAMPP/etc/extra/omit-local-ssl-vhost.conf"
INCLUDE='Include etc/extra/omit-local-ssl-vhost.conf'
IP=192.168.0.132
NAME=gestion.omit.local

if [[ $EUID -ne 0 ]]; then
    echo "À lancer avec sudo : sudo bash scripts/activer-https-local.sh" >&2
    exit 1
fi

mkdir -p "$SSL_DIR"
chmod 700 "$SSL_DIR"

echo "1/4 Autorité de certification locale"
if [[ ! -f "$SSL_DIR/ca.key" ]]; then
    openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 3650 \
        -keyout "$SSL_DIR/ca.key" -out "$SSL_DIR/ca.crt" \
        -subj "/O=OMIT/CN=OMIT local" \
        -addext "basicConstraints=critical,CA:TRUE" \
        -addext "keyUsage=critical,keyCertSign,cRLSign"
fi

echo "2/4 Certificat du serveur ($IP, $NAME)"
cat > "$SSL_DIR/server.ext" <<EOF
basicConstraints=CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=IP:$IP,DNS:$NAME,DNS:localhost
EOF
openssl req -newkey rsa:2048 -nodes -sha256 \
    -keyout "$SSL_DIR/server.key" -out "$SSL_DIR/server.csr" -subj "/O=OMIT/CN=$NAME"
openssl x509 -req -sha256 -days 397 -in "$SSL_DIR/server.csr" \
    -CA "$SSL_DIR/ca.crt" -CAkey "$SSL_DIR/ca.key" -CAcreateserial \
    -extfile "$SSL_DIR/server.ext" -out "$SSL_DIR/server.crt"
chmod 600 "$SSL_DIR"/*.key

# Certificat public de l'autorité, à télécharger depuis le téléphone.
cp "$SSL_DIR/ca.crt" "$PROJECT/public/omit-ca.crt"
chmod 644 "$PROJECT/public/omit-ca.crt"

echo "3/4 Site HTTPS dans XAMPP"
cp "$PROJECT/deploy/xampp-omit-local-ssl.conf" "$VHOST"
cp "$PROJECT/deploy/xampp-omit-local.conf" "$XAMPP/etc/extra/omit-local-vhost.conf"
grep -qxF "$INCLUDE" "$XAMPP/etc/httpd.conf" || echo "$INCLUDE" >> "$XAMPP/etc/httpd.conf"
"$XAMPP/bin/apachectl" -t
"$XAMPP/lampp" restartapache

echo "4/4 Pare-feu"
if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
    ufw allow 443/tcp
fi

sleep 2
echo
curl -s -o /dev/null -w "Réponse de https://$IP : %{http_code}\n" --max-time 10 --cacert "$SSL_DIR/ca.crt" "https://$IP/" || true
echo "Sur le téléphone : ouvrir http://$IP/omit-ca.crt, installer le certificat, puis utiliser https://$IP"
