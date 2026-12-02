"""
Pipeline d'entraînement des modèles ML pour SafarShare :
1. Prédiction de la demande (XGBRegressor)
2. Optimisation / suggestion de prix (RandomForestRegressor)

Note méthodologique importante :
Ce script génère un jeu de données synthétique réaliste sur les corridors marocains
pour amorcer les modèles (« cold start »). Les métriques obtenues (R², MAE) reflètent
ce dataset synthétique et doivent être réévaluées dès que des données réelles de
production sont exportées depuis MySQL via /analytics/export/reservations.csv.
"""

from __future__ import annotations

import json
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestRegressor
from sklearn.metrics import mean_absolute_error, r2_score
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder
from xgboost import XGBRegressor

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
ARTIFACTS_DIR = BASE_DIR / "artifacts"

CORRIDORS = [
    ("Agadir", "Essaouira", 173.0, 165, 1.15),
    ("Essaouira", "Marrakech", 176.0, 165, 1.25),
    ("Agadir", "Marrakech", 256.0, 195, 1.45),
    ("Marrakech", "Casablanca", 242.0, 165, 1.65),
    ("Agadir", "Casablanca", 462.0, 310, 1.35),
    ("Casablanca", "Rabat", 87.0, 65, 1.75),
    ("Rabat", "Tanger", 251.0, 160, 1.40),
    ("Casablanca", "Tanger", 338.0, 225, 1.50),
    ("Fès", "Meknès", 65.0, 55, 1.55),
    ("Fès", "Rabat", 204.0, 155, 1.30),
    ("Agadir", "Taroudant", 83.0, 75, 1.20),
    ("Agadir", "Tiznit", 96.0, 85, 1.15),
]

FUEL_TYPES = ["diesel", "essence", "hybride", "electrique"]
COMFORT_LEVELS = ["standard", "confort", "premium"]


def generate_synthetic_dataset(n_rows: int = 2400, seed: int = 42) -> pd.DataFrame:
    rng = np.random.default_rng(seed)
    rows = []

    for _ in range(n_rows):
        origin, dest, dist, dur, corridor_pop = CORRIDORS[rng.integers(0, len(CORRIDORS))]
        if rng.random() < 0.45:
            origin, dest = dest, origin

        day_of_week = int(rng.integers(1, 8))  # 1=Lundi .. 7=Dimanche
        hour_of_day = int(rng.choice([7, 8, 9, 10, 12, 14, 16, 17, 18, 20]))
        month = int(rng.integers(1, 13))
        seats_offered = int(rng.choice([2, 3, 4], p=[0.2, 0.55, 0.25]))
        fuel_type = str(rng.choice(FUEL_TYPES, p=[0.48, 0.34, 0.14, 0.04]))
        comfort_level = str(rng.choice(COMFORT_LEVELS, p=[0.35, 0.45, 0.20]))

        # Effet week-end (vendredi=5, samedi=6, dimanche=7) + été (juillet-août) + heures de pointe
        weekend_boost = 1.35 if day_of_week in (5, 7) else (1.18 if day_of_week == 6 else 0.92)
        summer_boost = 1.25 if month in (7, 8) else (1.10 if month in (4, 12) else 1.0)
        peak_hour = 1.15 if hour_of_day in (8, 9, 17, 18) else 0.95

        expected_bookings = (
            1.8 * corridor_pop * weekend_boost * summer_boost * peak_hour
            + rng.normal(0, 0.35)
        )
        expected_bookings = float(np.clip(round(expected_bookings, 2), 0.5, 8.0))

        # Prix réaliste au Maroc (base ~0.41 MAD/km, ajusté par confort, carburant, demande)
        comfort_mult = {"standard": 0.96, "confort": 1.04, "premium": 1.16}[comfort_level]
        fuel_mult = {"diesel": 0.97, "essence": 1.03, "hybride": 1.00, "electrique": 0.94}[fuel_type]
        demand_mult = 1.0 + max(0.0, (expected_bookings - 2.5) * 0.03)
        seats_discount = 0.96 if seats_offered >= 4 else 1.0

        raw_price = dist * 0.41 * comfort_mult * fuel_mult * demand_mult * seats_discount
        price_mad = float(np.clip(round((raw_price + rng.normal(0, 4.0)) / 5.0) * 5.0, 15.0, 350.0))

        rows.append(
            {
                "origin_city": origin,
                "destination_city": dest,
                "day_of_week": day_of_week,
                "hour_of_day": hour_of_day,
                "month": month,
                "distance_km": dist,
                "duration_minutes": dur,
                "seats_offered": seats_offered,
                "fuel_type": fuel_type,
                "comfort_level": comfort_level,
                "bookings_count": expected_bookings,
                "price_mad": price_mad,
            }
        )

    return pd.DataFrame(rows)


