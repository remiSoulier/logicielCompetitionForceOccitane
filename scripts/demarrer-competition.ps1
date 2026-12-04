# Démarre la compétition sous Docker sur le PC serveur (Windows 11) : base,
# site, temps réel, sauvegardes automatiques, classement en ligne s'il est
# configuré ; puis l'écran salle et l'écran chargeurs en plein écran sur les
# sorties vidéo choisies (ECRAN_SALLE / ECRAN_CHARGEURS dans .env).
# Le site continue de tourner si on ferme la fenêtre ; pour l'arrêter :
# « Arrêter la compétition.bat ».
#
# Usage : double-clic sur « Lancer la compétition.bat »
#   -SansEcrans      ne pas ouvrir les écrans plein écran
#   -SansNavigateur  ne pas ouvrir l'administration
param(
    [switch] $SansEcrans,
    [switch] $SansNavigateur
)

# Pas « Stop » : Windows PowerShell 5.1 traiterait la moindre sortie d'erreur
# de docker comme une erreur bloquante ; les erreurs sont gérées une par une.
$ErrorActionPreference = 'Continue'
Set-Location (Split-Path -Parent $PSScriptRoot)

function Ok($message)   { Write-Host "  [OK] $message" -ForegroundColor Green }
function Info($message) { Write-Host "  ... $message" }
function Fail($message) { Write-Host "  [X] $message" -ForegroundColor Red; exit 1 }

function EnvValue($name, $default = '') {
    $fromEnvironment = [Environment]::GetEnvironmentVariable($name)
    if ($fromEnvironment) { return $fromEnvironment }
    if (-not (Test-Path .env)) { return $default }
    $line = Get-Content .env | Where-Object { $_ -match "^$name=" } | Select-Object -Last 1
    if (-not $line) { return $default }
    $value = ($line -split '=', 2)[1].Trim().Trim('"')
    if ($value -eq '') { return $default }
    return $value
}

function DockerReady { docker info *> $null; return $LASTEXITCODE -eq 0 }
function AppHealth { (docker compose ps app --format '{{.Health}}' 2>$null | Out-String).Trim() }

$WebPort = [int] (EnvValue 'WEB_PORT' '8000')

Write-Host 'Vérifications avant démarrage'

if (-not (Test-Path .env)) { Fail 'Fichier .env absent : copie .env.example vers .env (voir docs/docker.md).' }
if (-not (EnvValue 'REVERB_APP_KEY')) { Fail 'REVERB_APP_KEY est vide dans .env (voir docs/docker.md).' }

# Mots de passe de la base Docker : créés une seule fois, dans .env (jamais
# commité). Ne jamais les changer ensuite : la base ne s'ouvrirait plus.
foreach ($key in @('DOCKER_DB_PASSWORD', 'DOCKER_DB_ROOT_PASSWORD')) {
    if (-not (EnvValue $key)) {
        $bytes = New-Object byte[] 24
        [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
        $secret = -join ($bytes | ForEach-Object { $_.ToString('x2') })
        $envPath = Join-Path (Get-Location) '.env'
        $text = [IO.File]::ReadAllText($envPath)
        if ($text -match "(?m)^$key=.*$") {
            $text = [regex]::Replace($text, "(?m)^$key=.*$", "$key=$secret")
        } else {
            $text = $text.TrimEnd() + "`n$key=$secret`n"
        }
        # UTF-8 sans BOM : un BOM casserait la lecture de la première ligne.
        [IO.File]::WriteAllText($envPath, $text, (New-Object Text.UTF8Encoding($false)))
        Ok "$key créé dans .env"
    }
}
if (-not (Get-Command docker -ErrorAction SilentlyContinue)) { Fail 'Docker introuvable : installe Docker Desktop (voir docs/docker.md).' }

if (-not (DockerReady)) {
    Info 'Docker est arrêté : démarrage de Docker Desktop…'
    $desktop = "$env:ProgramFiles\Docker\Docker\Docker Desktop.exe"
    if (Test-Path $desktop) { Start-Process $desktop }
    foreach ($i in 1..90) { if (DockerReady) { break }; Start-Sleep -Seconds 2 }
    if (-not (DockerReady)) { Fail 'Docker ne démarre pas : ouvre Docker Desktop, attends qu''il soit prêt, puis relance.' }
}
Ok 'Docker prêt'

# Adresse du PC sur le réseau local (celle à réserver sur le routeur),
# transmise au site pour les QR codes (sauf adresse fixe dans .env).
$ip = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
    Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.InterfaceAlias -notmatch 'vEthernet|Loopback|VirtualBox|VMware|WSL|Docker' } |
    Sort-Object { if ($_.InterfaceAlias -match 'Ethernet') { 0 } else { 1 } } |
    Select-Object -First 1 -ExpandProperty IPAddress
if (-not $ip) { $ip = 'localhost' }
if (-not (EnvValue 'ADRESSE_RESEAU') -and $ip -ne 'localhost') { $env:ADRESSE_RESEAU = "${ip}:$WebPort" }

$profiles = @()
if (EnvValue 'CLASSEMENT_EN_LIGNE_URL') { $profiles = @('--profile', 'en-ligne') }

# Reconstruit l'image si le code a changé (rapide sinon). Sans internet, on
# garde l'image déjà construite.
Info 'Préparation de l''application…'
docker compose @profiles build --quiet *> $null
if ($LASTEXITCODE -ne 0) {
    docker image inspect force-occitane:latest *> $null
    if ($LASTEXITCODE -ne 0) { Fail 'Construction impossible (internet nécessaire la première fois) : relance avec une connexion.' }
    Info 'Construction impossible (pas d''internet ?) : la version déjà installée est utilisée.'
}
docker compose @profiles up -d --remove-orphans *> $null
if ($LASTEXITCODE -ne 0) { Fail 'Démarrage impossible : lance « docker compose up » dans ce dossier pour voir l''erreur.' }

