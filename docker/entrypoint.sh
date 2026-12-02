#!/usr/bin/env bash
set -e

echo "[SafarShare] Attente de MySQL 8..."
until php -r "new PDO('mysql:host=database;port=3306;dbname=safarshare', 'safarshare', 'safarshare_pass');" 2>/dev/null; do
    sleep 2
done

echo "[SafarShare] Exécution des migrations Doctrine..."
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "[SafarShare] Vérification des données de démonstration..."
CITIES_COUNT=$(php bin/console dbal:run-sql "SELECT COUNT(*) FROM cities" --quiet 2>/dev/null | grep -o '[0-9]\+' | head -n1 || echo "0")
if [ "${CITIES_COUNT:-0}" = "0" ]; then
    echo "[SafarShare] Insertion des fixtures de démonstration..."
    php bin/console doctrine:fixtures:load --no-interaction
fi

php bin/console cache:clear --no-warmup
chown -R www-data:www-data var

exec "$@"
