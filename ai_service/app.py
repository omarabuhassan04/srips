"""Railway Guard AI service (FastAPI).

Runs on the loopback interface only; the PHP dashboard is its single client.

    GET  /health   -> service and model status
    POST /analyze  -> multipart form: file=<image>, settings=<json>  -> analysis result
"""
from __future__ import annotations

import base64
import json
import logging
import time
from contextlib import asynccontextmanager
from typing import Any

import cv2
import numpy as np
import torch
from fastapi import FastAPI, File, Form, UploadFile
from fastapi.responses import JSONResponse

import config
from config import Settings
from pipeline import Analyzer

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
log = logging.getLogger("railway-guard")

state: dict[str, Any] = {"analyzer": None, "error": None, "started": time.time()}


@asynccontextmanager
async def lifespan(_: FastAPI):
    try:
        t = time.perf_counter()
        analyzer = Analyzer()
        analyzer.warm_up()
        state["analyzer"] = analyzer
        log.info("Models loaded and warmed up in %.1fs (device=%s)", time.perf_counter() - t, config.DEVICE)
    except Exception as exc:  # keep the service up so /health can report what is wrong
        state["error"] = f"{type(exc).__name__}: {exc}"
        log.exception("Model loading failed")
    yield


app = FastAPI(title="Railway Guard AI", version="1.0.0", lifespan=lifespan, docs_url=None, redoc_url=None)


def _error(status: int, code: str, message: str) -> JSONResponse:
    return JSONResponse(status_code=status, content={"ok": False, "error": code, "message": message})


def _jpeg_b64(bgr: np.ndarray) -> str:
    ok, buf = cv2.imencode(".jpg", bgr, [cv2.IMWRITE_JPEG_QUALITY, config.JPEG_QUALITY])
    if not ok:
        raise RuntimeError("JPEG encoding failed")
    return base64.b64encode(buf.tobytes()).decode("ascii")


@app.get("/health")
def health() -> dict[str, Any]:
    analyzer = state["analyzer"]
    return {
        "ok": analyzer is not None,
        "status": "ready" if analyzer else "error",
        "error": state["error"],
        "device": config.DEVICE,
        "detector": analyzer.detector.name if analyzer else None,
        "rail_model": "mask2former-swin-tiny-railsem19" if analyzer else None,
        "torch": torch.__version__,
        "uptime_s": round(time.time() - state["started"]),
        "defaults": Settings().to_dict(),
    }


@app.post("/analyze")
def analyze(file: UploadFile = File(...), settings: str = Form("{}")) -> JSONResponse:
    analyzer: Analyzer | None = state["analyzer"]
    if analyzer is None:
        return _error(503, "models_unavailable", state["error"] or "Models are not loaded")

    data = file.file.read(config.MAX_UPLOAD_BYTES + 1)
    if not data:
        return _error(400, "empty_file", "The uploaded file is empty")
    if len(data) > config.MAX_UPLOAD_BYTES:
        return _error(413, "file_too_large", "The image exceeds the size limit")

    try:
        parsed = json.loads(settings) if settings else {}
        if not isinstance(parsed, dict):
            parsed = {}
    except json.JSONDecodeError:
        return _error(400, "bad_settings", "settings must be a JSON object")
    cfg = Settings.from_dict(parsed)

    bgr = cv2.imdecode(np.frombuffer(data, np.uint8), cv2.IMREAD_COLOR)
    if bgr is None or bgr.ndim != 3 or bgr.shape[0] < 32 or bgr.shape[1] < 32:
        return _error(400, "invalid_image", "The file is not a readable image")
    if bgr.shape[0] * bgr.shape[1] > config.MAX_PIXELS:
        return _error(413, "image_too_large", "The image has too many pixels")

    try:
        result = analyzer.analyze(bgr, cfg)
    except Exception as exc:
        log.exception("Analysis failed")
        return _error(500, "analysis_failed", f"{type(exc).__name__}: {exc}")

    result["annotated_jpeg"] = _jpeg_b64(result.pop("_annotated"))
    result["preview_jpeg"] = _jpeg_b64(result.pop("_preview"))
    log.info(
        "analyzed %sx%s level=%s detections=%d total=%dms",
        result["image"]["width"], result["image"]["height"], result["overall"]["level"],
        len(result["detections"]), result["timing_ms"]["total"],
    )
    return JSONResponse(content=result)


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(app, host=config.HOST, port=config.PORT, log_level="info")
