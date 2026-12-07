#!/bin/sh
set -e

# Upload area as on a shared host: /home/site/www (web), /home/site/logs.
mkdir -p "$APACHE_DOCUMENT_ROOT" /home/site/logs
chown 33:33 /home/site/www /home/site/logs

# Placeholder page until the first upload.
if [ ! -e "$APACHE_DOCUMENT_ROOT/index.php" ] && [ ! -e "$APACHE_DOCUMENT_ROOT/index.html" ]; then
  cat > "$APACHE_DOCUMENT_ROOT/index.php" <<'PHP'
<?php
echo '<h1>Shared-Hosting-Simulation läuft</h1>';
echo '<p>PHP ' . PHP_VERSION . ', memory_limit ' . ini_get('memory_limit')
   . ', max_execution_time ' . ini_get('max_execution_time') . 's</p>';
echo '<p>Dateien per SFTP nach /www hochladen.</p>';
PHP
  chown 33:33 "$APACHE_DOCUMENT_ROOT/index.php"
fi

# Cron entries come from config/crontab, like the cron panel of a hoster.
cp /config/crontab /etc/cron.d/site
chmod 0644 /etc/cron.d/site
cron

exec apache2-foreground
