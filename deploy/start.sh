#!/bin/sh
# Starts SRIPS inside the Linux container: the AI service on 127.0.0.1:8765 and the site on 0.0.0.0:${PORT}.
set -e
cd "$(dirname "$0")/.."

PORT="${PORT:-7860}"

# Same PHP settings as on Windows; the extensions are already loaded by the system PHP.
grep -v '^extension' web/php.ini > /tmp/srips-php.ini
echo 'session.save_path = /tmp' >> /tmp/srips-php.ini

python ai_service/app.py &

# Several workers, so pages keep answering while an image is being analysed.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php -c /tmp/srips-php.ini -S "0.0.0.0:${PORT}" -t web/public web/router.php
