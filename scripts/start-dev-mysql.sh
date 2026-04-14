#!/bin/zsh

set -euo pipefail

DATADIR="/tmp/ssbp-mysql-stage1"
SOCKET="/tmp/ssbp-mysql-stage1.sock"
PIDFILE="/tmp/ssbp-mysql-stage1.pid"
LOGFILE="/tmp/ssbp-mysql-stage1.log"
PORT="3307"
DATABASE="secure_service_booking"

mkdir -p "$DATADIR"

if [[ ! -d "$DATADIR/mysql" ]]; then
  mysqld --initialize-insecure --datadir="$DATADIR"
fi

if [[ -f "$PIDFILE" ]] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null; then
  echo "MySQL is already running on port $PORT."
else
  nohup mysqld \
    --datadir="$DATADIR" \
    --port="$PORT" \
    --socket="$SOCKET" \
    --pid-file="$PIDFILE" \
    --mysqlx=0 \
    >"$LOGFILE" 2>&1 &

  for _ in {1..20}; do
    if [[ -S "$SOCKET" ]]; then
      break
    fi

    sleep 1
  done
fi

mysql -u root --socket="$SOCKET" -e "CREATE DATABASE IF NOT EXISTS $DATABASE;"

echo "MySQL ready"
echo "  port: $PORT"
echo "  socket: $SOCKET"
echo "  database: $DATABASE"
