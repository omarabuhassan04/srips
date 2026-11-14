"""Draws the annotated result image: danger zones on the ground, boxes and distance labels.

Labels on the image are language-neutral ("P1 0.8 m"); the dashboard explains them in
Arabic or English next to the picture.
"""
from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageDraw, ImageFont

from config import OUTPUT_LONG_SIDE, Settings
from danger import ProximityField

# BGR
COLORS = {
    "critical": (68, 68, 239),
    "warning": (11, 158, 245),
    "safe": (153, 211, 52),
    "unknown": (163, 147, 133),
}
_FONT_CANDIDATES = (
    "C:/Windows/Fonts/segoeuib.ttf", "C:/Windows/Fonts/arialbd.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    "/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf",
)


def _font(size: int) -> ImageFont.ImageFont:
    for path in _FONT_CANDIDATES:
        if Path(path).exists():
            try:
                return ImageFont.truetype(path, size)
            except OSError:
                continue
    return ImageFont.load_default()


def resize_for_output(bgr: np.ndarray) -> tuple[np.ndarray, float]:
    h, w = bgr.shape[:2]
    scale = min(1.0, OUTPUT_LONG_SIDE / max(h, w))
    if scale < 1.0:
        bgr = cv2.resize(bgr, (int(round(w * scale)), int(round(h * scale))), interpolation=cv2.INTER_AREA)
    return bgr, scale


def _tint(img: np.ndarray, mask: np.ndarray, color: tuple[int, int, int], alpha: float) -> None:
    if mask.any():
        img[mask] = (img[mask] * (1 - alpha) + np.array(color, np.float32) * alpha).astype(np.uint8)


def _outline(img: np.ndarray, mask: np.ndarray, color: tuple[int, int, int], thickness: int) -> None:
    contours, _ = cv2.findContours(mask.astype(np.uint8), cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    cv2.drawContours(img, contours, -1, color, thickness, cv2.LINE_AA)


def draw_zones(img: np.ndarray, field: ProximityField, settings: Settings) -> None:
    if not field.available:
        return
    h, w = img.shape[:2]
    dist = cv2.resize(field.dist_m, (w, h), interpolation=cv2.INTER_LINEAR)
    track = cv2.resize(field.track.astype(np.uint8), (w, h), interpolation=cv2.INTER_LINEAR) > 0
    critical = (dist <= settings.critical_m) & ~track
    warning = (dist <= settings.warning_m) & ~critical & ~track

    _tint(img, warning, COLORS["warning"], 0.20)
    _tint(img, critical, COLORS["critical"], 0.26)
    _tint(img, track, COLORS["critical"], 0.42)
    line = max(1, round(max(h, w) / 960))
    _outline(img, warning | critical | track, COLORS["warning"], line)
    _outline(img, critical | track, COLORS["critical"], line)


def draw_detections(img: np.ndarray, detections: list[dict], scale: float) -> np.ndarray:
    h, w = img.shape[:2]
    unit = max(h, w) / 960.0
    thick = max(2, round(2.2 * unit))

    for det in detections:
        color = COLORS[det["level"]]
        x1, y1, x2, y2 = (int(round(v * scale)) for v in det["bbox"])
        if det.get("nearest") and det["level"] in ("critical", "warning") and not det["on_track"]:
            fx, fy = (int(round(v * scale)) for v in det["foot"])
            nx, ny = (int(round(v * scale)) for v in det["nearest"])
            cv2.line(img, (fx, fy), (nx, ny), (255, 255, 255), max(1, thick // 2 + 1), cv2.LINE_AA)
            cv2.line(img, (fx, fy), (nx, ny), color, max(1, thick // 2), cv2.LINE_AA)
            cv2.circle(img, (nx, ny), thick + 1, color, -1, cv2.LINE_AA)
        cv2.rectangle(img, (x1, y1), (x2, y2), (20, 20, 20), thick + 2, cv2.LINE_AA)
        cv2.rectangle(img, (x1, y1), (x2, y2), color, thick, cv2.LINE_AA)

    pil = Image.fromarray(cv2.cvtColor(img, cv2.COLOR_BGR2RGB))
    draw = ImageDraw.Draw(pil)
    font = _font(max(13, round(15 * unit)))
    pad = max(3, round(4 * unit))
    for det in detections:
        color = COLORS[det["level"]][::-1]
        x1, y1, _, _ = (int(round(v * scale)) for v in det["bbox"])
        if det["distance_m"] is None:
            text = f'{det["id"]}  ?'
        else:
            approx = "~" if det["approximate"] else ""
            text = f'{det["id"]}  {approx}{det["distance_m"]:.1f} m' if det["distance_m"] < 50 else f'{det["id"]}  >50 m'
        left, top, right, bottom = draw.textbbox((0, 0), text, font=font)
        tw, th = right - left, bottom - top
        bx = min(max(0, x1 - thick // 2), max(0, w - tw - 2 * pad))
        by = y1 - th - 2 * pad - thick
        if by < 0:
            by = y1 + thick
        draw.rectangle((bx, by, bx + tw + 2 * pad, by + th + 2 * pad), fill=color)
        text_color = (17, 17, 17) if det["level"] in ("warning", "safe", "unknown") else (255, 255, 255)
        draw.text((bx + pad - left, by + pad - top), text, font=font, fill=text_color)
    return cv2.cvtColor(np.asarray(pil), cv2.COLOR_RGB2BGR)


def render(bgr: np.ndarray, field: ProximityField, detections: list[dict],
           settings: Settings) -> tuple[np.ndarray, np.ndarray]:
    """Return (annotated, preview) images, both resized for the dashboard."""
    preview, scale = resize_for_output(bgr)
    annotated = preview.copy()
    draw_zones(annotated, field, settings)
    annotated = draw_detections(annotated, detections, scale)
    return annotated, preview
