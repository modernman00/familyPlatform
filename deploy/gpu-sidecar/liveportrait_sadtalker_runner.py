#!/usr/bin/env python3
"""
ATG Sovereign Open-Source Video Adapter (LivePortrait + SadTalker + FFmpeg).

Invoked by `scripts/gpu_video_sidecar_server.py` (via `ATG_GPU_I2V_CMD`) or `modal_app.py`
with strictly bounded `shell=False` subprocess execution:
  - Voice / speech clips (`--audio` present): routes to SadTalker 3D audio lip-sync.
  - Expression / portrait / group presets: routes to KwaiVGI LivePortrait with
    preset-mapped driving motions (`--flag_relative_motion --flag_do_crop --flag_pasteback --flag_stitching`).
  - Post-processes raw model MP4 through FFmpeg to guarantee iOS/Android/WhatsApp
    H.264 Main Level 3.1 `yuv420p` `+faststart` compatibility and optional 9:16 ambient Story framing.
  - Supports `--mock-ffmpeg` for deterministic CI & localhost Mac contract tests without a GPU.
"""

from __future__ import annotations

import argparse
import os
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from typing import Dict, List, Optional

ALLOWED_PRESETS = {
    "warm_smile",
    "joyful_laugh",
    "loving_gaze",
    "loving_blessing",
    "vintage_heirloom",
    "talk_tribute",
    "wave_gesture",
    "celebrate_kiss",
    "group_celebration",
    "warm_embrace",
    "group_warm_smiles",
    "group_joyful_laugh",
    "group_loving_gaze",
    "group_lean_celebrate",
}

PRESET_DRIVING_MAP: Dict[str, str] = {
    "warm_smile": "d0.mp4",
    "loving_gaze": "d3.mp4",
    "loving_blessing": "d3.mp4",
    "vintage_heirloom": "d0.mp4",
    "joyful_laugh": "d6.mp4",
    "celebrate_kiss": "d10.mp4",
    "wave_gesture": "d14.mp4",
    "group_celebration": "d6.mp4",
    "warm_embrace": "d0.mp4",
    "group_warm_smiles": "d0.mp4",
    "group_joyful_laugh": "d6.mp4",
    "group_loving_gaze": "d3.mp4",
    "group_lean_celebrate": "d14.mp4",
}


def resolve_ffmpeg() -> Optional[str]:
    for cand in ("/opt/homebrew/bin/ffmpeg", "/usr/local/bin/ffmpeg", "/usr/bin/ffmpeg"):
        if os.path.isfile(cand) and os.access(cand, os.X_OK):
            return cand
    return shutil.which("ffmpeg")


def pick_driving_template(lp_dir: Path, preset: str) -> Path:
    custom_dir = os.environ.get("ATG_DRIVING_TEMPLATES_DIR", "").strip()
    if custom_dir:
        for ext in (".pkl", ".mp4"):
            candidate = Path(custom_dir) / f"{preset}{ext}"
            if candidate.is_file():
                return candidate

    driving_dir = lp_dir / "assets" / "examples" / "driving"
    preferred = PRESET_DRIVING_MAP.get(preset, "d0.mp4")
    pref_path = driving_dir / preferred
    if pref_path.is_file():
        return pref_path

    if driving_dir.is_dir():
        candidates = sorted(
            [p for p in driving_dir.iterdir() if p.is_file() and p.suffix.lower() in (".mp4", ".pkl")]
        )
        if candidates:
            return candidates[0]

    raise FileNotFoundError(f"No LivePortrait driving template found under {driving_dir}")


def newest_mp4_in(directory: Path) -> Optional[Path]:
    mp4s = [p for p in directory.rglob("*.mp4") if p.is_file() and p.stat().st_size > 512]
    if not mp4s:
        return None
    mp4s.sort(key=lambda p: p.stat().st_mtime, reverse=True)
    return mp4s[0]


