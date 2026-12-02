from fastapi.testclient import TestClient

from app import app, load_or_train_models


def test_ml_endpoints():
    load_or_train_models()
    client = TestClient(app)

    res_health = client.get("/health")
    assert res_health.status_code == 200
    assert res_health.json()["status"] == "ok"

    res_info = client.get("/api/ml/model-info")
    assert res_info.status_code == 200
    info = res_info.json()
    assert info["dataset_nature"] == "synthetic_cold_start"
    assert info["demand_model"]["r2"] > 0.5
    assert info["price_model"]["r2"] > 0.7

    res_demand = client.post(
        "/api/ml/predict-demand",
        json={
            "origin_city": "Agadir",
            "destination_city": "Marrakech",
            "day_of_week": 5,
            "hour_of_day": 8,
            "month": 7,
            "distance_km": 256.0,
        },
    )
    assert res_demand.status_code == 200
    assert res_demand.json()["predicted_bookings"] >= 1.0

    res_price = client.post(
        "/api/ml/suggest-price",
        json={
            "origin_city": "Agadir",
            "destination_city": "Marrakech",
            "distance_km": 256.0,
            "duration_minutes": 195,
            "seats_offered": 3,
            "fuel_type": "diesel",
            "comfort_level": "confort",
            "day_of_week": 5,
            "hour_of_day": 8,
        },
    )
    assert res_price.status_code == 200
    assert 60.0 <= res_price.json()["suggested_price_mad"] <= 180.0

    res_rec = client.post(
        "/api/ml/recommend-trips",
        json={
            "candidates": [
                {
                    "index": 0,
                    "trip_id": 1,
                    "segment_price": 150.0,
                    "distance_km": 256.0,
                    "price_per_km": 0.58,
                    "available_seats": 1,
                    "seats_needed": 1,
                    "driver_rating": 3.5,
                    "driver_reviews_count": 1,
                    "driver_verified": False,
                    "comfort_level": "standard",
                    "is_direct": False,
                    "intermediate_stops_count": 2,
                },
                {
                    "index": 1,
                    "trip_id": 2,
                    "segment_price": 100.0,
                    "distance_km": 256.0,
                    "price_per_km": 0.39,
                    "available_seats": 3,
                    "seats_needed": 1,
                    "driver_rating": 4.9,
                    "driver_reviews_count": 12,
                    "driver_verified": True,
                    "comfort_level": "premium",
                    "is_direct": True,
                    "intermediate_stops_count": 0,
                },
            ]
        },
    )
    assert res_rec.status_code == 200
    ranked = res_rec.json()["ranked"]
    assert ranked[0]["index"] == 1
    assert ranked[0]["score"] > ranked[1]["score"]
