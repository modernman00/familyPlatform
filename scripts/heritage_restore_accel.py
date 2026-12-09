#!/usr/bin/env python3
"""
Lightweight Python Media Accelerator for FamilyPlatform Heritage Photo Restoration.

Pairs with App\\services\\HeritagePhotoRestoreService so PHP handles auth,
tenancy, decompression-bomb guards, quotas, Gemini API calls, and job state,
while NumPy / Pillow (and optional OpenCV) perform vectorised C-speed image math:
  - EXIF orientation normalisation & LANCZOS resizing
  - Uniform outer print-border auto-framing
  - Specular highlight de-glare
  - Integral-image scratch, crease, dust & 8-ray dark water-stain eradication
  - Masked Telea / multi-ring onion-peel inpainting (100% unmasked pixel lock)
  - Undamaged-pixel luminance SSIM geometry lock & CbCr chroma transfer
  - Natural melanin-faithful skin colourisation / strict Rec.709 monochrome

Modes:
  --mode=preclean  Reads raw image, writes normalised orig JPEG, preclean JPEG & 8-bit defect mask PNG.
  --mode=finalise  Reads preclean JPEG + mask PNG (+ optional Gemini JPEG), writes final restored PNG.
"""

import argparse
import json
import math
import sys
from collections import deque
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

import numpy as np
from PIL import Image, ImageOps

try:
    import cv2  # type: ignore
    HAS_CV2 = True
except Exception:
    cv2 = None  # type: ignore
    HAS_CV2 = False


def sanitise_face_boxes(raw_boxes: Any) -> List[Dict[str, float]]:
    if not isinstance(raw_boxes, list):
        return []
    clean: List[Dict[str, float]] = []
    for b in raw_boxes:
        if not isinstance(b, dict):
            continue
        try:
            x = float(b.get("x"))
            y = float(b.get("y"))
            w = float(b.get("w") if b.get("w") is not None else b.get("width"))
            h = float(b.get("h") if b.get("h") is not None else b.get("height"))
        except (TypeError, ValueError):
            continue
        if not (math.isfinite(x) and math.isfinite(y) and math.isfinite(w) and math.isfinite(h)):
            continue
        x = max(0.0, min(0.96, x))
        y = max(0.0, min(0.96, y))
        w = max(0.04, min(1.0 - x, w))
        h = max(0.04, min(1.0 - y, h))
        if w < 0.04 or h < 0.04:
            continue
        clean.append({
            "x": round(x, 4),
            "y": round(y, 4),
            "w": round(w, 4),
            "h": round(h, 4),
        })
        if len(clean) >= 10:
            break
    return clean


def compute_luma(rgb: np.ndarray) -> np.ndarray:
    r = rgb[:, :, 0].astype(np.float32)
    g = rgb[:, :, 1].astype(np.float32)
    b = rgb[:, :, 2].astype(np.float32)
    return 0.2126 * r + 0.7152 * g + 0.0722 * b


def compute_hsv_saturation(rgb: np.ndarray) -> np.ndarray:
    max_c = rgb.max(axis=2).astype(np.float32)
    min_c = rgb.min(axis=2).astype(np.float32)
    sat = np.zeros_like(max_c, dtype=np.float32)
    nz = max_c > 0.0
    sat[nz] = (max_c[nz] - min_c[nz]) / max_c[nz]
    return sat


def build_integral_image(arr: np.ndarray) -> np.ndarray:
    h, w = arr.shape
    sat = np.zeros((h + 1, w + 1), dtype=np.float64)
    sat[1:, 1:] = np.cumsum(np.cumsum(arr.astype(np.float64), axis=0), axis=1)
    return sat


def box_sum_coords(
    sat: np.ndarray,
    h: int,
    w: int,
    x1: np.ndarray,
    y1: np.ndarray,
    x2: np.ndarray,
    y2: np.ndarray,
) -> Tuple[np.ndarray, np.ndarray]:
    cx1 = np.clip(x1, 0, w - 1)
    cy1 = np.clip(y1, 0, h - 1)
    cx2 = np.clip(x2, 0, w - 1)
    cy2 = np.clip(y2, 0, h - 1)
    valid = (cx2 >= cx1) & (cy2 >= cy1)
    s = (
        sat[cy2 + 1, cx2 + 1]
        - sat[cy1, cx2 + 1]
        - sat[cy2 + 1, cx1]
        + sat[cy1, cx1]
    )
    area = np.maximum(1, (cx2 - cx1 + 1) * (cy2 - cy1 + 1)).astype(np.float64)
    s = np.where(valid, s, 0.0)
    area = np.where(valid, area, 0.0)
    return s, area


def box_mean_map(sat: np.ndarray, h: int, w: int, radius: int) -> np.ndarray:
    ys = np.arange(h, dtype=np.int32)[:, None]
    xs = np.arange(w, dtype=np.int32)[None, :]
    x1 = np.maximum(0, xs - radius)
    y1 = np.maximum(0, ys - radius)
    x2 = np.minimum(w - 1, xs + radius)
    y2 = np.minimum(h - 1, ys + radius)
    s = (
        sat[y2 + 1, x2 + 1]
        - sat[y1, x2 + 1]
        - sat[y2 + 1, x1]
        + sat[y1, x1]
    )
    area = ((x2 - x1 + 1) * (y2 - y1 + 1)).astype(np.float64)
    return (s / np.maximum(1.0, area)).astype(np.float32)


def ring_mean_map(sat: np.ndarray, h: int, w: int, r_in: int, r_out: int) -> np.ndarray:
    ys = np.arange(h, dtype=np.int32)[:, None]
    xs = np.arange(w, dtype=np.int32)[None, :]

    ox1 = np.maximum(0, xs - r_out)
    oy1 = np.maximum(0, ys - r_out)
    ox2 = np.minimum(w - 1, xs + r_out)
    oy2 = np.minimum(h - 1, ys + r_out)
    outer_area = ((ox2 - ox1 + 1) * (oy2 - oy1 + 1)).astype(np.float64)
    outer_sum = sat[oy2 + 1, ox2 + 1] - sat[oy1, ox2 + 1] - sat[oy2 + 1, ox1] + sat[oy1, ox1]

    ix1 = np.maximum(0, xs - r_in)
    iy1 = np.maximum(0, ys - r_in)
    ix2 = np.minimum(w - 1, xs + r_in)
    iy2 = np.minimum(h - 1, ys + r_in)
    inner_area = ((ix2 - ix1 + 1) * (iy2 - iy1 + 1)).astype(np.float64)
    inner_sum = sat[iy2 + 1, ix2 + 1] - sat[iy1, ix2 + 1] - sat[iy2 + 1, ix1] + sat[iy1, ix1]

    ring_area = outer_area - inner_area
    out = np.where(ring_area > 0.0, (outer_sum - inner_sum) / np.maximum(1.0, ring_area), outer_sum / np.maximum(1.0, outer_area))
    return out.astype(np.float32)


