#!/usr/bin/env python3
"""
Face embedding using LBP histogram on Haar-detected face crop.

Why LBP instead of MediaPipe landmarks:
- MediaPipe FaceMesh measures face GEOMETRY (shape of facial structure).
  Two different people with similar face shapes → nearly identical landmark vectors.
- LBP captures face TEXTURE (unique skin patterns, pores, hair, eye detail).
  Even twins have measurably different texture signatures.

Pipeline:
  1. Detect face bounding box (Haar cascade — fast, no network call)
  2. Crop face + margin, resize to 80x80 grayscale
  3. CLAHE normalization (handles lighting variation)
  4. Compute LBP over 4×4 spatial grid → 16 cells × 256 bins = 4096-dim histogram
  5. L2-normalize → unit vector (euclidean distance in PHP works correctly)

Input:  --image /absolute/path/to/image.jpg
Output: {"status":"success","embedding":[...],"dim":4096}
"""

import argparse
import json
import os
import sys


def fast_lbp(gray):
    """8-neighbor radius-1 LBP → returns uint8 image of LBP codes."""
    import numpy as np
    center = gray[1:-1, 1:-1].astype(np.int32)
    neighbors = [
        gray[0:-2, 0:-2], gray[0:-2, 1:-1], gray[0:-2, 2:],
        gray[1:-1, 2:],
        gray[2:,   2:],   gray[2:,   1:-1], gray[2:,   0:-2],
        gray[1:-1, 0:-2],
    ]
    lbp = sum(((n.astype(np.int32) >= center) << i) for i, n in enumerate(neighbors))
    return lbp.astype('uint8')


def detect_face_haar(image, gray, cascade):
    """Return (x,y,w,h) of the largest detected face, or None."""
    for params in [
        dict(scaleFactor=1.05, minNeighbors=4, minSize=(60, 60)),
        dict(scaleFactor=1.1,  minNeighbors=3, minSize=(40, 40)),
        dict(scaleFactor=1.2,  minNeighbors=2, minSize=(30, 30)),
    ]:
        faces = cascade.detectMultiScale(gray, **params)
        if len(faces) > 0:
            return max(faces, key=lambda f: f[2] * f[3])
    return None


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--image", required=True)
    args = parser.parse_args()

    if not os.path.isfile(args.image):
        print(json.dumps({"status": "error", "message": "Image not found"}))
        return 0

    try:
        import cv2
        import numpy as np
    except ImportError as e:
        print(json.dumps({"status": "error", "message": f"Missing: {e}"}))
        return 0

    image = cv2.imread(args.image)
    if image is None:
        print(json.dumps({"status": "error", "message": "Cannot read image"}))
        return 0

    gray_full = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)

    # ── Face detection ───────────────────────────────────────────────────
    cascade_path = os.path.join(
        os.path.dirname(cv2.__file__), "data", "haarcascade_frontalface_default.xml"
    )
    if not os.path.isfile(cascade_path):
        print(json.dumps({"status": "error", "message": "Haar cascade not found"}))
        return 0

    cascade = cv2.CascadeClassifier(cascade_path)
    face = detect_face_haar(image, gray_full, cascade)

    if face is None:
        # Last resort: treat entire image as face region
        # (happens when camera fills frame with just the face)
        h_img, w_img = gray_full.shape
        if h_img > 0 and w_img > 0:
            face = (0, 0, w_img, h_img)
        else:
            print(json.dumps({"status": "error", "message": "No face detected"}))
            return 0

    x, y, w, h = face

    # Add 15% margin for forehead / chin
    margin_x = int(w * 0.15)
    margin_y = int(h * 0.20)
    H, W = gray_full.shape
    x1 = max(0, x - margin_x)
    y1 = max(0, y - margin_y)
    x2 = min(W, x + w + margin_x)
    y2 = min(H, y + h + margin_y)

    crop = gray_full[y1:y2, x1:x2]
    if crop.size == 0:
        print(json.dumps({"status": "error", "message": "Empty face crop"}))
        return 0

    # ── Preprocessing ────────────────────────────────────────────────────
    face_img = cv2.resize(crop, (80, 80), interpolation=cv2.INTER_AREA)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(4, 4))
    face_img = clahe.apply(face_img)

    # ── LBP histogram over 4×4 spatial grid ─────────────────────────────
    lbp = fast_lbp(face_img)          # (78×78) LBP codes

    GRID = 4
    ch = lbp.shape[0] // GRID
    cw = lbp.shape[1] // GRID

    hists = []
    for r in range(GRID):
        for c in range(GRID):
            cell = lbp[r * ch:(r + 1) * ch, c * cw:(c + 1) * cw]
            hist = cv2.calcHist([cell], [0], None, [256], [0, 256]).flatten()
            # Per-cell L1 normalize (probability distribution)
            s = hist.sum()
            if s > 0:
                hist = hist / s
            hists.append(hist)

    embedding = np.concatenate(hists)   # 4096-dim

    # Global L2 normalize → euclidean distance in PHP is valid
    l2 = np.linalg.norm(embedding)
    if l2 > 1e-8:
        embedding = embedding / l2

    print(json.dumps({
        "status": "success",
        "embedding": embedding.tolist(),
        "dim": int(len(embedding)),
    }))
    return 0


if __name__ == "__main__":
    sys.exit(main())
