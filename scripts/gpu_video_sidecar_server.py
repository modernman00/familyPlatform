#!/usr/bin/env python3
"""
ATG Sovereign Self-Hosted GPU Video Sidecar HTTP Server (ATG_VIDEO_SIDECAR_URL)

Zero-dependency Python 3 stdlib HTTP server speaking the FamilyPlatform Living Motion
Photo-to-Video contract:
  - GET  /health                    -> GPU & backend capability probe
  - POST /api/image-to-video        -> Generate portrait, group-photo, or 9:16 Story MP4
  - GET  /api/jobs/<job_id>         -> Poll async GPU job status
  - GET  /api/jobs/<job_id>/video   -> Download rendered MP4 (Bearer/HMAC authenticated)

Environment variables:
  ATG_SIDECAR_HOST          Bind address (default: 127.0.0.1)
  ATG_SIDECAR_PORT          Bind port (default: 8787)
  ATG_VIDEO_SIDECAR_TOKEN   Optional shared Bearer / HMAC-SHA256 secret
  ATG_SIDECAR_ASYNC         Set to "1" to queue jobs asynchronously (default: "0" sync)
  ATG_SIDECAR_INLINE_B64    Set to "1" to return video_base64 inline on sync completion (default: "0")
  ATG_SIDECAR_STORAGE_DIR   Working directory for staged files & rendered MP4s
  ATG_SIDECAR_TTL_SEC       Auto-purge age in seconds (default: 3600)
  ATG_GPU_I2V_CMD           Optional GPU inference CLI template (shell=False, shlex.split):
                            e.g. "python /opt/wan21/generate.py --image {image} --prompt {prompt} --output {output} --aspect {aspect} --duration {duration}"
"""

import base64
import hashlib
import hmac
import json
import os
import re
import shlex
import shutil
import subprocess
import tempfile
import threading
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any, Dict, Optional, Tuple

JOB_ID_RE = re.compile(r"^[a-zA-Z0-9_\-]{3,96}$")
MAX_BODY_BYTES = 16 * 1024 * 1024  # 16 MB
MAX_TS_SKEW_SEC = 300

STORAGE_DIR = Path(
    os.environ.get("ATG_SIDECAR_STORAGE_DIR", "").strip()
    or (Path(tempfile.gettempdir()) / "atg_video_sidecar_jobs")
)
STORAGE_DIR.mkdir(parents=True, exist_ok=True)

JOBS_LOCK = threading.Lock()
JOBS: Dict[str, Dict[str, Any]] = {}


def detect_gpu_label() -> str:
    """Detect NVIDIA CUDA GPU or Apple Silicon host without requiring PyTorch."""
    if shutil.which("nvidia-smi"):
        try:
            out = subprocess.check_output(
                ["nvidia-smi", "--query-gpu=name,memory.total", "--format=csv,noheader"],
                stderr=subprocess.DEVNULL,
                timeout=2,
                text=True,
            ).strip()
            if out:
                return out.splitlines()[0].strip()
        except Exception:
            pass
    if os.uname().sysname == "Darwin" and os.uname().machine == "arm64":
        return "Apple Silicon (Unified Memory)"
    return "CPU / FFmpeg Sovereign"


def resolve_ffmpeg() -> Optional[str]:
    for candidate in ("/opt/homebrew/bin/ffmpeg", "/usr/local/bin/ffmpeg", "/usr/bin/ffmpeg"):
        if os.path.isfile(candidate) and os.access(candidate, os.X_OK):
            return candidate
    return shutil.which("ffmpeg")


def resolve_ffprobe() -> Optional[str]:
    for candidate in ("/opt/homebrew/bin/ffprobe", "/usr/local/bin/ffprobe", "/usr/bin/ffprobe"):
        if os.path.isfile(candidate) and os.access(candidate, os.X_OK):
            return candidate
    return shutil.which("ffprobe")


def probe_image_dimensions(image_path: Path) -> Tuple[int, int]:
    """Probe actual image width/height via ffprobe so wide/4:3/vertical group photos keep natural aspect."""
    ffprobe = resolve_ffprobe()
    if not ffprobe:
        return 768, 432
    try:
        out = subprocess.check_output(
            [
                ffprobe, "-v", "error", "-select_streams", "v:0",
                "-show_entries", "stream=width,height", "-of", "json", str(image_path),
            ],
            stderr=subprocess.DEVNULL,
            timeout=5,
            text=True,
        )
        streams = json.loads(out).get("streams") or []
        if streams:
            w = int(streams[0].get("width") or 0)
            h = int(streams[0].get("height") or 0)
            if w >= 64 and h >= 64:
                aspect = w / h
                if aspect >= 1.0:
                    tw = 768
                    th = max(320, min(768, int(round((tw / aspect) / 16) * 16)))
                else:
                    th = 640
                    tw = max(320, min(768, int(round((th * aspect) / 16) * 16)))
                return tw & ~1, th & ~1
    except Exception:
        pass
    return 768, 432