def run_sadtalker(
    python_bin: str,
    st_dir: Path,
    image_path: Path,
    audio_path: Path,
    work_dir: Path,
    timeout_sec: int,
) -> Path:
    infer_py = st_dir / "inference.py"
    if not infer_py.is_file():
        raise FileNotFoundError(f"SadTalker inference.py missing at {infer_py}")

    out_dir = work_dir / "sadtalker_out"
    out_dir.mkdir(parents=True, exist_ok=True)
    ckpt_dir = Path(os.environ.get("SADTALKER_CKPT_DIR", "/data/models/sadtalker/checkpoints"))

    argv: List[str] = [
        python_bin,
        str(infer_py),
        "--driven_audio",
        str(audio_path),
        "--source_image",
        str(image_path),
        "--result_dir",
        str(out_dir),
        "--checkpoint_dir",
        str(ckpt_dir),
        "--still",
        "--preprocess",
        "full",
        "--size",
        "512",
    ]
    if os.environ.get("ATG_ENABLE_GFPGAN", "0") == "1":
        argv.extend(["--enhancer", "gfpgan"])

    subprocess.run(argv, cwd=str(st_dir), check=True, shell=False, timeout=timeout_sec)
    raw_mp4 = newest_mp4_in(out_dir)
    if raw_mp4 is None:
        raise RuntimeError("SadTalker exited 0 without producing an MP4 file.")
    return raw_mp4


def run_liveportrait(
    python_bin: str,
    lp_dir: Path,
    image_path: Path,
    preset: str,
    work_dir: Path,
    timeout_sec: int,
) -> Path:
    infer_py = lp_dir / "inference.py"
    if not infer_py.is_file():
        raise FileNotFoundError(f"LivePortrait inference.py missing at {infer_py}")

    driving = pick_driving_template(lp_dir, preset)
    out_dir = work_dir / "liveportrait_out"
    out_dir.mkdir(parents=True, exist_ok=True)

    argv: List[str] = [
        python_bin,
        str(infer_py),
        "-s",
        str(image_path),
        "-d",
        str(driving),
        "-o",
        str(out_dir),
        "--flag_relative_motion",
        "--flag_do_crop",
        "--flag_pasteback",
        "--flag_stitching",
    ]
    subprocess.run(argv, cwd=str(lp_dir), check=True, shell=False, timeout=timeout_sec)
    raw_mp4 = newest_mp4_in(out_dir)
    if raw_mp4 is None:
        raise RuntimeError("LivePortrait exited 0 without producing an MP4 file.")
    return raw_mp4


def normalise_mp4_for_web(
    ffmpeg: str,
    raw_mp4: Path,
    audio_path: Optional[Path],
    final_mp4: Path,
    output_format: str,
    group_photo: bool,
) -> None:
    is_story = output_format == "story_9_16"
    args: List[str] = [ffmpeg, "-y", "-loglevel", "error", "-i", str(raw_mp4)]
    has_ext_audio = audio_path is not None and audio_path.is_file() and audio_path.stat().st_size > 0
    if has_ext_audio:
        args.extend(["-i", str(audio_path)])

    if is_story:
        vf = (
            "[0:v]split=2[fg0][bg0];"
            "[bg0]scale=576:1024:force_original_aspect_ratio=increase,crop=576:1024,boxblur=24:4,eq=brightness=-0.16:saturation=1.15[bg];"
            "[fg0]scale=576:1024:force_original_aspect_ratio=decrease[fg];"
            "[bg][fg]overlay=(W-w)/2:(H-h)/2,scale=out_range=tv,format=yuv420p[vout]"
        )
    else:
        tw, th = (768, 512) if group_photo else (512, 576)
        vf = f"[0:v]scale={tw}:{th}:force_original_aspect_ratio=decrease,pad={tw}:{th}:(ow-iw)/2:(oh-ih)/2:color=black,scale=out_range=tv,format=yuv420p[vout]"

    args.extend(["-filter_complex", vf, "-map", "[vout]"])
    if has_ext_audio:
        args.extend(["-map", "1:a:0", "-c:a", "aac", "-b:a", "128k", "-ac", "2", "-ar", "44100", "-shortest"])
    else:
        args.append("-an")

    args.extend([
        "-c:v",
        "libx264",
        "-profile:v",
        "main",
        "-level:v",
        "3.1",
        "-preset",
        "fast",
        "-crf",
        "19",
        "-pix_fmt",
        "yuv420p",
        "-movflags",
        "+faststart",
        str(final_mp4),
    ])
    subprocess.run(args, check=True, shell=False, timeout=90)


