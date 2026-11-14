"""Person / animal detection with a pretrained YOLO model, with optional tiled inference."""
from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path

import numpy as np

from config import ANIMAL_CLASSES, PERSON_CLASSES

FULL_IMGSZ = 1280      # whole-frame pass
TILE_SIZE = 1536       # tile edge in source pixels
TILE_IMGSZ = 1024      # tile inference size
TILE_OVERLAP = 0.2
TILE_MIN_SIDE = 1700   # only tile images larger than this


@dataclass
class Box:
    x1: float
    y1: float
    x2: float
    y2: float
    conf: float
    cls: int
    cut: bool = False   # truncated by an inner tile border

    @property
    def category(self) -> str:
        return "person" if self.cls in PERSON_CLASSES else "animal"

    @property
    def label(self) -> str:
        return PERSON_CLASSES.get(self.cls) or ANIMAL_CLASSES.get(self.cls, "animal")

    @property
    def area(self) -> float:
        return max(0.0, self.x2 - self.x1) * max(0.0, self.y2 - self.y1)


def _starts(length: int, size: int, overlap: float) -> list[int]:
    if length <= size:
        return [0]
    step = max(1, int(size * (1 - overlap)))
    starts = list(range(0, length - size, step))
    starts.append(length - size)
    return starts


def _tiles(w: int, h: int) -> list[tuple[int, int, int, int]]:
    return [
        (x, y, min(x + TILE_SIZE, w), min(y + TILE_SIZE, h))
        for y in _starts(h, TILE_SIZE, TILE_OVERLAP)
        for x in _starts(w, TILE_SIZE, TILE_OVERLAP)
    ]


def _overlap(a: Box, b: Box) -> tuple[float, float]:
    """Return (IoU, intersection over the smaller box)."""
    iw = min(a.x2, b.x2) - max(a.x1, b.x1)
    ih = min(a.y2, b.y2) - max(a.y1, b.y1)
    if iw <= 0 or ih <= 0:
        return 0.0, 0.0
    inter = iw * ih
    union = a.area + b.area - inter
    smaller = min(a.area, b.area)
    return (inter / union if union > 0 else 0.0), (inter / smaller if smaller > 0 else 0.0)


def merge_boxes(boxes: list[Box]) -> list[Box]:
    """Greedy merge of duplicates coming from overlapping tiles and the full-frame pass.

    Duplicates (IoU > 0.55) are suppressed. A box truncated by a tile border that lies
    mostly inside another box of the same category is merged into it (union), so a person
    split across two tiles ends up as one box with the correct foot position.
    """
    kept: list[Box] = []
    for box in sorted(boxes, key=lambda b: b.conf, reverse=True):
        merged = False
        for k in kept:
            if k.category != box.category:
                continue
            iou, ios = _overlap(k, box)
            if ios > 0.6 and (k.cut or box.cut):
                # Checked first: a truncated box must never win over the complete one.
                k.x1, k.y1 = min(k.x1, box.x1), min(k.y1, box.y1)
                k.x2, k.y2 = max(k.x2, box.x2), max(k.y2, box.y2)
                k.cut = k.cut and box.cut
                merged = True
            elif iou > 0.55:
                merged = True
            if merged:
                break
        if not merged:
            kept.append(box)
    return kept


class ObjectDetector:
    def __init__(self, weights: Path, device: str = "cpu") -> None:
        if not Path(weights).exists():
            raise FileNotFoundError(f"YOLO weights not found: {weights}")
        from ultralytics import YOLO

        self.model = YOLO(str(weights))
        self.device = device
        self.name = Path(weights).stem

    def _predict(self, bgr: np.ndarray, conf: float, classes: list[int], imgsz: int) -> list[Box]:
        result = self.model.predict(
            source=bgr, imgsz=imgsz, conf=conf, iou=0.6, classes=classes,
            device=self.device, verbose=False, max_det=300,
        )[0]
        if result.boxes is None or len(result.boxes) == 0:
            return []
        xyxy = result.boxes.xyxy.cpu().numpy()
        confs = result.boxes.conf.cpu().numpy()
        clss = result.boxes.cls.cpu().numpy().astype(int)
        return [Box(*map(float, b), float(c), int(k)) for b, c, k in zip(xyxy, confs, clss)]

    def detect(self, bgr: np.ndarray, conf: float, animals: bool, tiled: bool) -> list[Box]:
        h, w = bgr.shape[:2]
        classes = list(PERSON_CLASSES) + (list(ANIMAL_CLASSES) if animals else [])
        boxes = self._predict(bgr, conf, classes, FULL_IMGSZ)

        if tiled and max(h, w) > TILE_MIN_SIDE:
            edge = 3.0
            for x0, y0, x1, y1 in _tiles(w, h):
                tw, th = x1 - x0, y1 - y0
                for b in self._predict(np.ascontiguousarray(bgr[y0:y1, x0:x1]), conf, classes, TILE_IMGSZ):
                    b.cut = (
                        (b.x1 <= edge and x0 > 0) or (b.y1 <= edge and y0 > 0)
                        or (b.x2 >= tw - edge and x1 < w) or (b.y2 >= th - edge and y1 < h)
                    )
                    b.x1 += x0; b.x2 += x0; b.y1 += y0; b.y2 += y0
                    boxes.append(b)

        boxes = merge_boxes(boxes)
        # Drop degenerate slivers.
        return [b for b in boxes if (b.x2 - b.x1) >= 4 and (b.y2 - b.y1) >= 6]
