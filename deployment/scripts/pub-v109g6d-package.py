import hashlib, os, re, stat, zipfile
from pathlib import Path
def check(condition, message):
    if not condition:
        raise SystemExit(message)
def allowed(name):
    if name in {'ESTADO.txt', 'SHA256SUMS'}:
        return True
    parts = name.split('/')
    if len(parts) < 3 or parts[0] not in {'candidato', 'referencia'}:
        return False
    if not all(re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*', p) for p in parts):
        return False
    if any(p.lower() in {'vendor', 'node_modules', 'storage', 'secrets', 'credentials', 'database', 'tests', 'backups'} for p in parts):
        return False
    if any(re.search(r'(?i)(?:^|[_.-])(secret|credential|password|private[_-]?key|env)(?:[_.-]|$)', p) for p in parts):
        return False
    relative = '/'.join(parts[2:])
    if parts[1] == 'backend':
        return relative == 'routes/api.php' or (relative.startswith(('app/', 'config/')) and relative.endswith('.php'))
    if parts[1] == 'frontend':
        return relative == 'index.html' or (relative.startswith('assets/') and Path(relative).suffix.lower() in {'.js', '.css', '.png', '.jpg', '.jpeg', '.webp', '.svg', '.woff2', '.ico'})
    return False
with zipfile.ZipFile('paquete.zip') as z:
    entries = z.infolist()
    check(0 < len(entries) <= 2000, 'Cantidad de entradas fuera de limite')
    check(sum(e.file_size for e in entries) <= 100 * 1024 * 1024, 'ZIP expandido demasiado grande')
    files = {}
    seen = set()
    for e in entries:
        name = e.filename.rstrip('/')
        check(name and all(re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*', p) for p in name.split('/')), 'Ruta insegura')
        check(name.lower() not in seen, 'Ruta duplicada o colision de mayusculas')
        seen.add(name.lower())
        mode = stat.S_IFMT(e.external_attr >> 16)
        check(mode in {0, stat.S_IFREG, stat.S_IFDIR}, 'Enlace o archivo especial no permitido')
        check(not (e.flag_bits & 1), 'Archivo cifrado no permitido')
        if e.is_dir():
            check(name.split('/')[0] in {'candidato', 'referencia'} and len(name.split('/')) <= 20, 'Directorio no permitido')
            continue
        check(mode != stat.S_IFDIR and allowed(name), 'Archivo fuera del alcance permitido: ' + name)
        files[name] = z.read(e)
check({'ESTADO.txt','SHA256SUMS'} <= files.keys(), 'Metadatos de paquete incompletos')
estado = files['ESTADO.txt'].decode('utf-8')
check(estado.splitlines() and estado.splitlines()[0].startswith(os.environ['VERSION'] + ':'), 'Version del paquete no coincide')
manifest = {}
for line in files['SHA256SUMS'].decode('ascii').splitlines():
    match = re.fullmatch(r'([0-9a-f]{64}) [ *](\S+)', line)
    check(match is not None, 'Linea de manifiesto invalida')
    digest, name = match.groups()
    check(name not in manifest and name not in {'ESTADO.txt', 'SHA256SUMS'}, 'Entrada de manifiesto duplicada o invalida')
    manifest[name] = digest
payload = set(files) - {'ESTADO.txt', 'SHA256SUMS'}
check(set(manifest) == payload, 'El manifiesto no cubre exactamente todos los archivos')
for name, digest in manifest.items():
    check(hashlib.sha256(files[name]).hexdigest() == digest, 'Hash incorrecto: ' + name)
candidate = {p for p in payload if p.startswith('candidato/')}
reference = {p for p in payload if p.startswith('referencia/')}
check(candidate and reference, 'Faltan candidatos o referencias')
check(all('candidato/' + p.removeprefix('referencia/') in candidate for p in reference), 'Referencia sin candidato')
backend = sum(p.startswith('candidato/backend/') for p in candidate)
frontend = sum(p.startswith('candidato/frontend/') for p in candidate)
allowed_paths = {
    'backend/app/Http/Controllers/AjustesGeneralesControlador.php',
    'backend/app/Http/Controllers/DevolucionesInventarioControlador.php',
    'backend/app/Http/Controllers/TiposDocumentosControlador.php',
    'backend/app/Services/DocumentoInternoDevolucion.php',
    'backend/app/Services/GrafoReferenciasDevolucion.php',
    'backend/app/Services/LectorEvidenciaDevolucion.php',
    'backend/app/Services/LectorSaldoDevolucionReferencia.php',
    'backend/app/Services/PlanDevolucionInventario.php',
    'backend/app/Services/PlanDevolucionMixta.php',
    'backend/app/Services/ReferenciaDevolucionCompra.php',
    'backend/app/Services/ReferenciaDevolucionDespacho.php',
    'backend/app/Services/SaldoDevolucionMixta.php',
    'backend/app/Services/SaldoDevolucionReferencia.php',
    'backend/app/Services/VerificadorDetalleDevolucion.php',
    'backend/config/devoluciones.php',
    'backend/routes/api.php',
    'frontend/assets/js/app-produccion.js',
    'frontend/assets/js/catalogos-api.js',
    'frontend/assets/js/inventario-v104.js',
    'frontend/index.html',
}
check((backend, frontend)==(16,4) and candidate=={'candidato/'+p for p in allowed_paths}, 'Alcance V109G6D incorrecto')
check(reference=={'referencia/backend/app/Http/Controllers/AjustesGeneralesControlador.php','referencia/backend/app/Http/Controllers/TiposDocumentosControlador.php','referencia/backend/routes/api.php','referencia/frontend/assets/js/app-produccion.js','referencia/frontend/assets/js/catalogos-api.js','referencia/frontend/assets/js/inventario-v104.js','referencia/frontend/index.html'}, 'Referencias V109G6D incorrectas')
out = Path('paquete')
out.mkdir(exist_ok=False)
for name, content in files.items():
    target = out / name
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(content)
print(f'INTEGRIDAD CORRECTA: backend={backend}, frontend={frontend}, referencias={len(reference)}')

# Verify the exact reviewed closed configuration, without including PHP.
source=(out/'candidato/backend/config/devoluciones.php').read_text(encoding='utf-8')
expected={'mixto_verificado':'false','mixto_referencias_verificadas':'false','historial_verificado':'false','clase_operacion':'null','tipo_documento_interno':'null','origenes_verificados':'[]','contratos':'[]','referencias_verificadas':'false','escrituras':'false','integracion_comercial_verificada':'false','aislamiento_verificado':'false'}
normalized=re.sub(r'\s+', '', re.sub(r'//[^\n]*','',source))
match=re.fullmatch(r"<\?phpreturn\[(.*?)\];",normalized,re.S)
check(match is not None,'Configuracion no canonica')
pairs=re.findall(r"'([a-z_]+)'=>(false|null|\[\])",match.group(1))
check(len(pairs)==11 and dict(pairs)==expected and match.group(1)==','.join("'"+k+"'=>"+v for k,v in pairs),'Guardas de devoluciones no conformes')
print('V109G6D_PAQUETE_GUARDAS_OK')
