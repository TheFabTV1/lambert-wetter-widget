# LAMBERT Wetter-Widget (Trier) – DSGVO-lokales Paket

Dieses Paket enthält das fertig konfigurierte, hyperrealistische Wetter-Widget für Trier (`49.7641329, 6.6572908`) ohne externe CDN- oder API-Aufrufe im Browser.

## Inhalt

- `index.html` – Eigenständiges Widget (Apple Liquid Glass + 60-FPS-Atmosphären-Engine, strikte CSP, kein LocalStorage, keine Cookies, holt nur `./data/weather.json`)
- `data/weather.json` – Initialer Start-Snapshot für Trier (wird automatisch durch Live-Daten ersetzt)
- `.github/workflows/update-weather.yml` – Kostenloser GitHub-Actions-Job (aktualisiert `data/weather.json` alle 30 Min. serverseitig via Open-Meteo)
- `update_weather.php` – Alternative für den eigenen Webspace / TYPO3 (DSGVO-Optimum, da überhaupt kein Dritt-Host ausgeliefert wird)
- `deploy.sh` / `deploy.ps1` – Ein-Befehl-Deployment für Git Bash / PowerShell (mit optionaler `gh` CLI)
- `embed-beispiel.html` – Vorschau der `300×320`-Einbindung im LAMBERT-Rahmen

## Option A: Kostenlos auf GitHub Pages (schnellster Start)

### Weg 1 – Per Skript (mit GitHub CLI `gh`)
```bash
bash deploy.sh lambert-wetter-widget
```
*(Unter Windows PowerShell alternativ: `.\deploy.ps1`)*

### Weg 2 – Per Drag & Drop im Browser
1. Neues **Public**-Repository `lambert-wetter-widget` auf [github.com/new](https://github.com/new) erstellen.
2. Den **Inhalt** dieses Ordners (inkl. verstecktem Ordner `.github/workflows/update-weather.yml`) hochladen/pushen.
3. Unter **Settings → Pages → Build and deployment → Source** auf `Deploy from a branch` (`main` / `/ (root)`) stellen.
4. Unter **Actions → Update Trier Weather Cache → Run workflow** einmal starten.

*Hinweis:* Bei Inaktivität von 60 Tagen pausiert GitHub geplante Actions-Workflows automatisch, bis man sie wieder aktiviert. Außerdem liefert GitHub Pages (US-Anbieter) das Iframe-HTML selbst aus.

## Option B: Direkt auf eigenem Webspace / TYPO3 (DSGVO-Best-Practice)

1. `index.html`, `data/weather.json` und `update_weather.php` in einen Unterordner (z. B. `/wetter-widget/`) laden.
2. Cronjob einrichten (alle 20 Min.):
   ```cron
   */20 * * * * /usr/bin/php /pfad/zur/website/wetter-widget/update_weather.php >/dev/null 2>&1
   ```
3. Optional HTTP-Header auf dem Webserver setzen: `Content-Security-Policy: frame-ancestors 'self' https://www.lambert.de;`

## Einbindung auf `lambert.de`

```html
<iframe
  src="https://DEIN-USER.github.io/lambert-wetter-widget/?embed=1&view=compact"
  width="300" height="320" frameborder="0" scrolling="no"
  title="Das Wetter für Trier"
  style="border:0;max-width:100%;border-radius:14px;overflow:hidden;">
</iframe>
```

Vor dem kommerziellen Produktiveinsatz auf einer Firmenwebsite bitte die aktuellen Nutzungsbedingungen von Open-Meteo (kommerzielle Nutzung / Attribution) prüfen.