foreach ($i in 1..60) { if ((AppHealth) -eq 'healthy') { break }; Start-Sleep -Seconds 2 }
if ((AppHealth) -ne 'healthy') { Fail 'Le site ne répond pas : « docker compose logs app » pour voir l''erreur.' }
Ok 'Base, site, temps réel et sauvegardes démarrés'
if ($profiles) { Ok "Classement en ligne : $(EnvValue 'CLASSEMENT_EN_LIGNE_URL')" }

$base = "http://${ip}:$WebPort"

# Écrans : les adresses propres à la compétition en cours (/c/{code}/…).
$screenAll = @(docker compose exec -T app php artisan fo:code-ecrans 2>$null)
$screenInfo = $screenAll | Select-Object -First 1
$screenCode = ''
$screenTitle = "(aucune compétition : créer la compétition dans l'administration)"
if ($screenInfo) {
    $parts = "$screenInfo".Trim() -split "`t", 2
    $screenCode = $parts[0]
    if ($parts.Count -gt 1) { $screenTitle = "de « $($parts[1]) »" }
}
$screensPath = if ($screenCode) { "/c/$screenCode" } else { '' }
$screensBase = "$base$screensPath"
Write-Host ''
Write-Host 'Adresses à ouvrir (tablettes, Mac de pesée / OBS : même réseau que ce PC)'
Write-Host "  Régie          $base/acces   (code d'accès : page Accès de la compétition)"
Write-Host "  Administration $base/admin   (pesée : $base/admin/pesee)"
Write-Host "  QR codes       $base/appareils   (à scanner depuis les tablettes, à imprimer)"
Write-Host ''
Write-Host "Écrans $screenTitle"
Write-Host "  Écran salle    $screensBase/live"
Write-Host "  Chargeurs      $screensBase/chargeurs"
Write-Host "  Salle chauffe  $screensBase/chauffe"
Write-Host "  Classement     $screensBase/classement"
Write-Host "  Scènes OBS     $screensBase/ecran/preparation · /ecran/passage · /ecran/pause"
# Autres plateaux : leurs écrans sont à /c/{code}/p/{n}/…
$platforms = $screenAll | Where-Object { "$_" -like "plateau`t*" }
if ($platforms) {
    Write-Host 'Autres plateaux (écrans salle, chargeurs, chauffe, OBS)'
    foreach ($line in $platforms) {
        $p = "$line".Trim() -split "`t", 3
        Write-Host "  $($p[2]) : $screensBase/p/$($p[1])/live · /chargeurs · /chauffe · /ecran/passage"
    }
}
Write-Host ''

# Écrans plein écran sur les sorties vidéo : une fenêtre Edge en mode kiosque
# par écran (profil séparé, sinon Edge ignore la position demandée).
if (-not $SansEcrans) {
    Add-Type -AssemblyName System.Windows.Forms
    $screens = [System.Windows.Forms.Screen]::AllScreens
    Write-Host 'Écrans détectés :'
    for ($n = 0; $n -lt $screens.Count; $n++) {
        $b = $screens[$n].Bounds
        $primary = if ($screens[$n].Primary) { ' (principal)' } else { '' }
        Write-Host "  $($n + 1) : $($b.Width)×$($b.Height) à ($($b.X), $($b.Y))$primary"
    }

    $edge = @("${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe", "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe") |
        Where-Object { Test-Path $_ } | Select-Object -First 1

    foreach ($wanted in @(@{ Name = 'Écran salle'; Key = 'ECRAN_SALLE'; Url = "http://127.0.0.1:$WebPort$screensPath/live" },
                          @{ Name = 'Chargeurs'; Key = 'ECRAN_CHARGEURS'; Url = "http://127.0.0.1:$WebPort$screensPath/chargeurs" })) {
        $number = [int] (EnvValue $wanted.Key '0')
        if ($number -lt 1) { continue }
        if ($number -gt $screens.Count) { Write-Host "  $($wanted.Name) : écran $number absent, rien d'ouvert." -ForegroundColor Yellow; continue }
        if (-not $edge) { Write-Host '  Microsoft Edge introuvable : ouvre les écrans à la main.' -ForegroundColor Yellow; break }

        $b = $screens[$number - 1].Bounds
        $profileDir = Join-Path $env:TEMP "force-occitane-$($wanted.Key)"
        Start-Process $edge -ArgumentList @(
            "--user-data-dir=`"$profileDir`"", '--no-first-run', '--new-window',
            "--window-position=$($b.X),$($b.Y)", "--window-size=$($b.Width),$($b.Height)",
            '--kiosk', $wanted.Url, '--edge-kiosk-type=fullscreen'
        ) | Out-Null
        Write-Host "  $($wanted.Name) ouvert sur l'écran $number"
    }
    Write-Host '  (Alt+F4 sur un écran pour le fermer ; relancer ce fichier le rouvre.)'
    Write-Host ''
}

if (-not $SansNavigateur) { Start-Process "http://localhost:$WebPort/admin" }

Write-Host 'Le site tourne en arrière-plan : fermer cette fenêtre ne l''arrête pas.'
Write-Host 'Pour l''arrêter : « Arrêter la compétition.bat ».'
Write-Host ''
Write-Host 'Journal du site (Ctrl+C pour fermer, le site continue) :'
docker compose logs -f --tail=0 --no-log-prefix app reverb 2>&1 | Where-Object { $_ -notmatch ' /up ' }
