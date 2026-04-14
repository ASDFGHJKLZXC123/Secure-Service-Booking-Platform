#!/bin/zsh

set -euo pipefail

PIDFILE="/tmp/ssbp-mysql-stage1.pid"

if [[ -f "$PIDFILE" ]] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null; then
  kill "$(cat "$PIDFILE")"
  echo "Stopped project MySQL instance."
else
  echo "Project MySQL instance is not running."
fi
