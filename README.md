# SafarShare — Plateforme de Covoiturage Régional Intelligent (Maroc)

Projet réalisé dans le cadre du **PFE Challenge EMC — Sujet 3 : Plateforme de covoiturage régional**, combinant la stack imposée (**Symfony 7.4 + PHP 8.3 + MySQL 8 + EasyAdmin 5**) avec un **microservice Data Science / IA (Python FastAPI + Scikit-learn + XGBoost)** et un **Dashboard Analytics & Power BI**.

---

## Niveaux atteints

| Niveau | Thème | Statut | Détails |
| --- | --- | --- | --- |
| **Niveau 1** | Modéliser | ✅ Complet | 7 entités Doctrine (`User`, `Vehicle`, `City`, `Trip`, `TripStop`, `Reservation`, `Review`), schéma MySQL 8, migrations, fixtures Maroc réalistes, back-office **EasyAdmin 5** (`/admin`). |
| **Niveau 2** | Règles métier | ✅ Complet | Gestion des places par tronçon, verrouillage pessimiste (`PESSIMISTIC_WRITE`) contre la surréservation concurrente, règles d'annulation distinctes conducteur/passager, avis post-trajet uniquement, tests automatisés PHPUnit. |
| **Niveau 3** | Produit | ✅ Complet | Inscription/connexion, profils polyvalents, gestion de véhicules, publication multi-étapes, recherche par ville/date/places, paiement simulé, historique et notes. |
| **Niveau 4** | Géolocalisation & API | ✅ Complet | **Nominatim** (géocodage OpenStreetMap), **OSRM** (distance routière réelle et géométrie), carte interactive **Leaflet**, prix suggéré. |
| **Niveau 5** | Livrer | ✅ Complet | Stack Docker complète (`compose.yaml` : MySQL 8, PHP 8.3-FPM, Nginx, FastAPI ML), migrations + fixtures automatiques, `INSTALL.md`. |
| **Bonus IA & Data** | Data Science & Analytics | ✅ Complet | Prédiction de la demande (`XGBRegressor`), prix dynamique (`RandomForestRegressor`), recommandation multi-critères, Dashboard `/analytics` (Chart.js) + exports CSV Power BI. |

---

## Démarrage rapide (Docker)

```bash
cp .env.example .env
docker compose up --build
```

Accédez ensuite à :
- **Application Web** : http://localhost:8080
- **Back-Office EasyAdmin** : http://localhost:8080/admin
- **Dashboard Analytics & IA** : http://localhost:8080/analytics
- **API ML FastAPI (Swagger)** : http://localhost:8001/docs

Comptes de démonstration (mot de passe : `password123`) :
- **Admin** : `admin@safarshare.ma`
- **Conducteur** : `karim@safarshare.ma`
- **Passager** : `nadia@safarshare.ma`

---

## Documentation

- [Guide d'installation complet (`INSTALL.md`)](INSTALL.md)
- [Explication détaillée du projet (`EXPLICATION_PROJET.md`)](EXPLICATION_PROJET.md)
- [Modèle de données MCD/MLD (`docs/MODELE.md`)](docs/MODELE.md)
- [Journal des décisions & questions à trancher (`docs/DECISIONS.md`)](docs/DECISIONS.md)
- [Guide Power BI (`docs/POWERBI_GUIDE.md`)](docs/POWERBI_GUIDE.md)
