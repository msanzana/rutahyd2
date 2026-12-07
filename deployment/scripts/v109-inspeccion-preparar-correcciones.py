"""Prepare bounded inspection corrections from exact V109 artifact. No hosting writes."""
import pathlib,hashlib,zipfile,json,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parent
ZIP=ROOT/'v109-gh-47708315700-1-objetivos.zip'
OUT=ROOT/'v109-inspeccion-candidato-01'
def sha(b):return hashlib.sha256(b).hexdigest()
assert sha(ZIP.read_bytes())=='ca46d4364d1e0670021d23d5c0cde760e51399dbcefd434398bbe9a458486936'
z=zipfile.ZipFile(ZIP);base={};changes={}
def get(path):
    if path not in base:base[path]=z.read('candidato/'+path)
    return base[path].decode('utf-8')
def one(s,old,new):
    if s.count(old)!=1:raise RuntimeError('Expected exactly once: '+old[:120]+'; got '+str(s.count(old)))
    return s.replace(old,new,1)
def put(p,s):changes[p]=s.encode('utf-8')
inv='frontend/assets/js/inventario-v104.js'
s=get(inv)
s=one(s,"code.value='Automático';code.disabled=true;reason.append(opt('','Seleccione motivo'));just.rows=3;just.maxLength=4000;","""d.classList.add('hd-inspeccion-ajuste');content.classList.add('hd-ajuste-layout');
 code.value='Automático';code.disabled=true;reason.append(opt('','Seleccione motivo'));just.rows=4;just.maxLength=4000;
 origin.className='hd-ajuste-origen';origin.textContent='Seleccione un documento de referencia para continuar.';origin.setAttribute('aria-live','polite');
 find.className='hd-ajuste-buscador';target.className='hd-ajuste-target';preview.className='hd-ajuste-preview';""")
s=one(s,"content.append(field('Código',code),el('h3','Documento de referencia'),find,origin,field('Motivo',reason),target,preview,field('Justificación obligatoria',just),status);","""const topFields=el('div',null,'hd-ajuste-grid'),reference=el('section',null,'hd-ajuste-section'),details=el('section',null,'hd-ajuste-section');
 topFields.append(field('Código',code),field('Motivo del ajuste',reason));
 reference.append(el('h3','Documento de referencia'),el('p','Busque y seleccione la salida de inventario que desea corregir.','hd-ajuste-hint'),find,origin);
 details.append(el('h3','Detalle del ajuste'),topFields,target,preview,field('Justificación obligatoria',just));
 content.append(reference,details,status);""")
s=one(s,"origin.textContent=k.producto+' · '+k.bodega+' · '+num(k.cantidad)+' unidades · Kardex '+k.id+' · Folio '+(k.folio||'interno');","origin.textContent='Referencia seleccionada: '+k.producto+' · '+k.bodega+' · '+num(k.cantidad)+' unidades · Kardex '+k.id+' · Folio '+(k.folio||'interno');origin.classList.add('is-selected');")
# quick detail used an undefined ui variable. Do not remove other modules' review.
s=one(s,",...(ui.tax?[el('p','Evaluación de aviso SII: '+(o.evaluacion_aviso_sii||'Sin evaluar')),el('p','La confirmación de inventario no envía avisos al SII.')]:[]),status);",",el('p','La confirmación de inventario no modifica el DTE original.'),status);")
s=one(s,"function confirmAction(action,subject='ajuste'){","""function adjustmentPdfAction(d,foot,status,id,kind){
 const b=window.RutaHDListUI.action('Descargar comprobante PDF',async()=>{
   if(b.disabled)return;b.disabled=true;
   try{const blob=await api().adjustmentPdf(id,kind);if(!d.open)return;const url=URL.createObjectURL(blob),a=el('a');a.href=url;a.download='ajuste-'+kind+'-'+id+'.pdf';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);}
   catch(e){error(status,e);}finally{b.disabled=false;}
 },{kind:'pdf'});
 b.classList.add('hd-ajuste-pdf');foot.append(b);
}
function confirmAction(action,subject='ajuste'){""")
s=one(s,"const pending=o.estado_codigo==='INV_PEND_APROBACION',approved=o.estado_codigo==='INV_APROBADA';","adjustmentPdfAction(d,foot,status,id,'rapido');\n  const pending=o.estado_codigo==='INV_PEND_APROBACION',approved=o.estado_codigo==='INV_APROBADA';")
s=one(s,"if(ui.taxReview)void appendLossTax(d,content,foot,o,reload,ui);","if(ui===adjustmentUI)adjustmentPdfAction(d,foot,status,id,'general');\n if(ui.taxReview)void appendLossTax(d,content,foot,o,reload,ui);")
s=one(s,"grid.append(field('Código',code),field('Motivo',reason),field('Bodega',warehouse),field('Cantidad',qty));","d.classList.add('hd-inspeccion-ajuste');content.classList.add('hd-ajuste-layout','hd-ajuste-general');grid.classList.add('hd-ajuste-grid');\n grid.append(field('Código',code),field('Motivo',reason),field('Bodega',warehouse),field('Cantidad',qty));")
put(inv,s)
api='frontend/assets/js/catalogos-api.js'
s=get(api)
s=one(s,"inventoryUpdateReason: (rid,datos)=>send('/inventario/motivos/'+id(rid),'PUT',datos),","""inventoryUpdateReason: (rid,datos)=>send('/inventario/motivos/'+id(rid),'PUT',datos),
    adjustmentPdf: (rid,kind)=>{if(!['rapido','general'].includes(kind))throw Error('Tipo de ajuste inválido.');return pdfOrden(rid,kind==='rapido'?'inventario/ajustes-rapidos':'inventario/ajustes');},""")
