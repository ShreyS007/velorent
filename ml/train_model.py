"""
VeloRent Phase 7 — Experimental Bike-Share Demand Modeling Pipeline
=================================================================

Dataset:
    UCI Machine Learning Repository — Bike Sharing Dataset (hour.csv)
    Citation: Fanaee-T, Hadi, and Joao Gama (2013), "Event labeling combining
    ensemble detectors and background knowledge", Progress in Artificial Intelligence,
    pp. 1-15, Springer Berlin Heidelberg, doi:10.1007/s13748-013-0040-3.

Scope & Critical Limitations:
    - Represents 2011-2012 Washington, D.C. Capital Bikeshare hourly demand ONLY.
    - Does NOT represent VeloRent bookings, cars, motorcycles, or urban scooters.
    - Excludes `casual` and `registered` columns because casual + registered = cnt (target leakage).
    - Uses strict chronological splits (no random shuffling) to prevent future leakage.
    - Weather features on the holdout test split are observed weather, not forecast weather;
      real-world predictive accuracy using imperfect weather forecasts will typically be lower.
    - Outputs offline artifacts (JSON + joblib) for read-only advisory inspection in PHP.
"""

from __future__ import annotations

import json
from datetime import datetime, timezone
from pathlib import Path

import joblib
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingRegressor, RandomForestRegressor
from sklearn.linear_model import Ridge
from sklearn.metrics import mean_absolute_error, r2_score, root_mean_squared_error
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler
from sklearn.tree import DecisionTreeRegressor

SEED = 42
np.random.seed(SEED)

# Palette strictly matching VeloRent UI (no blue, violet, or purple)
COLOR_GREEN = "#1E4D2B"
COLOR_AMBER = "#E8871E"
COLOR_DARK = "#222222"
COLOR_MUTED = "#5C645E"
COLOR_RED = "#A62B1F"
COLOR_BG = "#F7F7F5"

plt.rcParams.update({
    "figure.facecolor": "#FFFFFF",
    "axes.facecolor": COLOR_BG,
    "axes.edgecolor": "#CECEC6",
    "axes.labelcolor": COLOR_DARK,
    "text.color": COLOR_DARK,
    "xtick.color": COLOR_DARK,
    "ytick.color": COLOR_DARK,
    "grid.color": "#E2E2DC",
    "axes.prop_cycle": plt.cycler(color=[COLOR_GREEN, COLOR_AMBER, COLOR_DARK, COLOR_RED]),
})

BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "dataset" / "hour.csv"
MODELS_DIR = BASE_DIR / "models"
ARTIFACTS_DIR = BASE_DIR / "artifacts"

TRAIN_END = "2012-05-31"
VAL_START = "2012-06-01"
VAL_END = "2012-08-31"
TEST_START = "2012-09-01"

SEASON_LABELS = {
    1: "Spring (Jan-Mar)",
    2: "Summer (Apr-Jun)",
    3: "Fall (Jul-Sep)",
    4: "Winter (Oct-Dec)",
}
WEATHER_LABELS = {
    1: "Clear / Partly Cloudy",
    2: "Mist / Cloudy",
    3: "Light Rain / Snow",
}


def eval_metrics(y_true: np.ndarray, y_pred: np.ndarray) -> dict[str, float]:
    clipped = np.clip(y_pred, 0.0, None)
    return {
        "mae": round(float(mean_absolute_error(y_true, clipped)), 3),
        "rmse": round(float(root_mean_squared_error(y_true, clipped)), 3),
        "r2": round(float(r2_score(y_true, clipped)), 4),
    }


