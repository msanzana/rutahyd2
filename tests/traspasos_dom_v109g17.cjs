'use strict';
const assert=require('node:assert/strict');
const path=require('node:path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const page=await browser.newPage({viewport:{width:1100,height:800}});
  const errors=[];page.on('pageerror',e=>errors.push(String(e)));
  await page.route('http://localhost:8765/**',r=>r.fulfill({contentType:'text/html',body:'<!doctype html><html lang="es"><body><main id="app"></main></body></html>'}));
  await page.goto('http://localhost:8765/');
  await page.evaluate(()=>{
   window.fixture={role:'ORIGEN',enabled:true,allowed:true,created:[],state:'BORRADOR'};
   window.RutaHDAccesos={isAdmin:()=>false,has:()=>fixture.allowed};
   window.RutaHDListUI={
    action:(label,fn)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=fn;return b;},
    renderPager:(host,opts)=>{host.textContent='Página '+opts.page;}
   };
   window.RutaHDBuscadorProductos={openSingle:async()=>({id:1,sku:'CI-1',nombre:'Producto CI'})};
   const header=()=>({id:42,numero_interno:'TRP-CI-42',bodega_origen:'Bodega origen',bodega_destino:'Bodega destino',modalidad:'DESPACHO_RECEPCION',creado_en:'2026-12-04',estado_traspaso:fixture.state,estado_operacion:'INV_APROBADA',justificacion:'Prueba de navegador'});
   window.RutaHDApiCatalogos={
    transfers:async()=>({data:[header()],current_page:1,last_page:1,total:1,escrituras_habilitadas:fixture.enabled,creacion_habilitada:fixture.enabled&&fixture.role==='ORIGEN'}),
    transferWarehouses:async()=>fixture.role==='ORIGEN'?{bodegas:[{id:1,nombre:'Bodega origen'},{id:3,nombre:'Bodega local'}],destinos_intersucursal:[{origen:1,destino:2,nombre:'Bodega destino',sucursal:'S02'}]}:{bodegas:[{id:2,nombre:'Bodega destino'}],destinos_intersucursal:[]},
    transferCreate:async payload=>{fixture.created.push(payload);return {id:42};},
    transfer:async()=>({traspaso:header(),detalles:[{producto_id:1,sku:'CI-1',producto:'Producto CI',cantidad_solicitada:'4',cantidad_despachada:'4',cantidad_recibida:'0',pendiente_recepcion:'4',costo_cpp_snapshot:'400'}],operaciones:fixture.role==='ORIGEN'?[{id:10,numero_interno:'OP-10',etapa:'DESPACHO',estado:'INV_APROBADA',estado_nombre:'Aprobada',version:2,creado_por:2,detalles:[]}]:[],usuario_actual_id:1,recepcion_activa:null,rol_sucursal:fixture.role,escrituras_habilitadas:fixture.enabled,puede_despachar:fixture.enabled&&fixture.role==='ORIGEN',puede_recibir:fixture.enabled&&fixture.role==='DESTINO'})
   };
  });
  await page.addScriptTag({path:path.resolve(process.argv[2],'assets/js/inventario-v104.js')});
  async function mount(role,state,enabled=true,allowed=true){
   await page.evaluate(({role,state,enabled,allowed})=>{
    document.querySelectorAll('dialog').forEach(d=>d.remove());
    Object.assign(fixture,{role,state,enabled,allowed});
    RutaHDInventarioV104.transfers(document.getElementById('app'));
   },{role,state,enabled,allowed});
   await page.getByRole('button',{name:'Ver TRP-CI-42',exact:true}).waitFor();
  }
  const dialogs=()=>page.locator('dialog[open]');
  await mount('ORIGEN','BORRADOR');
  await page.getByRole('button',{name:'+ Nuevo traspaso',exact:true}).click();
  let d=dialogs();
  await d.getByLabel('Origen',{exact:true}).selectOption('3');
  assert.equal(await d.getByLabel('Destino',{exact:true}).locator('option[value="2"]').count(),0,'No par remoto desde bodega no acreditada');
  await d.getByLabel('Origen',{exact:true}).selectOption('1');
  await d.getByLabel('Destino',{exact:true}).selectOption('2');
  assert.equal(await d.getByLabel('Modalidad',{exact:true}).inputValue(),'DESPACHO_RECEPCION');
  assert.equal(await d.getByLabel('Modalidad',{exact:true}).isDisabled(),true);
  await d.getByLabel('Destino',{exact:true}).selectOption('3');
  assert.equal(await d.getByLabel('Modalidad',{exact:true}).isDisabled(),false);
  await d.getByLabel('Destino',{exact:true}).selectOption('2');
  await d.getByRole('button',{name:'Buscar producto',exact:true}).click();
  await d.getByLabel('Cantidad CI-1',{exact:true}).fill('4');
  await d.getByLabel('Justificación obligatoria',{exact:true}).fill('Solicitud CI desde navegador');
  await d.getByRole('button',{name:'Guardar',exact:true}).click();
  await page.waitForFunction(()=>fixture.created.length===1);
  const payload=await page.evaluate(()=>fixture.created[0]);
  assert.equal(payload.bodega_origen_id,1);assert.equal(payload.bodega_destino_id,2);
  assert.equal(payload.modalidad,'DESPACHO_RECEPCION');assert.deepEqual(payload.items,[{producto_id:1,cantidad:'4'}]);
  await dialogs().getByRole('button',{name:'Despachar',exact:true}).waitFor();
  assert.equal(await dialogs().getByRole('button',{name:'Nueva recepción',exact:true}).count(),0);
  console.log('V109G17_DOM_ORIGEN_OK');
  await mount('DESTINO','DESPACHADO');
  assert.equal(await page.getByRole('button',{name:'+ Nuevo traspaso',exact:true}).count(),0);
  await page.getByRole('button',{name:'Ver TRP-CI-42',exact:true}).click();
  await dialogs().getByRole('button',{name:'Nueva recepción',exact:true}).waitFor();
  assert.equal(await dialogs().getByRole('button',{name:'Despachar',exact:true}).count(),0);
  await dialogs().getByRole('button',{name:'Nueva recepción',exact:true}).click();
  await dialogs().getByLabel('Cantidad CI-1',{exact:true}).waitFor();
  assert.equal(await dialogs().getByLabel('Cantidad CI-1',{exact:true}).inputValue(),'');
  console.log('V109G17_DOM_DESTINO_OK');
  await mount('DESTINO','DESPACHADO',false);
  await page.getByRole('button',{name:'Ver TRP-CI-42',exact:true}).click();
  await dialogs().getByRole('heading',{name:'Operaciones',exact:true}).waitFor();
  assert.equal(await dialogs().getByRole('button',{name:'Nueva recepción',exact:true}).count(),0);
  await mount('ORIGEN','BORRADOR',true,false);
  assert.equal(await page.getByRole('button',{name:'+ Nuevo traspaso',exact:true}).count(),0);
  await page.getByRole('button',{name:'Ver TRP-CI-42',exact:true}).click();
  await dialogs().getByRole('heading',{name:'Operaciones',exact:true}).waitFor();
  assert.equal(await dialogs().getByRole('button',{name:'Despachar',exact:true}).count(),0);
  assert.deepEqual(errors,[]);
  console.log('V109G17_DOM_GUARDAS_OK');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
