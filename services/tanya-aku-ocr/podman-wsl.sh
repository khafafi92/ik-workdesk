#!/bin/sh
set -eu

runtime_name="ik-workdesk-runtime-$(id -u)"
export XDG_RUNTIME_DIR="/dev/shm/$runtime_name"
if ! mkdir -m 700 "$XDG_RUNTIME_DIR" 2>/dev/null; then
    [ ! -L "$XDG_RUNTIME_DIR" ] && [ "$(stat -c '%u:%a' "$XDG_RUNTIME_DIR")" = "$(id -u):700" ] || exit 1
fi
runroot="/tmp/$runtime_name"
if ! ln -sT "$XDG_RUNTIME_DIR" "$runroot" 2>/dev/null; then
    [ "$(readlink "$runroot")" = "$XDG_RUNTIME_DIR" ] || exit 1
fi
exec podman --root "$HOME/.local/share/ik-workdesk-ocr" --runroot "$runroot" "$@"
