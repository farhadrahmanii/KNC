# Builds the helper with the compiler that ships with Windows, starts it, and
# starts it again at every sign in. Run it as the staff Windows user, after the
# ZK9500 driver is installed. It asks for FINGERPRINT_HELPER_SECRET from .env.
# For a RealScan-G10, install the RealScan Basic SDK first too.
# lib/ holds SourceAFIS 3.13.0 (Apache 2.0) and the NuGet packages it needs (MIT).
param(
    [string[]] $Origin = @('http://knc.test', 'https://omarzaymis.com'),
    [string] $ListenUrl = 'http://127.0.0.1:17890',
    [Parameter(Mandatory)] [string] $Secret
)

$ErrorActionPreference = 'Stop'

$library = "$env:WINDIR\System32\libzkfpcsharp.dll"
if (-not (Test-Path $library)) {
    throw 'libzkfpcsharp.dll is missing. Install the ZKFinger driver (setup.exe) first.'
}

$target = "$env:LOCALAPPDATA\KncFingerprint"
$exe = "$target\KncFingerprint.exe"

$running = Get-Process KncFingerprint -ErrorAction SilentlyContinue
if ($running) {
    $running | Stop-Process -Force
    $running | Wait-Process
}

New-Item $target -ItemType Directory -Force | Out-Null
Copy-Item $library, "$PSScriptRoot\lib\*.dll" $target -Force

# The RealScan library belongs to its maker, so it is copied from this PC and not kept in the repo.
$realScan = Get-ChildItem "${env:ProgramFiles(x86)}\Suprema\RealScan\SDK*\lib\RS_SDK_64.dll" -ErrorAction SilentlyContinue | Select-Object -Last 1
if ($realScan) {
    # RS_SDK.ini sits beside the library. Without it the reader calls a clean glass dirty and will not open.
    Copy-Item $realScan.FullName, (Join-Path $realScan.DirectoryName 'RS_SDK.ini') $target -Force
} else {
    Write-Host 'No RealScan SDK found, so only the ZK9500 will work.'
}

& "$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\csc.exe" /nologo /target:winexe /platform:x64 "/out:$exe" `
    "/reference:$target\libzkfpcsharp.dll" "/reference:$target\SourceAFIS.dll" `
    "/reference:$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\netstandard.dll" /reference:System.Configuration.dll /reference:System.Web.Extensions.dll /reference:System.Drawing.dll `
    "$PSScriptRoot\FingerprintHelper.cs"
if ($LASTEXITCODE -ne 0) {
    throw 'The helper did not compile.'
}

$escape = { param($value) [Security.SecurityElement]::Escape($value) }
@"
<?xml version="1.0" encoding="utf-8"?>
<configuration>
  <appSettings>
    <add key="ListenUrl" value="$(& $escape $ListenUrl)" />
    <add key="AllowedOrigins" value="$(& $escape ($Origin -join ','))" />
    <add key="Secret" value="$(& $escape $Secret)" />
  </appSettings>
  <runtime>
    <assemblyBinding xmlns="urn:schemas-microsoft-com:asm.v1">
      <dependentAssembly>
        <assemblyIdentity name="System.Buffers" publicKeyToken="cc7b13ffcd2ddd51" culture="neutral" />
        <bindingRedirect oldVersion="0.0.0.0-4.0.3.0" newVersion="4.0.3.0" />
      </dependentAssembly>
    </assemblyBinding>
  </runtime>
</configuration>
"@ | Set-Content "$exe.config" -Encoding UTF8

Set-ItemProperty 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Name KncFingerprint -Value "`"$exe`""
# Started through Windows itself, so the helper keeps running after this terminal is closed.
Invoke-CimMethod -ClassName Win32_Process -MethodName Create -Arguments @{ CommandLine = "`"$exe`""; CurrentDirectory = $target } | Out-Null

Write-Host "Fingerprint helper is running at $ListenUrl for $($Origin -join ', ')"