def render_mock_mp4(
    ffmpeg: str,
    image_path: Path,
    audio_path: Optional[Path],
    output_path: Path,
    output_format: str,
    duration_sec: float,
) -> None:
    dur = max(2.5, min(10.0, duration_sec))
    w, h = (576, 1024) if output_format == "story_9_16" else (512, 576)
    args: List[str] = [ffmpeg, "-y", "-loglevel", "error", "-loop", "1", "-t", f"{dur:.2f}", "-i", str(image_path)]
    has_audio = audio_path is not None and audio_path.is_file() and audio_path.stat().st_size > 0
    if has_audio:
        args.extend(["-i", str(audio_path)])

    vf = (
        f"[0:v]scale={w}:{h}:force_original_aspect_ratio=increase,crop={w}:{h},fps=24,"
        f"zoompan=z='min(1.06,1+0.0006*on)':x='iw/2-(iw/zoom/2)':y='ih*0.42-(ih/zoom/2)':d=1:s={w}x{h}:fps=24,"
        f"scale=out_range=tv,format=yuv420p[vout]"
    )
    args.extend(["-filter_complex", vf, "-map", "[vout]", "-frames:v", str(int(round(dur * 24)))])
    if has_audio:
        args.extend(["-map", "1:a:0", "-c:a", "aac", "-b:a", "128k", "-shortest"])
    else:
        args.append("-an")

    args.extend([
        "-c:v",
        "libx264",
        "-profile:v",
        "main",
        "-level:v",
        "3.1",
        "-preset",
        "veryfast",
        "-crf",
        "22",
        "-pix_fmt",
        "yuv420p",
        "-movflags",
        "+faststart",
        str(output_path),
    ])
    subprocess.run(args, check=True, shell=False, timeout=45)


def main() -> int:
    parser = argparse.ArgumentParser(description="ATG Sovereign Open-Source Living Motion Video Runner")
    parser.add_argument("--image", required=True)
    parser.add_argument("--audio", default="")
    parser.add_argument("--output", required=True)
    parser.add_argument("--preset", default="warm_smile")
    parser.add_argument("--aspect", default="8:9")
    parser.add_argument("--duration", type=float, default=4.0)
    parser.add_argument("--group", default="0")
    parser.add_argument("--output-format", default="portrait")
    parser.add_argument("--mock-ffmpeg", action="store_true", help="Contract test mode using FFmpeg only (no GPU)")
    args = parser.parse_args()

    image_path = Path(args.image).resolve()
    if not image_path.is_file():
        print(f"[ATG Runner] Source image not found: {image_path}", file=sys.stderr)
        return 2

    audio_raw = (args.audio or "").strip()
    audio_path = Path(audio_raw).resolve() if audio_raw and Path(audio_raw).is_file() else None
    output_path = Path(args.output).resolve()
    output_path.parent.mkdir(parents=True, exist_ok=True)

    clean_preset = re.sub(r"[^a-z0-9_]", "", (args.preset or "warm_smile").lower())
    if clean_preset not in ALLOWED_PRESETS:
        clean_preset = "warm_smile"
    output_format = "story_9_16" if args.output_format == "story_9_16" else "portrait"
    group_photo = str(args.group).strip() in ("1", "true", "yes")

    ffmpeg = resolve_ffmpeg()
    if not ffmpeg:
        print("[ATG Runner] FFmpeg binary not found.", file=sys.stderr)
        return 3

    if args.mock_ffmpeg:
        render_mock_mp4(ffmpeg, image_path, audio_path, output_path, output_format, args.duration)
        return 0

    python_bin = os.environ.get("ATG_MODEL_PYTHON", sys.executable).strip() or sys.executable
    lp_dir = Path(os.environ.get("LIVEPORTRAIT_DIR", "/opt/LivePortrait"))
    st_dir = Path(os.environ.get("SADTALKER_DIR", "/opt/SadTalker"))
    timeout_sec = max(30, min(300, int(os.environ.get("ATG_GPU_MODEL_TIMEOUT", "180") or "180")))

    with tempfile.TemporaryDirectory(prefix="atg_gpu_run_") as tmp_dir:
        work_dir = Path(tmp_dir)
        if audio_path is not None and st_dir.is_dir():
            raw_mp4 = run_sadtalker(python_bin, st_dir, image_path, audio_path, work_dir, timeout_sec)
        else:
            raw_mp4 = run_liveportrait(python_bin, lp_dir, image_path, clean_preset, work_dir, timeout_sec)

        normalise_mp4_for_web(ffmpeg, raw_mp4, audio_path, output_path, output_format, group_photo)

    if not output_path.is_file() or output_path.stat().st_size < 512:
        print("[ATG Runner] Output MP4 missing or invalid.", file=sys.stderr)
        return 4

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