put(api,s)
routes='backend/routes/api.php'
s=get(routes)
for path,cls in [('ajustes','AjustesGeneralesControlador'),('ajustes-rapidos','InventarioOperacionesControlador')]:
    line=next(l for l in s.splitlines() if "'/inventario/"+path+"/{id}'" in l and "'ver'" in l)
    pdf=line.replace("/{id}'","/{id}/pdf'").replace("'ver'","'pdf'").replace("->whereNumber('id');","->whereNumber('id')->middleware('throttle:30,1');")
    s=one(s,line,line+'\n'+pdf)
    path2='backend/app/Http/Controllers/'+cls+'.php'
    q=get(path2)
    method="""    public function pdf(Request $r,int $id){
        // Reuse exactly the same permission, branch scope and non-annulled check as detail.
        $data=$this->ver($r,$id)->getData(true);
        $bytes=(new \\App\\Services\\ComprobanteAjustePdf())->generar($data);
        return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="ajuste-'.$id.'.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
"""
    anchor="    public function ver(Request $r,int $id)"
    q=one(q,anchor,method+anchor);put(path2,q)
put(routes,s)
# Reuse exact PDF rendering implementation of the published internal transfer receipt.
p='backend/app/Services/ComprobanteTraspasoPdf.php'
s=get(p)
s=s.replace('ComprobanteTraspasoPdf','ComprobanteAjustePdf')
s=s.replace('Comprobante interno, no DTE. Datos exclusivamente de consulta autorizada.','Comprobante interno de ajuste, no DTE. Datos de consulta autorizada.')
i=s.index("        $h=$data['traspaso'];");j=s.index('        $pages=array_chunk',i)
s=s[:i]+"""        $h=$data['operacion'];$number=(string)$h['numero_interno'];
        $rows=[];
        $add=function(string $s)use(&$rows){foreach($this->wrap($s,78) as $line)$rows[]=$line;};
        $add('Estado: '.($h['estado_nombre']??'Sin estado').' | '.($h['clase']??'AJUSTE'));
        $add('Sucursal ID: '.($h['sucursal_id']??'No disponible'));
        $add('Fecha de creación: '.($h['creado_en']??'—'));
        $add('Motivo: '.($h['motivo_nombre_snapshot']??'—'));
        $add('Justificación: '.($h['justificacion']??'—'));
        if(!empty($h['referencia_kardex_id']))$add('Referencia Kardex: '.$h['referencia_kardex_id'].' | Folio: '.($h['referencia_folio']??'Interno'));
        $add('Revisión tributaria: '.($h['revision_tributaria']??'—'));
        if(!empty($h['aprobado_en']))$add('Aprobado: '.$h['aprobado_en']);
        if(!empty($h['confirmado_en']))$add('Confirmado: '.$h['confirmado_en']);
        $rows[]='';$rows[]='DETALLE DE PRODUCTOS';
        foreach($data['detalles'] as $l){
            $rows[]='';$add(($l['sku']??'').' | '.($l['producto']??''));
            $add('Bodega: '.($l['bodega']??'—').' | Cantidad: '.($l['cantidad']??'—'));
            $add('Variación disponible: '.($l['delta_disponible']??'—').' | Kardex: '.($l['kardex_id']??'Pendiente'));
            if(isset($l['costo_unitario_snapshot']))$add('Costo unitario registrado: '.$l['costo_unitario_snapshot']);
        }
        if(!empty($data['respaldos'])){$rows[]='';$rows[]='RESPALDOS REGISTRADOS';foreach($data['respaldos'] as $a)$add((string)$a['nombre']);}
        $rows[]='';$add('Comprobante de consulta; refleja el estado al momento de generarse. Si no está confirmado, no acredita movimientos aplicados.');
"""+s[j:]
s=s.replace('COMPROBANTE INTERNO DE TRASPASO','COMPROBANTE INTERNO DE AJUSTE').replace('SIN VALIDEZ TRIBUTARIA - NO ES GUIA DE DESPACHO','SIN VALIDEZ TRIBUTARIA - NO ES DTE')
put('backend/app/Services/ComprobanteAjustePdf.php',s)
# CSS scoped to modal/pager and not page-wide. No runtime DOM interception.
css="""/* Correcciones de inspección V109: controles accesibles, responsive y consistentes. */
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav) {scrollbar-width:thin;scrollbar-color:#a69ab9 #f4f1f8;}
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav) * {scrollbar-width:thin;scrollbar-color:#a69ab9 #f4f1f8;}
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav)::-webkit-scrollbar,
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav) *::-webkit-scrollbar {width:10px;height:10px;}
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav)::-webkit-scrollbar-thumb,
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav) *::-webkit-scrollbar-thumb {background:#a69ab9;border-radius:12px;border:2px solid #f4f1f8;}
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav)::-webkit-scrollbar-track,
:where(dialog,.hd-doc-modal,.hd-doc-modal-scroll,.hd-doc-table-scroll,.surface-panel,.product-detail-section,.product-editor,.product-subnav) *::-webkit-scrollbar-track {background:#f4f1f8;border-radius:12px;}
.hd-inspeccion-ajuste {width:min(1080px,calc(100vw - 32px));max-width:calc(100vw - 24px);}
.hd-inspeccion-ajuste .hd-doc-form {width:100%;min-width:0;}
.hd-inspeccion-ajuste .hd-doc-modal-head,.hd-inspeccion-ajuste .hd-doc-modal-footer {padding:14px 22px;gap:10px;}
.hd-inspeccion-ajuste .hd-ajuste-layout {padding:20px 24px;display:flex;flex-direction:column;gap:16px;min-width:0;}
.hd-inspeccion-ajuste .hd-ajuste-section {display:grid;gap:14px;padding:18px;border:1px solid #e1dce9;border-radius:16px;background:var(--surface,#fff);min-width:0;}
.hd-inspeccion-ajuste .hd-ajuste-section h3,.hd-inspeccion-ajuste .hd-ajuste-hint {margin:0;}
.hd-inspeccion-ajuste .hd-ajuste-hint {color:#70657f;font-size:.9rem;}
.hd-inspeccion-ajuste .hd-ajuste-grid {display:grid;grid-template-columns:minmax(140px,1fr) minmax(0,2fr);gap:14px;align-items:start;}
.hd-inspeccion-ajuste .hd-ajuste-general .hd-ajuste-grid {grid-template-columns:repeat(2,minmax(0,1fr));}
.hd-inspeccion-ajuste .hd-doc-field {display:grid;gap:6px;min-width:0;width:100%;max-width:none;}
.hd-inspeccion-ajuste .hd-doc-field :is(input:not([type=checkbox]),select,textarea) {width:100%;max-width:100%;box-sizing:border-box;min-height:42px;padding:9px 12px;}
.hd-inspeccion-ajuste .hd-doc-field textarea {min-height:108px;resize:vertical;}
.hd-inspeccion-ajuste .hd-ajuste-buscador {min-width:0;}
.hd-inspeccion-ajuste .hd-ajuste-buscador .surface-panel {padding:12px;border:0;box-shadow:none;min-width:0;}
.hd-inspeccion-ajuste .hd-ajuste-buscador .hd-search-toolbar {display:flex;align-items:end;gap:10px;flex-wrap:wrap;}
.hd-inspeccion-ajuste .hd-ajuste-buscador .hd-search-toolbar .hd-doc-field {flex:1 1 260px;width:auto;}
.hd-inspeccion-ajuste .hd-ajuste-origen {padding:12px 14px;border:1px dashed #c8bed8;border-radius:10px;background:#f7f4fb;color:#625474;overflow-wrap:anywhere;}
.hd-inspeccion-ajuste .hd-ajuste-origen.is-selected {border-style:solid;border-color:#8c6fc2;background:#f0e9fb;color:#3e2866;}
.hd-inspeccion-ajuste .hd-ajuste-target:empty,.hd-inspeccion-ajuste .hd-ajuste-preview:empty,.hd-inspeccion-ajuste .hd-doc-status:empty {display:none;}
.hd-inspeccion-ajuste .hd-ajuste-target,.hd-inspeccion-ajuste .hd-ajuste-preview {min-width:0;display:grid;gap:10px;}
.hd-inspeccion-ajuste .hd-ajuste-preview {padding:12px;background:#f7f4fb;border-radius:12px;}
@media(max-width:640px){.hd-inspeccion-ajuste .hd-ajuste-layout{padding:12px;gap:12px}.hd-inspeccion-ajuste .hd-ajuste-section{padding:12px}.hd-inspeccion-ajuste .hd-ajuste-grid,.hd-inspeccion-ajuste .hd-ajuste-general .hd-ajuste-grid{grid-template-columns:1fr}.hd-inspeccion-ajuste .hd-doc-modal-footer{flex-wrap:wrap}.hd-inspeccion-ajuste .hd-doc-modal-head,.hd-inspeccion-ajuste .hd-doc-modal-footer{padding:10px 12px}}
"""
put('frontend/assets/css/inspeccion-v109-01.css',css)
p='frontend/index.html';s=get(p)
s=one(s,'</head>','  <link rel="stylesheet" href="assets/css/inspeccion-v109-01.css?v=20261206-01">\n</head>')
for filename in ['catalogos-api.js','inventario-v104.js']:
    s,n=re.subn(r'('+re.escape(filename)+r'\?v=)[^"]+',r'\g<1>20261206-inspeccion01',s);assert n==1
