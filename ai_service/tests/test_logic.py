"""Unit tests for the danger logic and the detection merge (no model weights needed).

Run from the project root:   .venv\\Scripts\\python.exe -m pytest ai_service/tests -q
"""
from __future__ import annotations

import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from config import RAIL_HEADS_M, Settings  # noqa: E402
from danger import build_field, classify, measure, overall_level, risk_score  # noqa: E402
from detector import Box, merge_boxes  # noqa: E402
from rails import RailMask  # noqa: E402

H, W = 240, 320
TRACK_X0, TRACK_X1 = 150, 170          # a straight vertical track, 20 px wide
PX_PER_M = (TRACK_X1 - TRACK_X0) / (1.435 + RAIL_HEADS_M)


def straight_track() -> RailMask:
    track = np.zeros((H, W), bool)
    track[:, TRACK_X0:TRACK_X1] = True
    between = np.zeros((H, W), bool)
    between[:, TRACK_X0 + 2:TRACK_X1 - 2] = True
    return RailMask(track=track, between=between, trackbed=np.zeros((H, W), bool), height=H, width=W)


def box_with_foot_at(x: float, y: float = 200.0) -> tuple[float, float, float, float]:
    return (x - 2, y - 40, x + 2, y)


def test_person_on_track_is_critical():
    s = Settings()
    field = build_field(straight_track(), s)
    assert field.available
    prox = measure(field, box_with_foot_at(160), W, H)
    assert prox.on_track and prox.distance_m == 0
    assert classify(prox.distance_m, s) == "critical"
    assert risk_score(prox.distance_m, s) == 100


def test_distance_uses_gauge_as_ruler():
    s = Settings()
    field = build_field(straight_track(), s)
    for metres in (0.8, 2.0, 5.0):
        foot_x = TRACK_X1 + metres * PX_PER_M
        prox = measure(field, box_with_foot_at(foot_x), W, H)
        assert abs(prox.distance_m - metres) < 0.35, (metres, prox.distance_m)


def test_levels_follow_proximity():
    s = Settings()
    field = build_field(straight_track(), s)
    levels = [
        classify(measure(field, box_with_foot_at(TRACK_X1 + m * PX_PER_M), W, H).distance_m, s)
        for m in (0.6, 2.2, 6.0)
    ]
    assert levels == ["critical", "warning", "safe"]


def test_narrower_gauge_means_shorter_distances():
    wide = build_field(straight_track(), Settings(gauge_m=1.435))
    narrow = build_field(straight_track(), Settings(gauge_m=1.05))
    box = box_with_foot_at(TRACK_X1 + 30)
    assert measure(narrow, box, W, H).distance_m < measure(wide, box, W, H).distance_m


def test_no_track_gives_unknown():
    empty = RailMask(track=np.zeros((H, W), bool), between=np.zeros((H, W), bool),
                     trackbed=np.zeros((H, W), bool), height=H, width=W)
    s = Settings()
    field = build_field(empty, s)
    assert not field.available
    prox = measure(field, box_with_foot_at(100), W, H)
    assert prox.distance_m is None
    assert classify(prox.distance_m, s) == "unknown"
    assert risk_score(prox.distance_m, s) is None


def test_thin_rail_like_object_is_not_track():
    """A fence or kerb is segmented as 'rail' only, with no area between rails."""
    track = np.zeros((H, W), bool)
    track[100:103, 20:300] = True
    mask = RailMask(track=track, between=np.zeros((H, W), bool), trackbed=np.zeros((H, W), bool), height=H, width=W)
    assert not build_field(mask, Settings()).available


def test_risk_score_is_monotonic():
    s = Settings()
    scores = [risk_score(d, s) for d in (0, 0.5, 1.25, 2.0, 3.0, 5.0, 20.0)]
    assert scores == sorted(scores, reverse=True)
    assert scores[0] == 100 and scores[2] == 75 and scores[4] == 40


def test_overall_level():
    assert overall_level([]) == "clear"
    assert overall_level(["safe", "warning", "safe"]) == "warning"
    assert overall_level(["safe", "critical", "unknown"]) == "critical"
    assert overall_level(["unknown"]) == "unknown"


def test_settings_are_clamped():
    s = Settings.from_dict({"gauge_m": 99, "critical_m": "abc", "warning_m": 0.6, "confidence": -1,
                            "high_accuracy": "true", "detect_animals": 0})
    assert s.gauge_m == 2.0
    assert s.critical_m == 1.25
    assert s.warning_m > s.critical_m
    assert s.confidence == 0.05
    assert s.high_accuracy is True and s.detect_animals is False


def test_merge_removes_duplicates_and_absorbs_tile_cuts():
    full = Box(100, 100, 140, 220, 0.9, 0)
    duplicate = Box(102, 101, 141, 219, 0.7, 0)
    # A person cut by a tile border: one tile sees only the top part (higher confidence),
    # the neighbouring tile sees the whole person. The result must keep the real feet.
    top_part = Box(300, 100, 340, 180, 0.8, 0, cut=True)
    whole = Box(299, 98, 341, 230, 0.6, 0)
    other = Box(500, 100, 540, 220, 0.5, 0)
    merged = merge_boxes([full, duplicate, top_part, whole, other])
    assert len(merged) == 3
    joined = next(b for b in merged if 290 < b.x1 < 310)
    assert (joined.y1, joined.y2) == (98, 230)


def test_merge_keeps_person_and_animal_apart():
    person = Box(100, 100, 140, 220, 0.9, 0)
    dog = Box(102, 101, 141, 219, 0.7, 16)
    assert len(merge_boxes([person, dog])) == 2
