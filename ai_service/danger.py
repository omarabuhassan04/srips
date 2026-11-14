"""Proximity-based danger logic.

The rail gauge is used as a ruler. The segmentation model gives the track (both rails and
the area between them). At every point of the track we measure its local width in pixels;
that width is `gauge + rail heads` metres in the real world, which yields a local
pixels-per-metre scale that already accounts for perspective. The distance of a person to
the track is the pixel distance from their foot point to the nearest track pixel, divided
by the scale measured at that track pixel.

Closer to the rails means a higher danger level:
    distance <= critical_m  -> critical
    distance <= warning_m   -> warning
    otherwise               -> safe
    no track visible        -> unknown (proximity cannot be computed)
"""
from __future__ import annotations

import math
from dataclasses import dataclass

import cv2
import numpy as np

from config import RAIL_HEADS_M, Settings
from rails import RailMask

LEVEL_RANK = {"unknown": 0, "safe": 1, "warning": 2, "critical": 3}

_RADII = (2, 3, 5, 8, 12, 18, 27, 40, 60, 90, 135, 200, 300)
_MIN_TRACK_FRACTION = 0.0012   # below this share of the image, the track is "not visible"
_MIN_COMPONENT_FRACTION = 0.0003
_THIN_TRACK_PX = 3.0           # narrower than this, the scale is only approximate
MAX_DISTANCE_M = 99.9          # distances are capped here; the dashboard shows "> 50 m"


@dataclass
class ProximityField:
    available: bool
    coverage: float                      # share of the image covered by track
    track: np.ndarray | None = None      # bool (h, w)
    dist_m: np.ndarray | None = None     # float32 (h, w); 0 on the track
    width_px: np.ndarray | None = None   # float32 (h, w); local track width at the nearest track pixel
    near_x: np.ndarray | None = None     # int32 (h, w); nearest track pixel
    near_y: np.ndarray | None = None

    @property
    def shape(self) -> tuple[int, int]:
        return self.track.shape if self.track is not None else (0, 0)


def _local_half_width(d_in: np.ndarray, track: np.ndarray) -> np.ndarray:
    """Half-width of the track at every track pixel.

    `d_in` (distance to the track edge) peaks on the centre line, where it equals the
    half-width. For each pixel we take the peak inside the smallest window that is
    comfortably larger than the peak itself, so the value comes from the pixel's own
    cross-section and not from a wider part of the track closer to the camera.
    """
    half = np.zeros_like(d_in)
    todo = track.copy()
    peak = d_in
    for r in _RADII:
        k = 2 * r + 1
        peak = cv2.dilate(d_in, np.ones((k, k), np.uint8))
        ok = todo & (peak <= 0.75 * r)
        half[ok] = peak[ok]
        todo &= ~ok
        if not todo.any():
            break
    half[todo] = peak[todo]
    return half


def _row_scale(half: np.ndarray, d_in: np.ndarray, track: np.ndarray) -> tuple[float, float] | None:
    """Fit track width (px) as a linear function of the image row: width = a * y + b.

    On flat ground the apparent width of the track shrinks linearly towards the horizon,
    so this line tells how fast the scale changes from one row to the next. Returns None
    when the track does not span enough rows for a trustworthy fit.
    """
    h = track.shape[0]
    core = track & (d_in >= 0.6 * half) & (half >= 1.5)
    rows = np.nonzero(core.any(axis=1))[0]
    if len(rows) < 12 or rows.max() - rows.min() < 0.08 * h:
        return None
    y = rows.astype(np.float64)
    width = np.array([np.median(2.0 * half[r, core[r]] - 1.0) for r in rows])
    weight = np.ones_like(y)
    a = b = 0.0
    for _ in range(6):   # iteratively reweighted least squares: switches and curves are outliers
        a, b = np.polyfit(y, width, 1, w=weight)
        residual = np.abs(width - (a * y + b))
        spread = 1.4826 * np.median(residual) + 1e-6
        weight = 1.0 / np.maximum(1.0, residual / (2.0 * spread))
    if a <= 1e-4:
        return None
    return float(a), float(b)


