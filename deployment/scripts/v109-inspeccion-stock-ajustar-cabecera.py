import pathlib,json,hashlib,subprocess
R=pathlib.Path(__file__).resolve().parent/'v109-inspeccion-candidato-03';M=R/'manifest.json'
def sha(b):return hashlib.sha256(b).hexdigest()
assert sha(M.read_bytes())=='e33f85c19d6aefe003d589c64a3c04a589f85283b88735d441fd135ea4635761'
m=json.loads(M.read_bytes());p='frontend/assets/js/compras-consultas-v66.js';f=R/p
b=f.read_bytes();r=next(x for x in m['changes'] if x['path']==p);assert sha(b)==r['after_sha256']
s=b.decode()
def one(a,b):
 global s
 assert s.count(a)==1,a
 s=s.replace(a,b,1)
one('const W=842,H=595,L=25,R=25,top=432,bottom=42,font=7.5,leading=10;','const W=842,H=595,L=25,R=25,bottom=42,font=7.5,leading=10;')
one("if(headerLines.length>9)throw Error('Contexto de exportación demasiado extenso.');","if(headerLines.length>20)throw Error('Contexto de exportación demasiado extenso.');const top=Math.min(432,525-(headerLines.length-1)*10-42);")
one("text(L,444,'Registros: '","text(L,top+12,'Registros: '")
one("'+L+' 432 792 9 re f","'+L+' '+top+' 792 9 re f")
one('text(x+3,435,c[1]','text(x+3,top+3,c[1]')
b=s.encode();f.write_bytes(b);subprocess.run(['node','--check',str(f)],check=True)
r['after_sha256']=sha(b);r['bytes']=len(b);M.write_text(json.dumps(m,indent=2,ensure_ascii=False),encoding='utf-8')
print('V109_STOCK_CABECERA_OK',sha(M.read_bytes()))
