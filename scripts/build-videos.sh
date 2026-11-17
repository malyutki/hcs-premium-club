#!/usr/bin/env bash
# Przekodowanie filmu Piotra z Dysku do public/video (MP4, H.264, 720p, dźwięk AAC, do 40 MB; poprawki z 13.11.2026, Z6).
# Nagrania opinii (Z7) są osadzane z YouTube'a tak jak w PK Vertex, więc ich tu nie przekodowujemy.
# Użycie: scripts/build-videos.sh [folder z nagraniami źródłowymi]
set -euo pipefail
cd "$(dirname "$0")/.."

src=${1:-docs/sources/HCDS_POPRAWKI_2026-11-13/wideo}
out=public/video
mkdir -p "$out"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# Krótszy bok 720 px, obrót z metadanych telefonu uwzględnia ffmpeg.
scale="scale='if(gt(iw,ih),-2,720)':'if(gt(iw,ih),720,-2)':flags=lanczos,fps=30,format=yuv420p"

# encode <źródło> <cel> <bitrate wideo w kb/s>: dwa przebiegi, żeby trzymać rozmiar.
encode() {
  local input=$1 target=$2 rate=$3
  ffmpeg -v error -y -i "$input" -vf "$scale" -c:v libx264 -preset slow -profile:v high -b:v "${rate}k" \
    -pass 1 -passlogfile "$work/pass" -an -f mp4 /dev/null
  ffmpeg -v error -y -i "$input" -vf "$scale" -c:v libx264 -preset slow -profile:v high -b:v "${rate}k" \
    -maxrate "$((rate * 2))k" -bufsize "$((rate * 4))k" -pass 2 -passlogfile "$work/pass" \
    -c:a aac -b:a 96k -ac 2 -movflags +faststart -map_metadata -1 "$out/$target"
  printf '%-36s %6.1f MB\n' "$target" "$(echo "$(stat -f%z "$out/$target") / 1048576" | bc -l)"
}

# Bitrate wideo z budżetu rozmiaru: (MB * 8192 / sekundy) - 96 kb/s dźwięku, z zapasem 5%, najwyżej podany sufit.
rate_for() {
  local input=$1 megabytes=$2 ceiling=$3 seconds
  seconds=$(ffprobe -v error -show_entries format=duration -of csv=p=0 "$input")
  echo "$megabytes $seconds $ceiling" | awk '{ r = int(($1 * 8192 / $2 - 96) * 0.95); print (r > $3 ? $3 : r) }'
}

film="$src/HCS LB2_H5.mp4"
encode "$film" hcds-film-piotr-kaczka.mp4 "$(rate_for "$film" 40 1400)"
