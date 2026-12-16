<#
.SYNOPSIS
    Otomasi deploy dari lokal ke git instansi (bps):
    1. Menjalankan tes & build frontend (public/build)
    2. Menyiapkan vendor produksi (--no-dev) di folder sementara
    3. Mengemas vendor/ + public/build/ menjadi deploy-bundle.tar.gz
    4. Push kode ke branch main (bps) dan push bundle ke branch deploy-bundle (force, 1 commit)
#>
param(
    [string]$Remote = "bps",
    [string]$Branch = "main",
    [string]$BundleBranch = "deploy-bundle",
    [switch]$SkipTests
)

$ErrorActionPreference = "Stop"
$Root = $PSScriptRoot
Set-Location $Root

function Assert-Ok([string]$Step) {
    if ($LASTEXITCODE -ne 0) {
        throw "Gagal pada tahap: $Step (exit code $LASTEXITCODE)"
    }
}

Write-Host "==> [1/6] Memeriksa tool..." -ForegroundColor Cyan
foreach ($cmd in @("php", "composer", "npm.cmd", "git", "tar")) {
    if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) {
        throw "Tool '$cmd' tidak ditemukan di PATH."
    }
}

if (-not $SkipTests) {
    Write-Host "==> [2/6] Menjalankan php artisan test..." -ForegroundColor Cyan
    php artisan test
    Assert-Ok "php artisan test"
} else {
    Write-Host "==> [2/6] Melewati php artisan test (-SkipTests)" -ForegroundColor Yellow
}

Write-Host "==> [3/6] Build aset frontend (npm run build)..." -ForegroundColor Cyan
npm.cmd run build
Assert-Ok "npm run build"

$Stage = Join-Path ([System.IO.Path]::GetTempPath()) ("audio-stat-bundle-" + [guid]::NewGuid().ToString("N"))
$BundlePath = Join-Path $Root "deploy-bundle.tar.gz"

try {
    Write-Host "==> [4/6] Menyiapkan vendor produksi & mengemas bundle..." -ForegroundColor Cyan
    New-Item -ItemType Directory -Path $Stage -Force | Out-Null
    Copy-Item (Join-Path $Root "composer.json") $Stage
    Copy-Item (Join-Path $Root "composer.lock") $Stage

    Push-Location $Stage
    try {
        $env:COMPOSER_MEMORY_LIMIT = "-1"
        composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
        Assert-Ok "composer install --no-dev (staging)"
    } finally {
        Pop-Location
    }

    $PublicDir = Join-Path $Stage "public"
    New-Item -ItemType Directory -Path $PublicDir -Force | Out-Null
    Copy-Item (Join-Path $Root "public\build") $PublicDir -Recurse -Force

    if (Test-Path $BundlePath) { Remove-Item $BundlePath -Force }
    tar -czf $BundlePath -C $Stage vendor public/build
    Assert-Ok "tar -czf deploy-bundle.tar.gz"

    $SizeMb = [math]::Round((Get-Item $BundlePath).Length / 1MB, 2)
    Write-Host "    Ukuran bundle: $SizeMb MB" -ForegroundColor Green

    Write-Host "==> [5/6] Push kode ke ${Remote}/${Branch}..." -ForegroundColor Cyan
    $Dirty = git status --porcelain --untracked-files=no
    if ($Dirty) {
        Write-Host "    PERHATIAN: Ada perubahan lokal yang belum di-commit:" -ForegroundColor Yellow
        git status -s --untracked-files=no
        throw "Commit perubahan kode terlebih dahulu sebelum menjalankan deploy-local.ps1."
    }
    git push $Remote $Branch
    Assert-Ok "git push $Remote $Branch"

    Write-Host "==> [6/6] Upload bundle ke ${Remote}/${BundleBranch}..." -ForegroundColor Cyan
    $BlobSha = (git hash-object -w $BundlePath).Trim()
    Assert-Ok "git hash-object"

    $TreeFile = Join-Path $Stage "mktree.txt"
    [System.IO.File]::WriteAllBytes($TreeFile, [System.Text.Encoding]::ASCII.GetBytes("100644 blob $BlobSha`tdeploy-bundle.tar.gz`n"))
    $TreeSha = (cmd /c "git mktree < `"$TreeFile`"").Trim()
    Assert-Ok "git mktree"

    $SrcCommit = (git rev-parse --short HEAD).Trim()
    $CommitSha = (git commit-tree $TreeSha -m "chore(deploy): bundle vendor + public/build for $SrcCommit").Trim()
    Assert-Ok "git commit-tree"

    git push $Remote "${CommitSha}:refs/heads/${BundleBranch}" --force
    Assert-Ok "git push $Remote $BundleBranch"

    Write-Host ""
    Write-Host "==> Selesai! Kode di ${Remote}/${Branch} ($SrcCommit) & bundle di ${Remote}/${BundleBranch}." -ForegroundColor Green
    Write-Host "    Sekarang jalankan ./deploy.sh di server." -ForegroundColor Green
} finally {
    if (Test-Path $Stage) { Remove-Item $Stage -Recurse -Force -ErrorAction SilentlyContinue }
    if (Test-Path $BundlePath) { Remove-Item $BundlePath -Force -ErrorAction SilentlyContinue }
}
