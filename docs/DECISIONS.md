# Journal des Décisions — SafarShare

## Décisions d'architecture

- **2026-12-02 — Stack Hybride conforme EMC + IA** : Conservation de **Symfony 7.4 + PHP 8.3 + MySQL 8 + EasyAdmin 5** comme cœur applicatif (imposé par le PFE Challenge EMC) et ajout d'un microservice **Python FastAPI + Scikit-learn/XGBoost** (`ml-service`) appelé via HTTP avec repli heuristique local si le service ML est hors ligne.
- **2026-12-02 — Prévention de surréservation concurrente** : Utilisation de `EntityManagerInterface::wrapInTransaction()` combiné à `LockMode::PESSIMISTIC_WRITE` (`SELECT ... FOR UPDATE` sous MySQL 8) sur l'entité `Trip` dans `ReservationManager::createReservation()`.

---

## Réponses aux « Questions à trancher » (Sujet 3)

### 1. Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?
**Décision : Oui.**
**Justification :** C'est l'essence même du covoiturage régional multi-étapes (ex. Agadir → Essaouira → Marrakech). Une réservation occupe uniquement les tronçons `[boardingStop.stopOrder, alightingStop.stopOrder - 1]`. Dès qu'un passager descend à Essaouira, sa place redevient automatiquement disponible pour un autre passager embarquant à Essaouira vers Marrakech ou Casablanca.

### 2. Comment se calcule le prix d'une portion de trajet ?
**Décision : Par différence de tarif cumulé (`alightingStop.priceFromStart - boardingStop.priceFromStart`), initialisé proportionnellement à la distance routière OSRM.**
**Justification :** Chaque étape stocke son prix cumulé depuis le point de départ (`0 MAD` à l'étape 0). Le tarif suggéré total est calculé via la distance routière OSRM (~0,42 MAD/km) et affiné par le modèle ML `RandomForestRegressor`, puis réparti proportionnellement aux kilomètres de chaque tronçon (arrondi à 5 MAD près). Le conducteur peut ajuster ces montants avant publication.

### 3. Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ?
**Décision : Modification des étapes et horaires bloquée dès qu'il existe au moins une réservation confirmée.**
**Justification :** Modifier un horaire ou supprimer une étape invaliderait les engagements pris envers les passagers déjà débités (paiement simulé). `TripManager::assertCanModifyRouteOrSchedule()` lève `TripModificationNotAllowedException`. Le conducteur peut uniquement modifier les notes/préférences ou annuler le trajet complet (ce qui déclenche un remboursement simulé à 100% pour tous les passagers).

### 4. Un passager peut-il réserver plusieurs places en une fois ?
**Décision : Oui (de 1 à `min(8, places disponibles sur la portion)`).**
**Justification :** Un voyageur peut réserver pour lui et ses accompagnants sur une même portion. Le contrôle de disponibilité vérifie que `seatsBooked <= availableSeatsBetween(boarding, alighting)` sous verrou pessimiste.

### 5. Qui note qui, et quand ?
**Décision : Notation bidirectionnelle (Passager → Conducteur et Conducteur → Passager), uniquement après clôture effective du trajet (`Trip::STATUS_COMPLETED`) et pour une réservation non annulée (`Reservation::STATUS_COMPLETED`).**
**Justification :** Empêche les avis prématurés ou de représailles avant le voyage. Un seul avis est autorisé par couple `(réservation, auteur)` grâce à la contrainte unique en base et à `ReviewManager::submitReview()`, qui recalcule automatiquement la moyenne `averageRating` du destinataire.
