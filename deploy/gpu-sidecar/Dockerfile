FROM nvidia/cuda:12.1.1-cudnn8-runtime-ubuntu22.04

ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    LIVEPORTRAIT_DIR=/opt/LivePortrait \
    SADTALKER_DIR=/opt/SadTalker \
    ATG_MODELS_DIR=/data/models

RUN apt-get update && apt-get install -y --no-install-recommends \
    python3.10 \
    python3-pip \
    python3.10-venv \
    ffmpeg \
    git \
    libgl1 \
    libglib2.0-0 \
    libsm6 \
    libxext6 \
    curl \
    ca-certificates \
 && ln -sf /usr/bin/python3.10 /usr/bin/python3 \
 && rm -rf /var/lib/apt/lists/*

# PyTorch 2.4 CUDA 12.1 + HuggingFace Hub for cached weights in /data/models
RUN pip3 install --upgrade pip \
 && pip3 install torch==2.4.1 torchvision==0.19.1 torchaudio==2.4.1 --index-url https://download.pytorch.org/whl/cu121 \
 && pip3 install "huggingface_hub>=0.24" fastapi uvicorn runpod

# Clone open-source LivePortrait (MIT) & SadTalker (Apache-2.0)
RUN git clone --depth 1 https://github.com/KwaiVGI/LivePortrait /opt/LivePortrait \
 && pip3 install -r /opt/LivePortrait/requirements.txt

RUN git clone --depth 1 https://github.com/OpenTalker/SadTalker /opt/SadTalker \
 && pip3 install -r /opt/SadTalker/requirements.txt || true

WORKDIR /opt/atg-sidecar
COPY scripts/gpu_video_sidecar_server.py /opt/atg-sidecar/gpu_video_sidecar_server.py
COPY deploy/gpu-sidecar/liveportrait_sadtalker_runner.py /opt/atg-sidecar/liveportrait_sadtalker_runner.py
COPY deploy/gpu-sidecar/runpod_handler.py /opt/atg-sidecar/runpod_handler.py
COPY deploy/gpu-sidecar/start_sidecar.sh /opt/atg-sidecar/start_sidecar.sh
RUN chmod +x /opt/atg-sidecar/start_sidecar.sh /opt/atg-sidecar/liveportrait_sadtalker_runner.py

VOLUME ["/data/models"]
EXPOSE 8787

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
  CMD curl -sf -H "Authorization: Bearer ${ATG_VIDEO_SIDECAR_TOKEN:-}" http://127.0.0.1:8787/health || exit 1

CMD ["/opt/atg-sidecar/start_sidecar.sh"]
