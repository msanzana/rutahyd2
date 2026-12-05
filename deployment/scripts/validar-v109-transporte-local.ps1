# Valida solo el delta de transporte en una instancia efímera MariaDB.
# No toca servicios existentes, no utiliza .env de producción, no instala servicio Windows.
[CmdletBinding()]
param([Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{40}$')][string]$Commit)
$ErrorActionPreference='Stop'
$env:GIT_TERMINAL_PROMPT='0'
$root=Join-Path $env:TEMP ('RutaHD-integracion-'+[guid]::NewGuid().ToString())
[IO.Directory]::CreateDirectory($root)|Out-Null
$back=Join-Path $root 'backend'
$data=Join-Path $root 'mariadb'
$bin='C:\xampp\mysql\bin'
$port=13358
$server=$null
$rootPw=[guid]::NewGuid().ToString('N')
$fixturePw=[guid]::NewGuid().ToString('N')
$env:APP_ENV='testing';$env:APP_DEBUG='false'
$env:DB_CONNECTION='mysql';$env:DB_HOST='127.0.0.1';$env:DB_PORT=[string]$port
$env:DB_DATABASE='rutahyd_v109externo_ci';$env:DB_USERNAME='rutahd_fixture';$env:DB_PASSWORD=$fixturePw
$env:DB_URL='';$env:DB_SOCKET=''
$env:APP_KEY='base64:'+ [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes([guid]::NewGuid().ToString('N')))
$mysql=Join-Path $bin 'mysql.exe'
$log=Join-Path $root 'mariadb.log'
function Assert-Native([string]$message){if($LASTEXITCODE -ne 0){throw $message}}
function Assert-OwnedListener{
    if(-not $server -or $server.HasExited){throw 'Instancia fixture terminó'}
    $list=@(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue)
    if($list.Count -ne 1 -or $list[0].OwningProcess -ne $server.Id -or $list[0].LocalAddress -ne '127.0.0.1'){throw 'Puerto no pertenece al fixture'}
}
try{
    if(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue){throw 'Puerto de fixture ocupado'}
    & git -c core.autocrlf=false -c credential.helper= clone --quiet --depth 1 --single-branch --branch feature/v109-cierre-transporte-externo --no-tags https://github.com/msanzana/rutahyd2.git $back
    Assert-Native 'Clone fallido'
    if((& git -C $back rev-parse HEAD) -cne $Commit){throw 'Commit divergente'}
    & php -l (Join-Path $back 'tests\traspaso_externo_integracion_v109.php')
    Assert-Native 'Sintaxis fixture'
    Push-Location $back
    try{
        & composer install --no-dev --no-interaction --no-progress --prefer-dist --no-ansi
        Assert-Native 'Composer fallido'
    }finally{Pop-Location}
    'DEPENDENCIAS_FIXTURE_OK'
    & (Join-Path $bin 'mysql_install_db.exe') "--datadir=$data" "--password=$rootPw" "--port=$port" --silent
    Assert-Native 'Inicialización fixture fallida'
    $args=@('--no-defaults',"--basedir=C:\xampp\mysql","--datadir=$data",'--bind-address=127.0.0.1',"--port=$port",'--skip-log-bin','--innodb-buffer-pool-size=64M','--innodb-use-native-aio=0','--max-connections=12',"--log-error=$log")
    $server=Start-Process -FilePath (Join-Path $bin 'mysqld.exe') -ArgumentList $args -PassThru -WindowStyle Hidden
    $ok=$false
    for($i=0;$i -lt 30;$i++){
        if($server.HasExited){throw 'MariaDB fixture terminó'}
        $listener=@(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue)
        if($listener.Count -eq 1 -and $listener[0].OwningProcess -eq $server.Id -and $listener[0].LocalAddress -eq '127.0.0.1'){$ok=$true;break}
        Start-Sleep -Seconds 1
    }
    if(-not $ok){throw 'MariaDB fixture no disponible'}
    Assert-OwnedListener
    $env:MYSQL_PWD=$rootPw
    $sql="CREATE DATABASE rutahyd_v109externo_ci CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER 'rutahd_fixture'@'127.0.0.1' IDENTIFIED BY '$fixturePw'; GRANT ALL ON rutahyd_v109externo_ci.* TO 'rutahd_fixture'@'127.0.0.1';"
    & $mysql --no-defaults --protocol=TCP --host=127.0.0.1 "--port=$port" --user=root -e $sql
    Assert-Native 'Creación fixture fallida'
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    Assert-OwnedListener
    'MARIADB_FIXTURE_AISLADA_OK'
    Push-Location $back
    try {
        $output=Join-Path $root 'resultado.txt'
        & php tests/traspaso_externo_integracion_v109.php | Tee-Object -FilePath $output
        Assert-Native 'Integración fallida'
        if(-not (Select-String -LiteralPath $output -Pattern '^TRASPASO_EXTERNO_INTEGRACION_OK$' -Quiet)){throw 'Marcador final de integración ausente'}
    }finally{Pop-Location}
    Assert-OwnedListener
    'CIERRE_INTEGRACION_OK'
}catch{
    Write-Output ('FIXTURE_FALLO: '+$_.Exception.GetType().Name+' '+$_.Exception.Message.Replace($rootPw,'[redactado]').Replace($fixturePw,'[redactado]'))
    if(Test-Path -LiteralPath $log){
        'MARIADB_LOG_TAIL'
        Get-Content -LiteralPath $log -Tail 35 | ForEach-Object {$_.Replace($rootPw,'[redactado]').Replace($fixturePw,'[redactado]')}
    }
    throw
}finally{
    if($server -and -not $server.HasExited){
        try{Assert-OwnedListener;$env:MYSQL_PWD=$rootPw;& (Join-Path $bin 'mysqladmin.exe') --no-defaults --protocol=TCP --host=127.0.0.1 "--port=$port" --user=root shutdown 2>$null | Out-Null}catch{}
        if(-not $server.HasExited -and -not $server.WaitForExit(10000)){Stop-Process -Id $server.Id -Force}
    }
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $root -Recurse -Force -ErrorAction SilentlyContinue
}