def add_features(df: pd.DataFrame) -> pd.DataFrame:
    out = df.copy()
    out = out.sort_values(["dteday", "hr"]).reset_index(drop=True)

    # Strict leak-free removal: verify casual + registered == cnt before dropping them
    assert int((out["casual"] + out["registered"] == out["cnt"]).all()) == 1
    out = out.drop(columns=["casual", "registered", "instant"])

    # Cyclical calendar features
    out["hr_sin"] = np.sin(2.0 * np.pi * out["hr"] / 24.0)
    out["hr_cos"] = np.cos(2.0 * np.pi * out["hr"] / 24.0)
    out["mnth_sin"] = np.sin(2.0 * np.pi * (out["mnth"] - 1) / 12.0)
    out["mnth_cos"] = np.cos(2.0 * np.pi * (out["mnth"] - 1) / 12.0)

    # Past-only lag & rolling features (computed on time-sorted cnt with shift >= 1 -> zero future leakage)
    # Supports strictly 1-hour-ahead (t + 1h) rolling forecast horizon.
    out["cnt_lag_1h"] = out["cnt"].shift(1)
    out["cnt_lag_2h"] = out["cnt"].shift(2)
    out["cnt_lag_24h"] = out["cnt"].shift(24)
    out["cnt_lag_168h"] = out["cnt"].shift(168)
    out["cnt_roll_mean_24h"] = out["cnt"].shift(1).rolling(24).mean()

    return out


