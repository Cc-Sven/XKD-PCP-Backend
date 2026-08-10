function Write-Utf8NoBom([string]$Path, [string]$Content) { [System.IO.File]::WriteAllText($Path, $Content, (New-Object System.Text.UTF8Encoding($false))) }
$ErrorActionPreference = 'Stop'
$tmp = Join-Path $env:TEMP 'xkd-e2e'
Write-Utf8NoBom "$tmp-login.json" '{"email":"demo@xkd.local","password":"Demo@123456"}'
Write-Utf8NoBom "$tmp-task.json" '{"title":"E2E 验证任务","priority":"高"}'
Write-Utf8NoBom "$tmp-patch.json" '{"status":"已完成"}'
Write-Utf8NoBom "$tmp-settings.json" '{"theme":"light","confetti":false}'
Write-Utf8NoBom "$tmp-up.txt" 'XKD-PCP E2E upload test 中文内容'

$job = Start-Job -ScriptBlock { Set-Location "E:\wenxibuddy\XKD-PCP-Backend"; & "D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe" -S 127.0.0.1:4005 -t public public\index.php }
Start-Sleep -Seconds 2
try {
  Write-Host '=== 1. health ==='
  curl.exe -s http://127.0.0.1:4005/api/health
  Write-Host "`n=== 2. login demo ==="
  $login = curl.exe -s -X POST http://127.0.0.1:4005/api/auth/login -H "Content-Type: application/json" --data-binary "@$tmp-login.json"
  Write-Host $login
  $token = ($login | ConvertFrom-Json).accessToken
  Write-Host '=== 3. bootstrap ==='
  $boot = curl.exe -s http://127.0.0.1:4005/api/bootstrap -H "Authorization: Bearer $token"
  $bootObj = $boot | ConvertFrom-Json
  Write-Host ("模块: {0}  tasks数: {1}  files数: {2}" -f ($bootObj.modules.PSObject.Properties.Name -join ','), $bootObj.modules.tasks.Count, $bootObj.modules.files.Count)
  Write-Host '=== 4. 新建任务 ==='
  $newTask = curl.exe -s -X POST http://127.0.0.1:4005/api/tasks -H "Authorization: Bearer $token" -H "Content-Type: application/json" --data-binary "@$tmp-task.json"
  Write-Host $newTask
  $taskId = ($newTask | ConvertFrom-Json).id
  Write-Host '=== 5. PATCH 任务 ==='
  curl.exe -s -X PATCH "http://127.0.0.1:4005/api/tasks/$taskId" -H "Authorization: Bearer $token" -H "Content-Type: application/json" --data-binary "@$tmp-patch.json"
  Write-Host "`n=== 6. 上传文件 ==="
  $up = curl.exe -s -X POST http://127.0.0.1:4005/api/files/upload -H "Authorization: Bearer $token" -F "file=@$tmp-up.txt" -F "title=E2E文档" -F "category=测试"
  Write-Host $up
  $upId = ($up | ConvertFrom-Json).id
  Write-Host '=== 7. 下载 ==='
  $dl = curl.exe -s -o "$tmp-dl.txt" -w "%{http_code}" "http://127.0.0.1:4005/api/files/$upId/download" -H "Authorization: Bearer $token"
  Write-Host ("HTTP {0} 下载内容: {1}" -f $dl, (Get-Content "$tmp-dl.txt" -Encoding UTF8 -Raw))
  Write-Host '=== 8. settings PATCH ==='
  curl.exe -s -X PATCH http://127.0.0.1:4005/api/settings -H "Authorization: Bearer $token" -H "Content-Type: application/json" --data-binary "@$tmp-settings.json"
  Write-Host "`n=== 9. 越权用例：无 token ==="
  curl.exe -s http://127.0.0.1:4005/api/bootstrap
  Write-Host ''
} finally {
  Stop-Job $job -ErrorAction SilentlyContinue
  Remove-Job $job -Force -ErrorAction SilentlyContinue
  Remove-Item "$env:TEMP\xkd-e2e-*" -Force -ErrorAction SilentlyContinue
}
