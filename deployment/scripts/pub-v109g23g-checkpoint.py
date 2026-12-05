"""G23G checkpoint contract; synthetic only, no FTPS or production data."""
import hashlib,json,os,sys,tempfile
from pathlib import Path
PLAN='beac8e422bd38eb545a9531955322a0990da6bb2b4bd577eee464c3503d4d723'
BACKUP='c1fc4b5a6d06d8aa5021b1955d8680986b843ed2de9df28009b68a13539c6de7'
def need(ok,msg):
    if not ok:raise RuntimeError(msg)
def raw(x):return json.dumps(x,sort_keys=True,separators=(',',':')).encode()
def sha(x):return hashlib.sha256(x).hexdigest()
def build(run):
    chain=[];prev='0'*64
    for i,(state,path) in enumerate([('INTENT','fixture/a'),('VERIFIED','fixture/a'),('INTENT','fixture/b')],1):
        body=dict(seq=i,state=state,path=path,previous=prev,run=run,plan=PLAN,backup=BACKUP,synthetic=True)
        prev=sha(raw(body));chain.append(dict(body,hash=prev))
    return dict(version='V109G23G',run=run,plan=PLAN,backup=BACKUP,synthetic=True,remote_writes=0,chain=chain,head=prev)
def validate(doc,run,head):
    need(doc['version']=='V109G23G' and doc['run']==run and doc['plan']==PLAN and doc['backup']==BACKUP and doc['synthetic'] is True and doc['remote_writes']==0,'Vinculo invalido')
    need(len(doc['chain'])==3,'Checkpoint incompleto')
    prev='0'*64
    for i,(rec,expected) in enumerate(zip(doc['chain'],[('INTENT','fixture/a'),('VERIFIED','fixture/a'),('INTENT','fixture/b')]),1):
        body=dict(seq=i,state=expected[0],path=expected[1],previous=prev,run=run,plan=PLAN,backup=BACKUP,synthetic=True)
        prev=sha(raw(body));need(rec==dict(body,hash=prev),'Cadena invalida')
    need(doc['head']==prev==head,'Huella final invalida')
def main():
    mode=sys.argv[1];run=os.environ['GITHUB_RUN_ID']
    if mode=='create':
        p=Path('checkpoint-g23g');p.mkdir(exist_ok=False)
        doc=build(run);validate(doc,run,doc['head'])
        with open(p/'checkpoint.json','xb') as f:f.write(raw(doc));f.flush();os.fsync(f.fileno())
        with open(os.environ['GITHUB_OUTPUT'],'a') as f:f.write('head='+doc['head']+'\n')
        print('G23G_CHECKPOINT_LOCAL_OK')
    elif mode=='verify':
        p=Path('checkpoint-recuperado/checkpoint.json')
        doc=json.loads(p.read_bytes());head=os.environ['EXPECTED_HEAD'];validate(doc,run,head)
        for field,value in [('run','otro'),('plan','0'*64),('backup','0'*64),('head','0'*64),('chain',doc['chain'][:-1]),('chain',list(reversed(doc['chain']))),('remote_writes',1)]:
            bad=dict(doc);bad[field]=value
            try:validate(bad,run,head)
            except RuntimeError:continue
            raise RuntimeError('Alteracion aceptada: '+field)
        print('G23G_CHECKPOINT_RECUPERADO_OK casos=7 PUBLICACION_BLOQUEADA')
    else:raise RuntimeError('Modo invalido')
if __name__=='__main__':main()