def main() -> None:
    if not DATA_PATH.is_file():
        raise FileNotFoundError(f"UCI Bike Sharing dataset not found at {DATA_PATH}")

    MODELS_DIR.mkdir(parents=True, exist_ok=True)
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)

    raw_df = pd.read_csv(DATA_PATH)
    inspect_stats = {
        "source_file": "ml/dataset/hour.csv",
        "rows_raw": int(len(raw_df)),
        "columns_raw": list(raw_df.columns),
        "missing_values_total": int(raw_df.isna().sum().sum()),
        "duplicate_rows": int(raw_df.duplicated().sum()),
        "duplicate_dteday_hr": int(raw_df.duplicated(subset=["dteday", "hr"]).sum()),
        "date_min": str(raw_df["dteday"].min()),
        "date_max": str(raw_df["dteday"].max()),
        "cnt_min": int(raw_df["cnt"].min()),
        "cnt_max": int(raw_df["cnt"].max()),
        "cnt_mean": round(float(raw_df["cnt"].mean()), 2),
        "cnt_median": round(float(raw_df["cnt"].median()), 2),
    }

    df = add_features(raw_df)

    # Chronological splits (identical timestamps across baseline & models)
    train_mask = df["dteday"] <= TRAIN_END
    val_mask = (df["dteday"] >= VAL_START) & (df["dteday"] <= VAL_END)
    test_mask = df["dteday"] >= TEST_START

    # Regime A drops only the initial 168 warm-up rows at start of 2011 inside train
    train_lag_df = df.loc[train_mask].dropna(subset=["cnt_lag_168h"]).copy()
    train_all_df = df.loc[train_mask].copy()
    val_df = df.loc[val_mask].copy()
    test_df = df.loc[test_mask].copy()

    assert train_all_df["dteday"].max() < val_df["dteday"].min()
    assert val_df["dteday"].max() < test_df["dteday"].min()

    # Baseline: Training-period average by (hr, weekday)
    baseline_table = train_all_df.groupby(["hr", "weekday"])["cnt"].mean().to_dict()
    global_train_mean = float(train_all_df["cnt"].mean())

    def predict_baseline(frame: pd.DataFrame) -> np.ndarray:
        return np.array(
            [baseline_table.get((int(r.hr), int(r.weekday)), global_train_mean) for r in frame.itertuples()],
            dtype=float,
        )

    y_val = val_df["cnt"].to_numpy(dtype=float)
    y_test = test_df["cnt"].to_numpy(dtype=float)
    base_val_pred = predict_baseline(val_df)
    base_test_pred = predict_baseline(test_df)

    baseline_eval = {
        "name": "Baseline (Train Mean by Hour x Weekday)",
        "val": eval_metrics(y_val, base_val_pred),
        "test": eval_metrics(y_test, base_test_pred),
    }

    # ------------------------------------------------------------------
    # Regime A: 1-Hour-Ahead (t + 1h) Lag-Enhanced Models
    # ------------------------------------------------------------------
    lag_features = [
        "hr", "hr_sin", "hr_cos", "mnth", "mnth_sin", "mnth_cos",
        "weekday", "workingday", "holiday", "season", "weathersit",
        "temp", "atemp", "hum", "windspeed",
        "cnt_lag_1h", "cnt_lag_2h", "cnt_lag_24h", "cnt_lag_168h", "cnt_roll_mean_24h",
    ]
    X_tr_lag = train_lag_df[lag_features]
    y_tr_lag = train_lag_df["cnt"].to_numpy(dtype=float)
    X_val_lag = val_df[lag_features]
    X_test_lag = test_df[lag_features]

    lag_candidates = {
        "Ridge Regression (1h-Ahead + Lags)": Pipeline([
            ("scaler", StandardScaler()),
            ("reg", Ridge(alpha=1.0, random_state=SEED)),
        ]),
        "Decision Tree (1h-Ahead + Lags)": DecisionTreeRegressor(
            max_depth=10, min_samples_leaf=10, random_state=SEED
        ),
        "Random Forest (1h-Ahead + Lags)": RandomForestRegressor(
            n_estimators=180, max_depth=18, min_samples_leaf=4, random_state=SEED, n_jobs=-1
        ),
        "HistGradientBoosting (1h-Ahead + Lags)": HistGradientBoostingRegressor(
            max_iter=250, max_depth=8, learning_rate=0.06, min_samples_leaf=20, random_state=SEED
        ),
    }

    lag_results = []
    best_lag_name = ""
    best_lag_model = None
    best_lag_val_rmse = float("inf")
    best_lag_test_pred = None

    for name, est in lag_candidates.items():
        est.fit(X_tr_lag, y_tr_lag)
        vp = est.predict(X_val_lag)
        tp = est.predict(X_test_lag)
        vm = eval_metrics(y_val, vp)
        tm = eval_metrics(y_test, tp)
        beats = tm["rmse"] < baseline_eval["test"]["rmse"] and tm["mae"] < baseline_eval["test"]["mae"]
        lag_results.append({
            "name": name,
            "horizon": "1-hour ahead (requires cnt_lag_1h..168h from past hours)",
            "val": vm,
            "test": tm,
            "beats_baseline_on_test": bool(beats),
        })
        if vm["rmse"] < best_lag_val_rmse:
            best_lag_val_rmse = vm["rmse"]
            best_lag_name = name
            best_lag_model = est
            best_lag_test_pred = np.clip(tp, 0.0, None)

    # ------------------------------------------------------------------
    # Regime B: Calendar + Observed Weather Scenario Model (No Lag Features)
    # Supports arbitrary planned date/hour/season/weather lookups offline in PHP.
    # ------------------------------------------------------------------
    scen_features = [
        "hr", "hr_sin", "hr_cos", "mnth", "mnth_sin", "mnth_cos",
        "weekday", "workingday", "holiday", "season", "weathersit",
        "temp", "atemp", "hum", "windspeed",
    ]
    X_tr_scen = train_all_df[scen_features]
    y_tr_scen = train_all_df["cnt"].to_numpy(dtype=float)
    X_val_scen = val_df[scen_features]
    X_test_scen = test_df[scen_features]

    scen_candidates = {
        "Ridge Regression (Calendar + Weather)": Pipeline([
            ("scaler", StandardScaler()),
            ("reg", Ridge(alpha=1.0, random_state=SEED)),
        ]),
        "Decision Tree (Calendar + Weather)": DecisionTreeRegressor(
            max_depth=10, min_samples_leaf=12, random_state=SEED
        ),
        "Random Forest (Calendar + Weather)": RandomForestRegressor(
            n_estimators=180, max_depth=14, min_samples_leaf=5, random_state=SEED, n_jobs=-1
        ),
        "HistGradientBoosting (Calendar + Weather)": HistGradientBoostingRegressor(
            max_iter=200, max_depth=7, learning_rate=0.06, min_samples_leaf=20, random_state=SEED
        ),
    }

    scen_results = []
    best_scen_name = ""
    best_scen_model = None
    best_scen_val_rmse = float("inf")
    best_scen_test_pred = None

    for name, est in scen_candidates.items():
        est.fit(X_tr_scen, y_tr_scen)
        vp = est.predict(X_val_scen)
        tp = est.predict(X_test_scen)
        vm = eval_metrics(y_val, vp)
        tm = eval_metrics(y_test, tp)
        beats = tm["rmse"] < baseline_eval["test"]["rmse"] and tm["mae"] < baseline_eval["test"]["mae"]
        scen_results.append({
            "name": name,
            "horizon": "Planned date/hour/weather scenario (no past cnt lags required)",
            "val": vm,
            "test": tm,
            "beats_baseline_on_test": bool(beats),
        })
        if vm["rmse"] < best_scen_val_rmse:
            best_scen_val_rmse = vm["rmse"]
            best_scen_name = name
            best_scen_model = est
            best_scen_test_pred = np.clip(tp, 0.0, None)

    # Save trained models
    joblib.dump({"model": best_lag_model, "features": lag_features, "name": best_lag_name}, MODELS_DIR / "bike_demand_lag1h_model.joblib")
    joblib.dump({"model": best_scen_model, "features": scen_features, "name": best_scen_name}, MODELS_DIR / "bike_demand_scenario_model.joblib")

    # ------------------------------------------------------------------
    # Build Offline Scenario Lookup Grid + Test Set Samples JSON for PHP
    # ------------------------------------------------------------------
    # Training-period seasonal typical weather & temperature profiles
    typical_weather = (
        train_all_df.groupby(["season", "hr", "weathersit"])[["temp", "atemp", "hum", "windspeed"]]
        .mean()
        .to_dict("index")
    )
    season_weather_fallback = (
        train_all_df.groupby(["season", "weathersit"])[["temp", "atemp", "hum", "windspeed"]]
        .mean()
        .to_dict("index")
    )
    season_fallback = (
        train_all_df.groupby("season")[["temp", "atemp", "hum", "windspeed"]].mean().to_dict("index")
    )

    rep_month_by_season = {1: 2, 2: 5, 3: 8, 4: 11}
    grid_rows = []
    for season in [1, 2, 3, 4]:
        mnth = rep_month_by_season[season]
        for workingday in [0, 1]:
            weekday = 6 if workingday == 0 else 2  # Saturday vs Tuesday representative
            for weathersit in [1, 2, 3]:
                for hr in range(24):
                    prof = (
                        typical_weather.get((season, hr, weathersit))
                        or season_weather_fallback.get((season, weathersit))
                        or season_fallback[season]
                    )
                    grid_rows.append({
                        "season": season,
                        "workingday": workingday,
                        "weathersit": weathersit,
                        "hr": hr,
                        "hr_sin": float(np.sin(2.0 * np.pi * hr / 24.0)),
                        "hr_cos": float(np.cos(2.0 * np.pi * hr / 24.0)),
                        "mnth": mnth,
                        "mnth_sin": float(np.sin(2.0 * np.pi * (mnth - 1) / 12.0)),
                        "mnth_cos": float(np.cos(2.0 * np.pi * (mnth - 1) / 12.0)),
                        "weekday": weekday,
                        "holiday": 0,
                        "temp": float(prof["temp"]),
                        "atemp": float(prof["atemp"]),
                        "hum": float(prof["hum"]),
                        "windspeed": float(prof["windspeed"]),
                    })

    grid_df = pd.DataFrame(grid_rows)
    grid_preds = np.clip(best_scen_model.predict(grid_df[scen_features]), 0.0, None)

    scenarios: dict[str, dict] = {}
    for row, pred_val in zip(grid_rows, grid_preds):
        key = f"{row['season']}_{row['workingday']}_{row['weathersit']}_{row['hr']}"
        scenarios[key] = {
            "predicted_cnt": round(float(pred_val)),
            "predicted_cnt_exact": round(float(pred_val), 1),
            "season": row["season"],
            "season_label": SEASON_LABELS[row["season"]],
            "workingday": row["workingday"],
            "day_type_label": "Working Day" if row["workingday"] == 1 else "Weekend / Holiday",
            "weathersit": row["weathersit"],
            "weather_label": WEATHER_LABELS[row["weathersit"]],
            "hr": row["hr"],
            "temp_c": round(row["temp"] * 41.0, 1),
            "hum_pct": round(row["hum"] * 100.0, 0),
        }

    # Export 24 chronological test-set sample hours (e.g. a crisp mid-Sept week day slice) for audit table
    sample_slice = test_df.head(24).copy()
    sample_slice["baseline_pred"] = np.clip(base_test_pred[:24], 0.0, None)
    sample_slice["scen_pred"] = best_scen_test_pred[:24]
    sample_slice["lag1h_pred"] = best_lag_test_pred[:24]

    test_samples = []
    for r in sample_slice.itertuples():
        test_samples.append({
            "dteday": str(r.dteday),
            "hr": int(r.hr),
            "weather": WEATHER_LABELS.get(int(r.weathersit), f"Code {r.weathersit}"),
            "temp_c": round(float(r.temp) * 41.0, 1),
            "actual_cnt": int(r.cnt),
            "baseline_pred": round(float(r.baseline_pred), 1),
            "scenario_pred": round(float(r.scen_pred), 1),
            "lag1h_pred": round(float(r.lag1h_pred), 1),
        })

    # ------------------------------------------------------------------
    # Save EDA & Evaluation Matplotlib Charts (Strict VeloRent Palette)
    # ------------------------------------------------------------------
    # Chart 1: Hourly mean rental profile (Working Day vs Weekend/Holiday) in Training period
    fig, ax = plt.subplots(figsize=(9, 4.2), dpi=130)
    prof_work = train_all_df[train_all_df["workingday"] == 1].groupby("hr")["cnt"].mean()
    prof_wknd = train_all_df[train_all_df["workingday"] == 0].groupby("hr")["cnt"].mean()
    ax.plot(prof_work.index, prof_work.values, color=COLOR_GREEN, linewidth=2.4, marker="o", markersize=4, label="Working Day")
    ax.plot(prof_wknd.index, prof_wknd.values, color=COLOR_AMBER, linewidth=2.4, marker="s", markersize=4, label="Weekend / Holiday")
    ax.set_title("UCI Bike Sharing Training Data (2011-01 to 2012-05): Mean Hourly Demand", fontsize=11, fontweight="bold")
    ax.set_xlabel("Hour of Day (0-23)")
    ax.set_ylabel("Mean Bike Rentals (cnt)")
    ax.set_xticks(range(0, 24, 2))
    ax.grid(True, linestyle="--", alpha=0.6)
    ax.legend(frameon=True, facecolor="#FFFFFF")
    fig.tight_layout()
    fig.savefig(ARTIFACTS_DIR / "eda_hourly_profile.png")
    plt.close(fig)

    # Chart 2: Chronological Test-Set Model Comparison (MAE & RMSE)
    comp_items = [
        ("Baseline\n(Hr x Day)", baseline_eval["test"]["mae"], baseline_eval["test"]["rmse"]),
        ("Scenario Best\n(No Lags)", next(x for x in scen_results if x["name"] == best_scen_name)["test"]["mae"], next(x for x in scen_results if x["name"] == best_scen_name)["test"]["rmse"]),
    ] + [
        (r["name"].replace(" (1h-Ahead + Lags)", "\n(1h Lags)"), r["test"]["mae"], r["test"]["rmse"])
        for r in lag_results
    ]
    labels_c = [c[0] for c in comp_items]
    maes_c = [c[1] for c in comp_items]
    rmses_c = [c[2] for c in comp_items]
    x_idx = np.arange(len(labels_c))
    width = 0.36
    fig, ax = plt.subplots(figsize=(10, 4.4), dpi=130)
    ax.bar(x_idx - width / 2, maes_c, width, color=COLOR_GREEN, label="Test MAE")
    ax.bar(x_idx + width / 2, rmses_c, width, color=COLOR_AMBER, label="Test RMSE")
    ax.set_title("Chronological Holdout Test Comparison (2012-09-01 to 2012-12-31)", fontsize=11, fontweight="bold")
    ax.set_ylabel("Error (Bike Rentals / Hour)")
    ax.set_xticks(x_idx)
    ax.set_xticklabels(labels_c, fontsize=8.5)
    ax.grid(True, axis="y", linestyle="--", alpha=0.6)
    ax.legend(frameon=True, facecolor="#FFFFFF")
    fig.tight_layout()
    fig.savefig(ARTIFACTS_DIR / "model_comparison_test.png")
    plt.close(fig)

    # Chart 3: First 72 Hours of Holdout Test Set Actual vs 1h-Lag Model vs Baseline
    fig, ax = plt.subplots(figsize=(10, 4.2), dpi=130)
    hrs_n = np.arange(72)
    ax.plot(hrs_n, y_test[:72], color=COLOR_DARK, linewidth=2.0, label="Actual (cnt)")
    ax.plot(hrs_n, best_lag_test_pred[:72], color=COLOR_GREEN, linewidth=1.8, linestyle="-", label=best_lag_name)
    ax.plot(hrs_n, base_test_pred[:72], color=COLOR_AMBER, linewidth=1.6, linestyle="--", label="Baseline (Train Hr x Weekday)")
    ax.set_title("Holdout Test Sample (First 72 Hours from 2012-09-01): Actual vs Predicted", fontsize=11, fontweight="bold")
    ax.set_xlabel("Consecutive Hours from 2012-09-01 00:00")
    ax.set_ylabel("Hourly Bike Rentals (cnt)")
    ax.grid(True, linestyle="--", alpha=0.6)
    ax.legend(frameon=True, facecolor="#FFFFFF")
    fig.tight_layout()
    fig.savefig(ARTIFACTS_DIR / "test_actual_vs_predicted.png")
    plt.close(fig)

    metadata = {
        "generated_at_utc": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "random_seed": SEED,
        "dataset": {
            **inspect_stats,
            "citation": "Fanaee-T, Hadi, and Joao Gama (2013). Bike Sharing Dataset. UCI Machine Learning Repository (https://archive.ics.uci.edu/dataset/275/bike+sharing+dataset).",
            "target_column": "cnt",
            "excluded_leakage_columns": ["casual", "registered"],
            "excluded_identifier_columns": ["instant", "dteday (dropped after calendar feature extraction)"],
        },
        "chronological_split": {
            "train_period": f"{df['dteday'].min()} to {TRAIN_END}",
            "train_rows_all": int(len(train_all_df)),
            "train_rows_after_lag_warmup": int(len(train_lag_df)),
            "validation_period": f"{VAL_START} to {VAL_END}",
            "validation_rows": int(len(val_df)),
            "test_period": f"{TEST_START} to {df['dteday'].max()}",
            "test_rows": int(len(test_df)),
        },
        "features": {
            "lag_1h_model_features": lag_features,
            "lag_horizon_note": "Lag features (cnt_lag_1h, cnt_lag_2h, cnt_lag_24h, cnt_lag_168h, cnt_roll_mean_24h) use shifted past observations only (shift >= 1) and support strictly a 1-hour-ahead (t+1h) forecast horizon.",
            "scenario_model_features": scen_features,
            "scenario_horizon_note": "Calendar + weather features without short-term cnt lags support offline scenario lookups by season, day type, hour, and weather condition.",
            "weather_disclosure": "Test-split weather variables (weathersit, temp, atemp, hum, windspeed) are historical observed values rather than imperfect weather forecasts, so live prospective forecast errors may be higher.",
        },
        "baseline": baseline_eval,
        "lag_1h_models": lag_results,
        "scenario_models": scen_results,
        "selected_models": {
            "lag_1h_best": best_lag_name,
            "lag_1h_test_metrics": next(x for x in lag_results if x["name"] == best_lag_name)["test"],
            "scenario_best": best_scen_name,
            "scenario_test_metrics": next(x for x in scen_results if x["name"] == best_scen_name)["test"],
        },
        "advisory_disclaimer": "Advisory only. Based on 2011-2012 Washington, D.C. bike-share data. Not VeloRent demand. Not applicable to cars or scooters.",
    }

    with open(MODELS_DIR / "model_metadata.json", "w", encoding="utf-8") as f:
        json.dump(metadata, f, indent=2)

    with open(MODELS_DIR / "offline_predictions.json", "w", encoding="utf-8") as f:
        json.dump(
            {
                "generated_at_utc": metadata["generated_at_utc"],
                "scenario_model": best_scen_name,
                "lag_1h_model": best_lag_name,
                "scenarios": scenarios,
                "test_samples": test_samples,
            },
            f,
            indent=2,
        )

    print("=== UCI BIKE SHARING INSPECTION ===")
    print(json.dumps(inspect_stats, indent=2))
    print("\n=== BASELINE (TRAIN HR x WEEKDAY MEAN) ===")
    print(json.dumps(baseline_eval, indent=2))
    print("\n=== SCENARIO MODELS (NO LAGS — CAL + WEATHER) ===")
    print(json.dumps(scen_results, indent=2))
    print("\n=== 1-HOUR-AHEAD LAG MODELS (PAST-ONLY LAGS) ===")
    print(json.dumps(lag_results, indent=2))
    print("\nSaved artifacts to:", MODELS_DIR, ARTIFACTS_DIR)


if __name__ == "__main__":
    main()
