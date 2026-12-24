{
const AR='<i class="ti ti-arrow-right ar" aria-hidden="true"></i>',H='multifunkční hřiště',O='hala Odolena Voda',Q=s=>document.querySelectorAll(s);
const D=[['Úterý',2,[['17:00','Mladší B','mladsi-b',H],['18:00','Mladší A','mladsi-a',H],['18:00','Starší','starsi',H]]],['Středa',3,[['17:00','Mini','mini',H]]],['Čtvrtek',4,[['17:00','Mladší B','mladsi-b',H],['17:30','Mini','mini',O],['18:30','Mladší A','mladsi-a',O],['18:30','Starší','starsi',O]]],['Neděle',0,[['15:30','Mini','mini',O],['16:30','Mladší B','mladsi-b',O],['17:00','Mladší A','mladsi-a',H],['17:00','Starší','starsi',H]]]];
const on=new Date()>=new Date(2027,0,5),dn=new Date().getDay();
Q('.tyd').forEach(e=>e.innerHTML=D.map(([d,n,z])=>`<div class="den${on&&n==dn?' dnes':''}"><h3>${d}${on&&n==dn?' <span>dnes</span>':''}</h3>${z.map(x=>`<a href="tym-${x[2]}.html"><b>${x[0]}</b><span>${x[1]}<small>${x[3]}</small></span></a>`).join('')}</div>`).join(''));
const kt=document.getElementById('kt'),S=[[['Mini přípravka','mini','Martin Ivan','St 17:00, Čt 17:30, Ne 15:30']],[['Mladší přípravka A','mladsi-a','Adam Kroupa','Út 18:00, Čt 18:30, Ne 17:00'],['Mladší přípravka B','mladsi-b','Zdeněk Potůček','Út 17:00, Čt 17:00, Ne 16:30']],[['Starší přípravka','starsi','Adam Kroupa','Út 18:00, Čt 18:30, Ne 17:00']]];
if(kt){const go=r=>{Q('.roc button').forEach(b=>b.setAttribute('aria-pressed',b.dataset.r==r));kt.innerHTML=S[r].map(x=>`<div><h2>${x[0]}</h2><p>Trenér ${x[2]}</p><p>${x[3]}</p><a class="lnk" href="tym-${x[1]}.html">O týmu${AR}</a></div>`).join('')+`<a class="btn" href="nabor.html${S[r][1]?'':'?tym='+S[r][0][1]}#prihlaska">Přihlásit dítě${AR}</a>`};
Q('.roc button').forEach(b=>b.onclick=()=>go(+b.dataset.r));go(0)}
}