def build_field(rail: RailMask, settings: Settings) -> ProximityField:
    h, w = rail.height, rail.width
    track = rail.track.astype(np.uint8)

    # Keep only real track: a blob must be big enough and contain the area between the
    # rails. Thin rail-like objects (fences, kerbs, cables) fail the second test.
    n, labels, stats, _ = cv2.connectedComponentsWithStats(track, connectivity=8)
    min_area = max(20, int(_MIN_COMPONENT_FRACTION * h * w))
    between_area = np.bincount(labels[rail.between], minlength=n)
    keep = np.zeros(n, dtype=bool)
    keep[1:] = (stats[1:, cv2.CC_STAT_AREA] >= min_area) & (
        between_area[1:] >= 0.15 * stats[1:, cv2.CC_STAT_AREA]
    )
    track = keep[labels].astype(np.uint8)

    coverage = float(track.mean())
    if coverage < _MIN_TRACK_FRACTION:
        return ProximityField(available=False, coverage=coverage)

    track_b = track > 0
    d_in = cv2.distanceTransform(track, cv2.DIST_L2, 5)
    half = _local_half_width(d_in, track_b)

    # Distance from every pixel to the nearest track pixel, and which pixel that is.
    d_out, lab = cv2.distanceTransformWithLabels(
        (1 - track).astype(np.uint8), cv2.DIST_L2, 5, labelType=cv2.DIST_LABEL_PIXEL
    )
    ys, xs = np.nonzero(track_b)
    size = int(lab.max()) + 1
    lut_x = np.zeros(size, np.int32)
    lut_y = np.zeros(size, np.int32)
    lut_x[lab[ys, xs]] = xs
    lut_y[lab[ys, xs]] = ys
    near_x, near_y = lut_x[lab], lut_y[lab]

    # A band of n pixels has a centre-line distance of (n + 1) / 2.
    width_px = np.maximum(2.0 * half[near_y, near_x] - 1.0, 1.0)
    px_per_m = width_px / (settings.gauge_m + RAIL_HEADS_M)

    # Perspective correction for points that lie higher in the image than their nearest
    # track point (i.e. farther away, or above the horizon): there one pixel covers more
    # ground, so the scale is reduced by the ratio of the fitted widths of the two rows.
    fit = _row_scale(half, d_in, track_b)
    if fit is not None:
        a, b = fit
        row = np.arange(h, dtype=np.float32)[:, None]
        own = np.maximum(a * row + b, 0.0)
        ref = a * near_y.astype(np.float32) + b
        ratio = np.where((near_y - row > 1) & (ref > 0.5), np.clip(own / np.maximum(ref, 0.5), 0.0, 1.0), 1.0)
        px_per_m = px_per_m * ratio

    dist_m = np.minimum(d_out / np.maximum(px_per_m, 1e-4), MAX_DISTANCE_M).astype(np.float32)
    dist_m[track_b] = 0.0

    return ProximityField(
        available=True, coverage=coverage, track=track_b, dist_m=dist_m,
        width_px=width_px.astype(np.float32), near_x=near_x, near_y=near_y,
    )


@dataclass
class Proximity:
    distance_m: float | None
    foot: tuple[float, float]                 # image coordinates
    nearest: tuple[float, float] | None       # nearest track point, image coordinates
    on_track: bool
    approximate: bool


def measure(field: ProximityField, box: tuple[float, float, float, float],
            image_w: int, image_h: int) -> Proximity:
    """Distance from the ground contact of a bounding box to the nearest track."""
    x1, y1, x2, y2 = box
    foot = ((x1 + x2) / 2.0, y2)
    if not field.available:
        return Proximity(None, foot, None, False, False)

    mh, mw = field.shape
    sx, sy = mw / image_w, mh / image_h
    fy = int(min(max(round(y2 * sy) - 1, 0), mh - 1))
    # Sample the central half of the box's bottom edge: this is where the feet are.
    cx, half_w = (x1 + x2) / 2.0, (x2 - x1) / 4.0
    xs = np.unique(np.clip(np.round(np.linspace(cx - half_w, cx + half_w, 9) * sx).astype(int), 0, mw - 1))
    d = field.dist_m[fy, xs]
    i = int(np.argmin(d))
    fx = int(xs[i])
    distance = float(d[i])

    nearest = ((field.near_x[fy, fx] + 0.5) / sx, (field.near_y[fy, fx] + 0.5) / sy)
    foot = ((fx + 0.5) / sx, y2)
    return Proximity(
        distance_m=distance,
        foot=foot,
        nearest=nearest,
        on_track=distance < 0.05,
        approximate=bool(field.width_px[fy, fx] < _THIN_TRACK_PX),
    )


def classify(distance_m: float | None, settings: Settings) -> str:
    if distance_m is None:
        return "unknown"
    if distance_m <= settings.critical_m:
        return "critical"
    if distance_m <= settings.warning_m:
        return "warning"
    return "safe"


def risk_score(distance_m: float | None, settings: Settings) -> int | None:
    """Continuous 0-100 risk: 100 on the track, 75 at the critical limit, 40 at the warning limit."""
    if distance_m is None:
        return None
    c, w = settings.critical_m, settings.warning_m
    if distance_m <= 0:
        score = 100.0
    elif distance_m <= c:
        score = 100.0 - 25.0 * (distance_m / c)
    elif distance_m <= w:
        score = 75.0 - 35.0 * ((distance_m - c) / (w - c))
    else:
        score = 40.0 * math.exp(-(distance_m - w) / max(w, 0.1))
    return int(round(max(0.0, min(100.0, score))))


def overall_level(levels: list[str]) -> str:
    """Scene status: 'clear' when nothing was detected, else the worst detection level."""
    if not levels:
        return "clear"
    return max(levels, key=lambda lv: LEVEL_RANK[lv])
