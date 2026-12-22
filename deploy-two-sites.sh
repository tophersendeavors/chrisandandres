#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
personal=/home/soluykqf/chrisandandres.com
vegan=/home/soluykqf/veganlifetogether.com
backup=/home/soluykqf/deploy-backups
stamp="$(date +%Y%m%d-%H%M%S)"
# Never create or guess a domain document root; both must exist in cPanel.
test -d "$personal"
test -d "$vegan"
test "$(realpath "$personal")" != "$(realpath "$vegan")"
for f in assets/personal-v2/coastal-header.webp traffic.php two-eras/index.html two-eras/mug.webp two-eras/logo.webp two-eras/vintage.webp two-eras/collection.webp index.html plant-based.html shop/index.html support/index.html burger-recipe.html burgers.html vegan-site/site.webmanifest vegan-site/robots.txt vegan-site/sitemap.xml legacy/vegan-home.html legacy/vegan-shop.html legacy/vegan-burger.html legacy/vegan-burgers.html; do test -f "$f"; done
for site in "$personal" "$vegan"; do
  name="$(basename "$site")"
  mkdir -p "$backup/$name/$stamp"
  for f in index.html plant-based.html shop/index.html burger-recipe.html burgers.html sitemap.xml; do
    if [ -f "$site/$f" ]; then mkdir -p "$backup/$name/$stamp/$(dirname "$f")"; cp -p "$site/$f" "$backup/$name/$stamp/$f"; fi
  done
  if [ -d "$site/assets/images" ]; then cp -a "$site/assets/images" "$backup/$name/$stamp/images"; fi
  mkdir -p "$site/assets/images" "$site/assets/shop" "$site/shop"
  cp favicon.svg IMG_2807.JPG eggs-benedict.jpg chicken-caesar-wraps.jpg lomo-saltado.jpg chocolate-mousse.jpg "$site/"
  cp -a assets/images/. "$site/assets/images/"
  cp -a assets/shop/. "$site/assets/shop/"
done
# Publish the vegan site first, so all new links and redirects have a destination.
cp plant-based.html "$vegan/index.html"
cp shop/index.html "$vegan/shop/index.html"
cp burger-recipe.html burgers.html "$vegan/"
cp vegan-site/site.webmanifest vegan-site/robots.txt vegan-site/sitemap.xml vegan-site/llms.txt "$vegan/"
# Preserve existing authenticated owner workspaces and old unsubscribe links on their original origin.
mkdir -p "$personal/support" "$personal/terms" "$personal/privacy"
mkdir -p "$personal/two-eras"
if [ -f "$personal/two-eras/index.html" ]; then cp -a "$personal/two-eras" "$backup/$(basename "$personal")/$stamp/"; fi
cp two-eras/*.webp "$personal/two-eras/"
# Instrument public Chris & Andrés pages.
cp ca-analytics.js "$personal/ca-analytics.js"
publish_public_page() {
  local tmp="$personal/$1.tmp-$stamp"
  sed 's|</head>|<script defer src="/ca-analytics.js"></script></head>|' "$1" > "$tmp"
  grep -q 'src="/ca-analytics.js"' "$tmp"
  mv "$tmp" "$personal/$1"
}
publish_public_page two-eras/index.html
publish_public_page privacy/index.html
publish_public_page terms/index.html
publish_public_page support/index.html
cp meal-planner.html newsletter-admin.html burger-admin.html unsubscribe.html "$personal/"
cp shop/admin.html "$personal/shop/admin.html"
cp site.webmanifest robots.txt sitemap.xml llms.txt "$personal/"
# Point old public vegan entry points at the new brand, preserving query and fragment.
cp legacy/vegan-home.html "$personal/plant-based.html"
cp legacy/vegan-shop.html "$personal/shop/index.html"
cp legacy/vegan-burger.html "$personal/burger-recipe.html"
cp legacy/vegan-burgers.html "$personal/burgers.html"
mkdir -p "$personal/assets/personal-v2"
cp assets/personal-v2/coastal-header.webp "$personal/assets/personal-v2/coastal-header.webp"
publish_public_page index.html

# The owner traffic panel runs on the personal domain only.
if [ -f "$personal/traffic.php" ]; then
  cp -p "$personal/traffic.php" "$backup/$(basename "$personal")/$stamp/traffic.php"
fi
cp traffic.php "$personal/.traffic-$stamp.php"
mv "$personal/.traffic-$stamp.php" "$personal/traffic.php"

# Optional read-only domain lookup. PHP stores only names mapped to this site.
# Shared hosting may not offer CLI tools. The dashboard also reads AWStats aliases.
if command -v uapi >/dev/null && command -v php >/dev/null; then
  if ! uapi --output=json DomainInfo domains_data | php "$personal/traffic.php" --map-traffic; then
    echo 'cPanel domain lookup unavailable. Using local report configuration.'
  fi
fi
