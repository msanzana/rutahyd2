<?php
declare(strict_types=1);
// Ruta H&D: ejecutor temporal DDL55, cerrado a SQL suministrado por HTTP.
const RHD_RUN = '__RUN_ID__';
const RHD_INSPECT_HASH = '__INSPECT_SHA256__';
const RHD_ALTER_HASH = '__ALTER_SHA256__';
const RHD_CREATE_HASH = '__CREATE_SHA256__';
const RHD_EXPIRES = __EXPIRES_UNIX__;
const RHD_ALTER_B64 = '__ALTER_B64__';
const RHD_CREATE_B64 = '__CREATE_B64__';
const RHD_DB = 'if0_43460400_rutahyd2_es';
const RHD_EXT = 'inventario_traspasos_documentos_externos';
const RHD_PLAN = '7f8f72555616926d58766caf141d54a61af7466745d6b3c218c3d4a406e5f9a5';
const RHD_STEPS = [1=>'19738e428ff982f83be35b196eeb370fb44295fa737d7d03a52810f9eb4c7fff',2=>'b708db010ca560ed15cf87ef65d42cde09b8e02dbf9327eea82d17fdae18591b'];
const RHD_BEFORE = [
    'inventario_traspasos'=>'b88e91b68e240f2a95cc31afafea80659682fba6c0fbab54f3046601583e13c7',
    'inventario_operaciones'=>'44929cb777b63fcb63840a2bd10e3333ccd2a1d9c47ed15e5261097dd6183d19',
    'usuarios'=>'2253272f19347c94608e79534d252d543690eebacfe969ab11c742d337bf651e'
];
function rhd_need(bool $ok, string $code): void { if (!$ok) throw new RuntimeException($code); }
function rhd_sha(string $s): string { return hash('sha256',$s); }
function rhd_sql(): array {
    $sql=[1=>base64_decode(RHD_ALTER_B64,true),2=>base64_decode(RHD_CREATE_B64,true)];
    foreach ($sql as $i=>$s) rhd_need(is_string($s)&&hash_equals(RHD_STEPS[$i],rhd_sha($s)), 'SQL_HASH');
    return $sql;
}
// Normalize known SHOW CREATE syntax only; preserve quoted literal contents.
// All expressions must match complete known variants, not arbitrary substrings.
function rhd_tokens(string $s): string {
    $re = "~'(?:''|[^'])*'|\x60[A-Za-z0-9_]+\x60|[A-Za-z_][A-Za-z0-9_]*|[0-9]+|<>|>=|<=|[(),=><*+/-]~";
    $n=preg_match_all($re,$s,$m,PREG_OFFSET_CAPTURE);
    rhd_need($n!==false,'TOKENIZE');
    $tokens=[];$end=0;
    foreach($m[0] as [$t,$at]){
        rhd_need(trim(substr($s,$end,$at-$end))==='','TOKEN_GAP');
        $tokens[]=str_starts_with($t,"'")?$t:strtolower(trim($t,chr(96)));
        $end=$at+strlen($t);
    }
    rhd_need(trim(substr($s,$end))==='','TOKEN_TAIL');
    return implode(' ',$tokens);
}
function rhd_canon(string $s): string {
    $s=rhd_tokens($s);
    $s=str_replace('bigint ( 20 ) unsigned','bigint unsigned',$s);
    $s=preg_replace('/\bcurrent_timestamp \( \)/','current_timestamp',$s);
    if(str_contains($s,' foreign key ')) {
        $s=str_replace([' on delete restrict',' on update restrict',' on delete no action',' on update no action'],'',$s);
    }
    return $s;
}
function rhd_check_alter(string $ddl): bool {
    $lines=explode("\n",$ddl);$col=0;$ck=0;$keep=[];
    $expectedCol=rhd_canon("alcance_traslado enum('INTERNO','EXTERNO') NOT NULL DEFAULT 'INTERNO'");
    $checks=[
        "CONSTRAINT chk_hd_tr_ambito_externo CHECK (alcance_traslado = 'INTERNO' OR (modalidad = 'DESPACHO_RECEPCION' AND guia_despacho_id IS NULL))",
        "CONSTRAINT chk_hd_tr_ambito_externo CHECK (alcance_traslado = 'INTERNO' OR modalidad = 'DESPACHO_RECEPCION' AND guia_despacho_id IS NULL)"
    ];
    $checks=array_map('rhd_canon',$checks);
    foreach($lines as $line) {
        $s=rtrim(trim($line),',');
        if(preg_match('/^\x60alcance_traslado\x60\s/i',$s)) {
            if(rhd_canon($s)!==$expectedCol)return false;
            $col++;continue;
        }
        if(preg_match('/^CONSTRAINT \x60chk_hd_tr_ambito_externo\x60 CHECK /i',$s)) {
            if(!in_array(rhd_canon($s),$checks,true))return false;
            $ck++;continue;
        }
        $keep[]=$line;
    }
    if($col!==1||$ck!==1||count($keep)<3)return false;
    $i=count($keep)-2;
    $keep[$i]=rtrim($keep[$i],',');
    return hash_equals(RHD_BEFORE['inventario_traspasos'],rhd_sha(implode("\n",$keep)));
}
function rhd_external_expected(): array {
    return [
        'columns'=>[
            'traspaso_id BIGINT UNSIGNED NOT NULL',
            'operacion_id BIGINT UNSIGNED NOT NULL',
            'rut_emisor VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL',
            'folio BIGINT UNSIGNED NOT NULL',
            'fecha_emision DATE NOT NULL',
            'snapshot_documental LONGTEXT NOT NULL',
            'documento_pdf MEDIUMBLOB NOT NULL',
            'documento_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL',
            'consulta_pdf MEDIUMBLOB NOT NULL',
            'consulta_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL',
            'contrato_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL',
            'creado_por BIGINT UNSIGNED NOT NULL',
            'creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'revisado_por BIGINT UNSIGNED DEFAULT NULL',
            'revisado_en DATETIME DEFAULT NULL'
        ],
        'keys'=>[
            'PRIMARY KEY (traspaso_id)',
            'UNIQUE KEY uq_hd_tr_ext_op (operacion_id)',
            'UNIQUE KEY uq_hd_tr_ext_folio (rut_emisor, folio)',
            'KEY ix_hd_tr_ext_creador (creado_por)',
            'KEY ix_hd_tr_ext_revisor (revisado_por)'
        ],
        'foreign'=>[
            'CONSTRAINT fk_hd_tr_ext_traspaso FOREIGN KEY (traspaso_id) REFERENCES inventario_traspasos (id)',
            'CONSTRAINT fk_hd_tr_ext_op FOREIGN KEY (operacion_id) REFERENCES inventario_operaciones (id)',
            'CONSTRAINT fk_hd_tr_ext_creador FOREIGN KEY (creado_por) REFERENCES usuarios (id)',
            'CONSTRAINT fk_hd_tr_ext_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id)'
        ],
        'checks'=>[
            ['CONSTRAINT chk_hd_tr_ext_folio CHECK (folio > 0)'],
            ['CONSTRAINT chk_hd_tr_ext_snapshot CHECK (JSON_VALID(snapshot_documental))'],
            ['CONSTRAINT chk_hd_tr_ext_pdf CHECK (OCTET_LENGTH(documento_pdf) BETWEEN 8 AND 1048576 AND OCTET_LENGTH(consulta_pdf) BETWEEN 8 AND 1048576 AND documento_sha256 <> consulta_sha256)'],
            ['CONSTRAINT chk_hd_tr_ext_revision CHECK ((revisado_por IS NULL AND revisado_en IS NULL) OR (revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND revisado_por <> creado_por))',
             'CONSTRAINT chk_hd_tr_ext_revision CHECK (revisado_por IS NULL AND revisado_en IS NULL OR revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND revisado_por <> creado_por)']
        ]
    ];
}
function rhd_check_external(string $ddl): bool {
    $lines=explode("\n",$ddl);
    if(array_shift($lines)!=='CREATE TABLE '.chr(96).RHD_EXT.chr(96).' (')return false;
    if(rhd_canon((string)array_pop($lines))!==rhd_canon(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'))return false;
    $got=['columns'=>[],'keys'=>[],'foreign'=>[],'checks'=>[]];
    foreach($lines as $l){
        $l=trim($l);$c=rhd_canon(rtrim($l,','));
        if(preg_match('/^\x60[A-Za-z0-9_]+\x60\s/',$l))$got['columns'][]=$c;
        elseif(preg_match('/^(?:PRIMARY KEY|UNIQUE KEY|KEY)\s/i',$l))$got['keys'][]=$c;
        elseif(preg_match('/^CONSTRAINT .* FOREIGN KEY /i',$l))$got['foreign'][]=$c;
        elseif(preg_match('/^CONSTRAINT .* CHECK /i',$l))$got['checks'][]=$c;
        else return false;
    }
    $e=rhd_external_expected();
    if($got['columns']!==array_map('rhd_canon',$e['columns']))return false;
    foreach(['keys','foreign'] as $group){
        $a=$got[$group];$b=array_map('rhd_canon',$e[$group]);sort($a);sort($b);
        if($a!==$b)return false;
    }
    if(count($got['checks'])!==count($e['checks']))return false;
    foreach($e['checks'] as $variants){
        if(count(array_intersect($got['checks'],array_map('rhd_canon',$variants)))!==1)return false;
    }
    return true;
}
function rhd_ddl(PDO $pdo,string $t): string {
    rhd_need(isset(RHD_BEFORE[$t])||$t===RHD_EXT,'TABLE_NOT_ALLOWED');
    $row=$pdo->query('SHOW CREATE TABLE '.$t)->fetch(PDO::FETCH_NUM);
    rhd_need(is_array($row)&&($row[0]??null)===$t&&is_string($row[1]??null),'SHOW_CREATE');
    return $row[1];
}
function rhd_state(PDO $pdo): array {
    $identity=$pdo->query('SELECT DATABASE() AS base, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
    rhd_need(($identity['base']??null)===RHD_DB&&str_starts_with((string)($identity['version']??''),'11.8.10-MariaDB'),'DB_IDENTITY');
    $inventory=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $hashes=[];$tr='';
    foreach(RHD_BEFORE as $t=>$expected){
        rhd_need(in_array($t,$inventory,true),'TABLE_MISSING');
        $d=rhd_ddl($pdo,$t);$hashes[$t]=rhd_sha($d);
        if($t==='inventario_traspasos')$tr=$d;
        else rhd_need(hash_equals($expected,$hashes[$t]),'REFERENCE_DIVERGENCE');
    }
    $exists=in_array(RHD_EXT,$inventory,true);
    if(!$exists&&count($inventory)===110&&hash_equals(RHD_BEFORE['inventario_traspasos'],$hashes['inventario_traspasos']))$state='before';
    elseif(rhd_check_alter($tr)){
        if(!$exists&&count($inventory)===110)$state='altered';
        elseif($exists&&count($inventory)===111){
            $d=rhd_ddl($pdo,RHD_EXT);$hashes[RHD_EXT]=rhd_sha($d);
            $state=rhd_check_external($d)?'complete':'divergent';
        }else $state='divergent';
    }else $state='divergent';
    return ['state'=>$state,'hashes'=>$hashes,'table_count'=>count($inventory),'external_present'=>$exists];
}
function rhd_mark(string $dir,string $kind): void {
    rhd_need(in_array($kind,['1-intent','1-done','2-intent','2-done'],true),'MARK_KIND');
    $f=@fopen($dir.'/rutahd-ddl55-'.RHD_RUN.'-'.$kind.'.log','x');
    rhd_need(is_resource($f),'MARK_EXISTS_OR_UNAVAILABLE');
    try{
        $text=RHD_PLAN.' '.RHD_RUN.' '.$kind.' '.gmdate('c')."\n";
        rhd_need(fwrite($f,$text)===strlen($text)&&fflush($f)&&function_exists('fsync')&&fsync($f),'MARK_DURABILITY');
    }finally{fclose($f);}
}
function rhd_done(string $dir,int $i): bool {
    return is_file($dir.'/rutahd-ddl55-'.RHD_RUN.'-'.$i.'-done.log');
}
function rhd_selftest(string $fixture): void {
    $s=json_decode(file_get_contents($fixture),true,512,JSON_THROW_ON_ERROR);
    foreach($s['tables'] as $t){
        $raw=str_replace("\xc2\xa0",'  ',$t['ddl']);
        rhd_need(hash_equals(RHD_BEFORE[$t['table']],rhd_sha($raw)),'FIXTURE_BEFORE');
        if($t['table']==='inventario_traspasos')$tr=$raw;
    }
    $insert="  ".chr(96)."alcance_traslado".chr(96)." enum('INTERNO','EXTERNO') NOT NULL DEFAULT 'INTERNO',\n";
    $altered=str_replace("  PRIMARY KEY",$insert."  PRIMARY KEY",$tr);
    $altered=str_replace("\n) ENGINE",",\n  CONSTRAINT ".chr(96)."chk_hd_tr_ambito_externo".chr(96)." CHECK (".chr(96)."alcance_traslado".chr(96)." = 'INTERNO' or ".chr(96)."modalidad".chr(96)." = 'DESPACHO_RECEPCION' and ".chr(96)."guia_despacho_id".chr(96)." is null)\n) ENGINE",$altered);
    rhd_need(rhd_check_alter($altered)&&!rhd_check_alter($tr)&&!rhd_check_alter(str_replace("DEFAULT 'INTERNO'","DEFAULT 'EXTERNO'",$altered))&&!rhd_check_alter(str_replace('varchar(60)','varchar(61)',$altered)),'FIXTURE_ALTER');
    $x=rhd_external_expected();$lines=[];
    foreach($x['columns'] as $c){[$n,$tail]=explode(' ',$c,2);$lines[]='  '.chr(96).$n.chr(96).' '.$tail;}
    foreach(['keys','foreign'] as $g)foreach($x[$g] as $v)$lines[]='  '.$v;
    foreach($x['checks'] as $v)$lines[]='  '.$v[0];
    $ext='CREATE TABLE '.chr(96).RHD_EXT.chr(96)." (\n".implode(",\n",$lines)."\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    rhd_need(rhd_check_external($ext)&&!rhd_check_external(str_replace('MEDIUMBLOB','BLOB',$ext))&&!rhd_check_external(str_replace('folio > 0','folio >= 0',$ext))&&!rhd_check_external(str_replace('ON DELETE RESTRICT','ON DELETE CASCADE',str_replace('REFERENCES usuarios (id)','REFERENCES usuarios (id) ON DELETE RESTRICT',$ext))),'FIXTURE_EXTERNAL');
    rhd_sql();
    echo "DDL55_CONTRATOS_LOCALES_OK\n";
}
if(PHP_SAPI==='cli'&&($argv[1]??'')==='--selftest'){rhd_selftest($argv[2]);exit;}
ini_set('display_errors','0');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Content-Type: application/json; charset=utf-8');
function rhd_reply(int $status,array $body): never {
    http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);exit;
}
$token=$_SERVER['HTTP_X_RUTAHD_MAINTENANCE']??'';
$action=file_get_contents('php://input',false,null,0,8);
$auth=['inspect'=>RHD_INSPECT_HASH,'alter'=>RHD_ALTER_HASH,'create'=>RHD_CREATE_HASH];
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'
 || !in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)
 || time()>=RHD_EXPIRES || !is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)
 || ($_SERVER['QUERY_STRING']??'')!==''||!is_string($action)||!isset($auth[$action])
 || (int)($_SERVER['CONTENT_LENGTH']??0)!==strlen($action)
 || !hash_equals($auth[$action],rhd_sha($token)))rhd_reply(404,['estado'=>'no_disponible']);
