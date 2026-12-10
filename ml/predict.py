"""
VeloRent Phase 7 — Offline CLI Bike-Share Scenario Prediction Helper
===================================================================

Reads persisted scenario or lag-1h models saved by train_model.py.
Never accepts raw unsanitized PHP shell input; designed for CLI/offline inspection.
"""

from __future__ import annotations

import argparse
import json
from pathlib import Path

import joblib
import numpy as np
import pandas as pd

MODELS_DIR = Path(__file__).resolve().parent / "models"
SEASON_MAP = {1: 2, 2: 5, 3: 8, 4: 11}
SEASON_WEATHER_DEFAULTS = {
    1: {"temp": 0.30, "atemp": 0.30, "hum": 0.56, "windspeed": 0.22},
    2: {"temp": 0.55, "atemp": 0.53, "hum": 0.62, "windspeed": 0.19},
    3: {"temp": 0.71, "atemp": 0.66, "hum": 0.63, "windspeed": 0.16},
    4: {"temp": 0.42, "atemp": 0.42, "hum": 0.64, "windspeed": 0.17},
}


def predict_scenario(season: int, workingday: int, weathersit: int, hr: int, temp_c: float | None = None, hum_pct: float | None = None, wind_kmh: float | None = None) -> dict:
    bundle_path = MODELS_DIR / "bike_demand_scenario_model.joblib"
    if not bundle_path.is_file():
        raise FileNotFoundError(f"Scenario model file not found: {bundle_path}")

    bundle = joblib.load(bundle_path)
    model = bundle["model"]
    features = bundle["features"]

    defaults = SEASON_WEATHER_DEFAULTS[season]
    temp = (temp_c / 41.0) if temp_c is not None else defaults["temp"]
    atemp = min(1.0, max(0.0, temp))
    hum = (hum_pct / 100.0) if hum_pct is not None else defaults["hum"]
    wind = (wind_kmh / 67.0) if wind_kmh is not None else defaults["windspeed"]
    mnth = SEASON_MAP[season]
    weekday = 2 if workingday == 1 else 6

    row = pd.DataFrame([{
        "hr": hr,
        "hr_sin": float(np.sin(2.0 * np.pi * hr / 24.0)),
        "hr_cos": float(np.cos(2.0 * np.pi * hr / 24.0)),
        "mnth": mnth,
        "mnth_sin": float(np.sin(2.0 * np.pi * (mnth - 1) / 12.0)),
        "mnth_cos": float(np.cos(2.0 * np.pi * (mnth - 1) / 12.0)),
        "weekday": weekday,
        "workingday": workingday,
        "holiday": 0,
        "season": season,
        "weathersit": weathersit,
        "temp": temp,
        "atemp": atemp,
        "hum": hum,
        "windspeed": wind,
    }])

    pred = max(0.0, float(model.predict(row[features])[0]))
    return {
        "model": bundle["name"],
        "predicted_bike_count": round(pred),
        "predicted_bike_count_exact": round(pred, 2),
        "inputs": {
            "season": season,
            "workingday": workingday,
            "weathersit": weathersit,
            "hr": hr,
        },
        "disclaimer": "Advisory only. Based on 2011-2012 Washington, D.C. bike-share data. Not VeloRent demand. Not applicable to cars or scooters.",
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Experimental UCI Bike Sharing scenario prediction CLI")
    parser.add_argument("--season", type=int, choices=[1, 2, 3, 4], required=True)
    parser.add_argument("--workingday", type=int, choices=[0, 1], required=True)
    parser.add_argument("--weather", type=int, choices=[1, 2, 3], required=True)
    parser.add_argument("--hour", type=int, choices=range(24), required=True)
    parser.add_argument("--temp-c", type=float, default=None)
    parser.add_argument("--hum-pct", type=float, default=None)
    parser.add_argument("--wind-kmh", type=float, default=None)
    args = parser.parse_args()

    res = predict_scenario(args.season, args.workingday, args.weather, args.hour, args.temp_c, args.hum_pct, args.wind_kmh)
    print(json.dumps(res, indent=2))


if __name__ == "__main__":
    main()