def save_job_record(job_id: str, rec: Dict[str, Any]) -> None:
    """Persist lightweight JSON job manifest on disk so polls/downloads survive restarts."""
    manifest = STORAGE_DIR / f"{job_id}.job.json"
    tmp_manifest = STORAGE_DIR / f"{job_id}.job.json.tmp"
    try:
        tmp_manifest.write_text(json.dumps(rec), encoding="utf-8")
        tmp_manifest.replace(manifest)
    except OSError:
        pass


def load_job_record(job_id: str) -> Optional[Dict[str, Any]]:
    with JOBS_LOCK:
        rec = JOBS.get(job_id)
        if rec is not None:
            return dict(rec)
    manifest = STORAGE_DIR / f"{job_id}.job.json"
    if manifest.is_file():
        try:
            loaded = json.loads(manifest.read_text(encoding="utf-8"))
            if isinstance(loaded, dict):
                with JOBS_LOCK:
                    JOBS[job_id] = loaded
                return dict(loaded)
        except Exception:
            pass
    return None


def purge_expired_artifacts() -> None:
    ttl = max(120, int(os.environ.get("ATG_SIDECAR_TTL_SEC", "3600") or "3600"))
    cutoff = time.time() - ttl
    try:
        for entry in STORAGE_DIR.iterdir():
            try:
                if entry.is_file() and entry.stat().st_mtime < cutoff:
                    entry.unlink(missing_ok=True)
            except OSError:
                pass
    except OSError:
        pass
    with JOBS_LOCK:
        stale = [jid for jid, rec in JOBS.items() if rec.get("created_at", 0) < cutoff]
        for jid in stale:
            JOBS.pop(jid, None)


def decode_data_uri(data_uri: str, allowed_prefixes: Tuple[str, ...]) -> Tuple[bytes, str]:
    clean = (data_uri or "").strip()
    m = re.match(r"^data:([a-z0-9/+.+-]+)(?:;[a-z0-9=.,\s-]+)*;base64,([A-Za-z0-9+/=\r\n]+)$", clean, re.I)
    if not m:
        raise ValueError("Payload must be a valid base64 data URI.")
    mime = m.group(1).lower()
    if not any(mime.startswith(p) for p in allowed_prefixes):
        raise ValueError(f"Unsupported MIME type: {mime}")
    raw = base64.b64decode(m.group(2), validate=True)
    if len(raw) < 32:
        raise ValueError("Decoded payload is empty or corrupted.")
    ext_map = {
        "image/jpeg": "jpg",
        "image/jpg": "jpg",
        "image/png": "png",
        "image/webp": "webp",
        "audio/wav": "wav",
        "audio/x-wav": "wav",
        "audio/mpeg": "mp3",
        "audio/webm": "webm",
        "audio/ogg": "ogg",
        "audio/mp4": "m4a",
    }
    return raw, ext_map.get(mime, "bin")


