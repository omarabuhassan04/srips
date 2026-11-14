"""Automatic rail-track localisation with a Mask2Former model fine-tuned on RailSem19."""
from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path

import cv2
import numpy as np
import torch
from transformers import Mask2FormerForUniversalSegmentation

_MEAN = np.array([0.485, 0.456, 0.406], dtype=np.float32)
_STD = np.array([0.229, 0.224, 0.225], dtype=np.float32)


@dataclass
class RailMask:
    """Segmentation result at the model's working resolution."""

    track: np.ndarray      # bool (h, w): the rails plus the area between them
    between: np.ndarray    # bool (h, w): only the area between the rails
    trackbed: np.ndarray   # bool (h, w): ballast bed around the track
    height: int
    width: int


class RailSegmenter:
    def __init__(self, model_dir: Path, device: str = "cpu") -> None:
        if not (Path(model_dir) / "model.safetensors").exists():
            raise FileNotFoundError(f"Rail model not found in {model_dir}")
        self.device = torch.device(device)
        self.model = (
            Mask2FormerForUniversalSegmentation.from_pretrained(str(model_dir), local_files_only=True)
            .to(self.device)
            .eval()
        )
        labels = {int(k): str(v).lower() for k, v in self.model.config.id2label.items()}
        self.rail_ids = [i for i, n in labels.items() if "rail_raised" in n or "rail_embedded" in n]
        self.track_ids = [i for i, n in labels.items() if "rail_track" in n or "tram_track" in n]
        self.bed_ids = [i for i, n in labels.items() if "trackbed" in n]
        if not self.rail_ids or not self.track_ids:
            raise RuntimeError(f"Rail model has no rail/track classes: {labels}")

    @torch.inference_mode()
    def segment(self, bgr: np.ndarray, long_side: int = 640) -> RailMask:
        h, w = bgr.shape[:2]
        scale = long_side / max(h, w)
        nw = max(32, int(round(w * scale / 32)) * 32)
        nh = max(32, int(round(h * scale / 32)) * 32)
        rgb = cv2.resize(bgr, (nw, nh), interpolation=cv2.INTER_AREA)[:, :, ::-1]
        x = (rgb.astype(np.float32) / 255.0 - _MEAN) / _STD
        x = torch.from_numpy(np.ascontiguousarray(x.transpose(2, 0, 1))[None]).to(self.device)

        out = self.model(pixel_values=x)
        cls = out.class_queries_logits.softmax(dim=-1)[..., :-1]   # drop the "no object" class
        masks = out.masks_queries_logits.sigmoid()
        sem = torch.einsum("bqc,bqhw->bchw", cls, masks)
        sem = torch.nn.functional.interpolate(sem, size=(nh, nw), mode="bilinear", align_corners=False)
        classes = sem.argmax(dim=1)[0].cpu().numpy()

        track = np.isin(classes, self.rail_ids + self.track_ids)
        # Close the thin gaps the model sometimes leaves between a rail and the track area.
        track = cv2.morphologyEx(track.astype(np.uint8), cv2.MORPH_CLOSE, np.ones((3, 3), np.uint8)) > 0
        between = np.isin(classes, self.track_ids)
        trackbed = np.isin(classes, self.bed_ids)
        return RailMask(track=track, between=between, trackbed=trackbed, height=nh, width=nw)
