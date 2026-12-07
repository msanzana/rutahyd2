# Ruta H&D - almacenamiento local OneDrive con acuse Cloud Files.
# NO es un conector de GitHub-hosted runners ni un escritor FTPS.
[CmdletBinding()]
param(
    [Parameter(Mandatory=$true)][ValidateSet('Put','Verify')][string]$Mode,
    [Parameter(Mandatory=$true)][ValidatePattern('^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$')][string]$RunId,
    [Parameter(Mandatory=$true)][ValidateRange(1,999999)][int]$Sequence,
    [Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{64}$')][string]$ExpectedSha256,
    [string]$RecordFile,
    [ValidateRange(1,180)][int]$TimeoutSeconds=60
)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
if(-not $env:OneDrive -or -not (Test-Path -LiteralPath $env:OneDrive -PathType Container)){throw 'OneDrive no localizado'}
if(-not ('RutaHD.CloudState' -as [type])){
    Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
using Microsoft.Win32.SafeHandles;
namespace RutaHD {
public static class CloudState {
[StructLayout(LayoutKind.Sequential)] struct Tag { public uint attrs,tag; }
[DllImport("kernel32.dll",SetLastError=true)]
static extern bool GetFileInformationByHandleEx(SafeFileHandle h,int cls,out Tag t,uint size);
[DllImport("cldapi.dll")]
static extern uint CfGetPlaceholderStateFromAttributeTag(uint attrs,uint tag);
public static uint State(SafeFileHandle h){
  Tag t;
  if(!GetFileInformationByHandleEx(h,9,out t,8))throw new System.ComponentModel.Win32Exception();
  return CfGetPlaceholderStateFromAttributeTag(t.attrs,t.tag);
}
}}
'@
}
function Get-BytesHash([byte[]]$bytes){
    $h=[Security.Cryptography.SHA256]::Create()
    try {return [BitConverter]::ToString($h.ComputeHash($bytes)).Replace('-','').ToLowerInvariant()} finally {$h.Dispose()}
}
$documents=@('Documentos','Documents') | ForEach-Object {Join-Path $env:OneDrive $_} | Where-Object {Test-Path -LiteralPath (Join-Path $_ 'Ruta H&D - Respaldos privados') -PathType Container}
if(@($documents).Count -ne 1){throw 'Documentos OneDrive ambiguo o raiz de custodia no localizada'}
$root=Join-Path @($documents)[0] 'Ruta H&D - Respaldos privados'
if(-not (Test-Path -LiteralPath $root -PathType Container)){throw 'Raiz de custodia no localizada'}
$runFolder=Join-Path (Join-Path $root '04 - Registro y evidencias') $RunId
$name=('{0:D6}.json' -f $Sequence)
$dest=Join-Path $runFolder $name
if($Mode -eq 'Put'){
    if(-not $RecordFile){throw 'RecordFile requerido'}
    $source=Get-Item -LiteralPath $RecordFile
    if($source.PSIsContainer -or $source.Length -lt 2 -or $source.Length -gt 65536){throw 'Tamano de registro invalido'}
    [byte[]]$bytes=[IO.File]::ReadAllBytes($source.FullName)
    if((Get-BytesHash $bytes) -cne $ExpectedSha256){throw 'Hash de origen divergente'}
    $utf8=New-Object Text.UTF8Encoding($false,$true)
    $obj=$utf8.GetString($bytes)|ConvertFrom-Json
    if($obj.run -cne $RunId -or [int]$obj.seq -ne $Sequence -or $obj.plan -cnotmatch '^[a-f0-9]{64}$' -or $obj.backup -cnotmatch '^[a-f0-9]{64}$'){throw 'Vinculo del registro invalido'}
    [IO.Directory]::CreateDirectory($runFolder)|Out-Null
    # Nunca sobreescribir ni reparar un registro divergente.
    if(-not (Test-Path -LiteralPath $dest)){
        $stream=[IO.FileStream]::new($dest,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::Read,4096,[IO.FileOptions]::WriteThrough)
        try {$stream.Write($bytes,0,$bytes.Length);$stream.Flush($true)} finally {$stream.Dispose()}
    }
}
if(-not (Test-Path -LiteralPath $dest -PathType Leaf)){throw 'Registro ausente'}
$deadline=[DateTime]::UtcNow.AddSeconds($TimeoutSeconds)
do {
    $stream=[IO.File]::Open($dest,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::ReadWrite)
    try {
        if($stream.Length -lt 2 -or $stream.Length -gt 65536){throw 'Tamano de destino invalido'}
        $h=[Security.Cryptography.SHA256]::Create()
        try {$actual=[BitConverter]::ToString($h.ComputeHash($stream)).Replace('-','').ToLowerInvariant()} finally {$h.Dispose()}
        if($actual -cne $ExpectedSha256){throw 'Registro divergente; detener'}
        $state=[RutaHD.CloudState]::State($stream.SafeFileHandle)
        $synced=($state -ne [uint32]::MaxValue -and ($state -band 1) -eq 1 -and ($state -band 8) -eq 8)
    } finally {$stream.Dispose()}
    if($synced){break}
    Start-Sleep -Milliseconds 1000
} while([DateTime]::UtcNow -lt $deadline)
if(-not $synced){throw 'Acuse Cloud Files no acreditado; no autoriza escritura'}
[pscustomobject]@{run=$RunId;seq=$Sequence;sha256=$actual;cloud_state=$state;in_sync=$true;mode=$Mode;remote_readback=$false;production_writes_authorized=$false}|ConvertTo-Json -Compress
