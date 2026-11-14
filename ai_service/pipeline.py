"""End-to-end analysis: locate the track, detect people/animals, grade the danger, render."""
from __future__ import annotations

import threading
import time
from typing import Any

import numpy as np

import config
from config import Settings
from danger import LEVEL_RANK, build_field, classify, measure, overall_level, risk_score
from detector import ObjectDetector
from rails import RailSegmenter
from render import render

RAIL_LONG_SIDE_FAST = 640
RAIL_LONG_SIDE_ACCURATE = 1024


class Analyzer:
    def __init__(self) -> None:
        self.segmenter = RailSegmenter(config.RAIL_MODEL_DIR, config.DEVICE)
        self.detector = ObjectDetector(config.YOLO_WEIGHTS, config.DEVICE)
        self._lock = threading.Lock()   # one inference at a time: the models share the CPU

    def warm_up(self) -> None:
        dummy = np.zeros((360, 640, 3), np.uint8)
        self.analyze(dummy, Settings(), with_images=False)

    def analyze(self, bgr: np.ndarray, settings: Settings, with_images: bool = True) -> dict[str, Any]:
        with self._lock:
            return self._analyze(bgr, settings, with_images)

    def _analyze(self, bgr: np.ndarray, settings: Settings, with_images: bool) -> dict[str, Any]:
        h, w = bgr.shape[:2]
        t0 = time.perf_counter()

        long_side = RAIL_LONG_SIDE_ACCURATE if settings.high_accuracy else RAIL_LONG_SIDE_FAST
        rail = self.segmenter.segment(bgr, long_side)
        field = build_field(rail, settings)
        t1 = time.perf_counter()

        boxes = self.detector.detect(bgr, settings.confidence, settings.detect_animals, settings.high_accuracy)
        t2 = time.perf_counter()

        detections: list[dict[str, Any]] = []
        for b in boxes:
            box = (max(0.0, b.x1), max(0.0, b.y1), min(float(w), b.x2), min(float(h), b.y2))
            prox = measure(field, box, w, h)
            detections.append({
                "category": b.category,
                "label": b.label,
                "confidence": round(b.conf, 3),
                "bbox": [round(v, 1) for v in box],
                "foot": [round(prox.foot[0], 1), round(prox.foot[1], 1)],
                "nearest": [round(prox.nearest[0], 1), round(prox.nearest[1], 1)] if prox.nearest else None,
                "distance_m": round(prox.distance_m, 2) if prox.distance_m is not None else None,
                "on_track": prox.on_track,
                "approximate": prox.approximate,
                "level": classify(prox.distance_m, settings),
                "score": risk_score(prox.distance_m, settings),
            })

        # Most dangerous first; ids follow that order (P1 is the most at-risk person).
        detections.sort(key=lambda d: (
            -LEVEL_RANK[d["level"]],
            d["distance_m"] if d["distance_m"] is not None else float("inf"),
            -d["confidence"],
        ))
        counters = {"person": 0, "animal": 0}
        for d in detections:
            counters[d["category"]] += 1
            d["id"] = f'{"P" if d["category"] == "person" else "A"}{counters[d["category"]]}'

        levels = [d["level"] for d in detections]
        counts = {lv: levels.count(lv) for lv in ("critical", "warning", "safe", "unknown")}
        scores = [d["score"] for d in detections if d["score"] is not None]

        result: dict[str, Any] = {
            "ok": True,
            "image": {"width": w, "height": h},
            "rail": {"detected": field.available, "coverage": round(field.coverage, 4)},
            "overall": {
                "level": overall_level(levels),
                "score": max(scores) if scores else None,
                "counts": counts,
                "persons": counters["person"],
                "animals": counters["animal"],
            },
            "detections": detections,
            "settings": settings.to_dict(),
            "model": {
                "detector": self.detector.name,
                "rail": "mask2former-swin-tiny-railsem19",
                "device": config.DEVICE,
            },
        }

        annotated = preview = None
        if with_images:
            annotated, preview = render(bgr, field, detections, settings)
        t3 = time.perf_counter()

        result["timing_ms"] = {
            "rail": round((t1 - t0) * 1000),
            "detect": round((t2 - t1) * 1000),
            "render": round((t3 - t2) * 1000),
            "total": round((t3 - t0) * 1000),
        }
        result["_annotated"] = annotated
        result["_preview"] = preview
        return result