unset($token);
$phase='bootstrap';$attempted=false;$pdo=null;$locked=false;$level=ob_get_level();ob_start();
$reply=['run'=>RHD_RUN,'plan'=>RHD_PLAN,'action'=>$action];$http=503;
try {
    $sql=rhd_sql();
    $base=__DIR__.'/api-v2';
    require $base.'/vendor/autoload.php';
    $app=require $base.'/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $phase='connection';$pdo=$app->make('db')->connection()->getPdo();
    rhd_need($pdo instanceof PDO&&$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql','PDO_DRIVER');
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $phase='lock';
    $locked=(int)$pdo->query("SELECT GET_LOCK('rutahd_ddl55_if0_43460400',0)")->fetchColumn()===1;
    rhd_need($locked,'LOCK_UNAVAILABLE');
    $phase='precondition';$pre=rhd_state($pdo);
    if($action==='inspect'){
        $reply+=['estado'=>'DDL55_INSPECTED','attempted'=>false,'schema'=>$pre];$http=200;
    }else{
        $i=$action==='alter'?1:2;
        rhd_need($pre['state']===($i===1?'before':'altered'),'SCHEMA_PRECONDITION');
        rhd_need(time()<RHD_EXPIRES,'EXPIRED_BEFORE_WRITE');
        $dir=realpath($app->storagePath('framework'));
        rhd_need(is_string($dir)&&is_dir($dir)&&is_writable($dir),'PRIVATE_MARK_DIR');
        if($i===2)rhd_need(rhd_done($dir,1),'STEP1_NOT_CONFIRMED');
        $phase='intent';rhd_mark($dir,$i.'-intent');
        $phase='execute';$attempted=true;
        rhd_need($pdo->exec($sql[$i])!==false,'DDL_EXEC_FAILED');
        $phase='postcondition';$post=rhd_state($pdo);
        rhd_need($post['state']===($i===1?'altered':'complete'),'SCHEMA_POSTCONDITION');
        $phase='done';rhd_mark($dir,$i.'-done');
        $reply+=['estado'=>'DDL55_STEP_OK','attempted'=>true,'step'=>$i,'statement_sha256'=>RHD_STEPS[$i],'schema'=>$post];$http=200;
    }
}catch(Throwable $e){
    $reply+=['estado'=>'DDL55_DETENIDO','phase'=>$phase,'attempted'=>$attempted,
        'sqlstate'=>$e instanceof PDOException&&preg_match('/\A[A-Z0-9]{5}\z/',(string)$e->getCode())?(string)$e->getCode():null];
}finally{
    if($locked&&$pdo instanceof PDO){try{$pdo->query("SELECT RELEASE_LOCK('rutahd_ddl55_if0_43460400')");}catch(Throwable $e){}}
    while(ob_get_level()>$level)ob_end_clean();
}
rhd_reply($http,$reply);