put(p,s)
OUT.mkdir(exist_ok=True)
for p,b in changes.items():
    target=OUT/p;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(b)
    if p.endswith('.php'):subprocess.run(['php','-l',str(target)],check=True)
    elif p.endswith('.js'):subprocess.run(['node','--check',str(target)],check=True)
# PDF fixture validates output of real candidate method without DB or production.
service=OUT/'backend/app/Services/ComprobanteAjustePdf.php'
fixture=OUT/'test-pdf.php'
fixture.write_text("""<?php
require __DIR__.'/backend/app/Services/ComprobanteAjustePdf.php';
$data=['operacion'=>['numero_interno'=>'AJR-00000001','sucursal_id'=>1,'estado_nombre'=>'Pendiente','clase'=>'AJUSTE_RAPIDO','motivo_nombre_snapshot'=>'Cambio de producto','justificacion'=>str_repeat('Prueba interna ',300)],'detalles'=>[['sku'=>'A-001','producto'=>'Producto de prueba','bodega'=>'Bodega central','cantidad'=>'3','delta_disponible'=>'-3','kardex_id'=>null]]];
$pdf=(new \\App\\Services\\ComprobanteAjustePdf())->generar($data);
if(!str_starts_with($pdf,'%PDF-1.4')||!str_contains($pdf,'%%EOF')||!str_contains($pdf,'/Count 2')&&!preg_match('/\/Count [2-9]/',$pdf))exit(2);
file_put_contents(__DIR__.'/test-ajuste.pdf',$pdf);echo "PDF_FIXTURE_OK ".strlen($pdf)." bytes\\n";
""",encoding='utf-8')
subprocess.run(['php',str(fixture)],check=True)
manifest={'base_v109_sha256':sha(ZIP.read_bytes()),'production_writes':0,'changes':[{'path':p,'before_sha256':sha(base[p]) if p in base else None,'after_sha256':sha(b),'bytes':len(b)} for p,b in changes.items()]}
(OUT/'manifest.json').write_text(json.dumps(manifest,indent=2,ensure_ascii=False),encoding='utf-8')
print('V109_INSPECCION_CANDIDATO_01_OK',len(changes),'archivos; sin publicación',flush=True)
