#!/bin/bash
# Startet Datenbank, PHP-Entwicklungsserver und Mail-Senke der Testumgebung, falls sie nicht laufen.
cd "$(dirname "$0")/.."
mysqladmin -uroot ping >/dev/null 2>&1 || { (mysqld_safe --user=mysql >/tmp/mysqld.log 2>&1 &); for i in $(seq 1 30); do mysqladmin -uroot ping >/dev/null 2>&1 && break; sleep 1; done; }
pgrep -f "php -S 127.0.0.1:8081" >/dev/null || (PHP_CLI_SERVER_WORKERS=6 nohup php -S 127.0.0.1:8081 -t . tests/router.php >/tmp/php-dev.log 2>&1 &)
pgrep -f "smtp_sink.py 2525" >/dev/null || (nohup python3 tests/smtp_sink.py 2525 >/tmp/sink.log 2>&1 &)
sleep 1; mysql -uvt -pvtpass vt_dev -e "delete from vt_rate_limits" 2>/dev/null; echo "Umgebung bereit"