def render_video_file(
    image_path: Path,
    audio_path: Optional[Path],
    output_path: Path,
    prompt: str,
    motion_preset: str,
    output_format: str,
    group_photo: bool,
    duration_sec: float,
) -> str:
    """
    Execute user-configured GPU diffusion CLI (ATG_GPU_I2V_CMD) when set,
    otherwise compile a high-quality H.264 MP4 via FFmpeg supporting 9:16 Story
    blurred ambient framing and wide group-photo camera choreography.
    """
    cmd_tpl = os.environ.get("ATG_GPU_I2V_CMD", "").strip()
    aspect = "9:16" if output_format == "story_9_16" else ("16:9" if group_photo else "8:9")

    if cmd_tpl:
        tokens = shlex.split(cmd_tpl)
        replacements = {
            "{image}": str(image_path),
            "{audio}": str(audio_path) if audio_path else "",
            "{output}": str(output_path),
            "{prompt}": prompt,
            "{preset}": motion_preset,
            "{aspect}": aspect,
            "{duration}": str(int(round(duration_sec))),
            "{group_photo}": "1" if group_photo else "0",
            "{output_format}": output_format,
        }
        placeholder_re = re.compile(r"\{[a-z_]+\}")
        argv = [
            placeholder_re.sub(lambda m: replacements.get(m.group(0), m.group(0)), tok)
            for tok in tokens
        ]
        subprocess.run(argv, check=True, shell=False, timeout=240)
        if not output_path.is_file() or output_path.stat().st_size < 512:
            raise RuntimeError("GPU command exited 0 but did not produce a valid MP4.")
        return "custom_gpu_i2v"

    ffmpeg = resolve_ffmpeg()
    if not ffmpeg:
        raise RuntimeError("Neither ATG_GPU_I2V_CMD nor ffmpeg is available on this sidecar host.")

    dur = max(3.0, min(30.0, duration_sec))
    fps = 24
    total_frames = int(round(dur * fps))

    args = [ffmpeg, "-y", "-loglevel", "error", "-loop", "1", "-t", f"{dur:.2f}", "-i", str(image_path)]
    has_audio = audio_path is not None and audio_path.is_file() and audio_path.stat().st_size > 0
    if has_audio:
        args.extend(["-i", str(audio_path)])

    if output_format == "story_9_16":
        out_w, out_h = 576, 1024
        story_x = "(iw-iw/zoom)*(0.5+0.14*sin(on*0.020))" if group_photo else "iw/2-(iw/zoom/2)"
        vf = (
            f"[0:v]fps={fps},split=2[fg0][bg0];"
            f"[bg0]scale={out_w}:{out_h}:force_original_aspect_ratio=increase,crop={out_w}:{out_h},"
            f"boxblur=24:4,eq=brightness=-0.16:saturation=1.18[bg];"
            f"[fg0]scale={out_w}:{out_h}:force_original_aspect_ratio=decrease[fg];"
            f"[bg][fg]overlay=(W-w)/2:if(gt(H-h\\,120)\\,(H-h)/2-24\\,(H-h)/2),"
            f"zoompan=z='min(1.06,1+0.00045*on)':x='{story_x}':y='ih*0.46-(ih/zoom/2)':d=1:s={out_w}x{out_h}:fps={fps},"
            f"vignette=PI/6,scale=out_range=tv,format=yuv420p[vout]"
        )
    elif group_photo:
        out_w, out_h = probe_image_dimensions(image_path)
        vf = (
            f"[0:v]scale={out_w}:{out_h}:force_original_aspect_ratio=increase,crop={out_w}:{out_h},fps={fps},"
            f"zoompan=z='min(1.06,1+0.00036*on)':x='(iw-iw/zoom)*(0.5+0.18*sin(on*0.022))':y='ih*0.44-(ih/zoom/2)':d=1:s={out_w}x{out_h}:fps={fps},"
            f"vignette=PI/6,scale=out_range=tv,format=yuv420p[vout]"
        )
    else:
        out_w, out_h = 512, 576
        vf = (
            f"[0:v]scale={out_w}:{out_h}:force_original_aspect_ratio=increase,crop={out_w}:{out_h},fps={fps},"
            f"zoompan=z='min(1.06,1+0.0004*on)':x='iw/2-(iw/zoom/2)':y='ih*0.42-(ih/zoom/2)':d=1:s={out_w}x{out_h}:fps={fps},"
            f"vignette=PI/6,scale=out_range=tv,format=yuv420p[vout]"
        )

    if has_audio:
        vf += ";[1:a]apad[aout]"
    args.extend(["-filter_complex", vf, "-map", "[vout]", "-frames:v", str(total_frames)])
    if has_audio:
        args.extend(["-map", "[aout]", "-c:a", "aac", "-profile:a", "aac_low", "-b:a", "128k", "-ac", "2", "-ar", "44100", "-shortest"])
    else:
        args.append("-an")
    args.extend([
        "-c:v", "libx264",
        "-profile:v", "main",
        "-level:v", "3.1",
        "-preset", "veryfast",
        "-crf", "20",
        "-r", str(fps),
        "-color_range", "tv",
        "-pix_fmt", "yuv420p",
        "-movflags", "+faststart",
        str(output_path),
    ])

    subprocess.run(args, check=True, shell=False, timeout=60)
    if not output_path.is_file() or output_path.stat().st_size < 512:
        raise RuntimeError("FFmpeg sidecar failed to write MP4 output.")
    return "ffmpeg_sovereign_motion"


