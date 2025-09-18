#!/usr/bin/env bash
set -euo pipefail

# Toggle Xdebug by env var
CONF_DIR="/usr/local/etc/php/conf.d"
ENABLED_CONF="$CONF_DIR/xdebug.ini"
DISABLED_CONF="$CONF_DIR/xdebug.ini.disabled"

if [[ "${PHP_ENABLE_XDEBUG:-0}" =~ ^(1|true|TRUE|on|ON)$ ]]; then
  if [[ -f "$DISABLED_CONF" ]]; then
    cp -f "$DISABLED_CONF" "$ENABLED_CONF"
    echo "[entrypoint] Xdebug enabled"
  fi
else
  if [[ -f "$ENABLED_CONF" ]]; then
    rm -f "$ENABLED_CONF"
    echo "[entrypoint] Xdebug disabled"
  fi
fi

exec "$@"

