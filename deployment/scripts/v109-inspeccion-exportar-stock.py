"""Prepare inventory export delta from verified inspection candidate. No hosting writes."""
import pathlib,hashlib,json,subprocess,re
R=pathlib.Path(__file__).resolve().parent;O=R/'v109-inspeccion-candidato-01';N=R/'v109-inspeccion-candidato-03'
def sha(b):return hashlib.sha256(b).hexdigest()
def need(v,m):
    if not v:raise RuntimeError(m)
def one(s,a,b):
    need(s.count(a)==1,'Ancla '+a[:90]+' '+str(s.count(a)));return s.replace(a,b,1)
m=json.loads((O/'manifest.json').read_bytes());need(sha((O/'manifest.json').read_bytes())=='951ea3fd1250a227f1f73597a53db947b31b4dc1c6979f3dea6209aa0f47205e','Base')
rows={x['path']:x for x in m['changes']};files={}
for p,r in rows.items():
    b=(O/p).read_bytes();need(sha(b)==r['after_sha256'],'Base '+p);files[p]=b
p='backend/app/Http/Controllers/ComprasConsultasControlador.php';s=files[p].decode()
s=one(s,"abort_unless($modulo==='libro',422,'La exportación solo corresponde al Libro de compras.');","abort_unless(in_array($modulo,['libro','stock'],true),422,'Exportación no disponible.');")
s=one(s,"abort_if($rows->count()>5000,422,'La exportación supera 5.000 registros. Acote las fechas o el proveedor.');\n            return response()->json(['data'=>$rows,'total'=>$rows->count()])->header('Cache-Control','private, no-store');","""abort_if($rows->count()>5000,422,$modulo==='stock'?'La exportación supera 5.000 registros. Acote la búsqueda o seleccione una bodega.':'La exportación supera 5.000 registros. Acote las fechas o el proveedor.');
            $result=['data'=>$rows,'total'=>$rows->count()];
            if($modulo==='stock'){
                $nombre=DB::table('sucursales')->where('id',$sid)->value('nombre');
                abort_unless(is_string($nombre)&&trim($nombre)!=='',409,'Sucursal no disponible.');
                $bodega=empty($v['bodega_id'])?'Todas las bodegas':DB::table('bodegas')->where('id',$v['bodega_id'])->value('nombre');
                abort_unless(is_string($bodega)&&trim($bodega)!=='',409,'Bodega no disponible.');
                $result['sucursal']=['id'=>$sid,'nombre'=>$nombre];
                $result['filtros']=['buscar'=>$buscar,'bodega'=>$bodega];
                $result['generado_en']=now()->toIso8601String();
            }
            return response()->json($result)->header('Cache-Control','private, no-store');""")
