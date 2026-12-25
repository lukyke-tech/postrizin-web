'use strict';
{
const Z=JSON.parse(document.body.dataset.j),app=document.getElementById('app'),hl=document.getElementById('hlaska');
let S=null,sekce='aktuality',zmeneno=false,cas;
/* prvky se skladaji pres textContent, takze text z formularu nikdy nebezi jako kod */
const el=(t,a={},...d)=>{const e=document.createElement(t);for(const[k,v]of Object.entries(a)){if(k.startsWith('on'))e.addEventListener(k.slice(2),v);else if(k in e&&k!='list'&&typeof v!='string')e[k]=v;else if(v!==false&&v!=null)e.setAttribute(k,v===true?'':v)}e.append(...d.flat().filter(x=>x!=null&&x!==false));return e};
const rekni=(t,chyba)=>{hl.textContent=t;hl.className=chyba?'on e':'on';clearTimeout(cas);cas=setTimeout(()=>hl.className='',chyba?8000:3500)};
const post=async(akce,d={},soubor)=>{let r,j;try{r=await fetch('index.php?akce='+akce,{method:'POST',headers:{'X-Csrf':Z.csrf,...(soubor?{}:{'Content-Type':'application/json'})},body:soubor||JSON.stringify(d)});j=await r.json()}catch{throw Error('Server neodpovídá. Zkontrolujte připojení a zkuste to znovu.')}
if(!j.ok)throw Error(j.chyba);return j};
const zkus=(f,b)=>async e=>{e?.preventDefault();if(b?.disabled)return;if(b)b.disabled=true;try{await f(e)}catch(x){rekni(x.message,true)}finally{if(b)b.disabled=false}};
const cz=d=>d?d.split('-').reverse().map(Number).join('. '):'';
const src=u=>/^https:/.test(u)?u:'../'+u;
let n=0;
const radek=(popis,vstup,pomoc)=>{const id='f'+ ++n;vstup.id=id;if(pomoc)vstup.setAttribute('aria-describedby',id+'p');return el('div',{class:'pole'},el('label',{for:id},popis),vstup,pomoc&&el('p',{class:'mut',id:id+'p'},pomoc))};
const heslo=(auto='new-password')=>el('input',{type:'password',autocomplete:auto,required:true,...(auto=='new-password'?{minlength:'10'}:{})});

/* prihlaseni */
const brana=(nadpis,popis,pole,text,odesli)=>{const b=el('button',{class:'btn'},text);app.replaceChildren(el('main',{class:'brana'},el('img',{src:'../logo.svg',alt:''}),el('h1',{},nadpis),popis&&el('p',{class:'mut'},popis),el('form',{onsubmit:zkus(odesli,b)},pole,b)));app.querySelector('input')?.focus()};
const stejna=(a,b)=>{if(a.value!==b.value)throw Error('Hesla se neshodují.')};
const start=()=>{const t=/^#pozvanka=([a-f0-9]{48})$/.exec(location.hash)?.[1];
if(t){const a=heslo(),b=heslo();return brana('Nastavte si heslo','Aspoň 10 znaků. Nikdo další ho neuvidí.',[radek('Nové heslo',a),radek('Heslo ještě jednou',b)],'Uložit a přihlásit',async()=>{stejna(a,b);await post('pozvanka',{token:t,heslo:a.value});history.replaceState(null,'','./');location.reload()})}
if(Z.prvni){const k=el('input',{autocomplete:'off',required:true}),j=el('input',{autocomplete:'name',required:true}),l=el('input',{autocomplete:'username',autocapitalize:'none',required:true}),a=heslo(),b=heslo();
return brana('První účet správce','Kód najdete na hostingu v souboru web-data/prvni-kod.txt.',[radek('Kód z hostingu',k),radek('Jméno a příjmení',j),radek('Přihlašovací jméno',l,'Malá písmena bez diakritiky.'),radek('Heslo',a,'Aspoň 10 znaků.'),radek('Heslo ještě jednou',b)],'Vytvořit účet',async()=>{stejna(a,b);await post('prvni',{kod:k.value,jmeno:j.value,login:l.value,heslo:a.value});location.reload()})}
if(!Z.ja){const l=el('input',{autocomplete:'username',autocapitalize:'none',required:true}),h=heslo('current-password');return brana('Správa webu','',[radek('Přihlašovací jméno',l),radek('Heslo',h)],'Přihlásit se',async()=>{await post('prihlasit',{login:l.value,heslo:h.value});location.reload()})}
nacti().catch(x=>{app.replaceChildren(el('main',{class:'brana'},el('h1',{},'Obsah se nepovedlo načíst'),el('p',{},x.message)))})};

const nacti=async()=>{S=await post('data');kostra()};
const smim=()=>!zmeneno||confirm('Máte neuložené změny. Opravdu odejít bez uložení?');
const jdi=x=>{if(!smim())return;zmeneno=false;sekce=x;kostra()};
const kostra=()=>{const m=Object.entries(S.schema).map(([k,v])=>[k,v.nazev]).concat([['historie','Historie změn'],...(Z.ja.spravce?[['ucty','Přístupy']]:[]),['heslo','Moje heslo']]);
const obsah=el('main',{class:'obsah',id:'obsah',tabindex:'-1'});
app.replaceChildren(el('header',{},el('img',{src:'../logo.svg',alt:''}),el('b',{},'Správa webu'),el('a',{href:'../index.html',target:'_blank',rel:'noopener'},'Otevřít web'),el('span',{class:'mut'},Z.ja.jmeno),el('button',{class:'lnk',onclick:zkus(async()=>{if(!smim())return;zmeneno=false;await post('odhlasit');location.reload()})},'Odhlásit')),
el('div',{class:'dve'},el('nav',{'aria-label':'Části webu'},m.map(([k,t])=>el('button',{'aria-current':k==sekce?'page':null,onclick:()=>jdi(k)},t))),obsah));
({historie,ucty,heslo:mojeHeslo})[sekce]?.(obsah)??((S.schema[sekce]?.seznam?seznam:jeden)(obsah));scrollTo(0,0)};

const uloz=async(data,co)=>{const s=sekce,r=await post('ulozit',{sekce:s,data,verze:S.verze,co});S.verze=r.verze;S.sekce[s]=data;zmeneno=false;rekni('Uloženo, na webu je to hned.')};

/* jedno pole formulare: vrati prvek a funkci, ktera precte hodnotu */
const DNY=['','Pondělí','Úterý','Středa','Čtvrtek','Pátek','Sobota','Neděle'];
const pole=(p,v)=>{const[k,popis,typ,max,nutne,pomoc]=p,lab=popis+(nutne||typ=='ano'||typ=='radky'?'':' (nepovinné)');
if(typ=='ano'){const i=el('input',{type:'checkbox',checked:!!v,id:'f'+ ++n});return[el('div',{class:'pole ano'},el('label',{},i,popis),pomoc&&el('p',{class:'mut'},pomoc)),()=>i.checked]}
if(typ=='radky'){const box=el('div',{class:'radky'}),cti=[];const pridej=r=>{const d=el('select',{'aria-label':'Den'},DNY.slice(1).map((x,i)=>el('option',{value:String(i+1),selected:i+1==r.den},x))),o=el('input',{type:'time','aria-label':'Od',value:r.od}),z=el('input',{type:'time','aria-label':'Do',value:r.do}),m=el('input',{'aria-label':'Místo',value:r.misto,placeholder:'Místo',maxlength:'80'});
const g=()=>({den:+d.value,od:o.value,do:z.value,misto:m.value.trim()}),e=el('div',{class:'tr'},d,o,z,m,el('button',{type:'button',class:'lnk zl','aria-label':'Odebrat trénink',onclick:()=>{cti.splice(cti.indexOf(g),1);e.remove();zmeneno=true}},'Odebrat'));cti.push(g);box.append(e)};(v||[]).forEach(pridej);
return[el('fieldset',{class:'pole'},el('legend',{},popis),box,el('button',{type:'button',class:'btn o',onclick:()=>{pridej(cti.at(-1)?.()||{den:2,od:'17:00',do:'18:00',misto:''});zmeneno=true}},'Přidat trénink')),()=>cti.map(g=>g())]}
if(typ=='obrazek'){let h=v||'';const nah=el('div',{class:'vyber'}),f=el('input',{type:'file',accept:'image/jpeg,image/png,image/webp',id:'f'+ ++n});
const kresli=()=>nah.replaceChildren(...[...new Set([h,...S.fotky,...(sekce=='partneri'?S.sekce.partneri.map(x=>x.logo):S.kresby)])].filter(Boolean).map((u,i)=>el('button',{type:'button','aria-pressed':String(u==h),'aria-label':'Obrázek '+(i+1),onclick:()=>{h=u;zmeneno=true;nah.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed','false'));nah.children[i].setAttribute('aria-pressed','true')}},el('img',{src:src(u),alt:'',loading:'lazy'}))));kresli();
f.addEventListener('change',zkus(async()=>{const x=f.files[0];if(!x)return;rekni('Nahrávám…');const d=new FormData;d.append('foto',await zmensi(x));const r=await post('foto',{},d);S.fotky.unshift(r.foto);h=r.foto;zmeneno=true;kresli();f.value='';rekni('Obrázek je nahraný. Ještě změnu uložte.')}));
return[el('fieldset',{class:'pole'},el('legend',{},popis),nah,el('label',{for:f.id},'Nahrát vlastní'),f,sekce!='partneri'&&el('p',{class:'mut'},'Fotky dětí jen se souhlasem rodičů a ne zblízka zepředu.')),()=>h]}
const a=v??'',i=typ=='dlouhy'?el('textarea',{rows:'4',maxlength:String(max)}):typ=='vyber'?el('select',{},Object.entries(max).map(([o,t])=>el('option',{value:o,selected:o==a},t))):el('input',{type:typ=='datum'?'date':'text',...(typ=='cislo'?{inputmode:'numeric'}:{}),...(typ=='datum'?{}:{maxlength:String(max)})});
if(typ!='vyber')i.value=a;return[radek(lab,i,pomoc),()=>i.value.trim()]};
/* velke fotky se zmensi uz v prohlizeci */
const zmensi=async f=>{let b;try{b=await createImageBitmap(f)}catch{throw Error('Tuhle fotku prohlížeč neotevře. Uložte ji jako JPG.')}const m=Math.min(1,1600/Math.max(b.width,b.height)),c=el('canvas',{width:Math.round(b.width*m),height:Math.round(b.height*m)});c.getContext('2d').drawImage(b,0,0,c.width,c.height);const t=f.type=='image/jpeg'?'image/jpeg':'image/png';return new Promise((o,x)=>c.toBlob(r=>r?o(r):x(Error('Fotku se nepovedlo zmenšit.')),t,.86))};
const formular=(h,ulozit,zpet)=>{const sch=S.schema[sekce],f=sch.pole.map(p=>[p[0],...pole(p,h[p[0]])]),b=el('button',{class:'btn'},'Uložit');
return el('form',{class:'karta',novalidate:true,oninput:()=>zmeneno=true,onsubmit:zkus(()=>ulozit(Object.fromEntries(f.map(([k,,g])=>[k,g()]))),b)},f.map(x=>x[1]),el('div',{class:'tl'},b,zpet&&el('button',{type:'button',class:'btn o',onclick:()=>{if(smim()){zmeneno=false;zpet()}}},'Zpět bez uložení')))};
const jeden=o=>o.append(el('h1',{},S.schema[sekce].nazev),formular(S.sekce[sekce],d=>uloz(d,'Úprava')));
const seznam=o=>{const sch=S.schema[sekce],L=S.sekce[sekce],t=x=>x[sch.titul],rad=sch.pole.some(p=>p[0]=='datum')?[...L].sort((a,b)=>b.datum.localeCompare(a.datum)):L;
const uprav=x=>{const nova=!x,h=x||{datum:new Date().toLocaleDateString('sv')};o.replaceChildren(el('h1',{},nova?'Přidat '+sch.jedna:t(x)),formular(h,async d=>{const id=x?.id??Date.now().toString(36);await uloz(nova?[...L,{id,...d}]:L.map(y=>y.id==id?{id,...d}:y),(nova?'Přidáno: ':'Upraveno: ')+d[sch.titul]);kostra()},kostra));scrollTo(0,0);o.querySelector('input,select,textarea').focus()};
const akce=(text,f,c='')=>{const b=el('button',{class:'lnk '+c},text);b.addEventListener('click',zkus(f,b));return b};
o.replaceChildren(el('div',{class:'hd'},el('h1',{},sch.nazev),!sch.pevne&&el('button',{class:'btn',onclick:()=>uprav()},'Přidat '+sch.jedna)),el('ul',{class:'sez'},rad.map((x,i)=>el('li',{class:x.skryte?'skr':''},
el('div',{},el('b',{},t(x)),el('p',{class:'mut'},[x.datum&&(x.datumText||cz(x.datum)),x.tym&&sch.pole[0][3][x.tym],x.stitek,x.zdroj,x.rocniky,x.trener,x.umisteni&&x.umisteni+'. místo',x.uvod&&'na úvodu',x.skryte&&'skryto'].filter(Boolean).join(' · '))),
el('div',{class:'ak'},sch.poradi&&i>0&&akce('Výš',async()=>{const d=[...L];[d[i-1],d[i]]=[d[i],d[i-1]];await uloz(d,'Pořadí: '+t(x));kostra()}),akce('Upravit',()=>uprav(x)),
!sch.pevne&&akce(x.skryte?'Zobrazit':'Skrýt',async()=>{await uloz(L.map(y=>y.id==x.id?{...y,skryte:!y.skryte}:y),(x.skryte?'Zobrazeno: ':'Skryto: ')+t(x));kostra()}),
!sch.pevne&&akce('Smazat',async()=>{if(!confirm(`Smazat „${t(x)}“? Vrátit to půjde v Historii změn.`))return;await uloz(L.filter(y=>y.id!=x.id),'Smazáno: '+t(x));kostra()},'zl'))))))};

const historie=o=>{o.append(el('h1',{},'Historie změn'),el('p',{class:'mut'},'Vrácením se celá část webu vrátí do stavu před danou změnou. Změny v ostatních částech zůstanou.'));
post('historie').then(r=>o.append(r.zmeny?el('ul',{class:'sez'},r.zmeny.map(z=>{const b=el('button',{class:'lnk'},'Vrátit před tuto změnu');b.addEventListener('click',zkus(async()=>{if(!confirm(`Vrátit část ${z.sekce} do stavu před změnou z ${z.cas}?`))return;await post('vratit',{id:z.id,verze:S.verze});await nacti();rekni('Vráceno.')},b));return el('li',{},el('div',{},el('b',{},z.sekce+': '+z.co),el('p',{class:'mut'},z.cas+' · '+z.kdo)),el('div',{class:'ak'},b))})):el('p',{},'Zatím tu žádná změna není.'))).catch(x=>rekni(x.message,true));return true};
const ucty=o=>{const odkaz=el('div'),ukaz=(u,j)=>{const i=el('input',{readonly:true,value:u,'aria-label':'Odkaz pro nastavení hesla'});odkaz.replaceChildren(el('div',{class:'karta'},el('b',{},'Odkaz pro '+j),el('p',{},'Pošlete ho jen tomuto člověku. Heslo si nastaví sám, odkaz platí tři dny a jen jednou.'),i,el('button',{class:'btn o',onclick:zkus(async()=>{i.select();await navigator.clipboard.writeText(u);rekni('Zkopírováno.')})},'Zkopírovat')));odkaz.scrollIntoView({block:'center'})};
const kresli=async()=>{const r=await post('ucty'),j=el('input',{autocomplete:'off',required:true}),l=el('input',{autocomplete:'off',autocapitalize:'none',required:true}),s=el('input',{type:'checkbox'}),b=el('button',{class:'btn'},'Vytvořit přístup');
o.replaceChildren(el('h1',{},'Přístupy'),el('ul',{class:'sez'},r.ucty.map(u=>el('li',{},el('div',{},el('b',{},u.jmeno),el('p',{class:'mut'},[u.login,u.spravce?'správce':'úpravy webu',u.stav].join(' · '))),el('div',{class:'ak'},u.login!=Z.ja.login&&[el('button',{class:'lnk',onclick:zkus(async()=>{const x=await post('pozvat',{login:u.login});await kresli();ukaz(x.odkaz,u.jmeno)})},u.stav=='Vypnutý'?'Znovu zapnout':'Nový odkaz na heslo'),u.stav!='Vypnutý'&&el('button',{class:'lnk zl',onclick:zkus(async()=>{if(!confirm(`Vypnout přístup: ${u.jmeno}?`))return;await post('vypnout',{login:u.login});await kresli()})},'Vypnout')])))),odkaz,
el('form',{class:'karta',onsubmit:zkus(async()=>{const x=await post('pozvat',{novy:true,jmeno:j.value,login:l.value,spravce:s.checked}),k=j.value;await kresli();ukaz(x.odkaz,k)},b)},el('h2',{},'Nový přístup'),radek('Jméno a příjmení',j),radek('Přihlašovací jméno',l,'Malá písmena bez diakritiky.'),el('div',{class:'pole ano'},el('label',{},s,'Správce, může přidávat další lidi')),b))};kresli().catch(x=>rekni(x.message,true));return true};
const mojeHeslo=o=>{const a=heslo('current-password'),b=heslo(),c=heslo(),t=el('button',{class:'btn'},'Změnit heslo');o.append(el('h1',{},'Moje heslo'),el('form',{class:'karta',onsubmit:zkus(async e=>{stejna(b,c);const r=await post('heslo',{stare:a.value,nove:b.value});Z.csrf=r.csrf;e.target.reset();rekni('Heslo je změněné.')},t)},radek('Současné heslo',a),radek('Nové heslo',b,'Aspoň 10 znaků.'),radek('Nové heslo ještě jednou',c),t));return true};
addEventListener('beforeunload',e=>{if(zmeneno)e.preventDefault()});
start();
}
