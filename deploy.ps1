param([string]$RepoName = "lambert-wetter-widget")
$ErrorActionPreference = "Stop"

if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
  Write-Error "git ist nicht installiert."
}

if (-not (Test-Path ".git")) {
  git init -b main
}

git add -A
git diff --staged --quiet
if ($LASTEXITCODE -ne 0) {
  git commit -m "feat: initial GDPR-friendly hyperrealistic Trier weather widget"
}

if ((Get-Command gh -ErrorAction SilentlyContinue) -and (gh auth status 2>$null)) {
  gh repo create $RepoName --public --source=. --remote=origin --push
  $owner = gh api user --jq ".login"
  try {
    gh api --method POST "repos/$owner/$RepoName/pages" -f "source[branch]=main" -f "source[path]=/" | Out-Null
  } catch {}
  try {
    gh workflow run update-weather.yml | Out-Null
  } catch {}
  Write-Host ""
  Write-Host "FERTIG! In ca. 1-2 Minuten erreichbar unter:"
  Write-Host "  Vorschau: https://$owner.github.io/$RepoName/"
  Write-Host "  Embed:    https://$owner.github.io/$RepoName/?embed=1&view=compact"
} else {
  Write-Host "1. Lege auf https://github.com/new das Public-Repo '$RepoName' an."
  Write-Host "2. Fuehre dann aus:"
  Write-Host "   git remote add origin https://github.com/DEIN-USER/$RepoName.git"
  Write-Host "   git push -u origin main"
  Write-Host "3. Settings -> Pages -> Deploy from a branch (main / root)."
}
