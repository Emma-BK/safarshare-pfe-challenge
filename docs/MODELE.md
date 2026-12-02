# Modèle de Données (MCD / MLD) — SafarShare

## Diagramme Entité-Relation (Mermaid)

```mermaid
erDiagram
    USERS ||--o{ VEHICLES : "possède"
    USERS ||--o{ TRIPS : "conduit"
    USERS ||--o{ RESERVATIONS : "réserve"
    USERS ||--o{ REVIEWS : "écrit / reçoit"
    VEHICLES ||--o{ TRIPS : "utilisé sur"
    TRIPS ||--|{ TRIP_STOPS : "comporte"
    CITIES ||--o{ TRIP_STOPS : "située à"
    TRIPS ||--o{ RESERVATIONS : "concerne"
    TRIP_STOPS ||--o{ RESERVATIONS : "montée / descente"
    RESERVATIONS ||--o{ REVIEWS : "donne lieu à"

    USERS {
        int id PK
        string email UK
        json roles
        string password
        string full_name
        string phone
        string city
        text bio
        bool driver_verified
        int late_cancellations_count
        float average_rating
        int reviews_count
        datetime created_at
    }

    VEHICLES {
        int id PK
        int owner_id FK
        string brand
        string model
        int year
        string color
        string plate_number UK
        int seats_capacity
        string fuel_type
        string comfort_level
    }

    CITIES {
        int id PK
        string name UK
        string region
        float latitude
        float longitude
        string nominatim_display_name
    }

    TRIPS {
        int id PK
        int driver_id FK
        int vehicle_id FK
        string title
        datetime departure_time
        int total_seats
        float suggested_price_total
        float total_distance_km
        int estimated_duration_minutes
        text route_geometry_json
        string status
    }

    TRIP_STOPS {
        int id PK
        int trip_id FK
        int city_id FK
        int stop_order
        datetime departure_at
        float distance_from_start_km
        float price_from_start
    }

    RESERVATIONS {
        int id PK
        int trip_id FK
        int passenger_id FK
        int boarding_stop_id FK
        int alighting_stop_id FK
        int seats_booked
        float unit_price
        float total_price
        string status
        string payment_status
        string payment_reference
        float refund_amount
    }

    REVIEWS {
        int id PK
        int trip_id FK
        int reservation_id FK
        int author_id FK
        int target_id FK
        int rating
        text comment
        string role_context
    }
```

## Justification des choix de modélisation

1. **Un compte unique `User` polyvalent** : plutôt que de séparer `Drivers` et `Passengers`, un utilisateur possède `ROLE_USER` et peut à la fois publier des trajets (s'il enregistre un véhicule) et réserver des places.
2. **Modélisation par étapes (`trip_stops`) avec cumul depuis le départ** :
   - Chaque étape stocke `stop_order` (`0, 1, 2...`), `distance_from_start_km` et `price_from_start`.
   - Le prix d'une portion `[i → j]` est calculé par simple soustraction : `price_from_start(j) - price_from_start(i)`.
   - Les places disponibles sur `[i → j]` sont calculées comme le minimum des places restantes sur chaque tronçon élémentaire `[k → k+1]` pour `i <= k < j`.
3. **Unicité des avis (`UNIQ_REVIEW_RESERVATION_AUTHOR`)** : une contrainte unique en base garantit qu'un participant ne peut déposer qu'un seul avis par réservation.
