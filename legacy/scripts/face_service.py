#!/usr/bin/env python3
"""
Face Recognition Service using MediaPipe (no dlib required)
Provides FastAPI endpoints for face embedding extraction
"""
import base64
import io
import os
import logging
from typing import Optional, Tuple
import cv2
import numpy as np
from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from pydantic import BaseModel
from PIL import Image
import mediapipe as mp

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# Initialize FastAPI app
app = FastAPI(title="QLBA Face Service (MediaPipe)")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://localhost", "http://127.0.0.1", "http://localhost:80", "http://127.0.0.1:80"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

# MediaPipe Face Detection
mp_face_detection = mp.solutions.face_detection

# MediaPipe Face Mesh (for landmarks)
mp_face_mesh = mp.solutions.face_mesh

# Configuration
MAX_WIDTH = int(os.getenv("FACE_MAX_WIDTH", "640"))
FACE_DETECTION_CONFIDENCE = float(os.getenv("FACE_DETECTION_CONFIDENCE", "0.10"))

class EmbedRequest(BaseModel):
    image_base64: str


def _load_image_from_data_url(data_url: str) -> Optional[np.ndarray]:
    """Load image from base64 data URL"""
    if not data_url.startswith("data:image"):
        return None
    try:
        header, b64data = data_url.split(",", 1)
        raw = base64.b64decode(b64data)
    except Exception:
        return None

    try:
        image = Image.open(io.BytesIO(raw)).convert("RGB")
    except Exception:
        return None

    return cv2.cvtColor(np.array(image), cv2.COLOR_RGB2BGR)


def _preprocess_image(img_bgr: np.ndarray) -> np.ndarray:
    """Preprocess image for better face detection"""
    h, w = img_bgr.shape[:2]
    if w > MAX_WIDTH:
        scale = MAX_WIDTH / float(w)
        img_bgr = cv2.resize(img_bgr, (int(w * scale), int(h * scale)), interpolation=cv2.INTER_AREA)

    # Enhance contrast (CLAHE on L channel)
    lab = cv2.cvtColor(img_bgr, cv2.COLOR_BGR2LAB)
    l, a, b = cv2.split(lab)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    l = clahe.apply(l)
    lab = cv2.merge((l, a, b))
    return cv2.cvtColor(lab, cv2.COLOR_LAB2BGR)


def _extract_face_embedding(rgb: np.ndarray) -> Tuple[Optional[list], Optional[float], Optional[dict]]:
    """
    Extract face embedding using MediaPipe Face Detection.
    Returns: (embedding_vector, confidence, metadata) or (None, None, None) if no face found.

    metadata contains the detected face bounding box, center point, area ratio,
    and image size so the UI can tell whether the face is too far or off-center.
    """
    try:
        with mp_face_detection.FaceDetection(
            model_selection=1,
            min_detection_confidence=FACE_DETECTION_CONFIDENCE
        ) as face_detection:
            detection_results = face_detection.process(rgb)

        if not detection_results.detections:
            return None, None, None

        h, w = rgb.shape[:2]
        largest_face = None
        largest_area = 0.0
        confidence = 0.0

        for detection in detection_results.detections:
            bbox = detection.location_data.bounding_box
            area = float(bbox.width * bbox.height)
            if area > largest_area:
                largest_area = area
                largest_face = detection
                confidence = float(detection.score[0])

        if largest_face is None:
            return None, None, None

        bbox = largest_face.location_data.bounding_box
        x1 = int(bbox.xmin * w)
        y1 = int(bbox.ymin * h)
        x2 = int((bbox.xmin + bbox.width) * w)
        y2 = int((bbox.ymin + bbox.height) * h)

        x1 = max(0, x1)
        y1 = max(0, y1)
        x2 = min(w, x2)
        y2 = min(h, y2)

        if x2 <= x1 or y2 <= y1:
            return None, None, None

        face_img = rgb[y1:y2, x1:x2]
        face_resized = cv2.resize(face_img, (128, 128))

        embedding = []
        for channel in range(3):
            hist = cv2.calcHist([face_resized], [channel], None, [32], [0, 256])
            embedding.extend(hist.flatten().tolist()[:32])

        gray = cv2.cvtColor(face_resized, cv2.COLOR_RGB2GRAY)
        gray_hist = cv2.calcHist([gray], [0], None, [32], [0, 256])
        embedding.extend(gray_hist.flatten().tolist()[:32])
        embedding.append(float(np.var(gray)) / 10000.0)

        embedding = np.array(embedding[:128], dtype=np.float32)
        if len(embedding) < 128:
            embedding = np.pad(embedding, (0, 128 - len(embedding)), mode='constant')

        norm = np.linalg.norm(embedding)
        if norm > 0:
            embedding = embedding / norm

        face_width = float(x2 - x1)
        face_height = float(y2 - y1)
        metadata = {
            "bbox": {
                "x1": x1,
                "y1": y1,
                "x2": x2,
                "y2": y2,
                "width": face_width,
                "height": face_height,
            },
            "center": {
                "x": ((x1 + x2) / 2.0) / float(w),
                "y": ((y1 + y2) / 2.0) / float(h),
            },
            "area_ratio": (face_width * face_height) / float(w * h),
            "image_size": {"width": w, "height": h},
        }

        return embedding.tolist(), confidence, metadata

    except Exception as e:
        logger.error(f"Error extracting face embedding: {e}")
        return None, None, None


@app.get("/health")
def health():
    """Health check endpoint"""
    return {"status": "ok"}


@app.post("/embed")
def embed_face(payload: EmbedRequest):
    """Extract face embedding from image"""
    img = _load_image_from_data_url(payload.image_base64)
    if img is None:
        return JSONResponse(status_code=400, content={"status": "error", "message": "Invalid image data"})

    img = _preprocess_image(img)
    rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)

    try:
        embedding, confidence, metadata = _extract_face_embedding(rgb)
        
        if embedding is None:
            return JSONResponse(status_code=422, content={"status": "error", "message": "No face detected"})

        return { 
            "status": "success",
            "embedding": embedding,
            "confidence": confidence,
            "face": metadata,
        }
    except Exception as exc:
        logger.error(f"Error: {exc}")
        return JSONResponse(status_code=500, content={"status": "error", "message": str(exc)})


if __name__ == "__main__":
    import uvicorn

    host = os.getenv("FACE_SERVICE_HOST", "0.0.0.0")
    port = int(os.getenv("FACE_SERVICE_PORT", "8001"))
    logger.info(f"Starting Face Service on http://{host}:{port}")
    uvicorn.run(app, host=host, port=port)
