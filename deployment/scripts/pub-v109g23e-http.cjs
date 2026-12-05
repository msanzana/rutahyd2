const { chromium } = require(process.env.RUNNER_TEMP + '/pub07-browser/node_modules/playwright-core');
const fs = require('node:fs');
const crypto = require('node:crypto');
const { execFileSync } = require('node:child_process');
const origin = 'https://rutahyd2.free.nf';
const phase = process.argv[2];
const evidence = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
if(evidence.version!=='V109G23D'||evidence.preflight_run!=='47470515836'||evidence.plan_sha256!=='beac8e422bd38eb545a9531955322a0990da6bb2b4bd577eee464c3503d4d723'||evidence.blockers.length) throw Error('Evidencia incorrecta');
const plan=evidence.plan_hypothetical;
const hash = x => crypto.createHash('sha256').update(x).digest('hex');
async function main() {
  if (phase!=='antes') throw Error('fase no permitida');
  const exe = execFileSync('which', ['google-chrome'], {encoding:'utf8'}).trim();
  const browser = await chromium.launch({executablePath:exe, headless:true});
  try {
    const ctx = await browser.newContext({ignoreHTTPSErrors:false, serviceWorkers:'block'});
    const page = await ctx.newPage();
    // Normal navigation only; allow hosting's browser page to finish normally.
    await page.goto(origin+'/', {waitUntil:'domcontentloaded',timeout:25000});
    const visit = async (path, status, json=false) => {
      const response = await page.goto(origin+path+(path.includes('?')?'&':'?')+'pub07='+process.env.GITHUB_RUN_ID+'-'+phase, {waitUntil:'domcontentloaded',timeout:25000});
      if (!response || new URL(response.url()).origin!==origin || response.status()!==status) throw Error('HTTP no conforme: '+path);
      if(json) { const j=JSON.parse(await response.text()); if(j.estado!=='disponible'||j.version!=='v2-es') throw Error('Estado API no conforme'); }
      console.log('HTTP_OK '+phase+' '+path+' '+status);
    };
    await visit('/api/v1/estado',200,true);
    for (const p of ['/api/v1/contexto-sucursal','/api/v1/ordenes-compra','/api/v1/inventario/ajustes-rapidos']) await visit(p,401);
    for (const p of ['/api/v1/inventario/ajustes','/api/v1/inventario/traspasos','/api/v1/inventario/conteos']) await visit(p,401);
    await visit('/api/v1/inventario/reservas/capacidades',401);
    for (const p of ['/api/v1/inventario/mermas','/api/v1/inventario/perdidas-especiales','/api/v1/inventario/recuperaciones-perdidas']) {
      await visit(p+'/capacidades',401);
      await visit(p,404); await visit(p+'/1',404);
    }
    await visit('/api/v1/inventario/devoluciones/capacidades',401);
  for (const p of ['/api/v1/inventario/devoluciones','/api/v1/inventario/devoluciones/1','/api/v1/inventario/devoluciones/origenes','/api/v1/inventario/devoluciones/origenes/1']) await visit(p,404);
  await visit('/api/v1/inventario/perdidas/1/revision-tributaria',404);
    await visit('/api/v1/inventario/recuperaciones-perdidas/origenes',404);
    for (const p of ['/api/v1/inventario/reservas','/api/v1/inventario/reservas/1','/api/v1/inventario/reservas/1/pdf']) await visit(p,404);
    // No valid JWT, only unauthenticated and deliberately invalid token.
    for (const path of ['/api/v1/recursos/proveedores','/api/v1/contexto-sucursal']) {
      const resp=await ctx.request.get(origin+path+'?g23e='+process.env.GITHUB_RUN_ID,{headers:{Authorization:'Bearer invalid.g23e.token',Accept:'application/json'},timeout:25000,maxRedirects:0});
      if(resp.status()!==401)throw Error('JWT invalido no rechazado: '+path);
      console.log('G23E_JWT_INVALIDO_RECHAZADO '+path);
    }
    // Validate the actual published frontend bytes served over HTTPS, not just FTP.
    for(const r of plan.filter(r=>r.path.startsWith('frontend/'))) {
      const expected=phase==='despues'?r.after_sha256:r.before_sha256;
      if(expected===null) continue;
      const path='/'+r.path.slice('frontend/'.length);
      const resp=await ctx.request.get(origin+path+'?pub07='+process.env.GITHUB_RUN_ID+'-'+phase,{timeout:25000, maxRedirects:0});
      if(resp.status()!==200||hash(await resp.body())!==expected) throw Error('Bytes HTTP no conformes: '+path);
      console.log('FRONT_HTTP_OK '+phase+' '+path);
    }
    console.log('G23E_HTTPS_BASE_ACTUAL_OK');
  } finally { await browser.close(); }
}
main().catch(e=>{console.error('PUB07_HTTP_ERROR '+e.message);process.exitCode=1;});
