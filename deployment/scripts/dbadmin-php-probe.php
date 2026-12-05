<?php
declare(strict_types=1);
// Ruta H&D: sonda temporal de MariaDB. NO acepta SQL ni ejecuta DDL.
ini_set('display_errors', '0');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Content-Type: application/json; charset=utf-8');
const RHD_RUN = '__RUN_ID__';
const RHD_TOKEN_HASH = '__TOKEN_SHA256__';
const RHD_EXPIRES = __EXPIRES_UNIX__;
const RHD_DB = 'if0_43460400_rutahyd2_es';
function rhd_reply(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    exit;
}
$token = $_SERVER['HTTP_X_RUTAHD_MAINTENANCE'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
    || time() >= RHD_EXPIRES || !is_string($token)
    || !preg_match('/\A[a-f0-9]{64}\z/D', $token)
    || !hash_equals(RHD_TOKEN_HASH, hash('sha256', $token))
    || ($_SERVER['QUERY_STRING'] ?? '') !== ''
    || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) !== 5
    || file_get_contents('php://input', false, null, 0, 6) !== 'probe') {
    rhd_reply(404, ['estado'=>'no_disponible']);
}
unset($token);
$stage = 'bootstrap';
$level = ob_get_level();
ob_start();
try {
    $base = __DIR__ . '/api-v2';
    require $base . '/vendor/autoload.php';
    $app = require $base . '/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $stage = 'conexion';
    $pdo = $app->make('db')->connection()->getPdo();
    if (!$pdo instanceof PDO || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        throw new RuntimeException('driver');
    }
    $stage = 'identidad';
    $info = $pdo->query('SELECT DATABASE() AS base, VERSION() AS version, 1 AS prueba')->fetch(PDO::FETCH_ASSOC);
    if (!is_array($info) || ($info['base'] ?? null) !== RHD_DB || (int)($info['prueba'] ?? 0) !== 1) {
        throw new RuntimeException('base');
    }
    $stage = 'esquema';
    $inventory = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $expected = ['inventario_traspasos','inventario_operaciones','usuarios'];
    $tables = [];
    foreach ($expected as $table) {
        if (!in_array($table, $inventory, true)) throw new RuntimeException('tabla');
        // Identificador exclusivamente de lista fija, no procede de HTTP.
        $row = $pdo->query('SHOW CREATE TABLE ' . $table)->fetch(PDO::FETCH_NUM);
        $ddl = $row[1] ?? '';
        if (!is_string($ddl) || ($row[0] ?? '') !== $table
            || !str_starts_with($ddl, 'CREATE TABLE ' . chr(96) . $table . chr(96))
            || !preg_match('/\)\s*ENGINE\s*=\s*InnoDB\b/i', $ddl)) {
            throw new RuntimeException('estructura');
        }
        $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1')->fetchColumn();
        $tables[$table] = [
            'sha256'=>hash('sha256', $ddl),
            'bytes'=>strlen($ddl),
            'pk_bigint_unsigned'=>(bool)preg_match('/^\s*\x60id\x60 bigint(?:\(\d+\))? unsigned NOT NULL\b/im', $ddl)
                && (bool)preg_match('/PRIMARY KEY \(\x60id\x60\)/i', $ddl),
        ];
        if ($table === 'inventario_traspasos') {
            $tables[$table]['alcance_presente'] = (bool)preg_match('/^\s*\x60alcance_traslado\x60\s/im', $ddl);
            $tables[$table]['check_externo_presente'] = str_contains($ddl, 'chk_hd_tr_ambito_externo');
        }
    }
    $version = preg_replace('/[^A-Za-z0-9._+\-]/', '', (string)($info['version'] ?? ''));
    while (ob_get_level() > $level) ob_end_clean();
    rhd_reply(200, ['estado'=>'DB_INTERNA_OK','run'=>RHD_RUN,'base_correcta'=>true,
        'mariadb'=>stripos($version,'MariaDB')!==false,'version'=>substr($version,0,80),
        'tablas'=>$tables,'total_tablas'=>count($inventory),
        'tabla_externa_presente'=>in_array('inventario_traspasos_documentos_externos',$inventory,true),
        'escrituras_sql'=>0,'ddl_habilitado'=>false]);
} catch (Throwable $e) {
    while (ob_get_level() > $level) ob_end_clean();
    rhd_reply(503, ['estado'=>'DB_INTERNA_NO_ACREDITADA','run'=>RHD_RUN,
        'etapa'=>$stage,'escrituras_sql'=>0,'ddl_habilitado'=>false]);
}
