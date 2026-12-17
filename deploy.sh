#!/usr/bin/env bash
set -euo pipefail

REPO_NAME="${1:-lambert-wetter-widget}"

echo "==> Prüfe Git..."
if ! command -v git >/dev/null 2>&1; then
  echo "Fehler: git ist nicht installiert." >&2
  exit 1
fi

if [ ! -d ".git" ]; then
  git init -b main
fi

git add -A
if ! git diff --staged --quiet; then
  git commit -m "feat: initial GDPR-friendly hyperrealistic Trier weather widget"
fi

if command -v gh >/dev/null 2>&1 && gh auth status >/dev/null 2>&1; then
  echo "==> GitHub CLI erkannt – lege Repository '$REPO_NAME' an und aktiviere GitHub Pages..."
  gh repo create "$REPO_NAME" --public --source=. --remote=origin --push || git push -u origin main

  OWNER="$(gh api user --jq '.login')"
  echo "==> Aktiviere GitHub Pages auf main / (root)..."
  gh api --method POST "repos/$OWNER/$REPO_NAME/pages"     -f "source[branch]=main" -f "source[path]=/" >/dev/null 2>&1 || true

  echo "==> Starte Wetter-Cache Workflow manuell..."
  gh workflow run update-weather.yml >/dev/null 2>&1 || true

  echo ""
  echo "FERTIG! In ~1-2 Minuten erreichbar unter:"
  echo "  Vorschau: https://$OWNER.github.io/$REPO_NAME/"
  echo "  Embed:    https://$OWNER.github.io/$REPO_NAME/?embed=1&view=compact"
else
  echo ""
  echo "GitHub CLI (gh) nicht gefunden oder nicht eingeloggt."
  echo "Alternative ohne gh CLI:"
  echo "  1. Auf https://github.com/new leeres Public-Repo '$REPO_NAME' anlegen"
  echo "  2. Dann hier ausführen:"
  echo "       git remote add origin https://github.com/DEIN-USER/$REPO_NAME.git"
  echo "       git push -u origin main"
  echo "  3. In GitHub: Settings -> Pages -> Source: Deploy from a branch (main / root)"
fi
