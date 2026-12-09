#!/usr/bin/env python3
import argparse
import json
import os
import sys

import cv2


def detect_faces(image_path: str):
    image = cv2.imread(image_path)
    if image is None:
        return {
            "status": "error",
            "message": "Unable to read image",
        }

    gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
    gray = cv2.equalizeHist(gray)

    cascade_candidates = [
        os.path.join(cv2.data.haarcascades, "haarcascade_frontalface_alt.xml"),
        os.path.join(cv2.data.haarcascades, "haarcascade_frontalface_default.xml"),
    ]

    cascade = None
    for cascade_path in cascade_candidates:
        candidate = cv2.CascadeClassifier(cascade_path)
        if not candidate.empty():
            cascade = candidate
            break

    if cascade is None:
        return {
            "status": "error",
            "message": "Unable to load Haar cascade",
        }

    faces = cascade.detectMultiScale(
        gray,
        scaleFactor=1.1,
        minNeighbors=3,
        flags=cv2.CASCADE_SCALE_IMAGE,
        minSize=(20, 20),
    )

    rects = []
    for (x, y, w, h) in faces:
        rects.append({
            "x": int(x),
            "y": int(y),
            "w": int(w),
            "h": int(h),
            "area": int(w * h),
        })

    rects.sort(key=lambda item: item["area"], reverse=True)
    primary = rects[0] if rects else None

    return {
        "status": "success",
        "face_count": len(rects),
        "faces": rects,
        "primary_face": primary,
        "image_width": int(image.shape[1]),
        "image_height": int(image.shape[0]),
    }


def main():
    parser = argparse.ArgumentParser(description="Detect faces using Haar Cascade")
    parser.add_argument("--image", required=True, help="Path to input image")
    args = parser.parse_args()

    result = detect_faces(args.image)
    print(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        print(json.dumps({"status": "error", "message": str(exc)}, ensure_ascii=False))
        sys.exit(1)
