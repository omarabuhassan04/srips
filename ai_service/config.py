"""Static configuration and per-request settings for the Railway Guard AI service."""
from __future__ import annotations

import os
from dataclasses import asdict, dataclass
from pathlib import Path
from typing import Any

BASE_DIR = Path(__file__).resolve().parent
MODELS_DIR = Path(os.environ.get("RG_MODELS_DIR", BASE_DIR / "models"))
YOLO_WEIGHTS = Path(os.environ.get("RG_YOLO_WEIGHTS", MODELS_DIR / "yolo11s.pt"))
RAIL_MODEL_DIR = Path(os.environ.get("RG_RAIL_MODEL_DIR", MODELS_DIR / "rail-seg"))

HOST = os.environ.get("RG_AI_HOST", "127.0.0.1")
PORT = int(os.environ.get("RG_AI_PORT", "8765"))
DEVICE = os.environ.get("RG_DEVICE", "cpu")

MAX_UPLOAD_BYTES = 40 * 1024 * 1024
MAX_PIXELS = 50_000_000          # reject absurdly large images (decompression bombs)
OUTPUT_LONG_SIDE = 1920          # annotated / preview JPEG size sent back to the dashboard
JPEG_QUALITY = 88

# COCO class ids used by the pretrained YOLO model.
PERSON_CLASSES = {0: "person"}
ANIMAL_CLASSES = {
    15: "cat", 16: "dog", 17: "horse", 18: "sheep", 19: "cow",
    20: "elephant", 21: "bear", 22: "zebra", 23: "giraffe",
}

# Rail head width added to the gauge: the segmented track spans both rails.
RAIL_HEADS_M = 0.15


def _num(value: Any, default: float, lo: float, hi: float) -> float:
    try:
        v = float(value)
    except (TypeError, ValueError):
        return default
    if v != v:  # NaN
        return default
    return min(max(v, lo), hi)


def _flag(value: Any, default: bool) -> bool:
    if isinstance(value, bool):
        return value
    if isinstance(value, (int, float)):
        return bool(value)
    if isinstance(value, str):
        return value.strip().lower() in {"1", "true", "yes", "on"}
    return default


@dataclass(frozen=True)
class Settings:
    """Operator-tunable parameters. Every value is validated and clamped."""

    gauge_m: float = 1.435        # distance between the rails (Hejaz line: 1.05)
    critical_m: float = 1.25      # closer than this to the nearest rail = critical
    warning_m: float = 3.0        # closer than this = warning
    confidence: float = 0.35      # minimum detector confidence
    high_accuracy: bool = False   # tiled detection + larger rail model input
    detect_animals: bool = True

    @classmethod
    def from_dict(cls, data: dict[str, Any] | None) -> "Settings":
        d = data or {}
        base = cls()
        critical = _num(d.get("critical_m"), base.critical_m, 0.2, 10.0)
        warning = _num(d.get("warning_m"), base.warning_m, 0.5, 30.0)
        if warning <= critical:
            warning = round(critical + 0.5, 2)
        return cls(
            gauge_m=_num(d.get("gauge_m"), base.gauge_m, 0.5, 2.0),
            critical_m=critical,
            warning_m=warning,
            confidence=_num(d.get("confidence"), base.confidence, 0.05, 0.95),
            high_accuracy=_flag(d.get("high_accuracy"), base.high_accuracy),
            detect_animals=_flag(d.get("detect_animals"), base.detect_animals),
        )

    def to_dict(self) -> dict[str, Any]:
        return asdict(self)
