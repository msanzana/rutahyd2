"""Add document pagination and authorized branch metadata to the V109 inspection candidate."""
import pathlib,hashlib,json,re,subprocess,zipfile
R=pathlib.Path(__file__).resolve().parent;OUT=R/'v109-inspeccion-candidato-01';FRONT=R/'v109-inspeccion-front-vigente';Z=R/'v109-gh-47708315700-1-objetivos.zip'
def sha(b):return hashlib.sha256(b).hexdigest()
def one(s,a,b):
    if s.count(a)!=1:raise RuntimeError('Anchor '+a[:100]+' count '+str(s.count(a)))
    return s.replace(a,b,1)
assert sha(Z.read_bytes())=='ca46d4364d1e0670021d23d5c0cde760e51399dbcefd434398bbe9a458486936'
z=zipfile.ZipFile(Z);m=json.loads((OUT/'manifest.json').read_text(encoding='utf-8'));updates={}
def put(p,original,s):
    b=s.encode('utf-8');updates[p]=(original,b)
p='assets/js/tipos-documentos-v63.js';b=(FRONT/p).read_bytes();assert sha(b)=='ffbaa76450c819a3a4811eed198fdf6aa8ee5c3330b2f77f8645e2658c7c5e74';s=b.decode()
s=one(s,"const pagerTop=elem('div',undefined,'hd-doc-pager');","const pagerTop=elem('nav',undefined,'list-pagination hd-documentos-paginador');pagerTop.setAttribute('aria-label','Paginación superior de documentos');")
s=one(s,"const pagerBottom=elem('div',undefined,'hd-doc-pager');","const pagerBottom=elem('nav',undefined,'list-pagination hd-documentos-paginador');pagerBottom.setAttribute('aria-label','Paginación inferior de documentos');")
i=s.index('  function pager(container,total,last){');j=s.index('  const yes=flag',i)
s=s[:i]+"""  function pager(container,total,last){
   window.RutaHDListUI.renderPager(container,{page,pages:last,total,autoTop:false,onPage:n=>{page=n;void load(true);}});
  }
"""+s[j:]
s=one(s,"const last=Math.max(1,Number(data.last_page||1));","const last=Math.max(1,Number(data.last_page||1));\n    if(page>last){page=last;void load(goTop);return;}\n    page=Math.max(1,Number(data.current_page||page));")
put('frontend/'+p,b,s)
p='backend/app/Http/Controllers/ComprasConsultasControlador.php';b=z.read('candidato/'+p);s=b.decode()
s=one(s,"if(in_array($modulo,['recepciones','consolidaciones','stock'],true))$data['bodegas']=$this->bodegas($sid);","""if(in_array($modulo,['recepciones','consolidaciones','stock'],true))$data['bodegas']=$this->bodegas($sid);
        if($modulo==='kardex'){
            // The id comes from the server-validated session and existing branch/warehouse scope.
            $nombre=DB::table('sucursales')->where('id',$sid)->value('nombre');
            abort_unless(is_string($nombre)&&trim($nombre)!=='',409,'Sucursal no disponible.');
            $data['sucursal']=['id'=>$sid,'nombre'=>$nombre];
        }""")
put(p,b,s)
p='frontend/assets/js/compras-consultas-v66.js';b=z.read('candidato/'+p);s=b.decode()
s=one(s,"identity.append(identityText,visualMetric('Bodega',warehouse.selectedOptions[0].textContent),visualMetric('Movimientos','—'));const counter=identity.lastElementChild.querySelector('strong');","const branchMetric=visualMetric('Sucursal','Consultando…');identity.classList.add('hd-inspeccion-kardex-identity');identity.append(identityText,branchMetric,visualMetric('Bodega',warehouse.selectedOptions[0].textContent),visualMetric('Movimientos','—'));const counter=identity.lastElementChild.querySelector('strong'),branchName=branchMetric.querySelector('strong');")
s=one(s,"if(token!==req||!dialog.open)return;for(const row of d.data||[])","if(token!==req||!dialog.open)return;branchName.textContent=d.sucursal?.nombre||'No acreditada';for(const row of d.data||[])")
s=one(s,"if(token===req&&dialog.open)hd93Alert(msg,hd93Error(e,'No fue posible consultar el Kardex.'));","if(token===req&&dialog.open){branchName.textContent='No disponible';hd93Alert(msg,hd93Error(e,'No fue posible consultar el Kardex.'));}")
put(p,b,s)
p='frontend/index.html';b=z.read('candidato/'+p);s=(OUT/p).read_text(encoding='utf-8')
for f in ['compras-consultas-v66.js','tipos-documentos-v63.js']:
    s,n=re.subn(r'('+re.escape(f)+r'\?v=)[^"]+',r'\g<1>20261206-inspeccion01',s);assert n==1
put(p,b,s)
p='frontend/assets/css/inspeccion-v109-01.css';s=(OUT/p).read_text(encoding='utf-8')+"""
.hd-documentos-paginador {display:flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:flex-start;padding:8px 0;min-width:0;}
.hd-documentos-paginador .list-pagination-info {margin-inline-start:auto;white-space:normal;}
.hd-inspeccion-kardex-identity {display:grid!important;grid-template-columns:minmax(200px,2fr) repeat(3,minmax(110px,1fr));gap:12px;align-items:stretch;}
.hd-inspeccion-kardex-identity > * {min-width:0;overflow-wrap:anywhere;}
@media(max-width:780px){.hd-inspeccion-kardex-identity{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:480px){.hd-inspeccion-kardex-identity{grid-template-columns:1fr}.hd-documentos-paginador .list-pagination-info{margin-inline-start:0;flex-basis:100%;}}
"""
put(p,None,s)
for p,(b,a) in updates.items():
    f=OUT/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(a)
    if p.endswith('.js'):subprocess.run(['node','--check',str(f)],check=True)
    if p.endswith('.php'):subprocess.run(['php','-l',str(f)],check=True)
    m['changes']=[r for r in m['changes'] if r['path']!=p]+[dict(path=p,before_sha256=sha(b) if b is not None else None,after_sha256=sha(a),bytes=len(a))]
(OUT/'manifest.json').write_text(json.dumps(m,indent=2,ensure_ascii=False),encoding='utf-8')
print('V109_PAGINADOR_KARDEX_CANDIDATO_OK',len(m['changes']),'archivos totales; sin publicación')
