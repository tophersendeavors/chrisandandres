#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
personal=/home/soluykqf/chrisandandres.com
test -d "$personal"
test "$(realpath "$personal")" = "$personal"
if command -v php >/dev/null; then php -l traffic.php; php -l work-with-us/inquiry.php; php -l work-with-us/send-kit.php; else echo "PHP CLI required for safe dashboard release"; exit 1; fi
stamp="$(date +%Y%m%d-%H%M%S)"
backup="/home/soluykqf/deploy-backups/chrisandandres.com/personal-$stamp"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
unzip -q chrisandandres-personal-release.zip 'assets/personal-v2/*' -d "$stage"
for f in assets/images/chris-and-andres-mountains.webp support/index.html two-eras/index.html traffic.php index.html videos/index.html work-with-us/inquiry.php work-with-us/send-kit.php work-with-us/index.html work-with-us/Chris-Andres-Media-Kit-EN.pdf work-with-us/Chris-Andres-Media-Kit-ES.pdf media-kit/stats.json media-kit/index.html privacy/index.html unsubscribe.html ca-analytics.js sitemap.xml assets/personal-v2/styles.css assets/personal-v2/app.js assets/personal-v2/cinematic.css assets/personal-v2/coastal-header.webp; do test -s "$f"; done
for f in hero.jpg story.jpg featured.mp4 featured-poster.jpg tiktok-1.jpg tiktok-2.jpg tiktok-3.jpg stroll.webp two-eras-collection.webp two-eras-logo.webp two-eras-vintage.webp; do test -s "$stage/assets/personal-v2/$f"; done
# Stage all four posters and videos before changing the published gallery.
exclusive=assets/personal-v2/exclusives
mkdir -p "$stage/$exclusive"
for name in little-things generations part-i-want finally-home; do
 for ext in jpg mp4; do
  f="$exclusive/$name.$ext"
  test -s "$f"
  cp "$f" "$stage/$f"
  cmp "$f" "$stage/$f"
 done
done
mkdir -p "$personal/assets/images" "$personal/support" "$personal/two-eras" "$backup" "$personal/assets/personal-v2" "$personal/videos" "$personal/work-with-us" "$personal/media-kit" "$personal/privacy"
for f in assets/images/chris-and-andres-mountains.webp support/index.html two-eras/index.html traffic.php index.html videos/index.html work-with-us/inquiry.php work-with-us/send-kit.php work-with-us/index.html work-with-us/Chris-Andres-Media-Kit-EN.pdf work-with-us/Chris-Andres-Media-Kit-ES.pdf media-kit/stats.json media-kit/index.html privacy/index.html unsubscribe.html ca-analytics.js sitemap.xml; do
 if [ -f "$personal/$f" ]; then mkdir -p "$backup/$(dirname "$f")"; cp -p "$personal/$f" "$backup/$f"; fi
done
if [ -d "$personal/assets/personal-v2" ]; then cp -a "$personal/assets/personal-v2" "$backup/"; fi
cp -a "$stage/assets/personal-v2/." "$personal/assets/personal-v2/"
for f in "$stage/$exclusive/"*; do cmp "$f" "$personal/$exclusive/${f##*/}"; done
cp assets/personal-v2/{styles.css,app.js,cinematic.css,coastal-header.webp} "$personal/assets/personal-v2/"
cmp assets/personal-v2/coastal-header.webp "$personal/assets/personal-v2/coastal-header.webp"
for f in assets/images/chris-and-andres-mountains.webp support/index.html two-eras/index.html traffic.php ca-analytics.js privacy/index.html unsubscribe.html videos/index.html work-with-us/inquiry.php work-with-us/send-kit.php work-with-us/index.html work-with-us/Chris-Andres-Media-Kit-EN.pdf work-with-us/Chris-Andres-Media-Kit-ES.pdf media-kit/stats.json media-kit/index.html sitemap.xml index.html; do
 cp "$f" "$personal/$f.tmp-$stamp"
 if [ "$f" = "assets/images/chris-and-andres-mountains.webp" ]; then cmp "$f" "$personal/$f.tmp-$stamp"; fi
 mv "$personal/$f.tmp-$stamp" "$personal/$f"
done
echo "Published Chris & Andrés personal site only; backup: $backup"
