#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
vegan=/home/soluykqf/veganlifetogether.com
personal=/home/soluykqf/chrisandandres.com
target="$vegan/index.html"
test -d "$vegan"
test "$(realpath "$vegan")" = "$vegan"
test "$(realpath "$vegan")" != "$(realpath "$personal")"
test -f "$target"
test -s plant-based.html
grep -Fq 'Vegan Life Together' plant-based.html

if cmp -s plant-based.html "$target"; then
  echo "Vegan Life Together homepage already current."
  exit 0
fi

backup_root=/home/soluykqf/deploy-backups/veganlifetogether.com
mkdir -p "$backup_root"
backup="$(mktemp -d "$backup_root/homepage-$(date +%Y%m%d-%H%M%S)-XXXXXX")"
cp -p "$target" "$backup/index.html"
tmp="$(mktemp "$vegan/.index.html.XXXXXX")"
trap 'rm -f "$tmp"' EXIT
cp -p plant-based.html "$tmp"
cmp plant-based.html "$tmp"
mv -f "$tmp" "$target"
cmp plant-based.html "$target"
echo "Published Vegan Life Together homepage; backup: $backup"
