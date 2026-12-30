# Refreshes the graphify code map and keeps a dated snapshot.
# No AI: "graphify update" only parses files on this machine.
# Windows Task Scheduler runs this every Sunday ("Dorm Mart graphify weekly").

param([switch]$CheckOnly)
Set-Location "$PSScriptRoot\.."
$out = "graphify-out"

function Get-GraphCounts {
    if (!(Test-Path "$out\GRAPH_REPORT.md")) { return }
    $row = Select-String "$out\GRAPH_REPORT.md" -Pattern '^- (\d+) nodes \S+ (\d+) edges' -Encoding UTF8 | Select-Object -First 1
    if ($row) {
        return @{ nodes = [int]$row.Matches[0].Groups[1].Value; edges = [int]$row.Matches[0].Groups[2].Value }
    }
}

$before = Get-GraphCounts
$log = @()
$failed = $false
if (!$CheckOnly) {
    $log = @(cmd /c "graphify update . 2>&1")
    $failed = $LASTEXITCODE -ne 0
}
$after = Get-GraphCounts
if (!$after.nodes -or !$after.edges) {
    $failed = $true
    $log += "Missing or empty graph report"
} elseif (!$failed) {
    foreach ($metric in 'nodes','edges') {
        if ($before) {
            $delta = $after[$metric] - $before[$metric]
            $log += "$metric`: $($before[$metric]) -> $($after[$metric]) (change $delta)"
            if ($after[$metric] -le 0.75 * $before[$metric]) {
                $log += "ALERT: $metric dropped by at least 25%"
                $failed = $true
            }
        }
    }
    $query = @(cmd /c "graphify query image_upload --budget 200 2>&1")
    if ($LASTEXITCODE -ne 0 -or !($query -match 'NODE image_upload\.php ')) {
        $failed = $true
        $log += "Upload helper missing from graph query"
    }
}

if (!$failed -and !$CheckOnly) {
    $snapshot = "$out\$(Get-Date -Format 'yyyy-MM-dd')"
    New-Item -ItemType Directory -Force $snapshot | Out-Null
    Copy-Item "$out\GRAPH_REPORT.md", "$out\graph.json", "$out\manifest.json", "$out\cost.json" $snapshot -ErrorVariable copyErrors
    $failed = $copyErrors.Count -gt 0
}

$result = if ($failed) { "FAILED" } else { "OK" }
$summary = "$result $(Get-Date -Format 's'): $($after.nodes) nodes, $($after.edges) edges"
$log += $summary
if ($failed) { Write-Warning "Graphify: $summary" }
if (!$CheckOnly) {
    $log | Set-Content "$out\update.log" -Encoding UTF8 -ErrorAction Stop
    $log | Where-Object { $_ -match '^(nodes:|edges:|ALERT:|OK |FAILED )' } |
        Add-Content "$out\history.log" -Encoding UTF8 -ErrorAction Stop
}
$log
exit [int]$failed
