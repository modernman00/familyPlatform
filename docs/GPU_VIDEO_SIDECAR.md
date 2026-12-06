# ATG Self-Hosted GPU Video Sidecar (`ATG_VIDEO_SIDECAR_URL`)

FamilyPlatform’s Living Motion Photo-to-Video engine supports a sovereign self-hosted GPU sidecar via `ATG_VIDEO_SIDECAR_URL` — giving you zero-marginal-cost neural video rendering on your own hardware (RunPod, Vast.ai, Lambda Labs, Hetzner GPU, or a local Apple Silicon / NVIDIA workstation) with automatic fallback to Tier 2 (`Gemini Neural Keyframes + FFmpeg Optical-Flow MP4`) if the GPU node is offline.

## 1. Environment Configuration (`.env`)

```env
# Base URL of your self-hosted GPU sidecar:
# - Production / Remote GPU: must use HTTPS (e.g. https://gpu-video.myfamilyplatform.com)
# - Local / Private LAN GPU: HTTP is permitted strictly for localhost / 127.0.0.1 / RFC1918 LAN IPs
ATG_VIDEO_SIDECAR_URL=http://127.0.0.1:8787

# Shared secret used for Authorization: Bearer <token> AND HMAC-SHA256 request signing (X-ATG-Signature)
ATG_VIDEO_SIDECAR_TOKEN=replace-with-32-byte-random-hex

# Optional HTTP timeout in seconds (5–120, default: 30)
ATG_VIDEO_SIDECAR_TIMEOUT=30
```

## 2. Running the Included Sidecar Server

The repository includes a zero-dependency Python 3 server at `scripts/gpu_video_sidecar_server.py`:

```bash
ATG_SIDECAR_HOST=127.0.0.1 \
ATG_SIDECAR_PORT=8787 \
ATG_VIDEO_SIDECAR_TOKEN=your-secret \
ATG_SIDECAR_ASYNC=1 \
python3 scripts/gpu_video_sidecar_server.py
```

Verify health:

```bash
curl -H "Authorization: Bearer your-secret" http://127.0.0.1:8787/health
```

Or from an authenticated FamilyPlatform session:

```bash
GET /api/heirloom/sidecar-status
```

## 3. Wiring Open-Source GPU Diffusion Models (`ATG_GPU_I2V_CMD`)

By default, `scripts/gpu_video_sidecar_server.py` renders using FFmpeg (including `9:16` WhatsApp Story blurred vertical canvases and wide `group_photo` pan/zoom choreography). To delegate rendering to an installed GPU model (e.g. **Wan 2.1 I2V**, **LivePortrait**, **EchoMimic**, **Hallo2**, or **SadTalker**), set `ATG_GPU_I2V_CMD` using safe placeholder tokens (executed with `shell=False`):

```bash
export ATG_GPU_I2V_CMD="python3 /opt/liveportrait/run_sidecar.py --image {image} --audio {audio} --output {output} --preset {preset} --aspect {aspect} --group {group_photo}"
```

Available placeholders:
`{image}`, `{audio}`, `{output}`, `{prompt}`, `{preset}`, `{aspect}`, `{duration}`, `{group_photo}`, `{output_format}`.

## 4. HTTP Contract

- **`GET /health`** → `{"status":"ok","gpu":"...","backend":"...","supports":["image_to_video","portrait","story_9_16","group_photo","audio_lip_sync"]}`
- **`POST /api/image-to-video`** → Accepts JSON containing `job_id`, `image_data_uri`, `prompt`, `motion_preset`, `group_photo`, `output_format` (`portrait` | `story_9_16`), `aspect_ratio`, `duration_sec`, `audio_base64`, `tribute_text`, `music_bed`, `burn_captions`, `cinematic_polish`.
  - Sync completion: `200 OK` with `{"status":"completed","video_url":"/api/jobs/<id>/video"}` (or inline `"video_base64"`).
  - Async queue: `202 Accepted` with `{"status":"processing","job_id":"<remote_id>"}`.
- **`GET /api/jobs/<remote_id>`** → Polled automatically by `GET /api/heirloom/video-status/{jobId}` until `completed` or `failed`.
- **`GET /api/jobs/<remote_id>/video`** → Origin-pinned MP4 download verified for `ftyp` magic bytes & MIME type before storing locally or uploading to Cloudflare R2.