def run_job_worker(job_id: str, params: Dict[str, Any]) -> None:
    try:
        backend = render_video_file(
            image_path=params["image_path"],
            audio_path=params.get("audio_path"),
            output_path=params["output_path"],
            prompt=params["prompt"],
            motion_preset=params["motion_preset"],
            output_format=params["output_format"],
            group_photo=params["group_photo"],
            duration_sec=params["duration_sec"],
        )
        with JOBS_LOCK:
            if job_id in JOBS:
                JOBS[job_id].update({
                    "status": "completed",
                    "backend": backend,
                    "video_url": f"/api/jobs/{job_id}/video",
                })
                save_job_record(job_id, JOBS[job_id])
    except Exception as exc:
        with JOBS_LOCK:
            if job_id in JOBS:
                JOBS[job_id].update({
                    "status": "failed",
                    "error": str(exc)[:300],
                })
                save_job_record(job_id, JOBS[job_id])
    finally:
        try:
            params["image_path"].unlink(missing_ok=True)
            if params.get("audio_path"):
                params["audio_path"].unlink(missing_ok=True)
        except OSError:
            pass


class SidecarRequestHandler(BaseHTTPRequestHandler):
    server_version = "ATGSovereignVideoSidecar/1.0"

    def log_message(self, fmt: str, *args: Any) -> None:
        if os.environ.get("ATG_SIDECAR_QUIET", "0") != "1":
            super().log_message(fmt, *args)

    def _send_json(self, code: int, payload: Dict[str, Any]) -> None:
        body = json.dumps(payload).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _verify_auth(self, raw_body: bytes) -> bool:
        expected = os.environ.get("ATG_VIDEO_SIDECAR_TOKEN", "").strip()
        if not expected:
            return True
        auth_hdr = (self.headers.get("Authorization") or "").strip()
        if not auth_hdr.startswith("Bearer "):
            return False
        provided = auth_hdr[7:].strip()
        if not hmac.compare_digest(provided, expected):
            return False

        sig_hdr = (self.headers.get("X-ATG-Signature") or "").strip()
        ts_hdr = (self.headers.get("X-ATG-Timestamp") or "").strip()
        if sig_hdr:
            try:
                ts_val = int(ts_hdr)
            except ValueError:
                return False
            if abs(int(time.time()) - ts_val) > MAX_TS_SKEW_SEC:
                return False
            signed_msg = (ts_hdr + ".").encode("utf-8") + raw_body
            expected_sig = "sha256=" + hmac.new(expected.encode("utf-8"), signed_msg, hashlib.sha256).hexdigest()
            if not hmac.compare_digest(sig_hdr, expected_sig):
                return False
        return True

    def do_GET(self) -> None:
        path = self.path.split("?", 1)[0]
        if path == "/health":
            if not self._verify_auth(b""):
                self._send_json(401, {"status": "error", "error": "Unauthorised"})
                return
            backend = "custom_gpu_i2v" if os.environ.get("ATG_GPU_I2V_CMD", "").strip() else "ffmpeg_sovereign_motion"
            self._send_json(200, {
                "status": "ok",
                "service": "atg-living-motion-gpu-sidecar",
                "gpu": detect_gpu_label(),
                "backend": backend,
                "supports": ["image_to_video", "portrait", "story_9_16", "group_photo", "audio_lip_sync"],
            })
            return

        if not self._verify_auth(b""):
            self._send_json(401, {"status": "error", "error": "Unauthorised"})
            return

        m_video = re.match(r"^/api/jobs/([a-zA-Z0-9_\-]{3,96})/video$", path)
        if m_video:
            job_id = m_video.group(1)
            rec = load_job_record(job_id)
            if not rec or rec.get("status") != "completed":
                self._send_json(404, {"status": "error", "error": "Video not ready or not found."})
                return
            out_path = Path(rec["output_path"])
            if not out_path.is_file():
                self._send_json(404, {"status": "error", "error": "Rendered file missing."})
                return
            data = out_path.read_bytes()
            self.send_response(200)
            self.send_header("Content-Type", "video/mp4")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            self.wfile.write(data)
            return

        m_job = re.match(r"^/api/jobs/([a-zA-Z0-9_\-]{3,96})$", path)
        if m_job:
            job_id = m_job.group(1)
            rec = load_job_record(job_id)
            if not rec:
                self._send_json(404, {"status": "error", "error": "Job not found."})
                return
            resp: Dict[str, Any] = {
                "job_id": job_id,
                "status": rec["status"],
                "backend": rec.get("backend", "ffmpeg_sovereign_motion"),
            }
            if rec.get("video_url"):
                resp["video_url"] = rec["video_url"]
            if rec.get("error"):
                resp["error"] = rec["error"]
            self._send_json(200, resp)
            return

        self._send_json(404, {"status": "error", "error": "Route not found."})

    def do_POST(self) -> None:
        path = self.path.split("?", 1)[0]
        if path != "/api/image-to-video":
            self._send_json(404, {"status": "error", "error": "Route not found."})
            return

        try:
            length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            self._send_json(400, {"status": "error", "error": "Invalid Content-Length."})
            return
        if length <= 0 or length > MAX_BODY_BYTES:
            self._send_json(413, {"status": "error", "error": "Request body empty or exceeds 16 MB limit."})
            return

        raw_body = self.rfile.read(length)
        if not self._verify_auth(raw_body):
            self._send_json(401, {"status": "error", "error": "Unauthorised"})
            return

        try:
            payload = json.loads(raw_body.decode("utf-8"))
            if not isinstance(payload, dict):
                raise ValueError("JSON object expected.")
        except Exception as exc:
            self._send_json(400, {"status": "error", "error": f"Invalid JSON: {exc}"})
            return

        purge_expired_artifacts()

        raw_job_id = str(payload.get("job_id") or "").strip()
        job_id = raw_job_id if JOB_ID_RE.match(raw_job_id) else f"gpu_{uuid.uuid4().hex[:16]}"

        try:
            img_bytes, img_ext = decode_data_uri(str(payload.get("image_data_uri") or ""), ("image/",))
        except Exception as exc:
            self._send_json(400, {"status": "error", "error": f"Invalid image_data_uri: {exc}"})
            return

        img_path = STORAGE_DIR / f"{job_id}_src.{img_ext}"
        img_path.write_bytes(img_bytes)

        audio_path: Optional[Path] = None
        raw_audio = str(payload.get("audio_base64") or "").strip()
        if raw_audio:
            try:
                aud_bytes, aud_ext = decode_data_uri(raw_audio, ("audio/", "video/"))
                audio_path = STORAGE_DIR / f"{job_id}_aud.{aud_ext}"
                audio_path.write_bytes(aud_bytes)
            except Exception:
                audio_path = None

        output_path = STORAGE_DIR / f"{job_id}.mp4"
        output_format = "story_9_16" if str(payload.get("output_format") or "") == "story_9_16" else "portrait"
        group_photo = bool(payload.get("group_photo", False))
        motion_preset = str(payload.get("motion_preset") or "warm_smile")[:40]
        prompt = str(payload.get("prompt") or "Natural living portrait motion")[:600]
        try:
            duration_sec = float(payload.get("duration_sec") or 4.0)
        except (TypeError, ValueError):
            duration_sec = 4.0

        async_mode = (os.environ.get("ATG_SIDECAR_ASYNC", "0") == "1") or bool(payload.get("async", False))
        inline_b64 = os.environ.get("ATG_SIDECAR_INLINE_B64", "0") == "1"

        job_params = {
            "image_path": img_path,
            "audio_path": audio_path,
            "output_path": output_path,
            "prompt": prompt,
            "motion_preset": motion_preset,
            "output_format": output_format,
            "group_photo": group_photo,
            "duration_sec": duration_sec,
        }

        with JOBS_LOCK:
            JOBS[job_id] = {
                "status": "processing",
                "output_path": str(output_path),
                "created_at": time.time(),
            }
            save_job_record(job_id, JOBS[job_id])

        if async_mode:
            threading.Thread(target=run_job_worker, args=(job_id, job_params), daemon=True).start()
            self._send_json(202, {
                "status": "processing",
                "job_id": job_id,
                "backend": "custom_gpu_i2v" if os.environ.get("ATG_GPU_I2V_CMD", "").strip() else "ffmpeg_sovereign_motion",
            })
            return

        run_job_worker(job_id, job_params)
        with JOBS_LOCK:
            rec = JOBS.get(job_id, {})
        if rec.get("status") != "completed":
            self._send_json(500, {"status": "failed", "error": rec.get("error") or "Render failed."})
            return

        resp_payload: Dict[str, Any] = {
            "status": "completed",
            "job_id": job_id,
            "backend": rec.get("backend", "ffmpeg_sovereign_motion"),
            "video_url": f"/api/jobs/{job_id}/video",
        }
        if inline_b64 and output_path.is_file():
            resp_payload["video_base64"] = base64.b64encode(output_path.read_bytes()).decode("ascii")
        self._send_json(200, resp_payload)


def main() -> None:
    host = os.environ.get("ATG_SIDECAR_HOST", "127.0.0.1").strip() or "127.0.0.1"
    port = int(os.environ.get("ATG_SIDECAR_PORT", "8787") or "8787")
    httpd = ThreadingHTTPServer((host, port), SidecarRequestHandler)
    print(f"[ATG Video Sidecar] Listening on http://{host}:{port} | GPU: {detect_gpu_label()}", flush=True)
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        httpd.server_close()


if __name__ == "__main__":
    main()
