# Guide d'intégration Power BI — SafarShare

Vous pouvez connecter **Power BI Desktop** directement aux données SafarShare de deux manières :

## Option 1 : Import CSV en 1 clic (le plus simple)
1. Ouvrez SafarShare → onglet **Analytics & IA** (`http://localhost:8080/analytics`).
2. Téléchargez :
   - **Export CSV Trajets** (`/analytics/export/trips.csv`)
   - **Export CSV Réservations** (`/analytics/export/reservations.csv`)
3. Dans Power BI Desktop : **Obtenir des données → Texte/CSV** → sélectionnez les deux fichiers (délimiteur `;`, encodage UTF-8).
4. Créez une relation `trips[trip_id] 1:* reservations[trip_id]`.

## Option 2 : Connexion directe MySQL 8
1. Dans Power BI Desktop : **Obtenir des données → Base de données MySQL**.
2. Serveur : `localhost:3306` · Base de données : `safarshare`.
3. Identifiants : `safarshare` / `safarshare_pass`.
4. Sélectionnez les tables `trips`, `trip_stops`, `reservations`, `cities`, `reviews`, `users`.
