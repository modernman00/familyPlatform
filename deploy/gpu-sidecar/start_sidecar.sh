#!/usr/bin/env bash
set -euo pipefail

MODELS_ROOT="${ATG_MODELS_DIR:-/data/models}"
mkdir -p "${MODELS_ROOT}/liveportrait" "${MODELS_ROOT}/sadtalker/checkpoints"

if [[ ! -d "${MODELS_ROOT}/liveportrait/liveportrait" ]]; then
  echo "[ATG GPU Sidecar] Downloading KwaiVGI LivePortrait weights into ${MODELS_ROOT}/liveportrait..."
  python3 -c "
from huggingface_hub import snapshot_download
snapshot_download('KwaiVGI/LivePortrait', local_dir='${MODELS_ROOT}/liveportrait', ignore_patterns=['*.git*'])
"
fi

if [[ -d /opt/LivePortrait ]]; then
  rm -rf /opt/LivePortrait/pretrained_weights
  ln -sfn "${MODELS_ROOT}/liveportrait" /opt/LivePortrait/pretrained_weights
fi

if [[ -z "$(ls -A "${MODELS_ROOT}/sadtalker/checkpoints" 2>/dev/null || true)" ]] && [[ "${ATG_PREFETCH_SADTALKER:-1}" == "1" ]]; then
  echo "[ATG GPU Sidecar] Downloading SadTalker checkpoints into ${MODELS_ROOT}/sadtalker/checkpoints..."
  python3 -c "
from huggingface_hub import snapshot_download
snapshot_download('vinthony/SadTalker', local_dir='${MODELS_ROOT}/sadtalker', ignore_patterns=['*.git*'])
"
fi

export ATG_SIDECAR_HOST="${ATG_SIDECAR_HOST:-0.0.0.0}"
export ATG_SIDECAR_PORT="${ATG_SIDECAR_PORT:-8787}"
export SADTALKER_CKPT_DIR="${MODELS_ROOT}/sadtalker/checkpoints"
export ATG_GPU_I2V_CMD="${ATG_GPU_I2V_CMD:-python3 /opt/atg-sidecar/liveportrait_sadtalker_runner.py --image {image} --audio {audio} --output {output} --preset {preset} --aspect {aspect} --duration {duration} --group {group_photo} --output-format {output_format}}"

exec python3 /opt/atg-sidecar/gpu_video_sidecar_server.py
