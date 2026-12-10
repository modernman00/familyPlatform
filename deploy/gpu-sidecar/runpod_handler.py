#!/usr/bin/env python3
"""
ATG Sovereign Living Motion — RunPod Serverless Handler.

Wraps `liveportrait_sadtalker_runner.py` for RunPod Serverless GPU workers (`shell=False`).
Returns `{status: "completed", backend: ..., video_base64: ...}`.
"""

from __future__ import annotations

import base64
import os
import re
import subprocess
import sys
import tempfile
from pathlib import Path
from typing import Any, Dict


def _decode_data_uri(data_uri: str, allowed_prefixes: tuple[str, ...]) -> tuple[bytes, str]:
    m = re.match(r"^data:([a-z0-9/+.+-]+)(?:;[a-z0-9=.,\s-]+)*;base64,([A-Za-z0-9+/=\r\n]+)$", (data_uri or "").strip(), re.I)
    if not m:
        raise ValueError("Invalid data URI")
    mime = m.group(1).lower()
    if not any(mime.startswith(p) for p in allowed_prefixes):
        raise ValueError(f"Unsupported MIME type: {mime}")
    raw = base64.b64decode(m.group(2), validate=True)
    ext = {"image/jpeg": "jpg", "image/png": "png", "image/webp": "webp", "audio/wav": "wav", "audio/mpeg": "mp3"}.get(mime, "bin")
    return raw, ext


def handler(job: Dict[str, Any]) -> Dict[str, Any]:
    payload = job.get("input") if isinstance(job, dict) else None
    if not isinstance(payload, dict):
        return {"status": "failed", "error": "Invalid job input payload."}

    with tempfile.TemporaryDirectory(prefix="atg_runpod_") as tmp_dir:
        work = Path(tmp_dir)
        img_bytes, img_ext = _decode_data_uri(str(payload.get("image_data_uri") or ""), ("image/",))
        img_path = work / f"src.{img_ext}"
        img_path.write_bytes(img_bytes)

        aud_arg = ""
        raw_audio = str(payload.get("audio_base64") or "").strip()
        if raw_audio:
            aud_bytes, aud_ext = _decode_data_uri(raw_audio, ("audio/", "video/"))
            aud_path = work / f"aud.{aud_ext}"
            aud_path.write_bytes(aud_bytes)
            aud_arg = str(aud_path)

        out_mp4 = work / "out.mp4"
        runner = Path(__file__).resolve().parent / "liveportrait_sadtalker_runner.py"
        argv = [
            sys.executable,
            str(runner),
            "--image",
            str(img_path),
            "--audio",
            aud_arg,
            "--output",
            str(out_mp4),
            "--preset",
            str(payload.get("motion_preset") or "warm_smile")[:40],
            "--duration",
            str(float(payload.get("duration_sec") or 4.0)),
            "--group",
            "1" if payload.get("group_photo") else "0",
            "--output-format",
            "story_9_16" if payload.get("output_format") == "story_9_16" else "portrait",
        ]
        subprocess.run(argv, check=True, shell=False, env=os.environ.copy(), timeout=240)
        mp4_b64 = base64.b64encode(out_mp4.read_bytes()).decode("ascii")

    return {
        "status": "completed",
        "backend": "liveportrait_sadtalker_sovereign",
        "video_base64": mp4_b64,
    }


if __name__ == "__main__":
    import runpod

    runpod.serverless.start({"handler": handler})