def detect_uniform_outer_border(rgb: np.ndarray) -> Tuple[bool, int, int, int, int]:
    h, w, _ = rgb.shape
    if w < 120 or h < 120:
        return False, 0, 0, w, h

    luma = compute_luma(rgb)
    max_trim_x = int(math.floor(w * 0.18))
    max_trim_y = int(math.floor(h * 0.18))
    x_step = max(1, w // 80)
    y_step = max(1, h // 80)

    def scan_rows(indices: List[int]) -> int:
        first = luma[indices[0], ::x_step]
        edge_mean = float(first.mean())
        edge_std = float(first.std())
        if edge_std > 7.5 or (36.0 <= edge_mean <= 230.0):
            return 0
        border_len = 0
        for idx_pos, r_idx in enumerate(indices):
            samp = luma[r_idx, ::x_step]
            if float(samp.std()) <= 8.0 and abs(float(samp.mean()) - edge_mean) <= 12.0:
                border_len = idx_pos + 1
            else:
                break
        if border_len < 6 or border_len >= len(indices):
            return 0
        int_pos = min(len(indices) - 1, border_len + 3)
        int_samp = luma[indices[int_pos], ::x_step]
        if abs(float(int_samp.mean()) - edge_mean) < 18.0 and float(int_samp.std()) < 14.0:
            return 0
        return border_len

    def scan_cols(indices: List[int]) -> int:
        first = luma[::y_step, indices[0]]
        edge_mean = float(first.mean())
        edge_std = float(first.std())
        if edge_std > 7.5 or (36.0 <= edge_mean <= 230.0):
            return 0
        border_len = 0
        for idx_pos, c_idx in enumerate(indices):
            samp = luma[::y_step, c_idx]
            if float(samp.std()) <= 8.0 and abs(float(samp.mean()) - edge_mean) <= 12.0:
                border_len = idx_pos + 1
            else:
                break
        if border_len < 6 or border_len >= len(indices):
            return 0
        int_pos = min(len(indices) - 1, border_len + 3)
        int_samp = luma[::y_step, indices[int_pos]]
        if abs(float(int_samp.mean()) - edge_mean) < 18.0 and float(int_samp.std()) < 14.0:
            return 0
        return border_len

    top = scan_rows(list(range(0, max_trim_y))) if max_trim_y > 6 else 0
    bottom = scan_rows(list(range(h - 1, h - 1 - max_trim_y, -1))) if max_trim_y > 6 else 0
    left = scan_cols(list(range(0, max_trim_x))) if max_trim_x > 6 else 0
    right = scan_cols(list(range(w - 1, w - 1 - max_trim_x, -1))) if max_trim_x > 6 else 0

    new_w = w - left - right
    new_h = h - top - bottom
    if (left + right + top + bottom) == 0 or new_w < 64 or new_h < 64:
        return False, 0, 0, w, h
    return True, left, top, new_w, new_h


def remap_face_boxes_after_crop(
    boxes: List[Dict[str, float]],
    old_w: int,
    old_h: int,
    crop_x: int,
    crop_y: int,
    new_w: int,
    new_h: int,
) -> List[Dict[str, float]]:
    if not boxes:
        return []
    out: List[Dict[str, float]] = []
    for b in boxes:
        px1 = (b["x"] * old_w) - crop_x
        py1 = (b["y"] * old_h) - crop_y
        px2 = ((b["x"] + b["w"]) * old_w) - crop_x
        py2 = ((b["y"] + b["h"]) * old_h) - crop_y
        nx1 = max(0.0, min(float(new_w), px1)) / max(1, new_w)
        ny1 = max(0.0, min(float(new_h), py1)) / max(1, new_h)
        nx2 = max(0.0, min(float(new_w), px2)) / max(1, new_w)
        ny2 = max(0.0, min(float(new_h), py2)) / max(1, new_h)
        if (nx2 - nx1) >= 0.04 and (ny2 - ny1) >= 0.04:
            out.append({
                "x": round(nx1, 4),
                "y": round(ny1, 4),
                "w": round(nx2 - nx1, 4),
                "h": round(ny2 - ny1, 4),
            })
    return out


def detect_picture_frame_border(
    rgb: np.ndarray,
    face_boxes: List[Dict[str, float]],
) -> Tuple[bool, np.ndarray, List[Dict[str, float]]]:
    """
    Detect & perspective-rectify outer wooden/plastic picture frames (and any adjacent white print margin)
    using OpenCV HoughLinesP + dark-rail validation, never cropping unframed portraits or faces.
    """
    h, w, _ = rgb.shape
    if not HAS_CV2 or cv2 is None or w < 180 or h < 180:
        return False, rgb, face_boxes

    luma = compute_luma(rgb).astype(np.uint8)
    edges = cv2.Canny(cv2.GaussianBlur(luma, (5, 5), 1.2), 45, 130)
    min_len = max(48, int(round(min(w, h) * 0.28)))
    raw_lines = cv2.HoughLinesP(edges, 1.0, math.pi / 180.0, threshold=max(40, min_len // 2), minLineLength=min_len, maxLineGap=24)
    if raw_lines is None:
        return False, rgb, face_boxes

    lines = np.asarray(raw_lines, dtype=np.int32).reshape(-1, 4)

    def intersect_lines(
        top_ab: Tuple[float, float],
        bot_ab: Tuple[float, float],
        left_cd: Tuple[float, float],
        right_cd: Tuple[float, float],
    ) -> np.ndarray:
        def hit(a: float, b: float, c: float, d: float) -> Tuple[float, float]:
            denom = 1.0 - (a * c)
            if abs(denom) < 1e-4:
                return (d, b)
            y_v = (a * d + b) / denom
            x_v = c * y_v + d
            return (x_v, y_v)

        tl = hit(top_ab[0], top_ab[1], left_cd[0], left_cd[1])
        tr = hit(top_ab[0], top_ab[1], right_cd[0], right_cd[1])
        br = hit(bot_ab[0], bot_ab[1], right_cd[0], right_cd[1])
        bl = hit(bot_ab[0], bot_ab[1], left_cd[0], left_cd[1])
        return np.array([tl, tr, br, bl], dtype=np.float32)

    top_cands: List[Tuple[float, float, float]] = []
    bot_cands: List[Tuple[float, float, float]] = []
    left_cands: List[Tuple[float, float, float]] = []
    right_cands: List[Tuple[float, float, float]] = []

    luma_f = luma.astype(np.float32)
    x_s0, x_s1 = int(w * 0.18), int(w * 0.82)
    y_s0, y_s1 = int(h * 0.18), int(h * 0.82)

    for x1, y1, x2, y2 in lines.tolist():
        dx = float(x2 - x1)
        dy = float(y2 - y1)
        seg_len = math.hypot(dx, dy)
        if abs(dx) >= abs(dy) * 2.5 and seg_len >= w * 0.28:
            slope = dy / dx
            if abs(slope) > 0.25:
                continue
            intercept = float(y1) - slope * float(x1)
            y_mid = slope * (w * 0.5) + intercept
            iy = int(round(y_mid))
            if 0.03 * h <= y_mid <= 0.15 * h:
                band = luma_f[max(0, iy - 36):max(1, iy - 4), x_s0:x_s1]
                if band.size > 0 and float(band.mean()) < 84.0 and float(band.std()) < 26.0:
                    top_cands.append((y_mid, slope, intercept))
            elif 0.84 * h <= y_mid <= 0.96 * h:
                band = luma_f[min(h - 1, iy + 4):min(h, iy + 36), x_s0:x_s1]
                if band.size > 0 and float(band.mean()) < 86.0 and float(band.std()) < 27.0:
                    bot_cands.append((y_mid, slope, intercept))
        elif abs(dy) >= abs(dx) * 2.5 and seg_len >= h * 0.28:
            slope_inv = dx / dy
            if abs(slope_inv) > 0.20:
                continue
            intercept_x = float(x1) - slope_inv * float(y1)
            x_mid = slope_inv * (h * 0.5) + intercept_x
            ix = int(round(x_mid))
            if 0.02 * w <= x_mid <= 0.14 * w:
                band = luma_f[y_s0:y_s1, max(0, ix - 34):max(1, ix - 4)]
                if band.size > 0 and float(band.mean()) < 98.0 and float(band.std()) < 28.0:
                    left_cands.append((x_mid, slope_inv, intercept_x))
            elif 0.86 * w <= x_mid <= 0.98 * w:
                band = luma_f[y_s0:y_s1, min(w - 1, ix + 4):min(w, ix + 34)]
                if band.size > 0 and float(band.mean()) < 98.0 and float(band.std()) < 28.0:
                    right_cands.append((x_mid, slope_inv, intercept_x))

    rails_found = 0
    if top_cands:
        top_pick = max(top_cands, key=lambda t: t[0])
        top_ab = (top_pick[1], top_pick[2] + 4.0)
        rails_found += 1
    else:
        top_ab = (0.0, 0.0)

    if bot_cands:
        bot_pick = min(bot_cands, key=lambda t: t[0])
        bot_ab = (bot_pick[1], bot_pick[2] - 4.0)
        rails_found += 1
    else:
        bot_ab = (0.0, float(h - 1))

    if left_cands:
        left_pick = max(left_cands, key=lambda t: t[0])
        left_cd = (left_pick[1], left_pick[2] + 4.0)
        rails_found += 1
    else:
        left_cd = (0.0, 0.0)

    if right_cands:
        right_pick = min(right_cands, key=lambda t: t[0])
        right_cd = (right_pick[1], right_pick[2] - 4.0)
        rails_found += 1
    else:
        right_cd = (0.0, float(w - 1))

    if rails_found < 2:
        return False, rgb, face_boxes

    src_quad = intersect_lines(top_ab, bot_ab, left_cd, right_cd)
    src_quad[:, 0] = np.clip(src_quad[:, 0], 0.0, float(w - 1))
    src_quad[:, 1] = np.clip(src_quad[:, 1], 0.0, float(h - 1))

    out_w = int(round(max(np.linalg.norm(src_quad[1] - src_quad[0]), np.linalg.norm(src_quad[2] - src_quad[3]))))
    out_h = int(round(max(np.linalg.norm(src_quad[3] - src_quad[0]), np.linalg.norm(src_quad[2] - src_quad[1]))))
    if out_w < int(w * 0.68) or out_h < int(h * 0.68) or out_w < 100 or out_h < 100:
        return False, rgb, face_boxes

    dst_quad = np.array([[0.0, 0.0], [float(out_w - 1), 0.0], [float(out_w - 1), float(out_h - 1)], [0.0, float(out_h - 1)]], dtype=np.float32)
    mat = cv2.getPerspectiveTransform(src_quad, dst_quad)
    warped = cv2.warpPerspective(rgb, mat, (out_w, out_h), flags=cv2.INTER_LANCZOS4, borderMode=cv2.BORDER_REPLICATE)

    wl = compute_luma(warped)
    wh, ww = wl.shape
    max_mx = min(68, int(round(ww * 0.12)))
    max_my = min(40, int(round(wh * 0.06)))
    ml = mr = mt = mb = 0
    wy0, wy1 = max(0, int(round(wh * 0.10))), min(wh, int(round(wh * 0.90)))
    if left_cands and max_mx > 4:
        col_means = [float(wl[wy0:wy1, cx].mean()) for cx in range(max_mx)]
        # Skip optional residual dark wood/groove (<= 22px) then advance to the end of the bright print margin
        bright_end = 0
        bright_run = 0
        for cx in range(max_mx):
            if col_means[cx] > 152.0:
                bright_run += 1
                bright_end = cx + 1
            elif bright_run >= 4:
                break
        if bright_run >= 4:
            ml = min(max_mx, bright_end + 4)
        else:
            for cx in range(min(20, max_mx)):
                if col_means[cx] < 95.0:
                    ml = cx + 1
                else:
                    break
    if right_cands and max_mx > 4:
        col_means_r = [float(wl[wy0:wy1, ww - 1 - cx].mean()) for cx in range(max_mx)]
        bright_end = 0
        bright_run = 0
        for cx in range(max_mx):
            if col_means_r[cx] > 152.0:
                bright_run += 1
                bright_end = cx + 1
            elif bright_run >= 4:
                break
        if bright_run >= 4:
            mr = min(max_mx, bright_end + 4)
    if top_cands and max_my > 4:
        for ry in range(max_my):
            row = wl[ry, :]
            if float(row.mean()) > 185.0 and float(row.std()) < 34.0:
                mt = ry + 1
            else:
                break
        if mt > 0:
            mt = min(max_my, mt + 2)
    if bot_cands and max_my > 4:
        for ry in range(max_my):
            row = wl[wh - 1 - ry, :]
            if float(row.mean()) > 185.0 and float(row.std()) < 34.0:
                mb = ry + 1
            else:
                break
        if mb > 0:
            mb = min(max_my, mb + 2)

    if (ml + mr) < (ww - 80) and (mt + mb) < (wh - 80):
        warped = warped[mt:wh - mb, ml:ww - mr].copy()

    remapped_boxes: List[Dict[str, float]] = []
    fw, fh = warped.shape[1], warped.shape[0]
    if face_boxes:
        pts_arr: List[List[float]] = []
        for fb in face_boxes:
            pts_arr.append([fb["x"] * w, fb["y"] * h])
            pts_arr.append([(fb["x"] + fb["w"]) * w, (fb["y"] + fb["h"]) * h])
        pts_np = np.array(pts_arr, dtype=np.float32).reshape(-1, 1, 2)
        mapped = cv2.perspectiveTransform(pts_np, mat).reshape(-1, 2)
        for idx_f in range(0, len(mapped), 2):
            x0 = max(0.0, min(float(fw - 1), float(mapped[idx_f, 0]) - ml))
            y0 = max(0.0, min(float(fh - 1), float(mapped[idx_f, 1]) - mt))
            x1 = max(x0 + 1.0, min(float(fw), float(mapped[idx_f + 1, 0]) - ml))
            y1 = max(y0 + 1.0, min(float(fh), float(mapped[idx_f + 1, 1]) - mt))
            nw = (x1 - x0) / max(1, fw)
            nh = (y1 - y0) / max(1, fh)
            if nw >= 0.04 and nh >= 0.04:
                remapped_boxes.append({
                    "x": round(x0 / max(1, fw), 4),
                    "y": round(y0 / max(1, fh), 4),
                    "w": round(nw, 4),
                    "h": round(nh, 4),
                })

    return True, warped, remapped_boxes


def detect_portrait_face_boxes(rgb: np.ndarray, y: np.ndarray, is_colour: bool) -> List[Dict[str, float]]:
    h, w = y.shape

    if HAS_CV2 and cv2 is not None:
        try:
            cascade_path = str(Path(cv2.data.haarcascades) / "haarcascade_frontalface_default.xml")
            cascade = cv2.CascadeClassifier(cascade_path)
            if not cascade.empty():
                gray = np.clip(y, 0, 255).astype(np.uint8)
                detected = cascade.detectMultiScale(
                    gray,
                    scaleFactor=1.12,
                    minNeighbors=4,
                    minSize=(max(28, w // 14), max(28, h // 14)),
                )
                if len(detected) > 0:
                    boxes = []
                    for (fx, fy, fw, fh) in sorted(detected, key=lambda d: d[0])[:6]:
                        boxes.append({
                            "x": round(max(0.0, fx / max(1, w)), 4),
                            "y": round(max(0.0, fy / max(1, h)), 4),
                            "w": round(min(1.0, fw / max(1, w)), 4),
                            "h": round(min(1.0, fh / max(1, h)), 4),
                        })
                    clean = sanitise_face_boxes(boxes)
                    if clean:
                        return clean
        except Exception:
            pass

    # Vectorised 32-bin horizontal skin/contrast cluster fallback (matches PHP reference)
    top_y = int(math.floor(h * 0.08))
    bot_y = int(math.floor(h * 0.74))
    bins = 32
    sub_y = y[top_y:bot_y:2, 2:w - 2:2]
    sub_rgb = rgb[top_y:bot_y:2, 2:w - 2:2]
    if sub_y.size > 0:
        xs = np.arange(2, w - 2, 2, dtype=np.float32)
        col_bins = np.minimum(bins - 1, np.floor((xs / max(1, w)) * bins).astype(np.int32))
        if is_colour:
            rv = sub_rgb[:, :, 0].astype(np.int32)
            gv = sub_rgb[:, :, 1].astype(np.int32)
            bv = sub_rgb[:, :, 2].astype(np.int32)
            cond = (rv > 65) & (gv > 35) & (bv > 20) & (rv > gv) & (rv > bv) & ((rv - bv) > 15) & ((rv - gv) >= 5)
        else:
            corner_y = (float(y[0, 0]) + float(y[0, w - 1]) + float(y[h - 1, 0]) + float(y[h - 1, w - 1])) / 4.0
            cond = (sub_y >= 45.0) & (sub_y <= 225.0) & (np.abs(sub_y - corner_y) >= 14.0)

        col_hit = cond.sum(axis=0).astype(np.float64)
        col_tot = np.full(cond.shape[1], cond.shape[0], dtype=np.float64)
        bin_score = np.bincount(col_bins, weights=col_hit, minlength=bins)
        bin_count = np.bincount(col_bins, weights=col_tot, minlength=bins)
        norm = np.where(bin_count > 0, bin_score / np.maximum(1.0, bin_count), 0.0)
        max_score = float(norm.max()) if norm.size > 0 else 0.0

        clusters: List[Tuple[int, int]] = []
        if max_score >= 0.14:
            thresh = max(0.10, max_score * 0.38)
            in_cluster = False
            start = 0
            for i in range(bins):
                if norm[i] >= thresh and not in_cluster:
                    in_cluster = True
                    start = i
                elif (norm[i] < thresh or i == bins - 1) and in_cluster:
                    end = i if norm[i] >= thresh else (i - 1)
                    if (end - start + 1) >= 3:
                        clusters.append((start, end))
                    in_cluster = False

        if 2 <= len(clusters) <= 5:
            boxes = []
            for c_start, c_end in clusters:
                fx = max(0.02, (c_start / bins) - 0.02)
                fw = min(0.96 - fx, ((c_end - c_start + 1) / bins) + 0.04)
                fy = 0.14
                fh = min(0.56, max(0.28, fw * 1.25))
                boxes.append({
                    "x": round(fx, 4),
                    "y": round(fy, 4),
                    "w": round(fw, 4),
                    "h": round(fh, 4),
                })
            return boxes

    return [{"x": 0.24, "y": 0.14, "w": 0.52, "h": 0.58}]


def apply_gentle_deglare(rgb: np.ndarray, y: np.ndarray, sat: np.ndarray) -> Tuple[np.ndarray, np.ndarray]:
    h, w = y.shape
    sat_int = build_integral_image(y)
    local_mean = box_mean_map(sat_int, h, w, 7)
    ring_y = ring_mean_map(sat_int, h, w, 14, 34)
    mask = (y > 246.0) & (sat < 0.08) & (local_mean >= 236.0) & (ring_y >= 210.0)
    if not mask.any():
        return rgb, y
    target_y = 242.0 + ((y - 246.0) / 9.0) * 5.0
    scale = target_y / np.maximum(1.0, y)
    rgb_f = rgb.astype(np.float32)
    rgb_out = rgb.copy()
    rgb_out[mask] = np.clip(np.round(rgb_f[mask] * scale[mask, None]), 0, 255).astype(np.uint8)
    y_out = compute_luma(rgb_out)
    return rgb_out, y_out


def build_protected_eye_sclera_mask(
    y: np.ndarray,
    face_boxes: List[Dict[str, float]],
) -> np.ndarray:
    h, w = y.shape
    protected = np.zeros((h, w), dtype=bool)
    if not face_boxes:
        return protected

    # Precompute dark iris presence (y <= 85 within [-6..6, -12..12] at stride 2)
    dark_iris = y <= 85.0
    iris_nearby = np.zeros((h, w), dtype=bool)
    for dy in range(-6, 7, 2):
        for dx in range(-12, 13, 2):
            src_y0 = max(0, -dy)
            src_y1 = h - max(0, dy)
            dst_y0 = max(0, dy)
            dst_y1 = h - max(0, -dy)
            src_x0 = max(0, -dx)
            src_x1 = w - max(0, dx)
            dst_x0 = max(0, dx)
            dst_x1 = w - max(0, -dx)
            iris_nearby[dst_y0:dst_y1, dst_x0:dst_x1] |= dark_iris[src_y0:src_y1, src_x0:src_x1]

    ys = (np.arange(h, dtype=np.float32) / max(1, h))[:, None]
    xs = (np.arange(w, dtype=np.float32) / max(1, w))[None, :]

    for box in face_boxes:
        fx, fy, fw, fh = box["x"], box["y"], box["w"], box["h"]
        rel_x = (xs - fx) / max(0.01, fw)
        rel_y = (ys - fy) / max(0.01, fh)
        in_eye = (
            (xs >= fx) & (xs <= fx + fw) & (ys >= fy) & (ys <= fy + fh)
            & (rel_y >= 0.24) & (rel_y <= 0.50)
            & (((rel_x >= 0.16) & (rel_x <= 0.46)) | ((rel_x >= 0.54) & (rel_x <= 0.84)))
            & (y < 242.0) & iris_nearby
        )
        ey, ex = np.nonzero(in_eye)
        for py, px in zip(ey.tolist(), ex.tolist()):
            rel_xp = ((px / max(1, w)) - fx) / max(0.01, fw)
            mirror_px = int(round((fx + (1.0 - rel_xp) * fw) * w))
            lum = y[py, px]
            patch = y[max(0, py - 4):min(h, py + 5):2, max(0, mirror_px - 6):min(w, mirror_px + 7):2]
            if patch.size > 0 and np.any((patch >= (lum - 24.0)) & (patch < 242.0)):
                protected[py, px] = True

    return protected


def is_protected_facial_landmark(
    px: int,
    py: int,
    lum: float,
    close_exits: int,
    vert_span: int,
    y: np.ndarray,
    h: int,
    w: int,
    face_boxes: List[Dict[str, float]],
) -> bool:
    nx = px / max(1, w)
    ny = py / max(1, h)
    for box in face_boxes:
        fx, fy, fw, fh = box["x"], box["y"], box["w"], box["h"]
        if nx < fx or nx > (fx + fw) or ny < fy or ny > (fy + fh):
            continue
        rel_x = (nx - fx) / max(0.01, fw)
        rel_y = (ny - fy) / max(0.01, fh)

        def has_symmetric_dark() -> bool:
            mirror_px = int(round((fx + (1.0 - rel_x) * fw) * w))
            patch = y[max(0, py - 4):min(h, py + 5):2, max(0, mirror_px - 6):min(w, mirror_px + 7):2]
            return bool(patch.size > 0 and np.any(patch <= (lum + 30.0)))

        if 0.22 <= rel_y <= 0.50 and close_exits >= 4 and ((0.16 <= rel_x <= 0.45) or (0.55 <= rel_x <= 0.84)):
            if has_symmetric_dark():
                return True
        if 0.64 <= rel_y <= 0.84 and 0.30 <= rel_x <= 0.70 and vert_span <= 14:
            if has_symmetric_dark():
                return True
        if 0.50 <= rel_y <= 0.64 and 0.40 <= rel_x <= 0.60 and vert_span <= 10 and close_exits >= 5:
            if has_symmetric_dark():
                return True
    return False


def dilate_3x3(mask: np.ndarray) -> np.ndarray:
    h, w = mask.shape
    padded = np.pad(mask, 1, mode="constant", constant_values=False)
    out = np.zeros_like(mask)
    for dy in range(3):
        for dx in range(3):
            out |= padded[dy:dy + h, dx:dx + w]
    return out


def inpaint_masked_pixels(rgb: np.ndarray, defect_mask: np.ndarray) -> np.ndarray:
    if not defect_mask.any():
        return rgb.copy()

    if HAS_CV2 and cv2 is not None:
        mask_u8 = (defect_mask.astype(np.uint8)) * 255
        bgr = rgb[:, :, ::-1]
        inpainted_bgr = cv2.inpaint(bgr, mask_u8, 3, cv2.INPAINT_TELEA)
        inpainted_rgb = inpainted_bgr[:, :, ::-1]
        out = rgb.copy()
        out[defect_mask] = inpainted_rgb[defect_mask]
        return out

    # Pure vectorised NumPy onion-peel 5x5 distance-weighted inpainting + 2 harmonic relaxation passes
    h, w, _ = rgb.shape
    work = rgb.astype(np.float32)
    valid = ~defect_mask

    offsets = []
    for dy in range(-2, 3):
        for dx in range(-2, 3):
            if dx == 0 and dy == 0:
                continue
            offsets.append((dy, dx, 1.0 / float(dx * dx + dy * dy)))

    for _layer in range(64):
        if valid.all():
            break
        invalid_mask = ~valid
        sum_rgb = np.zeros((h, w, 3), dtype=np.float32)
        sum_w = np.zeros((h, w), dtype=np.float32)

        for dy, dx, wt in offsets:
            nb_v = valid[max(0, dy):h - max(0, -dy), max(0, dx):w - max(0, -dx)]
            nb_rgb = work[max(0, dy):h - max(0, -dy), max(0, dx):w - max(0, -dx)]
            dst_slice_w = sum_w[max(0, -dy):h - max(0, dy), max(0, -dx):w - max(0, dx)]
            dst_slice_rgb = sum_rgb[max(0, -dy):h - max(0, dy), max(0, -dx):w - max(0, dx)]

            w_contrib = nb_v.astype(np.float32) * wt
            dst_slice_w += w_contrib
            dst_slice_rgb += nb_rgb * w_contrib[:, :, None]

        fillable = invalid_mask & (sum_w > 0.0)
        if not fillable.any():
            break
        work[fillable] = np.clip(np.round(sum_rgb[fillable] / sum_w[fillable, None]), 0.0, 255.0)
        valid[fillable] = True

    # 2 harmonic relaxation passes STRICTLY on defect_mask pixels
    harm_offsets = [
        (dy, dx, 2.0 if (dx == 0 and dy == 0) else 1.0)
        for dy in range(-1, 2)
        for dx in range(-1, 2)
    ]
    for _ in range(2):
        h_sum = np.zeros((h, w, 3), dtype=np.float32)
        h_cnt = np.zeros((h, w), dtype=np.float32)
        for dy, dx, wt in harm_offsets:
            nb_rgb = work[max(0, dy):h - max(0, -dy), max(0, dx):w - max(0, -dx)]
            dst_slice_c = h_cnt[max(0, -dy):h - max(0, dy), max(0, -dx):w - max(0, dx)]
            dst_slice_r = h_sum[max(0, -dy):h - max(0, dy), max(0, -dx):w - max(0, dx)]
            dst_slice_c += wt
            dst_slice_r += nb_rgb * wt
        work[defect_mask] = np.clip(np.round(h_sum[defect_mask] / np.maximum(1.0, h_cnt[defect_mask, None])), 0.0, 255.0)

    out = rgb.copy()
    out[defect_mask] = np.clip(np.round(work[defect_mask]), 0, 255).astype(np.uint8)
    return out


def eradicate_scratches_and_stains(
    rgb: np.ndarray,
    y: np.ndarray,
    sat: np.ndarray,
    face_boxes: List[Dict[str, float]],
    is_colour: bool = False,
) -> Tuple[np.ndarray, np.ndarray, int, int]:
    h, w = y.shape
    n = h * w
    sat_int = build_integral_image(y)
    sat_int_sq = build_integral_image(y * y)
    rm14 = ring_mean_map(sat_int, h, w, 5, 14)
    rm14_sq = ring_mean_map(sat_int_sq, h, w, 5, 14)
    ring_std14 = np.sqrt(np.maximum(0.0, rm14_sq - (rm14 * rm14)))
    rm8 = ring_mean_map(sat_int, h, w, 3, 8)
    rm34 = ring_mean_map(sat_int, h, w, 14, 34)
    rm34_sq = ring_mean_map(sat_int_sq, h, w, 14, 34)
    ring_std34 = np.sqrt(np.maximum(0.0, rm34_sq - (rm34 * rm34)))
    local3 = box_mean_map(sat_int, h, w, 1)

    protected_sclera = build_protected_eye_sclera_mask(y, face_boxes)

    # Pass 1: Bright scratches, paper tears, creases & white dust speckles
    diff14 = y - rm14
    diff8 = y - rm8
    bright_raw = (
        ((y >= 195.0) & (sat <= 0.24) & (diff14 >= 26.0))
        | ((y >= 176.0) & (sat <= 0.20) & (diff8 >= 34.0))
        | ((diff14 >= 46.0) & (y >= 170.0) & ((not is_colour) | (sat <= 0.24)))
    ) & (y >= 168.0) & (~protected_sclera)
    if is_colour:
        # Preserve high-contrast printed fabric patterns (Ankara motifs, striped ties) unless clipped white scratch
        bright_raw &= (ring_std14 <= 30.0) | (y >= 240.0)

    # Thin-structure gate: genuine scratches/creases/specks are <= ~4px wide, so their 9x9 bright density
    # stays low. Wide bright regions (white lace, agbada, cream garments) must never be inpainted.
    bright_int = build_integral_image(bright_raw.astype(np.float32))
    bright_density = box_mean_map(bright_int, h, w, 4)
    bright_raw &= bright_density <= 0.45

    # Ridge gate: a scratch/speck is darker on BOTH sides along at least one axis (4px probe);
    # the one-sided boundary of a bright garment or lace swatch is an edge, not a defect.
    y_pad = np.pad(y, 4, mode="edge")
    ridge = np.zeros((h, w), dtype=bool)
    for rdy, rdx in ((0, 4), (4, 0), (4, 4), (4, -4)):
        side_a = y_pad[4 + rdy:4 + rdy + h, 4 + rdx:4 + rdx + w]
        side_b = y_pad[4 - rdy:4 - rdy + h, 4 - rdx:4 - rdx + w]
        ridge |= ((y - side_a) >= 12.0) & ((y - side_b) >= 12.0)
    bright_raw &= ridge

    dilated = dilate_3x3(bright_raw)
    scratch_halo = dilated & (~bright_raw) & (y >= 165.0) & (diff14 >= 12.0) & (~protected_sclera)
    scratch_mask = bright_raw | scratch_halo
    scratches_repaired = int(scratch_mask.sum())

    # Pass 2: Enclosed dark water stains, ink blotches & foxing spots
    surround = np.maximum(rm14, rm34)
    stain_mask = np.zeros((h, w), dtype=bool)
    stains_repaired = 0

    cand_map = (~scratch_mask) & (y <= 172.0) & ((surround - y) >= 20.0) & ((surround - local3) >= 14.0)
    if is_colour:
        r_f = rgb[:, :, 0].astype(np.int32)
        g_f = rgb[:, :, 1].astype(np.int32)
        b_f = rgb[:, :, 2].astype(np.int32)
        is_warm_skin = (r_f >= 55) & (r_f > g_f) & (g_f >= (b_f - 6)) & ((r_f - b_f) >= 16) & (sat >= 0.14)
        cand_map &= (~is_warm_skin) & ((ring_std34 <= 26.0) | (y <= 22.0)) & (y <= 145.0) & ((surround - y) >= 26.0)
    cand_map[:2, :] = False
    cand_map[h - 2:, :] = False
    cand_map[:, :2] = False
    cand_map[:, w - 2:] = False

    cy_arr, cx_arr = np.nonzero(cand_map)
    n_cand = len(cy_arr)
    if n_cand > 0:
        cy_lum = y[cy_arr, cx_arr]
        max_ray_dist = min(44, max(24, int(round(min(w, h) * 0.10))))
        dirs = [
            (1, 0), (-1, 0), (0, 1), (0, -1),
            (1, 1), (-1, 1), (1, -1), (-1, -1),
        ]

        exit_rays = np.zeros(n_cand, dtype=np.int32)
        cardinal_exits = np.zeros(n_cand, dtype=np.int32)
        close_exits = np.zeros(n_cand, dtype=np.int32)
        up_exit_dist = np.full(n_cand, max_ray_dist + 1, dtype=np.int32)
        down_exit_dist = np.full(n_cand, max_ray_dist + 1, dtype=np.int32)

        for d_idx, (dx, dy) in enumerate(dirs):
            if d_idx >= 4:
                still_possible = (cardinal_exits >= 1) & ((exit_rays + (8 - d_idx) >= 5) | (cardinal_exits >= 3))
            else:
                still_possible = np.ones(n_cand, dtype=bool)

            active = still_possible.copy()
            for step in range(2, max_ray_dist + 1, 2):
                idx_a = np.flatnonzero(active)
                if idx_a.size == 0:
                    break
                nx = cx_arr[idx_a] + dx * step
                ny = cy_arr[idx_a] + dy * step
                inb = (nx >= 0) & (nx < w) & (ny >= 0) & (ny < h)
                if not inb.all():
                    active[idx_a[~inb]] = False
                idx_in = idx_a[inb]
                if idx_in.size == 0:
                    continue
                nx_in = nx[inb]
                ny_in = ny[inb]
                hit = (~scratch_mask[ny_in, nx_in]) & (y[ny_in, nx_in] >= (cy_lum[idx_in] + 20.0))
                if hit.any():
                    hit_idx = idx_in[hit]
                    exit_rays[hit_idx] += 1
                    if d_idx < 4:
                        cardinal_exits[hit_idx] += 1
                    if step <= 14:
                        close_exits[hit_idx] += 1
                    if dx == 0 and dy == -1:
                        up_exit_dist[hit_idx] = step
                    elif dx == 0 and dy == 1:
                        down_exit_dist[hit_idx] = step
                    active[hit_idx] = False

        enclosed_idx = np.flatnonzero((exit_rays >= 5) | (cardinal_exits >= 3))
        raw_stain_cand = np.zeros((h, w), dtype=bool)
        for i in enclosed_idx.tolist():
            px = int(cx_arr[i])
            py = int(cy_arr[i])
            lum = float(cy_lum[i])
            v_span = int(up_exit_dist[i] + down_exit_dist[i])
            if not is_protected_facial_landmark(px, py, lum, int(close_exits[i]), v_span, y, h, w, face_boxes):
                raw_stain_cand[py, px] = True

        # Connected-component dark-object verification
        max_stain_area = min(2200, max(900, int(math.floor(n * 0.012))))
        max_stain_span_x = max(48, int(math.floor(w * 0.28)))
        max_stain_span_y = max(48, int(math.floor(h * 0.28)))

        protected_dark_obj = np.zeros((h, w), dtype=bool)
        visited_cand = np.zeros((h, w), dtype=bool)
        stain_seeds: List[Tuple[int, int]] = []
        total_obj_pops = 0
        max_total_obj_pops = 150000

        rs_y, rs_x = np.nonzero(raw_stain_cand)
        for sy, sx in zip(rs_y.tolist(), rs_x.tolist()):
            if visited_cand[sy, sx]:
                continue
            comp: List[Tuple[int, int]] = []
            q = deque([(sy, sx)])
            visited_cand[sy, sx] = True
            min_x, max_x, min_y, max_y = w, 0, h, 0
            sum_lum = 0.0

            while q:
                cy, cx = q.popleft()
                comp.append((cy, cx))
                if cx < min_x: min_x = cx
                if cx > max_x: max_x = cx
                if cy < min_y: min_y = cy
                if cy > max_y: max_y = cy
                sum_lum += float(y[cy, cx])

                for ddy, ddx in ((0, -1), (0, 1), (-1, 0), (1, 0)):
                    ny, nx = cy + ddy, cx + ddx
                    if 0 <= ny < h and 0 <= nx < w and not visited_cand[ny, nx] and raw_stain_cand[ny, nx]:
                        visited_cand[ny, nx] = True
                        q.append((ny, nx))

            comp_size = len(comp)
            if comp_size < 4 or comp_size > max_stain_area or (max_x - min_x + 1) > max_stain_span_x or (max_y - min_y + 1) > max_stain_span_y or (max_y >= h - 3 and comp_size > 300):
                for cy, cx in comp:
                    protected_dark_obj[cy, cx] = True
                continue

            if total_obj_pops >= max_total_obj_pops:
                continue

            mean_comp_lum = sum_lum / comp_size
            obj_visited = set(comp)
            obj_q = deque(comp)
            obj_min_x, obj_max_x, obj_min_y, obj_max_y = min_x, max_x, min_y, max_y
            is_large_dark = False
            dark_thresh = min(125.0, mean_comp_lum + 16.0)

            while obj_q:
                if len(obj_visited) > max_stain_area or total_obj_pops >= max_total_obj_pops:
                    is_large_dark = True
                    break
                cy, cx = obj_q.popleft()
                total_obj_pops += 1
                if cx < obj_min_x: obj_min_x = cx
                if cx > obj_max_x: obj_max_x = cx
                if cy < obj_min_y: obj_min_y = cy
                if cy > obj_max_y: obj_max_y = cy
                if (obj_max_x - obj_min_x + 1) > max_stain_span_x or (obj_max_y - obj_min_y + 1) > max_stain_span_y:
                    is_large_dark = True
                    break

                for ddy, ddx in ((0, -1), (0, 1), (-1, 0), (1, 0)):
                    ny, nx = cy + ddy, cx + ddx
                    if not (0 <= ny < h and 0 <= nx < w):
                        continue
                    # Only a DARK neighbour (part of this object) can link it to a protected large object
                    if protected_dark_obj[ny, nx] and float(y[ny, nx]) <= dark_thresh:
                        is_large_dark = True
                        obj_q.clear()
                        break
                    if (ny, nx) in obj_visited:
                        continue
                    if scratch_mask[ny, nx]:
                        for jump in range(2, 6):
                            jy, jx = cy + ddy * jump, cx + ddx * jump
                            if not (0 <= jy < h and 0 <= jx < w):
                                break
                            if protected_dark_obj[jy, jx] and float(y[jy, jx]) <= dark_thresh:
                                is_large_dark = True
                                obj_q.clear()
                                break
                            if scratch_mask[jy, jx]:
                                continue
                            if (jy, jx) not in obj_visited and float(y[jy, jx]) <= dark_thresh:
                                obj_visited.add((jy, jx))
                                obj_q.append((jy, jx))
                            break
                        if is_large_dark:
                            break
                        continue
                    if float(y[ny, nx]) <= dark_thresh:
                        obj_visited.add((ny, nx))
                        obj_q.append((ny, nx))

            if is_large_dark:
                # Never let a large mid-tone object poison a distinctly darker blob it brushed against
                distinct_floor = mean_comp_lum - 18.0
                for vy, vx in obj_visited:
                    if float(y[vy, vx]) >= distinct_floor:
                        protected_dark_obj[vy, vx] = True
                continue

            for cy, cx in comp:
                stain_mask[cy, cx] = True
                stain_seeds.append((cy, cx))

        # 2-ring feathered rim around validated dark stains
        if stain_seeds:
            rm18 = ring_mean_map(sat_int, h, w, 6, 18)
            rm_rim = np.maximum(rm18, rm34)
            eligible_rim = (~scratch_mask) & (~protected_dark_obj) & (y < 185.0) & ((rm_rim - y) >= 12.0)
            eligible_rim[0, :] = False
            eligible_rim[h - 1, :] = False
            eligible_rim[:, 0] = False
            eligible_rim[:, w - 1] = False
            for _ring in range(2):
                rim_cand = dilate_3x3(stain_mask) & (~stain_mask) & eligible_rim
                if not rim_cand.any():
                    break
                stain_mask |= rim_cand
        stains_repaired = int(stain_mask.sum())

    # Capture solid clipped phone-flash specular glare ovals (distinct from thin scratches)
    box5 = box_mean_map(sat_int, h, w, 5)
    glare_mask = (y >= 236.0) & (sat <= 0.10) & (box5 >= 230.0) & (surround < 210.0)
    if glare_mask.any():
        eligible_glare = (y >= 220.0) & (sat <= 0.14)
        for _ in range(12):
            grown = dilate_3x3(glare_mask) & eligible_glare
            if int(grown.sum()) == int(glare_mask.sum()):
                break
            glare_mask = grown
        # 1-pixel anti-alias glare fringe ring so boundary samples clean backdrop rather than glare rim
        glare_fringe = dilate_3x3(glare_mask) & (~glare_mask) & (y >= 130.0) & ((y - surround) >= 20.0)
        glare_mask |= glare_fringe

    # Protect facial interiors (eye sclera, highlights, teeth) from wide paper-chip seeding
    inside_face_box = np.zeros((h, w), dtype=bool)
    if face_boxes:
        for fb in face_boxes:
            fx1 = max(0, int(math.floor(fb["x"] * w)))
            fx2 = min(w, int(math.ceil((fb["x"] + fb["w"]) * w)))
            fy1 = max(0, int(math.floor(fb["y"] * h)))
            fy2 = min(h, int(math.ceil((fb["y"] + fb["h"]) * h)))
            if fx2 > fx1 and fy2 > fy1:
                inside_face_box[fy1:fy2, fx1:fx2] = True

    # Capture compact isolated white paper-chip / dust spots on dark/mid backdrops (wider than 4px scratches)
    chip_seed = (
        (~scratch_mask) & (~glare_mask) & (~protected_sclera) & (~inside_face_box)
        & (y >= 174.0) & (sat <= 0.18) & ((y - rm34) >= 72.0) & (rm34 <= 125.0)
    )
    chip_mask = np.zeros((h, w), dtype=bool)
    if chip_seed.any():
        cy_c, cx_c = np.nonzero(chip_seed)
        visited_chip = np.zeros((h, w), dtype=bool)
        for sy, sx in zip(cy_c.tolist(), cx_c.tolist()):
            if visited_chip[sy, sx]:
                continue
            comp_c: List[Tuple[int, int]] = []
            qc = deque([(sy, sx)])
            visited_chip[sy, sx] = True
            cmin_x, cmax_x, cmin_y, cmax_y = w, 0, h, 0
            while qc:
                py, px = qc.popleft()
                comp_c.append((py, px))
                if px < cmin_x: cmin_x = px
                if px > cmax_x: cmax_x = px
                if py < cmin_y: cmin_y = py
                if py > cmax_y: cmax_y = py
                for ddy, ddx in ((0, -1), (0, 1), (-1, 0), (1, 0)):
                    ny, nx = py + ddy, px + ddx
                    if 0 <= ny < h and 0 <= nx < w and not visited_chip[ny, nx] and chip_seed[ny, nx]:
                        visited_chip[ny, nx] = True
                        qc.append((ny, nx))
            c_area = len(comp_c)
            if 10 <= c_area <= 750 and (cmax_x - cmin_x + 1) <= 42 and (cmax_y - cmin_y + 1) <= 48:
                for py, px in comp_c:
                    chip_mask[py, px] = True
        if chip_mask.any():
            for _ in range(3):
                chip_fringe = dilate_3x3(chip_mask) & (~chip_mask) & (y >= 115.0) & (sat <= 0.25) & ((y - rm34) >= 24.0)
                if not chip_fringe.any():
                    break
                chip_mask |= chip_fringe
            scratches_repaired += int(chip_mask.sum())

    # Pass 4: Compact high-chroma foreign red/blue ink marks sitting on or beside neutral light clothing
    foreign_ink_mask = np.zeros((h, w), dtype=bool)
    if is_colour:
        rf_i = rgb[:, :, 0].astype(np.float32)
        gf_i = rgb[:, :, 1].astype(np.float32)
        bf_i = rgb[:, :, 2].astype(np.float32)
        red_ex = rf_i - np.maximum(gf_i, bf_i)
        blue_ex = bf_i - np.maximum(rf_i, gf_i)
        sat_c_int = build_integral_image(sat)
        ring_sat34 = ring_mean_map(sat_c_int, h, w, 12, 34)
        ink_seed = (
            (~scratch_mask) & (~glare_mask) & (~chip_mask) & (~inside_face_box)
            & (rm34 >= 110.0) & (ring_sat34 <= 0.28)
            & ((red_ex >= 42.0) | (blue_ex >= 42.0))
        )
        if ink_seed.any():
            iy_c, ix_c = np.nonzero(ink_seed)
            visited_ink = np.zeros((h, w), dtype=bool)
            for sy, sx in zip(iy_c.tolist(), ix_c.tolist()):
                if visited_ink[sy, sx]:
                    continue
                comp_i: List[Tuple[int, int]] = []
                qi = deque([(sy, sx)])
                visited_ink[sy, sx] = True
                imin_x, imax_x, imin_y, imax_y = w, 0, h, 0
                while qi:
                    py, px = qi.popleft()
                    comp_i.append((py, px))
                    if px < imin_x: imin_x = px
                    if px > imax_x: imax_x = px
                    if py < imin_y: imin_y = py
                    if py > imax_y: imax_y = py
                    for ddy, ddx in ((0, -1), (0, 1), (-1, 0), (1, 0)):
                        ny, nx = py + ddy, px + ddx
                        if 0 <= ny < h and 0 <= nx < w and not visited_ink[ny, nx] and ink_seed[ny, nx]:
                            visited_ink[ny, nx] = True
                            qi.append((ny, nx))
                if 6 <= len(comp_i) <= 450 and (imax_x - imin_x + 1) <= 36 and (imax_y - imin_y + 1) <= 36:
                    for py, px in comp_i:
                        foreign_ink_mask[py, px] = True
            if foreign_ink_mask.any():
                for _ in range(2):
                    ink_fringe = dilate_3x3(foreign_ink_mask) & (~foreign_ink_mask) & ((red_ex >= 18.0) | (blue_ex >= 18.0))
                    if not ink_fringe.any():
                        break
                    foreign_ink_mask |= ink_fringe
                stains_repaired += int(foreign_ink_mask.sum())

    defect_mask = scratch_mask | stain_mask | glare_mask | chip_mask | foreign_ink_mask
    total_masked = int(defect_mask.sum())
    if total_masked == 0:
        return rgb.copy(), defect_mask, 0, 0

    if total_masked > int(math.floor(n * 0.35)):
        defect_mask = scratch_mask
        stains_repaired = 0
        total_masked = scratches_repaired
        if total_masked == 0 or total_masked > int(math.floor(n * 0.35)):
            return rgb.copy(), np.zeros((h, w), dtype=bool), 0, 0

    repaired_rgb = inpaint_masked_pixels(rgb, defect_mask)
    return repaired_rgb, defect_mask, scratches_repaired, stains_repaired


def compute_undamaged_structural_metrics(
    y_a: np.ndarray,
    y_b: np.ndarray,
    defect_mask: np.ndarray,
) -> Tuple[float, float]:
    valid = ~defect_mask[::2, ::2]
    a = y_a[::2, ::2][valid].astype(np.float64)
    b = y_b[::2, ::2][valid].astype(np.float64)
    cnt = a.size
    if cnt < 16:
        return 0.0, 0.0
    mu_a = float(a.mean())
    mu_b = float(b.mean())
    da = a - mu_a
    db = b - mu_b
    var_a = float((da * da).mean())
    var_b = float((db * db).mean())
    cov = float((da * db).mean())
    c1 = (0.01 * 255.0) ** 2
    c2 = (0.03 * 255.0) ** 2
    num = (2.0 * mu_a * mu_b + c1) * (2.0 * cov + c2)
    den = (mu_a * mu_a + mu_b * mu_b + c1) * (var_a + var_b + c2)
    ssim = float(num / den) if den > 0.0 else 0.0
    corr = float(cov / (math.sqrt(var_a * var_b) + 1e-8)) if (var_a > 1e-6 and var_b > 1e-6) else 0.0
    return ssim, corr


def apply_chroma_transfer(base_y: np.ndarray, gem_rgb: np.ndarray) -> np.ndarray:
    gf = gem_rgb.astype(np.float32)
    sr, sg, sb = gf[:, :, 0], gf[:, :, 1], gf[:, :, 2]
    sy = 0.2126 * sr + 0.7152 * sg + 0.0722 * sb
    cb = (sb - sy) / 1.8556
    cr = (sr - sy) / 1.5748
    nr = base_y + 1.5748 * cr
    ng = base_y - 0.1873 * cb - 0.4681 * cr
    nb = base_y + 1.8556 * cb
    return np.clip(np.round(np.stack([nr, ng, nb], axis=2)), 0, 255).astype(np.uint8)


def colourise_luminance_preserving(lum: np.ndarray, hue_deg: np.ndarray, sat: np.ndarray) -> np.ndarray:
    l = np.clip(lum, 0.0, 1.0).astype(np.float32)
    s = np.clip(sat, 0.0, 0.85).astype(np.float32)
    h = np.mod(hue_deg, 360.0).astype(np.float32)
    sector = h / 60.0
    i = np.floor(sector).astype(np.int32) % 6
    f = sector - np.floor(sector)
    p = 1.0 - s
    q = 1.0 - (s * f)
    t = 1.0 - (s * (1.0 - f))

    r0 = np.select([i == 0, i == 1, i == 2, i == 3, i == 4], [1.0, q, p, p, t], default=1.0)
    g0 = np.select([i == 0, i == 1, i == 2, i == 3, i == 4], [t, 1.0, 1.0, q, p], default=p)
    b0 = np.select([i == 0, i == 1, i == 2, i == 3, i == 4], [p, p, t, 1.0, 1.0], default=q)

    y0 = np.maximum(0.05, 0.2126 * r0 + 0.7152 * g0 + 0.0722 * b0)
    v = l / y0

    low = v <= 1.0
    excess = np.minimum(1.0, (l - y0) / np.maximum(0.01, 1.0 - y0))
    r1 = np.where(low, r0 * v, r0 + (1.0 - r0) * excess)
    g1 = np.where(low, g0 * v, g0 + (1.0 - g0) * excess)
    b1 = np.where(low, b0 * v, b0 + (1.0 - b0) * excess)

    return np.clip(np.round(np.stack([r1, g1, b1], axis=2) * 255.0), 0, 255).astype(np.uint8)


def apply_deterministic_portrait_colourisation(
    y: np.ndarray,
    face_boxes: List[Dict[str, float]],
) -> np.ndarray:
    h, w = y.shape
    ny = (np.arange(h, dtype=np.float32) / max(1, h))[:, None]
    nx = (np.arange(w, dtype=np.float32) / max(1, w))[None, :]
    lum = y / 255.0

    w_face = np.zeros((h, w), dtype=np.float32)
    w_lip = np.zeros((h, w), dtype=np.float32)
    for fb in face_boxes:
        cx = fb["x"] + fb["w"] * 0.5
        cy = fb["y"] + fb["h"] * 0.5
        rx = max(0.10, fb["w"] * 0.54)
        ry = max(0.12, fb["h"] * 0.56)
        lip_y = fb["y"] + fb["h"] * 0.74
        dx = (nx - cx) / rx
        dy = (ny - cy) / ry
        d2 = dx * dx + dy * dy
        m_face = d2 < 2.2
        if m_face.any():
            w_face = np.maximum(w_face, np.where(m_face, np.exp(-d2 * 1.15), 0.0))
        ldx = (nx - cx) / (rx * 0.34)
        ldy = (ny - lip_y) / (ry * 0.13)
        ld2 = ldx * ldx + ldy * ldy
        m_lip = ld2 < 1.8
        if m_lip.any():
            w_lip = np.maximum(w_lip, np.where(m_lip, np.exp(-ld2 * 1.8), 0.0))

    cdx = (nx - 0.50) / 0.34
    cdy = (ny - 0.44) / 0.36
    c_prior = np.exp(-(cdx * cdx + cdy * cdy) * 1.25)
    skin_weight = np.maximum(w_face, c_prior * 0.85)

    is_skin = (skin_weight >= 0.35) & (lum >= 0.14) & (lum <= 0.92)
    is_dark = (~is_skin) & (lum < 0.20)
    is_cloth = (~is_skin) & (~is_dark) & (ny > 0.68) & (np.abs(nx - 0.50) < 0.42)

    skin_hue = 24.0 - (w_lip * 9.0)
    skin_sat = 0.35 + (w_lip * 0.04)
    skin_sat = np.where(lum < 0.22, skin_sat * (0.72 + ((lum - 0.14) / 0.08) * 0.28), skin_sat)
    skin_sat = np.where(lum > 0.82, skin_sat * np.maximum(0.55, 1.0 - ((lum - 0.82) / 0.14) * 0.45), skin_sat)

    hue = np.where(is_skin, skin_hue, np.where(is_dark, 28.0, np.where(is_cloth, 212.0, 36.0)))
    sat = np.where(is_skin, skin_sat, np.where(is_dark, 0.18, np.where(is_cloth, 0.22, 0.16)))

    return colourise_luminance_preserving(lum, hue, sat)


def calibrate_natural_skin_colourisation(
    rgb: np.ndarray,
    y: np.ndarray,
    face_boxes: List[Dict[str, float]],
    was_monochrome: bool,
) -> np.ndarray:
    h, w = y.shape
    if not face_boxes:
        return rgb

    # Monochrome safety guard first (if B&W input came back nearly grey)
    if was_monochrome:
        roi_all = np.zeros((h, w), dtype=bool)
        for fb in face_boxes:
            x1 = max(0, int(math.floor((fb["x"] + fb["w"] * 0.22) * w)))
            x2 = min(w - 1, int(math.ceil((fb["x"] + fb["w"] * 0.78) * w)))
            y1 = max(0, int(math.floor((fb["y"] + fb["h"] * 0.22) * h)))
            y2 = min(h - 1, int(math.ceil((fb["y"] + fb["h"] * 0.78) * h)))
            roi_all[y1:y2 + 1:2, x1:x2 + 1:2] = True
        roi_all &= (y >= 35.0) & (y <= 235.0)
        if roi_all.any():
            sat_all = compute_hsv_saturation(rgb)[roi_all]
            mean_sat_all = float(sat_all.mean())
            if mean_sat_all < 0.19:
                fb_rgb = apply_deterministic_portrait_colourisation(y, face_boxes).astype(np.float32)
                blend = min(1.0, max(0.55, (0.32 - mean_sat_all) / 0.30))
                out_f = rgb.astype(np.float32) * (1.0 - blend) + fb_rgb * blend
                rgb = np.clip(np.round(out_f), 0, 255).astype(np.uint8)
                y = compute_luma(rgb)

    out = rgb.copy()
    ny_grid = (np.arange(h, dtype=np.float32) / max(1, h))[:, None]
    nx_grid = (np.arange(w, dtype=np.float32) / max(1, w))[None, :]

    # Per-face melanin skin warmth calibration (ensures edges & child faces match centre face parity)
    for fb in face_boxes:
        x1 = max(0, int(math.floor((fb["x"] + fb["w"] * 0.22) * w)))
        x2 = min(w - 1, int(math.ceil((fb["x"] + fb["w"] * 0.78) * w)))
        y1 = max(0, int(math.floor((fb["y"] + fb["h"] * 0.22) * h)))
        y2 = min(h - 1, int(math.ceil((fb["y"] + fb["h"] * 0.78) * h)))
        sub_y = y[y1:y2 + 1, x1:x2 + 1]
        sub_rgb = out[y1:y2 + 1, x1:x2 + 1].astype(np.float32)
        valid_sub = (sub_y >= 35.0) & (sub_y <= 230.0)
        if not valid_sub.any():
            continue

        sr, sg, sb = sub_rgb[:, :, 0][valid_sub], sub_rgb[:, :, 1][valid_sub], sub_rgb[:, :, 2][valid_sub]
        max_c = np.maximum(np.maximum(sr, sg), sb)
        min_c = np.minimum(np.minimum(sr, sg), sb)
        delta = max_c - min_c
        sat = np.where(max_c > 0.0, delta / np.maximum(1.0, max_c), 0.0)
        face_sat = float(sat.mean())

        nz = (max_c > 0.0) & (delta > 0.0) & (sat > 0.03)
        if nz.any():
            r_n, g_n, b_n, d_n, mc_n = sr[nz], sg[nz], sb[nz], delta[nz], max_c[nz]
            hue = np.where(
                mc_n == r_n,
                60.0 * np.fmod((g_n - b_n) / d_n, 6.0),
                np.where(mc_n == g_n, 60.0 * (((b_n - r_n) / d_n) + 2.0), 60.0 * (((r_n - g_n) / d_n) + 4.0)),
            )
            hue = np.where(hue < 0.0, hue + 360.0, hue)
            rad = np.deg2rad(hue)
            face_hue = math.degrees(math.atan2(float(np.sin(rad).sum()), float(np.cos(rad).sum())))
            if face_hue < 0.0:
                face_hue += 360.0
        else:
            face_hue = 24.0

        # Guard already-colour photos: NEVER paint warm skin chroma onto cool/navy garments or glare false-positives
        if not was_monochrome:
            warm_skin_frac = float(((sr >= (sg - 6.0)) & (sr >= (sb + 8.0))).mean())
            if warm_skin_frac < 0.35 or (60.0 <= face_hue <= 315.0):
                continue

        needs_sat = face_sat < 0.22 or face_sat > 0.48
        needs_hue = face_hue < 14.0 or face_hue > 36.0
        if not needs_sat and not needs_hue:
            continue

        target_hue = 24.0 if needs_hue else max(18.0, min(30.0, face_hue))
        target_sat = 0.34 if face_sat < 0.22 else (0.38 if face_sat > 0.48 else face_sat)

        cx = fb["x"] + fb["w"] * 0.5
        cy = fb["y"] + fb["h"] * 0.5
        rx = max(0.05, fb["w"] * 0.46)
        ry = max(0.06, fb["h"] * 0.46)
        dx = (nx_grid - cx) / rx
        dy = (ny_grid - cy) / ry
        d2 = dx * dx + dy * dy
        lum_cur = compute_luma(out)
        # Apply inside face ellipse on skin-luminance pixels (avoid pure white garments, pitch-black hair/eyes & cool garments)
        min_px = out.min(axis=2)
        max_px = out.max(axis=2)
        is_white_garment = (min_px > 185) & ((max_px - min_px) < 18)
        face_region = (d2 <= 1.05) & (lum_cur >= 35.0) & (lum_cur <= 228.0) & (~is_white_garment)
        if not was_monochrome:
            is_warm_px = out[:, :, 0].astype(np.float32) >= (out[:, :, 2].astype(np.float32) + 6.0)
            face_region &= is_warm_px
        if not face_region.any():
            continue

        steered = colourise_luminance_preserving(
            lum_cur / 255.0,
            np.full((h, w), target_hue, dtype=np.float32),
            np.full((h, w), target_sat, dtype=np.float32),
        ).astype(np.float32)
        w_blend = np.clip(np.exp(-d2 * 1.15) * 0.90, 0.0, 0.90)[:, :, None]
        blended = out.astype(np.float32) * (1.0 - w_blend) + steered * w_blend
        out[face_region] = np.clip(np.round(blended[face_region]), 0, 255).astype(np.uint8)

    return out


def neutralise_bright_garment_stains(
    work: np.ndarray,
    face_boxes: Optional[List[Dict[str, float]]] = None,
) -> np.ndarray:
    """
    Remove brownish/greyish moisture stains on light neutral shirts & fabrics via low-frequency
    local-vs-ring offset correction so crisp shirt stripes and weaves stay 100% intact.
    """
    h, w, _ = work.shape
    if h < 96 or w < 96:
        return work

    r_f = np.clip(work[:, :, 0], 0.0, 255.0)
    g_f = np.clip(work[:, :, 1], 0.0, 255.0)
    b_f = np.clip(work[:, :, 2], 0.0, 255.0)
    lum = (0.2126 * r_f + 0.7152 * g_f + 0.0722 * b_f).astype(np.float32)

    sat_lum = build_integral_image(lum)
    sat_r = build_integral_image(r_f)
    sat_g = build_integral_image(g_f)
    sat_b = build_integral_image(b_f)

    loc_y = box_mean_map(sat_lum, h, w, 4)
    loc_r = box_mean_map(sat_r, h, w, 4)
    loc_g = box_mean_map(sat_g, h, w, 4)
    loc_b = box_mean_map(sat_b, h, w, 4)

    ring_y = ring_mean_map(sat_lum, h, w, 26, 62)
    ring_r = ring_mean_map(sat_r, h, w, 26, 62)
    ring_g = ring_mean_map(sat_g, h, w, 26, 62)
    ring_b = ring_mean_map(sat_b, h, w, 26, 62)

    max_ring = np.maximum(np.maximum(ring_r, ring_g), ring_b)
    min_ring = np.minimum(np.minimum(ring_r, ring_g), ring_b)
    ring_sat = np.where(max_ring > 1.0, (max_ring - min_ring) / np.maximum(1.0, max_ring), 0.0)

    max_px = np.maximum(np.maximum(r_f, g_f), b_f)
    min_px = np.minimum(np.minimum(r_f, g_f), b_f)
    px_sat = np.where(max_px > 1.0, (max_px - min_px) / np.maximum(1.0, max_px), 0.0)
    is_rich_warm_skin = (r_f >= 60.0) & (r_f > g_f) & (g_f >= b_f) & ((r_f - b_f) >= 34.0) & (px_sat >= 0.28)
    not_face = np.ones((h, w), dtype=bool)
    if face_boxes:
        ny_g = (np.arange(h, dtype=np.float32) / max(1, h))[:, None]
        nx_g = (np.arange(w, dtype=np.float32) / max(1, w))[None, :]
        for fb in face_boxes:
            cx = fb["x"] + fb["w"] * 0.5
            cy = fb["y"] + fb["h"] * 0.5
            rx = max(0.05, fb["w"] * 0.72)
            ry = max(0.06, fb["h"] * 0.78)
            not_face &= (((nx_g - cx) / rx) ** 2 + ((ny_g - cy) / ry) ** 2) > 1.0

    delta_luma = ring_y - loc_y
    stain_field = (
        (ring_y >= 132.0)
        & (ring_sat <= 0.24)
        & (delta_luma >= 6.5)
        & (delta_luma <= 68.0)
        & (~is_rich_warm_skin)
        & not_face
    )
    if not stain_field.any():
        return work

    alpha = np.where(stain_field, np.clip((delta_luma - 5.5) / 28.0, 0.0, 0.92), 0.0).astype(np.float32)
    if HAS_CV2 and cv2 is not None:
        alpha = cv2.GaussianBlur(alpha, (9, 9), 2.5)
    alpha3 = alpha[:, :, None]

    diff_rgb = np.stack([ring_r - loc_r, ring_g - loc_g, ring_b - loc_b], axis=2)
    diff_rgb = np.clip(diff_rgb, -4.0, 62.0)
    out = np.clip(work + alpha3 * diff_rgb, 0.0, 255.0)

    # Neutral striped-shirt yellow/brown moisture cast cleaner (pulls warm smudge cast toward neutral shirt luma)
    r_o = out[:, :, 0]
    g_o = out[:, :, 1]
    b_o = out[:, :, 2]
    max_o = np.maximum(np.maximum(r_o, g_o), b_o)
    min_o = np.minimum(np.minimum(r_o, g_o), b_o)
    px_sat_o = np.where(max_o > 1.0, (max_o - min_o) / np.maximum(1.0, max_o), 0.0)
    lum_o = (0.2126 * r_o + 0.7152 * g_o + 0.0722 * b_o)[:, :, None]
    warm_cast = r_o - b_o
    smudge_chroma = (
        (ring_y >= 122.0)
        & (ring_sat <= 0.22)
        & (px_sat_o <= 0.28)
        & (warm_cast > 6.5)
        & (~is_rich_warm_skin)
        & not_face
    )
    if smudge_chroma.any():
        d_alpha = np.where(smudge_chroma, np.clip((warm_cast - 6.0) / 18.0, 0.0, 0.78), 0.0).astype(np.float32)
        if HAS_CV2 and cv2 is not None:
            d_alpha = cv2.GaussianBlur(d_alpha, (9, 9), 2.5)
        da3 = d_alpha[:, :, None]
        out = out * (1.0 - da3) + lum_o * da3

    return np.clip(out, 0.0, 255.0)


def apply_dark_channel_glare_dehaze(
    work: np.ndarray,
    p2: float,
    face_boxes: Optional[List[Dict[str, float]]] = None,
) -> np.ndarray:
    """
    Remove milky glass reflection veils in upper/shadow backgrounds using a dark-channel transmission
    estimate while strictly locking expanded face boxes, warm skin, and neutral bright garments.
    """
    if not HAS_CV2 or cv2 is None:
        return work
    h, w, _ = work.shape
    if h < 96 or w < 96:
        return work

    min_ch = work.min(axis=2)
    upper_dark_p10 = float(np.percentile(min_ch[:max(1, h // 2), :], 10.0))
    if p2 < 34.0 and upper_dark_p10 < 40.0:
        return work

    kernel = np.ones((15, 15), np.uint8)
    dark_ch = cv2.erode(min_ch, kernel)
    uh = max(1, int(h * 0.60))
    u_dark = dark_ch[:uh, :]
    thresh = float(np.percentile(u_dark, 85.0))
    veil_mask = u_dark >= thresh
    if int(veil_mask.sum()) < 16:
        return work

    u_work = work[:uh, :, :]
    a_r = min(235.0, max(155.0, float(np.percentile(u_work[:, :, 0][veil_mask], 95.0))))
    a_g = min(235.0, max(155.0, float(np.percentile(u_work[:, :, 1][veil_mask], 95.0))))
    a_b = min(235.0, max(155.0, float(np.percentile(u_work[:, :, 2][veil_mask], 95.0))))
    air = np.array([a_r, a_g, a_b], dtype=np.float32)

    norm_min = (work / air[None, None, :]).min(axis=2)
    t_raw = 1.0 - 0.70 * cv2.erode(norm_min, kernel)
    t = cv2.GaussianBlur(t_raw.astype(np.float32), (41, 41), 0)
    t = np.clip(t, 0.36, 1.0)

    # Protect faces, warm skin & bright neutral garments completely from dehaze contrast darkening
    protect = np.zeros((h, w), dtype=np.float32)
    if face_boxes:
        for fb in face_boxes:
            px = max(6, int(round(fb["w"] * w * 0.15)))
            py = max(6, int(round(fb["h"] * h * 0.15)))
            fx1 = max(0, int(math.floor(fb["x"] * w)) - px)
            fx2 = min(w, int(math.ceil((fb["x"] + fb["w"]) * w)) + px)
            fy1 = max(0, int(math.floor(fb["y"] * h)) - py)
            fy2 = min(h, int(math.ceil((fb["y"] + fb["h"]) * h)) + py)
            if fx2 > fx1 and fy2 > fy1:
                protect[fy1:fy2, fx1:fx2] = 1.0

    r_f, g_f, b_f = work[:, :, 0], work[:, :, 1], work[:, :, 2]
    max_c = np.maximum(np.maximum(r_f, g_f), b_f)
    min_c = np.minimum(np.minimum(r_f, g_f), b_f)
    sat = np.where(max_c > 1.0, (max_c - min_c) / np.maximum(1.0, max_c), 0.0)
    lum = 0.2126 * r_f + 0.7152 * g_f + 0.0722 * b_f
    is_skin = (r_f >= 55.0) & (r_f > g_f) & (g_f >= b_f) & ((r_f - b_f) >= 26.0)
    is_bright_neutral = (lum >= 155.0) & (sat <= 0.24)
    protect[(is_skin | is_bright_neutral)] = 1.0
    protect = cv2.GaussianBlur(protect, (25, 25), 0)
    t = t * (1.0 - protect) + 1.0 * protect

    dehazed = np.clip((work - air[None, None, :]) / t[:, :, None] + air[None, None, :], 0.0, 255.0)
    return np.clip(work * 0.38 + dehazed * 0.62, 0.0, 255.0)


def apply_inhouse_archival_polish(
    rgb: np.ndarray,
    is_colour: bool,
    face_boxes: Optional[List[Dict[str, float]]] = None,
) -> np.ndarray:
    h, w, _ = rgb.shape
    y = compute_luma(rgb)
    iy0, iy1 = max(0, int(h * 0.15)), min(h, int(h * 0.85))
    ix0, ix1 = max(0, int(w * 0.15)), min(w, int(w * 0.85))
    interior_y = y[iy0:iy1, ix0:ix1] if (iy1 - iy0 >= 32 and ix1 - ix0 >= 32) else y
    sample = interior_y[::2, ::2].ravel()
    if sample.size < 64:
        return rgb
    p2 = float(np.percentile(sample, 2.0))
    p98 = float(np.percentile(sample, 98.0))

    sat = compute_hsv_saturation(rgb)
    bright_neutral = (y >= 165.0) & (sat <= 0.30)
    neutral_cast = 0.0
    m_r = m_g = m_b = m_gray = 0.0
    if int(bright_neutral.sum()) >= 48:
        bn = rgb[bright_neutral].astype(np.float32)
        m_r, m_g, m_b = float(bn[:, 0].mean()), float(bn[:, 1].mean()), float(bn[:, 2].mean())
        m_gray = 0.2126 * m_r + 0.7152 * m_g + 0.0722 * m_b
        neutral_cast = max(abs(m_r - m_gray), abs(m_g - m_gray), abs(m_b - m_gray))

    needs_wb = is_colour and neutral_cast >= 7.0 and m_r > 1.0 and m_g > 1.0 and m_b > 1.0
    needs_dehaze = (p2 >= 34.0) and ((p98 - p2) < 176.0)
    if not needs_wb and not needs_dehaze:
        return rgb

    work = rgb.astype(np.float32)

    if needs_wb:
        g_r = min(1.26, max(0.78, m_gray / max(1.0, m_r)))
        g_g = min(1.26, max(0.78, m_gray / max(1.0, m_g)))
        g_b = min(1.26, max(0.78, m_gray / max(1.0, m_b)))
        wb_gain = np.array([
            1.0 + 0.92 * (g_r - 1.0),
            1.0 + 0.92 * (g_g - 1.0),
            1.0 + 0.92 * (g_b - 1.0),
        ], dtype=np.float32)
        work = np.clip(work * wb_gain[None, None, :], 0.0, 255.0)

    if needs_dehaze:
        shift = min(36.0, max(0.0, (p2 - 8.0) * 0.72))
        scale = 248.0 / max(40.0, p98 - shift)
        stretched = np.clip((work - shift) * scale, 0.0, 255.0)
        work = np.clip(work * 0.36 + stretched * 0.64, 0.0, 255.0)

    if is_colour:
        work = neutralise_bright_garment_stains(work, face_boxes)
        work = apply_dark_channel_glare_dehaze(work, p2, face_boxes)

    if HAS_CV2 and cv2 is not None:
        w_u8 = np.clip(np.round(work), 0, 255).astype(np.uint8)
        lab = cv2.cvtColor(w_u8, cv2.COLOR_RGB2LAB)
        l_ch, a_ch, b_ch = cv2.split(lab)
        clahe = cv2.createCLAHE(clipLimit=1.25, tileGridSize=(8, 8))
        l_eq = clahe.apply(l_ch)
        lab_eq = cv2.merge([l_eq, a_ch, b_ch])
        clahe_rgb = cv2.cvtColor(lab_eq, cv2.COLOR_LAB2RGB).astype(np.float32)
        clahe_blend = np.full((h, w, 1), 0.16, dtype=np.float32)
        if face_boxes:
            for fb in face_boxes:
                pad_x = max(6, int(round(fb["w"] * w * 0.12)))
                pad_y = max(6, int(round(fb["h"] * h * 0.12)))
                fx1 = max(0, int(math.floor(fb["x"] * w)) - pad_x)
                fx2 = min(w, int(math.ceil((fb["x"] + fb["w"]) * w)) + pad_x)
                fy1 = max(0, int(math.floor(fb["y"] * h)) - pad_y)
                fy2 = min(h, int(math.ceil((fb["y"] + fb["h"]) * h)) + pad_y)
                if fx2 > fx1 and fy2 > fy1:
                    clahe_blend[fy1:fy2, fx1:fx2, 0] = 0.0
        work = np.clip(work * (1.0 - clahe_blend) + clahe_rgb * clahe_blend, 0.0, 255.0)

    padded = np.pad(work, ((1, 1), (1, 1), (0, 0)), mode="edge")
    blur3 = np.zeros_like(work)
    for dy in range(3):
        for dx in range(3):
            blur3 += padded[dy:dy + h, dx:dx + w, :]
    blur3 /= 9.0
    detail = np.clip(work - blur3, -20.0, 20.0)
    work = np.clip(work + 0.50 * detail, 0.0, 255.0)

    return np.clip(np.round(work), 0, 255).astype(np.uint8)


def cmd_preclean(args: argparse.Namespace) -> None:
    opts = json.loads(args.options_json) if args.options_json else {}
    auto_frame = bool(opts.get("auto_frame", True))
    max_dim = max(128, int(opts.get("max_dim", 1024)))
    provided_boxes = sanitise_face_boxes(opts.get("face_boxes", []))

    with Image.open(args.input) as im:
        exif = im.getexif()
        orientation = int(exif.get(274, 1)) if exif else 1
        exif_rotated = orientation > 1
        transposed = ImageOps.exif_transpose(im)
        rgb_img = transposed.convert("RGB")

    w, h = rgb_img.size
    if w > max_dim or h > max_dim:
        scale = min(max_dim / max(1, w), max_dim / max(1, h))
        new_w = max(64, int(round(w * scale)))
        new_h = max(64, int(round(h * scale)))
        rgb_img = rgb_img.resize((new_w, new_h), Image.Resampling.LANCZOS)

    rgb = np.array(rgb_img, dtype=np.uint8)
    border_trimmed = False
    face_boxes = provided_boxes
    if auto_frame:
        trimmed, left, top, cw, ch = detect_uniform_outer_border(rgb)
        if trimmed:
            old_h, old_w, _ = rgb.shape
            rgb = rgb[top:top + ch, left:left + cw].copy()
            face_boxes = remap_face_boxes_after_crop(face_boxes, old_w, old_h, left, top, cw, ch)
            border_trimmed = True
        else:
            framed, framed_rgb, remapped = detect_picture_frame_border(rgb, face_boxes)
            if framed:
                rgb = framed_rgb
                face_boxes = remapped
                border_trimmed = True

    h, w, _ = rgb.shape
    Image.fromarray(rgb, mode="RGB").save(args.orig_out, format="JPEG", quality=95)

    y = compute_luma(rgb)
    sat = compute_hsv_saturation(rgb)
    mean_sat_before = float(sat[::2, ::2].mean()) if sat.size > 0 else 0.0

    if not face_boxes:
        face_boxes = detect_portrait_face_boxes(rgb, y, mean_sat_before >= 0.14)
    face_count = max(1, len(face_boxes))
    recommended_preset = "group_celebration" if face_count >= 2 else "vintage_portrait"

    rgb_dg, y_dg = apply_gentle_deglare(rgb, y, sat)
    sat_dg = compute_hsv_saturation(rgb_dg)

    if args.skip_inpaint:
        repaired_rgb = rgb_dg
        defect_mask = np.zeros((h, w), dtype=bool)
        scratches_repaired = 0
        stains_repaired = 0
    else:
        repaired_rgb, defect_mask, scratches_repaired, stains_repaired = eradicate_scratches_and_stains(
            rgb_dg, y_dg, sat_dg, face_boxes, mean_sat_before >= 0.14
        )

    Image.fromarray(repaired_rgb, mode="RGB").save(args.preclean_out, format="JPEG", quality=95)
    if args.clean_png_out:
        Image.fromarray(repaired_rgb, mode="RGB").save(args.clean_png_out, format="PNG", compress_level=1)
    mask_u8 = (defect_mask.astype(np.uint8)) * 255
    Image.fromarray(mask_u8, mode="L").save(args.mask_out, format="PNG", compress_level=1)

    engine = "python_cv2_numpy" if HAS_CV2 else "python_pillow_numpy"
    print(json.dumps({
        "ok": True,
        "engine": engine,
        "width": int(w),
        "height": int(h),
        "mean_sat_before": round(mean_sat_before, 6),
        "face_count": int(face_count),
        "face_boxes": face_boxes,
        "recommended_preset": recommended_preset,
        "scratches_repaired": int(scratches_repaired),
        "stains_repaired": int(stains_repaired),
        "border_trimmed": bool(border_trimmed),
        "exif_rotated": bool(exif_rotated),
    }))


def compute_best_structural_alignment(
    clean_y: np.ndarray,
    gem_y: np.ndarray,
    defect_mask: np.ndarray,
) -> Tuple[float, float, float, float, float]:
    """Return (ssim0, corr0, best_ssim, best_corr, best_margin) across direct and interior-cropped margins."""
    ssim0, corr0 = compute_undamaged_structural_metrics(clean_y, gem_y, defect_mask)
    best_ssim = ssim0
    best_corr = corr0
    best_margin = 0.0
    h, w = clean_y.shape
    if h < 64 or w < 64:
        return ssim0, corr0, best_ssim, best_corr, best_margin

    empty_mask = np.zeros_like(defect_mask)
    y_u8 = Image.fromarray(np.clip(np.round(clean_y), 0, 255).astype(np.uint8), mode="L")
    for margin in (0.05, 0.09, 0.13):
        mx = int(round(w * margin))
        my = int(round(h * margin))
        cw = w - (2 * mx)
        ch = h - (2 * my)
        if cw < 32 or ch < 32:
            continue
        cropped = y_u8.crop((mx, my, mx + cw, my + ch)).resize((w, h), Image.Resampling.BILINEAR)
        crop_y = np.asarray(cropped, dtype=np.float32)
        m_ssim, m_corr = compute_undamaged_structural_metrics(crop_y, gem_y, empty_mask)
        if m_corr > best_corr:
            best_corr = m_corr
            best_ssim = max(best_ssim, m_ssim)
            best_margin = margin

    # Asymmetric frame/border crop alignment (handles real physical wooden frames cropped unequally on 4 sides)
    if best_ssim < 0.70 and best_corr < 0.66:
        gem_u8 = np.clip(np.round(gem_y), 0, 255).astype(np.uint8)
        if HAS_CV2 and cv2 is not None:
            scale_s = min(1.0, 160.0 / max(w, h))
            sw = max(32, int(round(w * scale_s)))
            sh = max(32, int(round(h * scale_s)))
            clean_s = cv2.resize(np.clip(np.round(clean_y), 0, 255).astype(np.uint8), (sw, sh), interpolation=cv2.INTER_AREA)
            gem_s = cv2.resize(gem_u8, (sw, sh), interpolation=cv2.INTER_AREA)

            # Match inner 62% of Gemini output across candidate scales to locate asymmetric crop bounds
            pad_f = 0.19
            tx0 = int(round(sw * pad_f))
            ty0 = int(round(sh * pad_f))
            tx1 = max(tx0 + 16, int(round(sw * (1.0 - pad_f))))
            ty1 = max(ty0 + 16, int(round(sh * (1.0 - pad_f))))
            tpl_base = gem_s[ty0:ty1, tx0:tx1]

            best_tm_val = -1.0
            best_box: Optional[Tuple[int, int, int, int]] = None
            for sc in (0.72, 0.78, 0.84, 0.90, 0.96):
                tw = max(16, int(round(tpl_base.shape[1] * sc)))
                th = max(16, int(round(tpl_base.shape[0] * sc)))
                if tw >= sw - 2 or th >= sh - 2:
                    continue
                tpl = cv2.resize(tpl_base, (tw, th), interpolation=cv2.INTER_AREA)
                res = cv2.matchTemplate(clean_s, tpl, cv2.TM_CCOEFF_NORMED)
                _, max_val, _, max_loc = cv2.minMaxLoc(res)
                if float(max_val) > best_tm_val:
                    best_tm_val = float(max_val)
                    full_cw = int(round(w * sc))
                    full_ch = int(round(h * sc))
                    ox = int(round((max_loc[0] / scale_s) - (pad_f * full_cw)))
                    oy = int(round((max_loc[1] / scale_s) - (pad_f * full_ch)))
                    ox = max(0, min(w - 32, ox))
                    oy = max(0, min(h - 32, oy))
                    ex = min(w, ox + full_cw)
                    ey = min(h, oy + full_ch)
                    if (ex - ox) >= 32 and (ey - oy) >= 32:
                        best_box = (ox, oy, ex, ey)

            if best_box is not None and best_tm_val >= 0.45:
                ox, oy, ex, ey = best_box
                cropped = y_u8.crop((ox, oy, ex, ey)).resize((w, h), Image.Resampling.BILINEAR)
                crop_y = np.asarray(cropped, dtype=np.float32)
                m_ssim, m_corr = compute_undamaged_structural_metrics(crop_y, gem_y, empty_mask)
                if m_corr > best_corr:
                    best_corr = m_corr
                    best_ssim = max(best_ssim, m_ssim)
                    best_margin = max(0.05, round(1.0 - min((ex - ox) / max(1, w), (ey - oy) / max(1, h)), 3))
        else:
            for ml in (0.0, 0.06, 0.12):
                for mr in (0.0, 0.06, 0.12):
                    for mt in (0.0, 0.08, 0.14):
                        for mb in (0.0, 0.08, 0.14):
                            if ml == mr == mt == mb:
                                continue
                            ox = int(round(w * ml))
                            ex = w - int(round(w * mr))
                            oy = int(round(h * mt))
                            ey = h - int(round(h * mb))
                            if (ex - ox) < 32 or (ey - oy) < 32:
                                continue
                            cropped = y_u8.crop((ox, oy, ex, ey)).resize((w, h), Image.Resampling.BILINEAR)
                            crop_y = np.asarray(cropped, dtype=np.float32)
                            m_ssim, m_corr = compute_undamaged_structural_metrics(crop_y, gem_y, empty_mask)
                            if m_corr > best_corr:
                                best_corr = m_corr
                                best_ssim = max(best_ssim, m_ssim)
                                best_margin = max(0.05, ml, mr, mt, mb)
    return ssim0, corr0, best_ssim, best_corr, best_margin


def cmd_finalise(args: argparse.Namespace) -> None:
    opts = json.loads(args.options_json) if args.options_json else {}
    colourise = bool(opts.get("colourise", True))
    mean_sat_before = float(opts.get("mean_sat_before", 0.0))
    face_boxes = sanitise_face_boxes(opts.get("face_boxes", []))

    with Image.open(args.preclean_in) as im:
        clean_rgb = np.array(im.convert("RGB"), dtype=np.uint8)
    with Image.open(args.mask_in) as mim:
        defect_mask = np.array(mim.convert("L"), dtype=np.uint8) > 127

    h, w, _ = clean_rgb.shape
    clean_y = compute_luma(clean_rgb)

    out_rgb = clean_rgb.copy()
    tier = "sovereign_python_numpy"
    used_gemini = False
    gemini_frame_cropped = False

    if args.gemini_in and Path(args.gemini_in).is_file():
        try:
            with Image.open(args.gemini_in) as gim:
                gem_img = gim.convert("RGB")
                if gem_img.size != (w, h):
                    gem_img = gem_img.resize((w, h), Image.Resampling.LANCZOS)
                gem_rgb = np.array(gem_img, dtype=np.uint8)
            gem_y = compute_luma(gem_rgb)
            ssim0, corr0, best_ssim, best_corr, best_margin = compute_best_structural_alignment(
                clean_y, gem_y, defect_mask
            )
            if colourise:
                if best_ssim >= 0.70 or best_corr >= 0.66:
                    out_rgb = gem_rgb
                    tier = "neural_gemini"
                    used_gemini = True
                    gemini_frame_cropped = bool(best_margin > 0.0 and best_corr >= (corr0 + 0.06))
                elif mean_sat_before < 0.14 and corr0 >= 0.65:
                    out_rgb = apply_chroma_transfer(clean_y, gem_rgb)
                    tier = "neural_gemini_chroma_locked"
                    used_gemini = True
            else:
                if best_ssim >= 0.70 or best_corr >= 0.66:
                    out_rgb = gem_rgb
                    tier = "neural_gemini"
                    used_gemini = True
                    gemini_frame_cropped = bool(best_margin > 0.0 and best_corr >= (corr0 + 0.06))
        except Exception:
            pass

    if colourise:
        out_y = compute_luma(out_rgb)
        if not used_gemini:
            if mean_sat_before < 0.14:
                out_rgb = apply_deterministic_portrait_colourisation(out_y, face_boxes)
            else:
                out_rgb = apply_inhouse_archival_polish(out_rgb, True, face_boxes)
                out_y = compute_luma(out_rgb)
                lum3 = out_y[:, :, None]
                out_f = lum3 + (out_rgb.astype(np.float32) - lum3) * 1.08
                out_rgb = np.clip(np.round(out_f), 0, 255).astype(np.uint8)
            out_y = compute_luma(out_rgb)
        if (not used_gemini) or (mean_sat_before < 0.14):
            out_rgb = calibrate_natural_skin_colourisation(out_rgb, out_y, face_boxes, mean_sat_before < 0.14)
        else:
            sat_map = compute_hsv_saturation(out_rgb)
            mean_sat_out = float(sat_map[::2, ::2].mean()) if sat_map.size > 0 else 0.0
            if mean_sat_out > 0.65:
                factor = 0.50 / mean_sat_out
                lum3 = out_y[:, :, None]
                out_f = lum3 + (out_rgb.astype(np.float32) - lum3) * factor
                out_rgb = np.clip(np.round(out_f), 0, 255).astype(np.uint8)
    else:
        lum_mono = np.clip(np.round(compute_luma(out_rgb)), 0, 255).astype(np.uint8)
        out_rgb = np.stack([lum_mono, lum_mono, lum_mono], axis=2)

    Image.fromarray(out_rgb, mode="RGB").save(args.output, format="PNG", compress_level=6)
    engine = "python_cv2_numpy" if HAS_CV2 else "python_pillow_numpy"
    print(json.dumps({
        "ok": True,
        "engine": engine,
        "tier": tier,
        "gemini_frame_cropped": bool(gemini_frame_cropped),
    }))


def main() -> int:
    parser = argparse.ArgumentParser(description="Heritage Photo Restore Python Accelerator")
    parser.add_argument("--mode", required=True, choices=["preclean", "finalise"])
    parser.add_argument("--input", default="")
    parser.add_argument("--orig-out", default="")
    parser.add_argument("--preclean-out", default="")
    parser.add_argument("--clean-png-out", default="")
    parser.add_argument("--mask-out", default="")
    parser.add_argument("--skip-inpaint", action="store_true")
    parser.add_argument("--preclean-in", default="")
    parser.add_argument("--mask-in", default="")
    parser.add_argument("--gemini-in", default="")
    parser.add_argument("--output", default="")
    parser.add_argument("--options-json", default="{}")
    args = parser.parse_args()

    if args.mode == "preclean":
        cmd_preclean(args)
    else:
        cmd_finalise(args)
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}), file=sys.stderr)
        sys.exit(1)
