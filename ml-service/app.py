from __future__ import annotations

import json
from contextlib import asynccontextmanager
from pathlib import Path
from typing import Any

import joblib
import pandas as pd
from fastapi import FastAPI
from pydantic import BaseModel, Field

from train_models import ARTIFACTS_DIR, train_and_save

models_store: dict[str, Any] = {}


def load_or_train_models() -> None:
    demand_path = ARTIFACTS_DIR / "demand_model.joblib"
    price_path = ARTIFACTS_DIR / "price_model.joblib"
    metrics_path = ARTIFACTS_DIR / "model_metrics.json"

    if not demand_path.exists() or not price_path.exists() or not metrics_path.exists():
        metrics = train_and_save()
    else:
        metrics = json.loads(metrics_path.read_text(encoding="utf-8"))

    models_store["demand"] = joblib.load(demand_path)
    models_store["price"] = joblib.load(price_path)
    models_store["metrics"] = metrics


@asynccontextmanager
async def lifespan(_: FastAPI):
    load_or_train_models()
    yield


app = FastAPI(
    title="SafarShare ML & Optimization Service",
    version="1.0.0",
    lifespan=lifespan,
)


class DemandRequest(BaseModel):
    origin_city: str
    destination_city: str
    day_of_week: int = Field(ge=1, le=7)
    hour_of_day: int = Field(ge=0, le=23)
    month: int = Field(ge=1, le=12)
    distance_km: float = Field(gt=0)


class PriceRequest(BaseModel):
    origin_city: str
    destination_city: str
    distance_km: float = Field(gt=0)
    duration_minutes: int = Field(ge=1)
    seats_offered: int = Field(ge=1, le=8)
    fuel_type: str = "diesel"
    comfort_level: str = "confort"
    day_of_week: int = Field(ge=1, le=7)
    hour_of_day: int = Field(ge=0, le=23)


class CandidateTrip(BaseModel):
    index: int
    trip_id: int | None = None
    segment_price: float
    distance_km: float
    price_per_km: float
    available_seats: int
    seats_needed: int = 1
    driver_rating: float = 4.0
    driver_reviews_count: int = 0
    driver_verified: bool = False
    comfort_level: str = "standard"
    is_direct: bool = True
    intermediate_stops_count: int = 0


class RecommendRequest(BaseModel):
    candidates: list[CandidateTrip]


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.get("/api/ml/model-info")
def model_info() -> dict[str, Any]:
    if "metrics" not in models_store:
        load_or_train_models()
    return models_store["metrics"]


@app.post("/api/ml/predict-demand")
def predict_demand(req: DemandRequest) -> dict[str, Any]:
    if "demand" not in models_store:
        load_or_train_models()

    df = pd.DataFrame(
        [
            {
                "origin_city": req.origin_city,
                "destination_city": req.destination_city,
                "day_of_week": req.day_of_week,
                "hour_of_day": req.hour_of_day,
                "month": req.month,
                "distance_km": req.distance_km,
            }
        ]
    )
    pred = float(models_store["demand"].predict(df)[0])
    pred = round(max(0.5, pred), 1)

    if pred >= 3.8:
        level = "Très forte"
    elif pred >= 2.8:
        level = "Forte"
    elif pred >= 1.8:
        level = "Modérée"
    else:
        level = "Calme"

    return {
        "predicted_bookings": pred,
        "demand_level": level,
        "confidence_note": "Modèle XGBRegressor entraîné sur données synthétiques d'amorçage",
    }


@app.post("/api/ml/suggest-price")
def suggest_price(req: PriceRequest) -> dict[str, Any]:
    if "price" not in models_store:
        load_or_train_models()

    df = pd.DataFrame(
        [
            {
                "origin_city": req.origin_city,
                "destination_city": req.destination_city,
                "fuel_type": req.fuel_type,
                "comfort_level": req.comfort_level,
                "distance_km": req.distance_km,
                "duration_minutes": req.duration_minutes,
                "seats_offered": req.seats_offered,
                "day_of_week": req.day_of_week,
                "hour_of_day": req.hour_of_day,
            }
        ]
    )
    pred = float(models_store["price"].predict(df)[0])
    rounded = max(15.0, round(pred / 5.0) * 5.0)
    per_km = round(rounded / max(1.0, req.distance_km), 2)

    return {
        "suggested_price_mad": rounded,
        "price_per_km": per_km,
        "range_min": max(10.0, round((rounded * 0.85) / 5.0) * 5.0),
        "range_max": round((rounded * 1.20) / 5.0) * 5.0,
        "factors": [
            f"Distance routière ({req.distance_km} km)",
            f"Confort {req.comfort_level} · {req.fuel_type}",
            f"Jour #{req.day_of_week} à {req.hour_of_day}h",
        ],
    }


@app.post("/api/ml/recommend-trips")
def recommend_trips(req: RecommendRequest) -> dict[str, Any]:
    if not req.candidates:
        return {"ranked": []}

    avg_ppk = sum(c.price_per_km for c in req.candidates) / len(req.candidates)
    ranked = []

    for c in req.candidates:
        score = 45.0
        reasons: list[str] = []

        # 1. Qualité & confiance conducteur (max +25 pts)
        rating_pts = min(20.0, (c.driver_rating / 5.0) * 20.0)
        score += rating_pts
        if c.driver_verified:
            score += 5.0
            reasons.append("Conducteur vérifié")
        if c.driver_rating >= 4.5 and c.driver_reviews_count > 0:
            reasons.append(f"Très bien noté ({c.driver_rating}/5)")

        # 2. Compétitivité tarifaire vs moyenne du corridor (max +15 pts)
        if c.price_per_km <= avg_ppk:
            score += 15.0
            reasons.append("Tarif compétitif")
        elif c.price_per_km <= avg_ppk * 1.15:
            score += 9.0
        else:
            score += 3.0

        # 3. Direct / peu de détours (max +10 pts)
        if c.is_direct or c.intermediate_stops_count == 0:
            score += 10.0
            reasons.append("Trajet direct")
        else:
            score += max(2.0, 8.0 - c.intermediate_stops_count * 2.0)

        # 4. Confort & marge de places (+5 pts)
        comfort_bonus = {"premium": 5.0, "confort": 3.5, "standard": 1.5}.get(c.comfort_level, 1.5)
        score += comfort_bonus
        if c.available_seats >= c.seats_needed + 1:
            score += 2.0

        ranked.append(
            {
                "index": c.index,
                "score": round(min(99.5, max(10.0, score)), 1),
                "reasons": reasons[:3],
            }
        )

    ranked.sort(key=lambda r: r["score"], reverse=True)
    return {"ranked": ranked}
