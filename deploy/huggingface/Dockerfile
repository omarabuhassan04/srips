# SRIPS on a Hugging Face Docker Space.
# This file and README.md are the only files in the Space. The code stays in the private GitHub
# repository and is cloned at build time with the GITHUB_TOKEN secret (read-only access to that repo).
FROM python:3.12-slim-trixie

ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      php-cli php-sqlite3 php-curl php-mbstring php-gd \
      git curl ca-certificates libgl1 libglib2.0-0t64 \
 && rm -rf /var/lib/apt/lists/*

# CPU build of PyTorch first, so the requirements below do not pull the much larger CUDA build.
RUN pip install --index-url https://download.pytorch.org/whl/cpu torch torchvision

ARG REPO=omarabuhassan04/srips
ARG BRANCH=main
RUN --mount=type=secret,id=GITHUB_TOKEN,mode=0444,required=true \
    git clone --depth 1 --branch "$BRANCH" \
      "https://x-access-token:$(cat /run/secrets/GITHUB_TOKEN)@github.com/$REPO.git" /app \
 && rm -rf /app/.git

WORKDIR /app
RUN pip install -r ai_service/requirements.txt

# The two models: YOLO11s and the RailSem19 rail segmentation model.
RUN mkdir -p ai_service/models/rail-seg \
 && curl -fsSL -o ai_service/models/yolo11s.pt \
      https://github.com/ultralytics/assets/releases/download/v8.3.0/yolo11s.pt \
 && for f in config.json preprocessor_config.json model.safetensors; do \
      curl -fsSL -o "ai_service/models/rail-seg/$f" \
        "https://huggingface.co/BhavanaMalla/Mask2Former_Finetuning_cityscapes_swin_railSem19_50epchs_1ptch_1024/resolve/main/$f"; \
    done

# Spaces run the container as user 1000.
RUN useradd -m -u 1000 user && mkdir -p web/storage && chown -R user:user /app
USER user
ENV HOME=/home/user YOLO_CONFIG_DIR=/tmp/ultralytics

EXPOSE 7860
CMD ["sh", "deploy/start.sh"]
