"""Complete inspection candidate. No production writes or automatic tax activation."""
import pathlib,json,hashlib,zipfile,re,subprocess
R=pathlib.Path(__file__).resolve().parent;O=R/'v109-inspeccion-candidato-01';F=R/'v109-inspeccion-front-vigente';Z=R/'v109-gh-47708315700-1-objetivos.zip'
def sha(b):return hashlib.sha256(b).hexdigest()
assert sha(Z.read_bytes())=='ca46d4364d1e0670021d23d5c0cde760e51399dbcefd434398bbe9a458486936'
z=zipfile.ZipFile(Z);m=json.loads((O/'manifest.json').read_text(encoding='utf-8'));rows={r['path']:r for r in m['changes']}
def one(s,a,b):
    if s.count(a)!=1:raise RuntimeError('Anchor '+a[:100]+' count '+str(s.count(a)))
    return s.replace(a,b,1)
def read(p):
    if p in rows:
        b=(O/p).read_bytes();assert sha(b)==rows[p]['after_sha256'];return b.decode()
    return z.read('candidato/'+p).decode()
updates={}
def put(p,s,before=None):updates[p]=(s.encode(),rows[p]['before_sha256'] if p in rows else before)
p='frontend/assets/js/inventario-v104.js';s=read(p)
s=one(s,"d.classList.add('hd-inspeccion-ajuste');content.classList.add('hd-ajuste-layout');","d.classList.add('hd-inspeccion-ajuste','hd-ajuste-rapido');content.classList.add('hd-ajuste-layout');")
s=one(s,"let selected=null,product=null,creationToken=uuid(),creating=false;","let selected=null,product=null,creationToken=uuid(),creating=false,ready=false,selectSeq=0;")
s=one(s,"function redraw(){\n  target.replaceChildren();preview.replaceChildren();\n  if(!selected||!reason.value)return;","function syncSave(){const c=Number(reason.value);save.disabled=!ready||creating||!selected||!c||just.value.trim().length<10||(c===201&&!product)||(c===203&&!warehouse.value);}\n function redraw(){\n  target.replaceChildren();preview.replaceChildren();syncSave();\n  if(!selected||!reason.value)return;")
s=one(s,"}catch(e){error(status,e);}finally{creating=false;save.disabled=false;close.disabled=false;}","}catch(e){error(status,e);}finally{creating=false;close.disabled=false;syncSave();}")
s=one(s,"warehouse.onchange=redraw;reason.onchange=()=>{product=null;productName.textContent='Sin seleccionar';redraw();};","warehouse.onchange=redraw;just.addEventListener('input',syncSave);reason.onchange=()=>{product=null;productName.textContent='Sin seleccionar';redraw();};")
s=one(s,"const selectOrigin=async item=>{try{const k=await api().inventoryOrigin(item.id);if(!d.open)return;selected=k;","const selectOrigin=async item=>{const ticket=++selectSeq;try{const k=await api().inventoryOrigin(item.id);if(!d.open||ticket!==selectSeq||creating)return;selected=k;")
s=one(s,"reference.append(el('h3','Documento de referencia'),el('p','Busque y seleccione la salida de inventario que desea corregir.','hd-ajuste-hint'),find,origin);","""const intro=el('div',null,'hd-ajuste-intro');intro.append(el('p','REGULARIZACIÓN DE INVENTARIO','hd-ajuste-kicker'),el('h3','Corrige una salida registrada'),el('p','Selecciona el movimiento de origen, indica el motivo y revisa la propuesta antes de guardar.','hd-ajuste-hint'));
 const heading=(n,t)=>{const h=el('div',null,'hd-ajuste-step');h.append(el('span',n,'hd-ajuste-step-num'),el('h3',t));return h;};
 reference.append(heading('1','Documento de referencia'),el('p','Busca por producto, folio o movimiento.','hd-ajuste-hint'),find,origin);""")
