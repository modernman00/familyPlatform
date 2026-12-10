"""
ATG Sovereign Living Motion — One-Command Modal Serverless GPU App.

Deploy with:
    modal secret create atg-sidecar-secret ATG_VIDEO_SIDECAR_TOKEN=<32-byte-random-hex>
    modal deploy deploy/gpu-sidecar/modal_app.py

Scales to zero when idle ($0 idle cost), holds LivePortrait + SadTalker weights on
a persistent Modal Volume (`/data/models`), and exposes the exact FamilyPlatform
`ATG_VIDEO_SIDECAR_URL` HTTP + Bearer + HMAC-SHA256 contract with inline MP4 return.
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import json
import os
import re
import subprocess
import sys
import tempfile
import time
from pathlib import Path
from typing import Any, Dict

import modal

app = modal.App("atg-living-motion-sidecar")

models_vol = modal.Volume.from_name("atg-gpu-models", create_if_missing=True)

image = (
    modal.Image.from_registry("nvidia/cuda:12.1.1-cudnn8-runtime-ubuntu22.04", add_python="3.10")
    .apt_install("ffmpeg", "git", "libgl1", "libglib2.0-0", "libsm6", "libxext6")
    .pip_install(
        "torch==2.4.1",
        "torchvision==0.19.1",
        "torchaudio==2.4.1",
        index_url="https://download.pytorch.org/whl/cu121",
    )
    .pip_install("huggingface_hub>=0.24", "fastapi[standard]")
    .run_commands(
        "git clone --depth 1 https://github.com/KwaiVGI/LivePortrait /opt/LivePortrait",
        "pip install -r /opt/LivePortrait/requirements.txt",
        "git clone --depth 1 https://github.com/OpenTalker/SadTalker /opt/SadTalker",
        "pip install -r /opt/SadTalker/requirements.txt || true",
    )
    .add_local_file(
        str(Path(__file__).resolve().parent / "liveportrait_sadtalker_runner.py"),
        remote_path="/opt/atg-sidecar/liveportrait_sadtalker_runner.py",
    )
)

MAX_TS_SKEW_SEC = 300


def _ensure_models_downloaded() -> None:
    from huggingface_hub import snapshot_download

    lp_weights = Path("/data/models/liveportrait")
    if not (lp_weights / "liveportrait").is_dir():
        lp_weights.mkdir(parents=True, exist_ok=True)
        snapshot_download("KwaiVGI/LivePortrait", local_dir=str(lp_weights), ignore_patterns=["*.git*"])
        models_vol.commit()

    os.system("rm -rf /opt/LivePortrait/pretrained_weights && ln -sfn /data/models/liveportrait /opt/LivePortrait/pretrained_weights")

    st_ckpts = Path("/data/models/sadtalker/checkpoints")
    if not st_ckpts.is_dir() or not any(st_ckpts.iterdir()):
        st_ckpts.mkdir(parents=True, exist_ok=True)
        snapshot_download("vinthony/SadTalker", local_dir="/data/models/sadtalker", ignore_patterns=["*.git*"])
        models_vol.commit()


def _verify_auth(auth_header: str, sig_header: str, ts_header: str, raw_body: bytes) -> bool:
    expected = os.environ.get("ATG_VIDEO_SIDECAR_TOKEN", "").strip()
    if not expected:
        return True
    if not auth_header.startswith("Bearer "):
        return False
    if not hmac.compare_digest(auth_header[7:].strip(), expected):
        return False

    if sig_header:
        try:
            ts_val = int(ts_header)
        except ValueError:
            return False
        if abs(int(time.time()) - ts_val) > MAX_TS_SKEW_SEC:
            return False
        signed_msg = (ts_header + ".").encode("utf-8") + raw_body
        expected_sig = "sha256=" + hmac.new(expected.encode("utf-8"), signed_msg, hashlib.sha256).hexdigest()
        if not hmac.compare_digest(sig_header.strip(), expected_sig):
            return False
    return True


def _decode_data_uri(data_uri: str, allowed_prefixes: tuple[str, ...]) -> tuple[bytes, str]:
    m = re.match(r"^data:([a-z0-9/+.+-]+)(?:;[a-z0-9=.,\s-]+)*;base64,([A-Za-z0-9+/=\r\n]+)$", (data_uri or "").strip(), re.I)
    if not m:
        raise ValueError("Invalid data URI")
    mime = m.group(1).lower()
    if not any(mime.startswith(p) for p in allowed_prefixes):
        raise ValueError(f"Unsupported MIME: {mime}")
    raw = base64.b64decode(m.group(2), validate=True)
    ext = {"image/jpeg": "jpg", "image/png": "png", "image/webp": "webp", "audio/wav": "wav", "audio/mpeg": "mp3"}.get(mime, "bin")
    return raw, ext


@app.function(
    image=image,
    gpu="L4",
    volumes={"/data/models": models_vol},
    secrets=[modal.Secret.from_name("atg-sidecar-secret")],
    scaledown_window=120,
    timeout=300,
)
@modal.asgi_app()
def fastapi_app() -> Any:
    from fastapi import FastAPI, Request
    from fastapi.responses import JSONResponse

    web = FastAPI(title="ATG Sovereign GPU Sidecar")

    @web.get("/health")
    async def health(request: Request) -> JSONResponse:
        if not _verify_auth(
            request.headers.get("authorization", ""),
            request.headers.get("x-atg-signature", ""),
            request.headers.get("x-atg-timestamp", ""),
            b"",
        ):
            return JSONResponse(status_code=401, content={"status": "error", "error": "Unauthorised"})
        return JSONResponse(
            status_code=200,
            content={
                "status": "ok",
                "service": "atg-living-motion-gpu-sidecar",
                "gpu": "NVIDIA L4 (Modal Serverless)",
                "backend": "liveportrait_sadtalker_sovereign",
                "supports": ["image_to_video", "portrait", "story_9_16", "group_photo", "audio_lip_sync"],
            },
        )

    @web.post("/api/image-to-video")
    async def image_to_video(request: Request) -> JSONResponse:
        raw_body = await request.body()
        if not _verify_auth(
            request.headers.get("authorization", ""),
            request.headers.get("x-atg-signature", ""),
            request.headers.get("x-atg-timestamp", ""),
            raw_body,
        ):
            return JSONResponse(status_code=401, content={"status": "error", "error": "Unauthorised"})

        try:
            payload: Dict[str, Any] = json.loads(raw_body.decode("utf-8"))
        except Exception as exc:
            return JSONResponse(status_code=400, content={"status": "error", "error": f"Invalid JSON: {exc}"})

        _ensure_models_downloaded()

        job_id = str(payload.get("job_id") or "modal_job")
        motion_preset = str(payload.get("motion_preset") or "warm_smile")[:40]
        output_format = "story_9_16" if str(payload.get("output_format") or "") == "story_9_16" else "portrait"
        group_photo = "1" if payload.get("group_photo") else "0"
        duration_sec = str(float(payload.get("duration_sec") or 4.0))

        with tempfile.TemporaryDirectory(prefix="atg_modal_") as tmp_dir:
            work = Path(tmp_dir)
            try:
                img_bytes, img_ext = _decode_data_uri(str(payload.get("image_data_uri") or ""), ("image/",))
            except Exception as exc:
                return JSONResponse(status_code=400, content={"status": "error", "error": f"Invalid image: {exc}"})

            img_path = work / f"src.{img_ext}"
            img_path.write_bytes(img_bytes)

            aud_arg = ""
            raw_audio = str(payload.get("audio_base64") or "").strip()
            if raw_audio:
                try:
                    aud_bytes, aud_ext = _decode_data_uri(raw_audio, ("audio/", "video/"))
                    aud_path = work / f"aud.{aud_ext}"
                    aud_path.write_bytes(aud_bytes)
                    aud_arg = str(aud_path)
                except Exception:
                    aud_arg = ""

            out_mp4 = work / "out.mp4"
            env = os.environ.copy()
            env["SADTALKER_CKPT_DIR"] = "/data/models/sadtalker/checkpoints"
            argv = [
                sys.executable,
                "/opt/atg-sidecar/liveportrait_sadtalker_runner.py",
                "--image",
                str(img_path),
                "--audio",
                aud_arg,
                "--output",
                str(out_mp4),
                "--preset",
                motion_preset,
                "--duration",
                duration_sec,
                "--group",
                group_photo,
                "--output-format",
                output_format,
            ]
            subprocess.run(argv, check=True, shell=False, env=env, timeout=240)
            mp4_bytes = out_mp4.read_bytes()

        return JSONResponse(
            status_code=200,
            content={
                "status": "completed",
                "job_id": job_id,
                "backend": "liveportrait_sadtalker_sovereign",
                "video_base64": base64.b64encode(mp4_bytes).decode("ascii"),
            },
        )

    return web
