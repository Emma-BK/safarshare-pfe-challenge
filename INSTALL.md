# Guide d'Installation et d'Exécution (`INSTALL.md`)

## 1. Prérequis

- **Docker Desktop** (avec Docker Compose v2)
- **Git**

*(Aucune installation locale de PHP, Composer, MySQL ou Python n'est requise grâce à Docker.)*

---

## 2. Installation et lancement en une commande

1. **Cloner le dépôt** :
   ```bash
   git clone <url-du-depot>
   cd PFE_Challenge_PRJ
   ```

2. **Préparer les variables d'environnement** :
   ```bash
   cp .env.example .env
   ```

3. **Construire et démarrer toute la stack** :
   ```bash
   docker compose up --build
   ```
   Au premier démarrage :
   - **MySQL 8** démarre et crée la base `safarshare`.
   - **ml-service** entraîne les modèles XGBoost & RandomForest et démarre FastAPI sur le port `8001`.
   - **app** exécute automatiquement les migrations Doctrine (`doctrine:migrations:migrate`) et charge les données de démonstration (`doctrine:fixtures:load`).
   - **web** (Nginx) expose l'application sur http://localhost:8080.

---

## 3. Comptes de démonstration

Mot de passe unique pour tous les comptes de démo : **`password123`**

| Rôle | Email | Description |
| --- | --- | --- |
| **Administrateur** | `admin@safarshare.ma` | Accès complet au Back-Office `/admin` |
| **Conducteur vérifié** | `karim@safarshare.ma` | Trajets Agadir → Essaouira → Marrakech → Casablanca |
| **Conductrice vérifiée** | `salma@safarshare.ma` | Trajets Marrakech → Casablanca, Fès → Casablanca |
| **Passagère** | `nadia@safarshare.ma` | Réservations actives et historique d'avis |

---

## 4. Lancer les tests automatisés

### Tests Symfony (Règles métier & Application Web)
```bash
docker compose exec app php bin/phpunit
```
*(Ou sans démarrer la stack complète, via `composer:2` :)*
```bash
docker run --rm -v "${PWD}:/app" -w /app composer:2 php bin/phpunit
```

### Tests Python ML (FastAPI & Scikit-learn/XGBoost)
```bash
docker compose exec ml-service pytest
```

---

## 5. Dépannage courant

- **Le port 8080 ou 3306 est déjà utilisé** : modifiez le port dans `compose.yaml` (ex. `"8081:80"` ou `"3307:3306"`).
- **Réinitialiser la base de données et les fixtures** :
  ```bash
  docker compose exec app php bin/console doctrine:schema:drop --force
  docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
  docker compose exec app php bin/console doctrine:fixtures:load --no-interaction
  ```
- **Vérifier que le microservice IA répond** : ouvrez http://localhost:8001/health (`{"status":"ok"}`).