s=one(s,"details.append(el('h3','Detalle del ajuste'),topFields,target,preview,field('Justificación obligatoria',just));\n content.append(reference,details,status);","details.append(heading('2','Motivo y justificación'),topFields,target,preview,field('Justificación obligatoria',just));\n content.append(intro,reference,details,el('p','Guardar crea una solicitud. La aprobación y confirmación posteriores son obligatorias.','hd-ajuste-notice'),status);")
s=one(s,"for(const m of c.data||[])reason.append(opt(m.codigo,m.nombre));save.disabled=false;","for(const m of c.data||[])reason.append(opt(m.codigo,m.nombre));ready=true;syncSave();")
put(p,s)
p='frontend/assets/css/inspeccion-v109-01.css';s=read(p)+"""
dialog.hd-ajuste-rapido[open]{width:min(980px,calc(100vw - 24px));max-height:calc(100dvh - 32px);}
.hd-ajuste-rapido .hd-ajuste-layout{background:#f7f5fa;gap:14px;}
.hd-ajuste-rapido .hd-ajuste-intro{padding:18px 20px;border-radius:14px;background:linear-gradient(120deg,#f0e9fa,#faf8fd);border:1px solid #dfd3f0;}
.hd-ajuste-rapido .hd-ajuste-intro h3{margin:5px 0 8px;font-size:1.25rem;color:#3f285c;}
.hd-ajuste-rapido .hd-ajuste-kicker{margin:0;color:#7752a5;font-size:.72rem;font-weight:700;letter-spacing:.09em;}
.hd-ajuste-rapido .hd-ajuste-step{display:flex;align-items:center;gap:10px;}
.hd-ajuste-step-num{display:grid;place-items:center;width:28px;height:28px;border-radius:9px;background:#eee5fa;color:#613b9c;font-weight:700;flex:none;}
.hd-ajuste-rapido .hd-ajuste-buscador .surface-panel{padding:0;background:transparent;}
.hd-ajuste-rapido .hd-ajuste-buscador .hd-doc-filter{margin:0;padding:0;}
.hd-ajuste-rapido .hd-ajuste-buscador .hd-doc-table-scroll{max-height:248px;border-radius:10px;}
.hd-ajuste-rapido .hd-ajuste-buscador .list-pagination{padding:6px 0;margin:0;}
.hd-ajuste-rapido .hd-ajuste-notice{margin:0;padding:11px 14px;border-left:3px solid #8c6fc2;color:#655477;background:#f1ecf8;border-radius:6px;font-size:.86rem;}
.hd-tax-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;padding:5px;max-height:280px;overflow:auto;}
.hd-tax-option{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid #e0d9eb;border-radius:11px;background:#fff;cursor:pointer;min-width:0;}
.hd-tax-option:has(input:checked){border-color:#9266d2;background:#f4edfc;}
.hd-tax-option input[type=checkbox]{width:18px;height:18px;flex:0 0 18px;accent-color:#7135bd;}
.hd-tax-option span{overflow-wrap:anywhere;line-height:1.4;}
.hd-tax-admin{display:grid;gap:14px;min-width:0;}
.hd-tax-admin .hd-doc-filter{display:flex;align-items:end;flex-wrap:wrap;gap:10px;}
.hd-tax-admin .hd-doc-filter input{flex:1 1 220px;min-width:0;}
.hd-tax-admin .hd-doc-table-scroll{overflow:auto;}
.hd-tax-admin .hd-doc-table{min-width:820px;}
.hd-tax-note{font-size:.88rem;color:#70657f;}
@media(max-width:640px){.hd-tax-list{grid-template-columns:1fr}.hd-ajuste-rapido .hd-ajuste-intro{padding:14px}}
"""
put(p,s)
p='frontend/assets/js/productos-remotos.js';s=read(p);b=z.read('candidato/'+p)
s=one(s,"const taxList=el('div','product-cost-fields');taxList.style.maxHeight='240px';taxList.style.overflowY='auto';","const taxList=el('div','hd-tax-list');")
s=one(s,"const label=el('label','field');const check=el('input');check.type='checkbox';check.checked=taxesSelected.has(String(tax.id));","const label=el('label','hd-tax-option');const check=el('input');check.type='checkbox';check.checked=taxesSelected.has(String(tax.id));check.disabled=Number(tax.activo)===0&&!check.checked;")
s=one(s,"label.title=tax.observacion||'';label.append(check,text);taxList.append(label);","label.title=tax.observacion||'';label.append(check,text);taxList.append(label);")
put(p,s,sha(b))
# Admin-only maintainer: official tax definitions protected, annotations editable and audited.
p='backend/app/Http/Controllers/ImpuestosControlador.php'
s="""<?php
declare(strict_types=1);
namespace App\\Http\\Controllers;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use App\\Services\\ImpuestosProducto;
final class ImpuestosControlador extends Controller
{
    private function autorizar(Request $r): int {
        $u=$r->user();
        abort_unless($u && $u->activo,401);
        abort_unless($u->rol?->codigo==='administrador',403);
        abort_unless(ImpuestosProducto::habilitado(),409,'Catálogo tributario pendiente de habilitación.');
        return (int)$u->id;
    }
    public function listar(Request $r){
        $this->autorizar($r);
        $v=$r->validate(['buscar'=>'nullable|string|max:120','page'=>'nullable|integer|min:1']);
        $q=DB::table('impuestos')->select('id','codigo_sii','codigo_sii_retencion_total','nombre','familia','calculo','valor_referencia','unidad_referencia','asignable_producto','grupo_excluyente','observacion','fuente_version','activo','actualizado_en');
        $term=trim($v['buscar']??'');
        if($term!=='')$q->where(function($w)use($term){$w->where('nombre','like','%'.$term.'%')->orWhere('familia','like','%'.$term.'%');if(ctype_digit($term))$w->orWhere('codigo_sii',(int)$term)->orWhere('codigo_sii_retencion_total',(int)$term);});
        return response()->json($q->orderBy('familia')->orderBy('codigo_sii')->paginate(25))->header('Cache-Control','private, no-store');
    }
    public function actualizar(Request $r,int $id){
        $uid=$this->autorizar($r);
        $v=$r->validate(['observacion'=>'required|string|min:3|max:400','observacion_anterior'=>'present|string|max:400']);
        abort_unless(count(array_diff(array_keys($r->all()),['observacion','observacion_anterior']))===0,422,'Los datos oficiales están protegidos.');
        return DB::transaction(function()use($id,$uid,$v){
            $x=DB::table('impuestos')->where('id',$id)->lockForUpdate()->first();abort_unless($x,404);
            abort_unless($x->observacion===$v['observacion_anterior'],409,'El registro cambió. Actualice el listado.');
            $n=trim($v['observacion']);abort_if(mb_strlen($n)<3,422,'Observación insuficiente.');
            if($n!==$x->observacion){
                DB::table('impuestos')->where('id',$id)->update(['observacion'=>$n,'actualizado_en'=>now()]);
                DB::table('registros_auditoria')->insert(['usuario_id'=>$uid,'accion'=>'IMPUESTO_OBSERVACION','tipo_entidad'=>'impuestos','entidad_id'=>$id,'valores_anteriores'=>json_encode(['observacion'=>$x->observacion],JSON_THROW_ON_ERROR),'valores_nuevos'=>json_encode(['observacion'=>$n],JSON_THROW_ON_ERROR)]);
            }
            return response()->json(['id'=>$id,'observacion'=>$n])->header('Cache-Control','private, no-store');
        },3);
    }
}
"""
put(p,s)
p='backend/routes/api.php';s=read(p)
anchor="    // V63: Administración / Documentos (DDL previamente ejecutado por titular)."
s=one(s,anchor,"    Route::get('/impuestos',[\\App\\Http\\Controllers\\ImpuestosControlador::class,'listar'])->middleware('throttle:60,1');\n    Route::put('/impuestos/{id}',[\\App\\Http\\Controllers\\ImpuestosControlador::class,'actualizar'])->whereNumber('id')->middleware('throttle:20,1');\n"+anchor)
put(p,s)
p='frontend/assets/js/catalogos-api.js';s=read(p);anchor="    inventoryUpdateReason: (rid,datos)=>send('/inventario/motivos/'+id(rid),'PUT',datos),"
s=one(s,anchor,anchor+"\n    taxCatalog: (page=1,buscar='')=>send('/impuestos?'+new URLSearchParams({page:String(page),buscar})),\n    taxUpdate: (tid,data)=>send('/impuestos/'+id(tid),'PUT',data),")
put(p,s)
p='frontend/assets/js/impuestos-v109-inspeccion.js'
s="""(()=>{'use strict';
const el=(t,txt,c)=>{const n=document.createElement(t);if(txt!==undefined)n.textContent=txt;if(c)n.className=c;return n;};
const api=()=>window.RutaHDApiCatalogos,ui=()=>window.RutaHDListUI;
const button=(t,fn,c='button ghost')=>{const b=el('button',t,c);b.type='button';b.onclick=fn;return b;};
const value=x=>x==null?'—':String(x);
function edit(x,reload){
 const d=el('dialog',undefined,'hd-doc-modal hd-v67 hd-v70-dialog'),f=el('div',undefined,'hd-doc-form'),h=el('div',undefined,'hd-doc-modal-head'),body=el('div',undefined,'hd-doc-modal-scroll hd-ajuste-layout'),foot=el('div',undefined,'hd-doc-modal-footer'),msg=el('p',undefined,'hd-doc-status'),note=el('textarea');
 const close=button('×',()=>d.close(),'hd-doc-close');close.setAttribute('aria-label','Cerrar');h.append(el('h2','Impuesto · SII '+x.codigo_sii),close);
 const fields=el('section',undefined,'hd-ajuste-section');
 for(const [label,v] of [['Código interno',x.id],['Nombre oficial',x.nombre],['Código SII',x.codigo_sii],['Código retención total',x.codigo_sii_retencion_total],['Familia',x.familia],['Cálculo',x.calculo],['Valor de referencia',x.valor_referencia],['Unidad',x.unidad_referencia],['Fuente',x.fuente_version]]){const l=el('label',label,'hd-doc-field'),i=el('input');i.value=value(v);i.readOnly=true;l.append(i);fields.append(l);}
 const l=el('label','Observación','hd-doc-field');note.value=x.observacion||'';note.rows=4;note.maxLength=400;l.append(note);body.append(fields,l,el('p','Los códigos, tasas y reglas oficiales están protegidos.','hd-tax-note'),msg);
 let busy=false;const back=button('Cerrar',()=>d.close()),save=button('Guardar',async()=>{if(busy)return;busy=true;save.disabled=back.disabled=close.disabled=true;try{await api().taxUpdate(x.id,{observacion:note.value.trim(),observacion_anterior:x.observacion||''});d.close();void reload();}catch(e){msg.textContent=e.userMessage||e.message;}finally{busy=false;save.disabled=back.disabled=close.disabled=false;}},'button primary');
 foot.append(back,save);f.append(h,body,foot);d.append(f);d.classList.add('hd-inspeccion-ajuste');document.body.append(d);d.addEventListener('cancel',e=>{if(busy)e.preventDefault();});d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();
}
function mount(root){
 if(!window.RutaHDAccesos?.isAdmin()){root.replaceChildren(el('p','Acceso no autorizado.'));return;}
 const panel=el('section',undefined,'surface-panel hd-documents hd-tax-admin'),form=el('form',undefined,'hd-doc-filter'),q=el('input'),search=el('button','Buscar','button primary'),status=el('p',undefined,'hd-doc-status'),top=el('nav'),bottom=el('nav'),wrap=el('div',undefined,'hd-doc-table-scroll'),t=el('table',undefined,'hd-doc-table'),head=el('thead'),tr=el('tr'),body=el('tbody');
 q.type='search';q.placeholder='Buscar impuesto, familia o código SII';q.setAttribute('aria-label','Buscar impuesto');q.maxLength=120;search.type='submit';form.append(q,search);for(const h of ['Código','SII','Nombre','Familia','Valor de referencia','Asignable','Estado','Acciones'])tr.append(el('th',h));head.append(tr);t.append(head,body);wrap.append(t);
 panel.append(el('h2','Impuestos'),el('p','Catálogo oficial: consulta y mantenimiento de observaciones. No liquida impuestos ni modifica precios.','hd-tax-note'),form,status,top,wrap,bottom);root.replaceChildren(panel);
 let page=1,term='',seq=0;
 async function load(n=page){const ticket=++seq;page=n;status.textContent='Cargando…';try{const x=await api().taxCatalog(page,term);if(ticket!==seq||!panel.isConnected)return;body.replaceChildren();for(const r of x.data||[]){const row=el('tr');for(const v of [r.id,r.codigo_sii,r.nombre,r.familia,r.valor_referencia==null?r.calculo:value(r.valor_referencia)+' '+value(r.unidad_referencia),Number(r.asignable_producto)?'Sí':'No',Number(r.activo)?'Activo':'Inactivo'])row.append(el('td',value(v)));const action=el('td',undefined,'list-action-cell');action.append(ui().action('Ver y editar observación de '+r.nombre,()=>edit(r,load),{kind:'editar'}));row.append(action);body.append(row);}if(!body.children.length){const r=el('tr'),c=el('td','Sin registros.');c.colSpan=8;r.append(c);body.append(r);}for(const nav of [top,bottom])ui().renderPager(nav,{page:x.current_page||page,pages:x.last_page||1,total:x.total||0,autoTop:false,onPage:p=>{void load(p);panel.scrollIntoView({block:'start'});}});status.textContent='';}catch(e){if(ticket===seq)status.textContent=e.userMessage||e.message;}}
 form.onsubmit=e=>{e.preventDefault();term=q.value.trim();void load(1);};void load();
}
window.RutaHDImpuestos=Object.freeze({mount});
})();
"""
put(p,s)
p='frontend/assets/js/app-produccion.js';b=(F/'assets/js/app-produccion.js').read_bytes();assert sha(b)=='6ee0e4f264a53410360f64123e453544ba054af7d9b4f21432ea28860c986b6f';s=b.decode()
s=one(s,"administracion:'Administración',administracion_documentos:'Documentos',","administracion:'Administración',administracion_impuestos:'Impuestos',administracion_documentos:'Documentos',")
s=one(s,"'administracion_inventario','administracion_sucursales']){const b=","'administracion_inventario','administracion_sucursales','administracion_impuestos']){const b=")
s=one(s,"if(section==='administracion_sucursales')return acl().isAdmin();","if(section==='administracion_sucursales'||section==='administracion_impuestos')return acl().isAdmin();")
s=one(s,"section==='administracion_sucursales')&&button.dataset.nav==='administracion'","section==='administracion_sucursales'||section==='administracion_impuestos')&&button.dataset.nav==='administracion'")
s=one(s,"'administracion_sucursales','usuarios','perfiles'].includes(section)","'administracion_sucursales','administracion_impuestos','usuarios','perfiles'].includes(section)")
s=one(s,"}else if(section==='administracion_sucursales'){","}else if(section==='administracion_impuestos'){\n      window.RutaHDImpuestos.mount(content);\n    }else if(section==='administracion_sucursales'){")
put(p,s,sha(b))
p='frontend/index.html';s=read(p)
anchor='            <button type="button" data-nav="administracion_documentos"'
s=one(s,anchor,'            <button type="button" data-nav="administracion_impuestos" class="nav-sublink" role="menuitem" hidden><span>Impuestos</span></button>\n'+anchor)
anchor='  <script src="assets/js/app-produccion.js?'
s=one(s,anchor,'  <script src="assets/js/impuestos-v109-inspeccion.js?v=20261207-02" defer></script>\n'+anchor)
for filename in ['catalogos-api.js','inventario-v104.js','productos-remotos.js','app-produccion.js','inspeccion-v109-01.css']:
    s,n=re.subn(r'('+re.escape(filename)+r'\?v=)[^"]+',r'\g<1>20261207-inspeccion02',s);assert n==1