files[p]=s.encode()
p='frontend/assets/js/compras-consultas-v66.js';s=files[p].decode()
# New stock-specific OOXML and PDF functions share only existing ZIP and PDF escaping helpers.
stock=r"""
/* V109 inspection: exports of the complete authorized stock filter, without mutations. */
const stockCols=[['id','Código',44,14],['sku','SKU',90,22],['producto','Producto',194,46],['bodega','Bodega',110,28],['disponible','Disponible',87,22],['transito','Tránsito',87,22],['comprometido','Comprometido',93,22],['cantidad_fisica','Físico',87,22]];
function stockExportData(d){
 if(!Array.isArray(d.data)||d.data.length!==Number(d.total)||d.data.length>5000||!d.sucursal?.nombre||!d.filtros?.bodega||typeof d.generado_en!=='string')throw Error('La consulta no devolvió el inventario completo y su contexto.');
 const ids=new Set(),rows=d.data.map(r=>stockCols.map(([k],i)=>{
  const v=r[k];if(v===null||v===undefined)throw Error('Inventario contiene un valor no acreditado.');
  const x=String(v);if(i===0){if(!/^\d+$/.test(x)||ids.has(x))throw Error('Código de stock inválido o duplicado.');ids.add(x);}
  if(i>=4&&!/^-?\d+(?:\.\d{1,8})?$/.test(x))throw Error('Cantidad de inventario inválida.');
  return x;
 }));
 return {rows,sucursal:String(d.sucursal.nombre),bodega:String(d.filtros.bodega),buscar:String(d.filtros.buscar||''),fecha:d.generado_en};
}
function stockXlsx(d){
 const pre='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main',rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships',pkg='http://schemas.openxmlformats.org/package/2006/relationships';
 const str=(ref,v,style=0)=>'<c r="'+ref+'" s="'+style+'" t="inlineStr"><is><t xml:space="preserve">'+xml(v)+'</t></is></c>';
 const numeric=(ref,v)=>{const precision=v.replace(/^-|\./g,'').replace(/^0+/,'').replace(/0+$/,'').length;return precision<=15?'<c r="'+ref+'" s="2" t="n"><v>'+xml(v)+'</v></c>':str(ref,v,3);};
 const metadata=['RUTA H&D | INVENTARIO','Sucursal: '+d.sucursal+' | Bodega: '+d.bodega,'Búsqueda: '+(d.buscar||'Sin filtro')+' | Generado: '+d.fecha,'Registros: '+d.rows.length+' | Cantidades de más de 15 cifras significativas se conservan como texto.'];
 const sheet=metadata.map((v,i)=>'<row r="'+(i+1)+'" ht="'+(i===0?26:20)+'" customHeight="1">'+str('A'+(i+1),v,i===0?1:0)+'</row>').join('')+'<row r="5" ht="24" customHeight="1">'+stockCols.map((c,j)=>str(String.fromCharCode(65+j)+'5',c[1],1)).join('')+'</row>'+d.rows.map((r,i)=>'<row r="'+(i+6)+'">'+r.map((v,j)=>{const ref=String.fromCharCode(65+j)+(i+6);return j>=4?numeric(ref,v):str(ref,v);}).join('')+'</row>').join('');
 const last=Math.max(5,d.rows.length+5);
 return zipStored({
 '[Content_Types].xml':pre+'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
 '_rels/.rels':pre+'<Relationships xmlns="'+pkg+'"><Relationship Id="rId1" Type="'+rel+'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
 'xl/workbook.xml':pre+'<workbook xmlns="'+ns+'" xmlns:r="'+rel+'"><sheets><sheet name="Inventario" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">Inventario!$1:$5</definedName></definedNames></workbook>',
 'xl/_rels/workbook.xml.rels':pre+'<Relationships xmlns="'+pkg+'"><Relationship Id="rId1" Type="'+rel+'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'+rel+'/styles" Target="styles.xml"/></Relationships>',
 'xl/styles.xml':pre+'<styleSheet xmlns="'+ns+'"><numFmts count="1"><numFmt numFmtId="164" formatCode="0.########"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF55318C"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
 'xl/worksheets/sheet1.xml':pre+'<worksheet xmlns="'+ns+'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0"><pane ySplit="5" topLeftCell="A6" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'+stockCols.map((c,i)=>'<col min="'+(i+1)+'" max="'+(i+1)+'" width="'+c[3]+'" customWidth="1"/>').join('')+'</cols><sheetData>'+sheet+'</sheetData><autoFilter ref="A5:H'+last+'"/><mergeCells count="4">'+metadata.map((_,i)=>'<mergeCell ref="A'+(i+1)+':H'+(i+1)+'"/>').join('')+'</mergeCells><pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>'
 });
}
function stockPdf(d){
 const W=842,H=595,L=25,R=25,top=432,bottom=42,font=7.5,leading=10;
 const text=(x,y,v,size=font,color='0.17 0.13 0.23',bold=false)=>color+' rg BT /'+(bold?'F2':'F1')+' '+size+' Tf '+x+' '+y+' Td ('+pdfEsc(v)+') Tj ET\n';
 const wrap=(v,w,size=font)=>{const max=Math.max(1,Math.floor((w-8)/(size*.9))),a=[];for(const paragraph of String(v).split(/\r?\n/)){let chars=[...paragraph];if(!chars.length)a.push('');while(chars.length){let n=Math.min(max,chars.length);if(n<chars.length){const k=chars.slice(0,n+1).lastIndexOf(' ');if(k>max/2)n=k;}a.push(chars.splice(0,n).join(''));if(chars[0]===' ')chars.shift();}}return a.length?a:[''];};
 const headerLines=wrap('Sucursal: '+d.sucursal+' | Bodega: '+d.bodega,W-L-R,9).concat(wrap('Búsqueda: '+(d.buscar||'Sin filtro')+' | Generado: '+d.fecha,W-L-R,9));
 if(headerLines.length>9)throw Error('Contexto de exportación demasiado extenso.');
 const pages=[[]];let y=top;
 for(const r of d.rows){const cells=r.map((v,j)=>wrap(j>=4?visualNumber(v):v,stockCols[j][2]));let at=0;const max=Math.max(...cells.map(c=>c.length));while(at<max){let available=Math.floor((y-bottom-8)/leading);if(available<1){pages.push([]);y=top;continue;}const n=Math.min(max-at,available),h=n*leading+8;pages.at(-1).push({cells:cells.map(c=>c.slice(at,at+n)),y,h,cont:at>0});y-=h;at+=n;if(at<max){pages.push([]);y=top;}}}
 const streams=pages.map((rows,i)=>{let s='0.24 0.12 0.43 rg 0 540 842 55 re f\n'+text(L,563,'H&D | INVENTARIO',18,'1 1 1',true)+text(700,562,'Página '+(i+1)+' / '+pages.length,9,'1 1 1');headerLines.forEach((v,j)=>s+=text(L,525-j*10,v,9));s+=text(L,444,'Registros: '+d.rows.length+' | Existencias según filtros aplicados',8);
 s+='0.94 0.91 0.98 rg '+L+' 432 792 9 re f\n';let x=L;for(const c of stockCols){s+=text(x+3,435,c[1],7,'0.24 0.12 0.43',true);x+=c[2];}
 if(!rows.length)s+=text(L,410,'Sin registros para esta búsqueda.',10);
 for(const [ri,r] of rows.entries()){if(ri%2===0)s+='0.975 0.965 0.985 rg '+L+' '+(r.y-r.h)+' 792 '+r.h+' re f\n';let x=L;r.cells.forEach((c,j)=>{c.forEach((v,k)=>{s+=text(x+3,r.y-11-k*leading,v,font);});x+=stockCols[j][2];});s+='0.88 0.86 0.91 RG 0.4 w '+L+' '+(r.y-r.h)+' m '+(W-R)+' '+(r.y-r.h)+' l S\n';}
 return s+text(L,24,'Consulta de existencias | Documento interno, no DTE.',8);});
 const obj={1:'<< /Type /Catalog /Pages 2 0 R >>'},kids=[],n=streams.length,reg=3+2*n,bold=reg+1;
 streams.forEach((s,i)=>{const id=3+2*i;kids.push(id+' 0 R');obj[id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 '+reg+' 0 R /F2 '+bold+' 0 R >> >> /Contents '+(id+1)+' 0 R >>';obj[id+1]='<< /Length '+s.length+' >>\nstream\n'+s+'endstream';});
 obj[2]='<< /Type /Pages /Kids ['+kids.join(' ')+'] /Count '+n+' >>';obj[reg]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';obj[bold]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
 let out='%PDF-1.4\n',offsets=[0];for(let i=1;i<=bold;i++){offsets.push(out.length);out+=i+' 0 obj\n'+obj[i]+'\nendobj\n';}const start=out.length;out+='xref\n0 '+(bold+1)+'\n0000000000 65535 f \n'+offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('')+'trailer\n<< /Size '+(bold+1)+' /Root 1 0 R >>\nstartxref\n'+start+'\n%%EOF\n';return new Blob([out],{type:'application/pdf'});
}
"""
s=one(s,"/* V92: presentación operativa; no modifica los valores enviados al servidor. */",stock+"\n/* V92: presentación operativa; no modifica los valores enviados al servidor. */")
s=one(s,"if(key==='libro'){const actions=el('div',null,'hd-export-toolbar');","if(['libro','stock'].includes(key)){const actions=el('div',null,'hd-export-toolbar');")
s=one(s,"purchaseConsultation('libro',1,applied.buscar,{...applied.filters,exportar:'1'})","purchaseConsultation(key,1,applied.buscar,{...applied.filters,exportar:'1'})")
s=one(s,"const rows=ledgerRows(d.data),blob=kind==='Excel'?ledgerXlsx(rows):ledgerPdf(rows),url=URL.createObjectURL(blob),a=el('a');","const rows=key==='stock'?stockExportData(d):ledgerRows(d.data),blob=key==='stock'?(kind==='Excel'?stockXlsx(rows):stockPdf(rows)):(kind==='Excel'?ledgerXlsx(rows):ledgerPdf(rows)),url=URL.createObjectURL(blob),a=el('a');")
s=one(s,"a.download='libro-compras.'+(kind==='Excel'?'xlsx':'pdf');","a.download=(key==='stock'?'inventario':'libro-compras')+'.'+(kind==='Excel'?'xlsx':'pdf');")
s=one(s,"hd93Error(e,'No fue posible exportar el libro.')","hd93Error(e,key==='stock'?'No fue posible exportar el inventario.':'No fue posible exportar el libro.')")
# Prevent one export finishing after navigation or filter changes.
s=one(s,"b.onclick=async()=>{b.disabled=true;try{const d=await","b.onclick=async()=>{if(b.disabled)return;const filter=applied,context=seq;b.disabled=true;try{const d=await")
s=one(s,"purchaseConsultation(key,1,applied.buscar,{...applied.filters,exportar:'1'});if(!Array.isArray(d.data)","purchaseConsultation(key,1,filter.buscar,{...filter.filters,exportar:'1'});if(!panel.isConnected||context!==seq||applied!==filter)return;if(!Array.isArray(d.data)")
files[p]=s.encode()
p='frontend/index.html';s=files[p].decode();s,n=re.subn(r'(compras-consultas-v66\.js\?v=)[^"]+',r'\g<1>20261207-inspeccion03',s);need(n==1,'Cache');files[p]=s.encode()
N.mkdir(exist_ok=False)
for p,b in files.items():
    f=N/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(b)
    if p.endswith('.js'):subprocess.run(['node','--check',str(f)],check=True)
    if p.endswith('.php'):subprocess.run(['php','-l',str(f)],check=True)
    rows[p]['after_sha256']=sha(b);rows[p]['bytes']=len(b)
m['changes']=list(rows.values());m['inventory_export']='stock XLSX and A4 landscape PDF, applied authorized filters, 5000 limit'
(N/'manifest.json').write_text(json.dumps(m,indent=2,ensure_ascii=False),encoding='utf-8')
print('V109_INSPECCION_EXPORTACION_PREPARADA '+sha((N/'manifest.json').read_bytes()),flush=True)
