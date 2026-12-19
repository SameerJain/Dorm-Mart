# Refreshes the graphify code map and keeps a dated snapshot.
# No AI: "graphify update" only parses files on this machine.
# Windows Task Scheduler runs this every Sunday ("Dorm Mart graphify weekly").

Set-Location "$PSScriptRoot\.."
$out = "graphify-out"

function Get-GraphCounts {
    (Select-String "$out\GRAPH_REPORT.md" -Pattern '^- (\d+) nodes \S+ (\d+) edges' -Encoding UTF8).Matches |
        ForEach-Object { "$($_.Groups[1].Value) nodes, $($_.Groups[2].Value) edges" }
}

$before = Get-GraphCounts
$log = @(cmd /c "graphify update . 2>&1")
$failed = $LASTEXITCODE -ne 0

if (-not $failed) {
    $snapshot = "$out\$(Get-Date -Format 'yyyy-MM-dd')"
    New-Item -ItemType Directory -Force $snapshot | Out-Null
    Copy-Item "$out\GRAPH_REPORT.md", "$out\graph.json", "$out\manifest.json", "$out\cost.json" $snapshot -ErrorVariable copyErrors
    $failed = $copyErrors.Count -gt 0
}

$result = if ($failed) { "FAILED" } else { "OK" }
$log += "$result $(Get-Date -Format 's'): $before -> $(Get-GraphCounts)"
$log | Set-Content "$out\update.log" -Encoding UTF8
$log
exit [int]$failed