put(p,s)
# Tax activation is deliberately separate, not included in the publishable candidate.
c=z.read('candidato/backend/config/productos_impuestos.php')
assert b"'habilitado'=>false" in c
activation=R/'v109-inspeccion-activacion-impuestos-pendiente.json'
activation.write_text(json.dumps({'path':'backend/config/productos_impuestos.php','before_sha256':sha(c),'after_sha256':sha(c.replace(b"'habilitado'=>false",b"'habilitado'=>true")),'blocked':True,'requirements':['estructura completa DDL51','catalogo 33/7 cotejado','prueba CRUD DOM/API','respaldo fresco y autorizacion']},indent=2),encoding='utf-8')
for p,(b,old) in updates.items():
    f=O/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(b)
    if p.endswith('.js'):subprocess.run(['node','--check',str(f)],check=True)
    if p.endswith('.php'):subprocess.run(['php','-l',str(f)],check=True)
    rows[p]=dict(path=p,before_sha256=old,after_sha256=sha(b),bytes=len(b))
m['changes']=list(rows.values());m['tax_activation']='blocked_pending_schema_and_integration';(O/'manifest.json').write_text(json.dumps(m,indent=2,ensure_ascii=False),encoding='utf-8')
print('V109_INSPECCION_CANDIDATO_COMPLETADO',len(rows),'archivos; impuestos sin activar; sin publicación')
