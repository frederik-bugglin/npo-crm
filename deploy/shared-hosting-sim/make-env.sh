#!/bin/sh
# Creates .env with random passwords. Usage: sh make-env.sh <BIND_IP>
# Does nothing if .env already exists.
set -e
cd "$(dirname "$0")"

if [ -e .env ]; then
  echo ".env exists, left unchanged"
  exit 0
fi

if [ -z "$1" ]; then
  echo "Usage: sh make-env.sh <BIND_IP>" >&2
  exit 1
fi

rand() { tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 24; }

sed -e "s/^BIND_IP=.*/BIND_IP=$1/" \
    -e "s/^DB_PASSWORD=.*/DB_PASSWORD=$(rand)/" \
    -e "s/^SFTP_PASSWORD=.*/SFTP_PASSWORD=$(rand)/" \
    -e "s/^MAIL_UI_PASSWORD=.*/MAIL_UI_PASSWORD=$(rand)/" \
    env.example > .env
chmod 600 .env
echo ".env created for $1"