def train_and_save() -> dict:
    DATA_DIR.mkdir(parents=True, exist_ok=True)
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)

    df = generate_synthetic_dataset()
    dataset_path = DATA_DIR / "synthetic_carpooling_morocco.csv"
    df.to_csv(dataset_path, index=False)

    # 1. Modèle de prédiction de la demande (XGBRegressor)
    demand_cat = ["origin_city", "destination_city"]
    demand_num = ["day_of_week", "hour_of_day", "month", "distance_km"]
    X_d = df[demand_cat + demand_num]
    y_d = df["bookings_count"]

    Xd_train, Xd_test, yd_train, yd_test = train_test_split(X_d, y_d, test_size=0.2, random_state=42)
    demand_pre = ColumnTransformer(
        transformers=[
            ("cat", OneHotEncoder(handle_unknown="ignore"), demand_cat),
            ("num", "passthrough", demand_num),
        ]
    )
    demand_pipeline = Pipeline(
        steps=[
            ("pre", demand_pre),
            (
                "model",
                XGBRegressor(
                    n_estimators=160,
                    max_depth=5,
                    learning_rate=0.08,
                    subsample=0.9,
                    random_state=42,
                    n_jobs=1,
                ),
            ),
        ]
    )
    demand_pipeline.fit(Xd_train, yd_train)
    yd_pred = demand_pipeline.predict(Xd_test)

    # 2. Modèle d'optimisation des prix (RandomForestRegressor)
    price_cat = ["origin_city", "destination_city", "fuel_type", "comfort_level"]
    price_num = ["distance_km", "duration_minutes", "seats_offered", "day_of_week", "hour_of_day"]
    X_p = df[price_cat + price_num]
    y_p = df["price_mad"]

    Xp_train, Xp_test, yp_train, yp_test = train_test_split(X_p, y_p, test_size=0.2, random_state=42)
    price_pre = ColumnTransformer(
        transformers=[
            ("cat", OneHotEncoder(handle_unknown="ignore"), price_cat),
            ("num", "passthrough", price_num),
        ]
    )
    price_pipeline = Pipeline(
        steps=[
            ("pre", price_pre),
            (
                "model",
                RandomForestRegressor(
                    n_estimators=120,
                    max_depth=12,
                    random_state=42,
                    n_jobs=1,
                ),
            ),
        ]
    )
    price_pipeline.fit(Xp_train, yp_train)
    yp_pred = price_pipeline.predict(Xp_test)

    joblib.dump(demand_pipeline, ARTIFACTS_DIR / "demand_model.joblib")
    joblib.dump(price_pipeline, ARTIFACTS_DIR / "price_model.joblib")

    metrics = {
        "dataset_nature": "synthetic_cold_start",
        "dataset_rows": int(len(df)),
        "demand_model": {
            "algorithm": "XGBRegressor (XGBoost)",
            "r2": round(float(r2_score(yd_test, yd_pred)), 3),
            "mae": round(float(mean_absolute_error(yd_test, yd_pred)), 3),
        },
        "price_model": {
            "algorithm": "RandomForestRegressor (Scikit-learn)",
            "r2": round(float(r2_score(yp_test, yp_pred)), 3),
            "mae": round(float(mean_absolute_error(yp_test, yp_pred)), 2),
        },
    }
    (ARTIFACTS_DIR / "model_metrics.json").write_text(json.dumps(metrics, indent=2), encoding="utf-8")

    return metrics


if __name__ == "__main__":
    info = train_and_save()
    print("Entraînement terminé :", json.dumps(info, indent=2))
