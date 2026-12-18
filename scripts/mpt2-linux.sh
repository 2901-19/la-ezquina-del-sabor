#!/usr/bin/env bash
# Prepara el enlace Bluetooth de la HPRT MPT-II en Linux (equipo de desarrollo).
#
#   sudo ./scripts/mpt2-linux.sh
#
# Hace cuatro cosas, todas idempotentes:
#   1. mete al usuario de PHP en el grupo del puerto serie Bluetooth
#   2. enlaza /dev/rfcomm0 con la impresora (canal SPP 1)
#   3. instala un servicio que rehace el enlace después de cada reinicio
#   4. manda una línea de prueba al papel
#
# Después hay que CERRAR LA SESIÓN y volver a entrar: los grupos se heredan al
# iniciar sesión, no al reiniciar `php artisan serve`.
set -euo pipefail

USUARIO="${SUDO_USER:-danielzzz}"
MAC="DC:0D:51:80:ED:B1"
CANAL=1
DISPOSITIVO="/dev/rfcomm0"

if [[ $EUID -ne 0 ]]; then
    echo "Hay que ejecutarlo con sudo: sudo $0" >&2
    exit 1
fi

# Arch/Manjaro usan el grupo uucp para /dev/rfcomm*; Debian y Ubuntu usan dialout.
GRUPO=""
for candidato in uucp dialout; do
    if getent group "$candidato" > /dev/null; then
        GRUPO="$candidato"
        break
    fi
done

if [[ -z "$GRUPO" ]]; then
    echo "No encuentro el grupo del puerto serie (uucp ni dialout)." >&2
    exit 1
fi

echo "== 1. permiso sobre el puerto (grupo $GRUPO)"
if id -nG "$USUARIO" | grep -qw "$GRUPO"; then
    echo "   $USUARIO ya está en $GRUPO"
else
    usermod -aG "$GRUPO" "$USUARIO"
    echo "   $USUARIO agregado a $GRUPO"
fi

echo "== 2. enlace rfcomm0 -> $MAC canal $CANAL"
if ! command -v rfcomm > /dev/null; then
    echo "   Falta bluez: el canal serie no está disponible." >&2
    exit 1
fi

if ! bluetoothctl info "$MAC" > /dev/null 2>&1; then
    echo "   La impresora $MAC no está emparejada."
    echo "   Empareja primero (PIN 0000): bluetoothctl -> power on, scan on, pair $MAC, trust $MAC" >&2
    exit 1
fi

rfcomm release 0 > /dev/null 2>&1 || true
rfcomm bind 0 "$MAC" "$CANAL"
echo "   $(rfcomm | head -1)"

chmod "660" "$DISPOSITIVO" 2>/dev/null || true
chown "root:$GRUPO" "$DISPOSITIVO" 2>/dev/null || true
echo "   $(ls -l "$DISPOSITIVO")"

echo "== 3. servicio que rehace el enlace al arrancar"
UNIDAD=/etc/systemd/system/mpt2-rfcomm.service
cat > "$UNIDAD" <<EOF
[Unit]
Description=Puerto serie Bluetooth para la MPT-II
After=bluetooth.target

[Service]
Type=oneshot
RemainAfterExit=yes
ExecStart=/usr/bin/rfcomm bind 0 $MAC $CANAL
ExecStop=/usr/bin/rfcomm release 0

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable mpt2-rfcomm.service > /dev/null
systemctl start mpt2-rfcomm.service 2>/dev/null || true
echo "   $(systemctl is-enabled mpt2-rfcomm.service)"

echo "== 4. prueba en el papel (con la impresora encendida)"
if printf '\x1b@PRUEBA DESDE LA SHELL\r\n\r\n\r\n' > "$DISPOSITIVO" 2>/dev/null; then
    echo "   enviado: si no salió papel, la impresora está apagada o sin papel"
else
    echo "   no se pudo escribir: enciende la impresora y repite el paso 2" >&2
fi

echo
echo "Pasos que faltan (los hace el usuario, no root):"
echo "  1. Cerrar la sesión y volver a entrar (o reiniciar)."
echo "  2. id | grep -q $GRUPO && echo 'grupo aplicado'"
echo "  3. Reiniciar php artisan serve desde la sesión nueva."
echo "  4. Sistema -> Impresora -> Ticket de prueba."
